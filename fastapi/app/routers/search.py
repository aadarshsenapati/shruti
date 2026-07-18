from fastapi import APIRouter, Depends

from app.security import check_api_key
from app.db_api_client import db_api

router = APIRouter(prefix="/api/search", tags=["search"], dependencies=[Depends(check_api_key)])


@router.get("")
async def enterprise_search(q: str):
    doc_results = await db_api.get("documents", {"q": q})
    incident_results = await db_api.get("incidents", {"q": q})
    assets = (await db_api.get("assets"))["assets"]

    q_lower = q.lower()
    asset_hits = [a for a in assets if q_lower in a["name"].lower() or q_lower in a["type"].lower() or q_lower in (a.get("location") or "").lower()]

    return {"query": q, "assets": asset_hits[:5], "documents": doc_results.get("results", [])[:5], "incidents": incident_results.get("results", [])[:5]}
