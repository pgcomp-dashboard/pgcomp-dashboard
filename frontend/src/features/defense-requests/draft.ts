import { DefenseAnswers, DefenseLevel, DefenseStage, isMember, StudentOption } from "@/features/defense-requests/types";
import { isOneOf } from "@/features/defense-requests/member";

/**
 * Rascunho do wizard na sessão do navegador: se a sessão expirar (ou a página recarregar)
 * no meio do preenchimento, a pessoa entra de novo e continua de onde parou. É só proteção contra
 * queda: "Salvar rascunho" grava no servidor e apaga este. CPF/Passaporte nunca fica aqui.
 * Um por usuário e por solicitação ("new" = abertura; id = revisão).
 */
export interface DefenseDraft {
  level: DefenseLevel | null;
  stage: DefenseStage | null;
  student: StudentOption | null;
  answers: DefenseAnswers;
  step: number;
  openOptional: string[];
  /** O orientador já foi sugerido como Titular 1 (se a pessoa o tirou, não volta sozinho). */
  advisorSuggested?: boolean;
  /** Versão do servidor sobre a qual se digitou; se o servidor mudou, este rascunho não vale mais. */
  version?: number;
  savedAt: string;
}

const key = (userId: number, reviewingId: number | null | undefined) => `defense-draft:${userId}:${reviewingId ?? "new"}`;

export function loadDraft(userId: number, reviewingId?: number | null): DefenseDraft | null {
  try {
    const raw = sessionStorage.getItem(key(userId, reviewingId));
    return raw ? (JSON.parse(raw) as DefenseDraft) : null;
  } catch {
    return null;
  }
}

/** Repõe o CPF/Passaporte que o servidor tem, pessoa a pessoa (o navegador não guarda). */
export function withDocuments(answers: DefenseAnswers, server: DefenseAnswers): DefenseAnswers {
  const known = Object.values(server).filter(isMember).filter((m) => m.document);
  return Object.fromEntries(
    Object.entries(answers).map(([k, v]) => [k, isMember(v) && !v.document ? { ...v, document: known.find((m) => isOneOf(v, [m]))?.document ?? null } : v]),
  );
}

export function saveDraft(userId: number, reviewingId: number | null | undefined, draft: Omit<DefenseDraft, "savedAt">) {
  try {
    const answers = Object.fromEntries(Object.entries(draft.answers).map(([k, v]) => [k, isMember(v) ? { ...v, document: null } : v]));
    sessionStorage.setItem(key(userId, reviewingId), JSON.stringify({ ...draft, answers, savedAt: new Date().toISOString() }));
  } catch {
    // Sem storage (aba privada, bloqueio): segue sem rascunho.
  }
}

export function clearDraft(userId: number, reviewingId?: number | null) {
  try {
    sessionStorage.removeItem(key(userId, reviewingId));
  } catch {
    // idem
  }
}

export const draftTime = (draft: DefenseDraft) =>
  new Date(draft.savedAt).toLocaleTimeString("pt-BR", { hour: "2-digit", minute: "2-digit" });
