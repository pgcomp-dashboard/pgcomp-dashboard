import {
  DefenseForm,
  DefenseLevel,
  DefenseRequest,
  DefenseStage,
  LEVEL_LABEL,
  STAGE_LABEL,
  STATUS_LABEL,
} from "@/features/defense-requests/types";
import { cn } from "@/lib/utils";
import { ArrowRight, Eye, GraduationCap, Lock, ScrollText } from "lucide-react";

/** Ordem pedida pela coordenação: qualificações primeiro, depois defesas. */
const ORDER: { stage: DefenseStage; level: DefenseLevel }[] = [
  { stage: "qualification", level: "mestrado" },
  { stage: "qualification", level: "doutorado" },
  { stage: "defense", level: "mestrado" },
  { stage: "defense", level: "doutorado" },
];

interface DefenseTypeCardsProps {
  forms: DefenseForm[];
  /** Discente: nível do cadastro. Os tipos do outro nível ficam bloqueados (a API também recusa). */
  studentLevel?: DefenseLevel | null;
  /** Discente: solicitação deste tipo que já está em andamento (a API recusa a segunda). */
  inProgress?: (form: DefenseForm) => DefenseRequest | undefined;
  disabled?: boolean;
  onOpen: (form: DefenseForm) => void;
  onView: (request: DefenseRequest) => void;
}

/** Os 4 formulários de banca como cards: cada um abre o wizard já no tipo escolhido. */
export function DefenseTypeCards({ forms, studentLevel, inProgress, disabled, onOpen, onView }: DefenseTypeCardsProps) {
  return (
    <ul id="defense-type-cards" className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Tipos de banca">
      {ORDER.map(({ stage, level }) => {
        const form = forms.find((f) => f.level === level && f.stage === stage);
        if (!form) return null;
        const title = `${STAGE_LABEL[stage]} de ${LEVEL_LABEL[level]}`;
        const wrongLevel = !!studentLevel && studentLevel !== level;
        const existing = wrongLevel ? undefined : inProgress?.(form);
        const Icon = stage === "qualification" ? ScrollText : GraduationCap;
        const { composition: c } = form;

        return (
          <li key={form.type}>
            <button
              type="button"
              data-defense-type={form.type}
              disabled={disabled || wrongLevel}
              onClick={() => (existing ? onView(existing) : onOpen(form))}
              className={cn(
                "flex h-full w-full flex-col gap-3 rounded-lg border p-4 text-left transition-colors",
                "focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring",
                wrongLevel ? "cursor-not-allowed bg-muted/40 text-muted-foreground" : "hover:border-primary hover:bg-primary/5",
                disabled && !wrongLevel && "cursor-wait opacity-60",
              )}
            >
              <span className="flex items-start justify-between gap-2">
                <span className={cn("rounded-md p-2", wrongLevel ? "bg-muted" : "bg-primary/10 text-primary")}>
                  <Icon className="h-5 w-5" aria-hidden />
                </span>
                {existing && (
                  <span className="rounded-full border border-amber-500/40 bg-amber-500/10 px-2 py-0.5 text-xs font-medium text-amber-700">
                    Em andamento
                  </span>
                )}
              </span>
              <span className="space-y-1">
                <span className="block font-semibold leading-tight">{title}</span>
                <span className="block text-xs text-muted-foreground">
                  {c.min_nominees}+ indicados · {c.titulares + 1}+ titulares com o orientador
                  {c.externos ? ` · ${c.externos}+ externo${c.externos > 1 ? "s" : ""}` : ""}
                </span>
              </span>
              <span className={cn("mt-auto flex items-center gap-1.5 text-sm font-medium", !wrongLevel && "text-primary")}>
                {wrongLevel ? (
                  <>
                    <Lock className="h-4 w-4 shrink-0" aria-hidden /> Seu cadastro é de {LEVEL_LABEL[studentLevel!].toLowerCase()}
                  </>
                ) : existing ? (
                  <>
                    <Eye className="h-4 w-4 shrink-0" aria-hidden /> Ver solicitação ({STATUS_LABEL[existing.status]})
                  </>
                ) : (
                  <>
                    Abrir solicitação <ArrowRight className="h-4 w-4 shrink-0" aria-hidden />
                  </>
                )}
              </span>
            </button>
          </li>
        );
      })}
    </ul>
  );
}
