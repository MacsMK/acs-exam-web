"""Convierte el comprobante no confiable a páginas de píxeles RGB, sin metadatos."""
import math
import resource
import struct
import sys
from io import BytesIO

import pypdfium2 as pdfium
from pypdfium2 import raw as pdfium_raw
from PIL import Image, ImageOps

MAX_SIDE = 1600
MAX_DECODED_PIXELS = 48_000_000
MAX_RASTER_BYTES = 176 * 1024 * 1024
MAX_INPUT = 5 * 1024 * 1024


def emit_page(image, remaining):
    frame_size = 8 + image.width * image.height * 3
    if frame_size > remaining:
        raise ValueError("unreadable")
    image = image.convert("RGBA")
    background = Image.new("RGB", image.size, "white")
    background.paste(image, mask=image.getchannel("A"))
    sys.stdout.buffer.write(struct.pack("!II", *background.size))
    sys.stdout.buffer.write(background.tobytes())
    return remaining - frame_size


def render(data, mime):
    remaining = MAX_RASTER_BYTES - 4  # Encabezado con el total de páginas.
    if mime == "application/pdf":
        with pdfium.PdfDocument(data) as document:
            count = len(document)
            if count < 1 or pdfium_raw.FPDF_GetSecurityHandlerRevision(document) != -1:
                raise ValueError("unreadable")
            document.init_forms()
            sys.stdout.buffer.write(struct.pack("!I", count))
            for index in range(count):
                page = document[index]
                try:
                    width, height = page.get_size()
                    if not all(math.isfinite(side) and side > 0 for side in (width, height)):
                        raise ValueError("unreadable")
                    scale = min(2, MAX_SIDE / max(width, height))
                    bitmap = page.render(scale=scale, draw_annots=True)
                    try:
                        remaining = emit_page(bitmap.to_pil(), remaining)
                    finally:
                        bitmap.close()
                finally:
                    page.close()
    else:
        formats = {"image/png": ["PNG"], "image/jpeg": ["JPEG"]}[mime]
        with Image.open(BytesIO(data), formats=formats) as image:
            if getattr(image, "n_frames", 1) != 1:
                raise ValueError("unreadable")
            if image.format == "JPEG":
                # libjpeg puede decodificar a 1/2, 1/4 u 1/8 antes de cargar los píxeles.
                ratio = min(1, MAX_SIDE / max(image.size))
                image.draft("RGB", tuple(math.ceil(side * ratio) for side in image.size))
            if image.width * image.height > MAX_DECODED_PIXELS:
                raise ValueError("unreadable")
            image = ImageOps.exif_transpose(image)
            image.thumbnail((MAX_SIDE, MAX_SIDE))
            sys.stdout.buffer.write(struct.pack("!I", 1))
            emit_page(image, remaining)


if __name__ == "__main__":
    # El proceso de decodificación tiene límites independientes del clasificador.
    resource.setrlimit(resource.RLIMIT_AS, (768 << 20, 768 << 20))
    resource.setrlimit(resource.RLIMIT_CPU, (15, 16))
    resource.setrlimit(resource.RLIMIT_FSIZE, (MAX_RASTER_BYTES, MAX_RASTER_BYTES))
    raw = sys.stdin.buffer.read(MAX_INPUT + 1)
    try:
        if not 0 < len(raw) <= MAX_INPUT:
            raise ValueError("unreadable")
        render(raw, sys.argv[1])
    except (ValueError, KeyError, OSError, OverflowError, pdfium.PdfiumError, Image.DecompressionBombError):
        sys.exit(2)
