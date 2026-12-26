"""Request and response contracts for AI generation and checks.

Every generated item is a draft for subject-expert review; nothing here is shown to students.
"""

from __future__ import annotations

from typing import Literal

from pydantic import BaseModel, Field, model_validator

Level = Literal[1, 2, 3, 4, 5, 6, 7]  # Sprint 19F: seven levels
AnswerType = Literal["single", "multiple", "match", "numerical", "integer"]


class TopicContext(BaseModel):
    exam_code: str = Field(examples=["neet-ug"])
    exam_name: str = Field(examples=["NEET UG"])
    subject: str
    unit: str
    unit_text: str = Field("", description="Official syllabus text of the unit, used to stay in syllabus")
    topic: str
    answer_types: list[AnswerType] = Field(default_factory=lambda: ["single"])


class PastQuestionRef(BaseModel):
    text: str
    year: int | None = None
    pattern: str | None = None


class Pattern(BaseModel):
    code: str = Field(description="Short slug, unique within the topic")
    name: str
    description: str
    example_stem: str = ""
    seen_in_past_papers: bool = False


class PatternsRequest(BaseModel):
    context: TopicContext
    past_questions: list[PastQuestionRef] = Field(default_factory=list)


class PatternsResponse(BaseModel):
    patterns: list[Pattern] = Field(min_length=1)


class Flashcard(BaseModel):
    front: str
    back: str


class Trap(BaseModel):
    trap: str
    why_students_fall: str
    how_to_avoid: str


class ExaminerCard(BaseModel):
    what_gets_asked: list[str] = Field(min_length=1)
    common_traps: list[str] = Field(default_factory=list)
    time_savers: list[str] = Field(default_factory=list)


class Scene(BaseModel):
    order: int
    narration: str
    visual: str = Field(description="What appears on screen; name 3D models needed")
    models_needed: list[str] = Field(default_factory=list)
    checkpoint_question: str | None = None


class TopicPack(BaseModel):
    notes_markdown: str
    key_formulas: list[str] = Field(default_factory=list)
    flashcards: list[Flashcard] = Field(min_length=1)
    tips: list[str] = Field(default_factory=list)
    traps: list[Trap] = Field(default_factory=list)
    examiner_card: ExaminerCard
    lesson_script: list[Scene] = Field(min_length=1)


class Option(BaseModel):
    label: str = Field(examples=["A"])
    text: str
    is_correct: bool
    why_tempting: str | None = Field(None, description="For wrong options: the misconception that makes it tempting")


class ListItem(BaseModel):
    key: str = Field(examples=["P", "1"])
    text: str


class MatchLists(BaseModel):
    """Sprint 21A: JEE Advanced matching lists: List-I (P, Q, R, S) and List-II (1-5)."""

    left: list[ListItem] = Field(min_length=2)
    right: list[ListItem] = Field(min_length=2)


class Question(BaseModel):
    pattern_code: str
    level: Level
    answer_type: AnswerType = "single"
    stem: str
    options: list[Option] = Field(default_factory=list)
    lists: MatchLists | None = None
    numerical_answer: float | None = None
    tolerance: float | None = None
    hints: list[str] = Field(min_length=1)
    solution_steps: list[str] = Field(min_length=1)
    concept: str = ""
    estimated_seconds: int = 90

    @model_validator(mode="after")
    def _answer_shape(self) -> Question:
        if self.answer_type in ("single", "multiple", "match"):
            correct = [o for o in self.options if o.is_correct]
            if len(self.options) < 2 or not correct:
                raise ValueError("choice questions need options with at least one correct answer")
            if self.answer_type == "match" and (self.lists is None or len(self.lists.right) < len(self.lists.left)):
                raise ValueError("matching questions need List-I and a List-II at least as long")
            if self.answer_type in ("single", "match") and len(correct) != 1:
                raise ValueError("single-answer questions need exactly one correct option")
            if any(not o.is_correct and not o.why_tempting for o in self.options):
                raise ValueError("every wrong option needs why_tempting")
        elif self.numerical_answer is None:
            raise ValueError("numerical questions need numerical_answer")
        return self

    def correct_key(self) -> str:
        if self.answer_type in ("single", "multiple", "match"):
            return ",".join(sorted(o.label for o in self.options if o.is_correct))
        return str(self.numerical_answer)


class QuestionsRequest(BaseModel):
    context: TopicContext
    pattern: Pattern
    level: Level
    count: int = Field(2, ge=1, le=10)
    avoid_stems: list[str] = Field(default_factory=list, description="Existing stems to avoid repeating")


class QuestionsResponse(BaseModel):
    questions: list[Question]


class SolveRequest(BaseModel):
    context: TopicContext
    question: Question


class SolveResponse(BaseModel):
    answer: str = Field(description="Option labels comma-separated, or the number")
    matches_key: bool
    expected: str
    reasoning: str = ""


class SyllabusCheckRequest(BaseModel):
    context: TopicContext
    text: str


class SyllabusCheckResponse(BaseModel):
    in_syllabus: bool
    reason: str


class TagCandidate(BaseModel):
    id: int
    subject: str
    unit: str
    topic: str


class TagRequest(BaseModel):
    exam_name: str
    question: str
    candidates: list[TagCandidate] = Field(min_length=1)


class TagResponse(BaseModel):
    topic_id: int
    pattern_name: str
    difficulty: Level
    concept: str = ""


class ModelNeed(BaseModel):
    name: str = Field(examples=["convex lens"])
    subject: str
    used_in: list[str] = Field(default_factory=list, description="Scene narration snippets where the model appears")


class ModelPromptsRequest(BaseModel):
    models: list[ModelNeed] = Field(min_length=1, max_length=40)


class ModelPrompt(BaseModel):
    name: str
    prompt: str = Field(description="Text to paste into CGTrader AI")
    parts: list[str] = Field(default_factory=list, description="Parts that should be separate, named meshes")
    high_risk: bool = Field(False, description="Anatomy or other shapes an expert must glance at")


class ModelPromptsResponse(BaseModel):
    prompts: list[ModelPrompt]


class AskRequest(BaseModel):
    """A student's doubt inside a lesson (Sprint 4C)."""

    teacher: str = Field(description="The AI teacher's name, e.g. Kanad")
    subject: str
    exam: str = "NEET UG"
    lesson_title: str
    scene_text: str = Field(description="What the lesson scene was saying when the student asked")
    question: str = Field(max_length=1000)
    lens: dict | None = Field(
        default=None, description="The scene's lens, e.g. {optic, focal_length_cm, object_distance_cm}"
    )


class AskShow(BaseModel):
    object_distance_cm: float | None = None


class AskResponse(BaseModel):
    answer: str = Field(description="Short, simple, step by step; at most about 120 words")
    confidence: float = Field(ge=0, le=1, description="Honest: below 0.6 when unsure; a subject expert then checks")
    kind: str = Field(description="study, off_topic or upset")
    show: AskShow | None = None
    stage: str = Field(default="direct", description="ask, guide, solution or direct (Sprint 20 coaching rule)")


class MayuraTeacher(BaseModel):
    subject: str
    teacher: str


class MayuraRequest(BaseModel):
    """Ask Mayura (Sprint 7B): a doubt from anywhere in the app, typed or as a photo of a question."""

    exam: str = "NEET UG"
    teachers: list[MayuraTeacher] = Field(min_length=1, description="The student's subjects and their AI teachers")
    question: str = Field(default="", max_length=1000)
    image_base64: str | None = Field(default=None, description="A photo of the question (JPEG, PNG or WebP)")
    image_type: str | None = Field(default=None, pattern=r"^image/(jpeg|png|webp)$")
    recent: list[dict] = Field(
        default_factory=list, description="The last one or two questions and answers, for follow-ups"
    )

    @model_validator(mode="after")
    def _something_to_answer(self) -> MayuraRequest:
        if not self.question.strip() and not self.image_base64:
            raise ValueError("ask a question or add a photo")
        if self.image_base64 and not self.image_type:
            raise ValueError("image_type is needed with a photo")
        return self


class MayuraResponse(BaseModel):
    subject: str = Field(description="One of the student's subjects, or General")
    question_text: str = Field(default="", description="The question as read from the photo, if there was one")
    answer: str = Field(description="Short, simple, step by step; at most about 160 words")
    confidence: float = Field(ge=0, le=1, description="Honest: below 0.6 when unsure; a subject expert then checks")
    kind: str = Field(description="study, off_topic or upset")
    stage: str = Field(default="direct", description="ask, guide, solution or direct (Sprint 20 coaching rule)")


class SiteDraftRequest(BaseModel):
    """Page builder (Sprint 8B): a draft of one block's text, a theme, or an illustration, from an idea."""

    kind: str = Field(pattern=r"^(block|theme|illustration)$")
    idea: str = Field(min_length=3, max_length=1500)
    block_type: str = ""
    block_label: str = ""
    fields: dict = Field(
        default_factory=dict, description="The block's fields: type, label, max, fixed or min/max item counts"
    )
    current: dict = Field(default_factory=dict, description="What the block says now")
    page_title: str = ""
    themes: dict = Field(default_factory=dict)


class SiteDraftResponse(BaseModel):
    data: dict = Field(default_factory=dict, description="For kind=block: values for every field")
    theme: str | None = None
    svg: str | None = None
    note: str = Field(default="", description="One line on the choices made")


class SaathiTurn(BaseModel):
    role: str = Field(pattern=r"^(student|saathi)$")
    text: str = Field(max_length=1200)


class SaathiRequest(BaseModel):
    """Saathi (Sprint 12B): an AI companion for feelings. Not a therapist; never diagnoses."""

    name: str = Field(default="", max_length=40, description="The student's first name, if any")
    messages: list[SaathiTurn] = Field(
        min_length=1, max_length=20, description="The conversation so far, last message from the student"
    )


class SaathiResponse(BaseModel):
    reply: str = Field(
        description="Warm, short (at most about 90 words), plain English; reflects feelings back; "
        "no diagnosis or medicine advice"
    )
    risk: str = Field(
        description="none, concern (distress worth a human) or crisis (any sign of self-harm, suicide or danger)"
    )
    tool: str | None = Field(
        default=None, description="breathing, grounding, worry_box, wind_down or exam_calm, when one would help"
    )
