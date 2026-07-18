from fastapi import APIRouter, Depends

from app.security import check_api_key
from app.db_api_client import db_api

router = APIRouter(prefix="/api/timeline", tags=["timeline"], dependencies=[Depends(check_api_key)])

WARN_STAGES = {"Oil Leak", "Failure", "Pressure Excursion", "Valve Wear", "Scale Buildup"}


@router.get("/{asset_id}")
async def get_timeline(asset_id: str):
    data = await db_api.get("maintenance-events", {"asset_id": asset_id})
    events = sorted(data["events"], key=lambda e: e["event_date"])
    for e in events:
        e["is_warning"] = e["stage"] in WARN_STAGES
    return {"asset_id": asset_id, "events": events}
