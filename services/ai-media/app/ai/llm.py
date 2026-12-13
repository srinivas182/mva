"""Language-model providers.

``AnthropicLLM`` calls the Messages API. ``OfflineLLM`` is used when no key is configured
(local development, CI): it returns clearly labelled sample content so the whole pipeline
can be exercised without cost. HQ connects the key on the Integrations page (Sprint 3B); the
backend sends it with each request (``X-AI-Key`` / ``X-AI-Model``), falling back to the
environment. Token usage of each request is collected in ``USAGE`` and returned to the backend
in the ``X-AI-Usage`` header, so HQ can see AI cost per day and per student.
"""

from __future__ import annotations

import json
import os
import re
from contextvars import ContextVar
from typing import Protocol, TypeVar

import httpx
from pydantic import BaseModel, ValidationError

T = TypeVar("T", bound=BaseModel)

# Per-request token counts: {model: {"input_tokens": n, "output_tokens": n}}. A fresh dict is set
# for every request by the HTTP middleware; worker threads share the same dict object.
USAGE: ContextVar[dict[str, dict[str, int]] | None] = ContextVar("ai_usage", default=None)


def _record_usage(model: str, usage: dict) -> None:
    bucket = USAGE.get()
    if bucket is None:
        return
    row = bucket.setdefault(model, {"input_tokens": 0, "output_tokens": 0})
    row["input_tokens"] += int(usage.get("input_tokens") or 0) + int(usage.get("cache_creation_input_tokens") or 0)
    row["output_tokens"] += int(usage.get("output_tokens") or 0)


class LLMError(RuntimeError):
    pass


class LLM(Protocol):
    name: str
    offline: bool

    def json(
        self,
        system: str,
        prompt: str,
        schema: type[T],
        max_tokens: int = 4000,
        images: list[tuple[str, str]] | None = None,
    ) -> T: ...


def _extract_json(text: str) -> str:
    fenced = re.search(r"```(?:json)?\s*(\{.*\})\s*```", text, re.S)
    if fenced:
        return fenced.group(1)
    start, end = text.find("{"), text.rfind("}")
    if start == -1 or end == -1:
        raise LLMError("model reply contained no JSON object")
    return text[start : end + 1]


class AnthropicLLM:
    offline = False

    def __init__(self, api_key: str, model: str, client: httpx.Client | None = None) -> None:
        self.api_key = api_key
        self.model = model
        self.name = f"anthropic:{model}"
        self.client = client or httpx.Client(timeout=180)

    def _call(self, system: str, prompt: str, max_tokens: int, images: list[tuple[str, str]] | None = None) -> str:
        content: list[dict] | str = prompt
        if images:
            content = [
                {"type": "image", "source": {"type": "base64", "media_type": mime, "data": data}}
                for mime, data in images
            ]
            content.append({"type": "text", "text": prompt})
        r = self.client.post(
            "https://api.anthropic.com/v1/messages",
            headers={"x-api-key": self.api_key, "anthropic-version": "2023-06-01", "content-type": "application/json"},
            json={
                "model": self.model,
                "max_tokens": max_tokens,
                "system": system,
                "messages": [{"role": "user", "content": content}],
            },
        )
        if r.status_code >= 400:
            raise LLMError(f"AI provider error {r.status_code}: {r.text[:300]}")
        body = r.json()
        _record_usage(self.model, body.get("usage") or {})
        return "".join(b.get("text", "") for b in body.get("content", []) if b.get("type") == "text")

    def ping(self) -> str:
        """Smallest possible call, to check the key and model."""
        return self._call("Reply with the single word OK.", "OK?", 5)

    def json(
        self,
        system: str,
        prompt: str,
        schema: type[T],
        max_tokens: int = 4000,
        images: list[tuple[str, str]] | None = None,
    ) -> T:
        shape = json.dumps(schema.model_json_schema())
        full = f"{prompt}\n\nReply with one JSON object only, matching this JSON schema:\n{shape}"
        last_error = ""
        for _ in range(2):  # one repair attempt
            text = self._call(
                system,
                full if not last_error else f"{full}\n\nYour previous reply was invalid: {last_error}",
                max_tokens,
                images,
            )
            try:
                return schema.model_validate_json(_extract_json(text))
            except (ValidationError, LLMError, ValueError) as e:
                last_error = str(e)[:800]
        raise LLMError(f"model reply did not match {schema.__name__}: {last_error}")


class OfflineLLM:
    """Marker provider; ``app.ai.service`` routes to deterministic sample generators."""

    name = "offline-sample"
    offline = True

    def json(
        self,
        system: str,
        prompt: str,
        schema: type[T],
        max_tokens: int = 4000,
        images: list[tuple[str, str]] | None = None,
    ) -> T:  # pragma: no cover
        raise LLMError("offline provider has no model")


def get_llm(api_key: str | None = None, model: str | None = None) -> LLM:
    key = (api_key or os.environ.get("ANTHROPIC_API_KEY", "")).strip()
    if os.environ.get("AI_PROVIDER", "").lower() == "offline" or not key:
        return OfflineLLM()
    return AnthropicLLM(key, (model or os.environ.get("AI_MODEL", "") or "claude-sonnet-5-5").strip())
