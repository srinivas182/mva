"""OMR sheets (Sprint 14B): a printed sheet, filled and photographed at an angle, is read back exactly."""

import cv2
import numpy as np
from fastapi.testclient import TestClient

from app.main import app
from app.omr import SheetSpec, bits_of, bubble, check, draw, read

client = TestClient(app)


def fill(img: np.ndarray, q: int, option: int, shade: int = 40, part: float = 1.0) -> None:
    x, y = bubble(q, option)
    if part >= 1:
        cv2.circle(img, (x, y), 10, shade, -1)
    else:  # a light, half-done mark
        cv2.ellipse(img, (x, y), (9, 9), 0, 0, 360 * part, shade, -1)


def photo(sheet: np.ndarray, angle: float = 6, flip: bool = False) -> bytes:
    """The sheet as a phone photo: on a desk, tilted, in perspective, uneven light, JPEG."""
    h, w = sheet.shape
    canvas = np.full((h + 500, w + 500), 120, np.uint8)  # a grey desk
    canvas[250 : 250 + h, 250 : 250 + w] = sheet
    if flip:
        canvas = cv2.rotate(canvas, cv2.ROTATE_180)
    ch, cw = canvas.shape
    rot = cv2.getRotationMatrix2D((cw / 2, ch / 2), angle, 1)
    canvas = cv2.warpAffine(canvas, rot, (cw, ch), borderValue=120)
    src = np.float32([[0, 0], [cw, 0], [cw, ch], [0, ch]])
    dst = np.float32([[60, 20], [cw - 30, 70], [cw - 10, ch - 10], [20, ch - 60]])
    canvas = cv2.warpPerspective(canvas, cv2.getPerspectiveTransform(src, dst), (cw, ch), borderValue=120)
    light = np.tile(np.linspace(0.75, 1.05, cw), (ch, 1))  # a shadow on one side
    noisy = np.clip(canvas * light + np.random.default_rng(1).normal(0, 6, canvas.shape), 0, 255).astype(np.uint8)
    ok, jpg = cv2.imencode(".jpg", noisy, [cv2.IMWRITE_JPEG_QUALITY, 80])
    assert ok
    return jpg.tobytes()


EXPECTED = {q: "ABCD"[int(v)] for q, v in enumerate(np.random.default_rng(7).integers(0, 4, 180)) if q not in (5, 6, 7)}


def filled_sheet() -> np.ndarray:
    img = draw(SheetSpec(code=123456, title="NEET full mock", name="Asha Kumari", questions=180))
    for q, label in EXPECTED.items():
        fill(img, q, "ABCD".index(label))
    fill(img, 5, 1, shade=190, part=0.5)  # a faint half mark
    fill(img, 6, 0)
    fill(img, 6, 2)  # two marks
    return img


def test_check_bits_catch_a_wrong_code():
    assert len(bits_of(5)) == 24
    assert check(123456) != check(123457) or check(123456) != check(123458)


def test_a_tilted_photo_in_uneven_light_is_read_exactly():
    img = filled_sheet()
    out = read(photo(img), questions=180)
    assert out.ok, out.problem
    assert out.code == 123456
    for m in out.marks:
        q = m.question - 1
        if q == 5:
            assert m.marked == [] and m.doubt == "faint"
        elif q == 6:
            assert m.doubt == "two_marks" and set(m.marked) >= {"A", "C"}
        elif q == 7:
            assert m.marked == [] and m.doubt is None
        else:
            assert m.marked == [EXPECTED[q]], (m.question, m.fill)


def test_an_upside_down_photo_is_turned_round():
    out = read(photo(filled_sheet(), angle=-4, flip=True), questions=10)
    assert out.ok and out.code == 123456 and len(out.marks) == 10


def test_problems_come_back_in_plain_words():
    blank = np.full((1200, 900), 200, np.uint8)
    ok, jpg = cv2.imencode(".jpg", blank)
    out = read(jpg.tobytes())
    assert not out.ok and "corner" in out.problem
    assert not read(b"not an image").ok


def test_endpoints_print_sheets_and_read_a_photo():
    r = client.post(
        "/v1/omr/sheets", json={"sheets": [{"code": 42, "title": "Chapter test", "name": "Ravi", "questions": 30}] * 2}
    )
    assert r.status_code == 200 and r.headers["content-type"] == "application/pdf"
    assert r.content[:4] == b"%PDF" and r.content.count(b"/Type /Page") >= 2
    jpg = photo(filled_sheet())
    r = client.post("/v1/omr/read", data={"questions": "20"}, files={"file": ("sheet.jpg", jpg, "image/jpeg")})
    assert r.status_code == 200, r.text
    body = r.json()
    assert body["ok"] and body["code"] == 123456 and len(body["marks"]) == 20
