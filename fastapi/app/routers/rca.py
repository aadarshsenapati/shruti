from fastapi import APIRouter, Depends

from app.security import check_api_key
from app.db_api_client import db_api
from app.routers.contradictions import compute_conflicts, humanize

router = APIRouter(prefix="/api/rca", tags=["rca"], dependencies=[Depends(check_api_key)])

WARN_STAGES = {"Oil Leak", "Failure", "Pressure Excursion", "Valve Wear", "Scale Buildup"}


@router.get("/{asset_id}")
async def rca_agent(asset_id: str):
    asset = await db_api.get("assets", {"id": asset_id})
    events = sorted((await db_api.get("maintenance-events", {"asset_id": asset_id}))["events"], key=lambda e: e["event_date"])
    incidents = (await db_api.get("incidents", {"asset_id": asset_id}))["incidents"]
    docs = (await db_api.get("documents", {"asset_id": asset_id}))["documents"]
    full_docs = [await db_api.get("documents", {"id": d['id']}) for d in docs]

    failure_events = [e for e in events if e["stage"] in WARN_STAGES]
    if not failure_events:
        return {"asset_id": asset_id, "asset_name": asset["name"], "has_failure_event": False,
                "message": "No failure-level event on record for this asset."}

    trigger = failure_events[-1]
    matching_incident = next((i for i in incidents if i["incident_date"] == trigger["event_date"]), incidents[0] if incidents else None)

    oem_docs = [d for d in full_docs if "OEM" in d["doc_type"]]
    conflicts = await compute_conflicts(asset_id)

    recommended = {}
    for d in oem_docs:
        recommended.update(d.get("parameters") or {})
    interval_param = next((p for p in recommended if "interval" in p), None)

    recommendation = (
        f"Adopt the OEM-specified value for {humanize(interval_param)} ({recommended[interval_param]})."
        if interval_param else "Align operating parameters with the OEM manual and schedule a follow-up inspection."
    )

    return {
        "asset_id": asset_id, "asset_name": asset["name"], "has_failure_event": True, "trigger_event": trigger,
        "root_cause": matching_incident["root_cause"] if matching_incident else "Not yet documented.",
        "corrective_action": matching_incident["corrective_action"] if matching_incident else "No corrective action on record.",
        "prevention": matching_incident["prevention"] if matching_incident else "No prevention guidance on record.",
        "linked_contradictions": conflicts,
        "predictive_maintenance_recommendation": recommendation,
        "risk_priority": "high" if any(c["severity"] == "critical" for c in conflicts) else "medium",
    }
