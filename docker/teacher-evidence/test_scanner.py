"""Pruebas del motor en su contenedor, con comprobantes sintéticos."""
import json
import subprocess
import unittest
from io import BytesIO
from unittest.mock import patch

import numpy as np
import pypdfium2 as pdfium
from PIL import Image, PngImagePlugin

import scanner


def submit(data, mime):
    result = {}
    def receive_status(status, headers):
        result.update(status=int(status.split()[0]), headers=dict(headers))
    environ = {
        "REQUEST_METHOD": "POST", "PATH_INFO": "/inspect",
        "CONTENT_TYPE": mime, "CONTENT_LENGTH": str(len(data)), "wsgi.input": BytesIO(data),
    }
    result["body"], = scanner.application(environ, receive_status)
    return result


class InspectorTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.picture = Image.new("RGB", (420, 600), "white")
        pdf = BytesIO()
        cls.picture.save(pdf, "PDF", save_all=True, append_images=[cls.picture])
        cls.pdf = pdf.getvalue()

    def assert_blocked(self, response, status, reason):
        self.assertEqual((response["status"], json.loads(response["body"])["reason"]), (status, reason))
        self.assertNotIn("X-Evidence-Inspection", response["headers"])

    @patch("scanner.clamd", return_value=b"stream: OK")
    def test_real_model_and_renderer_create_static_previews(self, _clamd):
        for format_, mime in (("JPEG", "image/jpeg"), ("PNG", "image/png")):
            with self.subTest(format_=format_):
                encoded = BytesIO()
                metadata = PngImagePlugin.PngInfo()
                metadata.add_text("description", "texto privado de prueba")
                self.picture.save(encoded, format_, pnginfo=metadata)
                result = submit(encoded.getvalue(), mime)
                self.assertEqual(result["headers"]["X-Evidence-Inspection"], "passed")
                self.assertEqual(result["headers"]["Content-Type"], "image/png")
                preview = Image.open(BytesIO(result["body"]))
                self.assertEqual(preview.size, self.picture.size)
                self.assertNotIn("description", preview.info)
        result = submit(self.pdf, "application/pdf")
        self.assertEqual(result["headers"]["X-Evidence-Inspection"], "passed")
        with pdfium.PdfDocument(result["body"]) as preview:
            self.assertEqual(len(preview), 2)
            for page in preview:
                self.assertEqual([obj.type for obj in page.get_objects()], [pdfium.raw.FPDF_PAGEOBJ_IMAGE])

    @patch("scanner.clamd", return_value=b"stream: OK")
    def test_flagged_second_page_releases_no_preview(self, _clamd):
        clean, explicit = np.array([[5., -5.]]), np.array([[-5., 5.]])
        with patch.object(scanner.model, "run", side_effect=[[clean], [explicit]]) as infer:
            self.assert_blocked(submit(self.pdf, "application/pdf"), 422, "explicit")
            self.assertEqual(infer.call_count, 2)

    @patch("scanner.clamd", return_value=b"stream: OK")
    def test_all_25_small_pages_fit_and_are_inspected(self, _clamd):
        small_page = Image.new("RGB", (80, 120), "white")
        encoded = BytesIO()
        small_page.save(encoded, "PDF", save_all=True, append_images=[small_page] * 24)
        with patch.object(scanner.model, "run", return_value=[np.array([[5., -5.]])]) as infer:
            response = submit(encoded.getvalue(), "application/pdf")
            self.assertEqual(infer.call_count, 25)
        self.assertEqual(response["headers"]["X-Evidence-Inspection"], "passed")
        with pdfium.PdfDocument(response["body"]) as preview:
            self.assertEqual(len(preview), 25)

    @patch("scanner.clamd", return_value=b"stream: OK")
    def test_native_jpeg_reduction_accepts_a_compressed_64mp_photo(self, _clamd):
        encoded = BytesIO()
        with Image.new("L", (8000, 8000), "white") as photo:
            photo.save(encoded, "JPEG")
        self.assertLess(len(encoded.getvalue()), scanner.MAX_INPUT)
        result = submit(encoded.getvalue(), "image/jpeg")
        self.assertEqual(result["headers"]["X-Evidence-Inspection"], "passed")
        self.assertEqual(Image.open(BytesIO(result["body"])).size, (1600, 1600))

    @patch("scanner.subprocess.run")
    def test_malware_and_unavailable_antivirus_stop_before_rendering(self, render):
        with patch("scanner.clamd", return_value=b"stream: synthetic-signature FOUND"):
            self.assert_blocked(submit(self.pdf, "application/pdf"), 422, "malware")
        with patch("scanner.clamd", side_effect=ConnectionError()):
            self.assert_blocked(submit(self.pdf, "application/pdf"), 503, "unavailable")
        render.assert_not_called()

    @patch("scanner.clamd", return_value=b"stream: OK")
    def test_corrupt_document_and_renderer_failure_are_distinct(self, _clamd):
        self.assert_blocked(submit(b"un documento ilegible", "application/pdf"), 422, "unreadable")
        failure = subprocess.CompletedProcess(args=[], returncode=-9)
        with patch("scanner.subprocess.run", return_value=failure):
            self.assert_blocked(submit(self.pdf, "application/pdf"), 503, "unavailable")


if __name__ == "__main__":
    unittest.main()
