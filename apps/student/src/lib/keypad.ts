/** Sprint 14A: the NTA on-screen numeric keypad's logic. */
/** Applies one key of the on-screen keypad to the answer being typed (pure, for tests). */
export function pressKey(value: string, key: string, maxLength = 12): string {
  if (key === 'back') return value.slice(0, -1);
  if (key === 'clear') return '';
  if (value.length >= maxLength) return value;
  if (key === '-') return value.startsWith('-') ? value.slice(1) : `-${value}`;
  if (key === '.') return value.includes('.') ? value : `${value === '' || value === '-' ? `${value}0` : value}.`;
  return `${value}${key}`;
}
