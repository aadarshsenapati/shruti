from fastapi import Header, HTTPException

from app.config import settings


def check_api_key(x_api_key: str = Header(default="")):
    """Every route depends on this. Not per-user auth — just keeps random
    internet traffic out, since the UI layer already gated the human user
    behind its own login before ever reaching this API."""
    if x_api_key != settings.api_key:
        raise HTTPException(401, "Invalid or missing X-API-Key")
    return True
