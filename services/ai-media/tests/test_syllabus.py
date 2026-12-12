"""Parser tests against the official syllabus PDFs MVA launches with."""

from pathlib import Path

import pytest

from app.syllabus import parse_lines, parse_pdf, smart_title, split_topics, strip_boilerplate

FIX = Path(__file__).parent / "fixtures" / "syllabus"


def units(tree, subject):
    return next(s for s in tree.subjects if s.name == subject).units


def test_neet_2026_has_three_subjects_and_fifty_units() -> None:
    tree = parse_pdf(FIX / "neet-2026-syllabus.pdf")
    assert tree.style == "units"
    assert [(s.name, len(s.units)) for s in tree.subjects] == [("Physics", 20), ("Chemistry", 20), ("Biology", 10)]
    optics = units(tree, "Physics")[15]
    assert optics.title == "Optics"
    titles = [t.title for t in optics.topics]
    assert "Total internal reflection and its applications" in titles
    # government office stamps printed on every page are removed, not merged into topics
    assert not any(
        "eOffice" in t or "File No" in t for u in units(tree, "Physics") for t in [x.title for x in u.topics]
    )
    assert tree.removed_lines > 0


def test_neet_units_keep_chemistry_sections_and_readable_titles() -> None:
    tree = parse_pdf(FIX / "neet-2026-syllabus.pdf")
    chem = units(tree, "Chemistry")
    assert chem[0].section == "Physical Chemistry"
    assert chem[-1].section == "Organic Chemistry"
    assert units(tree, "Biology")[2].title == "Cell Structure and Function"


def test_jee_main_reads_paper_one_only() -> None:
    tree = parse_pdf(FIX / "jee-main-2027-syllabus.pdf")
    assert [(s.name, len(s.units)) for s in tree.subjects] == [("Mathematics", 14), ("Physics", 20), ("Chemistry", 20)]
    all_titles = " ".join(u.title for s in tree.subjects for u in s.units)
    assert "Aptitude" not in all_titles and "Planning" not in all_titles


def test_jee_advanced_uses_topic_headings() -> None:
    tree = parse_pdf(FIX / "jee-advanced-2026-syllabus.pdf")
    assert tree.style == "headings"
    assert [s.name for s in tree.subjects] == ["Chemistry", "Mathematics", "Physics"]
    chem = [u.title for u in units(tree, "Chemistry")]
    for heading in ("Solid State", "Surface Chemistry", "s-Block Elements", "Isolation of Metals", "Polymers"):
        assert heading in chem
    assert [u.title for u in units(tree, "Physics")][-1] == "Modern Physics"


def test_boilerplate_needs_repetition_across_pages() -> None:
    topics = ["Optics", "Kinematics", "Gravitation", "Waves", "Heat", "Atoms", "Nuclei", "Magnetism"]
    pages = [f"Stamp No. {i}\n{t} basics." for i, t in enumerate(topics)]
    kept, removed = strip_boilerplate(pages)
    assert removed == 8 and kept == [f"{t} basics." for t in topics]


def test_parse_lines_with_subject_on_unit_line() -> None:
    tree = parse_lines(["MATHEMATICS UNIT 1: SETS:", "Sets; Relations.", "PHYSICS", "UNIT 1: KINEMATICS", "Motion."])
    assert [(s.name, [u.title for u in s.units]) for s in tree.subjects] == [
        ("Mathematics", ["Sets"]),
        ("Physics", ["Kinematics"]),
    ]


@pytest.mark.parametrize(
    ("text", "expected"),
    [
        ("Ray optics; Lenses. Prisms", ["Ray optics", "Lenses", "Prisms"]),
        ("• Cell theory • Cell cycle", ["Cell theory", "Cell cycle"]),
    ],
)
def test_split_topics(text: str, expected: list[str]) -> None:
    assert [t.title for t in split_topics(text)] == expected


def test_smart_title() -> None:
    assert smart_title("CELL STRUCTURE AND FUNCTION") == "Cell Structure and Function"
    assert smart_title("Already Mixed") == "Already Mixed"
