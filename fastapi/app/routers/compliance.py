import asyncio

from fastapi import APIRouter, Depends
from pydantic import BaseModel

from app.security import check_api_key
from app.db_api_client import db_api
from app.routers.contradictions import compute_conflicts

router = APIRouter(prefix="/api/compliance", tags=["compliance"], dependencies=[Depends(check_api_key)])


class ComplianceRuleCreate(BaseModel):
    id: str
    regulation: str
    applies_to_type: str  # must match an asset "type", e.g. Pump, Reactor
    requirement: str
    parameter: str  # must match a document parameter key, e.g. max_pressure_bar
    comparator: str  # "<=", ">=", or "=="
    required_value: float
    practiced_from_doc_type: str  # which document type's value counts as "current practice"


def evaluate_rule(rule: dict, practiced_value) -> bool | None:
    if practiced_value is None:
        return None

    practiced = float(practiced_value)
    required = float(rule["required_value"])

    if rule["comparator"] == "<=":
        return practiced <= required
    if rule["comparator"] == ">=":
        return practiced >= required
    return practiced == required


async def build_asset_compliance(asset: dict, conflicts_for_asset: list[dict]) -> dict:
    rules_resp, docs_resp = await asyncio.gather(
        db_api.get("compliance-rules", {"applies_to_type": asset["type"]}),
        db_api.get("documents", {"asset_id": asset["id"]}),
    )
    rules = rules_resp["rules"]
    docs = docs_resp["documents"]
    full_docs = await asyncio.gather(*[db_api.get("documents", {"id": d['id']}) for d in docs])

    rule_results = []
    for rule in rules:
        practiced_doc = next((d for d in full_docs if d["doc_type"] == rule["practiced_from_doc_type"]), None)
        practiced_value = (practiced_doc.get("parameters") or {}).get(rule["parameter"]) if practiced_doc else None
        rule_results.append({
            "regulation": rule["regulation"], "requirement": rule["requirement"],
            "practiced_value": practiced_value, "practiced_source": practiced_doc["title"] if practiced_doc else "Not documented",
            "required_value": rule["required_value"], "compliant": evaluate_rule(rule, practiced_value),
        })

    rule_params = {r["parameter"] for r in rules}
    doc_inconsistencies = [c for c in conflicts_for_asset if c["parameter"] in rule_params]
    gaps = [r for r in rule_results if r["compliant"] is False]

    return {
        "asset_id": asset["id"], "asset_name": asset["name"], "rules": rule_results,
        "documentation_inconsistencies": doc_inconsistencies,
        "gap_count": len(gaps) + len(doc_inconsistencies),
        "inspection_ready": len(gaps) == 0 and len(doc_inconsistencies) == 0,
    }


@router.get("")
async def compliance_overview(asset_id: str | None = None, _precomputed_conflicts: list[dict] | None = None):
    """_precomputed_conflicts lets a caller that already computed
    plant-wide conflicts (the dashboard) hand them in directly instead of
    this function recomputing them from scratch once per asset — that
    redundant recomputation was the single biggest cause of a slow
    dashboard load. Standalone calls to GET /api/compliance (no caller
    passing this in) are unaffected and compute it themselves as before."""
    assets = (await db_api.get("assets"))["assets"]
    assets = [a for a in assets if not asset_id or a["id"] == asset_id]

    all_conflicts = _precomputed_conflicts if _precomputed_conflicts is not None else await compute_conflicts(asset_id)

    results = await asyncio.gather(*[
        build_asset_compliance(a, [c for c in all_conflicts if c["asset_id"] == a["id"]])
        for a in assets
    ])
    return {"assets": results}


@router.get("/rules")
async def list_rules(applies_to_type: str | None = None):
    """The raw reference table — previously the only way to see or change
    this was direct SQL/phpMyAdmin. Gate who can call the POST below at
    the UI layer (admin-only), same pattern as everything else in this
    app that needs a human-identity check FastAPI itself doesn't have."""
    return await db_api.get("compliance-rules", {"applies_to_type": applies_to_type} if applies_to_type else None)


@router.post("/rules")
async def create_rule(payload: ComplianceRuleCreate):
    return await db_api.post("compliance-rules", payload.model_dump())
