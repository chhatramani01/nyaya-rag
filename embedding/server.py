"""Run behind a TLS proxy with body limits or on loopback."""
import os
import secrets
import threading
from typing import Annotated
from fastapi import FastAPI, Header, HTTPException
from pydantic import BaseModel, Field, StringConstraints
from sentence_transformers import SentenceTransformer

TOKEN = os.environ["EG_TOKEN"]
if len(TOKEN) < 32:
    raise RuntimeError("Use a random server token of at least 32 characters")
REV = "f9972ac22e696a105c482202646979e33e4b5a1e"
model = SentenceTransformer(os.getenv("EG_PATH", "google/embeddinggemma-2"),
                            revision=REV, config_kwargs={"vision_config": None, "audio_config": None})
lock = threading.Lock()
app = FastAPI(docs_url=None, redoc_url=None, openapi_url=None)


class Batch(BaseModel):
    texts: list[Annotated[str, StringConstraints(min_length=1, max_length=4096)]] = Field(min_length=1, max_length=16)


@app.post("/embed")
def embed(batch: Batch, authorization: str = Header()):
    if not secrets.compare_digest(authorization.encode(), ("Bearer " + TOKEN).encode()):
        raise HTTPException(401)
    if not lock.acquire(blocking=False):
        raise HTTPException(429)
    try:
        # PHP formats the asymmetric query/document prompts exactly once.
        values = model.encode(batch.texts, batch_size=4, normalize_embeddings=True, show_progress_bar=False)
        return {"vectors": values.tolist(), "revision": REV}
    finally:
        lock.release()
