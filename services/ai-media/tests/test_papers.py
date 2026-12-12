"""Past-paper extraction and answer keys."""

from fastapi.testclient import TestClient

from app.main import app
from app.text_checks import extract_questions, parse_answer_key

PAPER = """NEET (UG) 2024
1. A convex lens of focal length 20 cm forms a real image twice the size of the object. The object distance is
(1) 30 cm (2) 10 cm (3) 40 cm (4) 15 cm
2. Which organelle is called the powerhouse of the cell?
(1) Ribosome (2) Mitochondrion
(3) Golgi body (4) Lysosome
3. See figure
4. The SI unit of power of a lens is
(A) metre (B) dioptre (C) watt (D) joule
"""


def test_extracts_numbered_questions_with_options() -> None:
    qs = extract_questions(PAPER)
    assert [q.number for q in qs] == [1, 2, 3, 4]
    assert qs[1].options == ["Ribosome", "Mitochondrion", "Golgi body", "Lysosome"]
    assert qs[3].options[1] == "dioptre"
    assert qs[2].needs_review and "short" in qs[2].review_reason


def test_options_numbered_like_questions_do_not_start_new_questions() -> None:
    qs = extract_questions(
        "1. First question text here?\n2. Second question text here?\n2. stray\n3. Third question here?"
    )
    assert [q.number for q in qs] == [1, 2, 3]


def test_answer_key_pairs() -> None:
    assert parse_answer_key("Q.No Ans 1 (1) 2 2 3 4 4 B 99 1", total=4) == {1: "1", 2: "2", 3: "4", 4: "B"}


def test_upload_rejects_non_pdf() -> None:
    res = TestClient(app).post("/v1/syllabus/parse", files={"file": ("x.pdf", b"hello", "application/pdf")})
    assert res.status_code == 422
