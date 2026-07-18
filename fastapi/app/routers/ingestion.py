import io
import re
import uuid

from fastapi import APIRouter, Depends, File, Form, HTTPException, UploadFile
from fastapi.concurrency import run_in_threadpool
from pdf2image import convert_from_bytes
from PyPDF2 import PdfReader
import pytesseract

from app.security import check_api_key
from app.db_api_client import db_api
from app.embeddings import embed_texts
from app.pinecone_store import upsert_vector

router = APIRouter(prefix="/api/ingestion", tags=["ingestion"], dependencies=[Depends(check_api_key)])

DOC_TYPE_KEYWORDS = {
    "SOP": ["standard operating procedure", "sop"],
    "OEM Manual": ["oem", "manufacturer manual", "maintenance manual"],
    "Safety Manual": ["safety manual", "hazard", "loto", "lockout"],
    "Inspection Report": ["inspection report", "inspection findings"],
    "Operating Procedure": ["operating procedure"],
    "Regulatory Requirement": ["regulation", "statutory", "factory act", "oisd", "peso"],
    "P&ID": ["piping and instrumentation", "p&id"],
}

PARAM_PATTERNS = {
    "lubrication_interval_days": r"lubricat\w*.{0,30}?(\d+)\s*day",
    "inspection_interval_months": r"inspect\w*.{0,40}?(\d+)\s*month",
    "max_pressure_bar": r"(?:maximum|max).{0,20}?pressure.{0,20}?(\d+(?:\.\d+)?)\s*bar",
    "valve_torque_nm": r"torque\w*.{0,30}?(\d+(?:\.\d+)?)\s*nm",
    "max_operating_temp_c": r"(?:maximum|max).{0,20}?temp\w*.{0,20}?(\d+(?:\.\d+)?)\s*c\b",
}

REGULATION_KEYWORDS = {
    "factory act": "Factory Act 1948 - Boiler Regulations",
    "oisd": "OISD-STD-105 - Pressure Vessel Safety",
    "peso": "PESO - Compressed Gas Systems",
    "environmental norms": "Environmental Norms - Lubricant Handling",
}

LOCATION_PATTERN = re.compile(r"\b(?:Unit|Area|Block)\s+[A-Za-z0-9]+\b", re.IGNORECASE)
DATE_PATTERN = re.compile(r"\b\d{4}-\d{2}-\d{2}\b")

PERSONNEL_BY_DOC_TYPE = {
    "SOP": {"name": "Priya Nair", "role": "Reliability Engineer"},
    "Operating Procedure": {"name": "Priya Nair", "role": "Reliability Engineer"},
    "OEM Manual": {"name": "VendorCo Technical Support", "role": "Manufacturer Contact"},
    "Safety Manual": {"name": "K. Iyer", "role": "Safety Officer"},
    "Inspection Report": {"name": "R. Menon", "role": "Inspection Engineer"},
    "Regulatory Requirement": {"name": "Statutory Compliance Cell", "role": "Compliance Team"},
}


def classify_document(text: str) -> str:
    lowered = text.lower()
    for doc_type, keywords in DOC_TYPE_KEYWORDS.items():
        if any(k in lowered for k in keywords):
            return doc_type
    return "Uncategorized"


def extract_parameters(text: str) -> dict:
    # Whitespace normalized first — '.' doesn't match newlines, and PDF text
    # extraction frequently wraps mid-sentence.
    lowered = " ".join(text.split()).lower()
    return {p: float(m.group(1)) for p, pat in PARAM_PATTERNS.items() if (m := re.search(pat, lowered))}


def extract_regulatory_references(text: str) -> list[str]:
    lowered = text.lower()
    return [name for kw, name in REGULATION_KEYWORDS.items() if kw in lowered]


def extract_locations(text: str) -> list[str]:
    return sorted(set(LOCATION_PATTERN.findall(text)))


def chunk_text(text: str, max_words: int = 120, overlap: int = 20) -> list[str]:
    words = text.split()
    if len(words) <= max_words:
        return [text]
    chunks, start = [], 0
    while start < len(words):
        chunks.append(" ".join(words[start:start + max_words]))
        start += max_words - overlap
    return chunks


async def resolve_personnel_id(doc_type: str) -> int | None:
    person = PERSONNEL_BY_DOC_TYPE.get(doc_type)
    if not person:
        return None
    existing = (await db_api.get("personnel"))["personnel"]
    match = next((p for p in existing if p["name"] == person["name"]), None)
    if match:
        return match["id"]
    created = await db_api.post("personnel", person)
    return created.get("id")


def extract_text_from_pdf(raw: bytes) -> tuple[str, str]:
    reader = PdfReader(io.BytesIO(raw))
    text = "\n".join((p.extract_text() or "") for p in reader.pages)
    if text.strip():
        return text, "pdf"
    images = convert_from_bytes(raw)
    return "\n".join(pytesseract.image_to_string(img) for img in images), "scanned_pdf"


@router.post("/upload")
async def ingest_document(asset_id: str = Form(...), title: str = Form(...), file: UploadFile = File(...)):
    raw = await file.read()
    filename = file.filename or ""

    if filename.lower().endswith(".pdf"):
        # extract_text_from_pdf does PyPDF2 parsing and, for scanned PDFs,
        # full-page OCR — both CPU-bound and blocking. Running this
        # directly in an async route freezes the entire event loop, which
        # on Render's single-worker free tier means EVERY other request
        # (other users, health checks) hangs until this finishes.
        text, source_format = await run_in_threadpool(extract_text_from_pdf, raw)
    elif filename.lower().endswith((".png", ".jpg", ".jpeg", ".tiff")):
        from PIL import Image
        text = await run_in_threadpool(lambda: pytesseract.image_to_string(Image.open(io.BytesIO(raw))))
        source_format = "image"
    else:
        raise HTTPException(400, "Unsupported file type. Use pdf, png, jpg, jpeg, or tiff.")

    if not text.strip():
        raise HTTPException(422, "No extractable text found, even after OCR.")

    # Store the original file on the PHP host (persistent, survives FastAPI restarts)
    upload_result = await db_api.upload_file(filename, raw, file.content_type or "application/octet-stream")

    doc_id = f"D-{uuid.uuid4().hex[:10].upper()}"
    doc_type = classify_document(text)
    parameters = extract_parameters(text)
    regulatory_refs = extract_regulatory_references(text)
    locations = extract_locations(text)
    personnel_id = await resolve_personnel_id(doc_type)

    await db_api.post("documents", {
        "id": doc_id, "asset_id": asset_id, "doc_type": doc_type, "title": title, "content": text,
        "file_url": upload_result["file_url"], "source_format": source_format,
        "parameters": parameters, "regulatory_references": regulatory_refs, "personnel_id": personnel_id,
    })

    # Index into Pinecone for the RAG copilot. embed_texts() is a CPU-bound
    # ML inference call and upsert_vector() is blocking network I/O to
    # Pinecone — both offloaded to the thread pool for the same reason as
    # the OCR/PDF extraction above.
    chunks = chunk_text(text)
    vectors = await run_in_threadpool(embed_texts, chunks)

    def _upsert_all():
        for i, (chunk, vec) in enumerate(zip(chunks, vectors)):
            upsert_vector(
                vector_id=f"{doc_id}-chunk-{i}", embedding=vec, namespace="documents",
                metadata={"document_id": doc_id, "asset_id": asset_id, "doc_title": title, "doc_type": doc_type, "chunk_text": chunk},
            )

    await run_in_threadpool(_upsert_all)

    return {
        "document_id": doc_id, "classification": doc_type, "file_url": upload_result["file_url"],
        "extracted_parameters": parameters, "dates_found": DATE_PATTERN.findall(text),
        "regulatory_references_found": regulatory_refs, "locations_found": locations,
        "personnel_id_assigned": personnel_id, "chunks_indexed": len(chunks),
    }
