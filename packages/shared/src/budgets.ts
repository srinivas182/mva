/**
 * Performance budgets for low-cost Android phones and weak rural networks.
 * Enforced in CI (app) and at 3D model import (HQ asset library).
 */
export const appBudgets = {
  androidDownloadMb: 40,
  coldStartMs: 3000,
  screenLoadMs4g: 2000,
  videoStartMs4g: 2000,
  videoStartMs3g: 3000,
  rebufferRatioMax: 0.01,
  offlineDaysMax: 7,
  /** Sprint 8D: the app's code bundle (Hermes bytecode) and its built-in pictures and fonts, checked in CI. */
  androidJsBundleMb: 6,
  androidAssetsMb: 3,
  /** Sprint 8D: light mode on phones below this memory or Android version (see apps/student/src/lib/deviceTier.ts). */
  lowEndMemoryGb: 4.5,
  sceneFpsLowEnd: 30,
} as const;

export const modelBudgets = {
  maxTriangles: 50_000,
  maxTextureSize: 1024,
  maxGlbBytes: 3 * 1024 * 1024,
} as const;

export interface ModelMeta {
  triangles: number;
  largestTexture: number;
  glbBytes: number;
}

export interface BudgetViolation {
  rule: 'triangles' | 'texture' | 'size';
  limit: number;
  actual: number;
}

/** Returns every way a 3D model exceeds the phone budget; an empty list means it can be published. */
export function checkModelBudget(meta: ModelMeta, budgets = modelBudgets): BudgetViolation[] {
  const violations: BudgetViolation[] = [];
  if (meta.triangles > budgets.maxTriangles) {
    violations.push({ rule: 'triangles', limit: budgets.maxTriangles, actual: meta.triangles });
  }
  if (meta.largestTexture > budgets.maxTextureSize) {
    violations.push({ rule: 'texture', limit: budgets.maxTextureSize, actual: meta.largestTexture });
  }
  if (meta.glbBytes > budgets.maxGlbBytes) {
    violations.push({ rule: 'size', limit: budgets.maxGlbBytes, actual: meta.glbBytes });
  }
  return violations;
}
