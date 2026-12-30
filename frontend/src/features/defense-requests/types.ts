/** Tipos da solicitação de banca. O schema vem da API (DefenseRequestForms no backend). */
export type DefenseRequestType =
  | 'masters_qualification'
  | 'masters_defense'
  | 'doctoral_qualification'
  | 'doctoral_defense';

export type DefenseLevel = 'mestrado' | 'doutorado';
export type DefenseStage = 'qualification' | 'defense';

export type DefenseFieldType = 'text' | 'textarea' | 'date' | 'time' | 'confirm' | 'member';

export interface DefenseFormField {
  key: string;
  label: string;
  type: DefenseFieldType;
  required: boolean;
  section: string;
  lattes_required?: boolean;
  /** Orientação curta sob o campo (ex.: regra da resolução). */
  hint?: string;
  substitute?: boolean;
}

export interface DefenseForm {
  type: DefenseRequestType;
  level: DefenseLevel;
  stage: DefenseStage;
  label: string;
  title: string;
  /** Mínimos da Resolução nº 05/2026 para este tipo (conferidos também na API). */
  composition: DefenseComposition;
  fields: DefenseFormField[];
}

export interface DefenseComposition {
  /** Total de titulares, contando o orientador quando ele está na banca. */
  titulares: number;
  /** Desses, quantos externos ao PGCOMP. */
  externos: number;
  min_nominees: number;
  min_substitutes: number;
}

/** Art. 3º: a sessão só ocorre 30 dias após a homologação; data mais próxima gera aviso, não bloqueia. */
export const MIN_DAYS_AHEAD = 30;

export interface MemberValue {
  user_id: number | null;
  name: string;
  affiliation: string;
  lattes: string | null;
  // Ausentes em solicitações antigas (schema < 4).
  email?: string | null;
  orcid?: string | null;
  /** CPF/Passaporte: só chega a quem edita e à coordenação (detalhes), nunca nas listas. */
  document?: string | null;
  /** Registro no cadastro de externos (não é gravado na solicitação). */
  external_member_id?: number | null;
}

/** O que aconteceu no cadastro de externos (ExternalMembers na API). */
export type ExternalMemberOutcome = 'created' | 'updated' | 'kept' | 'professor';

export type DefenseAnswerValue = string | boolean | MemberValue | null;
export type DefenseAnswers = Record<string, DefenseAnswerValue>;

export type DefenseStatus = 'draft' | 'awaiting_advisor' | 'submitted';

export interface PersonRef {
  id: number;
  name: string;
}

export interface DefenseRequest {
  date_evidence?: { form:string;portal:string;kind:string;stamp:string }|null;
  id: number;
  type: DefenseRequestType;
  type_label: string;
  status: DefenseStatus;
  answers: DefenseAnswers;
  student_user_id: number | null;
  advisor_user_id: number | null;
  submitted_by?: { id: number; name: string; email: string } | null;
  advisor?: PersonRef | null;
  /** Versão do formulário com que as respostas foram gravadas. */
  schema_version: number;
  /** Arquivada (soft delete): fora da lista e da regra de duplicata; pode ser restaurada. */
  archived_at: string | null;
  archived_by?: PersonRef | null;
  /** Só quando aberta para editar (GET /{id}): como entram numa vaga. */
  advisors?: MemberValue[];
  co_advisors?: MemberValue[];
  /** Sobe a cada gravação; volta no PUT (409 se mudou). */
  version: number;
  updated_by?: PersonRef | null;
  updated_at: string;
  sent_by?: PersonRef | null;
  /** Alterações depois do envio. */
  edits: DefenseEdit[];
  /** Versão do formulário em que as confirmações foram marcadas. */
  confirmations_version: number;
  /** Enviada em versão antiga: a frase marcada na época, por campo. */
  confirmation_labels: Record<string, string>;
  /** E-mail à lista; nulo = não enviada, ou enviada antes de existir a lista. */
  list_notification: 'sending' | 'sent' | 'failed' | 'not_configured' | null;
  list_notified_at: string | null;
  /** Papel de quem está vendo nesta solicitação. */
  my_role: DefensePersona | null;
  can_update: boolean;
  /** Enviar (discente: ao orientador; orientador e coordenação: à lista). */
  can_send: boolean;
  can_notify_list: boolean;
  can_review: boolean;
  can_archive: boolean;
  can_restore: boolean;
  /** Apagar de vez (sem volta). */
  can_delete: boolean;
  submitted_at: string | null;
  created_at: string;
}

/** Quem preenche: o discente da defesa, o orientador atual ou a coordenação. */
export type DefensePersona = 'student' | 'advisor' | 'admin';

export const ROLE_LABEL: Record<DefensePersona, string> = { student: 'discente', advisor: 'orientador', admin: 'coordenação' };

export interface DefenseEdit {
  user_id: number;
  name: string;
  role: DefensePersona;
  at: string;
  /** Rótulos dos campos alterados. */
  fields: string[];
}

/** Discente vindo do cadastro: nível pelo curso, orientador e coorientador vinculados. */
export interface StudentOption {
  id: number;
  name: string;
  registration: number | null;
  level: DefenseLevel | null;
  advisor: PersonRef | null;
  co_advisor: PersonRef | null;
  /** Como entram numa vaga da banca (ausentes em rascunhos antigos). */
  advisors?: MemberValue[];
  co_advisors?: MemberValue[];
  is_mine: boolean;
}

/** Desde esta versão o orientador ocupa vaga de titular; antes ele era implícito. */
export const ADVISOR_SLOT_VERSION = 4;

/** Sugestão de membro de banca: docente do PGCOMP, externo do cadastro ou de uma banca anterior. */
export interface MemberOption extends MemberValue {
  source: 'pgcomp' | 'external' | 'previous';
}

/*
 * Status espelha App\Enums\DefenseRequestStatus. Os mapas abaixo são Record<DefenseStatus, …>:
 * um status novo no tipo faz o TypeScript cobrar rótulo, cor e mensagem (nada cai num "else").
 */
export const STATUS_LABEL: Record<DefenseStatus, string> = {
  draft: 'Rascunho',
  awaiting_advisor: 'Aguardando orientador',
  submitted: 'Enviada à coordenação',
};

export const STATUS_TONE: Record<DefenseStatus, string> = {
  draft: 'border-sky-500/50 text-sky-700 dark:text-sky-400',
  awaiting_advisor: 'border-amber-500/50 text-amber-700 dark:text-amber-400',
  submitted: 'border-emerald-500/50 text-emerald-700 dark:text-emerald-400',
};

/** Enviada, mas a lista não recebeu: a tela mostra o motivo e deixa repetir. */
export const listPending = (r: DefenseRequest) => r.list_notification === 'failed' || r.list_notification === 'not_configured' || r.list_notification === 'sending';

/** 2026-12-03T14:05:00Z → 03/12/2026, 11:05 (horário da pessoa). */
export const formatDateTime = (iso: string | null | undefined) =>
  iso ? new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '—';

/** "Alterada depois do envio em … por …" (última alteração). */
export const lastEditText = (r: DefenseRequest) => {
  const edit = r.edits.at(-1);
  return edit ? `Alterada depois do envio em ${formatDateTime(edit.at)} por ${edit.name} (${ROLE_LABEL[edit.role]})` : null;
};

/** Papel no fluxo de banca (espelha DefenseRequestPolicy::create). A coordenação trabalha pelo /admin. */
export type DefenseRole = 'student' | 'advisor' | 'coordination';

export const defenseRole = (userType: string | undefined): DefenseRole =>
  userType === 'student' ? 'student' : userType === 'manager' ? 'coordination' : 'advisor';

export const LEVEL_LABEL: Record<DefenseLevel, string> = { mestrado: 'Mestrado', doutorado: 'Doutorado' };
export const STAGE_LABEL: Record<DefenseStage, string> = { qualification: 'Qualificação', defense: 'Defesa' };

/** Mínimos da banca em uma linha (cards e resumo do tipo no wizard). */
export const compositionSummary = ({ composition: c }: DefenseForm) =>
  `${c.min_nominees}+ indicados no total · ${c.titulares}+ titulares` +
  (c.externos ? ` · ${c.externos}+ externo${c.externos > 1 ? 's' : ''}` : '') +
  ` · ${c.min_substitutes}+ suplentes`;

/** Externo ao PGCOMP: não é docente do portal e a afiliação não é o PGCOMP (igual à API). */
export const isExternalMember = (member: MemberValue) => !member.user_id && !/pgcomp/i.test(member.affiliation ?? '');

export const isMember = (value: DefenseAnswerValue | undefined): value is MemberValue =>
  !!value && typeof value === 'object' && 'name' in value;

/** Agrupa os campos por seção, na ordem em que aparecem no schema. */
export function groupBySection(fields: DefenseFormField[]): [string, DefenseFormField[]][] {
  const groups = new Map<string, DefenseFormField[]>();
  fields.forEach((field) => groups.set(field.section, [ ...(groups.get(field.section) ?? []), field ]));
  return [ ...groups.entries() ];
}

/** 2026-12-10 -> 10/12/2026 (sem passar por Date, para não deslocar o dia por fuso). */
export const formatDate = (iso: string | null | undefined) =>
  iso ? iso.split('-').reverse().join('/') : '—';
