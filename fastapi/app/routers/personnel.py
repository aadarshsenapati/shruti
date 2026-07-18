from fastapi import APIRouter, Depends
from pydantic import BaseModel

from app.security import check_api_key
from app.db_api_client import db_api

router = APIRouter(prefix="/api/personnel", tags=["personnel"], dependencies=[Depends(check_api_key)])


class PersonnelCreate(BaseModel):
    name: str
    role: str


@router.get("")
async def list_personnel():
    return await db_api.get("personnel")


@router.post("")
async def add_personnel(payload: PersonnelCreate):
    return await db_api.post("personnel", payload.model_dump())
