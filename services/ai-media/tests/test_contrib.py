"""Contributor uploads (Sprint 13): sheets split into questions exactly as written, and the quality report."""

import io
import zipfile

from fastapi.testclient import TestClient

from app.ai.llm import LLMError
from app.ai.schemas import TopicContext
from app.contrib import AssessRequest, DraftOption, DraftQuestion, assess, parse_questions_text
from app.main import app

client = TestClient(app)

SHEET = """Physics sheet — lenses
1. An object is 30 cm from a convex lens of focal length 10 cm. Where is the image?
(A) 15 cm   (B) 20 cm   (C) 30 cm   (D) 60 cm
Answer: A
Hint: Use 1/v - 1/u = 1/f with signs.
Solution: 1/v = 1/10 - 1/30
2. 1/v = 2/30, so v = 15 cm
2. Which of these are true for a concave lens?
A) It always forms a virtual image
B) It can form a real image
C) Its power is negative
D) Its focal length is positive
Ans: A, C
3. Find the power of a lens of focal length 25 cm (in dioptre).
Answer: 4
4. A ray passes through the optical centre as shown in the figure. What happens?
(A) bends (B) goes straight
"""


def test_typed_sheet_is_split_exactly_as_written():
    qs = parse_questions_text(SHEET)
    assert len(qs) == 4
    one, two, three, four = qs
    assert one.answer_type == "single" and [o.label for o in one.options] == ["A", "B", "C", "D"]
    assert [o.is_correct for o in one.options] == [True, False, False, False]
    assert one.hints == ["Use 1/v - 1/u = 1/f with signs."]
    assert one.solution_steps == ["1/v = 1/10 - 1/30", "2. 1/v = 2/30, so v = 15 cm"]  # a working step, not question 2
    assert two.answer_type == "multiple" and [o.label for o in two.options if o.is_correct] == ["A", "C"]
    assert three.answer_type == "integer" and three.numerical_answer == 4 and not three.options
    assert four.has_figure and four.needs_review and four.review_reason == "No answer given"
    assert not any(o.is_correct for o in four.options)  # never invented


def test_parse_endpoint_reads_text_word_and_notes():
    r = client.post("/v1/contrib/parse", data={"kind": "questions", "text": SHEET})
    assert r.status_code == 200, r.text
    assert len(r.json()["questions"]) == 4

    doc = io.BytesIO()
    with zipfile.ZipFile(doc, "w") as z:
        body = "".join(f"<w:p><w:r><w:t>{line}</w:t></w:r></w:p>" for line in SHEET.splitlines())
        z.writestr("word/document.xml", f"<w:document><w:body>{body}</w:body></w:document>")
    r = client.post("/v1/contrib/parse", data={"kind": "questions"}, files={"file": ("sheet.docx", doc.getvalue())})
    assert r.status_code == 200, r.text
    assert len(r.json()["questions"]) == 4

    notes = (
        "Lenses\nTrap: Sign of u | students measure from the object | measure from the lens\n"
        "Q: Unit of power?\nA: Dioptre"
    )
    r = client.post("/v1/contrib/parse", data={"kind": "notes", "text": notes})
    out = r.json()
    assert out["traps"][0]["trap"] == "Sign of u" and out["traps"][0]["how_to_avoid"] == "measure from the lens"
    assert out["flashcards"] == [{"front": "Unit of power?", "back": "Dioptre"}]

    assert client.post("/v1/contrib/parse", data={"kind": "questions", "text": "  "}).status_code == 422
    bad = client.post("/v1/contrib/parse", data={"kind": "questions"}, files={"file": ("x.docx", b"not a zip")})
    assert bad.status_code == 422


def ctx() -> dict:
    return {
        "exam_code": "neet-ug",
        "exam_name": "NEET UG",
        "subject": "Physics",
        "unit": "Optics",
        "topic": "Lenses",
        "unit_text": "Lens formula",
    }


def test_assess_keeps_the_contributors_question_and_marks_what_was_added():
    q = parse_questions_text(SHEET)[0].model_dump()
    r = client.post("/v1/contrib/assess", json={"context": ctx(), "question": q})
    assert r.status_code == 200, r.text
    out = r.json()
    assert out["completed"]["stem"] == q["stem"]
    assert [o["text"] for o in out["completed"]["options"]] == [o["text"] for o in q["options"]]
    assert out["completed"]["hints"] == q["hints"]  # teacher's own hint kept
    assert "why each wrong option tempts" in out["added"] and "hints" not in out["added"]
    assert out["copy_check"]["likely_copied"] is False


def test_copied_material_is_flagged():
    q = {"stem": "Allen DPP 12: find the focal length", "options": [], "numerical_answer": 10, "answer_type": "integer"}
    out = client.post("/v1/contrib/assess", json={"context": ctx(), "question": q}).json()
    assert out["copy_check"]["likely_copied"] is True and "Allen" in out["copy_check"]["reason"]


class FakeLLM:
    offline = False
    name = "fake"

    def __init__(self, reply):
        self.reply = reply

    def json(self, system, prompt, schema, max_tokens=4000, images=None):
        if isinstance(self.reply, Exception):
            raise self.reply
        return schema.model_validate(self.reply)


def test_online_assess_fills_only_the_gaps():
    q = DraftQuestion(
        stem="Power of a 50 cm lens?",
        options=[DraftOption(label="A", text="2 D", is_correct=True), DraftOption(label="B", text="0.5 D")],
    )
    llm = FakeLLM(
        {
            "why_tempting": {"B": "Forgot to convert cm to m"},
            "hints": ["P = 1/f"],
            "solution_steps": ["f = 0.5 m", "P = 2 D"],
            "concept": "Power",
            "level": 2,
            "likely_copied": False,
            "clarity": ["Say convex or concave"],
        }
    )
    out = assess(llm, AssessRequest(context=TopicContext(**ctx()), question=q))
    assert out.completed.stem == q.stem and out.completed.options[1].why_tempting == "Forgot to convert cm to m"
    assert out.level == 2 and out.completed.solution_steps == ["f = 0.5 m", "P = 2 D"]
    assert out.clarity == ["Say convex or concave"]
    try:
        assess(FakeLLM(LLMError("down")), AssessRequest(context=TopicContext(**ctx()), question=q))
        raise AssertionError("expected the provider error to surface")
    except LLMError:
        pass
