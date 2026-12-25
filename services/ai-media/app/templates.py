"""Sprint 16A: propose a parametric template for a checked question.

The AI turns the question's numbers into variables with sensible ranges, writes the answer as a
formula, and writes each wrong option as the formula of the mistake behind it. MVA's own
calculator then works out every variant exactly; an expert approves the template once.
Offline mode returns the question's numbers as variables and asks the expert to write the formulas.
"""

from __future__ import annotations

import re

from pydantic import BaseModel, Field

from app.ai.llm import LLM
from app.ai.schemas import TopicContext


class TemplateVariable(BaseModel):
    name: str = Field(pattern=r"^[A-Za-z_][A-Za-z0-9_]*$")
    min: float | None = None
    max: float | None = None
    step: float | None = None
    decimals: int | None = None
    choices: list[float | str] | None = None


class Derived(BaseModel):
    name: str
    expr: str


class AnswerFormula(BaseModel):
    expr: str
    decimals: int | None = None
    unit: str = ""


class DistractorFormula(BaseModel):
    expr: str
    why_tempting: str


class ProposeRequest(BaseModel):
    context: TopicContext
    question: dict[str, object]


class TemplateProposal(BaseModel):
    stem: str
    variables: list[TemplateVariable]
    derived: list[Derived] = Field(default_factory=list)
    constraints: list[str] = Field(default_factory=list)
    answer: AnswerFormula
    distractors: list[DistractorFormula] = Field(default_factory=list)
    hints: list[str] = Field(default_factory=list)
    solution: list[str] = Field(default_factory=list)
    tolerance: float | None = None
    offline: bool = False


_NUM = re.compile(r"(?<![A-Za-z_\d.^])(\d+(?:\.\d+)?)(?!\d)(?!\.\d)")

RULES = (
    "Rules for the template. Variables appear in text as {name}; worked-out values as {=formula} or "
    "{=formula:decimals}. Formulas use + - * / ^, brackets, sqrt, cbrt, abs, ln, log (base 10), exp, sin/cos/tan "
    "(radians), sind/cosd/tand (degrees), round(x, n), min, max, pow, fact, ncr, npr, pi, and comparisons "
    "< <= > >= == != with && || for constraints. Ranges must keep the question physically and chemically "
    "realistic and at the same difficulty. Keep the wording, the skill and the level; change only the "
    "numbers (or a word from a short list of choices). Each wrong option is the formula of one real "
    "misconception, with why_tempting saying the mistake in a student's words. Hints and solution steps use "
    "the same placeholders so they stay right for every variant."
)


def _offline(req: ProposeRequest) -> TemplateProposal:
    stem = str(req.question.get("stem", ""))
    names: list[str] = []
    variables: list[TemplateVariable] = []

    def swap(m: re.Match[str]) -> str:
        v = float(m.group(1))
        name = f"x{len(names) + 1}"
        names.append(name)
        lo, hi = (v * 0.5, v * 1.5) if v else (1.0, 10.0)
        step = 1.0 if v == int(v) else round(max(abs(v) * 0.1, 0.01), 2)
        variables.append(TemplateVariable(name=name, min=round(lo, 2), max=round(hi, 2), step=step))
        return "{" + name + "}"

    templated = _NUM.sub(swap, stem)
    first = names[0] if names else "1"
    return TemplateProposal(
        stem=templated,
        variables=variables,
        answer=AnswerFormula(expr=first),
        distractors=[
            DistractorFormula(expr=f"2*{first}", why_tempting="Offline sample: write the real mistake"),
            DistractorFormula(expr=f"{first}/2", why_tempting="Offline sample: write the real mistake"),
            DistractorFormula(expr=f"{first}+1", why_tempting="Offline sample: write the real mistake"),
        ],
        hints=[str(h) for h in (req.question.get("hints") or []) if str(h) != "-"][:2],
        solution=["Offline sample: write the worked solution with {placeholders}."],
        offline=True,
    )


def propose(llm: LLM, req: ProposeRequest) -> TemplateProposal:
    q = req.question
    if q.get("answer_type") not in ("single", "numerical"):
        raise ValueError("Templates work for single-answer and numerical questions.")
    if llm.offline:
        return _offline(req)
    options = "\n".join(
        f"{o.get('label')}. {o.get('text')}{' (correct)' if o.get('is_correct') else ''}"
        f" — why tempting: {o.get('why_tempting') or '-'}"
        for o in q.get("options") or []  # type: ignore[union-attr]
    )
    prompt = (
        f"Exam: {req.context.exam_name}. Topic: {req.context.subject} / {req.context.unit} / {req.context.topic}\n"
        f"Question (level {q.get('level')}, {q.get('answer_type')}):\n{q.get('stem')}\n{options}\n"
        f"Numerical answer: {q.get('numerical_answer')}\nSolution: {q.get('solution_steps')}\n\n"
        f"Turn it into a parametric template. {RULES} "
        "For a numerical question leave distractors empty and give a tolerance."
    )
    r = llm.json(
        "You are a NEET/JEE subject expert who writes exam-quality question templates.",
        prompt,
        TemplateProposal,
        max_tokens=2500,
    )
    r.offline = False
    return r
