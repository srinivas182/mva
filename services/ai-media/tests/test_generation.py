"""Generation and check endpoints, using the offline provider (no API key in tests)."""

import os

import pytest
from fastapi.testclient import TestClient

from app.ai.llm import AnthropicLLM, OfflineLLM, get_llm
from app.ai.schemas import Option, Question
from app.main import app

os.environ["AI_PROVIDER"] = "offline"
client = TestClient(app)
CTX = {
    "exam_code": "neet-ug",
    "exam_name": "NEET UG",
    "subject": "Physics",
    "unit": "Optics",
    "unit_text": "Reflection of light, spherical mirrors, thin lens formula.",
    "topic": "Thin lens formula",
}


def test_provider_selection(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.delenv("ANTHROPIC_API_KEY", raising=False)
    monkeypatch.delenv("AI_PROVIDER", raising=False)
    assert isinstance(get_llm(), OfflineLLM)
    monkeypatch.setenv("ANTHROPIC_API_KEY", "k")
    assert isinstance(get_llm(), AnthropicLLM)
    monkeypatch.setenv("AI_PROVIDER", "offline")
    assert isinstance(get_llm(), OfflineLLM)


def test_status_reports_offline() -> None:
    assert client.get("/v1/ai/status").json() == {"provider": "offline-sample", "offline": True}


def test_patterns_topic_pack_and_questions_flow() -> None:
    patterns = client.post("/v1/generate/patterns", json={"context": CTX}).json()["patterns"]
    assert len(patterns) >= 5 and len({p["code"] for p in patterns}) == len(patterns)
    pack = client.post("/v1/generate/topic-pack", json={"context": CTX, "pattern_names": [p["name"] for p in patterns]})
    assert pack.status_code == 200 and pack.json()["examiner_card"]["what_gets_asked"]
    res = client.post("/v1/generate/questions", json={"context": CTX, "pattern": patterns[0], "level": 3, "count": 2})
    questions = res.json()["questions"]
    assert len(questions) == 2 and all(q["level"] == 3 for q in questions)
    assert all(o["why_tempting"] for q in questions for o in q["options"] if not o["is_correct"])
    solve = client.post("/v1/check/solve", json={"context": CTX, "question": questions[0]}).json()
    assert solve["matches_key"] is True


def test_independent_solve_catches_a_wrong_key() -> None:
    q = client.post(
        "/v1/generate/questions",
        json={"context": CTX, "pattern": {"code": "x", "name": "x", "description": "x"}, "level": 1, "count": 1},
    ).json()["questions"][0]
    for o in q["options"]:
        o["is_correct"] = o["label"] == "B"
        o["why_tempting"] = None if o["label"] == "B" else "wrong"
    solve = client.post("/v1/check/solve", json={"context": CTX, "question": q}).json()
    assert solve["matches_key"] is False and solve["expected"] == "B"


def test_question_rules() -> None:
    with pytest.raises(ValueError, match="why_tempting"):
        Question(
            pattern_code="p",
            level=1,
            stem="s",
            hints=["h"],
            solution_steps=["s"],
            options=[Option(label="A", text="1", is_correct=True), Option(label="B", text="2", is_correct=False)],
        )
    with pytest.raises(ValueError, match="exactly one"):
        Question(
            pattern_code="p",
            level=1,
            stem="s",
            hints=["h"],
            solution_steps=["s"],
            options=[Option(label="A", text="1", is_correct=True), Option(label="B", text="2", is_correct=True)],
        )


def test_syllabus_and_readability_checks() -> None:
    inside = client.post(
        "/v1/check/syllabus", json={"context": CTX, "text": "A spherical mirror forms an image."}
    ).json()
    outside = client.post("/v1/check/syllabus", json={"context": CTX, "text": "Quantum chromodynamics gluons."}).json()
    assert inside["in_syllabus"] is True and outside["in_syllabus"] is False
    hard = client.post("/v1/check/readability", json={"text": " ".join(["Electromagnetically"] * 40) + "."}).json()
    assert hard["ok"] is False and hard["issues"]


def test_tagging_picks_a_candidate() -> None:
    res = client.post(
        "/v1/papers/tag",
        json={
            "exam_name": "NEET UG",
            "question": "A convex lens forms an image of focal length",
            "candidates": [
                {"id": 1, "subject": "Biology", "unit": "Cell", "topic": "Cell cycle"},
                {"id": 2, "subject": "Physics", "unit": "Optics", "topic": "Lens formula focal length"},
            ],
        },
    )
    assert res.json()["topic_id"] == 2


def test_anthropic_reply_is_validated_and_repaired() -> None:
    import httpx

    from app.ai.schemas import SyllabusCheckResponse

    replies = iter(["not json", '```json\n{"in_syllabus": true, "reason": "ok"}\n```'])

    def handler(request: httpx.Request) -> httpx.Response:
        assert request.headers["x-api-key"] == "k"
        return httpx.Response(200, json={"content": [{"type": "text", "text": next(replies)}]})

    llm = AnthropicLLM("k", "m", client=httpx.Client(transport=httpx.MockTransport(handler)))
    assert llm.json("s", "p", SyllabusCheckResponse).in_syllabus is True
