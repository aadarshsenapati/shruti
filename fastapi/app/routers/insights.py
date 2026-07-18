from fastapi import APIRouter, Depends

from app.security import check_api_key
from app.db_api_client import db_api
from app.routers.safety import safety_checklist
from app.routers.rca import rca_agent
from app.routers.compliance import compliance_overview
from app.routers.contradictions import compute_conflicts

router = APIRouter(prefix="/api/insights", tags=["insights"], dependencies=[Depends(check_api_key)])


@router.get("/{asset_id}")
async def asset_insights(asset_id: str):
    asset = await db_api.get("assets", {"id": asset_id})
    safety = await safety_checklist(asset_id)
    rca = await rca_agent(asset_id)
    compliance = (await compliance_overview(asset_id))["assets"][0]
    conflicts = await compute_conflicts(asset_id)

    insights = [{"category": "Safety", "summary": f"Risk level {safety['risk_level'].upper()}."}]
    if rca.get("has_failure_event"):
        insights.append({"category": "Maintenance / RCA", "summary": f"Root cause: {rca['root_cause']} Recommended: {rca['predictive_maintenance_recommendation']}"})
    insights.append({"category": "Compliance", "summary": "Inspection ready." if compliance["inspection_ready"] else f"{compliance['gap_count']} gap(s) open."})
    if conflicts:
        insights.append({"category": "Documentation", "summary": f"{len(conflicts)} contradiction(s), {sum(1 for c in conflicts if c['severity'] == 'critical')} critical."})

    overall = "high" if (safety["risk_level"] == "high" or not compliance["inspection_ready"] or any(c["severity"] == "critical" for c in conflicts)) else \
        "medium" if safety["risk_level"] == "medium" else "low"

    return {"asset_id": asset_id, "asset_name": asset["name"], "overall_priority": overall, "insights": insights}
