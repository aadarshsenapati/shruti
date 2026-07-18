from fastapi import APIRouter, Depends
from fastapi.concurrency import run_in_threadpool
from pydantic import BaseModel

from app.security import check_api_key
from app.rag_pipeline import answer_question

router = APIRouter(prefix="/api/copilot", tags=["copilot"], dependencies=[Depends(check_api_key)])


class ChatRequest(BaseModel):
    question: str
    asset_id: str | None = None


@router.post("/ask")
async def ask(payload: ChatRequest):
    # answer_question() is synchronous end-to-end: embedding inference,
    # a blocking Pinecone query, and a blocking Groq API call. Without
    # run_in_threadpool this freezes the whole event loop for the entire
    # duration of all three — on a single-worker deployment that means
    # every other user's request hangs until this one chat reply is done.
    result = await run_in_threadpool(answer_question, payload.question, asset_id=payload.asset_id)
    return {"question": payload.question, "asset_id": payload.asset_id, **result}
