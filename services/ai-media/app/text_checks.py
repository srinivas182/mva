"""Rule-based checks that need no AI model: readability and past-paper question extraction."""

from __future__ import annotations

import re

from pydantic import BaseModel, Field


class Readability(BaseModel):
    words: int
    sentences: int
    avg_sentence_words: float
    flesch_reading_ease: float
    ok: bool
    issues: list[str] = Field(default_factory=list)


def _syllables(word: str) -> int:
    word = word.lower()
    groups = re.findall(r"[aeiouy]+", word)
    n = len(groups) - (1 if word.endswith("e") and len(groups) > 1 else 0)
    return max(1, n)


def readability(text: str, max_avg_sentence_words: float = 25, min_reading_ease: float = 30) -> Readability:
    """Flesch reading ease and sentence length. Students read in English as a second language,
    so long sentences are flagged for the reviewer (formulas and numbers are ignored)."""
    prose = re.sub(r"\$[^$]*\$|`[^`]*`", " ", text)
    sentences = [s for s in re.split(r"[.!?]+\s|\n+", prose) if re.search(r"[A-Za-z]{2,}", s)]
    words = re.findall(r"[A-Za-z][A-Za-z'-]*", prose)
    if not words:
        return Readability(words=0, sentences=0, avg_sentence_words=0, flesch_reading_ease=100, ok=True)
    n_sent = max(1, len(sentences))
    avg = len(words) / n_sent
    fre = 206.835 - 1.015 * avg - 84.6 * (sum(_syllables(w) for w in words) / len(words))
    issues = []
    if avg > max_avg_sentence_words:
        issues.append(f"Sentences average {avg:.0f} words; under {max_avg_sentence_words:.0f} is easier for students.")
    if fre < min_reading_ease:
        issues.append("Simpler everyday words would help where the science allows.")
    return Readability(
        words=len(words),
        sentences=n_sent,
        avg_sentence_words=round(avg, 1),
        flesch_reading_ease=round(fre, 1),
        ok=not issues,
        issues=issues,
    )


# ------------------------------------------------------------------ past papers


class ExtractedQuestion(BaseModel):
    number: int
    stem: str
    options: list[str] = Field(default_factory=list)
    answer: str | None = None
    needs_review: bool = False
    review_reason: str | None = None


QUESTION_START = re.compile(r"^\s*(?:Q(?:uestion)?\s*\.?\s*(?:No\.?)?\s*)?(\d{1,3})\s*[.):]\s+(.*)$", re.I)
OPTION = re.compile(r"\(\s*([1-4]|[A-Da-d])\s*\)\s*")


def extract_questions(text: str) -> list[ExtractedQuestion]:
    """Split paper text into numbered questions with options in (1)-(4) or (A)-(D) form.

    Numbers must increase by one so option lists like ``1.`` inside a question are not taken
    as new questions. Questions whose text is too short or whose options are missing usually
    contain diagrams or equations as images and are flagged for HQ to complete by hand.
    """
    blocks: list[tuple[int, list[str]]] = []
    expected = 1
    for raw in text.splitlines():
        line = raw.strip()
        if not line:
            continue
        m = QUESTION_START.match(line)
        if m and int(m.group(1)) == expected:
            blocks.append((expected, [m.group(2)]))
            expected += 1
        elif blocks:
            blocks[-1][1].append(line)
    out: list[ExtractedQuestion] = []
    for number, lines in blocks:
        body = " ".join(lines)
        parts = OPTION.split(body)
        stem = parts[0].strip()
        options = [parts[i + 1].strip() for i in range(1, len(parts) - 1, 2)][:4]
        reason = None
        if len(stem) < 15:
            reason = "Question text too short — probably an image or equation"
        elif len(options) not in (0, 4):
            reason = f"Found {len(options)} options instead of 4"
        out.append(
            ExtractedQuestion(
                number=number, stem=stem, options=options, needs_review=reason is not None, review_reason=reason
            )
        )
    return out


KEY_PAIR = re.compile(r"(?<![\d.])(\d{1,3})\s*[.):\-–]?\s*\(?\s*([1-4]|[A-D]|-?\d+(?:\.\d+)?)\s*\)?(?=\s|$)")


def parse_answer_key(text: str, total: int) -> dict[int, str]:
    """Read "question number → answer" pairs from an answer-key text. Keeps the first answer
    for each number in 1..total; HQ confirms the result before it is used."""
    answers: dict[int, str] = {}
    for m in KEY_PAIR.finditer(text):
        n = int(m.group(1))
        if 1 <= n <= total and n not in answers:
            answers[n] = m.group(2)
    return answers
