import { Button } from "@/components/ui/button";
import { Tabs, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { ErrorNotice } from "@/features/defense-requests/components/ErrorNotice";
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
import { DefensePersona, DefenseRequest, defenseRole, listPending } from "@/features/defense-requests/types";
import useAuth from "@/hooks/auth";
import { ChevronLeft, ClipboardCheck, Plus } from "lucide-react";
import { useState } from "react";
import { Link } from "react-router";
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

  // Lista por padrão; "Nova banca" troca a tela pelo wizard. nonce: "Descartar" remonta o wizard limpo.
  const [wizard, setWizard] = useState<{ reviewing: DefenseRequest | null; nonce: number } | null>(null);
  const [viewing, setViewing] = useState<DefenseRequest | null>(null);
  const [listTab, setListTab] = useState<"active" | "archived">("active");
  const archived = useArchivedDefenseRequests("portal", listTab === "archived");
  const [, setDraftTick] = useState(0);
  const openWizard = (reviewing: DefenseRequest | null) => setWizard({ reviewing, nonce: 0 });
  const closeWizard = () => {
    setWizard(null);
    setListTab("active");
  };

  // A edição abre com o registro completo (a lista não traz CPF/Passaporte).
  const openEdit = useOpenForEditing("portal", (request) => openWizard(request));
  // Rascunho abre para continuar; o resto abre os detalhes.
  const view = (request: DefenseRequest) => {
    if (request.status === "draft" && request.can_update) {
      openEdit.mutate(request.id);
      return;
    }
    setWizard(null);
    setViewing(request);
  };

  const pending = requests.filter((r) => r.can_review && r.status === "awaiting_advisor");
  const selfMissing = persona === "student" && self.isSuccess && (self.data?.length ?? 0) === 0;
  const ready = !!forms.data && (persona === "advisor" || !!self.data?.length);
  // Abertura que ficou pela metade (ex.: a sessão expirou): oferece continuar.
  const newDraft = !wizard && !isCoordination && me.id ? loadDraft(me.id, null) : null;

  const list = (
    <section className="space-y-3">
      <Tabs value={listTab} onValueChange={(v) => setListTab(v as "active" | "archived")}>
        <div className="flex flex-wrap items-center gap-3">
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
          onView={view}
          emptyMessage="Nenhuma banca ainda."
          isError={isError}
          onRetry={() => refetch()}
        />
      ) : (
        <DefenseRequestsTable
          requests={archived.requests}
          isLoading={archived.isLoading}
          onView={view}
          emptyMessage="Nenhuma banca arquivada."
          isError={archived.isError}
          onRetry={() => archived.refetch()}
        />
      )}
    </section>
  );

  const title = wizard?.reviewing
    ? wizard.reviewing.status === "draft"
      ? "Rascunho de banca"
      : wizard.reviewing.can_review
        ? "Revisar banca"
        : "Editar banca"
    : "Nova banca";

  return (
    <div className="space-y-6">
      {wizard && forms.data ? (
        <>
          <header className="space-y-1">
            <button type="button" className="flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground" onClick={closeWizard}>
              <ChevronLeft className="h-4 w-4" /> Bancas
            </button>
            <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">{title}</h1>
          </header>
          <section className="rounded-lg border p-4 sm:p-6">
            <DefenseRequestWizard
              key={`${wizard.reviewing?.id ?? "new"}:${wizard.reviewing?.version ?? 0}:${wizard.nonce}`}
              forms={forms.data}
              persona={wizard.reviewing?.my_role ?? persona}
              me={me}
              // A consulta divide o cache com o seletor do orientador: para ele, self.data são os orientandos.
              self={persona === "student" ? (self.data?.[0] ?? null) : null}
              reviewing={wizard.reviewing}
              isSubmitting={save.isPending}
              onCancel={closeWizard}
              existing={requests}
              onViewExisting={view}
              onReload={(id) => openEdit.mutate(id)}
              onStale={(message) => {
                closeWizard();
                refresh();
                toast.error(message);
              }}
              onDiscardDraft={() => {
                clearDraft(me.id, wizard.reviewing?.id);
                setWizard({ ...wizard, nonce: wizard.nonce + 1 });
              }}
              onSave={async (input, id) => {
                const saved = await save.mutateAsync({ id, ...input });
                if (input.intent !== "draft") {
                  closeWizard();
                  // A lista não recebeu: o motivo e o "enviar de novo" ficam nos detalhes.
                  if (input.intent === "send" && listPending(saved)) setViewing(saved);
                }
                return saved;
              }}
            />
          </section>
        </>
      ) : (
        <>
          <header className="flex flex-wrap items-center justify-between gap-3">
            <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">Bancas</h1>
            {!isCoordination && (
              <Button onClick={() => openWizard(null)} disabled={!ready}>
                <Plus className="h-4 w-4" /> Nova banca
              </Button>
            )}
          </header>

          {isCoordination && (
            <p className="text-sm">
              A coordenação usa{" "}
              <Link to="/admin/defense-requests" className="font-medium text-primary hover:underline">
                Solicitações de Banca
              </Link>
              .
            </p>
          )}

          {newDraft && (
            <ErrorNotice
              tone="warning"
              title={`Você deixou uma banca pela metade às ${draftTime(newDraft)}.`}
              actions={
                <>
                  <Button size="sm" onClick={() => openWizard(null)} disabled={!ready}>
                    Continuar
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
          )}

          {persona === "advisor" && pending.length > 0 && (
            <section className="space-y-2 rounded-lg border border-amber-500/40 bg-amber-500/5 p-4" aria-label="Aguardando sua revisão">
              <h2 className="flex items-center gap-2 text-sm font-semibold">
                <ClipboardCheck className="h-4 w-4 text-amber-600" /> Aguardando sua revisão ({pending.length})
              </h2>
              <ul className="divide-y">
                {pending.map((r) => (
                  <li key={r.id} className="flex flex-wrap items-center justify-between gap-3 py-2">
                    <p className="text-sm">
                      <span className="font-medium">{r.answers.student_name as string}</span>
                      <span className="text-muted-foreground"> · {r.type_label}</span>
                    </p>
                    <Button size="sm" onClick={() => openEdit.mutate(r.id)} disabled={openEdit.isPending}>
                      {openEdit.isPending && openEdit.variables === r.id ? "Abrindo…" : "Revisar"}
                    </Button>
                  </li>
                ))}
              </ul>
            </section>
          )}

          {(forms.isError || (persona === "student" && self.isError)) && (
            <ErrorNotice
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
            />
          )}
          {selfMissing && <ErrorNotice title="Seu cadastro de discente não foi encontrado. Fale com a secretaria do PGCOMP." />}

          {list}
        </>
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
