import {
  DefenseAnswers,
  DefenseForm,
  DefenseRequest,
  DefenseRequestType,
  ExternalMemberOutcome,
  MemberOption,
  MemberValue,
  StudentOption,
} from "@/features/defense-requests/types";
import { apiClient } from "../http-client";

export interface DefenseRequestInput {
  type: DefenseRequestType;
  data: DefenseAnswers;
  student_user_id?: number | null;
  intent: DefenseIntent;
  /** Versão aberta por quem edita (409 se outra pessoa gravou depois). */
  version?: number;
}

/** draft = grava incompleta; send = envia (ao orientador ou à lista); save = grava completa sem mudar de estado. */
export type DefenseIntent = "draft" | "send" | "save";

/** Portal (discente/orientador) ou admin (coordenação): mesmas ações, rotas diferentes. */
export type DefenseScope = "portal" | "admin";
const base = (scope: DefenseScope) => `/api/${scope}/defense-requests`;

export const defenseRequestService = {
  async listForms() {
    const response = await apiClient.get<{ data: DefenseForm[] }>("/api/portal/defense-request-forms");
    return response.data;
  },

  async listMine(archived = false) {
    const response = await apiClient.get<{ data: DefenseRequest[] }>(base("portal"), archived ? { archived: 1 } : {});
    return response.data;
  },

  /** Arquivar (soft delete): sai da lista e da regra de duplicata; pode ser restaurada. */
  async archive(scope: DefenseScope, id: number) {
    const response = await apiClient.delete<{ data: DefenseRequest }>(`${base(scope)}/${id}`);
    return response.data;
  },

  async restore(scope: DefenseScope, id: number) {
    const response = await apiClient.post<{ data: DefenseRequest }>(`${base(scope)}/${id}/restore`, {});
    return response.data;
  },

  /** Apagar de vez (sem volta). */
  async destroy(scope: DefenseScope, id: number) {
    await apiClient.delete(`${base(scope)}/${id}/permanent`);
  },

  /** Para editar ou conferir: com CPF/Passaporte e os orientadores (403 para quem não edita). */
  async show(scope: DefenseScope, id: number) {
    const response = await apiClient.get<{ data: DefenseRequest }>(`${base(scope)}/${id}`);
    return response.data;
  },

  /** Guarda a pessoa digitada à mão no cadastro de externos (sem CPF/Passaporte). */
  async saveExternalMember({ name, affiliation, lattes, email, orcid, external_member_id }: MemberValue) {
    const response = await apiClient.post<{ data: { outcome: ExternalMemberOutcome; external_member_id: number | null } }>(
      `${base("portal")}/external-members`,
      { name, affiliation, lattes, email, orcid, external_member_id },
    );
    return response.data;
  },

  async create(scope: DefenseScope, input: DefenseRequestInput) {
    const response = await apiClient.post<{ data: DefenseRequest }>(base(scope), input);
    return response.data;
  },

  async update(scope: DefenseScope, id: number, input: DefenseRequestInput) {
    const response = await apiClient.put<{ data: DefenseRequest }>(`${base(scope)}/${id}`, input);
    return response.data;
  },

  /** Repete o e-mail à lista que falhou ou não tinha destino (a API nunca envia duas vezes). */
  async notifyList(scope: DefenseScope, id: number) {
    const response = await apiClient.post<{ data: DefenseRequest }>(`${base(scope)}/${id}/notify-list`, {});
    return response.data;
  },

  /** Portal: o próprio discente ou os orientandos; admin: qualquer discente ativo. */
  async lookupStudents(scope: DefenseScope, q: string) {
    const response = await apiClient.get<{ data: StudentOption[] }>(
      `${base(scope)}/lookup/students?q=${encodeURIComponent(q)}`,
    );
    return response.data;
  },

  async lookupMembers(q: string) {
    const response = await apiClient.get<{ data: MemberOption[] }>(
      `/api/portal/defense-requests/lookup/members?q=${encodeURIComponent(q)}`,
    );
    return response.data;
  },

  /** Coordenação: todas as solicitações. */
  async listAll(archived = false) {
    const response = await apiClient.get<{ data: DefenseRequest[] }>(base("admin"), archived ? { archived: 1 } : {});
    return response.data;
  },
};
