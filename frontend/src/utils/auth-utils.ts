import { User } from "@/providers/AuthProvider";

export const normalizeUser = (data: any): User => {
  if (!data) return {} as User;

  return {
    id: data.id,
    // Tenta pegar 'name', se não existir, usa string vazia
    name: data.name || "",
    // Lógica para unificar 'role':
    // Se vier 'admin' (do login) OU 'is_admin: true' (do /user), vira 'admin'
    role:
      data.role === "admin" || data.is_admin === true || data.is_admin === 1
        ? "admin"
        : data.role === "manager" || data.type === "manager"
          ? "manager"
        : "user",
    type: data.type,
    is_external: data.is_external === true || data.is_external === 1,
    email: data.email ?? null,
    secondary_email: data.secondary_email ?? null,
    is_approved: data.is_approved === true || data.is_approved === 1,
    productions_count: data.writer_of_count,
    enrollment_year: data.enrollment_year ?? null,
    enrollment_semester: data.enrollment_semester ?? null,
    ano_ingresso: data.ano_ingresso ?? null,
    ano_limite: data.ano_limite ?? null,
    status_prazo: data.status_prazo ?? null,
    is_atrasado: data.is_atrasado === true || data.is_atrasado === 1,
  };
};
