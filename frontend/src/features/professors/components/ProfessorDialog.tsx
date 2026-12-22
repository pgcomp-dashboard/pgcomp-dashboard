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
import { useFormErrorToast } from "@/hooks/useFormErrorToast";
import { Professor } from "@/types/user";
import { orcidOrEmpty } from "@/utils/orcid";
import { zodResolver } from "@hookform/resolvers/zod";
import { Loader2 } from "lucide-react";
import { useEffect, type ReactNode } from "react";
import { Controller, useForm } from "react-hook-form";
import z from "zod";

const updateProfessorSchema = z.object({
  name: z
    .string()
    .min(3, "O nome deve conter pelo menos 3 caracteres")
    .optional(),
  siape: z.string().regex(/^\d*$/, "Use só números").optional(),
  email: z.string().email("E-mail inválido").or(z.literal("")).optional(),
  orcid: z.string().optional(),
  lattes_url: z
    .string()
    .url("URL do Lattes inválida")
    .or(z.literal(""))
    .or(z.null())
    .optional(),
  // Docente pode não ter categoria (autocadastro): vazio fica de fora do envio.
  category: z.enum(["permanente", "colaborador", "visitante"]).optional(),
  is_admin: z.boolean(),
  pq: z.boolean(),
  is_senior: z.boolean(),
  is_external: z.boolean(),
});

const FLAGS = [
  { name: "is_admin", label: "Administrador" },
  { name: "pq", label: "Bolsista PQ" },
  { name: "is_senior", label: "Sênior" },
  { name: "is_external", label: "Externo ao PGCOMP" },
] as const;

type UpdateProfessorForm = z.infer<typeof updateProfessorSchema>;

interface ProfessorDialogProps {
  isOpen: boolean;
  onOpenChange: (open: boolean) => void;
  professor: Professor | null;
  onUpdate: (data: UpdateProfessorForm) => Promise<void>;
}

function Field({ id, label, error, children }: { id: string; label: string; error?: string; children: ReactNode }) {
  return (
    <div className="grid content-start gap-2">
      <Label htmlFor={id}>{label}</Label>
      {children}
      {error && (
        <p id={`${id}-error`} className="text-sm text-destructive" role="alert">
          {error}
        </p>
      )}
    </div>
  );
}

export function ProfessorDialog({
  isOpen,
  onOpenChange,
  professor,
  onUpdate,
}: ProfessorDialogProps) {
  const {
    register,
    handleSubmit,
    reset,
    control,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<UpdateProfessorForm>({
    resolver: zodResolver(updateProfessorSchema),
  });

  useFormErrorToast(errors);

  useEffect(() => {
    if (professor) {
      reset({
        name: professor.name,
        siape: professor.siape?.toString() ?? "",
        email: professor.email ?? "",
        lattes_url: professor.lattes_url,
        orcid: orcidOrEmpty(professor.orcid),
        category: (professor.category?.toLowerCase() as UpdateProfessorForm["category"]) || undefined,
        is_admin: professor.is_admin,
        pq: professor.pq || false,
        is_senior: professor.is_senior || false,
        is_external: professor.is_external || false,
      });
    }
  }, [professor, reset]);

  const onSubmit = async ({ email, siape, ...data }: UpdateProfessorForm) => {
    // A API não apaga e-mail nem SIAPE por aqui: avisar em vez de dizer que salvou.
    if (!email && professor?.email) {
      setError("email", { message: "O e-mail não pode ficar vazio" }, { shouldFocus: true });
      return;
    }
    if (!siape && professor?.siape) {
      setError("siape", { message: "O SIAPE não pode ficar vazio" }, { shouldFocus: true });
      return;
    }
    try {
      await onUpdate({
        ...data,
        orcid: orcidOrEmpty(data.orcid),
        ...(email ? { email } : {}),
        ...(siape ? { siape } : {}),
      });
      onOpenChange(false);
    } catch {
      // O aviso de erro vem da mutação; a janela fica aberta com o que foi digitado.
    }
  };

  const field = (name: "name" | "email" | "siape" | "lattes_url" | "orcid") => ({
    id: name,
    "aria-invalid": !!errors[name],
    "aria-describedby": errors[name] ? `${name}-error` : undefined,
    ...register(name),
  });

  if (!professor) return null;

  return (
    <Dialog open={isOpen} onOpenChange={onOpenChange}>
      <DialogContent
        // Só os campos rolam: "Salvar" fica sempre à vista.
        className="flex flex-col gap-0 overflow-hidden p-0 outline-none sm:max-w-2xl"
        onOpenAutoFocus={focusDialog}
      >
        <DialogHeader className="border-b px-6 py-4 pr-14 text-left">
          <DialogTitle>Editar docente</DialogTitle>
          <DialogDescription>{professor.name}</DialogDescription>
        </DialogHeader>

        <form onSubmit={handleSubmit(onSubmit)} noValidate className="flex min-h-0 flex-1 flex-col">
          <div className="grid min-h-0 flex-1 gap-4 overflow-y-auto px-6 py-4 sm:grid-cols-2">
            <Field id="name" label="Nome" error={errors.name?.message}>
              <Input {...field("name")} />
            </Field>

            <Field id="email" label="E-mail" error={errors.email?.message}>
              <Input type="email" {...field("email")} />
            </Field>

            <Field id="siape" label="SIAPE" error={errors.siape?.message}>
              <Input inputMode="numeric" {...field("siape")} />
            </Field>

            <Field id="category" label="Categoria">
              <Controller
                name="category"
                control={control}
                render={({ field }) => (
                  <Select onValueChange={field.onChange} value={field.value ?? ""}>
                    <SelectTrigger id="category" className="w-full">
                      <SelectValue placeholder="Sem categoria" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="permanente">Permanente</SelectItem>
                      <SelectItem value="colaborador">Colaborador</SelectItem>
                      <SelectItem value="visitante">Visitante</SelectItem>
                    </SelectContent>
                  </Select>
                )}
              />
            </Field>

            <Field id="lattes_url" label="Link do Lattes (opcional)" error={errors.lattes_url?.message}>
              <Input inputMode="url" {...field("lattes_url")} />
            </Field>

            <Field id="orcid" label="ORCID (opcional)" error={errors.orcid?.message}>
              {/* Exemplo, e não zeros: zeros no campo vazio pareceriam um valor gravado. */}
              <Input placeholder="Ex.: 0000-0002-1825-0097" {...field("orcid")} />
            </Field>

            {FLAGS.map(({ name, label }) => (
              <Controller
                key={name}
                name={name}
                control={control}
                render={({ field }) => (
                  <ToggleField id={name} label={label} checked={field.value ?? false} onChange={field.onChange} />
                )}
              />
            ))}
          </div>

          <DialogFooter className="flex-row gap-2 border-t px-6 py-4 sm:space-x-0">
            <Button
              type="button"
              variant="outline"
              className="flex-1 sm:flex-none"
              onClick={() => onOpenChange(false)}
            >
              Cancelar
            </Button>
            <Button type="submit" className="flex-1 sm:flex-none" disabled={isSubmitting}>
              {isSubmitting && <Loader2 className="mr-2 h-4 w-4 animate-spin" />}
              Salvar alterações
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
