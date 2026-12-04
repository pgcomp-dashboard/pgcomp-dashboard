import { DefenseForm, DefenseLevel, DefenseRequest, DefenseStage, STATUS_LABEL } from "@/features/defense-requests/types";
import { cn } from "@/lib/utils";
import { Check, GraduationCap, ScrollText } from "lucide-react";

/** Ordem pedida pela coordenação: qualificações primeiro, depois defesas. */
const ORDER: { stage: DefenseStage; level: DefenseLevel }[] = [
  { stage: "qualification", level: "mestrado" },
  { stage: "qualification", level: "doutorado" },
  { stage: "defense", level: "mestrado" },
  { stage: "defense", level: "doutorado" },
];

interface DefenseTypeCardsProps {
  forms: DefenseForm[];
  /** Nível do curso do discente: só os tipos dele aparecem. Sem curso no cadastro, aparecem os 4. */
  level?: DefenseLevel | null;
  value?: DefenseForm | null;
  onChange: (form: DefenseForm) => void;
  /** Solicitação deste tipo já em andamento para o discente: o card abre a existente. */
  inProgress?: (form: DefenseForm) => DefenseRequest | undefined;
  onView: (request: DefenseRequest) => void;
  disabled?: boolean;
}

/** Tipo de banca: só as opções que valem para o discente. */
export function DefenseTypeCards({ forms, level, value, onChange, inProgress, onView, disabled }: DefenseTypeCardsProps) {
  const options = ORDER.filter((o) => !level || o.level === level)
    .map((o) => forms.find((f) => f.level === o.level && f.stage === o.stage))
    .filter((f): f is DefenseForm => !!f);

  return (
    <div role="radiogroup" aria-label="Tipo de banca" className="grid gap-2 sm:grid-cols-2">
      {options.map((form) => {
        const existing = inProgress?.(form);
        const selected = value?.type === form.type;
        const Icon = form.stage === "qualification" ? ScrollText : GraduationCap;
        return (
          <button
            key={form.type}
            type="button"
            role="radio"
            aria-checked={selected}
            data-defense-type={form.type}
            disabled={disabled}
            onClick={() => (existing ? onView(existing) : onChange(form))}
            className={cn(
              "flex items-center gap-3 rounded-lg border px-4 py-3 text-left transition-colors",
              "focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-60",
              selected ? "border-primary bg-primary/5 ring-1 ring-primary" : "hover:border-primary/60 hover:bg-muted/40",
            )}
          >
            <Icon className={cn("h-5 w-5 shrink-0", selected ? "text-primary" : "text-muted-foreground")} aria-hidden />
            <span className="min-w-0 flex-1">
              <span className="block font-medium leading-tight">{form.label}</span>
              {existing && (
                <span className="block text-xs text-amber-700 dark:text-amber-400">
                  {existing.status === "draft" ? "Continuar rascunho" : `Ver a existente (${STATUS_LABEL[existing.status]})`}
                </span>
              )}
            </span>
            {selected && <Check className="h-4 w-4 shrink-0 text-primary" aria-hidden />}
          </button>
        );
      })}
    </div>
  );
}
