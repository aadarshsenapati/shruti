import logging
import sys

from fastapi import FastAPI, Request
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse

from app.db_api_client import DbApiError
from app.routers import (
    ingestion, copilot, assets, timeline, safety, contradictions,
    compliance, rca, incidents, knowledge_graph, search, insights, reporting,
    spare_parts, maintenance_events, personnel,
)

# Structured-ish logging to stdout — Render captures stdout/stderr directly
# into its log explorer, no extra log-shipping config needed.
logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s %(levelname)s %(name)s: %(message)s",
    stream=sys.stdout,
)
logger = logging.getLogger("plant-brain")

app = FastAPI(title="Plant Brain — FastAPI Layer", version="1.0.0")

# Permissive CORS — reduced-security setup, per request. Tighten
# allow_origins to your real UI domain if you want this back later.
app.add_middleware(CORSMiddleware, allow_origins=["*"], allow_methods=["*"], allow_headers=["*"])


@app.on_event("startup")
async def startup_check():
    # Fails loudly and immediately if a required secret is missing, rather
    # than surfacing as a confusing error on the first real request.
    from app.config import settings
    logger.info("Plant Brain FastAPI starting up.")
    logger.info("DB API base URL: %s", settings.db_api_base_url)
    logger.info("Pinecone index: %s", settings.pinecone_index_name)


@app.exception_handler(DbApiError)
async def db_api_error_handler(request: Request, exc: DbApiError):
    logger.warning("DB API error on %s: %s", request.url.path, exc.message)
    return JSONResponse(status_code=exc.status_code, content={"error": exc.message})


@app.exception_handler(Exception)
async def unhandled_exception_handler(request: Request, exc: Exception):
    logger.exception("Unhandled exception on %s", request.url.path)
    return JSONResponse(status_code=500, content={"error": "Internal server error."})


@app.get("/health")
def health():
    """Set this as the Health Check Path in Render's dashboard — Render
    uses it to know when a deploy is actually ready to receive traffic,
    and to detect a hung/crashed instance afterward."""
    return {"status": "ok"}
@app.head("/healthcheck")
def health():
    """Set this as the Health Check Path in Render's dashboard — Render
    uses it to know when a deploy is actually ready to receive traffic,
    and to detect a hung/crashed instance afterward."""
    return {"status": "ok"}


app.include_router(ingestion.router)
app.include_router(copilot.router)
app.include_router(assets.router)
app.include_router(timeline.router)
app.include_router(safety.router)
app.include_router(contradictions.router)
app.include_router(compliance.router)
app.include_router(rca.router)
app.include_router(incidents.router)
app.include_router(knowledge_graph.router)
app.include_router(search.router)
app.include_router(insights.router)
app.include_router(reporting.router)
app.include_router(spare_parts.router)
app.include_router(maintenance_events.router)
app.include_router(personnel.router)
