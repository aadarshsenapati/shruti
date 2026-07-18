from fastapi import APIRouter, Depends
from pydantic import BaseModel

from app.security import check_api_key
from app.db_api_client import db_api

router = APIRouter(prefix="/api/maintenance-events", tags=["maintenance-events"], dependencies=[Depends(check_api_key)])


class MaintenanceEventCreate(BaseModel):
    asset_id: str
    stage: str  # e.g. Installation, Inspection, Oil Leak, Repair, Failure, Replacement
    event_date: str  # YYYY-MM-DD
    description: str
    work_order_ref: str | None = None


@router.post("")
async def add_maintenance_event(payload: MaintenanceEventCreate):
    return await db_api.post("maintenance-events", payload.model_dump())
