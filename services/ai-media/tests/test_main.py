from fastapi.testclient import TestClient

from app.main import app

client = TestClient(app)


def test_health() -> None:
    res = client.get("/health")
    assert res.status_code == 200
    assert res.json() == {"status": "ok", "service": "ai-media"}


def test_light_model_is_publishable() -> None:
    res = client.post(
        "/v1/models/budget-check",
        json={"triangles": 40_000, "largest_texture": 1024, "glb_bytes": 2_000_000},
    )
    assert res.json() == {"publishable": True, "violations": []}


def test_heavy_model_lists_every_violation() -> None:
    res = client.post(
        "/v1/models/budget-check",
        json={"triangles": 90_000, "largest_texture": 2048, "glb_bytes": 9_000_000},
    )
    body = res.json()
    assert body["publishable"] is False
    assert [v["rule"] for v in body["violations"]] == ["triangles", "texture", "size"]
