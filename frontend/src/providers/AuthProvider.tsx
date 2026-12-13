import { useUser } from "@/hooks/use-user";
import { queryClient } from "@/lib/query-client";
import { apiClient } from "@/services/http-client";
import { authService } from "@/services/modules/auth.service";
import { normalizeUser } from "@/utils/auth-utils";
import React, { createContext, useEffect, useState } from "react";
import { toast } from "sonner";

const AUTH_TOKEN_STORAGE_KEY = "auth-token";
const USER_INFO_STORAGE_KEY = "user-info";

export interface User {
  id?: number;
  name: string;
  role: string;
  is_approved: boolean;
  type?: string;
  is_external?: boolean;
  email?: string | null;
  secondary_email?: string | null;
  productions_count?: number;
  enrollment_year?: number | null;
  enrollment_semester?: 1 | 2 | null;
  ano_ingresso?: number | null;
  ano_limite?: number | null;
  status_prazo?: 'CONCLUIDO' | 'ATRASADO' | 'ANO_LIMITE' | 'NO_PRAZO' | 'INDEFINIDO' | null;
  is_atrasado?: boolean;
}

export interface AuthContextType {
  user: User | undefined;
  isLoading: boolean;
  isAuthenticated: boolean;
  isAdmin: boolean;
  isManager: boolean;
  login(token: string, userData: User): void;
  logout(): void;
}

export const AuthContext = createContext<AuthContextType | undefined>(
  undefined,
);

export const AuthProvider = ({ children }: { children?: React.ReactNode }) => {
  const [token, setToken] = useState<string | undefined>(() => {
    return localStorage.getItem(AUTH_TOKEN_STORAGE_KEY) || undefined;
  });
  const { data: user, isLoading, error } = useUser(!!token);

  // Load the initial infos
  useEffect(() => {
    if (token) {
      apiClient.setAuthToken(token);
      localStorage.setItem(AUTH_TOKEN_STORAGE_KEY, token);
    } else {
      apiClient.setAuthToken(undefined);
      localStorage.removeItem(AUTH_TOKEN_STORAGE_KEY);
      localStorage.removeItem(USER_INFO_STORAGE_KEY);
    }
  }, [token]);

  useEffect(() => {
    if (error) {
      logout();
    }
  }, [error]);

  // Token que expirou no meio do uso: avisa uma vez e manda para o login
  // (o EnsureAuthenticated guarda a página para voltar depois).
  useEffect(() => {
    apiClient.onUnauthorized(() => {
      toast.error("Sua sessão expirou. Entre novamente para continuar.", { id: "session-expired" });
      logout();
    });
    return () => apiClient.onUnauthorized(undefined);
  }, []);

  function login(newToken: string, userData: User) {
    const cleanUser = normalizeUser(userData);

    apiClient.setAuthToken(newToken);

    localStorage.setItem(AUTH_TOKEN_STORAGE_KEY, newToken);
    localStorage.setItem(USER_INFO_STORAGE_KEY, JSON.stringify(cleanUser));

    setToken(newToken);
  }

  function logout() {
    // Lê do apiClient (e não do estado) porque o handler de 401 guarda a versão do primeiro render.
    // Limpa o apiClient antes da chamada: se o token já não vale, o 401 não dispara o handler de novo.
    const currentToken = apiClient.getAuthToken();
    apiClient.setAuthToken(undefined);
    if (currentToken) {
      authService.logout(currentToken).catch(() => {});
    }

    setToken(undefined);
    queryClient.clear();
  }

  const contextValue: AuthContextType = {
    user,
    isLoading,
    isAuthenticated: !!token && !!user,
    isAdmin: user?.role === "admin",
    isManager: user?.type === "manager",
    login,
    logout,
  };

  return (
    <AuthContext.Provider value={contextValue}>{children}</AuthContext.Provider>
  );
};
