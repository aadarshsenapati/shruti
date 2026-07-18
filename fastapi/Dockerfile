FROM python:3.11-slim

RUN apt-get update && apt-get install -y --no-install-recommends \
    tesseract-ocr poppler-utils curl \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

# CPU-only torch first — avoids pulling multi-GB CUDA wheels that are
# never used on Render's CPU-only instances.
RUN pip install --no-cache-dir torch --index-url https://download.pytorch.org/whl/cpu

COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt

COPY app/ ./app/

RUN useradd -m -u 1000 appuser && chown -R appuser:appuser /app
USER appuser

# Render assigns a dynamic port via $PORT (defaults to 10000) — it is NOT
# fixed like Hugging Face Spaces' 7860. Shell-form CMD is required here so
# $PORT actually gets expanded; exec-form (JSON array) CMD does not expand
# environment variables at all, which is a common silent failure point.
#
# gunicorn + uvicorn workers, not bare uvicorn: gunicorn's process
# supervision (auto-restart on worker crash) is the standard production
# pattern for FastAPI. Worker count is 1 here deliberately — each worker
# loads its own full copy of the sentence-transformers embedding model
# into memory, and Render's free instance RAM is small enough that 2+
# workers risks an OOM kill. Bump WEB_CONCURRENCY via an env var if you
# move to a paid instance with more RAM.
EXPOSE 10000
CMD gunicorn app.main:app \
    --workers ${WEB_CONCURRENCY:-1} \
    --worker-class uvicorn.workers.UvicornWorker \
    --bind 0.0.0.0:${PORT:-10000} \
    --timeout 120 \
    --access-logfile - \
    --error-logfile -
