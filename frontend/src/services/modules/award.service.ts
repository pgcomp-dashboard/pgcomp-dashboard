import {
  Award,
  AwardCandidate,
  AwardCategory,
  AwardInput,
  AwardOption,
  AwardOptionKind,
  AwardPerson,
  AwardsDashboardSummary,
  AwardsPendingCount,
  LattesAwardsSummary,
} from "@/features/awards/types";
import { apiClient } from "../http-client";

function toFormData(input: AwardInput): FormData {
  const form = new FormData();
  // Vazio vira null no backend (prêmios antigos e cadastros da coordenação podem não ter nome).
  form.append("title", input.title ?? "");
  form.append("granting_type_id", String(input.granting_type_id ?? ""));
  form.append("grantor_id", String(input.grantor_id ?? ""));
  input.winners.forEach((winner, index) => {
    // Premiado vinculado vai pela conta escolhida, não pelo nome (homônimos).
    if (winner.user_id) form.append(`winners[${index}][user_id]`, String(winner.user_id));
    form.append(`winners[${index}][name]`, winner.name);
    form.append(`winners[${index}][recipient_type]`, winner.recipient_type);
  });
  form.append("year", String(input.year));
  form.append("scope", input.scope);
  form.append("award_category_id", String(input.category_id));
  form.append("description", input.description);
  // Vazio vira null no backend, o que permite limpar a URL ao editar.
  form.append("url", input.url ?? "");
  if (input.attachment) form.append("attachment", input.attachment);
  if (input.remove_attachment) form.append("remove_attachment", "1");
  if (input.confirm_similar) form.append("confirm_similar", "1");
  return form;
}

/** Operações de prêmio iguais no portal (do usuário) e no admin (de todos). */
function awardOperations(base: string) {
  return {
    async listAwards() {
      const response = await apiClient.get<{ data: Award[] }>(`${base}/awards`);
      return response.data;
    },

    // A API atualiza via POST porque o PHP não lê multipart em PUT.
    async updateAward({ id, ...input }: AwardInput & { id: number }) {
      const response = await apiClient.post<{ data: Award }>(
        `${base}/awards/${id}`,
        toFormData(input),
      );
      return response.data;
    },

    async deleteAward(id: number) {
      await apiClient.delete<void>(`${base}/awards/${id}`);
    },

    /** Descarta um prêmio a revisar (confirmado usa a exclusão). */
    async discardAward(id: number) {
      await apiClient.post<void>(`${base}/awards/${id}/discard`, {});
    },

    /** Candidatos de "É este prêmio?"; na coordenação, `userId` restringe a uma pessoa premiada. */
    async listCandidates({ awardId, userId }: { awardId: number; userId?: number }) {
      const response = await apiClient.get<{ data: AwardCandidate[] }>(
        `${base}/awards/${awardId}/candidates`,
        userId ? { user_id: userId } : {},
      );
      return response.data;
    },

    async getAttachment(id: number) {
      return apiClient.getFile(`${base}/awards/${id}/attachment`);
    },

    async downloadAttachment(award: Pick<Award, "id" | "attachment_name">) {
      return apiClient.download(
        `${base}/awards/${award.id}/attachment`,
        award.attachment_name ?? `premio-${award.id}`,
      );
    },
  };
}

/** Área do usuário: cadastra e gerencia os próprios prêmios. */
export const myAwardService = {
  ...awardOperations("/api/portal"),

  async createAward(input: AwardInput) {
    const response = await apiClient.post<{ data: Award }>(
      "/api/portal/awards",
      toFormData(input),
    );
    return response.data;
  },

  /** Mesmo endpoint do cadastro manual: com o campo "lattes", só os prêmios do currículo são importados. */
  async importLattes(file: File) {
    const form = new FormData();
    form.append('lattes', file);
    const response = await apiClient.post<{ awards_summary: LattesAwardsSummary }>('/api/portal/awards', form);
    return response.awards_summary;
  },

  async listCategories() {
    const response = await apiClient.get<{ data: AwardCategory[] }>(
      "/api/portal/award-categories",
    );
    return response.data;
  },

  /** Cria a categoria, ou devolve a existente com nome equivalente. */
  async createCategory(input: { name: string }) {
    const response = await apiClient.post<{ data: AwardCategory }>(
      "/api/portal/award-categories",
      input,
    );
    return response.data;
  },

  /** Formas de concessão ou concedentes, para escolher no formulário. */
  async listOptions(kind: AwardOptionKind) {
    const response = await apiClient.get<{ data: AwardOption[] }>(`/api/portal/award-${kind}`);
    return response.data;
  },

  /** Cria o concedente, ou devolve o existente com nome equivalente. */
  async createGrantor(input: { name: string }) {
    const response = await apiClient.post<{ data: AwardOption }>('/api/portal/award-grantors', input);
    return response.data;
  },

  /** Docentes e discentes que podem ser escolhidos como premiados. */
  async listPeople() {
    const response = await apiClient.get<{ data: AwardPerson[] }>(
      "/api/portal/award-people",
    );
    return response.data;
  },

  /** Prêmios com premiado não vinculado que tem o nome do usuário. */
  async listClaimable() {
    const response = await apiClient.get<{ data: Award[] }>(
      "/api/portal/awards/claimable",
    );
    return response.data;
  },

  async claim({ awardId, winnerId }: { awardId: number; winnerId: number }) {
    const response = await apiClient.post<{ data: Award }>(
      `/api/portal/awards/${awardId}/winners/${winnerId}/claim`,
      {},
    );
    return response.data;
  },

  /** Pendências do usuário para o contador de "Meus prêmios". */
  async pendingCount() {
    const response = await apiClient.get<{ data: AwardsPendingCount }>(
      '/api/portal/awards/pending-count',
    );
    return response.data;
  },

  /** "Entendi": ciência da inclusão pelo Lattes. */
  async acknowledgeInclusion(awardId: number) {
    await apiClient.post<void>(`/api/portal/awards/${awardId}/acknowledge-inclusion`, {});
  },

  /** "É este, me incluir": devolve o candidato atualizado. */
  async includeInCandidate({ awardId, candidateId }: { awardId: number; candidateId: number }) {
    const response = await apiClient.post<{ data: Award }>(
      `/api/portal/awards/${awardId}/candidates/${candidateId}/include`,
      {},
    );
    return response.data;
  },

  async leave(awardId: number) {
    await apiClient.post<void>(`/api/portal/awards/${awardId}/leave`, {});
  },
};

/** Área da coordenação: todos os prêmios, categorias e dashboard. */
export const awardService = {
  ...awardOperations("/api/admin"),

  async listCategories() {
    const response = await apiClient.get<{ data: AwardCategory[] }>(
      "/api/admin/award-categories",
    );
    return response.data;
  },

  async createCategory(input: { name: string }) {
    const response = await apiClient.post<{ data: AwardCategory }>(
      "/api/admin/award-categories",
      input,
    );
    return response.data;
  },

  async updateCategory({ id, name }: { id: number; name: string }) {
    const response = await apiClient.put<{ data: AwardCategory }>(
      `/api/admin/award-categories/${id}`,
      { name },
    );
    return response.data;
  },

  async deleteCategory(id: number) {
    await apiClient.delete<void>(`/api/admin/award-categories/${id}`);
  },

  async listOptions(kind: AwardOptionKind) {
    const response = await apiClient.get<{ data: AwardOption[] }>(`/api/admin/award-${kind}`);
    return response.data;
  },

  async createOption({ kind, name }: { kind: AwardOptionKind; name: string }) {
    const response = await apiClient.post<{ data: AwardOption }>(`/api/admin/award-${kind}`, { name });
    return response.data;
  },

  async updateOption({ kind, id, name }: { kind: AwardOptionKind; id: number; name: string }) {
    const response = await apiClient.put<{ data: AwardOption }>(`/api/admin/award-${kind}/${id}`, { name });
    return response.data;
  },

  async deleteOption({ kind, id }: { kind: AwardOptionKind; id: number }) {
    await apiClient.delete<void>(`/api/admin/award-${kind}/${id}`);
  },

  /** "É este" em nome de uma pessoa premiada vinculada do prêmio a revisar. */
  async includeInCandidate({
    awardId,
    candidateId,
    userId,
  }: {
    awardId: number;
    candidateId: number;
    userId: number;
  }) {
    const response = await apiClient.post<{ data: Award }>(
      `/api/admin/awards/${awardId}/candidates/${candidateId}/include`,
      { user_id: userId },
    );
    return response.data;
  },

  async getDashboard(years?: number[]) {
    return apiClient.get<AwardsDashboardSummary>(
      "/api/admin/awards-dashboard",
      { years: years?.length === 0 ? "none" : years?.join(",") },
    );
  },
};
