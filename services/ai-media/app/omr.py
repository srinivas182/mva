"""OMR answer sheets (Sprint 14B): print them, then read a phone photo of a filled sheet.

One fixed A4 layout (drawn here, read here, so the two always agree):
- four large black corner squares to find and straighten the sheet in a photo, and a small square
  at the top centre to tell which way up it is;
- a strip of 24 squares carrying the sheet's code (20 bits) and a 4-bit check, so a photo is
  matched to the right student and paper without any typing;
- up to 180 questions in columns of 45 rows, 4 bubbles (A–D) each, like the NEET sheet.

Reading never guesses: a faint mark, two marks for one question or a stray mark comes back as a
doubt for the student (or lecturer) to confirm.
"""

from __future__ import annotations

import io
from dataclasses import dataclass

import cv2
import numpy as np
from pydantic import BaseModel, Field

# --------------------------------------------------------------------------------------- layout

W, H = 1240, 1754  # A4 at 150 dpi
MARK = 60  # corner square side
MARGIN = 48
CORNERS = [  # centres of the corner squares, clockwise from top left
    (MARGIN + MARK / 2, MARGIN + MARK / 2),
    (W - MARGIN - MARK / 2, MARGIN + MARK / 2),
    (W - MARGIN - MARK / 2, H - MARGIN - MARK / 2),
    (MARGIN + MARK / 2, H - MARGIN - MARK / 2),
]
ORIENT = (W // 2, MARGIN + 15, 30)  # x centre, y centre, side
CODE_BITS, CHECK_BITS = 20, 4
STRIP_Y, STRIP_X, STRIP_STEP, STRIP_SIDE = 262, 250, 32, 24
ROWS, COLS, OPTIONS = 45, 4, "ABCD"
GRID_TOP, ROW_H = 330, 28.6
COL_X0, COL_W = 92, 272
BUBBLE_DX, BUBBLE_STEP, BUBBLE_R = 74, 46, 11
MAX_QUESTIONS = ROWS * COLS


def check(code: int) -> int:
    return (code * 7 + (code >> 4) + (code >> 12)) % 16


def bits_of(code: int) -> list[int]:
    value = (code << CHECK_BITS) | check(code)
    n = CODE_BITS + CHECK_BITS
    return [(value >> (n - 1 - i)) & 1 for i in range(n)]


def strip_box(i: int) -> tuple[int, int, int, int]:
    x = STRIP_X + i * STRIP_STEP
    return x, STRIP_Y, x + STRIP_SIDE, STRIP_Y + STRIP_SIDE


def bubble(q: int, option: int) -> tuple[int, int]:
    """Centre of the bubble for question q (0-based) and option (0-based)."""
    col, row = divmod(q, ROWS)
    x = COL_X0 + col * COL_W + BUBBLE_DX + option * BUBBLE_STEP
    y = GRID_TOP + row * ROW_H + ROW_H / 2
    return int(round(x)), int(round(y))


# --------------------------------------------------------------------------------------- drawing


class SheetSpec(BaseModel):
    code: int = Field(ge=1, lt=2**CODE_BITS)
    title: str = Field(max_length=90)
    name: str = Field(default="", max_length=60)
    questions: int = Field(ge=1, le=MAX_QUESTIONS)


class SheetsRequest(BaseModel):
    sheets: list[SheetSpec] = Field(min_length=1, max_length=200)


def _text(img: np.ndarray, s: str, xy: tuple[int, int], scale: float = 0.6, bold: int = 1) -> None:
    cv2.putText(img, s, xy, cv2.FONT_HERSHEY_SIMPLEX, scale, (20, 20, 20), bold, cv2.LINE_AA)


def draw(spec: SheetSpec) -> np.ndarray:
    """The sheet as a grey image at 150 dpi (white paper, black print)."""
    img = np.full((H, W), 255, np.uint8)
    for cx, cy in CORNERS:
        cv2.rectangle(img, (int(cx - MARK / 2), int(cy - MARK / 2)), (int(cx + MARK / 2), int(cy + MARK / 2)), 0, -1)
    ox, oy, side = ORIENT
    cv2.rectangle(img, (ox - side // 2, oy - side // 2), (ox + side // 2, oy + side // 2), 0, -1)
    _text(img, "Mayura Virtual Academy - answer sheet", (MARGIN + MARK + 30, 100), 0.85, 2)
    _text(img, spec.title[:60], (MARGIN + MARK + 30, 140), 0.7, 2)
    _text(img, f"Name: {spec.name}" if spec.name else "Name: ______________________", (MARGIN + MARK + 30, 180), 0.7)
    _text(img, "Fill one bubble fully with a dark pen. To change, use a new sheet.", (MARGIN + MARK + 30, 215), 0.55)
    _text(img, f"Sheet {spec.code}", (MARGIN, STRIP_Y + 20), 0.55)
    for i, bit in enumerate(bits_of(spec.code)):
        x0, y0, x1, y1 = strip_box(i)
        cv2.rectangle(img, (x0, y0), (x1, y1), 0, -1 if bit else 1)
    for q in range(spec.questions):
        col, row = divmod(q, ROWS)
        _, y = bubble(q, 0)
        _text(img, f"{q + 1}", (COL_X0 + col * COL_W, y + 6), 0.55, 1)
        for o, label in enumerate(OPTIONS):
            x, y = bubble(q, o)
            cv2.circle(img, (x, y), BUBBLE_R, 0, 1, cv2.LINE_AA)
            cv2.putText(img, label, (x - 5, y + 5), cv2.FONT_HERSHEY_SIMPLEX, 0.38, 110, 1, cv2.LINE_AA)
    return img


def sheets_pdf(req: SheetsRequest) -> bytes:
    """All sheets as one A4 PDF, one sheet per page."""
    from reportlab.lib.pagesizes import A4
    from reportlab.lib.utils import ImageReader
    from reportlab.pdfgen import canvas

    out = io.BytesIO()
    c = canvas.Canvas(out, pagesize=A4)
    for spec in req.sheets:
        ok, png = cv2.imencode(".png", draw(spec))
        assert ok
        c.drawImage(ImageReader(io.BytesIO(png.tobytes())), 0, 0, width=A4[0], height=A4[1])
        c.showPage()
    c.save()
    return out.getvalue()


# --------------------------------------------------------------------------------------- reading


class Mark(BaseModel):
    question: int  # 1-based
    marked: list[str]
    fill: list[float]
    doubt: str | None = None  # "two_marks", "faint", None


class ReadResult(BaseModel):
    ok: bool
    code: int | None = None
    problem: str | None = None  # why the photo could not be read, in plain words
    marks: list[Mark] = Field(default_factory=list)


FILLED, FAINT = 0.4, 0.07  # share of a bubble filled, above the photo's empty bubbles


class SheetNotFound(Exception):
    pass


@dataclass
class _Square:
    cx: float
    cy: float
    area: float


def _corner_squares(gray: np.ndarray) -> list[_Square]:
    blur = cv2.GaussianBlur(gray, (5, 5), 0)
    # Local thresholds cope with shadows; the block is larger than a corner square so it stays solid.
    block = max(51, (max(gray.shape) // 16) | 1)
    bw = cv2.adaptiveThreshold(blur, 255, cv2.ADAPTIVE_THRESH_MEAN_C, cv2.THRESH_BINARY_INV, block, 25)
    contours, _ = cv2.findContours(bw, cv2.RETR_LIST, cv2.CHAIN_APPROX_SIMPLE)
    img_area = gray.shape[0] * gray.shape[1]
    found: list[_Square] = []
    for c in contours:
        area = cv2.contourArea(c)
        if area < img_area * 0.0004 or area > img_area * 0.02:
            continue
        x, y, w, h = cv2.boundingRect(c)
        if not 0.7 < w / h < 1.4:
            continue
        hull = cv2.contourArea(cv2.convexHull(c))
        if hull == 0 or area / hull < 0.9 or area / (w * h) < 0.8:
            continue
        m = cv2.moments(c)
        found.append(_Square(m["m10"] / m["m00"], m["m01"] / m["m00"], area))
    found.sort(key=lambda s: -s.area)
    if len(found) < 4:
        raise SheetNotFound(
            "Could not find the four black corner squares. Photograph the whole sheet, flat, in good light."
        )
    big = found[:4]
    if big[3].area < big[0].area * 0.45:
        raise SheetNotFound("Some corner squares are hidden. Keep all four corners inside the photo.")
    return big


def _order(points: list[_Square]) -> np.ndarray:
    pts = np.array([[p.cx, p.cy] for p in points], np.float32)
    s, d = pts.sum(1), np.diff(pts, axis=1).ravel()
    return np.array([pts[np.argmin(s)], pts[np.argmin(d)], pts[np.argmax(s)], pts[np.argmax(d)]], np.float32)


def _dark(bw: np.ndarray, x0: int, y0: int, x1: int, y1: int) -> float:
    cell = bw[max(0, y0) : max(0, y1), max(0, x0) : max(0, x1)]
    return float(cell.mean() / 255) if cell.size else 0.0


def _straighten(gray: np.ndarray) -> np.ndarray:
    src = _order(_corner_squares(gray))
    dst = np.array(CORNERS, np.float32)
    m = cv2.getPerspectiveTransform(src, dst)
    return cv2.warpPerspective(gray, m, (W, H), flags=cv2.INTER_LINEAR, borderValue=255)


def _binary(sheet: np.ndarray) -> np.ndarray:
    return cv2.adaptiveThreshold(sheet, 255, cv2.ADAPTIVE_THRESH_MEAN_C, cv2.THRESH_BINARY_INV, 51, 18)


def _upright(bw: np.ndarray) -> bool:
    ox, oy, side = ORIENT
    return _dark(bw, ox - side // 3, oy - side // 3, ox + side // 3, oy + side // 3) > 0.6


def _code(bw: np.ndarray) -> int | None:
    bits = []
    for i in range(CODE_BITS + CHECK_BITS):
        x0, y0, x1, y1 = strip_box(i)
        pad = STRIP_SIDE // 4
        bits.append(1 if _dark(bw, x0 + pad, y0 + pad, x1 - pad, y1 - pad) > 0.5 else 0)
    value = int("".join(map(str, bits)), 2)
    code, chk = value >> CHECK_BITS, value & 0xF
    return code if code > 0 and check(code) == chk else None


def _darkness(sheet: np.ndarray) -> np.ndarray:
    """How dark each pixel is compared with the paper around it (0 paper, 1 black), so shadows do not count."""
    paper = cv2.dilate(sheet, np.ones((25, 25), np.uint8))
    return 1 - sheet.astype(np.float32) / np.maximum(paper, 1)


def _fill(dark: np.ndarray, x: int, y: int) -> float:
    r = BUBBLE_R - 4
    mask = np.zeros((2 * r + 1, 2 * r + 1), np.uint8)
    cv2.circle(mask, (r, r), r, 1, -1)
    cell = dark[y - r : y + r + 1, x - r : x + r + 1]
    if cell.shape != mask.shape:
        return 0.0
    return float(cell[mask == 1].mean())


def read(data: bytes, questions: int = MAX_QUESTIONS, multiple: bool = False) -> ReadResult:
    """Reads a photo of a filled sheet. ``multiple``: questions may have more than one answer."""
    arr = np.frombuffer(data, np.uint8)
    img = cv2.imdecode(arr, cv2.IMREAD_GRAYSCALE)
    if img is None:
        return ReadResult(ok=False, problem="This file is not a photo we can open. Send a JPG or PNG.")
    scale = 2000 / max(img.shape)
    if scale < 1:
        img = cv2.resize(img, None, fx=scale, fy=scale, interpolation=cv2.INTER_AREA)
    try:
        sheet = _straighten(img)
    except SheetNotFound as e:
        return ReadResult(ok=False, problem=str(e))
    bw = _binary(sheet)
    if not _upright(bw):
        sheet = cv2.rotate(sheet, cv2.ROTATE_180)
        bw = _binary(sheet)
        if not _upright(bw):
            return ReadResult(
                ok=False, problem="This does not look like an MVA answer sheet. Print a new one from the app."
            )
    code = _code(bw)
    if code is None:
        return ReadResult(
            ok=False, problem="The sheet's code strip could not be read. Make sure the top of the sheet is clear."
        )
    dark = _darkness(sheet)
    n = min(questions, MAX_QUESTIONS)
    raw = np.array([[_fill(dark, *bubble(q, o)) for o in range(len(OPTIONS))] for q in range(n)])
    # Most bubbles are empty: their printed ring and letter set the baseline for this photo.
    base = float(np.median(raw)) if raw.size else 0.0
    marks: list[Mark] = []
    for q in range(n):
        fills = [round(float(np.clip((d - base) / max(0.05, 1 - base), 0, 1)), 2) for d in raw[q]]
        chosen = [OPTIONS[o] for o, f in enumerate(fills) if f >= FILLED]
        faint = [OPTIONS[o] for o, f in enumerate(fills) if FAINT <= f < FILLED]
        doubt = None
        if len(chosen) > 1 and not multiple:
            doubt = "two_marks"
        elif faint:
            doubt = "faint"
        marks.append(Mark(question=q + 1, marked=chosen, fill=fills, doubt=doubt))
    return ReadResult(ok=True, code=code, marks=marks)
