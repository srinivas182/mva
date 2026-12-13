"""3D model library: inspection, budgets and optimisation."""

import base64
import shutil

import pytest
from fastapi.testclient import TestClient

from app.main import app
from app.models3d import ModelError, inspect_glb
from tests.glb_factory import glb

client = TestClient(app)


def test_inspection_counts_triangles_textures_and_named_parts() -> None:
    r = inspect_glb(glb({"Lens": 100, "Principal axis": 2}, (512, 256)))
    assert r.triangles == 102
    assert r.parts == ["Lens", "Principal axis"]
    assert r.max_texture == 512 and r.textures[0].mime == "image/png"
    assert r.publishable and r.violations == []
    assert r.size == [100.0, 1.0, 1.0]


def test_over_budget_model_is_not_publishable() -> None:
    r = inspect_glb(glb({"Cell": 60_000}, (2048, 2048)))
    assert not r.publishable
    assert {v.rule for v in r.violations} >= {"triangles", "texture"}


def test_non_glb_is_rejected() -> None:
    with pytest.raises(ModelError, match="Not a GLB"):
        inspect_glb(b"solid cube\n" * 10)
    assert client.post("/v1/models/inspect", files={"file": ("a.obj", b"v 0 0 0\n" * 10)}).status_code == 422


@pytest.mark.skipif(shutil.which("gltf-transform") is None, reason="gltf-transform not installed")
def test_optimise_brings_a_heavy_model_within_budget_and_keeps_parts() -> None:
    res = client.post("/v1/models/optimise", files={"file": ("m.glb", glb({"Lens": 60_000, "Axis": 2}, (2048, 512)))})
    assert res.status_code == 200, res.text
    body = res.json()
    assert body["inspection"]["publishable"] is True
    assert body["inspection"]["triangles"] <= 50_000
    assert body["inspection"]["max_texture"] <= 1024
    assert body["inspection"]["parts"] == ["Axis", "Lens"]
    assert inspect_glb(base64.b64decode(body["glb_base64"])).triangles == body["inspection"]["triangles"]


def test_model_prompts_offline_marks_anatomy_high_risk() -> None:
    res = client.post(
        "/v1/generate/model-prompts",
        json={
            "models": [
                {"name": "convex lens", "subject": "Physics"},
                {"name": "human heart", "subject": "Biology"},
                {"name": "Human eye", "subject": "Biology"},
            ]
        },
    )
    prompts = res.json()["prompts"]
    assert [p["name"] for p in prompts] == ["convex lens", "human heart", "Human eye"]
    assert [p["high_risk"] for p in prompts] == [False, True, True]
    assert "50,000 triangles" in prompts[0]["prompt"]
