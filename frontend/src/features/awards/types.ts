export type AwardRecipientType = "professor" | "student" | "staff";
export type AwardScope = "national" | "international";
export type AwardSource = "manual" | "spreadsheet" | "lattes" | "social_media";
/** Prêmio a revisar: veio do Lattes e ainda falta categoria ou abrangência. */
export type AwardStatus = 'confirmed' | 'to_review';
export type AwardMissingField = 'category' | 'scope';

export interface AwardCategory {
  id: number;
  name: string;
  awards_count?: number;
}

/** Item das listas de forma de concessão e de concedente. */
export type AwardOption = AwardCategory;
export type AwardOptionKind = 'granting-types' | 'grantors';

export interface AwardSubmitter {
  id: number;
  name: string;
  email: string;
}

export interface AwardWinner {
  /** Só nas respostas da API. */
  id?: number;
  user_id?: number | null;
  name: string;
  recipient_type: AwardRecipientType;
}

export interface ImportAwardInput {
  title?: string | null;
  /** Nome de uma forma de concessão já cadastrada. */
  granting_type_name?: string | null;
  /** Evento, instituição ou grupo; criado se ainda não existir. */
  granted_by?: string | null;
  year: number;
  scope: AwardScope;
  award_category_name: string;
  description: string;
  url: string | null;
  /** Sem origem, a linha entra como planilha. */
  source?: 'spreadsheet' | 'social_media' | null;
  /** Link do post de onde o prêmio veio; só a coordenação o vê. */
  post_url?: string | null;
  winners: AwardWinner[];
}

export interface ImportAwardsResult {
  imported_count: number;
  linked_winners_count: number;
  unlinked_winners: {
    award_index: number;
    name: string;
    recipient_type: AwardRecipientType;
  }[];
  /** Linhas com nome do prêmio que já estavam registradas (índice começa em 1). */
  skipped_duplicates: { award_index: number; duplicate_of: number }[];
}

export interface Award {
  id: number;
  /** Nome do prêmio, sem concedente nem ano. Prêmios antigos podem não ter. */
  title: string | null;
  /** Forma de concessão: como o prêmio foi dado (evento, votação…). */
  granting_type_id: number | null;
  granting_type_name: string | null;
  /** Concedente: evento, instituição ou grupo que deu o prêmio. */
  grantor_id: number | null;
  grantor_name: string | null;
  winners: AwardWinner[];
  year: number;
  /** Null só em prêmio a revisar. */
  scope: AwardScope | null;
  /** Null só em prêmio a revisar. */
  category_id: number | null;
  category_name?: string | null;
  description: string;
  url: string | null;
  attachment_name: string | null;
  submitted_by?: AwardSubmitter | null;
  status?: AwardStatus;
  /** O que falta para confirmar um prêmio a revisar; vazio em confirmado. */
  missing_fields?: AwardMissingField[];
  source?: AwardSource;
  /** Origem por extenso, como a API descreve ("Currículo Lattes", "Planilha"…). */
  source_label?: string;
  /** Link do post de onde o prêmio veio; só nas rotas da coordenação. */
  post_url?: string | null;
  /** Só em "Meus prêmios": a importação do Lattes incluiu o usuário e ele ainda não deu "Entendi". */
  inclusion_notice?: boolean;
  /** Prêmio mais antigo do qual este pode ser duplicata (visão da coordenação). */
  possible_duplicate_of?: number | null;
  /** Só em "Prêmios que podem ser seus": o premiado não vinculado com o nome do usuário. */
  claimable_winner_id?: number;
}

/** Prêmio oferecido em "É este prêmio?" para um prêmio a revisar. */
export interface AwardCandidate {
  id: number;
  title: string | null;
  grantor_name: string | null;
  year: number;
  status: AwardStatus;
  category_id: number | null;
  category_name: string | null;
  winners: { name: string; recipient_type: AwardRecipientType }[];
}

/** Pendências de prêmios do usuário: a revisar mais inclusões sem ciência. */
export interface AwardsPendingCount {
  to_review: number;
  inclusion_notices: number;
  total: number;
}

/** Resumo dos prêmios devolvido pelo envio do Lattes. */
export interface LattesAwardsSummary {
  created_to_review: number;
  linked: number;
  added: number;
  already_existing: number;
  ignored: number;
}

export const isToReview = (award: Pick<Award, 'status'>) => award.status === 'to_review';

export const MISSING_FIELD_LABEL: Record<AwardMissingField, string> = {
  category: 'categoria',
  scope: 'abrangência',
};

/** "Falta categoria e abrangência", ou null se nada falta. */
export function missingFieldsText(award: Pick<Award, 'missing_fields'>): string | null {
  const labels = (award.missing_fields ?? []).map((field) => MISSING_FIELD_LABEL[field]);
  return labels.length > 0 ? `Falta ${labels.join(' e ')}` : null;
}

/** Docente ou discente que pode ser escolhido como premiado. */
export interface AwardPerson {
  id: number;
  name: string;
  type: "professor" | "student";
  /** Orientador/coorientador ou orientando/coorientando de quem cadastra. */
  related: boolean;
}

/** Prêmio parecido devolvido no 409 de duplicata parcial. */
export interface SimilarAward {
  id: number;
  title: string | null;
  grantor_name: string | null;
  year: number;
  category_name: string | null;
  winners: { name: string; recipient_type: AwardRecipientType }[];
}

export interface AwardInput {
  title: string | null;
  granting_type_id: number | null;
  grantor_id: number | null;
  winners: AwardWinner[];
  year: number;
  scope: AwardScope;
  category_id: number;
  description: string;
  url: string | null;
  attachment: File | null;
  remove_attachment?: boolean;
  /** Confirma que é outro prêmio, apesar da duplicata parcial. */
  confirm_similar?: boolean;
}

export interface AwardsDashboardSummary {
  years: number[];
  total: number;
  by_recipient_type: Record<AwardRecipientType, number>;
  by_scope: Record<AwardScope, number>;
  per_category: { name: string; total: number }[];
  per_year: { year: number; total: number }[];
  per_year_by_scope: {
    year: number;
    national: number;
    international: number;
  }[];
  analysis_per_year: {
    year: number;
    total: number;
    national: number;
    international: number;
    student_awards: number;
    professor_awards: number;
  }[];
  awards_by_professor: { name: string; total: number }[];
  awards_by_student: { name: string; total: number }[];
}

export const RECIPIENT_TYPE_LABEL: Record<AwardRecipientType, string> = {
  professor: "Docente",
  student: "Discente",
  staff: "Técnico Administrativo",
};

/**
 * Tipos que o usuário pode escolher ao indicar um premiado (formulário e importação).
 * O backend aceita os três; técnico fica desabilitado só na interface, por decisão
 * de 2026-12-13. Para liberar, troque `staff` para true.
 */
export const RECIPIENT_TYPE_ENABLED: Record<AwardRecipientType, boolean> = {
  professor: true,
  student: true,
  staff: false,
};

export const ENABLED_RECIPIENT_TYPES = (Object.keys(RECIPIENT_TYPE_ENABLED) as AwardRecipientType[])
  .filter((type) => RECIPIENT_TYPE_ENABLED[type]);

export const SCOPE_LABEL: Record<AwardScope, string> = {
  national: "Nacional",
  international: "Internacional",
};

export const SOURCE_LABEL: Record<AwardSource, string> = {
  manual: "Cadastro manual",
  spreadsheet: "Planilha",
  lattes: "Currículo Lattes",
  social_media: "Redes sociais",
};

/** Origem por extenso: o rótulo da API, ou o local se ela não mandar. */
export const sourceLabel = (award: Pick<Award, 'source' | 'source_label'>) =>
  award.source_label ?? (award.source ? SOURCE_LABEL[award.source] : null);

/** Texto do resumo de prêmios do envio do Lattes, só com as contagens maiores que zero. */
export function lattesAwardsSummaryText(summary: LattesAwardsSummary): string {
  const parts = [
    [ summary.created_to_review, 'a revisar' ],
    [ summary.linked, 'vinculado(s)' ],
    [ summary.added, 'acrescentado(s)' ],
    [ summary.already_existing, 'já existente(s)' ],
    [ summary.ignored, 'ignorado(s)' ],
  ]
    .filter(([ count ]) => Number(count) > 0)
    .map(([ count, label ]) => `${count} ${label}`);
  return parts.length > 0
    ? `Prêmios do Lattes: ${parts.join(', ')}.`
    : 'Nenhum prêmio encontrado no Lattes.';
}

/** Nomes dos vencedores separados por vírgula, para textos e diálogos. */
export const winnerNames = (award: Pick<Award, "winners">) =>
  award.winners.map((w) => w.name).join(", ");

/** "Best Paper – SBES", só o nome se não houver concedente, ou null se o prêmio não tem nome. */
export const awardFullName = (award: Pick<Award, "title" | "grantor_name">) =>
  award.title && award.grantor_name ? `${award.title} – ${award.grantor_name}` : award.title;

/** Nome do prêmio para textos e diálogos (prêmios antigos não têm nome). */
export const awardLabel = (award: Pick<Award, "title" | "grantor_name" | "winners">) =>
  awardFullName(award) ?? winnerNames(award);

export const ATTACHMENT_MAX_BYTES = 10 * 1024 * 1024;

/** Recusa por duplicata (409): exata, sem como confirmar, ou parcial, que o usuário pode confirmar. */
export type AwardDuplicateError =
  | { kind: "exact"; duplicateOf: number; message: string }
  | { kind: "similar"; similar: SimilarAward[]; message: string };

/** Reconhece o 409 de duplicata devolvido pela API; qualquer outro erro dá null. */
export function asAwardDuplicate(error: unknown): AwardDuplicateError | null {
  if (!error || typeof error !== "object") return null;
  const { code, body, errors } = error as {
    code?: number;
    body?: Record<string, unknown>;
    errors?: { description: string }[];
  };
  if (code !== 409 || !body) return null;

  const message = errors?.[0]?.description ?? "Este prêmio já está registrado.";
  if (typeof body.duplicate_of === "number") {
    return { kind: "exact", duplicateOf: body.duplicate_of, message };
  }
  if (Array.isArray(body.similar)) {
    return { kind: "similar", similar: body.similar as SimilarAward[], message };
  }
  return null;
}
