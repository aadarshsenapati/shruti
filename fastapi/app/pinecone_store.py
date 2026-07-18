"""
Pinecone replaces FAISS from the earlier design — same role (vector
similarity search for the RAG copilot and incident similarity search),
but hosted externally, so vectors persist regardless of where FastAPI is
deployed or how often the container restarts (important on HF Spaces'
free tier, which has no persistent disk).

Two namespaces in one index: "documents" (for the copilot's RAG search)
and "incidents" (for incident similarity search) — keeps them from
polluting each other's results while sharing one Pinecone index (free
tier is limited to a small number of indexes, so namespaces are the
right tool here rather than two separate indexes).
"""

from pinecone import Pinecone, ServerlessSpec

from app.config import settings
from app.embeddings import EMBEDDING_DIM

_pc: Pinecone | None = None


def get_pinecone() -> Pinecone:
    global _pc
    if _pc is None:
        _pc = Pinecone(api_key=settings.pinecone_api_key)
    return _pc


def get_index():
    pc = get_pinecone()
    index_name = settings.pinecone_index_name

    existing = {i["name"]: i for i in pc.list_indexes()}

    if index_name not in existing:
        pc.create_index(
            name=index_name,
            dimension=EMBEDDING_DIM,
            metric="cosine",
            spec=ServerlessSpec(cloud="aws", region="us-east-1"),  # Pinecone's free-tier region
        )
        return pc.Index(index_name)

    # The index already exists — but if it was created by hand via the
    # Pinecone console (which defaults new indexes to 1024 dimensions,
    # not our embedding model's 384), every upsert/query fails with a
    # cryptic "Vector dimension 384 does not match the dimension of the
    # index 1024" buried three frames deep. Check this explicitly and
    # fail with a clear, actionable message instead.
    actual_dim = existing[index_name]["dimension"]
    if actual_dim is not None and actual_dim != EMBEDDING_DIM:
        raise RuntimeError(
            f"Pinecone index '{index_name}' has dimension {actual_dim}, but the "
            f"embedding model ({settings.embedding_model}) produces {EMBEDDING_DIM}-dimension "
            f"vectors. This index can't be used as-is. Fix: either (1) delete this index at "
            f"app.pinecone.io and let it recreate correctly on next use, or (2) set "
            f"PINECONE_INDEX_NAME to a new name in your environment variables — the app will "
            f"auto-create it with the correct dimension, no console access needed."
        )

    return pc.Index(index_name)


def upsert_vector(vector_id: str, embedding: list[float], metadata: dict, namespace: str):
    get_index().upsert(vectors=[{"id": vector_id, "values": embedding, "metadata": metadata}], namespace=namespace)


def query_vectors(embedding: list[float], namespace: str, top_k: int = 5, filter: dict | None = None) -> list[dict]:
    result = get_index().query(vector=embedding, top_k=top_k, include_metadata=True, namespace=namespace, filter=filter)
    return [
        {"id": m["id"], "score": m["score"], **m.get("metadata", {})}
        for m in result.get("matches", [])
    ]