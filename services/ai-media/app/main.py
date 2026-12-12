"""HTTP entry point for AI and media workers.

Sprint 0 exposes health and the 3D model budget check; generation, verification and
video assembly endpoints arrive from Sprint 1 onward.
"""

from fastapi import FastAPI

from app.budgets import BudgetViolation, ModelMeta, check_model_budget

app = FastAPI(title="MVA AI & Media", version="0.1.0")


@app.get("/health")
def health() -> dict[str, str]:
    return {"status": "ok", "service": "ai-media"}


@app.post("/v1/models/budget-check")
def model_budget_check(meta: ModelMeta) -> dict[str, object]:
    violations: list[BudgetViolation] = check_model_budget(meta)
    return {"publishable": not violations, "violations": [v.model_dump() for v in violations]}
