"""3D model phone budgets; mirrors packages/shared/src/budgets.ts."""

from pydantic import BaseModel

MAX_TRIANGLES = 50_000
MAX_TEXTURE_SIZE = 1024
MAX_GLB_BYTES = 3 * 1024 * 1024


class ModelMeta(BaseModel):
    triangles: int
    largest_texture: int
    glb_bytes: int


class BudgetViolation(BaseModel):
    rule: str
    limit: int
    actual: int


def check_model_budget(meta: ModelMeta) -> list[BudgetViolation]:
    """Return every way a model exceeds the phone budget; empty means it can be published."""
    violations: list[BudgetViolation] = []
    if meta.triangles > MAX_TRIANGLES:
        violations.append(BudgetViolation(rule="triangles", limit=MAX_TRIANGLES, actual=meta.triangles))
    if meta.largest_texture > MAX_TEXTURE_SIZE:
        violations.append(BudgetViolation(rule="texture", limit=MAX_TEXTURE_SIZE, actual=meta.largest_texture))
    if meta.glb_bytes > MAX_GLB_BYTES:
        violations.append(BudgetViolation(rule="size", limit=MAX_GLB_BYTES, actual=meta.glb_bytes))
    return violations
