import { Button } from "@/components/ui/button";
import { Tabs, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { DefenseRequestDetailsDialog } from "@/features/defense-requests/components/DefenseRequestDetailsDialog";
import { DefenseRequestWizard } from "@/features/defense-requests/components/DefenseRequestWizard";
import { DefenseTypeCards } from "@/features/defense-requests/components/DefenseTypeCards";
import { ErrorNotice } from "@/features/defense-requests/components/ErrorNotice";
import { DefenseRequestsTable } from "@/features/defense-requests/components/DefenseRequestsTable";
import {
  useAllDefenseRequests,
  useArchivedDefenseRequests,
  useDefenseRequestForms,
  useOpenForEditing,
  useSaveDefenseRequest,
} from "@/features/defense-requests/hooks/useDefenseRequests";
import { AgendaPdf } from "@/features/defense-requests/pdf/AgendaPdf";
import { downloadPdf, pdfFilename } from "@/features/defense-requests/pdf/render";
import { clearDraft, draftTime, loadDraft } from "@/features/defense-requests/draft";
import { DefenseForm, DefenseRequest, listPending } from "@/features/defense-requests/types";
import useAuth from "@/hooks/auth";
import { FileDown, Plus, X } from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";

/** A coordenação cadastra, edita, envia, arquiva, restaura e apaga solicitações de banca, e exporta a pauta. */
export default function DefenseRequestsAdminPage() {
  const forms = useDefenseRequestForms();
  const [tab, setTab] = useState<"active" | "archived">("active");
  const active = useAllDefenseRequests();
  const archived = useArchivedDefenseRequests("admin", tab === "archived");
  const [viewing, setViewing] = useState<DefenseRequest | null>(null);
  const auth = useAuth();
  const me = { id: auth?.user?.id ?? 0, name: auth?.user?.name ?? "" };
  const save = useSaveDefenseRequest("admin");
  const [choosing, setChoosing] = useState(false);
  const [wizard, setWizard] = useState<{ editing: DefenseRequest | null; nonce: number; initial: Pick<DefenseForm, "level" | "stage"> | null } | null>(null);
  const openWizard = (editing: DefenseRequest | null, initial: Pick<DefenseForm, "level" | "stage"> | null = null) => {
    setChoosing(false);
    setWizard((w) => ({ editing, nonce: (w?.nonce ?? 0) + 1, initial }));
  };
  const openEdit = useOpenForEditing("admin", (request) => openWizard(request));
  const view = (request: DefenseRequest) => {
    setWizard(null);
    if (request.status === "draft") openEdit.mutate(request.id);
    else setViewing(request);
  };
  const newDraft = !wizard && me.id ? loadDraft(me.id, null) : null;
  const [exporting, setExporting] = useState(false);
  const list = tab === "active" ? active : archived;

  // Pauta do colegiado: as enviadas à coordenação que não estão arquivadas.
  const agenda = active.requests.filter((r) => r.status === "submitted");
  const exportAgenda = async () => {
    setExporting(true);
    try {
      await downloadPdf(<AgendaPdf requests={agenda} />, pdfFilename("Pauta - solicitações de banca", new Date().toISOString().slice(0, 10)));
    } catch (error) {
      console.error(error);
      toast.error("Não foi possível gerar o PDF da pauta.", { description: "Tente de novo em instantes." });
    } finally {
      setExporting(false);
    }
  };

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 className="text-2xl sm:text-3xl font-bold tracking-tight">Solicitações de Banca</h1>
          <p className="text-muted-foreground">Todas as solicitações: enviadas, aguardando o orientador e rascunhos.</p>
        </div>
        <div className="flex flex-wrap gap-2">
        <Button variant="outline" onClick={exportAgenda} disabled={exporting || agenda.length === 0}>
          <FileDown className="h-4 w-4" /> {exporting ? "Gerando PDF…" : `Exportar pauta (${agenda.length})`}
        </Button>
        {!wizard && (
          <Button aria-expanded={choosing} aria-controls="defense-type-cards" disabled={!forms.data} onClick={() => setChoosing((open) => !open)}>
            {choosing ? <X className="h-4 w-4" /> : <Plus className="h-4 w-4" />} {choosing ? "Fechar" : "Nova solicitação de banca"}
          </Button>
        )}
        </div>
      </header>
      {newDraft && (
        <ErrorNotice
          tone="warning"
          title={`Você tem um preenchimento não salvo neste navegador (às ${draftTime(newDraft)}).`}
          actions={
            <>
              <Button size="sm" onClick={() => openWizard(null)} disabled={!forms.data}>
                Continuar preenchendo
              </Button>
              <Button
                size="sm"
                variant="outline"
                onClick={() => {
                  clearDraft(me.id, null);
                  setChoosing(true);
                }}
              >
                Descartar
              </Button>
            </>
          }
        />
      )}
      {choosing && !wizard && !newDraft && forms.data && (
        <DefenseTypeCards forms={forms.data} onOpen={(form) => openWizard(null, { level: form.level, stage: form.stage })} onView={view} />
      )}
      {wizard && forms.data && (
        <section className="rounded-lg border p-4 sm:p-6" aria-label={wizard.editing ? "Editar solicitação" : "Nova solicitação"}>
          <DefenseRequestWizard
            key={wizard.nonce}
            forms={forms.data}
            persona={wizard.editing?.my_role ?? "admin"}
            me={me}
            reviewing={wizard.editing}
            initial={wizard.initial}
            isSubmitting={save.isPending}
            onCancel={() => setWizard(null)}
            existing={active.requests}
            onViewExisting={view}
            onReload={(id) => openEdit.mutate(id)}
            onStale={(message) => {
              setWizard(null);
              active.refetch();
              toast.error(message, { description: "A lista foi atualizada com a situação atual." });
            }}
            onDiscardDraft={() => {
              clearDraft(me.id, wizard.editing?.id);
              if (!wizard.editing && !wizard.initial) {
                setWizard(null);
                setChoosing(true);
              } else setWizard({ ...wizard, nonce: wizard.nonce + 1 });
            }}
            onSave={async (input, id) => {
              const saved = await save.mutateAsync({ id, ...input });
              if (input.intent !== "draft") {
                setWizard(null);
                setTab("active");
                if (input.intent === "send" && listPending(saved)) setViewing(saved);
              }
              return saved;
            }}
          />
        </section>
      )}
      <Tabs value={tab} onValueChange={(v) => setTab(v as "active" | "archived")}>
        <TabsList>
          <TabsTrigger value="active">Ativas</TabsTrigger>
          <TabsTrigger value="archived">Arquivadas</TabsTrigger>
        </TabsList>
      </Tabs>
      <DefenseRequestsTable
        requests={list.requests}
        isLoading={list.isLoading}
        onView={setViewing}
        showSubmitter
        emptyMessage={tab === "active" ? "Nenhuma solicitação ainda." : "Nenhuma solicitação arquivada."}
        isError={list.isError}
        onRetry={() => list.refetch()}
      />
      <DefenseRequestDetailsDialog
        request={viewing && ([...active.requests, ...archived.requests].find((r) => r.id === viewing.id) ?? viewing)}
        forms={forms.data ?? []}
        scope="admin"
        onEdit={(r) => {
          setViewing(null);
          openEdit.mutate(r.id);
        }}
        onOpenChange={(open) => !open && setViewing(null)}
      />
    </div>
  );
}
