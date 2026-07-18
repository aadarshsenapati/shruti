from fastapi import APIRouter, Depends
import asyncio

from app.security import check_api_key
from app.db_api_client import db_api

router = APIRouter(prefix="/api/contradictions", tags=["contradictions"], dependencies=[Depends(check_api_key)])

CRITICAL_PARAMS = {"max_pressure_bar", "relief_valve_set_bar", "inspection_interval_months"}


def humanize(param: str) -> str:
    return param.replace("_", " ").replace("nm", "(Nm)").replace("bar", "(bar)")


async def compute_conflicts(asset_id: str | None = None) -> list[dict]:
    docs = (await db_api.get("documents", {"asset_id": asset_id} if asset_id else None))["documents"]
    # Fetch every document's full record (with parameters) concurrently
    # instead of one at a time — this was the single biggest contributor
    # to slow dashboard/knowledge-graph loads, since this function runs
    # multiple times per page and used to make N sequential round trips.
    full_docs = await asyncio.gather(*[db_api.get("documents", {"id": d['id']}) for d in docs])

    by_asset: dict[str, list[dict]] = {}
    for doc in full_docs:
        by_asset.setdefault(doc["asset_id"], []).append(doc)

    conflicts = []
    for aid, adocs in by_asset.items():
        param_values: dict[str, list[dict]] = {}
        for doc in adocs:
            for param, value in (doc.get("parameters") or {}).items():
                param_values.setdefault(param, []).append({"doc_id": doc["id"], "doc_title": doc["title"], "doc_type": doc["doc_type"], "value": value})
        for param, entries in param_values.items():
            if len({e["value"] for e in entries}) > 1:
                severity = "critical" if param in CRITICAL_PARAMS else "moderate"
                conflicts.append({
                    "asset_id": aid, "parameter": param, "parameter_label": humanize(param), "severity": severity,
                    "sources": entries,
                    "recommendation": "Escalate to engineering and safety review before next work order." if severity == "critical"
                    else "Review with the maintenance engineer before scheduling.",
                })
    return conflicts


@router.get("")
async def get_contradictions(asset_id: str | None = None):
    return {"conflicts": await compute_conflicts(asset_id)}