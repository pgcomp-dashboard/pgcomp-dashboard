import { RequestBodyType } from "@/types/common";
import { apiClient } from "../http-client";

interface StudentRegistrationResponse {
  message: string;
  token: string;
  name: string;
  role: string;
  type: string;
  is_approved: boolean;
}

export const authService = {
  async login(email: string, password: string) {
    return apiClient.post<{
      token: string;
      name: string;
      role: string;
      is_approved: boolean;
    }>("/api/login", { email, password });
  },

  /** Revoga o token no backend. Recebe o token explícito porque o apiClient já foi limpo. */
  async logout(token: string) {
    return apiClient.post("/api/logout", undefined, {}, {
      Authorization: `Bearer ${token}`,
    });
  },

  async forgotPassword(body: RequestBodyType) {
    return apiClient.post<{ status: string; message: string }>(
      "/api/forgot-password",
      body,
    );
  },

  async resetUserPassword(body: RequestBodyType) {
    return apiClient.post<{ status: string; message: string }>(
      "/api/reset-password",
      body,
    );
  },

  async updateUserPassword(body: RequestBodyType) {
    return apiClient.put<{ status: string; message: string }>(
      "/api/portal/user/update",
      body,
    );
  },

  async register(body: RequestBodyType) {
    return apiClient.post("/api/register", body);
  },

  async requestStudentRegistration(body: RequestBodyType) {
    return apiClient.post("/api/student-registration/request", body);
  },

  async getStudentRegistrationOptions() {
    return apiClient.get<{
      advisors: { id: number; name: string }[];
    }>("/api/student-registration/options");
  },

  async registerStudent(body: RequestBodyType) {
    return apiClient.post<StudentRegistrationResponse>(
      "/api/student-registration",
      body,
    );
  },

  async confirmStudentRegistration(body: RequestBodyType) {
    return apiClient.post<StudentRegistrationResponse>(
      "/api/student-registration/confirm",
      body,
    );
  },
};
