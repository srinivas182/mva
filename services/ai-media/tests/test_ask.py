"""Ask the teacher (Sprint 4C): offline sample answers, the upset path, and replaying the student's numbers."""

from fastapi.testclient import TestClient

from app.main import app

client = TestClient(app)
LENS = {"optic": "convex_lens", "focal_length_cm": 10, "object_distance_cm": 20}


def ask(question: str, lens: dict | None = LENS) -> dict:
    r = client.post(
        "/v1/ai/ask",
        json={
            "teacher": "Kanad",
            "subject": "Physics",
            "lesson_title": "Convex lens",
            "scene_text": "Put the object at 2f.",
            "question": question,
            "lens": lens,
        },
    )
    assert r.status_code == 200, r.text
    return r.json()


def test_study_answer_is_labelled_ai_and_replays_the_students_numbers():
    out = ask("What if the object is 30 cm away?")
    assert out["kind"] == "study"
    assert "AI teacher" in out["answer"]
    assert out["show"] == {"object_distance_cm": 30.0}
    assert out["confidence"] >= 0.6


def test_unsure_answers_are_marked_for_an_expert():
    assert ask("I am not sure why u is negative")["confidence"] < 0.6


def test_a_student_in_distress_gets_care_not_teaching():
    out = ask("I feel hopeless and want to give up on life", lens=None)
    assert out["kind"] == "upset"
    assert "14416" in out["answer"]
    assert out["show"] is None
