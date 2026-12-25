from fastapi.testclient import TestClient

from app.ai import prompts
from app.main import app

TEACHERS = [{"subject": "Physics", "teacher": "Kanad"}]


def test_mayura_prompt_coaches_before_giving_the_answer():
    p = prompts.mayura_prompt("NEET UG", ["Physics"], "what is the answer to this lens question?", False, [])
    assert "what they tried" in p and "do not give the final answer straight away" in p
    assert "Never do a scored test question" in p


def test_offline_mayura_asks_what_was_tried_then_guides():
    c = TestClient(app)
    body = {"exam": "NEET UG", "teachers": TEACHERS, "question": "What is the answer: f = 10 cm, u = -30 cm, find v"}
    first = c.post("/v1/ai/mayura", json=body)
    assert first.status_code == 200, first.text
    assert first.json()["stage"] == "ask" and "What did you try" in first.json()["answer"]
    body["recent"] = [{"q": body["question"], "a": first.json()["answer"]}]
    body["question"] = "I got 20 cm using 1/v = 1/f + 1/u"
    second = c.post("/v1/ai/mayura", json=body).json()
    assert second["stage"] == "guide"
