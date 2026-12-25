#!/usr/bin/env python3
"""Check that every sprint doc carries the agreed start and end reviews.

Rules (CLAUDE.md, agreed with Srini 15 Dec 2026):
- Start review: what the leaders do, their gaps, our recommendations,
  the learning lens (engagement and every question type), learner promises.
- End review (every sprint except the newest one): requirements status,
  where MVA stands against the leaders, learner promises, learning lens.
- docs/sprints/leader-tracker.md has a section for every sprint doc.

A section counts when a line starting with '#' or '**' names it.
Run: python3 scripts/check_sprint_reviews.py
"""
from __future__ import annotations

import pathlib
import re
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent / "docs" / "sprints"

START = {
    "What the leaders do": r"what the (market )?leaders",
    "Their gaps": r"their gaps?\b|where they fall short",
    "Our recommendations": r"recommendations|what makes mva unique|what mva does|how mva does better|mva approach",
    "Learning lens": r"learning lens",
    "Learner promises": r"learner promises",
}
END = {
    "Requirements status": r"status of every requirement|^requirements\b|requirements status|what was built",
    "Where MVA stands against the leaders": r"where mva (now )?stands|leaders vs mva|what the leaders do|leaders \(as checked",
    "Learner promises": r"learner promises",
    "Learning lens": r"learning lens",
}
# Agreed 25 Dec 2026: from Sprint 17 every end review includes the learner walkthrough scorecard,
# and from Sprint 16 a gap scorecard (leaders vs MVA, 0–10).
WALKTHROUGH = (r"learner walkthrough", 17)
GAPS = (r"gap scorecard", 16)
END_MARK = re.compile(r"^#+\s*end-of-sprint review", re.I | re.M)


def labels(text: str) -> list[str]:
    out = []
    for line in text.splitlines():
        s = line.strip()
        if s.startswith("#") or s.startswith("**"):
            out.append(s.lstrip("#* ").lower())
    return out


def missing(text: str, rules: dict[str, str]) -> list[str]:
    found = labels(text)
    return [name for name, rx in rules.items() if not any(re.search(rx, f) for f in found)]


def main() -> int:
    docs = sorted(ROOT.glob("sprint-[0-9][0-9].md"))
    if not docs:
        print("No sprint docs found")
        return 1
    newest = docs[-1]
    tracker = (ROOT / "leader-tracker.md").read_text() if (ROOT / "leader-tracker.md").exists() else ""
    problems: list[str] = []
    for doc in docs:
        n = int(doc.stem.split("-")[1])
        text = doc.read_text()
        m = END_MARK.search(text)
        start, end = (text[: m.start()], text[m.start():]) if m else (text, "")
        for name in missing(start, START):
            problems.append(f"{doc.name}: start review lacks '{name}'")
        if doc != newest:
            if not m:
                problems.append(f"{doc.name}: no '## End-of-sprint review'")
            else:
                for name in missing(end, END):
                    problems.append(f"{doc.name}: end review lacks '{name}'")
                if n >= WALKTHROUGH[1] and not any(re.search(WALKTHROUGH[0], f) for f in labels(end)):
                    problems.append(f"{doc.name}: end review lacks 'Learner walkthrough'")
                if n >= GAPS[1] and not any(re.search(GAPS[0], f) for f in labels(end)):
                    problems.append(f"{doc.name}: end review lacks 'Gap scorecard'")
        if not re.search(rf"^##\s+Sprint {n}\b", tracker, re.M):
            problems.append(f"leader-tracker.md: no '## Sprint {n}' section")
    for p in problems:
        print(f"::error::{p}")
    print(f"Checked {len(docs)} sprint docs: {'OK' if not problems else f'{len(problems)} problem(s)'}")
    return 1 if problems else 0


if __name__ == "__main__":
    sys.exit(main())
