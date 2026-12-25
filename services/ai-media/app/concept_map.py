"""Sprint 19B: a chapter's concept map — how its topics connect (one short label per link).

Nodes are the chapter's own topics (by id), so the map can be coloured by the student's skill per
topic. The model only proposes links; unknown ids and self-links are dropped. Offline, topics are
linked in syllabus order.
"""

from __future__ import annotations

from pydantic import BaseModel, Field

from app.ai import prompts
from app.ai.llm import LLM


class MapTopic(BaseModel):
    id: int
    title: str


class ConceptMapRequest(BaseModel):
    subject: str
    chapter: str
    topics: list[MapTopic] = Field(min_length=1, max_length=40)


class Link(BaseModel):
    source: int
    target: int
    label: str = Field(max_length=60, description="A few words: how the first topic leads to the second")


class ConceptMap(BaseModel):
    links: list[Link] = Field(default_factory=list)


def offline_map(req: ConceptMapRequest) -> ConceptMap:
    t = req.topics
    return ConceptMap(links=[Link(source=a.id, target=b.id, label="leads to") for a, b in zip(t, t[1:], strict=False)])


def clean(req: ConceptMapRequest, out: ConceptMap) -> ConceptMap:
    ids = {t.id for t in req.topics}
    seen: set[tuple[int, int]] = set()
    links = []
    for link in out.links:
        key = (link.source, link.target)
        if link.source in ids and link.target in ids and link.source != link.target and key not in seen:
            seen.add(key)
            links.append(link)
    return ConceptMap(links=links[: 3 * len(req.topics)])


def map_prompt(req: ConceptMapRequest) -> str:
    topics = "\n".join(f"{t.id}: {t.title}" for t in req.topics)
    return (
        f"Subject: {req.subject}\nChapter: {req.chapter}\nTopics (id: title):\n{topics}\n\n"
        "Draw the chapter's concept map for a Class 11-12 student preparing for NEET/JEE: link topics where "
        "understanding one is needed for the other, or where exam questions combine them. Use only the ids "
        "given. Each label is 2-6 plain words (e.g. 'needs the sign convention', 'combined in numericals'). "
        "Keep it readable: at most three links per topic."
    )


def make_map(llm: LLM, req: ConceptMapRequest) -> ConceptMap:
    if llm.offline:
        return offline_map(req)
    return clean(req, llm.json(prompts.SYSTEM, map_prompt(req), ConceptMap, max_tokens=1500))
