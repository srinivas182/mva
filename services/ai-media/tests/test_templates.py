from fastapi.testclient import TestClient

from app.main import app

client = TestClient(app)
CTX = {"exam_code": "neet-ug", "exam_name": "NEET UG", "subject": "Physics", "unit": "Kinematics", "topic": "Free fall"}


def test_offline_proposal_turns_numbers_into_variables() -> None:
    stem = "A stone falls from 20 m with g = 9.8 m/s^2. Find v."
    q = {"answer_type": "single", "level": 2, "stem": stem, "hints": ["-"]}
    r = client.post("/v1/templates/propose", json={"context": CTX, "question": q})
    assert r.status_code == 200
    body = r.json()
    assert body["offline"] is True
    assert body["stem"] == "A stone falls from {x1} m with g = {x2} m/s^2. Find v."
    assert [v["name"] for v in body["variables"]] == ["x1", "x2"]
    assert len(body["distractors"]) == 3


def test_multiple_correct_questions_are_refused() -> None:
    q = {"answer_type": "multiple", "stem": "x"}
    r = client.post("/v1/templates/propose", json={"context": CTX, "question": q})
    assert r.status_code == 422
