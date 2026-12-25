"""Sprint 20C: worked solutions for real past-paper questions, for short solve-with-me board videos.

MVA writes its own solution for each tagged past question (never a coaching institute's): a few short
board lines, each one step, ending with the answer that matches NTA's key. A check makes sure the last
line agrees with the key; anything that does not goes to HQ instead of students.
"""

from __future__ import annotations

from pydantic import BaseModel, Field

from app.ai import prompts
from app.ai.llm import LLM


class PastSolveRequest(BaseModel):
    exam: str
    subject: str
    stem: str = Field(max_length=4000)
    options: list[str] = Field(default_factory=list, max_length=6)
    answer: str = Field(max_length=200, description="NTA's final answer key")
    concept: str = ""


class PastSolution(BaseModel):
    steps: list[str] = Field(default_factory=list, max_length=8, description="One step per board line")
    trap: str = Field(default="", max_length=300, description="The tempting wrong turn, in one line")
    agrees_with_key: bool = True


def offline_solution(req: PastSolveRequest) -> PastSolution:
    first = req.concept or "the idea the question tests"
    return PastSolution(
        steps=[
            f"What is asked: {req.stem[:80]}",
            f"Use {first}.",
            "Put in the numbers with their signs.",
            f"Answer: {req.answer}",
        ],
        trap="Check signs and units before choosing.",
    )


def past_prompt(req: PastSolveRequest) -> str:
    opts = "\n".join(f"({chr(65 + i)}) {o}" for i, o in enumerate(req.options))
    return (
        f"Exam: {req.exam}. Subject: {req.subject}.\nQuestion: {req.stem}\n{opts}\nNTA's answer key: {req.answer}\n\n"
        "Write MVA's own worked solution as 3 to 7 short board lines, one step per line, like a teacher writing on a "
        "board for a rural Class 12 student. Use plain words and simple formulas (write fractions as \\frac{a}{b}, "
        "powers as x^2). The last line must state the final answer, matching the key exactly. Add 'trap': the one "
        "wrong turn most students take, in one line. Set agrees_with_key to false if you believe the key is wrong."
    )


def make_past_solution(llm: LLM, req: PastSolveRequest) -> PastSolution:
    if llm.offline:
        return offline_solution(req)
    out = llm.json(prompts.SYSTEM, past_prompt(req), PastSolution, max_tokens=1500)
    steps = [s.strip() for s in out.steps if s.strip()][:7]
    key = req.answer.strip().lower()
    agrees = out.agrees_with_key and bool(steps) and key in steps[-1].lower()
    return PastSolution(steps=steps, trap=out.trap.strip(), agrees_with_key=agrees)
