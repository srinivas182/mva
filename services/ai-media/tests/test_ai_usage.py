"""HQ-supplied AI key per request, key test, and token usage reported back to the backend."""

import json

import httpx
from fastapi.testclient import TestClient

from app import main
from app.ai.llm import AnthropicLLM, OfflineLLM, get_llm


def test_header_key_overrides_environment(monkeypatch):
    monkeypatch.delenv("ANTHROPIC_API_KEY", raising=False)
    monkeypatch.delenv("AI_PROVIDER", raising=False)
    assert isinstance(get_llm(), OfflineLLM)
    llm = get_llm("sk-test", "claude-haiku-5-5")
    assert isinstance(llm, AnthropicLLM) and llm.model == "claude-haiku-5-5"


def test_usage_header_and_key_test(monkeypatch):
    monkeypatch.delenv("ANTHROPIC_API_KEY", raising=False)
    monkeypatch.delenv("AI_PROVIDER", raising=False)
    monkeypatch.setattr(main.app, "dependency_overrides", {})
    seen: list[httpx.Request] = []

    def handler(request: httpx.Request) -> httpx.Response:
        seen.append(request)
        return httpx.Response(
            200, json={"content": [{"type": "text", "text": "OK"}], "usage": {"input_tokens": 12, "output_tokens": 1}}
        )

    real = AnthropicLLM.__init__

    def init(self, api_key, model, client=None):  # type: ignore[no-untyped-def]
        real(self, api_key, model, httpx.Client(transport=httpx.MockTransport(handler)))

    monkeypatch.setattr(AnthropicLLM, "__init__", init)
    client = TestClient(main.app)

    r = client.post("/v1/ai/test", headers={"X-AI-Key": "sk-hq", "X-AI-Model": "claude-sonnet-5-5"})
    assert r.json() == {"ok": True, "message": "Connected to claude-sonnet-5-5."}
    assert seen[0].headers["x-api-key"] == "sk-hq"
    assert json.loads(r.headers["X-AI-Usage"]) == {"claude-sonnet-5-5": {"input_tokens": 12, "output_tokens": 1}}

    # No key: sample mode, no usage header.
    r = client.post("/v1/ai/test")
    assert r.json()["ok"] is False and "X-AI-Usage" not in r.headers
