import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  focusDialog,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { ToggleField } from "@/components/ui/toggle-field";
import { Area, Course } from "@/types/academic";
import { AdminUser, AdminUserUpdate } from "@/types/user";
import { orcidOrEmpty } from "@/utils/orcid";
import { Check, Loader2 } from "lucide-react";
import { useEffect, useState } from "react";

interface AdminUserEditorProps {
  user: AdminUser | null;
  areas: Area[];
  courses: Course[];
  isSaving: boolean;
  isApproving: boolean;
  emailServerError?: string;
  saveError?: string;
  onEmailChange: () => void;
  onOpenChange: (open: boolean) => void;
  onSave: (data: AdminUserUpdate) => void;
  onApprove: (userId: number, isAdminRequest?: boolean) => void;
}

/** Leva a pessoa até o campo com erro. */
const focusField = (id: string) => document.getElementById(id)?.focus();

export function AdminUserEditor({
  user,
  areas,
  courses,
  isSaving,
  isApproving,
  emailServerError,
  saveError,
  onEmailChange,
  onOpenChange,
  onSave,
  onApprove,
}: AdminUserEditorProps) {
  const [draft, setDraft] = useState<AdminUserUpdate>({});
  const [emailError, setEmailError] = useState<string>();
  const [secondaryEmailError, setSecondaryEmailError] = useState<string>();

  useEffect(() => {
    if (!user) return;
    setDraft({
      name: user.name,
      type: user.type,
      email: user.email,
      secondary_email: user.secondary_email ?? "",
      // Só o que está gravado: "permanente" por padrão incluiria a pessoa nos avisos sem ninguém escolher.
      category: user.category?.toLowerCase() || undefined,
      registration: user.registration,
      siape: user.siape,
      course_id: user.course_id,
      area_id: user.area_id,
      lattes_url: user.lattes_url,
      orcid: orcidOrEmpty(user.orcid) || null,
      pq: user.pq,
      is_senior: user.is_senior,
      is_external: user.is_external ?? false,
      is_admin: user.is_admin,
      defended_at: user.defended_at?.slice(0, 10) ?? null,
      password: "",
    });
    setEmailError(undefined);
    setSecondaryEmailError(undefined);
  }, [user]);

  const validateEmail = (email: string | null | undefined) => {
    if (!email?.trim()) return undefined;
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim())
      ? undefined
      : "Informe um e-mail válido.";
  };

  const handleSave = () => {
    const invalidEmail = validateEmail(draft.email);
    setEmailError(invalidEmail);
    if (invalidEmail) {
      focusField("admin-user-email");
      return;
    }
    if (
      draft.type === "student" &&
      !draft.email?.trim().toLowerCase().endsWith("@ufba.br")
    ) {
      setEmailError("O email principal do discente deve ser @ufba.br.");
      focusField("admin-user-email");
      return;
    }
    if (draft.type === "student") {
      const secondaryEmail = draft.secondary_email?.trim() ?? "";
      const invalidSecondaryEmail =
        !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(secondaryEmail)
          ? "Informe um email alternativo válido."
          : secondaryEmail.toLowerCase() === draft.email?.trim().toLowerCase()
            ? "O email alternativo deve ser diferente do principal."
            : undefined;
      setSecondaryEmailError(invalidSecondaryEmail);
      if (invalidSecondaryEmail) {
        focusField("admin-user-secondary-email");
        return;
      }
    }

    const data = { ...draft };
    if (!data.password) delete data.password;
    if (data.type !== "professor" || !data.category) delete data.category;
    onSave(data);
  };

  // Recusa da API (e-mail já em uso): o campo pode estar fora da tela, acima do rodapé fixo.
  useEffect(() => {
    if (emailServerError) focusField("admin-user-email");
  }, [emailServerError]);

  const visibleEmailError = emailError ?? emailServerError;

  return (
    <Dialog open={!!user} onOpenChange={onOpenChange}>
      <DialogContent
        // Só os campos rolam: "Salvar" fica sempre à vista.
        className="flex flex-col gap-0 overflow-hidden p-0 outline-none sm:max-w-2xl"
        onOpenAutoFocus={focusDialog}
      >
        {user && (
          <>
            <DialogHeader className="border-b px-6 py-4 pr-14 text-left">
              <DialogTitle>Editar usuário</DialogTitle>
              <DialogDescription>{user.name}</DialogDescription>
            </DialogHeader>

            <div className="grid min-h-0 flex-1 gap-4 overflow-y-auto px-6 py-4 sm:grid-cols-2">
              <div className="space-y-2">
                <Label htmlFor="admin-user-name">Nome</Label>
                <Input
                  id="admin-user-name"
                  value={draft.name ?? ""}
                  onChange={(event) =>
                    setDraft((current) => ({
                      ...current,
                      name: event.target.value,
                    }))
                  }
                />
              </div>
              <div className="space-y-2">
                <Label htmlFor="admin-user-email">
                  {draft.type === "student"
                    ? "E-mail principal (UFBA / login)"
                    : "E-mail"}
                </Label>
                <Input
                  id="admin-user-email"
                  type="email"
                  value={draft.email ?? ""}
                  aria-invalid={!!visibleEmailError}
                  aria-describedby={
                    visibleEmailError ? "admin-user-email-error" : undefined
                  }
                  onChange={(event) => {
                    const email = event.target.value || null;
                    setDraft((current) => ({ ...current, email }));
                    setEmailError(validateEmail(email));
                    onEmailChange();
                  }}
                />
                {visibleEmailError && (
                  <p
                    id="admin-user-email-error"
                    className="text-sm text-destructive"
                    role="alert"
                  >
                    {visibleEmailError}
                  </p>
                )}
              </div>
              {draft.type === "student" && (
                <div className="space-y-2">
                  <Label htmlFor="admin-user-secondary-email">
                    E-mail alternativo
                  </Label>
                  <Input
                    id="admin-user-secondary-email"
                    type="email"
                    value={draft.secondary_email ?? ""}
                    onChange={(event) =>
                      setDraft((current) => ({
                        ...current,
                        secondary_email: event.target.value,
                      }))
                    }
                  />
                  {secondaryEmailError && (
                    <p className="text-sm text-destructive" role="alert">
                      {secondaryEmailError}
                    </p>
                  )}
                </div>
              )}

              <div className="space-y-2">
                <Label htmlFor="admin-user-type">Tipo de usuário</Label>
                <Select
                  value={draft.type ?? user.type}
                  onValueChange={(value) => {
                    if (
                      value !== "student" &&
                      value !== "professor" &&
                      value !== "manager" &&
                      value !== "admin"
                    ) {
                      return;
                    }

                    setDraft((current) => ({
                      ...current,
                      type: value,
                      ...(value === "manager" ? { is_admin: true } : {}),
                    }));
                  }}
                >
                  <SelectTrigger id="admin-user-type" className="w-full">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="student">Discente</SelectItem>
                    <SelectItem value="professor">Docente</SelectItem>
                    <SelectItem value="admin">Administrador</SelectItem>
                    <SelectItem value="manager">Gerente do sistema</SelectItem>
                  </SelectContent>
                </Select>
              </div>
              {draft.type === "professor" && (
                <div className="space-y-2">
                  <Label htmlFor="admin-user-category">Categoria</Label>
                  <Select
                    value={draft.category ?? ""}
                    onValueChange={(
                      value: NonNullable<AdminUserUpdate["category"]>,
                    ) =>
                      setDraft((current) => ({ ...current, category: value }))
                    }
                  >
                    <SelectTrigger
                      id="admin-user-category"
                      className="w-full"
                      aria-describedby={
                        draft.category ? undefined : "admin-user-category-hint"
                      }
                    >
                      <SelectValue placeholder="Sem categoria" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="permanente">Permanente</SelectItem>
                      <SelectItem value="colaborador">Colaborador</SelectItem>
                      <SelectItem value="visitante">Visitante</SelectItem>
                    </SelectContent>
                  </Select>
                  {!draft.category && (
                    <p
                      id="admin-user-category-hint"
                      className="text-xs text-muted-foreground"
                    >
                      Só permanentes recebem os avisos por e-mail.
                    </p>
                  )}
                </div>
              )}
              <ToggleField
                id="admin-user-is-external"
                label="Externo ao PGCOMP"
                checked={draft.is_external ?? false}
                onChange={(is_external) =>
                  setDraft((current) => ({ ...current, is_external }))
                }
              />
              <div className="space-y-2">
                <Label htmlFor="admin-user-orcid">ORCID</Label>
                <Input
                  id="admin-user-orcid"
                  value={draft.orcid ?? ""}
                  onChange={(event) =>
                    setDraft((current) => ({
                      ...current,
                      orcid: event.target.value || null,
                    }))
                  }
                />
              </div>
              <ToggleField
                id="admin-user-is-admin"
                label="Administrador"
                checked={draft.is_admin ?? false}
                onChange={(is_admin) =>
                  setDraft((current) => ({ ...current, is_admin }))
                }
              />

              {draft.type === "student" && (
                <>
                  <div className="space-y-2">
                    <Label htmlFor="admin-user-registration">Matrícula</Label>
                    <Input
                      id="admin-user-registration"
                      type="number"
                      value={draft.registration ?? ""}
                      onChange={(event) =>
                        setDraft((current) => ({
                          ...current,
                          registration: event.target.value
                            ? Number(event.target.value)
                            : null,
                        }))
                      }
                    />
                  </div>
                  <div className="space-y-2">
                    <Label htmlFor="admin-user-course">Curso</Label>
                    <Select
                      value={draft.course_id?.toString() ?? "none"}
                      onValueChange={(value) =>
                        setDraft((current) => ({
                          ...current,
                          course_id: value === "none" ? null : Number(value),
                        }))
                      }
                    >
                      <SelectTrigger id="admin-user-course" className="w-full">
                        <SelectValue placeholder="Selecione um curso" />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="none">Sem curso</SelectItem>
                        {courses.map((course) => (
                          <SelectItem
                            key={course.id}
                            value={course.id.toString()}
                          >
                            {course.name}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                  <div className="space-y-2">
                    <Label htmlFor="admin-user-area">Área</Label>
                    <Select
                      value={draft.area_id?.toString() ?? "none"}
                      onValueChange={(value) =>
                        setDraft((current) => ({
                          ...current,
                          area_id: value === "none" ? null : Number(value),
                        }))
                      }
                    >
                      <SelectTrigger id="admin-user-area" className="w-full">
                        <SelectValue placeholder="Selecione uma área" />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="none">Sem área</SelectItem>
                        {areas.map((area) => (
                          <SelectItem key={area.id} value={area.id.toString()}>
                            {area.name}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                  <div className="space-y-2">
                    <Label htmlFor="admin-user-defended-at">
                      Data de defesa
                    </Label>
                    <Input
                      id="admin-user-defended-at"
                      type="date"
                      value={draft.defended_at ?? ""}
                      onChange={(event) =>
                        setDraft((current) => ({
                          ...current,
                          defended_at: event.target.value || null,
                        }))
                      }
                    />
                  </div>
                </>
              )}

              {draft.type === "professor" && (
                <>
                  <div className="space-y-2">
                    <Label htmlFor="admin-user-siape">SIAPE</Label>
                    <Input
                      id="admin-user-siape"
                      type="number"
                      value={draft.siape ?? ""}
                      onChange={(event) =>
                        setDraft((current) => ({
                          ...current,
                          siape: event.target.value
                            ? Number(event.target.value)
                            : null,
                        }))
                      }
                    />
                  </div>
                  <ToggleField
                    id="admin-user-pq"
                    label="Pesquisador PQ"
                    checked={draft.pq ?? false}
                    onChange={(pq) =>
                      setDraft((current) => ({ ...current, pq }))
                    }
                  />
                  <ToggleField
                    id="admin-user-senior"
                    label="Sênior"
                    checked={draft.is_senior ?? false}
                    onChange={(is_senior) =>
                      setDraft((current) => ({ ...current, is_senior }))
                    }
                  />
                </>
              )}

              <div className="space-y-2 sm:col-span-2">
                <Label htmlFor="admin-user-lattes">
                  Link do Currículo Lattes
                </Label>
                <Input
                  id="admin-user-lattes"
                  value={draft.lattes_url ?? ""}
                  onChange={(event) =>
                    setDraft((current) => ({
                      ...current,
                      lattes_url: event.target.value || null,
                    }))
                  }
                />
              </div>

              <div className="space-y-2 sm:col-span-2">
                <Label htmlFor="admin-user-password">Nova senha</Label>
                <Input
                  id="admin-user-password"
                  type="password"
                  autoComplete="new-password"
                  value={draft.password ?? ""}
                  onChange={(event) =>
                    setDraft((current) => ({
                      ...current,
                      password: event.target.value,
                    }))
                  }
                  placeholder="Deixe em branco para manter a senha atual"
                />
              </div>
            </div>

            <DialogFooter className="flex-col gap-2 border-t px-6 py-4 sm:items-center sm:justify-end">
              {saveError && (
                <p className="text-sm text-destructive sm:mr-auto" role="alert">
                  {saveError}
                </p>
              )}
              <div className="flex flex-wrap gap-2 empty:hidden">
                {!user.is_approved &&
                  ((user.type === "professor" && !user.is_approved) ||
                    (user.type === "student" &&
                      !!user.registration_requested_at)) && (
                    <Button
                      variant="outline"
                      onClick={() => onApprove(user.id)}
                      disabled={isApproving || isSaving}
                    >
                      {isApproving ? (
                        <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                      ) : (
                        <Check className="mr-2 h-4 w-4" />
                      )}
                      Aprovar {user.type === "student" ? "discente" : "docente"}
                    </Button>
                  )}
                {user.admin_status === "pending" && (
                  <Button
                    variant="outline"
                    onClick={() => onApprove(user.id, true)}
                    disabled={isApproving || isSaving}
                  >
                    <Check className="mr-2 h-4 w-4" />
                    Aprovar como admin
                  </Button>
                )}
              </div>
              <div className="flex gap-2">
                <Button
                  variant="outline"
                  className="flex-1 sm:flex-none"
                  onClick={() => onOpenChange(false)}
                  disabled={isSaving || isApproving}
                >
                  Cancelar
                </Button>
                <Button
                  className="flex-1 sm:flex-none"
                  onClick={handleSave}
                  disabled={isSaving || isApproving}
                >
                  {isSaving && (
                    <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                  )}
                  Salvar alterações
                </Button>
              </div>
            </DialogFooter>
          </>
        )}
      </DialogContent>
    </Dialog>
  );
}
