"""
Client for the single-file DB API. That API uses query-string routing —
every call is index.php?resource=X[&id=Y&...] — not REST-style paths, so
this client's job is just: always send `resource` as a query param, merge
in whatever else the caller passed, and never construct a URL path from
a resource/id combination the way a REST client would.

settings.db_api_base_url should point directly at index.php itself, e.g.
https://plantback.aadarshsenapati.in/index.php — not a folder containing
it, since there's no routing folder structure to speak of anymore.

CONCURRENCY: several routers now fire multiple calls through this client
in parallel (asyncio.gather) instead of one-at-a-time, to fix pages that
were making 50-90 sequential round trips to a shared host. Concurrency is
capped via httpx's own connection-pool limits (max_connections below),
not a hand-rolled asyncio.Semaphore — a Semaphore constructed outside a
guaranteed-stable event loop can bind to the wrong loop and crash with
"bound to a different event loop" the moment two requests end up on
different loops (this reproduced reliably under test with Starlette's
TestClient, and isn't a risk worth carrying into production for a
feature that's just being a good citizen toward a shared host). httpx's
connection pool limit isn't an asyncio primitive at all, so it has none
of that fragility.
"""

import httpx

from app.config import settings


class DbApiError(Exception):
    def __init__(self, status_code: int, message: str):
        self.status_code = status_code
        self.message = message
        super().__init__(message)


# Many shared hosts run a WAF (ModSecurity, Imunify360, Cloudflare) that
# silently blocks or empties responses for requests that don't look like
# they came from a browser. httpx's default User-Agent ("python-httpx/x")
# is a classic trigger for this — Postman works, server-to-server calls
# from this client don't, same endpoint, same server. A real-looking UA
# sidesteps that class of block entirely.
DEFAULT_HEADERS = {
    "User-Agent": "Mozilla/5.0 (compatible; PlantBrainFastAPI/1.0; +https://economics-times.onrender.com)",
}

# Cap concurrent connections to the DB API so parallelized pages don't
# hammer a shared host with dozens of simultaneous connections. Raise if
# your host handles more comfortably; lower if uploads or busy pages
# start timing out on the DB API side instead.
MAX_CONCURRENT_CONNECTIONS = 8


def _parse_json_or_raise(resp: httpx.Response) -> dict:
    """Never call resp.json() blindly — an empty or non-JSON body (WAF
    block page, PHP fatal error with display_errors off, a timeout retry
    that returned nothing) should surface as a clear, specific error, not
    an opaque JSONDecodeError traceback three frames deep in httpx."""
    try:
        return resp.json()
    except ValueError:
        raise DbApiError(
            resp.status_code,
            f"DB API returned a non-JSON or empty body (status {resp.status_code}). "
            f"First 300 chars of raw response: {resp.text[:300]!r}",
        )


def _extract_error(resp: httpx.Response) -> str:
    try:
        return resp.json().get("error", resp.text[:300])
    except ValueError:
        return f"(non-JSON response, status {resp.status_code}): {resp.text[:300]!r}"


class DbApiClient:
    def __init__(self):
        self.base_url = settings.db_api_base_url
        self.headers = {**DEFAULT_HEADERS, "X-API-Key": settings.api_key}
        # One shared client (connection pool) instead of opening a brand
        # new TCP+TLS connection for every single call. The connection
        # pool's own limits (not an asyncio.Semaphore) cap concurrency —
        # see the module docstring for why that distinction matters.
        self._client = httpx.AsyncClient(
            timeout=15.0,
            follow_redirects=True,
            limits=httpx.Limits(max_connections=MAX_CONCURRENT_CONNECTIONS, max_keepalive_connections=MAX_CONCURRENT_CONNECTIONS),
        )

    async def get(self, resource: str, params: dict | None = None) -> dict:
        query = {"resource": resource, **(params or {})}
        resp = await self._client.get(self.base_url, headers=self.headers, params=query)
        if resp.status_code >= 400:
            raise DbApiError(resp.status_code, _extract_error(resp))
        return _parse_json_or_raise(resp)

    async def post(self, resource: str, json_body: dict, params: dict | None = None) -> dict:
        query = {"resource": resource, **(params or {})}
        resp = await self._client.post(self.base_url, headers=self.headers, params=query, json=json_body)
        if resp.status_code >= 400:
            raise DbApiError(resp.status_code, _extract_error(resp))
        return _parse_json_or_raise(resp)

    async def put(self, resource: str, params: dict, json_body: dict | None = None) -> dict:
        query = {"resource": resource, **params}
        resp = await self._client.put(self.base_url, headers=self.headers, params=query, json=json_body or {})
        if resp.status_code >= 400:
            raise DbApiError(resp.status_code, _extract_error(resp))
        return _parse_json_or_raise(resp)

    async def upload_file(self, filename: str, content: bytes, content_type: str) -> dict:
        resp = await self._client.post(
            self.base_url,
            headers=self.headers,
            params={"resource": "upload"},
            files={"file": (filename, content, content_type)},
            timeout=30.0,
        )
        if resp.status_code >= 400:
            raise DbApiError(resp.status_code, _extract_error(resp))
        return _parse_json_or_raise(resp)


db_api = DbApiClient()
