"""Syllabus PDF → curriculum tree.

Handles the three official layouts MVA uses today:

* NEET UG (NMC): subject headings, then ``UNIT n: TITLE`` blocks. Government office
  stamps (file numbers, "Generated from eOffice …") are printed on every page and break
  the text mid-sentence; they are removed as page boilerplate.
* JEE Main (NTA): same unit style, sometimes with the subject on the first unit line
  (``MATHEMATICS UNIT 1: …``) and Chemistry sections (Physical / Inorganic / Organic).
  Papers 2A (B.Arch.) and 2B (B.Planning) are out of scope and are skipped.
* JEE Advanced (IITs): subject headings, then short topic headings without unit numbers.

The output is a draft. HQ reviews and edits it before anything is generated from it.
"""

from __future__ import annotations

import re
import shutil
import subprocess
from collections import Counter
from pathlib import Path

from pydantic import BaseModel, Field

SUBJECTS = ("PHYSICS", "CHEMISTRY", "BIOLOGY", "MATHEMATICS", "BOTANY", "ZOOLOGY")
SECTION_HEADINGS = ("PHYSICAL CHEMISTRY", "INORGANIC CHEMISTRY", "ORGANIC CHEMISTRY")
DEFAULT_STOP_MARKERS = ("PAPER 2A", "PAPER 2B", "(B.ARCH", "(B.PLANNING", "APTITUDE TEST")

UNIT_RE = re.compile(
    r"^(?:(?P<subject>[A-Z]{5,})\s*)?UNITS?\s*[-–]?\s*(?P<label>[0-9]+|[IVXL]+)\s*[:.\-–]?\s*(?P<title>.+?)\s*:?\s*$"
)
TERMINAL = (".", ";", ":", ",")


class Topic(BaseModel):
    title: str
    order: int


class Unit(BaseModel):
    label: str
    title: str
    order: int
    section: str | None = None
    text: str = ""
    topics: list[Topic] = Field(default_factory=list)


class Subject(BaseModel):
    name: str
    order: int
    units: list[Unit] = Field(default_factory=list)


class SyllabusTree(BaseModel):
    style: str  # "units" or "headings"
    title: str | None = None
    subjects: list[Subject]
    removed_lines: int = 0
    warnings: list[str] = Field(default_factory=list)


# --------------------------------------------------------------------------- text


def pdf_to_pages(path: Path) -> list[str]:
    """Extract text per page. Poppler's ``pdftotext`` gives the cleanest reading order;
    pypdf is the fallback when poppler is not installed."""
    if shutil.which("pdftotext"):
        out = subprocess.run(
            ["pdftotext", "-enc", "UTF-8", str(path), "-"], capture_output=True, check=True, timeout=60
        ).stdout.decode("utf-8", errors="replace")
        pages = out.split("\f")
    else:  # pragma: no cover - exercised only where poppler is missing
        from pypdf import PdfReader

        pages = [(p.extract_text() or "") for p in PdfReader(str(path)).pages]
    return [p for p in pages if p.strip()]


def _norm(line: str) -> str:
    return re.sub(r"\d+", "#", re.sub(r"\s+", " ", line.strip().lower()))


def strip_boilerplate(pages: list[str]) -> tuple[list[str], int]:
    """Remove lines repeated on many pages (stamps, running headers) and bare page numbers.

    A line counts as boilerplate when, with digits normalised, it appears on at least
    three pages and on at least a quarter of all pages.
    """
    page_lines = [[ln for ln in p.splitlines()] for p in pages]
    seen: Counter[str] = Counter()
    for lines in page_lines:
        seen.update({_norm(ln) for ln in lines if ln.strip()})
    threshold = max(3, len(pages) // 4)
    boiler = {k for k, n in seen.items() if n >= threshold and k.upper().strip() not in SUBJECTS}
    kept: list[str] = []
    removed = 0
    for lines in page_lines:
        for ln in lines:
            s = ln.strip()
            if not s:
                continue
            if _norm(s) in boiler or re.fullmatch(r"[\d\s]+", s):
                removed += 1
                continue
            kept.append(s)
    return kept, removed


# ------------------------------------------------------------------------ parsing


def _subject_of(line: str) -> str | None:
    s = re.sub(r"^part\s*[-–]?\s*[ivx]+\s*", "", line.strip(), flags=re.I).strip().upper()
    return s.title() if s in SUBJECTS else None


def _is_stop(line: str, markers: tuple[str, ...]) -> bool:
    up = line.upper()
    return line.lower().startswith("syllabus for") and any(m in up for m in markers)


def split_topics(text: str) -> list[Topic]:
    """Split a unit's text into topic lines (sentences, semicolon items and bullets)."""
    text = re.sub(r"\s+", " ", text.replace("•", "\n• ")).strip()
    parts = re.split(r";\s*|(?<=\.)\s+(?=[A-Z•])|\s*•\s*", text)
    topics: list[Topic] = []
    for part in parts:
        title = part.strip(" .;:-–").strip()
        if len(title) < 3 or not re.search(r"[A-Za-z]", title):
            continue
        topics.append(Topic(title=title[:300], order=len(topics) + 1))
    return topics


SMALL_WORDS = {"and", "of", "in", "its", "the", "to", "for", "on", "with", "a", "an"}


def smart_title(text: str) -> str:
    """Title-case an ALL CAPS heading, keeping small words lower case ("Cell Structure and Function")."""
    if text != text.upper():
        return text
    words = re.sub(r"\s+", " ", text).lower().split(" ")
    return " ".join(w if (i and w in SMALL_WORDS) else w[:1].upper() + w[1:] for i, w in enumerate(words))


def _looks_like_heading(line: str, prev: str | None) -> bool:
    words = line.split()
    if not words or len(words) > 7 or len(line) > 60:
        return False
    starts_ok = line[0].isupper() or re.match(r"^[a-z]-[A-Z]", line) is not None  # e.g. "s-Block Elements"
    if line.rstrip().endswith(TERMINAL) or not starts_ok:
        return False
    if ":" in line or re.search(r"\d", line):
        return False
    return prev is None or prev.rstrip().endswith((".", ";", ")")) or _subject_of(prev) is not None


def parse_lines(lines: list[str], stop_markers: tuple[str, ...] = DEFAULT_STOP_MARKERS) -> SyllabusTree:
    title = next((ln for ln in lines[:6] if "syllabus" in ln.lower() and not ln.lower().startswith("note")), None)
    has_units = any(UNIT_RE.match(ln) for ln in lines)
    subjects: list[Subject] = []
    section: str | None = None
    current: Unit | None = None
    body: list[str] = []
    warnings: list[str] = []

    def close() -> None:
        nonlocal current, body
        if current is not None:
            current.text = " ".join(body).strip()
            current.topics = split_topics(current.text)
            if not current.topics:
                warnings.append(f"{subjects[-1].name}: '{current.title}' has no topics")
        current, body = None, []

    def subject(name: str) -> Subject:
        nonlocal section
        section = None
        subjects.append(Subject(name=name, order=len(subjects) + 1))
        return subjects[-1]

    prev: str | None = None
    for line in lines:
        if _is_stop(line, stop_markers) and subjects:
            break
        if line.lower().startswith(("syllabus for", "note:")) or re.match(r"^jee \(advanced\)", line, re.I):
            prev = line
            continue
        if name := _subject_of(line):
            close()
            subject(name)
            prev = line
            continue
        if line.strip().upper() in SECTION_HEADINGS:
            close()
            section = line.strip().title()
            prev = line
            continue
        m = UNIT_RE.match(line) if has_units else None
        if m:
            close()
            if m.group("subject") and m.group("subject").upper() in SUBJECTS:
                subject(m.group("subject").title())
            if not subjects:
                subject("General")
            units = subjects[-1].units
            current = Unit(
                label=m.group("label"),
                title=smart_title(m.group("title").strip().rstrip(":").strip()),
                order=len(units) + 1,
                section=section,
            )
            units.append(current)
        elif not has_units and subjects and _looks_like_heading(line, prev):
            close()
            units = subjects[-1].units
            current = Unit(label=str(len(units) + 1), title=line.strip(), order=len(units) + 1, section=section)
            units.append(current)
        elif current is not None:
            body.append(line)
        prev = line
    close()

    for s in subjects:
        if not s.units:
            warnings.append(f"{s.name}: no units found")
    return SyllabusTree(
        style="units" if has_units else "headings",
        title=title,
        subjects=[s for s in subjects if s.units],
        warnings=warnings,
    )


def parse_pdf(path: Path, stop_markers: tuple[str, ...] = DEFAULT_STOP_MARKERS) -> SyllabusTree:
    lines, removed = strip_boilerplate(pdf_to_pages(path))
    tree = parse_lines(lines, stop_markers)
    tree.removed_lines = removed
    return tree
