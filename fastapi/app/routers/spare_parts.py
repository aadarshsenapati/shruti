from fastapi import APIRouter, Depends
from pydantic import BaseModel

from app.security import check_api_key
from app.db_api_client import db_api

router = APIRouter(prefix="/api/spare-parts", tags=["spare-parts"], dependencies=[Depends(check_api_key)])


class SparePartCreate(BaseModel):
    asset_id: str
    part_no: str
    name: str
    stock: int = 0


class StockUpdate(BaseModel):
    stock: int


@router.get("")
async def list_spare_parts(asset_id: str | None = None):
    return await db_api.get("spare-parts", {"asset_id": asset_id} if asset_id else None)


@router.post("")
async def add_spare_part(payload: SparePartCreate):
    return await db_api.post("spare-parts", payload.model_dump())


@router.put("/{part_id}")
async def update_spare_part_stock(part_id: int, payload: StockUpdate):
    return await db_api.put("spare-parts", {"id": part_id}, {"stock": payload.stock})
