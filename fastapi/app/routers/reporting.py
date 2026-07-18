import asyncio

from fastapi import APIRouter, Depends

from app.security import check_api_key
from app.db_api_client import db_api
from app.routers.contradictions import compute_conflicts
from app.routers.compliance import compliance_overview
from app.routers.safety import safety_checklist
from app.simple_cache import cache_get, cache_set

router = APIRouter(prefix="/api/dashboard", tags=["reporting"], dependencies=[Depends(check_api_key)])


@router.get("")
async def dashboard():
    cached = cache_get("dashboard")
    if cached is not None:
        return cached

    # These four are independent of each other — run them concurrently
    # instead of one after another. compute_conflicts() runs exactly ONCE
    # here now; it used to also run again separately inside compliance_overview
    # for every single asset, which was the dashboard's single biggest cost.
    assets_resp, documents_resp, incidents_resp, conflicts = await asyncio.gather(
        db_api.get("assets"),
        db_api.get("documents"),
        db_api.get("incidents"),
        compute_conflicts(),
    )
    assets = assets_resp["assets"]
    documents = documents_resp["documents"]
    incidents = incidents_resp["incidents"]

    compliance_task = compliance_overview(_precomputed_conflicts=conflicts)
    safety_task = asyncio.gather(*[safety_checklist(a["id"]) for a in assets])
    compliance_result, safety_results = await asyncio.gather(compliance_task, safety_task)

    compliance = compliance_result["assets"]
    high_risk = [a for a, checklist in zip(assets, safety_results) if checklist["risk_level"] == "high"]

    result = {
        "totals": {
            "assets": len(assets), "documents": len(documents), "incidents": len(incidents),
            "contradictions": len(conflicts), "critical_contradictions": sum(1 for c in conflicts if c["severity"] == "critical"),
            "compliance_gaps": sum(a["gap_count"] for a in compliance), "high_risk_assets": len(high_risk),
        },
        "incidents_by_asset": [{"asset_id": a["id"], "asset_name": a["name"], "incident_count": len([i for i in incidents if i["asset_id"] == a["id"]])} for a in assets],
        "contradictions_by_severity": {"critical": sum(1 for c in conflicts if c["severity"] == "critical"), "moderate": sum(1 for c in conflicts if c["severity"] == "moderate")},
        "compliance_readiness": [{"asset_id": a["asset_id"], "asset_name": a["asset_name"], "inspection_ready": a["inspection_ready"], "gap_count": a["gap_count"]} for a in compliance],
        "high_risk_assets": [{"id": a["id"], "name": a["name"]} for a in high_risk],
    }

    cache_set("dashboard", result, ttl_seconds=45)
    return result
