import asyncio
import uuid

from fastapi import APIRouter, Depends
from fastapi.concurrency import run_in_threadpool
from pydantic import BaseModel

from app.security import check_api_key
from app.db_api_client import db_api
from app.embeddings import embed_texts, embed_query
from app.pinecone_store import upsert_vector, query_vectors

router = APIRouter(prefix="/api/incidents", tags=["incidents"], dependencies=[Depends(check_api_key)])


class IncidentCreate(BaseModel):
    asset_id: str
    incident_date: str
    title: str
    description: str
    root_cause: str | None = None
    corrective_action: str | None = None
    prevention: str | None = None
    severity: str = "minor"


@router.get("")
async def list_incidents(asset_id: str | None = None):
    return await db_api.get("incidents", {"asset_id": asset_id} if asset_id else None)


class IncidentUpdate(BaseModel):
    root_cause: str | None = None
    corrective_action: str | None = None
    prevention: str | None = None
    severity: str | None = None
    is_resolved: bool | None = None


@router.put("/{incident_id}")
async def update_incident(incident_id: str, payload: IncidentUpdate):
    body = {k: v for k, v in payload.model_dump().items() if v is not None}
    return await db_api.put("incidents", {"id": incident_id}, body)


def _embed_and_upsert_incident(text: str, incident_id: str, asset_id: str, title: str):
    vec = embed_texts([text])[0]
    upsert_vector(vector_id=incident_id, embedding=vec, namespace="incidents",
                  metadata={"asset_id": asset_id, "title": title})


@router.post("")
async def create_incident(payload: IncidentCreate):
    incident_id = f"INC-{uuid.uuid4().hex[:8].upper()}"
    body = payload.model_dump()
    body["id"] = incident_id
    await db_api.post("incidents", body)

    text = f"{payload.title}. {payload.description} {payload.root_cause or ''}"
    # Embedding inference + Pinecone upsert are both blocking — offloaded
    # to a thread so they don't freeze the event loop for other users.
    await run_in_threadpool(_embed_and_upsert_incident, text, incident_id, payload.asset_id, payload.title)
    return {"id": incident_id}


class IncidentQuery(BaseModel):
    text: str
    top_k: int = 3


def _embed_and_search(text: str, top_k: int) -> list[dict]:
    query_vec = embed_query(text)
    return query_vectors(query_vec, namespace="incidents", top_k=top_k)


@router.post("/similar")
async def similar_incidents(payload: IncidentQuery):
    """Semantic similarity search via Pinecone — finds historical incidents
    even when the wording differs, not just keyword overlap."""
    matches = await run_in_threadpool(_embed_and_search, payload.text, payload.top_k)

    async def fetch_one(m):
        try:
            incident = await db_api.get("incidents", {"id": m['id']})
            return {"incident": incident, "similarity": round(m["score"], 3)}
        except Exception:
            return None

    fetched = await asyncio.gather(*[fetch_one(m) for m in matches])
    results = [r for r in fetched if r is not None]
    return {"query": payload.text, "results": results}


@router.get("/patterns")
async def incident_patterns():
    all_incidents = (await db_api.get("incidents"))["incidents"]
    keyword_groups = {
        "Lubrication / seal related": ["seal", "lubricat", "oil", "gasket"],
        "Torque / fastener related": ["torque", "bolt"],
        "Pressure related": ["pressure"],
        "Permit / isolation related": ["permit", "loto", "lockout", "isolation"],
        "Inspection interval related": ["inspection", "interval", "statutory"],
    }
    patterns = []
    for label, keywords in keyword_groups.items():
        matches = [i for i in all_incidents if any(k in (i["title"] + i["description"] + (i.get("root_cause") or "")).lower() for k in keywords)]
        if matches:
            affected = sorted({m["asset_id"] for m in matches})
            patterns.append({"pattern": label, "incident_count": len(matches), "affected_assets": affected,
                              "systemic": len(affected) > 1, "incident_ids": [m["id"] for m in matches]})
    patterns.sort(key=lambda p: p["incident_count"], reverse=True)
    return {"patterns": patterns}