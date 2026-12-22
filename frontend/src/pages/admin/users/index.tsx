import { Button } from "@/components/ui/button";
import { DataTable } from "@/components/ui/data-table";
import { DataTableColumnHeader } from "@/components/ui/data-table-column-header";
import { Input } from "@/components/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { AdminUserEditor } from "@/features/users/components/AdminUserEditor";
import { parseApiError } from "@/services/http-client";
import { areaService } from "@/services/modules/area.service";
import { courseService } from "@/services/modules/course.service";
import { userService } from "@/services/modules/user.service";
import { ApiError } from "@/types/common";
import { AdminUser, AdminUserUpdate } from "@/types/user";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  ColumnDef,
  createColumnHelper,
  OnChangeFn,
  PaginationState,
  Row,
} from "@tanstack/react-table";
import { Pencil, Search } from "lucide-react";
import { useMemo, useState } from "react";
import { toast } from "sonner";

const PAGE_SIZE = 15;
const columnHelper = createColumnHelper<AdminUser>();

function userTypeLabel(type: AdminUser["type"]) {
  if (type === "student") return "Discente";
  if (type === "professor") return "Docente";
  return "Administrador";
}

/** Categoria é atributo de docente: quem mudou de tipo pode ter uma antiga gravada. */
function professorCategory(user: AdminUser) {
  if (user.type !== "professor" || !user.category) return null;
  return user.category.charAt(0).toUpperCase() + user.category.slice(1);
}

function getRegistrationStatus(user: AdminUser) {
  if (user.is_approved) {
    return { label: "Cadastrado", className: "font-medium text-green-700" };
  }

  if (user.type === "professor" || user.registration_requested_at) {
    return {
      label: "Solicitação pendente",
      className: "font-medium text-amber-700",
    };
  }

  return {
    label: "Sem solicitação de cadastro",
    className: "font-medium text-muted-foreground",
  };
}

function getApiFieldError(error: unknown, field: string): string | undefined {
  if (!error || typeof error !== "object") return undefined;
  const apiError = error as unknown as ApiError;
  return apiError.fieldErrors?.[field]?.[0];
}

export default function AdminUsersPage() {
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState("");
  const [typeFilter, setTypeFilter] = useState("all");
  const [approvalFilter, setApprovalFilter] = useState("all");
  const [categoryFilter, setCategoryFilter] = useState("all");
  const [courseFilter, setCourseFilter] = useState("all");
  const [areaFilter, setAreaFilter] = useState("all");
  const [selectedUser, setSelectedUser] = useState<AdminUser | null>(null);

  const usersQuery = useQuery({
    queryKey: [
      "admin-users",
      page,
      search,
      typeFilter,
      approvalFilter,
      categoryFilter,
      courseFilter,
      areaFilter,
    ],
    queryFn: () =>
      userService.getAdminUsers({
        page,
        per_page: PAGE_SIZE,
        filter: {
          name: search.trim() || undefined,
          type: typeFilter === "all" ? undefined : typeFilter,
          is_approved:
            approvalFilter === "all" ? undefined : approvalFilter,
          category: categoryFilter === "all" ? undefined : categoryFilter,
          course_id: courseFilter === "all" ? undefined : courseFilter,
          area_id: areaFilter === "all" ? undefined : areaFilter,
        },
      }),
  });

  const coursesQuery = useQuery({
    queryKey: ["admin-user-edit-courses"],
    queryFn: () => courseService.fetchCourses({ per_page: 100 }),
  });

  const areasQuery = useQuery({
    queryKey: ["admin-user-edit-areas"],
    queryFn: async () => (await areaService.fetchAreas({ per_page: 100 })).data,
  });

  const updateMutation = useMutation({
    mutationFn: ({ id, data }: { id: number; data: AdminUserUpdate }) =>
      userService.updateAdminUser(id, data),
    meta: { skipGlobalErrorToast: true },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["admin-users"] });
      setSelectedUser(null);
      toast.success("Usuário atualizado com sucesso.");
    },
    onError: (error) => toast.error(parseApiError(error)),
  });

  const approveMutation = useMutation({
    mutationFn: ({
      id,
      type,
      isAdminRequest,
    }: {
      id: number;
      type: AdminUser["type"];
      isAdminRequest?: boolean;
    }) => {
      if (isAdminRequest) return userService.approveAdminRequest(id);
      return type === "student"
        ? userService.approveRegistration(id)
        : userService.approveUser(id);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["admin-users"] });
      queryClient.invalidateQueries({ queryKey: ["pending-approvals"] });
      queryClient.invalidateQueries({ queryKey: ["admin", "pending-summary"] });
      setSelectedUser(null);
      toast.success("Docente aprovado com sucesso.");
    },
    onError: (error) => toast.error(parseApiError(error)),
  });

  const emailServerError = getApiFieldError(updateMutation.error, "email");
  const saveError =
    updateMutation.error && !emailServerError
      ? parseApiError(updateMutation.error)
      : undefined;

  const columns = useMemo<ColumnDef<AdminUser, any>[]>(
    () => [
      columnHelper.accessor("name", {
        header: ({ column }) => (
          <DataTableColumnHeader
            column={column}
            title="Nome"
            className="mx-0"
          />
        ),
        cell: (info) => <div className="font-medium">{info.getValue()}</div>,
      }),
      columnHelper.accessor("email", {
        header: "E-mail",
        cell: (info) => <div>{info.getValue() || "—"}</div>,
      }),
      columnHelper.accessor("secondary_email", {
        header: "E-mail alternativo",
        cell: (info) => <div>{info.getValue() || "—"}</div>,
      }),
      columnHelper.accessor("type", {
        header: "Tipo",
        cell: (info) => <div>{userTypeLabel(info.getValue())}</div>,
      }),
      columnHelper.accessor("category", {
        header: "Categoria",
        cell: ({ row }) => <div>{professorCategory(row.original) ?? "—"}</div>,
      }),
      columnHelper.display({
        id: "status",
        header: "Status",
        cell: ({ row }) => {
          const status = getRegistrationStatus(row.original);
          return <div className={status.className}>{status.label}</div>;
        },
      }),
      columnHelper.display({
        id: "actions",
        header: () => <div className="text-center">Ações</div>,
        cell: ({ row }) => (
          <div className="flex justify-center">
            <Button
              variant="ghost"
              size="icon"
              title={`Editar ${row.original.name}`}
              onClick={() => setSelectedUser(row.original)}
            >
              <Pencil className="h-4 w-4" />
            </Button>
          </div>
        ),
      }),
    ],
    [],
  );

  const renderMobileCard = (row: Row<AdminUser>) => {
    const user = row.original;
    return (
      <div className="flex flex-col gap-3">
        <div>
          <h2 className="font-semibold">{user.name}</h2>
          <p className="text-sm text-muted-foreground">{user.email || "—"}</p>
          <p className="text-sm text-muted-foreground">
            Alternativo: {user.secondary_email || "—"}
          </p>
        </div>
        <div className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
          <span>{userTypeLabel(user.type)}</span>
          {user.type === "professor" && (
            <span>{professorCategory(user) ?? "Sem categoria"}</span>
          )}
          <span>{getRegistrationStatus(user).label}</span>
        </div>
        <Button variant="outline" onClick={() => setSelectedUser(user)}>
          <Pencil className="mr-2 h-4 w-4" />
          Editar usuário
        </Button>
      </div>
    );
  };

  const handlePaginationChange: OnChangeFn<PaginationState> = (updater) => {
    const current = { pageIndex: page - 1, pageSize: PAGE_SIZE };
    const next = typeof updater === "function" ? updater(current) : updater;
    setPage(next.pageIndex + 1);
  };

  return (
    <div className="flex flex-col gap-6">
      <header>
        <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
          Usuários
        </h1>
        <p className="mt-1 text-muted-foreground">
          Consulte e edite os dados das contas cadastradas.
        </p>
      </header>

      <div className="flex flex-wrap items-end gap-3">
        <div className="relative min-w-56 flex-1">
          <Search className="absolute left-3 top-2.5 h-4 w-4 text-muted-foreground" />
          <Input
            type="search"
            placeholder="Buscar pelo nome"
            className="pl-9"
            value={search}
            onChange={(event) => {
              setSearch(event.target.value);
              setPage(1);
            }}
          />
        </div>
        {/* No celular, duas colunas; no desktop, os filtros seguem na linha da busca. */}
        <div className="grid w-full grid-cols-2 gap-2 sm:contents">
          <Select
            value={typeFilter}
            onValueChange={(value) => {
              setTypeFilter(value);
              setPage(1);
            }}
          >
            <SelectTrigger aria-label="Filtrar por tipo" className="w-full sm:w-44">
              <SelectValue placeholder="Tipo" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">Todos os tipos</SelectItem>
              <SelectItem value="student">Discentes</SelectItem>
              <SelectItem value="professor">Docentes</SelectItem>
              <SelectItem value="manager">Administradores</SelectItem>
            </SelectContent>
          </Select>
          <Select
            value={approvalFilter}
            onValueChange={(value) => {
              setApprovalFilter(value);
              setPage(1);
            }}
          >
            <SelectTrigger aria-label="Filtrar por aprovação" className="w-full sm:w-44">
              <SelectValue placeholder="Aprovação" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">Todas as situações</SelectItem>
              <SelectItem value="1">Aprovados</SelectItem>
              <SelectItem value="0">Pendentes</SelectItem>
            </SelectContent>
          </Select>
          <Select
            value={categoryFilter}
            onValueChange={(value) => {
              setCategoryFilter(value);
              setPage(1);
            }}
          >
            <SelectTrigger aria-label="Filtrar por categoria" className="col-span-2 w-full sm:w-44">
              <SelectValue placeholder="Categoria" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">Todas as categorias</SelectItem>
              <SelectItem value="permanente">Permanente</SelectItem>
              <SelectItem value="colaborador">Colaborador</SelectItem>
              <SelectItem value="visitante">Visitante</SelectItem>
            </SelectContent>
          </Select>
          <Select
            value={courseFilter}
            onValueChange={(value) => {
              setCourseFilter(value);
              setPage(1);
            }}
          >
            <SelectTrigger aria-label="Filtrar por curso" className="w-full sm:w-52">
              <SelectValue placeholder="Curso" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">Todos os cursos</SelectItem>
              {(coursesQuery.data ?? []).map((course) => (
                <SelectItem key={course.id} value={course.id.toString()}>
                  {course.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <Select
            value={areaFilter}
            onValueChange={(value) => {
              setAreaFilter(value);
              setPage(1);
            }}
          >
            <SelectTrigger aria-label="Filtrar por área" className="w-full sm:w-52">
              <SelectValue placeholder="Área" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">Todas as áreas</SelectItem>
              {(areasQuery.data ?? []).map((area) => (
                <SelectItem key={area.id} value={area.id.toString()}>
                  {area.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
      </div>

      {usersQuery.error ? (
        <p className="text-destructive">{parseApiError(usersQuery.error)}</p>
      ) : (
        <DataTable
          columns={columns}
          data={usersQuery.data?.data ?? []}
          isLoading={usersQuery.isLoading}
          isFetching={usersQuery.isFetching}
          emptyMessage="Nenhum usuário encontrado."
          pagination={{ pageIndex: page - 1, pageSize: PAGE_SIZE }}
          pageCount={usersQuery.data?.meta.last_page ?? 1}
          manualPagination
          onPaginationChange={handlePaginationChange}
          renderMobileCard={renderMobileCard}
          className="[&_th]:text-left"
        />
      )}

      <AdminUserEditor
        user={selectedUser}
        areas={areasQuery.data ?? []}
        courses={coursesQuery.data ?? []}
        isSaving={updateMutation.isPending}
        isApproving={approveMutation.isPending}
        emailServerError={emailServerError}
        saveError={saveError}
        onEmailChange={updateMutation.reset}
        onOpenChange={(open) => {
          if (!open) setSelectedUser(null);
        }}
        onSave={(data) => {
          if (selectedUser) {
            updateMutation.mutate({ id: selectedUser.id, data });
          }
        }}
        onApprove={(id, isAdminRequest) => {
          if (selectedUser) {
            approveMutation.mutate({
              id,
              type: selectedUser.type,
              isAdminRequest,
            });
          }
        }}
      />
    </div>
  );
}
