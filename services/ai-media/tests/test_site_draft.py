"""Page builder drafts (Sprint 8B): sample text that fits the fields, themes and illustrations."""

from fastapi.testclient import TestClient

from app.main import app

client = TestClient(app)
FIELDS = {
    "title": {"type": "text", "label": "Title", "max": 20},
    "items": {
        "type": "list",
        "label": "Features",
        "min": 2,
        "max": 9,
        "item": {"title": {"type": "text", "label": "Feature", "max": 70}},
    },
    "steps": {
        "type": "list",
        "label": "Steps",
        "fixed": 4,
        "item": {"text": {"type": "textarea", "label": "Text", "max": 300}},
    },
}


def draft(**body) -> dict:
    r = client.post("/v1/ai/site-draft", json=body)
    assert r.status_code == 200, r.text
    return r.json()


def test_block_draft_fits_every_field_and_count():
    out = draft(kind="block", idea="A page for parents about fees", block_type="feature_grid", fields=FIELDS)
    assert len(out["data"]["title"]) <= 20
    assert len(out["data"]["items"]) == 2
    assert len(out["data"]["steps"]) == 4
    assert out["note"].startswith("[Sample]")


def test_theme_and_illustration_drafts():
    themes = {"ink": {"label": "Mayura ink"}, "dawn": {"label": "Gold dawn"}}
    assert draft(kind="theme", idea="A festival offer", themes=themes)["theme"] in themes
    svg = draft(kind="illustration", idea="A student studying under a tree at dawn")["svg"]
    assert svg.startswith("<svg") and "<script" not in svg


def test_unknown_kind_is_refused():
    assert client.post("/v1/ai/site-draft", json={"kind": "page", "idea": "anything"}).status_code == 422
