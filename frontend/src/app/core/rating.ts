/** Ocena filmu po polsku z jednym miejscem po przecinku („7,0”); null, gdy filmu jeszcze nie oceniono (0). */
export function formatRating(value: number | null | undefined): string | null {
  const v = Number(value);
  return Number.isFinite(v) && v > 0 ? v.toFixed(1).replace('.', ',') : null;
}
