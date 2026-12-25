"""Scene drafts, AI look-check and turntable rendering."""

import base64

import httpx
import pytest
from fastapi.testclient import TestClient

from app.ai.llm import AnthropicLLM
from app.main import app
from app.render3d import renderer_available
from app.scenes import LookCheckRequest, SceneDraftRequest, look_check, offline_draft
from tests.model_factory import lens_model

client = TestClient(app)

REQ = {
    "topic": "Thin lens formula",
    "subject": "Physics",
    "duration": 12,
    "scene": {
        "order": 2,
        "narration": "A convex lens bends parallel rays to meet at the focus.",
        "visual": "Rays pass through a convex lens",
        "models_needed": ["Convex lens", "Candle"],
    },
    "models": [{"id": 7, "name": "convex lens", "parts": ["Lens", "Principal axis"]}],
}


def test_offline_draft_places_library_models_labels_and_a_ray_diagram() -> None:
    doc = offline_draft(SceneDraftRequest.model_validate(REQ))
    kinds = [o.kind for o in doc.objects]
    assert kinds == ["model", "label", "rays"], "the candle has no library model yet, so it is left out"
    assert doc.objects[0].modelId == 7
    assert doc.objects[1].target == {"object": "model-1", "part": "Lens"}
    assert doc.objects[2].optic == "convex_lens"
    assert all(e.t <= doc.duration for e in doc.events)
    assert [e.action for e in doc.events if e.action == "show"] == ["show"] * 3


def test_draft_endpoint_uses_the_shared_field_names() -> None:
    body = client.post("/v1/generate/scene-draft", json=REQ).json()
    assert body["version"] == 1 and body["duration"] == 12
    assert {"modelId", "position", "rotation", "scale"} <= body["objects"][0].keys()


def test_ai_draft_drops_models_that_are_not_in_the_library() -> None:
    reply = (
        '{"version":1,"duration":12,"camera":"front","objects":['
        '{"id":"a","kind":"model","modelId":7,"position":[0,0,0],"rotation":[0,0,0],"scale":1},'
        '{"id":"b","kind":"model","modelId":99,"position":[1,0,0],"rotation":[0,0,0],"scale":1}],'
        '"events":[{"t":1,"action":"show","target":"a"},{"t":2,"action":"show","target":"b"},{"t":30,"action":"show","target":"a"}]}'
    )
    llm = AnthropicLLM(
        "k",
        "m",
        client=httpx.Client(
            transport=httpx.MockTransport(
                lambda r: httpx.Response(200, json={"content": [{"type": "text", "text": reply}]})
            )
        ),
    )
    from app.scenes import ai_draft

    doc = ai_draft(llm, SceneDraftRequest.model_validate(REQ))
    assert [o.id for o in doc.objects] == ["a"]
    assert [(e.t, e.target) for e in doc.events] == [(1, "a")]


def test_look_check_sends_the_views_as_images() -> None:
    seen = {}

    def handler(request: httpx.Request) -> httpx.Response:
        import json

        content = json.loads(request.content)["messages"][0]["content"]
        seen["images"] = [c for c in content if c["type"] == "image"]
        return httpx.Response(
            200,
            json={
                "content": [
                    {
                        "type": "text",
                        "text": '{"verdict":"doubtful","notes":"Too thick for a thin lens","issues":["thickness"]}',
                    }
                ]
            },
        )

    llm = AnthropicLLM("k", "m", client=httpx.Client(transport=httpx.MockTransport(handler)))
    r = look_check(llm, LookCheckRequest(name="convex lens", views={"front": "AAA", "side": "BBB"}))
    assert r.verdict == "doubtful" and len(seen["images"]) == 2
    assert seen["images"][0]["source"]["media_type"] == "image/png"


def test_look_check_offline_says_not_checked() -> None:
    body = client.post("/v1/models/look-check", json={"name": "lens", "views": {}}).json()
    assert body["verdict"] == "not_checked"


@pytest.mark.skipif(not renderer_available(), reason="scene engine bundle or Chromium not available")
def test_turntable_renders_four_png_views() -> None:
    res = client.post("/v1/models/turntable", files={"file": ("lens.glb", lens_model())})
    assert res.status_code == 200, res.text
    views = res.json()
    assert list(views) == ["front", "side", "top", "three_quarter"]
    for data in views.values():
        png = base64.b64decode(data)
        assert png[:8] == b"\x89PNG\r\n\x1a\n" and len(png) > 1000


def test_teaching_scene_objects_round_trip():
    """Sprint 18A: board, slide, equation and graph objects and graph "set" events survive the schema."""
    from app.scenes import SceneDocOut

    doc = SceneDocOut.model_validate(
        {
            "version": 1,
            "duration": 20,
            "camera": "front",
            "objects": [
                {
                    "id": "b",
                    "kind": "board",
                    "position": [0, 1, 0],
                    "width": 3.5,
                    "title": "Find v",
                    "steps": [
                        {"t": 1, "text": "\\frac{1}{v} - \\frac{1}{u} = \\frac{1}{f}", "math": True},
                        {"t": 6, "text": "v = +15 cm", "highlight": True},
                    ],
                },
                {
                    "id": "g",
                    "kind": "graph",
                    "position": [2, 0, 0],
                    "width": 3,
                    "height": 2,
                    "x": [0, 5],
                    "y": [0, 25],
                    "expr": "k*x^2",
                    "param": {"name": "k", "value": 1},
                },
            ],
            "events": [{"t": 10, "action": "set", "target": "g", "value": 2}],
        }
    )
    out = doc.model_dump(by_alias=True, exclude_none=True)
    assert out["objects"][0]["steps"][1] == {"t": 6, "text": "v = +15 cm", "highlight": True}
    assert out["objects"][1]["param"] == {"name": "k", "value": 1}
    assert out["events"][0] == {"t": 10, "action": "set", "target": "g", "value": 2}
