/** Część etykiet z backendu ma podkreślenia zamiast spacji (np. „Obsługa_wejścia”). */
export function plainLabel(label: string | null | undefined): string {
  return (label ?? '').replace(/_/g, ' ');
}
