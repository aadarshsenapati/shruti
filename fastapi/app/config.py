from pydantic_settings import BaseSettings


class Settings(BaseSettings):
    # Single shared secret used for both calling the DB API and for
    # protecting this FastAPI app itself (UI sends the same key back).
    api_key: str

    # Points directly at the DB API's index.php itself, e.g.
    # https://plantback.aadarshsenapati.in/index.php — NOT a folder
    # containing it. The DB API uses query-string routing
    # (?resource=assets&...), so there's no REST path structure under
    # this URL to route through.
    db_api_base_url: str

    pinecone_api_key: str
    pinecone_index_name: str = "plant-brain"

    groq_api_key: str
    groq_model: str = "llama-3.3-70b-versatile"

    embedding_model: str = "sentence-transformers/all-MiniLM-L6-v2"

    class Config:
        env_file = ".env"


settings = Settings()
