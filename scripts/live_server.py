#!/usr/bin/env python3
"""PTFEA live engine: real-time webcam analysis for the web app.

The browser opens the camera, sends ~10 JPEG frames per second here and draws what comes
back (face box, landmarks, emotion bars, deviation curve, T/P/R class so far). When the user
stops, the browser uploads the recording to Laravel, which runs the normal offline pipeline
and stores it as an analysis.

Security: binds to 127.0.0.1 only and every request needs the X-PTFEA-Live token. The token
is PTFEA_LIVE_TOKEN, or derived from Laravel's APP_KEY (backend/.env) so the admin page and
this engine agree without extra setup: sha256("ptfea-live|" + APP_KEY).

Usage:
  PYTHONPATH=. .venv/bin/python scripts/live_server.py            # http://127.0.0.1:8765
"""

from __future__ import annotations

import os

# When Laravel starts this engine (exec from `php -S`), the web server's listening socket is
# inherited; close every inherited descriptor so port 8000 is never held by this process.
os.closerange(3, 4096)

import argparse  # noqa: E402
import hashlib  # noqa: E402
import hmac  # noqa: E402
import sys  # noqa: E402
import threading  # noqa: E402
import time  # noqa: E402
import uuid  # noqa: E402
from pathlib import Path  # noqa: E402

import cv2  # noqa: E402
import numpy as np  # noqa: E402

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))

from fastapi import FastAPI, Header, HTTPException, Request  # noqa: E402
from fastapi.middleware.cors import CORSMiddleware  # noqa: E402
from pydantic import BaseModel, Field  # noqa: E402

from src.live import LiveSession  # noqa: E402

MAX_FRAME_BYTES = 2_000_000
IDLE_SECONDS = 120


def expected_token() -> str:
    tok = os.environ.get("PTFEA_LIVE_TOKEN", "").strip()
    if tok:
        return tok
    env = ROOT / "backend" / ".env"
    key = ""
    if env.is_file():
        for line in env.read_text(encoding="utf-8").splitlines():
            if line.startswith("APP_KEY="):
                key = line.split("=", 1)[1].strip().strip('"').strip("'")
    if not key:
        raise SystemExit("No token: set PTFEA_LIVE_TOKEN or APP_KEY in backend/.env")
    return hashlib.sha256(f"ptfea-live|{key}".encode()).hexdigest()


TOKEN = ""
app = FastAPI(title="PTFEA live engine")
origins = [o.strip() for o in os.environ.get(
    "PTFEA_LIVE_ORIGINS", "http://127.0.0.1:8000,http://localhost:8000").split(",") if o.strip()]
app.add_middleware(CORSMiddleware, allow_origins=origins, allow_methods=["GET", "POST", "DELETE"],
                   allow_headers=["X-PTFEA-Live", "Content-Type"])

_sessions: dict[str, tuple[LiveSession, threading.Lock, list[float]]] = {}
_guard = threading.Lock()


def check(token: str | None) -> None:
    if not token or not hmac.compare_digest(token, TOKEN):
        raise HTTPException(401, "bad live token")


def reap() -> None:
    now = time.time()
    with _guard:
        for sid in [k for k, (_, _, seen) in _sessions.items() if now - seen[0] > IDLE_SECONDS]:
            _sessions.pop(sid)[0].close()


class NewSession(BaseModel):
    backend: str = Field("fer", pattern="^(fer|landmarks)$")
    baseline_seconds: float = Field(8.0, ge=3, le=30)
    smooth: str = Field("moving_average", pattern="^(moving_average|median)$")
    baseline_mode: str = Field("personal", pattern="^(personal|global_clip)$")


@app.get("/health")
def health(x_ptfea_live: str | None = Header(None)):
    check(x_ptfea_live)
    return {"ok": True, "engine": "ptfea-live", "sessions": len(_sessions)}


@app.post("/sessions")
def create(body: NewSession, x_ptfea_live: str | None = Header(None)):
    check(x_ptfea_live)
    reap()
    s = LiveSession(body.backend, body.baseline_seconds, body.smooth, body.baseline_mode)
    sid = uuid.uuid4().hex
    with _guard:
        # one camera, one session: close older ones (frees MediaPipe + model memory)
        for k in list(_sessions):
            _sessions.pop(k)[0].close()
        _sessions[sid] = (s, threading.Lock(), [time.time()])
    return {"id": sid, "baseline_seconds": s.baseline_seconds, "backend": s.backend}


@app.post("/sessions/{sid}/frame")
async def frame(sid: str, request: Request, ts: int, analyze: int = 0, x_ptfea_live: str | None = Header(None)):
    check(x_ptfea_live)
    entry = _sessions.get(sid)
    if entry is None:
        raise HTTPException(404, "session not found (expired or replaced)")
    body = await request.body()
    if not body or len(body) > MAX_FRAME_BYTES:
        raise HTTPException(413, "frame missing or too large")
    img = cv2.imdecode(np.frombuffer(body, np.uint8), cv2.IMREAD_COLOR)
    if img is None:
        raise HTTPException(400, "not an image")
    s, lock, seen = entry
    seen[0] = time.time()

    def work():
        with lock:
            out = s.push(img, ts)
            if analyze:
                out["analysis"] = s.analyze()
            return out

    import anyio

    try:
        return await anyio.to_thread.run_sync(work)
    except RuntimeError as e:
        raise HTTPException(409, str(e))


@app.get("/sessions/{sid}")
def result(sid: str, x_ptfea_live: str | None = Header(None)):
    check(x_ptfea_live)
    entry = _sessions.get(sid)
    if entry is None:
        raise HTTPException(404, "session not found")
    s, lock, _ = entry
    with lock:
        return s.analyze()


@app.delete("/sessions/{sid}")
def close(sid: str, x_ptfea_live: str | None = Header(None)):
    check(x_ptfea_live)
    with _guard:
        entry = _sessions.pop(sid, None)
    if entry:
        entry[0].close()
    return {"ok": True}


def main() -> int:
    global TOKEN
    ap = argparse.ArgumentParser()
    ap.add_argument("--port", type=int, default=int(os.environ.get("PTFEA_LIVE_PORT", "8765")))
    args = ap.parse_args()
    TOKEN = expected_token()
    import torch
    import uvicorn

    torch.set_num_threads(4)
    uvicorn.run(app, host="127.0.0.1", port=args.port, log_level="warning")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
