/**
 * Sprint 21C: IIT's partial marking on the phone (same rule as the server's Marking engine), used
 * for the "how sure is each tick?" coach: what leaving out the unsure ticks would have scored.
 */
export function iitMarks(correct: string[], chosen: string[]): number {
  if (chosen.length === 0) return 0;
  const right = new Set(correct);
  if (chosen.some((c) => !right.has(c))) return -1;
  if (chosen.length === right.size) return 4;
  if (right.size === 4 && chosen.length === 3) return 3;
  if (right.size >= 3 && chosen.length === 2) return 2;
  if (right.size >= 2 && chosen.length === 1) return 1;
  return -1;
}

/** Marks with only the sure ticks, when that beats the marks with every tick; else null. */
export function sureOnly(correct: string[], chosen: string[], unsure: string[]): { marks: number; left: string[] } | null {
  const left = chosen.filter((c) => unsure.includes(c));
  if (left.length === 0) return null;
  const sure = chosen.filter((c) => !unsure.includes(c));
  const withAll = iitMarks(correct, chosen);
  const withSure = iitMarks(correct, sure);
  return withSure > withAll ? { marks: withSure, left } : null;
}
