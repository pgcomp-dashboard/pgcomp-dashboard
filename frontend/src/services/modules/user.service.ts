import { Ranking } from "@/types/academic";
import { PaginatedResponse, RequestBodyType } from "@/types/common";
import { AdminUser, AdminUserUpdate, User } from "@/types/user";
import { apiClient } from "../http-client";

export const userService = {
  async getAdminUsers(params: Record<string, any> = {}) {
    return await apiClient.get<PaginatedResponse<AdminUser>>(
      "/api/admin/users",
      params,
    );
  },

  async updateAdminUser(id: number, body: AdminUserUpdate) {
    const response = await apiClient.put<{ data: AdminUser }>(
      `/api/admin/users/${id}`,
      body,
    );
    return response.data;
  },

  async deleteAdminUser(id: number) {
    return await apiClient.delete(`/api/admin/users/${id}`);
  },

  async getUser() {
    return await apiClient.get<User>("/api/user");
  },

  async updateUser(body: RequestBodyType) {
    return await apiClient.put<{ status: number; data: User }>(
      "/api/portal/user",
      body,
    );
  },

  async getAccreditationRanking(year1?: number, year2?: number) {
    const response = await apiClient.get<{ data: Ranking[] }>(
      "/api/admin/accreditation",
      { year1, year2 },
    );
    return response.data;
  },

  async getAccreditationProductions(
    userId: number,
    year1?: number,
    year2?: number,
  ) {
    const response = await apiClient.get<{ data: Ranking }>(
      `/api/admin/accreditation/${userId}`,
      { year1, year2 },
    );
    return response.data;
  },

  async getPendingApprovals(params: Record<string, any> = {}) {
    return await apiClient.get<PaginatedResponse<User>>(
      "/api/admin/users/pending",
      params,
    );
  },

  async approveUser(userId: number) {
    return await apiClient.post(`/api/admin/users/${userId}/approve`, {});
  },

  async approveRegistration(userId: number) {
    return await apiClient.post(
      `/api/admin/approval-requests/${userId}/approve`,
      { request_type: "registration" },
    );
  },

  async approveAdminRequest(userId: number) {
    return await apiClient.post(
      `/api/admin/approval-requests/${userId}/approve`,
      { request_type: "admin" },
    );
  },
};
