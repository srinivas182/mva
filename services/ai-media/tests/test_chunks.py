from fastapi.testclient import TestClient

from app.chunks import PLAN, ChunkRequest, chunk_prompt
from app.main import app

CTX = {
    "exam_code": "neet-ug",
    "exam_name": "NEET UG",
    "subject": "Physics",
    "unit": "Ray optics",
    "topic": "Thin lens",
}


def test_every_chunk_kind_has_a_plan_and_offline_sample():
    client = TestClient(app)
    for kind in PLAN:
        body = {"context": CTX, "kind": kind}
        if kind == "solve":
            body["pattern"] = {
                "name": "Find where the image forms",
                "description": "Lens formula",
                "example_stem": "f = 10, u = -30",
            }
        r = client.post("/v1/lessons/chunk", json=body)
        assert r.status_code == 200, r.text
        data = r.json()
        assert data["kind"] == kind and data["scenes"]
        if kind == "solve":
            assert "Find where the image forms" in data["title"]
            assert data["scenes"][0]["board_steps"]
        if kind == "recap":
            assert data["scenes"][0]["checkpoint_question"] is None


def test_prompt_carries_the_brief_and_rules():
    p = chunk_prompt(
        ChunkRequest.model_validate(
            {
                "context": CTX,
                "kind": "traps",
                "traps": [{"trap": "Taking u as positive", "how_to_avoid": "u = -distance"}],
            }
        )
    )
    assert "Taking u as positive" in p and "board_steps" in p and "never claims to be the historical scholar" in p
