"""HTTP entry point for AI and media workers.

Called only by the Laravel backend (queue jobs). Sprint 1 adds syllabus parsing, past-paper
extraction, content generation and automatic checks.
"""

from __future__ import annotations

import base64
import json
import tempfile
import zipfile
from collections.abc import Callable
from pathlib import Path
from typing import Annotated

import httpx
from fastapi import Depends, FastAPI, File, Form, HTTPException, Request, UploadFile
from fastapi.responses import Response
from pydantic import BaseModel
from starlette.concurrency import run_in_threadpool

from app.ai import service
from app.ai.llm import LLM, USAGE, AnthropicLLM, LLMError, get_llm
from app.ai.schemas import (
    AskRequest,
    AskResponse,
    MayuraRequest,
    MayuraResponse,
    ModelPromptsRequest,
    ModelPromptsResponse,
    PatternsRequest,
    PatternsResponse,
    QuestionsRequest,
    QuestionsResponse,
    SaathiRequest,
    SaathiResponse,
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
)
from app.budgets import MAX_TEXTURE_SIZE, MAX_TRIANGLES, BudgetViolation, ModelMeta, check_model_budget
from app.chunks import Chunk, ChunkRequest, make_chunk
from app.concept_map import ConceptMap, ConceptMapRequest, make_map
from app.contrib import AssessRequest, AssessResponse, ParseResponse, docx_text
from app.contrib import assess as contrib_assess
from app.contrib import parse as contrib_parse
from app.explain import ExplainCheck, ExplainRequest, check_explanation
from app.glossary import Glossary, GlossaryRequest, make_glossary
from app.media import (
    AssembleRequest,
    AssembleResult,
    AvatarClipRequest,
    AvatarStatusRequest,
    FetchClipRequest,
    MediaError,
    NarrationRequest,
    NarrationResult,
    RenderResult,
    RenderSceneRequest,
    assemble,
    avatar_start,
    avatar_status,
    fetch_clip,
    media_tools_available,
    narrate,
    render_scene,
)
from app.media_providers import (
    DEFAULT_VOICES,
    AvatarRequest,
    AvatarResult,
    ProviderError,
    VoiceRequest,
    VoiceResult,
    heygen_avatars,
    synthesise,
)
from app.models3d import Inspection, ModelError, inspect_glb, optimise, optimiser_available
from app.omr import ReadResult, SheetsRequest
from app.omr import read as omr_read
from app.omr import sheets_pdf as omr_sheets_pdf
from app.past_solutions import PastSolution, PastSolveRequest, make_past_solution
from app.render3d import renderer_available, turntable
from app.scenes import LookCheckRequest, LookCheckResult, SceneDocOut, SceneDraftRequest, ai_draft, look_check
from app.syllabus import SyllabusTree, parse_pdf, pdf_to_pages
from app.templates import ProposeRequest, TemplateProposal
from app.templates import propose as propose_template
from app.text_checks import ExtractedQuestion, Readability, extract_questions, parse_answer_key, readability
from app.translate import TranslateRequest, TranslateResponse, translate

app = FastAPI(title="MVA AI & Media", version="0.2.0")
MAX_PDF_BYTES = 30 * 1024 * 1024


@app.middleware("http")
async def ai_usage_header(request: Request, call_next):  # type: ignore[no-untyped-def]
    bucket: dict[str, dict[str, int]] = {}
    token = USAGE.set(bucket)
    try:
        response = await call_next(request)
    finally:
        USAGE.reset(token)
    if bucket:
        response.headers["X-AI-Usage"] = json.dumps(bucket, separators=(",", ":"))
    return response


def llm_dep(request: Request) -> LLM:
    return get_llm(request.headers.get("x-ai-key"), request.headers.get("x-ai-model"))


LLMDep = Annotated[LLM, Depends(llm_dep)]


def _run[T](fn: Callable[[], T]) -> T:
    try:
        return fn()
    except LLMError as e:
        raise HTTPException(status_code=502, detail=str(e)) from e


async def _save_pdf(upload: UploadFile, tmp: Path) -> Path:
    data = await upload.read()
    if len(data) > MAX_PDF_BYTES:
        raise HTTPException(status_code=413, detail="PDF larger than 30 MB")
    if not data.startswith(b"%PDF"):
        raise HTTPException(status_code=422, detail="File is not a PDF")
    path = tmp / "upload.pdf"
    path.write_bytes(data)
    return path


@app.get("/health")
def health() -> dict[str, str]:
    return {"status": "ok", "service": "ai-media"}


@app.get("/v1/ai/status")
def ai_status(llm: LLMDep) -> dict[str, object]:
    return {"provider": llm.name, "offline": llm.offline}


@app.post("/v1/ai/test")
def ai_test(llm: LLMDep) -> dict[str, object]:
    """Checks the AI key and model with a tiny request (used by HQ → Integrations)."""
    if not isinstance(llm, AnthropicLLM):
        return {"ok": False, "message": "No AI key: sample content is used."}
    try:
        llm.ping()
    except LLMError as e:
        return {"ok": False, "message": str(e)[:300]}
    return {"ok": True, "message": f"Connected to {llm.model}."}


@app.post("/v1/models/budget-check")
def model_budget_check(meta: ModelMeta) -> dict[str, object]:
    violations: list[BudgetViolation] = check_model_budget(meta)
    return {"publishable": not violations, "violations": [v.model_dump() for v in violations]}


# ---------------------------------------------------------------- syllabus & papers


@app.post("/v1/syllabus/parse")
async def syllabus_parse(file: Annotated[UploadFile, File()]) -> SyllabusTree:
    with tempfile.TemporaryDirectory() as d:
        return parse_pdf(await _save_pdf(file, Path(d)))


class PaperExtraction(BaseModel):
    questions: list[ExtractedQuestion]
    answers_found: int
    needs_review: int


@app.post("/v1/papers/extract")
async def papers_extract(
    paper: Annotated[UploadFile, File()], answer_key: Annotated[UploadFile | None, File()] = None
) -> PaperExtraction:
    with tempfile.TemporaryDirectory() as d:
        text = "\n".join(pdf_to_pages(await _save_pdf(paper, Path(d))))
        questions = extract_questions(text)
        answers: dict[int, str] = {}
        if answer_key is not None:
            key_dir = Path(d) / "key"
            key_dir.mkdir()
            key_text = "\n".join(pdf_to_pages(await _save_pdf(answer_key, key_dir)))
            answers = parse_answer_key(key_text, len(questions))
    for q in questions:
        q.answer = answers.get(q.number)
        if answer_key is not None and q.answer is None and not q.needs_review:
            q.needs_review, q.review_reason = True, "No answer found in the key"
    return PaperExtraction(
        questions=questions, answers_found=len(answers), needs_review=sum(q.needs_review for q in questions)
    )


@app.post("/v1/papers/tag")
def papers_tag(req: TagRequest, llm: LLMDep) -> TagResponse:
    return _run(lambda: service.tag_question(llm, req))


# ---------------------------------------------------------------------- generation


@app.post("/v1/generate/patterns")
def generate_patterns(req: PatternsRequest, llm: LLMDep) -> PatternsResponse:
    return _run(lambda: service.generate_patterns(llm, req))


class TopicPackRequest(BaseModel):
    context: TopicContext
    pattern_names: list[str] = []


@app.post("/v1/generate/topic-pack")
def generate_topic_pack(req: TopicPackRequest, llm: LLMDep) -> TopicPack:
    return _run(lambda: service.generate_topic_pack(llm, req.context, req.pattern_names))


@app.post("/v1/lessons/chunk", response_model=Chunk)
def lesson_chunk(req: ChunkRequest, llm: LLMDep) -> Chunk:
    """Sprint 18B: one chunk of a topic's video set (concept, examiner, solve, tricks, traps, recap)."""
    return _run(lambda: make_chunk(llm, req))


@app.post("/v1/glossary/draft", response_model=Glossary)
def glossary_draft(req: GlossaryRequest, llm: LLMDep) -> Glossary:
    """Sprint 19D: English–Kannada science words for a chapter (experts approve each)."""
    return _run(lambda: make_glossary(llm, req))


@app.post("/v1/translate", response_model=TranslateResponse)
def translate_texts(req: TranslateRequest, llm: LLMDep) -> TranslateResponse:
    """Sprint 24D: a batch of app, question, lesson or tip texts into a language HQ added."""
    return _run(lambda: translate(llm, req))


@app.post("/v1/past/solve", response_model=PastSolution)
def past_solve(req: PastSolveRequest, llm: LLMDep) -> PastSolution:
    """Sprint 20C: MVA's own worked solution for a past-paper question, checked against NTA's key."""
    return _run(lambda: make_past_solution(llm, req))


@app.post("/v1/chapters/concept-map", response_model=ConceptMap)
def concept_map(req: ConceptMapRequest, llm: LLMDep) -> ConceptMap:
    """Sprint 19B: how a chapter's topics connect."""
    return _run(lambda: make_map(llm, req))


@app.post("/v1/check/explain", response_model=ExplainCheck)
def explain_back(req: ExplainRequest, llm: LLMDep) -> ExplainCheck:
    """Sprint 18C: check a student's own explanation of a solved question (never a mark)."""
    return _run(lambda: check_explanation(llm, req))


@app.post("/v1/generate/questions")
def generate_questions(req: QuestionsRequest, llm: LLMDep) -> QuestionsResponse:
    return _run(lambda: service.generate_questions(llm, req))


# -------------------------------------------------------------------------- checks


@app.post("/v1/ai/ask")
def ai_ask(req: AskRequest, llm: LLMDep) -> AskResponse:
    return _run(lambda: service.ask_teacher(llm, req))


@app.post("/v1/ai/site-draft")
def ai_site_draft(req: SiteDraftRequest, llm: LLMDep) -> SiteDraftResponse:
    return _run(lambda: service.site_draft(llm, req))


@app.post("/v1/ai/saathi")
def ai_saathi(req: SaathiRequest, llm: LLMDep) -> SaathiResponse:
    return _run(lambda: service.saathi(llm, req))


# ----------------------------------------------------------------- OMR sheets (Sprint 14B)


@app.post("/v1/omr/sheets")
def omr_sheets(req: SheetsRequest) -> Response:
    """Printable MVA answer sheets (one A4 page each), with each sheet's code printed in its strip."""
    return Response(omr_sheets_pdf(req), media_type="application/pdf")


@app.post("/v1/omr/read")
async def omr_read_photo(
    file: Annotated[UploadFile, File()],
    questions: Annotated[int, Form()] = 180,
    multiple: Annotated[bool, Form()] = False,
) -> ReadResult:
    """Reads a phone photo of a filled sheet: its code and every bubble, with doubts never guessed."""
    data = await file.read()
    if len(data) > 15 * 1024 * 1024:
        raise HTTPException(413, "Photo is larger than 15 MB")
    if not 1 <= questions <= 180:
        raise HTTPException(422, "questions must be 1-180")
    return await run_in_threadpool(omr_read, data, questions, multiple)


# ----------------------------------------------------------------- contributors (Sprint 13)

_IMAGE_TYPES = {"image/jpeg", "image/png", "image/webp"}


@app.post("/v1/contrib/parse")
async def contrib_parse_upload(
    llm: LLMDep,
    kind: Annotated[str, Form()] = "questions",
    text: Annotated[str, Form()] = "",
    file: Annotated[UploadFile | None, File()] = None,
) -> ParseResponse:
    """Splits a contributor's sheet (typed text, PDF, Word or a photo) into draft items."""
    if kind not in ("questions", "notes"):
        raise HTTPException(422, "kind must be questions or notes")
    image: tuple[str, str] | None = None
    if file is not None:
        data = await file.read()
        if len(data) > 20 * 1024 * 1024:
            raise HTTPException(413, "File is larger than 20 MB")
        name = (file.filename or "").lower()
        ctype = file.content_type or ""
        if name.endswith(".pdf") or ctype == "application/pdf":
            with tempfile.TemporaryDirectory() as d:
                path = Path(d) / "sheet.pdf"
                path.write_bytes(data)
                text = "\n".join(pdf_to_pages(path))
        elif name.endswith(".docx"):
            try:
                text = docx_text(data)
            except (KeyError, zipfile.BadZipFile) as e:
                raise HTTPException(422, "This Word file could not be read. Save it as .docx and try again.") from e
        elif ctype in _IMAGE_TYPES or name.endswith((".jpg", ".jpeg", ".png", ".webp")):
            mime = ctype if ctype in _IMAGE_TYPES else "image/png" if name.endswith(".png") else "image/jpeg"
            image = (mime, base64.b64encode(data).decode())
        else:
            text = data.decode("utf8", "replace")
    if not text.strip() and image is None:
        raise HTTPException(422, "Nothing to read: paste the text or attach a file.")
    k = "notes" if kind == "notes" else "questions"
    return await run_in_threadpool(lambda: _run(lambda: contrib_parse(llm, k, text, image)))


@app.post("/v1/templates/propose")
def templates_propose(req: ProposeRequest, llm: LLMDep) -> TemplateProposal:
    """Sprint 16A: a parametric template proposal for a checked question (an expert approves it)."""
    try:
        return _run(lambda: propose_template(llm, req))
    except ValueError as e:
        raise HTTPException(422, str(e)) from e


@app.post("/v1/contrib/assess")
def contrib_assess_question(req: AssessRequest, llm: LLMDep) -> AssessResponse:
    """Quality report for one contributed question: fills what is missing, level, signs of copying."""
    try:
        return _run(lambda: contrib_assess(llm, req))
    except ValueError as e:
        raise HTTPException(422, str(e)) from e


@app.post("/v1/ai/mayura")
def ai_mayura(req: MayuraRequest, llm: LLMDep) -> MayuraResponse:
    return _run(lambda: service.ask_mayura(llm, req))


@app.post("/v1/check/solve")
def check_solve(req: SolveRequest, llm: LLMDep) -> SolveResponse:
    return _run(lambda: service.independent_solve(llm, req))


@app.post("/v1/check/syllabus")
def check_syllabus(req: SyllabusCheckRequest, llm: LLMDep) -> SyllabusCheckResponse:
    return _run(lambda: service.syllabus_check(llm, req))


class ReadabilityRequest(BaseModel):
    text: str


@app.post("/v1/check/readability")
def check_readability(req: ReadabilityRequest) -> Readability:
    return readability(req.text)


# ------------------------------------------------------------------ 3D model library

MAX_MODEL_BYTES = 80 * 1024 * 1024


async def _read_model(upload: UploadFile) -> bytes:
    data = await upload.read()
    if len(data) > MAX_MODEL_BYTES:
        raise HTTPException(status_code=413, detail="Model larger than 80 MB")
    return data


@app.post("/v1/models/inspect")
async def models_inspect(file: Annotated[UploadFile, File()]) -> Inspection:
    try:
        return inspect_glb(await _read_model(file))
    except ModelError as e:
        raise HTTPException(status_code=422, detail=str(e)) from e


class OptimiseResult(BaseModel):
    inspection: Inspection
    glb_base64: str


@app.post("/v1/models/optimise")
async def models_optimise(file: Annotated[UploadFile, File()]) -> OptimiseResult:
    """Returns the optimised GLB (base64) and its inspection."""
    import base64

    data = await _read_model(file)
    if not optimiser_available():
        raise HTTPException(status_code=503, detail="Model optimiser is not installed on the AI service")
    try:
        before = inspect_glb(data)
        with tempfile.TemporaryDirectory() as d:
            src, dst = Path(d) / "in.glb", Path(d) / "out.glb"
            src.write_bytes(data)
            optimise(src, dst, before.triangles, MAX_TRIANGLES, MAX_TEXTURE_SIZE)
            out = dst.read_bytes()
        return OptimiseResult(inspection=inspect_glb(out), glb_base64=base64.b64encode(out).decode())
    except ModelError as e:
        raise HTTPException(status_code=422, detail=str(e)) from e


@app.post("/v1/generate/model-prompts")
def generate_model_prompts(req: ModelPromptsRequest, llm: LLMDep) -> ModelPromptsResponse:
    return _run(lambda: service.model_prompts(llm, req))


# ------------------------------------------------------------------ voice and avatar


@app.get("/v1/voice/voices")
def voice_voices() -> dict[str, list[str]]:
    return DEFAULT_VOICES


@app.post("/v1/voice/test")
def voice_test(req: VoiceRequest) -> VoiceResult:
    try:
        return synthesise(req)
    except (ProviderError, httpx.HTTPError) as e:
        raise HTTPException(status_code=502, detail=str(e)) from e


@app.post("/v1/avatar/test")
def avatar_test(req: AvatarRequest) -> AvatarResult:
    try:
        return heygen_avatars(req)
    except (ProviderError, httpx.HTTPError) as e:
        raise HTTPException(status_code=502, detail=str(e)) from e


# ------------------------------------------------------------------ scenes and look-check


@app.post("/v1/models/turntable")
async def models_turntable(file: Annotated[UploadFile, File()]) -> dict[str, str]:
    """Four PNG views (base64) rendered with the shared scene engine."""
    data = await _read_model(file)
    if not renderer_available():
        raise HTTPException(status_code=503, detail="3D renderer is not installed on the AI service")
    try:
        # Playwright's sync API must not run on the event loop
        return await run_in_threadpool(turntable, data)
    except ModelError as e:
        raise HTTPException(status_code=422, detail=str(e)) from e


@app.post("/v1/models/look-check")
def models_look_check(req: LookCheckRequest, llm: LLMDep) -> LookCheckResult:
    return _run(lambda: look_check(llm, req))


@app.post("/v1/generate/scene-draft")
def generate_scene_draft(req: SceneDraftRequest, llm: LLMDep) -> dict:
    doc: SceneDocOut = _run(lambda: ai_draft(llm, req))
    return doc.model_dump(by_alias=True, exclude_none=True)


# ------------------------------------------------------------------ lesson video pipeline
# Files are read and written in the media folder shared with the backend (MEDIA_ROOT).


def _media_ready() -> None:
    if not media_tools_available():
        raise HTTPException(status_code=503, detail="ffmpeg is not installed on the AI service")


async def _media(fn, *args):  # type: ignore[no-untyped-def]
    _media_ready()
    try:
        return await run_in_threadpool(fn, *args)
    except (MediaError, ModelError) as e:
        raise HTTPException(status_code=422, detail=str(e)) from e


@app.get("/v1/media/status")
def media_status() -> dict[str, bool]:
    return {"ffmpeg": media_tools_available(), "renderer": renderer_available()}


@app.post("/v1/media/narrate")
async def media_narrate(req: NarrationRequest) -> NarrationResult:
    return await _media(narrate, req)


@app.post("/v1/media/render-scene")
async def media_render_scene(req: RenderSceneRequest) -> RenderResult:
    if not renderer_available():
        raise HTTPException(status_code=503, detail="3D renderer is not installed on the AI service")
    return await _media(render_scene, req)


@app.post("/v1/media/avatar/start")
async def media_avatar_start(req: AvatarClipRequest) -> dict[str, str]:
    return await _media(avatar_start, req)


@app.post("/v1/media/avatar/status")
async def media_avatar_status(req: AvatarStatusRequest) -> dict:
    return await _media(avatar_status, req)


@app.post("/v1/media/fetch-clip")
async def media_fetch_clip(req: FetchClipRequest) -> RenderResult:
    return await _media(fetch_clip, req)


@app.post("/v1/media/assemble")
async def media_assemble(req: AssembleRequest) -> AssembleResult:
    return await _media(assemble, req)
