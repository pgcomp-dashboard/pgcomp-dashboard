import { Button } from "@/components/ui/button";
import { Tabs, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { DefenseRequestDetailsDialog } from "@/features/defense-requests/components/DefenseRequestDetailsDialog";
import { DefenseRequestWizard } from "@/features/defense-requests/components/DefenseRequestWizard";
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
import { DefenseRequest, listPending } from "@/features/defense-requests/types";
import useAuth from "@/hooks/auth";
import { FileDown, Plus } from "lucide-react";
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
  const [wizard, setWizard] = useState<{ editing: DefenseRequest | null; nonce: number } | null>(null);
  const openWizard = (editing: DefenseRequest | null) => setWizard((w) => ({ editing, nonce: (w?.nonce ?? 0) + 1 }));
  const openEdit = useOpenForEditing("admin", (request) => openWizard(request));
  const view = (request: DefenseRequest) => {
    setWizard(null);
    if (request.status === "draft") openEdit.mutate(request.id);
    else setViewing(request);
  };
  const newDraft = !wizard && me.id ? loadDraft(me.id, null) : null;
  const [, setTick] = useState(0);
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
        </div>
        <div className="flex flex-wrap gap-2">
        <Button variant="outline" onClick={exportAgenda} disabled={exporting || agenda.length === 0}>
          <FileDown className="h-4 w-4" /> {exporting ? "Gerando PDF…" : `Exportar pauta (${agenda.length})`}
        </Button>
        {!wizard && (
          <Button disabled={!forms.data} onClick={() => openWizard(null)}>
            <Plus className="h-4 w-4" /> Nova banca
          </Button>
        )}
        </div>
      </header>
      {newDraft && (
        <ErrorNotice
          tone="warning"
          title={`Você deixou uma banca pela metade às ${draftTime(newDraft)}.`}
          actions={
            <>
              <Button size="sm" onClick={() => openWizard(null)} disabled={!forms.data}>
                Continuar
              </Button>
              <Button
                size="sm"
                variant="outline"
                onClick={() => {
                  clearDraft(me.id, null);
                  setTick((t) => t + 1);
                }}
              >
                Descartar
              </Button>
            </>
          }
        />
      )}
      {wizard && forms.data && (
        <section className="rounded-lg border p-4 sm:p-6" aria-label={wizard.editing ? "Editar solicitação" : "Nova solicitação"}>
          <DefenseRequestWizard
            key={wizard.nonce}
            forms={forms.data}
            persona={wizard.editing?.my_role ?? "admin"}
            me={me}
            reviewing={wizard.editing}
            isSubmitting={save.isPending}
            onCancel={() => setWizard(null)}
            existing={active.requests}
            onViewExisting={view}
            onReload={(id) => openEdit.mutate(id)}
            onStale={(message) => {
              setWizard(null);
              active.refetch();
              toast.error(message);
            }}
            onDiscardDraft={() => {
              clearDraft(me.id, wizard.editing?.id);
              setWizard({ ...wizard, nonce: wizard.nonce + 1 });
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
      {!wizard && (
        <>
      <Tabs value={tab} onValueChange={(v) => setTab(v as "active" | "archived")}>
        <TabsList>
          <TabsTrigger value="active">Ativas</TabsTrigger>
          <TabsTrigger value="archived">Arquivadas</TabsTrigger>
        </TabsList>
      </Tabs>
      <DefenseRequestsTable
        requests={list.requests}
        isLoading={list.isLoading}
        onView={view}
        showSubmitter
        emptyMessage={tab === "active" ? "Nenhuma solicitação ainda." : "Nenhuma solicitação arquivada."}
        isError={list.isError}
        onRetry={() => list.refetch()}
      />
        </>
      )}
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
