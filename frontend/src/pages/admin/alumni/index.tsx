import { DeleteConfirmDialog } from '@/components/DeleteConfirmDialog';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { AlumniDashboard } from '@/features/alumni/components/AlumniDashboard';
import { ResponseDialog } from '@/features/alumni/components/ResponseDialog';
import { ResponsesTable } from '@/features/alumni/components/ResponsesTable';
import { useAlumniForm, useAlumniResponses } from '@/features/alumni/hooks/useAlumni';
import { AlumniResponse } from '@/features/alumni/types';
import { alumniService } from '@/services/modules/alumni.service';
import { Download, Link2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

const FORM_PATH = '/egressos';

/** Coordenação: indicadores e respostas do formulário de egressos (quem responde entra no portal; /egressos leva ao formulário). */
export default function AlumniAdminPage() {
  const { responses, isLoading, remove } = useAlumniResponses();
  const { data: schema } = useAlumniForm();
  const [ viewing, setViewing ] = useState<AlumniResponse | null>(null);
  const [ toDelete, setToDelete ] = useState<AlumniResponse | null>(null);

  const formUrl = `${window.location.origin}${FORM_PATH}`;
  const copyLink = async () => {
    try {
      await navigator.clipboard.writeText(formUrl);
      toast.success('Link do formulário copiado.');
    } catch {
      toast.error(`Não foi possível copiar. O link é ${formUrl}`);
    }
  };
  const exportCsv = () => alumniService.exportResponses().catch(() => toast.error('Não foi possível exportar a planilha.'));

  return (
    <div className="space-y-6">
      <header className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl sm:text-3xl font-bold tracking-tight">Egressos</h1>
          <p className="text-muted-foreground">
            Respostas do formulário de acompanhamento de egressos. O egresso responde logado no portal, em{' '}
            <a href={FORM_PATH} target="_blank" rel="noopener noreferrer" className="text-primary underline underline-offset-4">
              {formUrl.replace(/^https?:\/\//, '')}
            </a>
            .
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button variant="outline" className="flex gap-2" onClick={copyLink}>
            <Link2 className="h-4 w-4" />
            Copiar link do formulário
          </Button>
          <Button variant="outline" className="flex gap-2" onClick={exportCsv} disabled={responses.length === 0}>
            <Download className="h-4 w-4" />
            Exportar planilha
          </Button>
        </div>
      </header>

      <Tabs defaultValue="dashboard">
        <TabsList>
          <TabsTrigger value="dashboard">Indicadores</TabsTrigger>
          <TabsTrigger value="responses">Respostas ({responses.length})</TabsTrigger>
        </TabsList>
        <TabsContent value="dashboard" className="pt-4">
          <AlumniDashboard />
        </TabsContent>
        <TabsContent value="responses" className="pt-4">
          <ResponsesTable responses={responses} isLoading={isLoading} onView={setViewing} onDelete={setToDelete} />
        </TabsContent>
      </Tabs>

      <ResponseDialog response={viewing} schema={schema} onOpenChange={(open) => !open && setViewing(null)} />
      <DeleteConfirmDialog
        open={!!toDelete}
        onOpenChange={(open) => !open && setToDelete(null)}
        title="Excluir Resposta"
        itemLabel={toDelete ? `${toDelete.full_name} (${toDelete.ufba_email})` : undefined}
        isDeleting={remove.isPending}
        onConfirm={async () => {
          if (toDelete) await remove.mutateAsync(toDelete.id).catch(() => undefined);
          setToDelete(null);
        }}
      />
    </div>
  );
}
