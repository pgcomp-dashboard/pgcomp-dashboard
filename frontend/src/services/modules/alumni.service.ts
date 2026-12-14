import {
  AlumniAnswers,
  AlumniDashboardSummary,
  AlumniResponse,
  AlumniSurveySchema,
} from '@/features/alumni/types';
import { apiClient } from '../http-client';

export const alumniService = {
  async getForm() {
    return apiClient.get<AlumniSurveySchema>('/api/portal/alumni-form');
  },

  async submit(input: { data: AlumniAnswers }) {
    return apiClient.post<{ message: string }>('/api/portal/alumni-responses', input);
  },

  /** As respostas que o portal já tem sobre quem está logado. */
  async getPrefill() {
    const response = await apiClient.get<{ answers: AlumniAnswers }>('/api/portal/alumni-prefill');
    return response.answers;
  },

  async listResponses() {
    const response = await apiClient.get<{ data: AlumniResponse[] }>('/api/admin/alumni-responses');
    return response.data;
  },

  async deleteResponse(id: number) {
    return apiClient.delete<{ message: string }>(`/api/admin/alumni-responses/${id}`);
  },

  async getDashboard(course?: string) {
    return apiClient.get<AlumniDashboardSummary>('/api/admin/alumni-dashboard', course ? { course } : {});
  },

  async exportResponses() {
    return apiClient.download('/api/admin/alumni-responses/export', 'egressos-pgcomp.csv');
  },
};
