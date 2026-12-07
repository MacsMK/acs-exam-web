FROM python:3.12-slim-bookworm
ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1 OPENBLAS_NUM_THREADS=1
WORKDIR /opt/evidence
COPY requirements.txt .
RUN pip install --no-cache-dir --only-binary=:all: -r requirements.txt
# Apache-2.0: Adam Codd, vit-base-nsfw-detector. Sólo se obtienen pesos al construir.
ADD --checksum=sha256:432763a6899ebc418c55f784b98f90565e5fc694c778d2ffcb0294b12f6a7404 https://huggingface.co/AdamCodd/vit-base-nsfw-detector/resolve/8587de998f441aac03fdd57a85d2e4cb808c7d64/onnx/model_quantized.onnx /opt/model/model.onnx
RUN chmod 0444 /opt/model/model.onnx && cp /usr/share/common-licenses/Apache-2.0 /opt/model/LICENSE
COPY scanner.py renderer.py .
USER 65532:65532
EXPOSE 8080
CMD ["gunicorn", "--bind", "0.0.0.0:8080", "--workers", "1", "--threads", "1", "--timeout", "55", "--worker-tmp-dir", "/tmp", "scanner:application"]
