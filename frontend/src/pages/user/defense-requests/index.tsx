import { Button } from "@/components/ui/button";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { ErrorNotice } from "@/features/defense-requests/components/ErrorNotice";
import { DefenseTypeCards } from "@/features/defense-requests/components/DefenseTypeCards";
import { DefenseRequestDetailsDialog } from "@/features/defense-requests/components/DefenseRequestDetailsDialog";
import { DefenseRequestWizard } from "@/features/defense-requests/components/DefenseRequestWizard";
import { DefenseRequestsTable } from "@/features/defense-requests/components/DefenseRequestsTable";
import {
  useArchivedDefenseRequests,
  useDefenseRequestForms,
  useMyDefenseRequests,
  useOpenForEditing,
  useSaveDefenseRequest,
  useStudentLookup,
} from "@/features/defense-requests/hooks/useDefenseRequests";
import { clearDraft, draftTime, loadDraft } from "@/features/defense-requests/draft";
import { DefenseForm, DefensePersona, DefenseRequest, defenseRole, formatDateTime, listPending } from "@/features/defense-requests/types";
import useAuth from "@/hooks/auth";
import { ClipboardCheck, Plus, X } from "lucide-react";
import { useState } from "react";
import { Link, useSearchParams } from "react-router";
import { toast } from "sonner";

/**
 * Solicitação de banca.
 * - Discente: preenche para si e envia ao orientador.
 * - Orientador: revisa e envia para a lista, ou abre direto para um orientando.
 * Os dois salvam rascunho no servidor e editam também depois do envio.
 */
export default function DefenseRequestsPage() {
  const auth = useAuth();
  // A coordenação cadastra e edita pelo /admin.
  const role = defenseRole(auth?.user?.type);
  const isCoordination = role === "coordination";
  const persona: DefensePersona = role === "student" ? "student" : "advisor";
  const me = { id: auth?.user?.id ?? 0, name: auth?.user?.name ?? "" };

  const forms = useDefenseRequestForms();
  const { requests, isLoading, isError, refetch, refresh } = useMyDefenseRequests();
  const save = useSaveDefenseRequest("portal");
  // O discente recebe só a si mesmo, com curso e orientador do cadastro.
  const self = useStudentLookup("", persona === "student");

  // nonce: "Descartar e recomeçar" remonta o wizard limpo.
  const [wizard, setWizard] = useState<{
    reviewing: DefenseRequest | null;
    nonce: number;
    initial: Pick<DefenseForm, "level" | "stage"> | null;
  } | null>(null);
  const [viewing, setViewing] = useState<DefenseRequest | null>(null);
  // Na URL, para recarregar e voltar do login na mesma aba. Com o wizard aberto, trocar de aba só o esconde.
  const [params, setParams] = useSearchParams();
  const tab: "new" | "track" = params.get("aba") === "acompanhar" ? "track" : "new";
  const setTab = (next: "new" | "track") => setParams(next === "track" ? { aba: "acompanhar" } : {}, { replace: true });
  const [listTab, setListTab] = useState<"active" | "archived">("active");
  const archived = useArchivedDefenseRequests("portal", listTab === "archived");
  const showInList = () => {
    setListTab("active");
    setTab("track");
  };
  const [, setDraftTick] = useState(0);
  // Os 4 tipos só aparecem quando a pessoa pede uma nova solicitação.
  const [choosing, setChoosing] = useState(false);
  const openWizard = (reviewing: DefenseRequest | null, initial: Pick<DefenseForm, "level" | "stage"> | null = null) =>
  {
    setChoosing(false);
    setWizard({ reviewing, nonce: 0, initial });
    setTab("new");
  };

  // A edição abre com o registro completo (a lista não traz CPF/Passaporte).
  const openEdit = useOpenForEditing("portal", (request) => openWizard(request));
  const view = (request: DefenseRequest) => {
    setWizard(null);
    setChoosing(false);
    if (request.status === "draft" && request.can_update) {
      openEdit.mutate(request.id);
      return;
    }
    showInList();
    setViewing(request);
  };

  const pending = requests.filter((r) => r.can_review && r.status === "awaiting_advisor");
  const drafts = requests.filter((r) => r.status === "draft" && r.can_update);
  const selfMissing = persona === "student" && self.isSuccess && (self.data?.length ?? 0) === 0;
  const ready = !!forms.data && (persona === "advisor" || !!self.data?.length);
  // Abertura que ficou pela metade (ex.: a sessão expirou): oferece continuar.
  const newDraft = !wizard && !isCoordination && me.id ? loadDraft(me.id, null) : null;

  const list = (
    <section className="space-y-3">
      <Tabs value={listTab} onValueChange={(v) => setListTab(v as "active" | "archived")}>
        <div className="flex flex-wrap items-center justify-between gap-3">
          <h2 className="text-lg font-semibold">{persona === "student" ? "Minhas solicitações" : "Solicitações minhas e dos meus orientandos"}</h2>
          <TabsList className="h-auto">
            <TabsTrigger value="active">Ativas</TabsTrigger>
            <TabsTrigger value="archived">Arquivadas</TabsTrigger>
          </TabsList>
        </div>
      </Tabs>
      {listTab === "active" ? (
        <DefenseRequestsTable
          requests={requests}
          isLoading={isLoading}
          onView={setViewing}
          emptyMessage="Nenhuma solicitação ainda."
          isError={isError}
          onRetry={() => refetch()}
        />
      ) : (
        <DefenseRequestsTable
          requests={archived.requests}
          isLoading={archived.isLoading}
          onView={setViewing}
          emptyMessage="Nenhuma solicitação arquivada."
          isError={archived.isError}
          onRetry={() => archived.refetch()}
        />
      )}
    </section>
  );

  return (
    <div className="space-y-8">
      <header>
        <h1 className="text-2xl sm:text-3xl font-bold tracking-tight">Bancas</h1>
        <p className="text-muted-foreground">
          {persona === "student"
            ? "Preencha a solicitação da sua qualificação ou defesa e envie ao orientador, que revisa, confirma e envia para a lista."
            : "Revise as solicitações dos seus orientandos ou abra uma nova. Depois de enviada, a coordenação leva à reunião colegiada."}
        </p>
      </header>

      {persona === "advisor" && pending.length > 0 && (!wizard || tab === "track") && (
        <section className="space-y-3 rounded-lg border border-amber-500/40 bg-amber-500/5 p-4" aria-label="Aguardando sua revisão">
          <h2 className="flex items-center gap-2 font-semibold">
            <ClipboardCheck className="h-5 w-5 text-amber-600" /> Aguardando sua revisão ({pending.length})
          </h2>
          <ul className="divide-y">
            {pending.map((r) => (
              <li key={r.id} className="flex flex-wrap items-center justify-between gap-3 py-2">
                <div className="text-sm">
                  <p className="font-medium">
                    {r.type_label} · {r.answers.student_name as string}
                  </p>
                  <p className="text-muted-foreground">{(r.answers.title as string) || "Sem título"}</p>
                </div>
                <Button size="sm" onClick={() => openEdit.mutate(r.id)} disabled={openEdit.isPending}>
                  {openEdit.isPending && openEdit.variables === r.id ? "Abrindo…" : "Revisar e enviar"}
                </Button>
              </li>
            ))}
          </ul>
        </section>
      )}

      {isCoordination ? (
        <>
          <section className="rounded-lg border p-4 text-sm sm:p-6">
            A coordenação cadastra, edita e acompanha todas as solicitações em{" "}
            <Link to="/admin/defense-requests" className="font-medium text-primary hover:underline">
              Solicitações de Banca
            </Link>
            .
          </section>
          {list}
        </>
      ) : (
        <Tabs value={tab} onValueChange={(v) => setTab(v as "new" | "track")} className="gap-4">
          <TabsList className="h-auto">
            <TabsTrigger value="new" className="px-3">
              {wizard?.reviewing ? (wizard.reviewing.status === "draft" ? "Rascunho" : wizard.reviewing.can_review ? "Revisão" : "Edição") : "Nova solicitação"}
            </TabsTrigger>
            <TabsTrigger value="track" className="px-3">
              Acompanhar{requests.length > 0 && ` (${requests.length})`}
            </TabsTrigger>
          </TabsList>
          {/* forceMount: ver a lista no meio do preenchimento não desmonta o wizard. */}
          <TabsContent value="new" forceMount className="data-[state=inactive]:hidden">
            <section className="rounded-lg border p-4 sm:p-6">
              {wizard && forms.data ? (
                <DefenseRequestWizard
                  key={`${wizard.reviewing?.id ?? "new"}:${wizard.reviewing?.version ?? 0}:${wizard.nonce}`}
                  forms={forms.data}
                  persona={wizard.reviewing?.my_role ?? persona}
                  me={me}
                  // A consulta divide o cache com o seletor do orientador: para ele, self.data são os orientandos.
                  self={persona === "student" ? (self.data?.[0] ?? null) : null}
                  reviewing={wizard.reviewing}
                  initial={wizard.initial}
                  isSubmitting={save.isPending}
                  onCancel={() => setWizard(null)}
                  existing={requests}
                  onViewExisting={view}
                  onReload={(id) => openEdit.mutate(id)}
                  onStale={(message) => {
                    setWizard(null);
                    showInList();
                    refresh();
                    toast.error(message, { description: "A lista foi atualizada com a situação atual." });
                  }}
                  onDiscardDraft={() => {
                    clearDraft(me.id, wizard.reviewing?.id);
                    // Recomeçar uma abertura é escolher o tipo de novo.
                    if (!wizard.reviewing && !wizard.initial) {
                      setWizard(null);
                      setChoosing(true);
                    } else setWizard({ ...wizard, nonce: wizard.nonce + 1 });
                  }}
                  onSave={async (input, id) => {
                    const saved = await save.mutateAsync({ id, ...input });
                    if (input.intent !== "draft") {
                      setWizard(null);
                      showInList();
                      // A lista não recebeu: o motivo e o "enviar de novo" ficam nos detalhes.
                      if (input.intent === "send" && listPending(saved)) setViewing(saved);
                    }
                    return saved;
                  }}
                />
              ) : newDraft ? (
                <ErrorNotice
                  tone="warning"
                  title={`Você tem um preenchimento não salvo neste navegador (às ${draftTime(newDraft)}).`}
                  actions={
                    <>
                      <Button size="sm" onClick={() => openWizard(null)} disabled={!ready}>
                        Continuar preenchendo
                      </Button>
                      <Button
                        size="sm"
                        variant="outline"
                        onClick={() => {
                          clearDraft(me.id, null);
                          setDraftTick((t) => t + 1);
                        }}
                      >
                        Descartar
                      </Button>
                    </>
                  }
                />
              ) : (
                <div className="space-y-4">
                  {drafts.length > 0 && !choosing && (
                    <section aria-label="Rascunhos salvos" className="space-y-2 rounded-lg border border-sky-500/40 bg-sky-500/5 p-4">
                      <h2 className="font-semibold">Rascunhos salvos ({drafts.length})</h2>
                      <ul className="divide-y">
                        {drafts.map((r) => (
                          <li key={r.id} className="flex flex-wrap items-center justify-between gap-3 py-2 text-sm">
                            <div>
                              <p className="font-medium">
                                {r.type_label} · {r.answers.student_name as string}
                              </p>
                              <p className="text-muted-foreground">
                                {(r.answers.title as string) || "Sem título"} · salvo em {formatDateTime(r.updated_at)}
                                {r.updated_by && ` por ${r.updated_by.name}`}
                              </p>
                            </div>
                            <Button size="sm" onClick={() => openEdit.mutate(r.id)} disabled={openEdit.isPending || !ready}>
                              Continuar preenchendo
                            </Button>
                          </li>
                        ))}
                      </ul>
                    </section>
                  )}
                  <div className="flex flex-col items-start gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                      <h2 className="font-semibold">Nova solicitação</h2>
                      <p className="text-sm text-muted-foreground">
                        {choosing
                          ? "Escolha o tipo de banca."
                          : "Cinco etapas curtas. Discente, orientação e membros do PGCOMP já vêm do cadastro."}
                      </p>
                    </div>
                    <Button
                      variant={choosing ? "outline" : "default"}
                      aria-expanded={choosing}
                      aria-controls="defense-type-cards"
                      onClick={() => setChoosing((open) => !open)}
                      disabled={!ready}
                    >
                      {choosing ? (
                        <>
                          <X className="h-4 w-4" /> Fechar
                        </>
                      ) : (
                        <>
                          <Plus className="h-4 w-4" /> Nova solicitação de banca
                        </>
                      )}
                    </Button>
                  </div>
                  {choosing && forms.data && (
                    <DefenseTypeCards
                      forms={forms.data}
                      studentLevel={persona === "student" ? self.data?.[0]?.level : null}
                      inProgress={
                        persona === "student" && self.data?.[0]
                          ? (form) => requests.find((r) => r.type === form.type && r.student_user_id === self.data![0].id)
                          : undefined
                      }
                      disabled={!ready}
                      onOpen={(form) => openWizard(null, { level: form.level, stage: form.stage })}
                      onView={view}
                    />
                  )}
                </div>
              )}
              {(forms.isError || (persona === "student" && self.isError)) && (
                <ErrorNotice
                  className="mt-4"
                  title={forms.isError ? "Não foi possível carregar os formulários." : "Não foi possível carregar o seu cadastro."}
                  actions={
                    <Button
                      size="sm"
                      variant="outline"
                      onClick={() => {
                        if (forms.isError) forms.refetch();
                        if (self.isError) self.refetch();
                      }}
                    >
                      Tentar de novo
                    </Button>
                  }
                >
                  <p className="text-muted-foreground">Sem isso não dá para abrir a solicitação. Verifique sua conexão.</p>
                </ErrorNotice>
              )}
              {selfMissing && (
                <ErrorNotice className="mt-4" title="Seu cadastro de discente não foi encontrado.">
                  <p className="text-muted-foreground">Peça à secretaria do PGCOMP para conferir o seu cadastro (curso e orientador) antes de abrir a solicitação.</p>
                </ErrorNotice>
              )}
            </section>
          </TabsContent>
          <TabsContent value="track">{list}</TabsContent>
        </Tabs>
      )}

      <DefenseRequestDetailsDialog
        // Da lista, para acompanhar o que mudar com o diálogo aberto (e-mail à lista, por exemplo).
        request={viewing && ([...requests, ...archived.requests].find((r) => r.id === viewing.id) ?? viewing)}
        forms={forms.data ?? []}
        onOpenChange={(open) => !open && setViewing(null)}
        onEdit={(r) => {
          setViewing(null);
          openEdit.mutate(r.id);
        }}
      />
    </div>
  );
}
