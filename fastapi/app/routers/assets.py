from fastapi import APIRouter, Depends, HTTPException
from pydantic import BaseModel

from app.security import check_api_key
from app.db_api_client import db_api, DbApiError

router = APIRouter(prefix="/api/assets", tags=["assets"], dependencies=[Depends(check_api_key)])


class AssetCreate(BaseModel):
    id: str
    name: str
    type: str
    manufacturer: str | None = None
    location: str | None = None
    hot_work_permit_required: bool = False
    loto_required: bool = False
    chemical_hazards: list[str] = []
    nearby_equipment: list[str] = []


class AssetUpdate(BaseModel):
    name: str | None = None
    manufacturer: str | None = None
    location: str | None = None
    hot_work_permit_required: bool | None = None
    loto_required: bool | None = None


@router.get("")
async def list_assets():
    return await db_api.get("assets")


@router.post("")
async def create_asset(payload: AssetCreate):
    try:
        return await db_api.post("assets", payload.model_dump())
    except DbApiError as e:
        raise HTTPException(e.status_code, e.message)


@router.put("/{asset_id}")
async def update_asset(asset_id: str, payload: AssetUpdate):
    body = {k: v for k, v in payload.model_dump().items() if v is not None}
    try:
        return await db_api.put("assets", {"id": asset_id}, body)
    except DbApiError as e:
        raise HTTPException(e.status_code, e.message)


@router.get("/{asset_id}")
async def get_asset_profile(asset_id: str):
    try:
        asset = await db_api.get("assets", {"id": asset_id})
    except DbApiError as e:
        raise HTTPException(e.status_code, e.message)

    documents = (await db_api.get("documents", {"asset_id": asset_id}))["documents"]
    events = (await db_api.get("maintenance-events", {"asset_id": asset_id}))["events"]
    incidents = (await db_api.get("incidents", {"asset_id": asset_id}))["incidents"]

    return {
        **asset,
        "manuals": [d for d in documents if d["doc_type"] in ("SOP", "OEM Manual", "Safety Manual", "Operating Procedure")],
        "inspection_reports": [d for d in documents if d["doc_type"] == "Inspection Report"],
        "maintenance_history": events,
        "failure_history": [e for e in events if e["stage"] in ("Failure", "Oil Leak", "Pressure Excursion", "Valve Wear", "Scale Buildup")],
        "incident_history": incidents,
    }
