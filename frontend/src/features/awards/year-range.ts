export interface YearRange {
  from: string | null;
  to: string | null;
}

const asYear = (value: string | null) => (value && /^\d{4}$/.test(value) ? value : null);

/** Período vindo da URL: descarta o que não é ano e põe em ordem um intervalo invertido. */
export function parseYearRange(from: string | null, to: string | null): YearRange {
  const range = { from: asYear(from), to: asYear(to) };
  const isInverted = range.from !== null && range.to !== null && range.from > range.to;
  return isInverted ? { from: range.to, to: range.from } : range;
}
