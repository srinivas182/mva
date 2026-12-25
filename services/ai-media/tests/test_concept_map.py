from fastapi.testclient import TestClient

from app.concept_map import ConceptMap, ConceptMapRequest, Link, clean
from app.main import app

TOPICS = [{"id": 3, "title": "Reflection"}, {"id": 4, "title": "Refraction"}, {"id": 5, "title": "Lenses"}]
REQ = {"subject": "Physics", "chapter": "Ray optics", "topics": TOPICS}


def test_offline_map_links_topics_in_order():
    r = TestClient(app).post("/v1/chapters/concept-map", json=REQ)
    assert r.status_code == 200, r.text
    assert [(x["source"], x["target"]) for x in r.json()["links"]] == [(3, 4), (4, 5)]


def test_clean_drops_unknown_self_and_duplicate_links():
    req = ConceptMapRequest(**REQ)
    links = [(3, 4, "a"), (3, 4, "b"), (4, 4, "c"), (9, 5, "d")]
    out = clean(req, ConceptMap(links=[Link(source=s, target=t, label=x) for s, t, x in links]))
    assert [(x.source, x.target) for x in out.links] == [(3, 4)]
