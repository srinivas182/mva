"""Sprint 19D: English–Kannada science glossary for a chapter.

The model drafts the words a Kannada-medium student meets in the chapter: the English term, the Kannada
term used in Karnataka textbooks (or a careful transliteration when there is none), a one-line meaning in
simple English and Kannada, and a short example. Experts approve every term before students see it.
"""

from __future__ import annotations

from pydantic import BaseModel, Field

from app.ai import prompts
from app.ai.llm import LLM


class GlossaryRequest(BaseModel):
    subject: str
    chapter: str
    topics: list[str] = Field(default_factory=list)
    avoid: list[str] = Field(default_factory=list, description="Terms already in the glossary")
    count: int = Field(default=20, ge=1, le=40)


class Term(BaseModel):
    term_en: str = Field(max_length=120)
    term_kn: str = Field(max_length=160)
    meaning_en: str = Field(max_length=300)
    meaning_kn: str = Field(max_length=400)
    example: str = Field(default="", max_length=300)


class Glossary(BaseModel):
    terms: list[Term] = Field(default_factory=list)


def offline_glossary(req: GlossaryRequest) -> Glossary:
    sample = [
        Term(
            term_en="Focal length",
            term_kn="ನಾಭಿ ದೂರ",
            meaning_en="Distance from the lens to its focus.",
            meaning_kn="ಮಸೂರದಿಂದ ನಾಭಿಯವರೆಗಿನ ದೂರ.",
            example="A convex lens of focal length 10 cm.",
        ),
        Term(
            term_en="Refraction",
            term_kn="ವಕ್ರೀಭವನ",
            meaning_en="Bending of light going from one medium to another.",
            meaning_kn="ಬೆಳಕು ಒಂದು ಮಾಧ್ಯಮದಿಂದ ಇನ್ನೊಂದಕ್ಕೆ ಹೋಗುವಾಗ ಬಾಗುವುದು.",
            example="A straw looks bent in water.",
        ),
    ]
    avoid = {a.lower() for a in req.avoid}
    return Glossary(terms=[t for t in sample if t.term_en.lower() not in avoid][: req.count])


def glossary_prompt(req: GlossaryRequest) -> str:
    return (
        f"Subject: {req.subject}\nChapter: {req.chapter}\nTopics: {', '.join(req.topics[:30])}\n"
        f"Already in the glossary (skip these): {', '.join(req.avoid[:80])}\n\n"
        f"List up to {req.count} science words from this chapter that a Kannada-medium Class 11-12 student in "
        "Karnataka must know for NEET/JEE. For each: term_en; term_kn as used in Karnataka state textbooks (if there "
        "is no standard Kannada term, write the English term in Kannada script); meaning_en in one short, simple "
        "sentence; meaning_kn in simple Kannada; example: one short line where the word is used. Be accurate: an "
        "expert will check every term."
    )


def make_glossary(llm: LLM, req: GlossaryRequest) -> Glossary:
    if llm.offline:
        return offline_glossary(req)
    out = llm.json(prompts.SYSTEM, glossary_prompt(req), Glossary, max_tokens=4000)
    avoid = {a.lower() for a in req.avoid}
    seen: set[str] = set()
    terms = []
    for t in out.terms:
        key = t.term_en.strip().lower()
        if key and key not in avoid and key not in seen:
            seen.add(key)
            terms.append(t)
    return Glossary(terms=terms[: req.count])
