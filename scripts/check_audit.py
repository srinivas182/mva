#!/usr/bin/env python3
"""Sprint 16A: fail CI on high or critical advisories unless accepted in docs/security/audit-allowlist.json (with a reason and a review date)."""

import datetime
import json
import pathlib
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
allow = json.loads((ROOT / "docs/security/audit-allowlist.json").read_text())
today = datetime.date.today().isoformat()
problems = []

for section in ("npm", "python"):
    for e in allow[section]:
        if e["review_by"] < today:
            problems.append(f"{section}: allowlist entry for {e['package']} passed its review date {e['review_by']}")


def ids(entries):
    return {i for e in entries for i in e["id"].split()}


mode = sys.argv[1] if len(sys.argv) > 1 else "npm"
if mode == "npm":
    ok = ids(allow["npm"])
    # Sprint 25B (security audit): the portals' own lock file (backend/) was not checked before.
    for where in (ROOT, ROOT / "backend"):
        out = subprocess.run(["npm", "audit", "--omit=dev", "--json"], cwd=where, capture_output=True, text=True).stdout
        data = json.loads(out or "{}")
        for name, v in data.get("vulnerabilities", {}).items():
            if v["severity"] not in ("high", "critical"):
                continue
            advisories = [x["url"].rsplit("/", 1)[-1] for x in v["via"] if isinstance(x, dict)]
            if advisories and all(a in ok for a in advisories):
                continue
            if not advisories and all(isinstance(x, str) for x in v["via"]):
                continue  # flagged only because a dependency is (reported under that dependency)
            problems.append(f"npm ({where.name}): {name} ({v['severity']}): {', '.join(advisories)}")
else:
    cmd = ["pip-audit", "."] + [arg for i in ids(allow["python"]) for arg in ("--ignore-vuln", i)]
    r = subprocess.run(cmd, cwd=ROOT / "services/ai-media")
    if r.returncode:
        problems.append("python: pip-audit found advisories not in the allowlist")

for p in problems:
    print(p)
sys.exit(1 if problems else 0)
