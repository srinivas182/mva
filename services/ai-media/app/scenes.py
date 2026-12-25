"""AI first drafts of lesson scenes and AI look-checks of 3D models.

Scene drafts follow the shared scene format (packages/scene-engine/src/types.ts). HQ adjusts
every draft in the scene builder; experts approve the result.
"""

from __future__ import annotations

import re
from typing import Literal

from pydantic import BaseModel, Field

from app.ai import prompts
from app.ai.llm import LLM

Vec3 = tuple[float, float, float]
Preset = Literal["front", "side", "top", "three_quarter", "close_up", "orbit"]
OpticName = Literal["convex_lens", "concave_lens", "concave_mirror", "convex_mirror"]


class TimedLine(BaseModel):
    t: float = Field(ge=0)
    text: str = Field(min_length=1, max_length=200)
    math: bool | None = None
    highlight: bool | None = None


class GraphParam(BaseModel):
    name: str = "k"
    value: float = 1
    label: str | None = None


class SceneObjectOut(BaseModel):
    id: str
    kind: Literal["model", "label", "arrow", "text", "rays", "board", "slide", "equation", "graph"]
    name: str | None = None
    modelId: int | None = None
    position: Vec3 | None = None
    rotation: Vec3 | None = None
    scale: float | None = None
    text: str | None = None
    target: dict | None = None
    from_: Vec3 | None = Field(None, alias="from")
    to: Vec3 | None = None
    color: str | None = None
    size: float | None = None
    optic: OpticName | None = None
    focalLength: float | None = None
    objectDistance: float | None = None
    objectHeight: float | None = None
    # Sprint 18A: teaching scenes (board, slide, equation, graph).
    width: float | None = None
    height: float | None = None
    title: str | None = None
    steps: list[TimedLine] | None = None
    bullets: list[TimedLine] | None = None
    tex: str | None = None
    x: tuple[float, float] | None = None
    y: tuple[float, float] | None = None
    expr: str | None = None
    param: GraphParam | None = None
    xLabel: str | None = None
    yLabel: str | None = None

    model_config = {"populate_by_name": True}


class SceneEventOut(BaseModel):
    t: float = Field(ge=0)
    action: Literal["show", "hide", "move", "rotate", "highlight", "explode", "camera", "set"]
    target: str | None = None
    to: Vec3 | None = None
    part: str | None = None
    color: str | None = None
    amount: float | None = None
    preset: Preset | None = None
    duration: float | None = None
    value: float | None = None


class SceneDocOut(BaseModel):
    version: Literal[1] = 1
    duration: float = Field(gt=0, le=600)
    background: str = "#0B2F3A"
    camera: Preset = "front"
    objects: list[SceneObjectOut]
    events: list[SceneEventOut]


class LibraryModel(BaseModel):
    id: int
    name: str
    parts: list[str] = Field(default_factory=list)


class SceneInput(BaseModel):
    order: int = 1
    narration: str
    visual: str = ""
    models_needed: list[str] = Field(default_factory=list)
    checkpoint_question: str | None = None


class SceneDraftRequest(BaseModel):
    topic: str
    subject: str
    scene: SceneInput
    duration: float = Field(gt=0, le=600)
    models: list[LibraryModel] = Field(default_factory=list)


def _match(name: str, models: list[LibraryModel]) -> LibraryModel | None:
    key = set(re.findall(r"[a-z0-9]+", name.lower()))
    best, score = None, 0.0
    for m in models:
        other = set(re.findall(r"[a-z0-9]+", m.name.lower()))
        s = len(key & other) / max(1, len(key | other))
        if s > score:
            best, score = m, s
    return best if score >= 0.5 else None


def _optic_from(text: str) -> OpticName | None:
    t = text.lower()
    for optic in ("concave_mirror", "convex_mirror", "concave_lens", "convex_lens"):
        a, b = optic.split("_")
        if a in t and b in t:
            return optic  # type: ignore[return-value]
    if "ray" in t and "lens" in t:
        return "convex_lens"
    return None


def offline_draft(req: SceneDraftRequest) -> SceneDocOut:
    """A simple, valid layout: models in a row with labels, a ray diagram when the scene is about
    lenses or mirrors, objects appearing one by one, and a camera move halfway."""
    d = req.duration
    objects: list[SceneObjectOut] = []
    events: list[SceneEventOut] = []
    wanted = list(dict.fromkeys(req.scene.models_needed))
    xs = [(i - (len(wanted) - 1) / 2) * 2.2 for i in range(len(wanted))]
    for i, name in enumerate(wanted):
        m = _match(name, req.models)
        if not m:
            continue
        oid = f"model-{i + 1}"
        objects.append(
            SceneObjectOut(
                id=oid,
                kind="model",
                name=m.name,
                modelId=m.id,
                position=(xs[i], 0.0, 0.0),
                rotation=(0.0, 0.0, 0.0),
                scale=1.0,
            )
        )
        objects.append(
            SceneObjectOut(
                id=f"label-{i + 1}",
                kind="label",
                name=f"Label: {m.name}",
                text=m.name.capitalize(),
                position=(xs[i], 2.0, 0.0),
                target={"object": oid, "part": m.parts[0] if m.parts else None},
            )
        )
    optic = _optic_from(f"{req.scene.visual} {req.scene.narration} {' '.join(wanted)}")
    if optic:
        objects.append(
            SceneObjectOut(
                id="rays-1",
                kind="rays",
                name="Ray diagram",
                optic=optic,
                focalLength=10,
                objectDistance=20 if "convex_lens" == optic or optic == "concave_mirror" else 15,
                objectHeight=3,
                position=(0.0, 0.0, 0.5),
            )
        )
    step = min(1.5, d / max(2, len(objects) + 1))
    for i, o in enumerate(objects):
        events.append(SceneEventOut(t=round(0.5 + i * step, 2), action="show", target=o.id))
    if d > 6:
        events.append(SceneEventOut(t=round(d / 2, 2), action="camera", preset="three_quarter", duration=1.5))
        events.append(SceneEventOut(t=round(d * 0.8, 2), action="camera", preset="front", duration=1.5))
    return SceneDocOut(duration=d, objects=objects, events=events)


SCENE_FORMAT = """Scene format (JSON): {"version":1,"duration":seconds,"background":"#0B2F3A","camera":preset,
"objects":[...],"events":[...]}. Units: 1 unit ≈ 10 cm, +y up, camera presets look at the origin from the front.
Object kinds:
- model: {"id","kind":"model","name","modelId":<library id>,"position":[x,y,z],"rotation":[deg,deg,deg],"scale":1}
- label: {"id","kind":"label","text","position":[x,y,z],"target":{"object":id,"part":named part or null}}
- arrow: {"id","kind":"arrow","from":[x,y,z],"to":[x,y,z],"color":"#e11d48"}
- text: {"id","kind":"text","text":"short text or formula","position":[x,y,z],"size":1}
- rays: {"id","kind":"rays","optic":"convex_lens|concave_lens|concave_mirror|convex_mirror","focalLength":cm,
  "objectDistance":cm,"objectHeight":cm,"position":[x,y,z]} — the engine draws correct rays from the formula.
- board: {"id","kind":"board","position":[x,y,z],"width":3.5,"title":"short","steps":[{"t":s,"text":"...",
  "math":true|false,"highlight":true|false}]} — working that appears step by step exactly when the narration says it.
  Math uses x^2, v_0, \\frac{a}{b}, \\lambda, \\sqrt{2gh}. The final answer step has "highlight":true.
- slide: {"id","kind":"slide","position":[x,y,z],"width":4,"title":"short","bullets":[{"t":s,"text":"short"}]}
- equation: {"id","kind":"equation","position":[x,y,z],"tex":"\\frac{1}{v} - \\frac{1}{u} = \\frac{1}{f}","size":1}
- graph: {"id","kind":"graph","position":[x,y,z],"width":3,"height":2,"x":[min,max],"y":[min,max],"expr":"in x and
  the parameter, e.g. k*x^2","param":{"name":"k","value":1,"label":"k"},"xLabel":"t (s)","yLabel":"s (m)"}
Events (t in seconds, within duration): show, hide (target), move/rotate (target, "to"), highlight (target, part,
"color" or null), explode (target, "amount" 0-1), camera ("preset": front|side|top|three_quarter|close_up|orbit),
set (graph target, "value" for its parameter, so the curve changes as the narration explains it).
Objects first shown with a "show" event start hidden."""


def ai_draft(llm: LLM, req: SceneDraftRequest) -> SceneDocOut:
    if llm.offline:
        return offline_draft(req)
    library = (
        "\n".join(f"- id {m.id}: {m.name} (parts: {', '.join(m.parts) or 'none'})" for m in req.models) or "(none)"
    )
    prompt = (
        f"Subject: {req.subject}\nTopic: {req.topic}\nScene {req.scene.order}\nNarration: {req.scene.narration}\n"
        f"On screen: {req.scene.visual}\nCheckpoint question: {req.scene.checkpoint_question or 'none'}\n"
        f"Scene length: {req.duration} seconds\n\nApproved 3D library models you may use:\n{library}\n\n"
        f"{SCENE_FORMAT}\n\n"
        "Design this scene so a Class 11-12 student understands the idea visually: bring objects in one at a time "
        "as the narration mentions them, label the parts being explained, highlight what the narration focuses on, "
        "use a ray diagram for lenses and mirrors, a board for any calculation (one step per spoken step), a graph "
        "when a quantity changes with another, and move the camera only when it helps. One idea per scene. Use only "
        "the library model ids listed. Keep it clean: at most 8 objects."
    )
    out = llm.json(prompts.SYSTEM, prompt, SceneDocOut, max_tokens=4000)
    valid_ids = {m.id for m in req.models}
    out.objects = [o for o in out.objects if o.kind != "model" or o.modelId in valid_ids]
    ids = {o.id for o in out.objects}
    out.events = [e for e in out.events if e.t <= out.duration and (e.action == "camera" or e.target in ids)]
    return out


class LookCheckRequest(BaseModel):
    name: str
    subject: str | None = None
    prompt: str | None = None
    views: dict[str, str] = Field(description="View name → base64 PNG")


class LookCheckResult(BaseModel):
    verdict: Literal["looks_right", "doubtful", "wrong", "not_checked"]
    notes: str
    issues: list[str] = Field(default_factory=list)


def look_check(llm: LLM, req: LookCheckRequest) -> LookCheckResult:
    if llm.offline:
        return LookCheckResult(verdict="not_checked", notes="No AI provider connected, so the model was not looked at.")
    prompt = (
        f"These are four rendered views (front, side, top, three-quarter) of a 3D model meant to be: {req.name}"
        f"{f' ({req.subject})' if req.subject else ''}. It will teach Class 11-12 students, so scientific shape and "
        f"proportions matter. {('It was generated from this prompt: ' + req.prompt) if req.prompt else ''}\n"
        "Does it look like that object, with correct structure? Answer looks_right, doubtful or wrong, with short "
        "notes and a list of specific issues (wrong shape, missing parts, wrong proportions, text in textures)."
    )
    images = [("image/png", data) for data in req.views.values()][:4]
    return llm.json(prompts.SYSTEM, prompt, LookCheckResult, max_tokens=800, images=images)
