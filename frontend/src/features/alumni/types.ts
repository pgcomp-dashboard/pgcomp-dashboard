/** Formulário de egressos: o schema vem da API (App\Domain\Alumni\AlumniSurveyForm). */

export type AlumniAnswer = string | number | string[] | null;
export type AlumniAnswers = Record<string, AlumniAnswer>;

/** Liga um campo, ou uma seção, à resposta de outro campo. */
export interface AlumniCondition {
  field: string;
  in: string[];
}

export interface AlumniField {
  key: string;
  /** combo: lista com busca que também aceita um valor digitado. */
  type: 'text' | 'email' | 'year' | 'choice' | 'select' | 'combo' | 'multi' | 'scale';
  label: string;
  required: boolean;
  help?: string;
  options?: string[];
  /** choice: aceita texto livre ("Outro"). */
  other?: boolean;
  /** scale: legendas das pontas (0 e 10). */
  low?: string;
  high?: string;
  when?: AlumniCondition | null;
}

export interface AlumniSection {
  key: string;
  title: string;
  help: string | null;
  when: AlumniCondition | null;
  fields: AlumniField[];
}

export interface AlumniSurveySchema {
  version: number;
  title: string;
  description: string;
  sections: AlumniSection[];
}

export interface AlumniResponse {
  id: number;
  full_name: string;
  ufba_email: string;
  course: string;
  end_year: number;
  schema_version: number;
  submitted_at: string;
  /** Falso quando o mesmo egresso respondeu de novo depois. */
  is_latest: boolean;
  answers: AlumniAnswers;
}

interface Count {
  name: string;
  total: number;
}

export interface AlumniDashboardSummary {
  total: number;
  by_course: Count[];
  working: number;
  abroad: number;
  recommend: { yes: number; answered: number };
  occupation: Count[];
  company_nature: Count[];
  salary: { name: string; before: number; after: number }[];
  ratings: { key: string; label: string; average: number | null; answered: number }[];
  impact: { key: string; label: string; yes: number }[];
  per_end_year: { year: number; total: number }[];
}

export const applies = (item: { when?: AlumniCondition | null }, answers: AlumniAnswers) =>
  !item.when || item.when.in.includes(answers[item.when.field] as string);

export const isBlank = (value: AlumniAnswer | undefined) =>
  value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0);

/** Campos que valem para estas respostas, com a condição herdada da seção. */
export function visibleFields(schema: AlumniSurveySchema, answers: AlumniAnswers): AlumniField[] {
  return schema.sections
    .filter((section) => applies(section, answers))
    .flatMap((section) => section.fields.filter((field) => applies(field, answers)));
}

export const formatAnswer = (value: AlumniAnswer | undefined) =>
  isBlank(value) ? '—' : Array.isArray(value) ? value.join(', ') : String(value);

export const formatSubmittedAt = (iso: string) =>
  new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' });
