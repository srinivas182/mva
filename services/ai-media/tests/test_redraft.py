import json

import pytest
from fastapi.testclient import TestClient

from app.ai.llm import LLMError
from app.main import app
from app.redraft import RedraftReply, RedraftRequest, clean, make_redraft, redraft_prompt

REQ = {
    "kind": "flashcards",
    "subject": "Physics",
    "topic": "Thin lens",
    "current": {"sample": True, "cards": [{"front": "Power of a lens", "back": "P = 1/f (f in cm)"}]},
    "feedback": [{"text": "f must be in metres, not cm", "where": "card 1"}],
}


class FakeLLM:
    offline = False

    def __init__(self, reply: RedraftReply) -> None:
        self.reply = reply
        self.prompt = ""

    def json(self, system, prompt, schema, max_tokens=4000, images=None):
        self.prompt = prompt
        return self.reply


def test_offline_service_refuses_with_a_plain_reason():
    r = TestClient(app).post("/v1/generate/redraft", json=REQ)
    assert r.status_code == 502 and "offline" in r.json()["detail"]


def test_redraft_keeps_the_shape_and_bookkeeping_and_reports_the_change():
    new = {"sample": False, "cards": [{"front": "Power of a lens", "back": "P = 1/f with f in metres (dioptre)"}]}
    llm = FakeLLM(RedraftReply(body_json=json.dumps(new), summary="Card 1 now uses metres."))
    out = make_redraft(llm, RedraftRequest(**REQ))
    assert out.changed and out.body["cards"][0]["back"].endswith("(dioptre)")
    assert out.body["sample"] is True  # bookkeeping is never changed by the model
    assert "card 1: f must be in metres" in llm.prompt and "word for word" in llm.prompt


def test_redraft_that_drops_fields_or_is_not_json_is_refused():
    req = RedraftRequest(**REQ)
    with pytest.raises(LLMError, match="dropped fields: cards"):
        clean(req, RedraftReply(body_json=json.dumps({"items": []}), summary="x"))
    with pytest.raises(LLMError, match="not valid JSON"):
        clean(req, RedraftReply(body_json="{cards", summary="x"))


def test_prompt_names_the_exam_and_every_note():
    req = RedraftRequest(**{**REQ, "exam": "JEE Main", "feedback": [{"text": "a"}, {"text": "b", "where": "option C"}]})
    p = redraft_prompt(req)
    assert "Exam: JEE Main" in p and "- a" in p and "- option C: b" in p
