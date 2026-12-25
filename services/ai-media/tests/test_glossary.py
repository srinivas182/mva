from fastapi.testclient import TestClient

from app.glossary import GlossaryRequest, glossary_prompt
from app.main import app


def test_offline_glossary_skips_terms_already_there():
    body = {"subject": "Physics", "chapter": "Ray optics", "avoid": ["Refraction"]}
    r = TestClient(app).post("/v1/glossary/draft", json=body)
    assert r.status_code == 200, r.text
    terms = r.json()["terms"]
    assert [t["term_en"] for t in terms] == ["Focal length"]
    assert terms[0]["term_kn"]


def test_prompt_asks_for_karnataka_textbook_terms():
    p = glossary_prompt(GlossaryRequest(subject="Biology", chapter="Cell", topics=["Organelles"]))
    assert "Karnataka state textbooks" in p and "expert will check" in p
