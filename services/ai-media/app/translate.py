"""Sprint 24D: translating MVA's words into a language HQ adds (and filling Kannada gaps).

One call translates a batch of short texts keyed by id. Rules for the model: keep exam words
(NEET, JEE, mock, level), numbers, units, symbols, formulas, {placeholders} and Markdown exactly;
write simple, warm, student-friendly language; never add or drop meaning. Offline (no key), the
texts come back unchanged and marked so HQ sees nothing was translated.
"""

from __future__ import annotations

import re

from pydantic import BaseModel, Field

from app.ai import prompts
from app.ai.llm import LLM

LANGUAGE_NAMES = {
    "kn": "Kannada",
    "hi": "Hindi",
    "te": "Telugu",
    "ta": "Tamil",
    "ml": "Malayalam",
    "mr": "Marathi",
    "bn": "Bengali",
    "gu": "Gujarati",
    "or": "Odia",
    "pa": "Punjabi",
    "as": "Assamese",
    "ur": "Urdu",
}


class TranslateRequest(BaseModel):
    language: str = Field(min_length=2, max_length=8)
    kind: str = Field(default="ui", description="ui (app screens), question, lesson or tip")
    texts: dict[str, str] = Field(default_factory=dict)


class TranslateResponse(BaseModel):
    language: str
    texts: dict[str, str] = Field(default_factory=dict)
    offline: bool = False


PLACEHOLDER = re.compile(r"\{[^{}]+\}|\$[^$]+\$|\d+(?:\.\d+)?")


def keeps_placeholders(src: str, out: str) -> bool:
    """Every {placeholder}, $formula$ and number in the English must survive in the translation."""
    return sorted(PLACEHOLDER.findall(src)) == sorted(PLACEHOLDER.findall(out))


def translate_prompt(req: TranslateRequest) -> str:
    name = LANGUAGE_NAMES.get(req.language, req.language)
    lines = "\n".join(f"{k}: {v}" for k, v in req.texts.items())
    return (
        f"Translate each line into {name} for Class 11-12 students in India preparing for NEET/JEE ({req.kind} text).\n"
        "Rules: keep these exactly as written: NEET, JEE, mock, level, every number, unit, symbol, formula, "
        "anything in {curly braces} or $dollars$, and Markdown marks. Use the science terms used in state textbooks of "
        "that language. Simple, warm, encouraging words; never add or drop meaning. Return JSON with the same keys.\n\n"
        f"{lines}"
    )


def translate(llm: LLM, req: TranslateRequest) -> TranslateResponse:
    if llm.offline or not req.texts:
        return TranslateResponse(language=req.language, texts={}, offline=llm.offline)
    out = llm.json(prompts.SYSTEM, translate_prompt(req), TranslateResponse, max_tokens=6000)
    # A line that lost a placeholder, number or formula is dropped (it stays in English and HQ sees it).
    kept = {k: v for k, v in out.texts.items() if k in req.texts and v.strip() and keeps_placeholders(req.texts[k], v)}
    return TranslateResponse(language=req.language, texts=kept)
