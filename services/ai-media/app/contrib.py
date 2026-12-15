"""Contributor uploads (Sprint 13).

Teachers and subject experts send question sheets and notes as text, PDF, Word or a photo.
``parse`` splits them into draft items exactly as written (never inventing an answer);
``assess`` writes the quality report for one question: it completes what the contributor left
out (hints, a worked solution, why each wrong option tempts), estimates the level and looks
for signs that the question was copied from a coaching institute's material.

The contributor's stem, options and answer are never changed by the AI: only the missing
teaching parts are filled in, and HQ sees exactly what was added.
"""

from __future__ import annotations

import io
import re
import zipfile
from typing import Literal

from pydantic import BaseModel, Field

from app.ai.llm import LLM
from app.ai.schemas import AnswerType, Flashcard, Level, Option, Question, TopicContext, Trap

SAMPLE = "[Offline sample — connect an AI provider to complete this]"


class DraftOption(BaseModel):
    label: str
    text: str
    is_correct: bool = False
    why_tempting: str | None = None


class DraftQuestion(BaseModel):
    stem: str
    answer_type: AnswerType = "single"
    options: list[DraftOption] = Field(default_factory=list)
    numerical_answer: float | None = None
    tolerance: float | None = None
    hints: list[str] = Field(default_factory=list)
    solution_steps: list[str] = Field(default_factory=list)
    has_figure: bool = False
    needs_review: bool = False
    review_reason: str | None = None


class ParseResponse(BaseModel):
    questions: list[DraftQuestion] = Field(default_factory=list)
    traps: list[Trap] = Field(default_factory=list)
    flashcards: list[Flashcard] = Field(default_factory=list)
    notes_markdown: str = ""
    source_text_chars: int = 0


class CopyCheck(BaseModel):
    likely_copied: bool
    reason: str


class AssessRequest(BaseModel):
    context: TopicContext
    question: DraftQuestion


class AssessResponse(BaseModel):
    completed: Question
    added: list[str] = Field(default_factory=list, description="What the AI filled in, for HQ")
    level: Level
    copy_check: CopyCheck
    clarity: list[str] = Field(default_factory=list)


class _LlmAssess(BaseModel):
    """What the model returns; merged onto the contributor's own question."""

    why_tempting: dict[str, str] = Field(default_factory=dict, description="Option label -> misconception")
    hints: list[str] = Field(default_factory=list)
    solution_steps: list[str] = Field(default_factory=list)
    concept: str = ""
    estimated_seconds: int = 90
    level: Level = 3
    likely_copied: bool = False
    copy_reason: str = ""
    clarity: list[str] = Field(default_factory=list)


Kind = Literal["questions", "notes"]

# ------------------------------------------------------------------------------ text from files


def docx_text(data: bytes) -> str:
    """Plain text of a .docx (paragraphs in order), without extra libraries."""
    with zipfile.ZipFile(io.BytesIO(data)) as z:
        xml = z.read("word/document.xml").decode("utf8", "replace")
    xml = re.sub(r"</w:p>", "\n", xml)
    xml = re.sub(r"<w:tab/>", "\t", xml)
    text = re.sub(r"<[^>]+>", "", xml)
    for a, b in (("&amp;", "&"), ("&lt;", "<"), ("&gt;", ">"), ("&quot;", '"'), ("&apos;", "'")):
        text = text.replace(a, b)
    return text


# ------------------------------------------------------------------------------ rule-based parser

_Q = re.compile(r"^\s*(?:Q(?:uestion)?\.?\s*)?(\d{1,3})\s*[.):]\s+(.*\S)\s*$", re.I)
_OPT = re.compile(r"^\s*\(?([A-Da-d])[.)]\s*(.*\S)\s*$")
_INLINE_OPTS = re.compile(r"\(([A-Da-d])\)\s*([^()]+?)(?=\s*\([A-Da-d]\)|$)")
_ANS = re.compile(r"^\s*(?:Answer|Ans|Key|Correct)\s*[:.\-]\s*(.+?)\s*$", re.I)
_HINT = re.compile(r"^\s*Hint\s*[:.\-]\s*(.+?)\s*$", re.I)
_SOL = re.compile(r"^\s*(?:Solution|Explanation|Sol)\s*[:.\-]\s*(.*?)\s*$", re.I)
_FIG = re.compile(r"\b(figure|fig\.|diagram|graph shown|shown below|as shown)\b", re.I)


def _answer(q: DraftQuestion, raw: str) -> None:
    letters = sorted({c.upper() for c in re.findall(r"\b([A-Da-d])\b", raw)})
    if q.options and letters:
        for o in q.options:
            o.is_correct = o.label in letters
        q.answer_type = "multiple" if len(letters) > 1 else "single"
        return
    num = re.search(r"-?\d+(?:\.\d+)?", raw)
    if num and not q.options:
        value = float(num.group(0))
        q.numerical_answer = value
        q.answer_type = "integer" if value.is_integer() and "." not in num.group(0) else "numerical"


def _finish(q: DraftQuestion, saw_answer: bool) -> DraftQuestion:
    q.has_figure = bool(_FIG.search(q.stem))
    if q.options and not any(o.is_correct for o in q.options):
        q.needs_review, q.review_reason = True, "No answer given"
    elif not q.options and q.numerical_answer is None:
        q.needs_review, q.review_reason = True, "No options and no numerical answer found"
    elif not saw_answer:
        q.needs_review, q.review_reason = True, "No answer given"
    if q.options and len(q.options) < 2:
        q.needs_review, q.review_reason = True, "Fewer than two options"
    return q


def parse_questions_text(text: str) -> list[DraftQuestion]:
    """Splits a typed sheet into questions: '1. stem', '(A) option', 'Answer: B', 'Hint:', 'Solution:'."""
    out: list[DraftQuestion] = []
    cur: DraftQuestion | None = None
    saw_answer = False
    field: str = "stem"
    number = 0
    for raw in text.splitlines():
        line = raw.rstrip()
        if not line.strip():
            continue
        m = _Q.match(line)
        # Inside a solution, "2. ..." is a step unless it is the next question's number.
        # (and a working line with "=" is always a step).
        if m and (field not in ("solution", "hint") or (int(m.group(1)) == number + 1 and "=" not in line)):
            if cur:
                out.append(_finish(cur, saw_answer))
            cur, saw_answer, field, number = DraftQuestion(stem=m.group(2)), False, "stem", int(m.group(1))
            continue
        if cur is None:
            continue
        if a := _ANS.match(line):
            _answer(cur, a.group(1))
            saw_answer, field = True, "answer"
            continue
        if h := _HINT.match(line):
            cur.hints.append(h.group(1))
            field = "hint"
            continue
        if s := _SOL.match(line):
            if s.group(1):
                cur.solution_steps.append(s.group(1))
            field = "solution"
            continue
        if field in ("stem", "option") and len(inline := _INLINE_OPTS.findall(line)) >= 2:
            cur.options.extend(DraftOption(label=k.upper(), text=v.strip()) for k, v in inline)
            field = "option"
            continue
        if field in ("stem", "option") and (o := _OPT.match(line)):
            cur.options.append(DraftOption(label=o.group(1).upper(), text=o.group(2)))
            field = "option"
            continue
        if field == "solution":
            cur.solution_steps.append(line.strip())
        elif field == "hint":
            cur.hints.append(line.strip())
        elif field == "stem":
            cur.stem = f"{cur.stem} {line.strip()}"
        elif field == "option" and cur.options:
            cur.options[-1].text = f"{cur.options[-1].text} {line.strip()}"
    if cur:
        out.append(_finish(cur, saw_answer))
    return out


def parse_notes_text(text: str) -> ParseResponse:
    """Teacher notes: 'Trap: ... | why ... | avoid ...' lines and 'Q: ... / A: ...' flashcards; all of it as notes."""
    traps: list[Trap] = []
    cards: list[Flashcard] = []
    front: str | None = None
    for raw in text.splitlines():
        line = raw.strip()
        if m := re.match(r"^(?:Trap|Mistake)\s*[:\-]\s*(.+)$", line, re.I):
            parts = [p.strip() for p in m.group(1).split("|")]
            traps.append(
                Trap(
                    trap=parts[0],
                    why_students_fall=parts[1] if len(parts) > 1 else "",
                    how_to_avoid=parts[2] if len(parts) > 2 else "",
                )
            )
        elif m := re.match(r"^Q\s*[:\-]\s*(.+)$", line, re.I):
            front = m.group(1)
        elif (m := re.match(r"^A\s*[:\-]\s*(.+)$", line, re.I)) and front:
            cards.append(Flashcard(front=front, back=m.group(1)))
            front = None
    return ParseResponse(traps=traps, flashcards=cards, notes_markdown=text.strip()[:20000])


# ------------------------------------------------------------------------------ AI operations

PARSE_SYSTEM = (
    "You read question sheets and notes sent by Indian NEET/JEE teachers. Copy every question exactly as "
    "written, with its options and the teacher's answer. Never invent or correct an answer: when the sheet "
    "has no answer for a question, leave every option is_correct false and set needs_review with the reason. "
    "Mark has_figure when the question needs a diagram, graph or picture."
)


def parse(llm: LLM, kind: Kind, text: str, image: tuple[str, str] | None = None) -> ParseResponse:
    if llm.offline or (not image and kind == "questions" and parse_questions_text(text)):
        # The typed layout is read exactly by rules (cheaper and never invents); AI reads messy sheets and photos.
        if kind == "notes":
            out = parse_notes_text(text)
        else:
            out = ParseResponse(questions=parse_questions_text(text))
            if image and not out.questions:
                out.notes_markdown = f"{SAMPLE} The photo would be read here."
        out.source_text_chars = len(text)
        return out
    what = (
        "Split this into questions."
        if kind == "questions"
        else "Pull out the traps (trap, why students fall, how to avoid), flashcards and clean notes in Markdown."
    )
    prompt = f"{what}\n\n{'The sheet is in the photo.' if image else 'Sheet:'}\n{text[:30000]}"
    out = llm.json(PARSE_SYSTEM, prompt, ParseResponse, max_tokens=8000, images=[image] if image else None)
    for q in out.questions:  # the model may not invent answers either
        if q.options and not any(o.is_correct for o in q.options):
            q.needs_review, q.review_reason = True, q.review_reason or "No answer given"
    out.source_text_chars = len(text)
    return out


_COPY_MARKS = re.compile(
    r"(©|\(c\)\s*\d{4}|all rights reserved|\ballen\b|\baakash\b|\bresonance\b|\bfiitjee\b|\bphysics\s*wallah\b|"
    r"\bpw\b|\bmotion\b\s+(?:iit|kota)|\bdpp\b|\bmodule\b|\bsheet\s*(?:no|#)|\bvidyamandir\b|\bnarayana\b|\bsri\s*chaitanya\b)",
    re.I,
)


def copy_marks(text: str) -> str | None:
    m = _COPY_MARKS.search(text)
    return m.group(0) if m else None


def _keep_own(q: DraftQuestion) -> Question:
    """The contributor's own stem, options and answer, as a full question with gaps marked."""
    return Question(
        pattern_code="contributed",
        level=3,
        answer_type=q.answer_type,
        stem=q.stem,
        options=[
            Option(
                label=o.label,
                text=o.text,
                is_correct=o.is_correct,
                why_tempting=None if o.is_correct else (o.why_tempting or f"{SAMPLE} why {o.label} tempts"),
            )
            for o in q.options
        ],
        numerical_answer=q.numerical_answer,
        tolerance=q.tolerance,
        hints=q.hints or [f"{SAMPLE} hint"],
        solution_steps=q.solution_steps or [f"{SAMPLE} worked solution"],
    )


def _offline_level(q: DraftQuestion) -> Level:
    words = len(q.stem.split())
    return 1 if words < 12 else 2 if words < 25 else 3 if words < 45 else 4


def assess(llm: LLM, req: AssessRequest) -> AssessResponse:
    q = req.question
    if (q.options and not any(o.is_correct for o in q.options)) or (not q.options and q.numerical_answer is None):
        raise ValueError("The question has no answer yet; the contributor adds it first.")
    added: list[str] = []
    if q.options and any(not o.is_correct and not o.why_tempting for o in q.options):
        added.append("why each wrong option tempts")
    if not q.hints:
        added.append("hints")
    if not q.solution_steps:
        added.append("worked solution")
    marks = copy_marks(" ".join([q.stem, *[o.text for o in q.options], *q.solution_steps]))
    completed = _keep_own(q)
    if llm.offline:
        completed.concept, completed.level = SAMPLE, _offline_level(q)
        return AssessResponse(
            completed=completed,
            added=added,
            level=completed.level,
            copy_check=CopyCheck(
                likely_copied=marks is not None,
                reason=f"Mentions “{marks}”" if marks else "No signs of copied material",
            ),
        )
    opts = "\n".join(f"{o.label}. {o.text}{' (correct)' if o.is_correct else ''}" for o in q.options)
    answer = opts or f"Answer: {q.numerical_answer}"
    prompt = (
        f"Topic: {req.context.subject} / {req.context.unit} / {req.context.topic}\n"
        f"A teacher sent this question. Keep it exactly as it is.\n\n{q.stem}\n{answer}\n"
        f"Teacher's hints: {q.hints or 'none'}\nTeacher's solution: {q.solution_steps or 'none'}\n\n"
        "Write what is missing: for every wrong option the misconception that makes it tempting (why_tempting, "
        "keyed by label); two short hints that do not give the answer (only if the teacher gave none); a worked "
        "solution in short steps (only if none); the concept; seconds a good student needs; the level 1-5 for "
        "NEET/JEE (1 basics, 3 typical exam, 5 beyond the exam). Say if it looks copied from a coaching "
        "institute's printed material (watermarks, module or DPP numbering, institute names) with the reason, "
        "and list anything unclear in the wording."
    )
    r = llm.json(
        "You are a careful NEET/JEE subject expert helping a fellow teacher.", prompt, _LlmAssess, max_tokens=3000
    )
    for o in completed.options:
        if not o.is_correct and not next((x.why_tempting for x in q.options if x.label == o.label), None):
            o.why_tempting = r.why_tempting.get(o.label) or "Check this option's misconception"
    if not q.hints and r.hints:
        completed.hints = r.hints
    if not q.solution_steps and r.solution_steps:
        completed.solution_steps = r.solution_steps
    completed.concept, completed.estimated_seconds, completed.level = r.concept, r.estimated_seconds, r.level
    copied = r.likely_copied or marks is not None
    reason = r.copy_reason or (f"Mentions “{marks}”" if marks else "No signs of copied material")
    return AssessResponse(
        completed=completed,
        added=added,
        level=r.level,
        copy_check=CopyCheck(likely_copied=copied, reason=reason),
        clarity=r.clarity,
    )
