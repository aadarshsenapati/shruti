from fastapi import APIRouter, Depends

from app.security import check_api_key
from app.db_api_client import db_api

router = APIRouter(prefix="/api/safety", tags=["safety"], dependencies=[Depends(check_api_key)])


@router.get("/{asset_id}/checklist")
async def safety_checklist(asset_id: str):
    asset = await db_api.get("assets", {"id": asset_id})
    incidents = (await db_api.get("incidents", {"asset_id": asset_id}))["incidents"]

    checklist = [
        {"item": "Hot work permit", "required": bool(asset["hot_work_permit_required"]),
         "note": "Verify permit is signed before issuing tools." if asset["hot_work_permit_required"] else "Not required."},
        {"item": "Lockout / Tagout (LOTO)", "required": bool(asset["loto_required"]),
         "note": "Physically verify isolation before starting work." if asset["loto_required"] else "Not required."},
        {"item": "Chemical hazards", "required": len(asset.get("chemical_hazards", [])) > 0,
         "note": ", ".join(asset.get("chemical_hazards", [])) or "None identified."},
        {"item": "Nearby equipment", "required": len(asset.get("nearby_equipment", [])) > 0,
         "note": ", ".join(asset.get("nearby_equipment", [])) or "None identified."},
        {"item": "Previous incidents", "required": len(incidents) > 0,
         "note": f"{len(incidents)} prior incident(s) — review before starting." if incidents else "None on record."},
    ]
    risk_score = sum(1 for c in checklist if c["required"])
    risk_level = "high" if risk_score >= 4 else "medium" if risk_score >= 2 else "low"

    return {"asset_id": asset_id, "asset_name": asset["name"], "risk_level": risk_level,
            "checklist": checklist, "related_incidents": incidents}
