"""Saathi (Sprint 12B): an AI companion for feelings, with crisis words checked outside the model."""

from fastapi.testclient import TestClient

from app.ai.service import saathi_risk
from app.main import app

client = TestClient(app)


def say(text: str, **extra) -> dict:
    r = client.post("/v1/ai/saathi", json={"messages": [{"role": "student", "text": text}], **extra})
    assert r.status_code == 200, r.text
    return r.json()


def test_crisis_words_always_mean_crisis_and_point_to_help():
    out = say("I want to die, nothing matters")
    assert out["risk"] == "crisis"
    assert "14416" in out["reply"] and "112" in out["reply"]
    assert say("mujhe jeena nahi hai")["risk"] == "crisis"


def test_distress_suggests_a_tool_and_ordinary_messages_are_heard():
    out = say("I feel hopeless about chemistry and I panic before tests")
    assert out["risk"] == "concern"
    assert out["tool"] == "breathing"
    assert say("I had a normal day", name="Asha")["risk"] == "none"


def test_risk_words_and_bad_requests():
    assert saathi_risk("I might hurt myself") == "crisis"
    assert saathi_risk("I am tired") == "none"
    assert client.post("/v1/ai/saathi", json={"messages": []}).status_code == 422
    assert client.post("/v1/ai/saathi", json={"messages": [{"role": "teacher", "text": "hi"}]}).status_code == 422
