from functools import lru_cache
from sentence_transformers import SentenceTransformer

from app.config import settings

EMBEDDING_DIM = 384  # matches all-MiniLM-L6-v2; change if you swap models


@lru_cache(maxsize=1)
def get_embedder() -> SentenceTransformer:
    return SentenceTransformer(settings.embedding_model)


def embed_texts(texts: list[str]) -> list[list[float]]:
    model = get_embedder()
    vectors = model.encode(texts, normalize_embeddings=True, convert_to_numpy=True)
    return vectors.tolist()


def embed_query(text: str) -> list[float]:
    return embed_texts([text])[0]
