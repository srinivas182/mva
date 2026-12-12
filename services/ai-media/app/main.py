"""HTTP entry point for AI and media workers.

Called only by the Laravel backend (queue jobs). Sprint 1 adds syllabus parsing, past-paper
extraction, content generation and automatic checks.
"""

from __future__ import annotations

import tempfile
from collections.abc import Callable
from pathlib import Path
from typing import Annotated

from fastapi import Depends, FastAPI, File, HTTPException, UploadFile
from pydantic import BaseModel

from app.ai import service
from app.ai.llm import LLM, LLMError, get_llm
from app.ai.schemas import (
    PatternsRequest,
    PatternsResponse,
    QuestionsRequest,
    QuestionsResponse,
    SolveRequest,
    SolveResponse,
    SyllabusCheckRequest,
    SyllabusCheckResponse,
    TagRequest,
    TagResponse,
    TopicContext,
    TopicPack,
)
from app.budgets import BudgetViolation, ModelMeta, check_model_budget
from app.syllabus import SyllabusTree, parse_pdf, pdf_to_pages
from app.text_checks import ExtractedQuestion, Readability, extract_questions, parse_answer_key, readability

app = FastAPI(title="MVA AI & Media", version="0.2.0")
MAX_PDF_BYTES = 30 * 1024 * 1024


def llm_dep() -> LLM:
    return get_llm()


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


@app.post("/v1/generate/questions")
def generate_questions(req: QuestionsRequest, llm: LLMDep) -> QuestionsResponse:
    return _run(lambda: service.generate_questions(llm, req))


# -------------------------------------------------------------------------- checks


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
