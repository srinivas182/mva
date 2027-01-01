"""Sprint 28B: redraft one piece of content from staff or student feedback.

The Content Studio sends the current content (a topic-pack item, a lesson script, a question or a mind
map) with the open feedback and where it points. The model returns the whole content in the same shape
with only what the feedback asks changed, plus a short plain summary of the changes. The backend shows
both versions side by side; nothing reaches students until a person accepts it.
"""

from __future__ import annotations

import json

from pydantic import BaseModel, Field

from app.ai import prompts
from app.ai.llm import LLM, LLMError


class FeedbackNote(BaseModel):
    text: str = Field(max_length=2000)
    where: str | None = Field(default=None, max_length=200, description="e.g. 'Scene 3', 'card 2', 'option B'")


class RedraftRequest(BaseModel):
    kind: str = Field(
        max_length=40,
        description="notes, flashcards, traps, examiner_card, tips, key_formulas, lesson_script, question, mind_map",
    )
    subject: str
    topic: str
    exam: str | None = None
    current: dict
    feedback: list[FeedbackNote] = Field(min_length=1, max_length=20)


class RedraftReply(BaseModel):
    body_json: str = Field(
        description="The full revised content as a JSON object, in exactly the same shape as the current content"
    )
    summary: str = Field(max_length=600, description="One to three short sentences: what changed and why")


class Redraft(BaseModel):
    body: dict
    summary: str
    changed: bool


def redraft_prompt(req: RedraftRequest) -> str:
    notes = "\n".join(f"- {n.where + ': ' if n.where else ''}{n.text}" for n in req.feedback)
    return (
        f"Subject: {req.subject}\nTopic: {req.topic}\nExam: {req.exam or 'NEET/JEE'}\nContent kind: {req.kind}\n\n"
        f"Current content (JSON):\n{json.dumps(req.current, ensure_ascii=False)}\n\n"
        f"Feedback to address:\n{notes}\n\n"
        "Revise the content so every point of feedback is fixed. Change only what the feedback needs and "
        "anything that must change with it to stay correct; keep everything else word for word. Keep the "
        "same JSON keys and structure. If a piece of feedback is wrong, keep the content and say why in the "
        "summary. Plain, short sentences for rural Class 11-12 students; stay inside the syllabus."
    )


def clean(req: RedraftRequest, reply: RedraftReply) -> Redraft:
    try:
        body = json.loads(reply.body_json)
    except json.JSONDecodeError as e:
        raise LLMError(f"redraft was not valid JSON: {e}") from e
    if not isinstance(body, dict):
        raise LLMError("redraft was not a JSON object")
    missing = set(req.current) - set(body) - {"sample"}
    if missing:
        raise LLMError(f"redraft dropped fields: {', '.join(sorted(missing))}")
    for key in ("sample",):  # bookkeeping the model must not change
        if key in req.current:
            body[key] = req.current[key]
    return Redraft(body=body, summary=reply.summary.strip(), changed=body != req.current)


def make_redraft(llm: LLM, req: RedraftRequest) -> Redraft:
    if llm.offline:
        raise LLMError("The AI service is offline, so a redraft cannot be made now. Edit it by hand or try later.")
    return clean(req, llm.json(prompts.SYSTEM, redraft_prompt(req), RedraftReply, max_tokens=6000))
