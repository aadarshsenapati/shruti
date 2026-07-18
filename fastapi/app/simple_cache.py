"""
A minimal in-process TTL cache — no Redis, no external dependency, just
a dict. Good enough for smoothing out repeated hits to the two most
expensive endpoints (dashboard, knowledge-graph) within a short window,
e.g. two people opening the dashboard 10 seconds apart shouldn't redo
all that work twice.

Tradeoff, stated plainly: this resets on every deploy/restart (fine,
it's a cache not a data store), and a short TTL means the dashboard can
be up to TTL seconds stale after a new document/asset/incident is added.
No invalidation wiring — simpler and lower-risk than threading cache
invalidation through every write path, at the cost of that staleness
window. If you want it always-fresh, set TTL to 0 to disable caching,
or ask for invalidation to be wired in.
"""

import time

_cache: dict[str, tuple[float, object]] = {}


def cache_get(key: str):
    entry = _cache.get(key)
    if entry is None:
        return None
    expires_at, value = entry
    if time.time() > expires_at:
        del _cache[key]
        return None
    return value


def cache_set(key: str, value, ttl_seconds: int = 45) -> None:
    if ttl_seconds <= 0:
        return
    _cache[key] = (time.time() + ttl_seconds, value)
