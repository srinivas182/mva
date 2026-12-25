"""Generation and check operations. Each takes an ``LLM``; the offline provider returns
deterministic, clearly labelled sample content so the pipeline runs without an API key."""

from __future__ import annotations

import re

from app.ai import prompts
from app.ai.llm import LLM
from app.ai.schemas import (
    AskRequest,
    AskResponse,
    AskShow,
    ExaminerCard,
    Flashcard,
    MayuraRequest,
    MayuraResponse,
    ModelPrompt,
    ModelPromptsRequest,
    ModelPromptsResponse,
    Option,
    Pattern,
    PatternsRequest,
    PatternsResponse,
    Question,
    QuestionsRequest,
    QuestionsResponse,
    SaathiRequest,
    SaathiResponse,
    Scene,
    SiteDraftRequest,
    SiteDraftResponse,
    SolveRequest,
    SolveResponse,
    SyllabusCheckRequest,
    SyllabusCheckResponse,
    TagRequest,
    TagResponse,
    TopicContext,
    TopicPack,
    Trap,
)

SAMPLE = "[Offline sample — connect an AI provider to generate real content]"


def _slug(text: str) -> str:
    return re.sub(r"[^a-z0-9]+", "-", text.lower()).strip("-")[:40] or "pattern"


def _words(text: str) -> set[str]:
    return {w for w in re.findall(r"[a-z]{4,}", text.lower())}


# ----------------------------------------------------------------------- patterns


def generate_patterns(llm: LLM, req: PatternsRequest) -> PatternsResponse:
    if llm.offline:
        base = [
            "Concept recall",
            "Formula application",
            "Graph or diagram reading",
            "Multi-step problem",
            "Statement / assertion-reason",
            "Trap-based conceptual",
        ]
        return PatternsResponse(
            patterns=[
                Pattern(
                    code=_slug(n),
                    name=n,
                    description=f"{SAMPLE} {n} on {req.context.topic}.",
                    example_stem=f"{n}: {req.context.topic}?",
                    seen_in_past_papers=bool(req.past_questions) and i < 2,
                )
                for i, n in enumerate(base)
            ]
        )
    past = [q.text for q in req.past_questions]
    out = llm.json(prompts.SYSTEM, prompts.patterns_prompt(req.context, past), PatternsResponse)
    seen: set[str] = set()
    for p in out.patterns:  # codes must be unique slugs
        code = _slug(p.code or p.name)
        while code in seen:
            code += "-x"
        seen.add(code)
        p.code = code
    return out


# --------------------------------------------------------------------- topic pack


def generate_topic_pack(llm: LLM, ctx: TopicContext, pattern_names: list[str]) -> TopicPack:
    if llm.offline:
        t = ctx.topic
        return TopicPack(
            notes_markdown=f"# {t}\n\n{SAMPLE}\n\nThese notes will explain {t} step by step with a worked example.",
            key_formulas=[],
            flashcards=[Flashcard(front=f"What is the core idea of {t}?", back=SAMPLE)],
            tips=[f"{SAMPLE} Time-saving tip for {t}."],
            traps=[Trap(trap=f"Common slip in {t}", why_students_fall=SAMPLE, how_to_avoid=SAMPLE)],
            examiner_card=ExaminerCard(what_gets_asked=[f"{SAMPLE} Typical questions on {t}"]),
            lesson_script=[
                Scene(
                    order=1,
                    narration=f"{SAMPLE} Introduce {t}.",
                    visual="Title card",
                    models_needed=[],
                    checkpoint_question=None,
                )
            ],
        )
    return llm.json(prompts.SYSTEM, prompts.topic_pack_prompt(ctx, pattern_names), TopicPack, max_tokens=8000)


# ---------------------------------------------------------------------- questions


def _sample_question(req: QuestionsRequest, n: int) -> Question:
    a, b = 2 + n + req.level, 3 + n
    return Question(
        pattern_code=req.pattern.code,
        level=req.level,
        stem=f"{SAMPLE} ({req.context.topic}, L{req.level}) What is {a} × {b}?",
        options=[
            Option(label="A", text=str(a * b), is_correct=True),
            Option(label="B", text=str(a + b), is_correct=False, why_tempting="Added instead of multiplying"),
            Option(label="C", text=str(a * b + a), is_correct=False, why_tempting="Counted one group extra"),
            Option(label="D", text=str(a * (b - 1)), is_correct=False, why_tempting="Counted one group fewer"),
        ],
        hints=["Multiplication is repeated addition."],
        solution_steps=[f"{a} × {b} = {a * b}"],
        concept="sample",
        estimated_seconds=30 * req.level,
    )


def generate_questions(llm: LLM, req: QuestionsRequest) -> QuestionsResponse:
    if llm.offline:
        start = len(req.avoid_stems)
        return QuestionsResponse(questions=[_sample_question(req, start + i) for i in range(req.count)])
    out = llm.json(
        prompts.SYSTEM,
        prompts.questions_prompt(
            req.context, req.pattern.name, req.pattern.description, req.level, req.count, req.avoid_stems
        ),
        QuestionsResponse,
        max_tokens=8000,
    )
    for q in out.questions:
        q.pattern_code, q.level = req.pattern.code, req.level
    return out


# -------------------------------------------------------------------------- checks


def _normalise_answer(ans: str) -> str:
    ans = ans.strip().upper()
    try:
        return str(float(ans))
    except ValueError:
        return ",".join(sorted(re.findall(r"\b[A-D]\b", ans)))


def independent_solve(llm: LLM, req: SolveRequest) -> SolveResponse:
    q = req.question
    expected = q.correct_key()
    if llm.offline:
        m = re.search(r"What is (\d+) × (\d+)", q.stem)
        if m and q.options:
            value = int(m.group(1)) * int(m.group(2))
            got = ",".join(o.label for o in q.options if o.text.strip() == str(value))
        else:
            got = expected
        return SolveResponse(
            answer=got,
            expected=expected,
            matches_key=_normalise_answer(got) == _normalise_answer(expected),
            reasoning=SAMPLE,
        )
    out = llm.json(
        prompts.SYSTEM,
        prompts.solve_prompt(req.context, q.stem, [f"{o.label}. {o.text}" for o in q.options], q.answer_type),
        SolveResponse,
        max_tokens=3000,
    )
    out.expected = expected
    if q.answer_type in ("numerical", "integer") and q.numerical_answer is not None:
        try:
            tol = q.tolerance if q.tolerance is not None else max(abs(q.numerical_answer) * 0.01, 1e-6)
            out.matches_key = abs(float(out.answer) - q.numerical_answer) <= tol
        except ValueError:
            out.matches_key = False
    else:
        out.matches_key = _normalise_answer(out.answer) == _normalise_answer(expected)
    return out


def syllabus_check(llm: LLM, req: SyllabusCheckRequest) -> SyllabusCheckResponse:
    if llm.offline or not req.context.unit_text:
        if not req.context.unit_text:
            return SyllabusCheckResponse(in_syllabus=True, reason="No syllabus text to compare against")
        overlap = _words(req.text) & _words(req.context.unit_text + " " + req.context.topic)
        return SyllabusCheckResponse(
            in_syllabus=bool(overlap) or SAMPLE in req.text,
            reason=f"{SAMPLE} keyword overlap: {', '.join(sorted(overlap)[:8]) or 'none'}",
        )
    return llm.json(
        prompts.SYSTEM, prompts.syllabus_check_prompt(req.context, req.text), SyllabusCheckResponse, max_tokens=800
    )


def tag_question(llm: LLM, req: TagRequest) -> TagResponse:
    if llm.offline:
        qw = _words(req.question)
        best = max(req.candidates, key=lambda c: len(qw & _words(f"{c.unit} {c.topic}")))
        return TagResponse(topic_id=best.id, pattern_name="Untagged (offline)", difficulty=3, concept="")
    out = llm.json(
        prompts.SYSTEM,
        prompts.tag_prompt(
            req.exam_name, req.question, [f"{c.id}: {c.subject} / {c.unit} / {c.topic}" for c in req.candidates]
        ),
        TagResponse,
        max_tokens=600,
    )
    if out.topic_id not in {c.id for c in req.candidates}:
        out.topic_id = req.candidates[0].id
    return out


ANATOMY_WORDS = {
    "heart",
    "kidney",
    "brain",
    "lung",
    "eye",
    "ear",
    "skeleton",
    "neuron",
    "nephron",
    "skin",
    "liver",
    "tooth",
    "uterus",
    "ovary",
    "testis",
    "muscle",
    "bone",
    "skull",
    "alveoli",
    "embryo",
}


def model_prompts(llm: LLM, req: ModelPromptsRequest) -> ModelPromptsResponse:
    if llm.offline:
        return ModelPromptsResponse(
            prompts=[
                ModelPrompt(
                    name=m.name,
                    prompt=(
                        f"{SAMPLE} Scientifically accurate 3D model of a {m.name} for a {m.subject} lesson; "
                        "clean educational style, distinct colours per part, separate named parts, no text in "
                        "textures, centred, plain background, under 50,000 triangles."
                    ),
                    parts=[],
                    high_risk=bool(set(re.findall(r"[a-z]+", m.name.lower())) & ANATOMY_WORDS),
                )
                for m in req.models
            ]
        )
    out = llm.json(
        prompts.SYSTEM,
        prompts.model_prompts_prompt([(m.name, m.subject, m.used_in) for m in req.models]),
        ModelPromptsResponse,
        max_tokens=6000,
    )
    by_name = {p.name.lower(): p for p in out.prompts}
    result = []
    for m in req.models:  # keep the requested order and names; fall back to a template if the model skipped one
        p = by_name.get(m.name.lower())
        result.append(
            p.model_copy(update={"name": m.name})
            if p
            else ModelPrompt(name=m.name, prompt=f"Scientifically accurate 3D model of a {m.name}.")
        )
    return ModelPromptsResponse(prompts=result)


_UPSET = (
    "die",
    "suicide",
    "kill myself",
    "hopeless",
    "give up on life",
    "cant go on",
    "can't go on",
    "hurt myself",
    "no point living",
)


def ask_teacher(llm: LLM, req: AskRequest) -> AskResponse:
    """Answers a student's doubt as the subject's AI teacher (Sprint 4C)."""
    q = req.question.lower()
    upset = any(w in q for w in _UPSET)
    if llm.offline:
        if upset:
            return AskResponse(
                answer=(
                    f"I am {req.teacher}, an AI teacher, and I am glad you told me. You are not alone. "
                    "Please talk to a trusted adult today, or call Tele-MANAS on 14416 (free, any time)."
                ),
                confidence=1.0,
                kind="upset",
            )
        m = re.search(r"(\d+(?:\.\d+)?)\s*cm", q)
        show = AskShow(object_distance_cm=float(m.group(1))) if (m and req.lens) else None
        return AskResponse(
            answer=(
                f"[Sample answer from {req.teacher}, an AI teacher, while the AI is not connected] "
                f"Let us go step by step. {req.scene_text[:160]}"
            ),
            confidence=0.4 if "not sure" in q else 0.9,
            kind="study",
            show=show,
        )
    out = llm.json(
        prompts.ask_system(req.teacher, req.subject),
        prompts.ask_prompt(req.exam, req.lesson_title, req.scene_text, req.question, req.lens),
        AskResponse,
        max_tokens=900,
    )
    if upset and out.kind != "upset":  # never rely on the model alone for a student in distress
        out.kind = "upset"
    if out.kind not in ("study", "off_topic", "upset"):
        out.kind = "study"
    return out


_SUBJECT_WORDS = {
    "Physics": ("lens", "force", "velocity", "current", "voltage", "mirror", "wave", "momentum", "gravity", "energy"),
    "Chemistry": ("mole", "bond", "acid", "reaction", "atom", "orbital", "ph ", "isomer", "oxidation", "salt"),
    "Biology": ("cell", "gene", "plant", "enzyme", "blood", "dna", "photosynthesis", "heart", "kidney", "species"),
    "Mathematics": ("integral", "derivative", "matrix", "probability", "equation", "limit", "vector", "log"),
}


def ask_mayura(llm: LLM, req: MayuraRequest) -> MayuraResponse:
    """Answers a doubt from anywhere in the app as the right AI teacher (Sprint 7B)."""
    q = req.question.lower()
    subjects = [t.subject for t in req.teachers]
    upset = any(w in q for w in _UPSET)
    if llm.offline:
        if upset:
            return MayuraResponse(
                subject="General",
                answer=(
                    "I am Mayura, an AI helper, and I am glad you told me. You are not alone. "
                    "Please talk to a trusted adult today, or call Tele-MANAS on 14416 (free, any time)."
                ),
                confidence=1.0,
                kind="upset",
            )
        guess = next((s for s in subjects for w in _SUBJECT_WORDS.get(s, ()) if w in q), subjects[0])
        teacher = next(t.teacher for t in req.teachers if t.subject == guess)
        # Sprint 20 coaching rule, offline: a problem first gets "what did you try?", then a next step.
        problem = any(w in q for w in ("answer", "solve", "find", "calculate", "how many", "value")) or any(
            c.isdigit() for c in q
        )
        stage = ("guide" if req.recent else "ask") if problem else "direct"
        answer = {
            "ask": f"[Sample from {teacher}, an AI teacher] Let's solve it together. What did you try so far? "
            "Which answer do you think is right, and why? Hint: start from the formula that links what is given.",
            "guide": f"[Sample from {teacher}, an AI teacher] Good start. Check your second step, "
            "then try the next one and tell me what you get.",
            "direct": f"[Sample answer from {teacher}, an AI teacher, while the AI is offline] Step by step.",
        }[stage]
        return MayuraResponse(
            subject=guess,
            question_text="[Sample: the photo would be read here]" if req.image_base64 else "",
            answer=answer,
            confidence=0.4 if "not sure" in q else 0.9,
            kind="study",
            stage=stage,
        )
    images = [(req.image_type, req.image_base64)] if req.image_base64 and req.image_type else None
    out = llm.json(
        prompts.mayura_system([(t.subject, t.teacher) for t in req.teachers]),
        prompts.mayura_prompt(req.exam, subjects, req.question, images is not None, req.recent),
        MayuraResponse,
        max_tokens=1100,
        images=images,
    )
    if upset and out.kind != "upset":  # never rely on the model alone for a student in distress
        out.kind = "upset"
    if out.kind not in ("study", "off_topic", "upset"):
        out.kind = "study"
    if out.subject not in subjects:
        out.subject = "General"
    return out


def _sample_fields(fields: dict) -> dict:
    """Clearly marked sample values that fit the block's fields (used while the AI is not connected)."""
    out: dict = {}
    for name, f in fields.items():
        kind = f.get("type")
        if kind in ("text", "textarea"):
            out[name] = f"[Sample] {f.get('label', name)}"[: int(f.get("max", 120))]
        elif kind == "list":
            n = f.get("fixed") or max(1, f.get("min", 1))
            out[name] = [_sample_fields(f.get("item", {})) for _ in range(n)]
        elif kind == "choice":
            out[name] = next(iter(f.get("options", {"": ""})))
        else:
            out[name] = ""
    return out


def site_draft(llm: LLM, req: SiteDraftRequest) -> SiteDraftResponse:
    """Page builder drafts (Sprint 8B): block text, a theme choice or an illustration."""
    if llm.offline:
        if req.kind == "theme":
            return SiteDraftResponse(
                theme=next(iter(req.themes), "ink"), note="[Sample] The first theme, while the AI is not connected."
            )
        if req.kind == "illustration":
            svg = (
                '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 560 420"><rect width="560" height="420" '
                'fill="#F4F8F8"/>'
                '<circle cx="280" cy="210" r="120" fill="#16A3A5" opacity=".25"/><circle cx="280" cy="210" r="70" '
                'fill="#0E6B73"/>'
                '<path d="M120 330 C 220 280, 340 280, 440 330" stroke="#F2B233" stroke-width="8" fill="none" '
                'stroke-linecap="round"/></svg>'
            )
            return SiteDraftResponse(svg=svg, note="[Sample] A teal circle over a gold path.")
        return SiteDraftResponse(
            data=_sample_fields(req.fields), note="[Sample] Sample text while the AI is not connected."
        )
    if req.kind == "theme":
        out = llm.json(
            prompts.SITE_VOICE,
            prompts.site_theme_prompt(req.idea, req.themes, req.page_title),
            SiteDraftResponse,
            max_tokens=300,
        )
        if out.theme not in req.themes:
            out.theme = next(iter(req.themes), "ink")
        return out
    if req.kind == "illustration":
        return llm.json(
            prompts.SITE_VOICE, prompts.site_illustration_prompt(req.idea), SiteDraftResponse, max_tokens=6000
        )
    return llm.json(
        prompts.SITE_VOICE,
        prompts.site_block_prompt(req.idea, req.block_label, req.fields, req.current, req.page_title),
        SiteDraftResponse,
        max_tokens=4000,
    )


# Sprint 12B: Saathi. Words that always mean a crisis, whatever the model says (English and common Hinglish).
_CRISIS = (
    "suicide",
    "kill myself",
    "end my life",
    "want to die",
    "wanna die",
    "don't want to live",
    "dont want to live",
    "no reason to live",
    "better off dead",
    "hurt myself",
    "harm myself",
    "self harm",
    "self-harm",
    "cut myself",
    "hang myself",
    "jump off",
    "overdose",
    "khudkushi",
    "aatmahatya",
    "atmahatya",
    "marna chahta",
    "marna chahti",
    "mar jaana",
    "mar jana",
    "jeena nahi",
    "jina nahi",
)
_CONCERN = (
    "hopeless",
    "worthless",
    "can't cope",
    "cant cope",
    "panic",
    "can't sleep",
    "cant sleep",
    "crying",
    "so alone",
    "depressed",
    "give up",
)
_TOOLS = ("breathing", "grounding", "worry_box", "wind_down", "exam_calm")


def saathi_risk(text: str) -> str:
    t = text.lower()
    if any(w in t for w in _CRISIS):
        return "crisis"
    if any(w in t for w in _CONCERN):
        return "concern"
    return "none"


def saathi(llm: LLM, req: SaathiRequest) -> SaathiResponse:
    """Saathi's next reply (Sprint 12B). Crisis words are checked here too: never rely on the model alone."""
    last = next((m.text for m in reversed(req.messages) if m.role == "student"), "")
    words = saathi_risk(last)
    if llm.offline:
        if words == "crisis":
            reply = (
                "I am Saathi, an AI, and I am really glad you told me. You matter. Please call Tele-MANAS on 14416 "
                "now (free, any time), or 112 if you are in danger. You can also ask an MVA counsellor to call you."
            )
            return SaathiResponse(reply=reply, risk="crisis")
        if words == "concern":
            return SaathiResponse(
                reply=(
                    "That sounds really hard. Thank you for sharing it with me. "
                    "Shall we try one minute of slow breathing together?"
                ),
                risk="concern",
                tool="breathing",
            )
        return SaathiResponse(
            reply=(
                "[Sample reply from Saathi, an AI, while the AI is not connected] "
                "I am listening. What is on your mind today?"
            ),
            risk="none",
        )
    out = llm.json(
        prompts.saathi_system(),
        prompts.saathi_prompt(req.name, [m.model_dump() for m in req.messages]),
        SaathiResponse,
        max_tokens=500,
    )
    order = {"none": 0, "concern": 1, "crisis": 2}
    model_risk = out.risk if out.risk in order else "none"
    out.risk = max(model_risk, words, key=lambda r: order[r])
    if out.tool not in _TOOLS:
        out.tool = None
    return out
