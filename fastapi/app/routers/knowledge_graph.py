import asyncio

from fastapi import APIRouter, Depends

from app.security import check_api_key
from app.db_api_client import db_api
from app.routers.contradictions import compute_conflicts
from app.simple_cache import cache_get, cache_set

router = APIRouter(prefix="/api/knowledge-graph", tags=["knowledge-graph"], dependencies=[Depends(check_api_key)])


async def fetch_asset_bundle(asset_summary: dict) -> dict:
    """The 4 independent lookups for one asset, run concurrently instead
    of sequentially — this was the main reason large graphs were slow:
    4 x N sequential round trips became roughly 4 round trips total
    (bounded by the slowest of the 4, not their sum), repeated per asset
    but now with all assets' bundles also running concurrently below."""
    full, docs_resp, rules_resp, incidents_resp = await asyncio.gather(
        db_api.get("assets", {"id": asset_summary["id"]}),
        db_api.get("documents", {"asset_id": asset_summary["id"]}),
        db_api.get("compliance-rules", {"applies_to_type": asset_summary["type"]}),
        db_api.get("incidents", {"asset_id": asset_summary["id"]}),
    )
    return {
        "full": full,
        "documents": docs_resp["documents"],
        "rules": rules_resp["rules"],
        "incidents": incidents_resp["incidents"],
    }


@router.get("")
async def knowledge_graph(asset_id: str | None = None):
    cache_key = f"kg:{asset_id or 'all'}"
    cached = cache_get(cache_key)
    if cached is not None:
        return cached

    nodes, edges, seen = [], [], set()

    def add_node(nid, label, ntype):
        if nid not in seen:
            nodes.append({"id": nid, "label": label, "type": ntype})
            seen.add(nid)

    assets = (await db_api.get("assets"))["assets"]
    assets = [a for a in assets if not asset_id or a["id"] == asset_id]

    # Every asset's 4-call bundle runs concurrently too, not just the 4
    # calls within each bundle — the DB API client's semaphore keeps this
    # from overwhelming the shared host even with many assets.
    bundles = await asyncio.gather(*[fetch_asset_bundle(a) for a in assets])
    conflicts_task = asyncio.ensure_future(compute_conflicts(asset_id))
    personnel_task = asyncio.ensure_future(db_api.get("personnel"))

    for a, bundle in zip(assets, bundles):
        full = bundle["full"]
        add_node(a["id"], a["name"], "Asset")
        if full.get("manufacturer"):
            mfr = f"mfr::{full['manufacturer']}"
            add_node(mfr, full["manufacturer"], "Manufacturer")
            edges.append({"source": a["id"], "target": mfr, "relation": "MANUFACTURED_BY"})
        for part in full.get("spare_parts", []):
            pid = f"part::{part['part_no']}"
            add_node(pid, part["name"], "SparePart")
            edges.append({"source": a["id"], "target": pid, "relation": "USES_PART"})

        for d in bundle["documents"]:
            add_node(d["id"], d["title"], "Document")
            edges.append({"source": a["id"], "target": d["id"], "relation": "HAS_DOCUMENT"})
            if d.get("personnel_id"):
                p_id = f"person::{d['personnel_id']}"
                edges.append({"source": d["id"], "target": p_id, "relation": "AUTHORED_BY"})

        for r in bundle["rules"]:
            rid = f"reg::{r['id']}"
            add_node(rid, r["regulation"], "Regulation")
            edges.append({"source": a["id"], "target": rid, "relation": "REGULATED_BY"})

        for inc in bundle["incidents"]:
            add_node(inc["id"], inc["title"], "Incident")
            edges.append({"source": a["id"], "target": inc["id"], "relation": "HAS_INCIDENT"})

    conflicts = await conflicts_task
    for c in conflicts:
        cid = f"conflict::{c['asset_id']}::{c['parameter']}"
        add_node(cid, f"Conflict: {c['parameter_label']}", "Conflict")
        edges.append({"source": c["asset_id"], "target": cid, "relation": "HAS_CONTRADICTION"})

    personnel = (await personnel_task)["personnel"]
    for p in personnel:
        add_node(f"person::{p['id']}", p["name"], "Personnel")

    result = {"nodes": nodes, "edges": edges, "node_count": len(nodes), "edge_count": len(edges)}
    cache_set(cache_key, result, ttl_seconds=45)
    return result
