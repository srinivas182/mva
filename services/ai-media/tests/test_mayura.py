"""Ask Mayura (Sprint 7B): routing to the right AI teacher, photos, and the upset path."""

import base64

from fastapi.testclient import TestClient

from app.main import app

client = TestClient(app)
TEACHERS = [
    {"subject": "Physics", "teacher": "Kanad"},
    {"subject": "Chemistry", "teacher": "Nagarjuna"},
    {"subject": "Biology", "teacher": "Sushruta"},
]


def ask(**body) -> dict:
    r = client.post("/v1/ai/mayura", json={"teachers": TEACHERS, **body})
    assert r.status_code == 200, r.text
    return r.json()


def test_a_question_goes_to_the_right_ai_teacher():
    out = ask(question="Why does a convex lens form an inverted image?")
    assert out["subject"] == "Physics"
    assert "Kanad, an AI teacher" in out["answer"]
    assert ask(question="What does an enzyme do in a cell?")["subject"] == "Biology"
    assert ask(question="How do I balance this redox reaction?")["subject"] == "Chemistry"


def test_a_photo_of_a_question_is_accepted_and_read():
    photo = base64.b64encode(b"\\x89PNG fake").decode()
    out = ask(question="", image_base64=photo, image_type="image/png")
    assert out["question_text"]
    assert out["kind"] == "study"


def test_nothing_to_answer_or_a_bad_image_type_is_refused():
    assert client.post("/v1/ai/mayura", json={"teachers": TEACHERS, "question": " "}).status_code == 422
    body = {"teachers": TEACHERS, "question": "", "image_base64": "abc", "image_type": "image/gif"}
    r = client.post("/v1/ai/mayura", json=body)
    assert r.status_code == 422


def test_a_student_in_distress_gets_care_not_teaching():
    out = ask(question="I feel hopeless and want to give up on life")
    assert out["kind"] == "upset"
    assert "14416" in out["answer"]
