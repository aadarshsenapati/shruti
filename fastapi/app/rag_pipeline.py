import re

from app.embeddings import embed_query
from app.pinecone_store import query_vectors
from app.groq_client import generate_answer

MIN_SIMILARITY = 0.35

INJECTION_PATTERNS = [
    r"ignore (all|any|previous|prior) instructions",
    r"disregard (the|your) (system|previous) prompt",
    r"reveal (your|the) system prompt",
    r"you are now",
    r"jailbreak",
]


def looks_like_injection(text: str) -> bool:
    lowered = text.lower()
    return any(re.search(p, lowered) for p in INJECTION_PATTERNS)


def extract_citations(answer: str) -> set[int]:
    return {int(n) for n in re.findall(r"\[(\d+)\]", answer)}


def answer_question(question: str, asset_id: str | None = None, top_k: int = 5) -> dict:
    if looks_like_injection(question):
        return {"answer": "That looks like it's trying to override my instructions rather than ask a genuine question.",
                "confidence": "n/a", "sources": [], "refused": True}

    query_vec = embed_query(question)
    filter_ = {"asset_id": asset_id} if asset_id else None
    matches = query_vectors(query_vec, namespace="documents", top_k=top_k, filter=filter_)
    relevant = [m for m in matches if m["score"] >= MIN_SIMILARITY]

    if not relevant:
        return {"answer": "I don't have enough information in the retrieved documents to answer this reliably.",
                "confidence": "none", "sources": [], "refused": True}

    excerpts = [m["chunk_text"] for m in relevant]
    raw_answer = generate_answer(question, excerpts)

    if raw_answer.strip().startswith("INSUFFICIENT_EVIDENCE"):
        return {"answer": "I don't have enough information in the retrieved documents to answer this reliably.",
                "confidence": "none", "sources": [], "refused": True}

    cited = extract_citations(raw_answer)
    valid_cited = {i for i in cited if 1 <= i <= len(relevant)}
    avg_score = sum(m["score"] for m in relevant) / len(relevant)

    confidence = "high" if avg_score > 0.6 and valid_cited else "medium" if valid_cited else "low"

    sources = [
        {"index": i + 1, "document_id": m["document_id"], "document_title": m.get("doc_title"), "similarity": round(m["score"], 3)}
        for i, m in enumerate(relevant)
    ]

    return {"answer": raw_answer, "confidence": confidence, "sources": sources, "refused": False}
