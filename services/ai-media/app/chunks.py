"""Sprint 18B: the topic video set, in six short chunks.

Each chunk is a lesson script (scenes of narration, what is on screen, models needed and a "now you
try" question) of one kind. Scenes are 60-90 seconds and teach one idea each; calculations go on a
board, step by step, so the scene engine can show the working as the voice says it.
"""

from __future__ import annotations

from typing import Literal

from pydantic import BaseModel, Field

from app.ai import prompts
from app.ai.llm import LLM
from app.ai.schemas import TopicContext
from app.ai.service import SAMPLE

Kind = Literal["concept", "examiner", "solve", "tricks", "traps", "recap"]

# Target length (minutes) and scene count for each chunk, agreed with Srini on 25 Dec 2026.
PLAN: dict[str, tuple[str, int, int]] = {
    "concept": ("8-12 minutes", 6, 10),
    "examiner": ("about 3 minutes", 2, 4),
    "solve": ("2-4 minutes", 2, 4),
    "tricks": ("2-3 minutes", 2, 3),
    "traps": ("3-4 minutes", 3, 5),
    "recap": ("about 60 seconds", 1, 2),
}

BRIEF = {
    "concept": "Teach the idea from the ground up: an exam hook first (why it matters, how it is asked), then build "
    "it one idea per scene with a 3D scene or a board, and a 'now you try' question after every scene.",
    "examiner": "Think like the paper setter: what gets asked on this topic, the twists examiners add, how marks are "
    "lost, and how to read such a question in the first 10 seconds.",
    "solve": "Solve one typical question of the given question type with the student, step by step on a board. Pause "
    "before each step and ask the student to predict it ('What do we write next?'). End with the answer highlighted "
    "and one sentence on when this method works.",
    "tricks": "Shortcuts and time savers that are always correct for this topic, each shown on a board with a "
    "check that it gives the same answer as the full method.",
    "traps": "The common mistakes: for each trap, show a student making it on the board, why it feels right, then the "
    "fix. Use the traps listed.",
    "recap": "A 60-second recap for revision night: the key ideas, the one formula, and the biggest trap.",
}


class ChunkScene(BaseModel):
    order: int
    narration: str = Field(min_length=10)
    visual: str = Field(description="What appears on screen; name 3D models, a board, a slide or a graph")
    models_needed: list[str] = Field(default_factory=list)
    board_steps: list[str] = Field(default_factory=list, description="Lines of working, in the order spoken")
    checkpoint_question: str | None = None


class ChunkRequest(BaseModel):
    context: TopicContext
    kind: Kind
    pattern: dict | None = None  # {"name", "description", "example_stem"} for solve-with-me
    traps: list[dict] = Field(default_factory=list)
    examiner_card: dict | None = None


class Chunk(BaseModel):
    kind: Kind
    title: str
    scenes: list[ChunkScene] = Field(min_length=1)


def offline_chunk(req: ChunkRequest) -> Chunk:
    """A clearly marked sample so the pipeline runs without an AI key."""
    t = req.context.topic
    what = req.pattern["name"] if req.kind == "solve" and req.pattern else t
    _, lo, _ = PLAN[req.kind]
    title = {
        "concept": t,
        "examiner": f"How {t} is asked",
        "solve": f"Solve with me: {what}",
        "tricks": f"Tricks for {t}",
        "traps": f"Traps in {t}",
        "recap": f"60-second recap: {t}",
    }[req.kind]
    scenes = [
        ChunkScene(
            order=i + 1,
            narration=f"{SAMPLE} Scene {i + 1} of the {req.kind} chunk on {what}.",
            visual="Board with the working" if req.kind in ("solve", "tricks", "traps") else "Title and key idea",
            board_steps=["Write what is given", "Choose the formula", "Put in the values", "Answer"]
            if req.kind in ("solve", "tricks", "traps")
            else [],
            checkpoint_question=None if req.kind == "recap" else f"Quick check on {what}?",
        )
        for i in range(lo)
    ]
    return Chunk(kind=req.kind, title=title, scenes=scenes)


def chunk_prompt(req: ChunkRequest) -> str:
    length, lo, hi = PLAN[req.kind]
    extra = ""
    if req.kind == "solve" and req.pattern:
        extra = (
            f"\nQuestion type: {req.pattern.get('name')} — {req.pattern.get('description', '')}\n"
            f"Example: {req.pattern.get('example_stem', '')}"
        )
    if req.kind == "traps" and req.traps:
        extra = "\nTraps:\n" + "\n".join(f"- {x.get('trap')}: {x.get('how_to_avoid', '')}" for x in req.traps[:6])
    if req.kind == "examiner" and req.examiner_card:
        extra = "\nExaminer notes: " + "; ".join(req.examiner_card.get("what_gets_asked", [])[:6])
    return (
        f"{prompts.context_block(req.context)}{extra}\n\n"
        f"Write the '{req.kind}' chunk of this topic's video set: {length}, {lo}-{hi} scenes of 60-90 seconds each.\n"
        f"{BRIEF[req.kind]}\n"
        "Rules: one idea per scene; warm, clear spoken English a Class 12 student in a village school follows easily; "
        "put every calculation in board_steps, one line per spoken step, using x^2, v_0 and \\frac{a}{b}; name any 3D "
        "models generically; a checkpoint_question after each scene except in the recap; no avatar or face; "
        "the AI teacher speaks as themselves and never claims to be the historical scholar."
    )


def make_chunk(llm: LLM, req: ChunkRequest) -> Chunk:
    if llm.offline:
        return offline_chunk(req)
    out = llm.json(prompts.SYSTEM, chunk_prompt(req), Chunk, max_tokens=6000)
    out.kind = req.kind
    for i, s in enumerate(out.scenes):
        s.order = i + 1
    return out
