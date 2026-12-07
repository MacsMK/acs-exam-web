"""API privada: antivirus, moderación local de cada página y vista previa rasterizada."""
import json
import os
import socket
import struct
import subprocess
import sys
import tempfile
import time
from io import BytesIO
from pathlib import Path

import numpy as np
import onnxruntime as ort
from PIL import Image

from renderer import MAX_INPUT, MAX_RASTER_BYTES, MAX_SIDE

MAX_PREVIEW = 16 * 1024 * 1024
MIME_TYPES = ("application/pdf", "image/png", "image/jpeg")
THRESHOLD = float(os.getenv("TEACHER_EVIDENCE_NSFW_THRESHOLD", "0.5"))
if not 0 < THRESHOLD < 1:
    raise ValueError("TEACHER_EVIDENCE_NSFW_THRESHOLD debe estar entre 0 y 1")

threads = os.getenv("TEACHER_EVIDENCE_THREADS", "4")
if not threads.isdecimal() or int(threads) < 1:
    raise ValueError("TEACHER_EVIDENCE_THREADS debe ser un entero positivo")

ort.disable_telemetry_events()
options = ort.SessionOptions()
options.intra_op_num_threads = int(threads)
options.inter_op_num_threads = 1
model = ort.InferenceSession("/opt/model/model.onnx", sess_options=options, providers=["CPUExecutionProvider"])


class Rejected(Exception):
    """El archivo fue inspeccionado y debe reemplazarse."""


def clamd(command, data=None):
    address = (os.getenv("CLAMD_HOST", "evidence-clamav"), int(os.getenv("CLAMD_PORT", "3310")))
    with socket.create_connection(address, timeout=3) as connection:
        connection.settimeout(8)
        connection.sendall(command)
        if data is not None:
            for offset in range(0, len(data), 64 * 1024):
                chunk = data[offset:offset + 64 * 1024]
                connection.sendall(struct.pack("!I", len(chunk)) + chunk)
            connection.sendall(struct.pack("!I", 0))

        response = bytearray()
        while len(response) < 2048:
            chunk = connection.recv(2048 - len(response))
            if not chunk:
                break
            response.extend(chunk)
            if response.endswith(b"\0"):
                return bytes(response[:-1])
    raise OSError("respuesta incompleta de clamd")


def scan_malware(data):
    response = clamd(b"zINSTREAM\0", data)
    if response == b"stream: OK":
        return
    if response.startswith(b"stream: ") and response.endswith(b" FOUND"):
        if response.startswith(b"stream: Heuristics.Limits.Exceeded"):
            raise Rejected("unreadable")
        raise Rejected("malware")
    raise OSError("clamd no terminó de analizar el archivo")


def moderate(image):
    # Preprocesador del modelo fijado: RGB 384x384, media y desviación 0.5.
    resized = image.resize((384, 384), Image.Resampling.BILINEAR)
    pixels = np.asarray(resized, dtype=np.float32) / 127.5 - 1.0
    batch = np.ascontiguousarray(pixels.transpose(2, 0, 1)[None, ...])
    logits = model.run(["logits"], {"pixel_values": batch})[0]
    if logits.shape != (1, 2) or not np.isfinite(logits).all():
        raise RuntimeError("respuesta inválida del clasificador")
    scores = np.exp(logits[0] - logits[0].max())
    if scores[1] / scores.sum() >= THRESHOLD:
        raise Rejected("explicit")


def read_number(stream):
    value = stream.read(4)
    if len(value) != 4:
        raise Rejected("unreadable")
    return struct.unpack("!I", value)[0]


def inspect(data, mime):
    deadline = time.monotonic() + 45
    scan_malware(data)
    with tempfile.TemporaryFile() as raw_pages:
        # El único resultado del decodificador es una secuencia de píxeles RGB.
        result = subprocess.run(
            [sys.executable, str(Path(__file__).with_name("renderer.py")), mime],
            input=data, stdout=raw_pages, stderr=subprocess.DEVNULL, timeout=20,
        )
        if result.returncode == 2:
            raise Rejected("unreadable")
        if result.returncode != 0:
            raise RuntimeError("el proceso de rasterización no terminó")
        length = raw_pages.tell()
        raw_pages.seek(0)
        count = read_number(raw_pages)
        # Cada página ocupa al menos sus dos dimensiones y un píxel RGB.
        if not (4 + count * 11 <= length <= MAX_RASTER_BYTES) or count < 1:
            raise Rejected("unreadable")
        if mime != "application/pdf" and count != 1:
            raise Rejected("unreadable")

        pages = []
        for _ in range(count):
            if time.monotonic() >= deadline:
                raise TimeoutError()
            width, height = read_number(raw_pages), read_number(raw_pages)
            if not (1 <= width <= MAX_SIDE and 1 <= height <= MAX_SIDE):
                raise Rejected("unreadable")
            length = width * height * 3
            pixels = raw_pages.read(length)
            if len(pixels) != length:
                raise Rejected("unreadable")
            image = Image.frombytes("RGB", (width, height), pixels)
            moderate(image)
            pages.append(image)
        if raw_pages.read(1):
            raise Rejected("unreadable")

    preview = BytesIO()
    if mime == "application/pdf":
        pages[0].save(preview, "PDF", save_all=True, append_images=pages[1:], resolution=144.0, quality=85)
    else:
        pages[0].save(preview, "PNG")
    if preview.tell() > MAX_PREVIEW:
        raise Rejected("unreadable")
    if time.monotonic() >= deadline:
        raise TimeoutError()
    return preview.getvalue()


def application(environ, start_response):
    status = "503 Service Unavailable"
    content_type = "application/json"
    headers = [("Cache-Control", "no-store")]
    payload = b'{"reason":"unavailable"}'
    try:
        method, path = environ["REQUEST_METHOD"], environ["PATH_INFO"]
        if method == "GET" and path == "/health":
            if clamd(b"zPING\0") == b"PONG":
                status, payload = "200 OK", b'{"ready":true}'
        elif method == "POST" and path == "/inspect":
            length = int(environ.get("CONTENT_LENGTH") or 0)
            mime = environ.get("CONTENT_TYPE", "")
            if not 0 < length <= MAX_INPUT or mime not in MIME_TYPES:
                raise Rejected("unreadable")
            data = environ["wsgi.input"].read(length)
            if len(data) != length:
                raise Rejected("unreadable")
            preview = inspect(data, mime)
            status, payload = "200 OK", preview
            content_type = "application/pdf" if mime == "application/pdf" else "image/png"
            headers.append(("X-Evidence-Inspection", "passed"))
        else:
            status, payload = "404 Not Found", b'{"reason":"not_found"}'
    except Rejected as error:
        status = "422 Unprocessable Entity"
        payload = json.dumps({"reason": str(error)}).encode()
    except Exception as error:
        # No registrar bytes, nombres de archivo ni datos de los docentes.
        print(f"Inspección no disponible ({type(error).__name__})", file=sys.stderr, flush=True)
    start_response(status, [("Content-Type", content_type), ("Content-Length", str(len(payload))), *headers])
    return [payload]
