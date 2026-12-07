import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { AnswersSummary } from "@/features/defense-requests/components/AnswersSummary";
import { ErrorNotice } from "@/features/defense-requests/components/ErrorNotice";
import { DefenseTypeCards } from "@/features/defense-requests/components/DefenseTypeCards";
import { MemberSlot } from "@/features/defense-requests/components/MemberSlot";
import { StudentPicker } from "@/features/defense-requests/components/StudentPicker";
import { identities, isOneOf, memberProblems, normalizeName } from "@/features/defense-requests/member";
import {
  ADVISOR_SLOT_VERSION,
  DefenseAnswers,
  DefenseForm,
  DefenseFormField,
  DefenseLevel,
  DefensePersona,
  DefenseRequest,
  DefenseStage,
  isExternalMember,
  isMember,
  MemberOption,
  MemberValue,
  MIN_DAYS_AHEAD,
  PersonRef,
  StudentOption,
} from "@/features/defense-requests/types";
import { clearDraft, DefenseDraft, draftTime, loadDraft, saveDraft, withDocuments } from "@/features/defense-requests/draft";
import { cn } from "@/lib/utils";
import { parseApiError } from "@/services/http-client";
import { DefenseIntent, DefenseRequestInput } from "@/services/modules/defense-request.service";
import { ApiError } from "@/types/common";
import { AlertTriangle, Check, ChevronLeft, ChevronRight, Plus, Save, Send } from "lucide-react";
import { useEffect, useMemo, useRef, useState } from "react";

interface DefenseRequestWizardProps {
  forms: DefenseForm[];
  /** Nova: papel na página. Gravada: papel nesta solicitação (my_role). */
  persona: DefensePersona;
  me: PersonRef;
  /** Discente: ele mesmo, já com curso e orientador do cadastro. */
  self?: StudentOption | null;
  /** Solicitação já gravada (rascunho, aguardando ou enviada), com CPF/Passaporte. */
  reviewing?: DefenseRequest | null;
  isSubmitting: boolean;
  onSave: (input: DefenseRequestInput, id: number | null) => Promise<DefenseRequest>;
  /** Edição simultânea: abrir a versão gravada no servidor (o digitado aqui se perde). */
  onReload: (id: number) => void;
  onCancel: () => void;
  /** Solicitações que a pessoa já vê (para avisar da duplicata antes do envio). */
  existing: DefenseRequest[];
  onViewExisting: (request: DefenseRequest) => void;
  /** 409/403: a solicitação mudou por fora (já enviada, outro orientador). A página recarrega e fecha. */
  onStale: (message: string) => void;
  /** Descartar o rascunho recuperado e recomeçar do zero. */
  onDiscardDraft: () => void;
}

/** Erro que a API devolveu no envio: onde está e o que diz. */
interface ServerNotice {
  kind: "invalid" | "failed" | "conflict";
  items: { text: string; key?: string; step?: number }[];
}

const SECTION = {
  student: "Discente e orientação",
  work: "Trabalho",
  committee: "Banca examinadora",
  schedule: "Data e horário",
  confirmations: "Confirmações",
} as const;

const STEPS = [
  { id: "student", title: "Discente e tipo", section: SECTION.student },
  { id: "work", title: "Trabalho", section: SECTION.work },
  { id: "committee", title: "Banca", section: SECTION.committee },
  { id: "schedule", title: "Data e horário", section: SECTION.schedule },
  { id: "review", title: "Revisão e envio", section: SECTION.confirmations },
] as const;

/**
 * Wizard da solicitação de banca. Cada etapa mostra só um grupo de campos; o que
 * o portal já sabe (discente, nível pelo curso, orientador, coorientador, afiliação
 * e Lattes dos docentes) chega preenchido.
 */
export function DefenseRequestWizard({
  forms,
  persona,
  me,
  self,
  reviewing,
  isSubmitting,
  onSave,
  onReload,
  onCancel,
  existing,
  onViewExisting,
  onStale,
  onDiscardDraft,
}: DefenseRequestWizardProps) {
  const reviewForm = reviewing ? forms.find((f) => f.type === reviewing.type) : undefined;
  // O que está no servidor: a solicitação aberta ou o rascunho que acabou de ser salvo daqui.
  const [record, setRecord] = useState<DefenseRequest | null>(reviewing ?? null);
  const submitted = record?.status === "submitted";
  const handedOver = record?.status === "awaiting_advisor" && persona === "student";
  // Enviada, ou já com o orientador: grava completa, sem mudar de estado.
  const onlySaves = submitted || handedOver;
  // Sobra de uma sessão anterior (ex.: a sessão expirou no meio): retoma de onde parou, se o servidor não mudou.
  const [local] = useState<DefenseDraft | null>(() => loadDraft(me.id, reviewing?.id));
  const outdated = !!local && !!reviewing && local.version !== reviewing.version;
  const [restored, setRestored] = useState<DefenseDraft | null>(outdated ? null : local);
  useEffect(() => {
    if (outdated) clearDraft(me.id, reviewing?.id);
  }, [outdated, me.id, reviewing?.id]);

  const [student, setStudent] = useState<StudentOption | null>(() => {
    if (restored) return restored.student;
    if (reviewing) {
      return {
        // Só para exibir: na revisão o discente não é reenviado (ver submit).
        id: reviewing.student_user_id ?? 0,
        name: (reviewing.answers.student_name as string) ?? "",
        registration: null,
        level: reviewForm?.level ?? null,
        advisor: persona === "advisor" ? me : (reviewing.advisor ?? null),
        co_advisor: reviewing.answers.co_advisor ? { id: 0, name: reviewing.answers.co_advisor as string } : null,
        is_mine: true,
      };
    }
    return persona === "student" ? (self ?? null) : null;
  });
  const [level, setLevel] = useState<DefenseLevel | null>(restored ? restored.level : (reviewForm?.level ?? self?.level ?? null));
  const [stage, setStage] = useState<DefenseStage | null>(restored ? restored.stage : (reviewForm?.stage ?? null));
  const [answers, setAnswers] = useState<DefenseAnswers>(() =>
    restored ? (reviewing ? withDocuments(restored.answers, reviewing.answers) : restored.answers) : reviewing ? reviewAnswers(reviewing, persona, me) : initialAnswers(persona, me, self),
  );
  // Sugerido uma vez: se a pessoa tirar o orientador da banca, ele não volta sozinho.
  const [advisorSuggested, setAdvisorSuggested] = useState(
    restored ? (restored.advisorSuggested ?? !!restored.student) : !!reviewing || persona === "student",
  );
  // Como entram numa vaga. Do cadastro atual quando dá (o rascunho pode ser antigo).
  const people = useMemo(() => {
    const source = reviewing ?? (persona === "student" ? self : student);
    return {
      advisors: source?.advisors ?? (persona === "advisor" ? [asMember(me)] : self?.advisor ? [asMember(self.advisor)] : []),
      coAdvisors: source?.co_advisors ?? [],
    };
  }, [reviewing, persona, self, student, me]);
  const firstStep = restored ? restored.step : reviewing && reviewing.status !== "draft" ? STEPS.length - 1 : 0;
  const [step, setStep] = useState(firstStep);
  const [reached, setReached] = useState(firstStep);
  const [localErrors, setErrors] = useState<Record<string, string>>({});
  // Erros da API por campo: ficam até a pessoa mexer no campo (o "Próximo" não apaga).
  const [serverErrors, setServerErrors] = useState<Record<string, string>>({});
  const [notice, setNotice] = useState<ServerNotice | null>(null);
  const errors = { ...serverErrors, ...localErrors };
  const [openOptional, setOpenOptional] = useState<string[]>(restored?.openOptional ?? []);
  // Só guarda rascunho depois que a pessoa mexeu em algo (abrir e fechar não deixa rascunho).
  const dirty = useRef(!!restored);
  const [editCoAdvisor, setEditCoAdvisor] = useState(false);

  const form = useMemo(() => forms.find((f) => f.level === level && f.stage === stage), [forms, level, stage]);
  const fieldsOf = (section: string) => form?.fields.filter((f) => f.section === section) ?? [];
  const dropServerError = (...keys: string[]) =>
    setServerErrors((prev) => Object.fromEntries(Object.entries(prev).filter(([k]) => !keys.includes(k))));

  const set = (key: string, value: DefenseAnswers[string]) => {
    dirty.current = true;
    setAnswers((prev) => ({ ...prev, [key]: value }));
    // Mexer numa vaga muda a contagem da banca: o erro de composição deixa de valer.
    const isMemberField = form?.fields.some((f) => f.key === key && f.type === "member");
    setErrors((prev) => {
      const { [key]: _drop, ...rest } = prev;
      if (isMemberField) delete rest.committee;
      return rest;
    });
    dropServerError(key);
    if (isMemberField) dropServerError("committee");
  };

  useEffect(() => {
    if (dirty.current) saveDraft(me.id, record?.id, { level, stage, student, answers, step, openOptional, advisorSuggested, version: record?.version });
  }, [me.id, record?.id, record?.version, level, stage, student, answers, step, openOptional, advisorSuggested]);

  // Mesmo discente + mesmo tipo já em andamento: a API recusa, então avisa já na escolha.
  const duplicate = useMemo(
    () =>
      form && student
        ? existing.find((r) => r.type === form.type && r.student_user_id === student.id && r.id !== record?.id)
        : undefined,
    [existing, form, student, record?.id],
  );

  /*
   * Trocar nível/etapa troca o formulário: as etapas seguintes passam a ser outras, então o
   * que já tinha sido "alcançado" e as vagas opcionais abertas deixam de valer. As respostas
   * ficam (voltar ao tipo anterior não perde o que foi digitado); o envio filtra pelo schema.
   */
  const changeForm = (nextLevel: DefenseLevel | null, nextStage: DefenseStage | null) => {
    if (nextLevel === level && nextStage === stage) return;
    dirty.current = true;
    dropServerError("level", "stage");
    setLevel(nextLevel);
    setStage(nextStage);
    setReached(step);
    setOpenOptional([]);
    setErrors(({ level: _l, stage: _s, ...rest }) => rest);
  };

  const chooseStudent = (s: StudentOption) => {
    dirty.current = true;
    setServerErrors({});
    // Coordenação trocando o discente: o orientador sugerido era o do anterior.
    const replace = persona === "admin" && !!student && isMember(answers.member_1) && isOneOf(answers.member_1, student.advisors ?? []);
    setStudent(s);
    // O nível é o do curso: os tipos oferecidos são só os do discente.
    if (s.level) changeForm(s.level, stage);
    setAnswers((prev) => ({
      ...prev,
      student_name: s.name,
      advisor: persona === "advisor" ? me.name : (s.advisor?.name ?? ""),
      co_advisor: s.co_advisor?.name ?? "",
      ...(replace || !(advisorSuggested || isMember(prev.member_1))
        ? { ...(replace ? { member_1: null } : {}), ...suggestedAdvisor(persona === "advisor" ? s.advisors?.find((a) => a.user_id === me.id) : s.advisors?.[0]) }
        : {}),
    }));
    setAdvisorSuggested(true);
    setErrors({});
  };

  // ---- validação por etapa -------------------------------------------------
  const validate = (index: number): boolean => {
    const next: Record<string, string> = {};
    const stepDef = STEPS[index];

    if (stepDef.id === "student") {
      if (!student) next.student = { advisor: "Escolha o orientando.", admin: "Escolha o discente.", student: "Seu cadastro não foi encontrado." }[persona];
      if (student && !form) next.stage = "Escolha o tipo.";
      if (student && !answers.advisor) next.advisor = persona === "student" ? "Seu cadastro não tem orientador vinculado. Peça à secretaria para vincular." : "O discente está sem orientador vinculado no cadastro.";
      if (duplicate) next.stage = "Já existe uma solicitação deste tipo em andamento.";
    } else {
      for (const field of fieldsOf(stepDef.section)) {
        if (field.type === "confirm" && persona === "student") continue;
        const message = fieldError(field, answers[field.key], openOptional.includes(field.key));
        if (message) next[field.key] = message;
      }
      if (stepDef.id === "committee") {
        Object.assign(next, committeeConflicts(fieldsOf(SECTION.committee), answers, people, next));
        const problems = form ? compositionProblems(form, answers, people.advisors) : [];
        if (problems.length) next.committee = problems.join(" ");
      }
      // Já enviada com esta data: ela pode ter passado.
      const keptDate = submitted && answers.date === record?.answers.date;
      if (stepDef.id === "schedule" && !next.date && !keptDate && typeof answers.date === "string" && daysFromToday(answers.date) < 0) {
        next.date = "A data prevista já passou. Escolha hoje ou uma data futura.";
      }
    }

    setErrors(next);
    return Object.keys(next).length === 0;
  };

  const goTo = (index: number) => {
    if (index <= step) {
      setStep(index);
      return;
    }
    // Avançar (mesmo para etapa já visitada): valida cada etapa até o destino.
    for (let i = step; i < index; i++) {
      if (!validate(i)) {
        setStep(i);
        return;
      }
    }
    setStep(index);
    setReached((r) => Math.max(r, index));
    setErrors({});
  };

  // Duplo clique: o segundo chega antes de o botão desabilitar.
  const inFlight = useRef(false);
  const [attempt, setAttempt] = useState<DefenseIntent>("send");
  const save = async (intent: DefenseIntent) => {
    if (!form || inFlight.current) return;
    inFlight.current = true;
    const data: DefenseAnswers = {};
    for (const field of form.fields) {
      const value = answers[field.key];
      const member = isMember(value) && (intent === "draft" || value.name) ? value : null;
      data[field.key] = field.type === "confirm" ? value === true : field.type === "member" ? member : (value ?? null);
    }
    setNotice(null);
    setAttempt(intent);
    try {
      // Já gravada, o discente está na solicitação (a API ignora o campo); ao abrir, vai o escolhido.
      const saved = await onSave({ type: form.type, data, student_user_id: record ? null : (student?.id ?? null), intent, version: record?.version }, record?.id ?? null);
      clearDraft(me.id, record?.id);
      dirty.current = false;
      setRestored(null);
      setServerErrors({});
      setRecord(saved);
    } catch (e) {
      showServerError(e as ApiError);
    } finally {
      inFlight.current = false;
    }
  };

  /** Rascunho: só precisa saber de quem é e de que tipo. */
  const saveAsDraft = () => {
    if (!student) {
      setErrors({ student: "Escolha o discente antes de salvar o rascunho." });
      setStep(0);
      return;
    }
    setErrors({});
    void save("draft");
  };

  const submit = async () => {
    for (let i = 0; i < STEPS.length; i++) {
      if (!validate(i)) {
        setStep(i);
        return;
      }
    }
    await save(onlySaves ? "save" : "send");
  };

  /** Campo da API → campo do wizard ("data.member_1.lattes" → "member_1"; "type" → etapa). */
  const fieldKey = (apiField: string): string | undefined => {
    if (apiField === "type") return "stage";
    if (apiField === "data.committee") return "committee";
    if (apiField === "student_user_id") return persona !== "student" && !record ? "student" : "advisor";
    const [root, key] = apiField.split(".");
    return root === "data" && key && form?.fields.some((f) => f.key === key) ? key : undefined;
  };
  const stepOf = (key: string): number => {
    if (["student", "advisor", "level", "stage"].includes(key)) return 0;
    if (key === "committee") return STEPS.findIndex((s) => s.id === "committee");
    const section = form?.fields.find((f) => f.key === key)?.section;
    const index = STEPS.findIndex((s) => s.section === section);
    return index >= 0 ? index : STEPS.length - 1;
  };

  const showServerError = (error: ApiError) => {
    if (error.code === 401) return; // o AuthProvider avisa e leva ao login; o rascunho fica salvo
    if (error.code === 409 && error.fieldErrors?.version) {
      // Outra pessoa gravou: o digitado fica na tela até a pessoa decidir.
      setNotice({ kind: "conflict", items: [{ text: parseApiError(error) }] });
      return;
    }
    if (error.code === 403 || error.code === 409) {
      clearDraft(me.id, record?.id);
      onStale(parseApiError(error));
      return;
    }
    if (error.code !== 422) {
      setNotice({ kind: "failed", items: [{ text: parseApiError(error) }] });
      return;
    }
    const byField: Record<string, string> = {};
    const items: ServerNotice["items"] = [];
    const placed = new Set<string>();
    for (const [apiField, messages] of Object.entries(error.fieldErrors ?? {})) {
      const key = fieldKey(apiField);
      for (const text of messages) {
        placed.add(text);
        if (key && !byField[key]) byField[key] = text;
        items.push({ text, key, step: key ? stepOf(key) : undefined });
      }
    }
    for (const { description } of error.errors ?? []) if (!placed.has(description)) items.push({ text: description });
    setServerErrors(byField);
    setNotice({ kind: "invalid", items });
    const steps = items.map((i) => i.step).filter((i): i is number => i !== undefined);
    if (steps.length > 0) setStep(Math.min(...steps));
  };

  const jumpTo = (index: number) => (index <= step ? setStep(index) : goTo(index));
  // Itens cujo campo já foi corrigido saem da lista; os sem campo ficam até o próximo envio.
  const openItems = notice?.items.filter((i) => !i.key || serverErrors[i.key]) ?? [];

  const current = STEPS[step];
  const isLast = step === STEPS.length - 1;

  return (
    <div className="space-y-5">
      <Stepper step={step} reached={reached} onGo={goTo} />

      {restored && (
        <ErrorNotice
          tone="warning"
          title={`Recuperamos o que você preencheu às ${draftTime(restored)}.`}
          actions={
            <Button type="button" size="sm" variant="outline" onClick={onDiscardDraft}>
              Descartar
            </Button>
          }
        >
        </ErrorNotice>
      )}

      {outdated && (
        <ErrorNotice tone="warning" title="Outra pessoa alterou esta solicitação. Você está vendo a versão atual." />
      )}

      {notice && openItems.length > 0 && (
        <ErrorNotice
          title={NOTICE_TITLE[attempt] + (notice.kind === "invalid" ? " Corrija o que está abaixo:" : "")}
          actions={
            notice.kind === "failed" ? (
              <Button type="button" size="sm" variant="outline" onClick={attempt === "draft" ? saveAsDraft : submit} disabled={isSubmitting}>
                {attempt === "send" ? "Tentar enviar de novo" : "Tentar salvar de novo"}
              </Button>
            ) : (
              notice.kind === "conflict" &&
              record && (
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  onClick={() => {
                    dirty.current = false;
                    clearDraft(me.id, record.id);
                    onReload(record.id);
                  }}
                >
                  Descartar o que digitei e abrir a versão atual
                </Button>
              )
            )
          }
        >
          <ul className="space-y-1" aria-label="Erros do envio">
            {openItems.map((item, i) => (
              <li key={i} className="flex flex-wrap items-baseline gap-x-2">
                <span>{item.text}</span>
                {item.step !== undefined && item.step !== step && (
                  <button type="button" className="text-xs font-medium text-primary hover:underline" onClick={() => jumpTo(item.step!)}>
                    Corrigir em {STEPS[item.step].title}
                  </button>
                )}
              </li>
            ))}
          </ul>
          {notice.kind !== "invalid" && <p className="text-muted-foreground">O que você preencheu continua aqui.</p>}
        </ErrorNotice>
      )}

      <div className="space-y-4">
        <div>
          <h2 className="text-lg font-semibold">{current.title}</h2>
          {form && step > 0 && (
            <p className="text-sm text-muted-foreground">
              {form.label}
              {persona !== "student" && ` · ${answers.student_name as string}`}
            </p>
          )}
        </div>

        {current.id === "student" && (
          <div>
            {persona !== "student" && !record && (
              <div className="space-y-2">
                <Label htmlFor="defense-student">Discente</Label>
                <StudentPicker value={student} onChange={chooseStudent} scope={persona === "admin" ? "admin" : "portal"} />
                {errors.student && <p className="text-xs font-medium text-destructive">{errors.student}</p>}
              </div>
            )}

            {/* Abre com animação quando o discente é escolhido (grid 0fr → 1fr). */}
            <div className={cn("grid transition-[grid-template-rows,opacity] duration-300 ease-out", student ? "grid-rows-[1fr] opacity-100" : "grid-rows-[0fr] opacity-0")}>
              <div className="-mx-1 overflow-hidden px-1 pb-1">
            {student && (
              <div className={cn("space-y-4", persona !== "student" && !record && "pt-4")}>
                <div className="grid gap-x-8 gap-y-3 text-sm sm:grid-cols-3" aria-label="Dados do cadastro">
                  {(persona === "student" || record) && <Fact label="Discente" value={student.name} />}
                  <Fact label="Orientador" value={(answers.advisor as string) || "—"} error={errors.advisor} />
                  <div>
                    <p className="text-xs text-muted-foreground">Coorientador</p>
                    {editCoAdvisor ? (
                      <Input aria-label="Coorientador" className="mt-1 h-8" value={(answers.co_advisor as string) ?? ""} onChange={(e) => set("co_advisor", e.target.value)} />
                    ) : (
                      <p className="font-medium">
                        {(answers.co_advisor as string) || "Nenhum"}{" "}
                        <button type="button" className="text-xs font-normal text-primary hover:underline" onClick={() => setEditCoAdvisor(true)}>
                          alterar
                        </button>
                      </p>
                    )}
                  </div>
                </div>

                <div className="space-y-2">
                  <Label>Tipo</Label>
                  <DefenseTypeCards
                    forms={forms}
                    level={student.level}
                    value={form}
                    disabled={submitted && persona === "student"}
                    onChange={(f) => changeForm(f.level, f.stage)}
                    inProgress={(f) => existing.find((r) => r.type === f.type && r.student_user_id === student.id && r.id !== record?.id)}
                    onView={onViewExisting}
                  />
                  {errors.stage && <p className="text-xs font-medium text-destructive">{errors.stage}</p>}
                </div>
              </div>
            )}
              </div>
            </div>
          </div>
        )}

        {current.id === "work" &&
          fieldsOf(SECTION.work).map((field) => (
            <TextField key={field.key} field={field} value={(answers[field.key] as string) ?? ""} onChange={(v) => set(field.key, v)} error={errors[field.key]} />
          ))}

        {current.id === "committee" && (
          <CommitteeStep
            form={form}
            fields={fieldsOf(SECTION.committee)}
            answers={answers}
            people={people}
            errors={errors}
            openOptional={openOptional}
            setOpenOptional={setOpenOptional}
            onChange={set}
          />
        )}

        {current.id === "schedule" && (
          <ScheduleStep fields={fieldsOf(SECTION.schedule)} answers={answers} errors={errors} onChange={set} />
        )}

        {current.id === "review" && form && (
          <div className="space-y-6">
            <AnswersSummary
              form={form}
              answers={answers}
              skipSections={[SECTION.confirmations]}
              hideEmptyOptional
              onEditSection={(section) => goTo(STEPS.findIndex((s) => s.section === section))}
            />
            <ShortNoticeWarning date={answers.date as string | undefined} />

            {persona !== "student" ? (
              <section className="space-y-3" aria-label="Confirmações do orientador">
                <h3 className="border-b pb-1 text-sm font-semibold uppercase tracking-wider text-muted-foreground">Confirmações do orientador</h3>
                {persona === "admin" && (
                  <p className="text-sm text-muted-foreground">Em nome de {(answers.advisor as string) || "—"}.</p>
                )}
                {reviewing && reviewing.confirmations_version < ADVISOR_SLOT_VERSION && submitted && (
                  <p className="text-sm text-amber-700 dark:text-amber-400">Uma confirmação mudou. Marque de novo.</p>
                )}
                {fieldsOf(SECTION.confirmations).map((field) => (
                  <div key={field.key} className={cn("flex items-start gap-3 rounded-md border p-3", errors[field.key] && "border-destructive/60")}>
                    <Checkbox
                      id={`confirm-${field.key}`}
                      checked={answers[field.key] === true}
                      onCheckedChange={(checked) => set(field.key, checked === true)}
                      aria-label={field.label}
                    />
                    <Label htmlFor={`confirm-${field.key}`} className="font-normal leading-snug">
                      {/* Um item só: o Label é flex e separaria o asterisco. */}
                      <span>
                        <LinkedText text={field.label} />
                        {field.required && " *"}
                      </span>
                    </Label>
                  </div>
                ))}
                {Object.keys(errors).some((k) => k.startsWith("confirm_")) && (
                  <p className="text-xs font-medium text-destructive">Marque todas as confirmações.</p>
                )}
              </section>
            ) : (
              !onlySaves && (
                <p className="text-sm text-muted-foreground">
                  Próximo passo: <strong className="text-foreground">{(answers.advisor as string) || "seu orientador"}</strong> revisa e envia.
                </p>
              )
            )}
          </div>
        )}
      </div>

      <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-4">
        <Button
          type="button"
          variant="ghost"
          onClick={
            step === 0
              ? () => {
                  clearDraft(me.id, record?.id);
                  onCancel();
                }
              : () => setStep(step - 1)
          }
        >
          <ChevronLeft className="h-4 w-4" /> {step === 0 ? (record ? "Fechar sem salvar" : "Cancelar") : "Voltar"}
        </Button>
        <div className="flex flex-wrap items-center justify-end gap-2">
          {!onlySaves && (
            <Button type="button" variant="outline" onClick={saveAsDraft} disabled={isSubmitting}>
              <Save className="h-4 w-4" /> {isSubmitting && attempt === "draft" ? "Salvando…" : "Salvar rascunho"}
            </Button>
          )}
          {isLast ? (
            <Button type="button" onClick={submit} disabled={isSubmitting}>
              {onlySaves ? <Save className="h-4 w-4" /> : <Send className="h-4 w-4" />}
              {isSubmitting && attempt !== "draft"
                ? "Enviando…"
                : onlySaves
                  ? "Salvar alterações"
                  : persona === "student"
                    ? "Enviar ao orientador"
                    : "Salvar e enviar para a lista"}
            </Button>
          ) : (
            <Button type="button" onClick={() => goTo(step + 1)}>
              Próximo <ChevronRight className="h-4 w-4" />
            </Button>
          )}
        </div>
      </div>
    </div>
  );
}

const NOTICE_TITLE: Record<DefenseIntent, string> = {
  draft: "O rascunho não foi salvo.",
  send: "A solicitação não foi enviada.",
  save: "As alterações não foram salvas.",
};

/** Pessoas do cadastro com regra própria na banca. */
interface AdvisingPeople {
  advisors: MemberValue[];
  coAdvisors: MemberValue[];
}

const asMember = ({ id, name }: PersonRef): MemberValue => ({ user_id: id || null, name, affiliation: "PGCOMP/UFBA", lattes: null });

const suggestedAdvisor = (advisor: MemberValue | undefined): DefenseAnswers => (advisor ? { member_1: advisor } : {});

function initialAnswers(persona: DefensePersona, me: PersonRef, self?: StudentOption | null): DefenseAnswers {
  if (persona === "student" && self) {
    return {
      student_name: self.name,
      advisor: self.advisor?.name ?? "",
      co_advisor: self.co_advisor?.name ?? "",
      ...suggestedAdvisor(self.advisors?.[0]),
    };
  }
  return persona === "advisor" ? { advisor: me.name } : {};
}

/**
 * Respostas de quem edita. Antes da v4 o orientador presidia sem ocupar vaga: ele entra como
 * Titular 1 e os indicados descem uma posição (eram no máximo 5; agora são 6 vagas). A
 * confirmação cuja frase mudou volta desmarcada para quem confirma: precisa ser lida de novo.
 */
function reviewAnswers(reviewing: DefenseRequest, persona: DefensePersona, me: PersonRef): DefenseAnswers {
  const answers = { ...reviewing.answers };
  if (persona !== "student" && reviewing.confirmations_version < ADVISOR_SLOT_VERSION) answers.confirm_affiliations = false;
  const advisorId = persona === "advisor" ? me.id : reviewing.advisor?.id;
  const advisor = reviewing.advisors?.find((a) => a.user_id === advisorId) ?? (persona === "advisor" ? undefined : reviewing.advisors?.[0]);
  if (reviewing.schema_version >= ADVISOR_SLOT_VERSION || !advisor || isMember(answers.member_6)) return answers;
  for (let i = 6; i > 1; i--) answers[`member_${i}`] = answers[`member_${i - 1}`] ?? null;
  answers.member_1 = advisor;
  return answers;
}

function fieldError(field: DefenseFormField, value: DefenseAnswers[string] | undefined, optionalOpen: boolean): string | null {
  if (field.type === "confirm") return field.required && value !== true ? "Marque para confirmar" : null;
  if (field.type === "member") {
    const member = isMember(value) && value.name.trim() ? (value as MemberValue) : null;
    if (!member) return field.required ? "Escolha um membro." : optionalOpen ? "Escolha um membro ou remova a vaga." : null;
    return Object.values(memberProblems(field, member)).join(" ") || null;
  }
  const text = typeof value === "string" ? value.trim() : "";
  return field.required && !text ? "Campo obrigatório" : null;
}

/** Mesma pessoa em duas vagas, coorientador, ou orientador fora de titular (mesmas regras de DefenseRequestRules::committee). */
function committeeConflicts(
  fields: DefenseFormField[],
  answers: DefenseAnswers,
  { advisors, coAdvisors }: AdvisingPeople,
  current: Record<string, string>,
): Record<string, string> {
  const seen = new Map<string, string>();
  const errors: Record<string, string> = {};
  let advisorSlot: string | null = null;
  for (const field of fields) {
    const value = answers[field.key];
    if (current[field.key] || !isMember(value) || !value.name.trim()) continue;
    const marks = identities(value);
    const other = marks.map((m) => seen.get(m)).find(Boolean);
    if (isCoAdvisor(value, answers, coAdvisors)) errors[field.key] = "O coorientador já participa; escolha outra pessoa.";
    else if (other) errors[field.key] = `Esta pessoa já está em ${other}.`;
    else if (isOneOf(value, advisors)) {
      if (field.substitute) errors[field.key] = "O orientador só pode ocupar vaga de titular.";
      else if (advisorSlot) errors[field.key] = `Já há orientador na banca (${advisorSlot}).`;
      else {
        advisorSlot = field.label;
        marks.push(...advisors.filter((a) => isOneOf(value, [a])).flatMap(identities));
      }
    }
    if (!errors[field.key]) marks.forEach((m) => seen.set(m, field.label));
  }
  return errors;
}

/** Coorientador do cadastro ou o nome informado na etapa 1. */
const isCoAdvisor = (member: MemberValue, answers: DefenseAnswers, coAdvisors: MemberValue[]) =>
  isOneOf(member, coAdvisors) ||
  (typeof answers.co_advisor === "string" && !!answers.co_advisor.trim() && normalizeName(answers.co_advisor) === normalizeName(member.name));

// ---- partes da tela ---------------------------------------------------------

function Stepper({ step, reached, onGo }: { step: number; reached: number; onGo: (i: number) => void }) {
  return (
    <ol className="flex items-center gap-2" aria-label="Etapas">
      {STEPS.map((s, i) => {
        const done = i < step || (i <= reached && i !== step);
        return (
          <li key={s.id} className={cn("flex items-center gap-2", i < STEPS.length - 1 && "min-w-0 flex-1")}>
            <button
              type="button"
              onClick={() => onGo(i)}
              aria-current={i === step ? "step" : undefined}
              className={cn(
                "flex shrink-0 items-center gap-2 rounded-full px-1 py-0.5 text-sm transition-colors",
                i === step ? "font-semibold text-foreground" : "text-muted-foreground hover:text-foreground",
              )}
            >
              <span
                className={cn(
                  "flex h-6 w-6 items-center justify-center rounded-full border text-xs",
                  i === step && "border-primary bg-primary text-primary-foreground",
                  done && i !== step && "border-primary text-primary",
                )}
              >
                {done && i !== step ? <Check className="h-3.5 w-3.5" /> : i + 1}
              </span>
              <span className="hidden sm:inline">{s.title}</span>
            </button>
            {i < STEPS.length - 1 && <span className="h-px min-w-2 flex-1 bg-border" />}
          </li>
        );
      })}
    </ol>
  );
}

function Fact({ label, value, hint, error }: { label: string; value: string; hint?: string; error?: string }) {
  return (
    <div>
      <p className="text-xs text-muted-foreground">
        {label}
        {hint && <span> · {hint}</span>}
      </p>
      <p className="font-medium">{value}</p>
      {error && <p className="text-xs font-medium text-destructive">{error}</p>}
    </div>
  );
}

function TextField({ field, value, onChange, error }: { field: DefenseFormField; value: string; onChange: (v: string) => void; error?: string }) {
  const id = `field-${field.key}`;
  return (
    <div className="space-y-2">
      <Label htmlFor={id}>
        {field.label}
        {field.required && " *"}
      </Label>
      {field.type === "textarea" ? (
        <>
          <Textarea id={id} name={field.key} rows={field.key === "abstract" ? 6 : 3} value={value} onChange={(e) => onChange(e.target.value)} />
        </>
      ) : (
        <Input id={id} name={field.key} value={value} onChange={(e) => onChange(e.target.value)} />
      )}
      {field.hint && <p className="text-xs text-muted-foreground">{field.hint}</p>}
      {error && <p className="text-xs font-medium text-destructive">{error}</p>}
    </div>
  );
}

/** Contagem da banca, para comparar com a resolução. O orientador é titular, mas não é indicado. */
function compositionCount(form: DefenseForm, answers: DefenseAnswers, advisors: MemberValue[]) {
  const filled = form.fields
    .filter((f) => f.type === "member" && isMember(answers[f.key]) && (answers[f.key] as MemberValue).name.trim())
    .map((f) => ({ substitute: !!f.substitute, member: answers[f.key] as MemberValue, advisor: isOneOf(answers[f.key] as MemberValue, advisors) }));
  const nominees = filled.filter((m) => !m.advisor);
  const titulares = filled.filter((m) => !m.substitute);
  return {
    nominees: nominees.length,
    titulares: titulares.length,
    substitutes: nominees.filter((m) => m.substitute).length,
    externos: titulares.filter((m) => !m.advisor && isExternalMember(m.member)).length,
    hasAdvisor: titulares.some((m) => m.advisor),
  };
}

/** Mesmas regras de DefenseRequestRules::composition (a API confere de novo). */
function compositionProblems(form: DefenseForm, answers: DefenseAnswers, advisors: MemberValue[]): string[] {
  const c = form.composition;
  const n = compositionCount(form, answers, advisors);
  const problems: string[] = [];
  const missing = c.min_nominees - n.nominees;
  if (missing > 0) problems.push(`Falta${missing > 1 ? "m" : ""} ${missing} indicado${missing > 1 ? "s" : ""} (mínimo ${c.min_nominees}, fora o orientador).`);
  if (n.substitutes < c.min_substitutes) problems.push(`Mínimo de ${c.min_substitutes} suplentes.`);
  if (n.titulares < c.titulares) problems.push(`Mínimo de ${c.titulares} titulares.`);
  if (n.externos < c.externos) problems.push(`Mínimo de ${c.externos} titular${c.externos > 1 ? "es" : ""} externo${c.externos > 1 ? "s" : ""} ao PGCOMP.`);
  if (n.titulares === n.externos) problems.push("Inclua 1 titular do PGCOMP.");
  return problems;
}

const daysFromToday = (iso: string) => {
  const [y, m, d] = iso.split("-").map(Number);
  const today = new Date();
  today.setHours(0, 0, 0, 0);
  return Math.round((new Date(y, m - 1, d).getTime() - today.getTime()) / 86_400_000);
};

/** Menos de 30 dias até a data (hoje inclusive): avisa, sem impedir o envio. */
const isShortNotice = (date: string | null | undefined): boolean => {
  if (!date) return false;
  const days = daysFromToday(date);
  return days >= 0 && days < MIN_DAYS_AHEAD;
};

const daysLabel = (days: number) => (days === 0 ? "hoje" : `daqui a ${days} dia${days === 1 ? "" : "s"}`);

function ShortNoticeWarning({ date }: { date: string | null | undefined }) {
  if (!date || !isShortNotice(date)) return null;
  const days = daysFromToday(date);
  return (
    <p role="alert" className="flex items-center gap-2 text-sm text-amber-700 dark:text-amber-400">
      <AlertTriangle className="h-4 w-4 shrink-0" aria-hidden />
      {days === 0 ? "A data é hoje." : `Faltam ${days} dia${days === 1 ? "" : "s"}.`} O usual é {MIN_DAYS_AHEAD} ou mais.
    </p>
  );
}

/** Texto com as URLs clicáveis (nova aba). Dentro de um <label>, o clique no link não marca a caixa. */
function LinkedText({ text }: { text: string }) {
  return (
    <>
      {text.split(/(https?:\/\/[^\s()]+)/).map((part, i) =>
        i % 2 ? (
          <a key={i} href={part} target="_blank" rel="noopener noreferrer" className="text-primary underline underline-offset-2">
            {part}
          </a>
        ) : (
          part
        ),
      )}
    </>
  );
}

function CommitteeStep({
  form,
  fields,
  answers,
  people,
  errors,
  openOptional,
  setOpenOptional,
  onChange,
}: {
  form?: DefenseForm;
  fields: DefenseFormField[];
  answers: DefenseAnswers;
  people: AdvisingPeople;
  errors: Record<string, string>;
  openOptional: string[];
  setOpenOptional: (fn: (prev: string[]) => string[]) => void;
  onChange: (key: string, value: DefenseAnswers[string]) => void;
}) {
  const placed = (except: string) => fields.filter((f) => f.key !== except).map((f) => answers[f.key]).filter(isMember);
  // Fora da busca: quem já está em outra vaga, o coorientador, e o orientador (se já está na banca ou a vaga é de suplente).
  const isTaken = (field: DefenseFormField) => (option: MemberOption) => {
    const others = placed(field.key);
    if (isCoAdvisor(option, answers, people.coAdvisors)) return true;
    if (isOneOf(option, people.advisors) && (field.substitute || others.some((m) => isOneOf(m, people.advisors)))) return true;
    const marks = identities(option);
    return others.some((m) => identities(m).some((i) => marks.includes(i)));
  };
  const hasValue = (f: DefenseFormField) => isMember(answers[f.key]) && !!(answers[f.key] as MemberValue).name;

  // A regra pede mais indicados do que as vagas obrigatórias somam: as que faltam já vêm abertas.
  const requiredSlots = fields.filter((f) => f.required).length;
  const extraSlots = form ? Math.max(0, form.composition.min_nominees + 1 - requiredSlots) : 0;
  const count = form ? compositionCount(form, answers, people.advisors) : null;

  const renderGroup = (title: string, hint: string | null, group: DefenseFormField[], auto: number, status: [string, boolean][]) => {
    const required = group.filter((f) => f.required);
    // Vagas opcionais ficam escondidas até o usuário pedir (ou já terem valor).
    const optional = group.filter((f) => !f.required);
    const shownOptional = optional.filter((f, i) => i < auto || openOptional.includes(f.key) || hasValue(f));
    const nextOptional = optional.find((f) => !shownOptional.includes(f));
    if (!group.length) return null;

    return (
      <section className="space-y-2" aria-label={title}>
        <div className="flex flex-wrap items-baseline gap-x-3">
          <h3 className="text-sm font-semibold">{title}</h3>
          {hint && <span className="text-xs text-muted-foreground">{hint}</span>}
          <span className="ml-auto flex gap-3 text-xs">
            {status.map(([label, ok]) => (
              <span key={label} className={cn("flex items-center gap-1", ok ? "text-emerald-700 dark:text-emerald-400" : "text-muted-foreground")}>
                {ok && <Check className="h-3 w-3" aria-hidden />}
                {label}
              </span>
            ))}
          </span>
        </div>
        <div className="space-y-2">
          {[...required, ...shownOptional].map((field) => {
            const optionalOpen = !field.required && optional.indexOf(field) >= auto;
            return (
              <MemberSlot
                key={field.key}
                field={field}
                value={isMember(answers[field.key]) ? (answers[field.key] as MemberValue) : null}
                onChange={(v) => onChange(field.key, v)}
                error={errors[field.key]}
                isTaken={isTaken(field)}
                isAdvisor={isMember(answers[field.key]) && isOneOf(answers[field.key] as MemberValue, people.advisors)}
                onRemove={
                  optionalOpen
                    ? () => {
                        onChange(field.key, null);
                        setOpenOptional((prev) => prev.filter((k) => k !== field.key));
                      }
                    : undefined
                }
              />
            );
          })}
        </div>
        {nextOptional && (
          <Button type="button" variant="ghost" size="sm" className="ml-[5.25rem] gap-1 text-muted-foreground" onClick={() => setOpenOptional((prev) => [...prev, nextOptional.key])}>
            <Plus className="h-4 w-4" /> {nextOptional.substitute ? "Suplente" : "Titular"}
          </Button>
        )}
      </section>
    );
  };

  const c = form?.composition;
  const emptyRequired = fields.some((f) => errors[f.key] && !hasValue(f));
  return (
    <div className="max-w-3xl space-y-6">
      {(emptyRequired || errors.committee) && (
        <p role="alert" className="text-sm font-medium text-destructive">
          {emptyRequired ? "Preencha as vagas em vermelho." : errors.committee}
        </p>
      )}
      {renderGroup(
        "Titulares",
        "em ordem de preferência",
        fields.filter((f) => !f.substitute),
        extraSlots,
        c && count && c.externos > 0 ? [[`Externos: ${count.externos} de ${c.externos}`, count.externos >= c.externos]] : [],
      )}
      {renderGroup("Suplentes", null, fields.filter((f) => f.substitute), 0, [])}
    </div>
  );
}

function ScheduleStep({
  fields,
  answers,
  errors,
  onChange,
}: {
  fields: DefenseFormField[];
  answers: DefenseAnswers;
  errors: Record<string, string>;
  onChange: (key: string, value: string) => void;
}) {
  const date = answers.date as string | undefined;
  const shortNotice = isShortNotice(date);
  const hint = (() => {
    if (!date || shortNotice) return null;
    const [y, m, d] = date.split("-").map(Number);
    const days = daysFromToday(date);
    if (days < 0) return null; // data passada: o erro aparece ao avançar
    return `${new Date(y, m - 1, d).toLocaleDateString("pt-BR", { weekday: "long" })} · ${daysLabel(days)}`;
  })();

  return (
    <div className="space-y-4 sm:max-w-md">
      <div className="grid gap-4 sm:grid-cols-2">
        {fields.map((field) => (
          <div key={field.key} className="space-y-2">
            <Label htmlFor={`field-${field.key}`}>
              {field.label}
              {field.required && " *"}
            </Label>
            <Input
              id={`field-${field.key}`}
              name={field.key}
              type={field.type}
              value={(answers[field.key] as string) ?? ""}
              onChange={(e) => onChange(field.key, e.target.value)}
            />
            {field.type === "date" && hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            {field.hint && field.type !== "date" && <p className="text-xs text-muted-foreground">{field.hint}</p>}
            {errors[field.key] && <p className="text-xs font-medium text-destructive">{errors[field.key]}</p>}
          </div>
        ))}
      </div>
      <ShortNoticeWarning date={date} />
    </div>
  );
}
