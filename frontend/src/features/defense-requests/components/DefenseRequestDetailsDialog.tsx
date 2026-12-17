import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  focusDialog,
} from '@/components/ui/dialog';
import { BoardHeader, BoardSections } from './BoardProfile';
import { AnswersSummary } from '@/features/defense-requests/components/AnswersSummary';
import {
  useDefenseRequestActions,
  useDefenseRequestForEditing,
} from '@/features/defense-requests/hooks/useDefenseRequests';
import { DefenseRequestPdf } from '@/features/defense-requests/pdf/DefenseRequestPdf';
import {
  downloadPdf,
  pdfFilename,
} from '@/features/defense-requests/pdf/render';
import { ErrorNotice } from '@/features/defense-requests/components/ErrorNotice';
import {
  DefenseForm,
  DefenseRequest,
  formatDate,
  formatDateTime,
  listPending,
  ROLE_LABEL,
  STATUS_LABEL,
} from '@/features/defense-requests/types';
import { DefenseScope } from '@/services/modules/defense-request.service';
import {
  Archive,
  ArchiveRestore,
  FileDown,
  Mail,
  Pencil,
  Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

interface DefenseRequestDetailsDialogProps {
  inline?: boolean;
  request: DefenseRequest | null;
  forms: DefenseForm[];
  onOpenChange: (open: boolean) => void;
  /** Rotas usadas pelas ações (portal ou admin). */
  scope?: DefenseScope;
  /** Abre o wizard para editar (can_update). */
  onEdit: (request: DefenseRequest) => void;
}

/** Respostas de uma solicitação, com PDF e as ações que a pessoa pode fazer (can_* da API). */
export function DefenseRequestDetailsDialog({
  request,
  forms,
  onOpenChange,
  onEdit,
  inline = false,
  scope = 'portal',
}: DefenseRequestDetailsDialogProps) {
  const schema = request
    ? forms.find((f) => f.type === request.type)
    : undefined;
  const { archive, restore, destroy, notifyList } =
    useDefenseRequestActions(scope);
  // A coordenação vê CPF/Passaporte aqui; a lista e o PDF não trazem.
  const full = useDefenseRequestForEditing(
    'admin',
    request?.id,
    scope === 'admin',
  );
  const [ confirmDelete, setConfirmDelete ] = useState(false);
  const [ exporting, setExporting ] = useState(false);
  const busy =
    archive.isPending ||
    restore.isPending ||
    destroy.isPending ||
    notifyList.isPending;
  const close = () => onOpenChange(false);

  const exportPdf = async () => {
    if (!request || !schema) return;
    setExporting(true);
    try {
      await downloadPdf(
        <DefenseRequestPdf request={request} form={schema} />,
        pdfFilename(
          request.type_label,
          String(request.answers.student_name ?? ''),
        ),
      );
    } catch (error) {
      console.error(error);
      toast.error('Não foi possível gerar o PDF.', {
        description:
          'Tente de novo. Se continuar, avise a secretaria do PGCOMP.',
      });
    } finally {
      setExporting(false);
    }
  };

  const Header = inline ? 'header' : DialogHeader;
  const Title = inline ? 'h2' : DialogTitle;
  const Description = inline ? 'p' : DialogDescription;
  const Footer = inline ? 'footer' : DialogFooter;
  const answers =
    full.data?.id === request?.id && full.data
      ? full.data.answers
      : request?.answers;
  const contents = (
    <>
      {inline && request && answers ? (
        <BoardHeader
          title={String(answers.title || '')}
          kind={request.type_label}
          status={
            <>
              <Badge variant="outline">{STATUS_LABEL[request.status]}</Badge>
              {request.archived_at && (
                <Badge variant="outline">Arquivada</Badge>
              )}
            </>
          }
          student={String(answers.student_name || '')}
          advisor={String(answers.advisor || '')}
          coAdvisor={String(answers.co_advisor || '')}
          date={answers.date ? formatDate(String(answers.date)) : undefined}
          time={String(answers.time || '')}
          note={[
            request.submitted_by && 'Aberta por ' + request.submitted_by.name,
            request.archived_at &&
              'Arquivada em ' +
                formatDate(request.archived_at.slice(0, 10)) +
                (request.archived_by ? ' por ' + request.archived_by.name : ''),
          ]
            .filter(Boolean)
            .join(' · ')}
        />
      ) : (
        <Header className="text-left">
          <Title className="flex flex-wrap items-center gap-2 pr-8">
            {request?.type_label}
            {request && (
              <Badge variant="outline">{STATUS_LABEL[request.status]}</Badge>
            )}
            {request?.archived_at && (
              <Badge
                variant="outline"
                className="border-muted-foreground/40 text-muted-foreground"
              >
                Arquivada
              </Badge>
            )}
          </Title>
          <Description>
            {schema?.title}
            {request?.submitted_by
              ? ` · aberta por ${request.submitted_by.name}`
              : ''}
            {request?.archived_at
              ? ` · arquivada em ${formatDate(request.archived_at.slice(0, 10))}${request.archived_by ? ` por ${request.archived_by.name}` : ''}`
              : ''}
          </Description>
        </Header>
      )}
      {request?.date_evidence && (
        <section className="rounded-md border p-4 text-sm">
          <strong>
            {request.answers.date
              ? 'Datas registradas nas fontes'
              : 'Data pendente de confirmação'}
          </strong>
          <p>
            Formulário · {formatDate(request.date_evidence.form)}. Portal ·{' '}
            {formatDate(request.date_evidence.portal)}.
          </p>
          {scope === 'admin' && (
            <a
              className="underline"
              href={
                '/admin/defense-requests/' +
                request.date_evidence.kind +
                '/' +
                encodeURIComponent(request.date_evidence.stamp)
              }
            >
              Conferir resposta original
            </a>
          )}
        </section>
      )}
      {request && !request.answers.date && !request.date_evidence && <p className="text-sm">Data pendente de confirmação.</p>}
      {request?.submitted_at && (
        <ListNotice
          request={request}
          busy={busy}
          onSend={() => notifyList.mutate(request.id)}
        />
      )}
      {request && request.edits.length > 0 && (
        <section
          aria-label="Alterações depois do envio"
          className="space-y-1 rounded-lg border border-amber-500/50 bg-amber-500/5 p-4 text-sm"
        >
          <p className="font-medium">Alterada depois do envio</p>
          <ul className="space-y-1">
            {[ ...request.edits ].reverse().map((edit, i) => (
              <li key={i}>
                {formatDateTime(edit.at)} · {edit.name} ({ROLE_LABEL[edit.role]}
                ): {edit.fields.join(', ')}
              </li>
            ))}
          </ul>
          {request.edits.some((e) => e.role === 'student') && (
            <p className="text-muted-foreground">
              O discente não altera as confirmações: elas continuam como o
              orientador (ou a coordenação) as marcou.
            </p>
          )}
        </section>
      )}
      {inline && schema && request && answers && (
        <BoardSections form={schema} request={request} answers={answers} />
      )}
      {!inline && schema && request && (
        <AnswersSummary
          labels={request.confirmation_labels}
          sent={!!request.submitted_at}
          form={schema}
          answers={
            (full.data?.id === request.id && full.data.answers) ||
            request.answers
          }
          hideEmptyOptional={!inline}
        />
      )}
      {request && (
        <Footer className="flex flex-wrap gap-2 sm:justify-between">
          <Button
            type="button"
            variant="outline"
            onClick={exportPdf}
            disabled={exporting || !schema}
          >
            <FileDown className="h-4 w-4" />{' '}
            {exporting ? 'Gerando PDF…' : 'Baixar PDF'}
          </Button>
          <div className="flex flex-wrap gap-2">
            {request.can_delete && (
              <Button
                type="button"
                variant="ghost"
                className="text-destructive hover:text-destructive"
                onClick={() => setConfirmDelete(true)}
                disabled={busy}
              >
                <Trash2 className="h-4 w-4" /> Apagar de vez
              </Button>
            )}
            {request.can_update && (
              <Button
                type="button"
                disabled={busy}
                onClick={() => onEdit(request)}
              >
                <Pencil className="h-4 w-4" />{' '}
                {request.status === 'draft'
                  ? 'Continuar preenchendo'
                  : request.can_send
                    ? 'Revisar e enviar'
                    : 'Editar'}
              </Button>
            )}
            {request.can_restore && (
              <Button
                type="button"
                variant="outline"
                disabled={busy}
                onClick={() => restore.mutate(request.id, { onSuccess: close })}
              >
                <ArchiveRestore className="h-4 w-4" /> Restaurar
              </Button>
            )}
            {request.can_archive && (
              <Button
                type="button"
                variant="outline"
                disabled={busy}
                onClick={() => archive.mutate(request.id, { onSuccess: close })}
              >
                <Archive className="h-4 w-4" /> Arquivar
              </Button>
            )}
          </div>
        </Footer>
      )}
    </>
  );
  return (
    <>
      {inline ? (
        <section className="space-y-5">{contents}</section>
      ) : (
        <Dialog open={!!request} onOpenChange={onOpenChange}>
          <DialogContent
            className="outline-none sm:max-w-3xl"
            onOpenAutoFocus={focusDialog}
          >
            {contents}
          </DialogContent>
        </Dialog>
      )}
      <AlertDialog open={confirmDelete} onOpenChange={setConfirmDelete}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Apagar esta solicitação de vez?</AlertDialogTitle>
            <AlertDialogDescription>
              Não dá para desfazer. Se quiser só tirar da lista, use Arquivar: a
              solicitação fica em Arquivadas e pode ser restaurada.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction
              className="bg-destructive text-white hover:bg-destructive/90"
              onClick={() =>
                request && destroy.mutate(request.id, { onSuccess: close })
              }
            >
              Apagar de vez
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  );
}

/** O que aconteceu com o e-mail à lista, com o botão para repetir. */
function ListNotice({
  request,
  busy,
  onSend,
}: {
  request: DefenseRequest;
  busy: boolean;
  onSend: () => void;
}) {
  if (request.list_notification === 'sent') {
    return (
      <p className="text-sm text-muted-foreground">
        E-mail enviado à lista em {formatDateTime(request.list_notified_at)}.
      </p>
    );
  }
  if (!listPending(request)) return null;
  const title = {
    not_configured: 'A lista de e-mail ainda não está configurada.',
    failed: 'O e-mail à lista falhou.',
    sending: 'O envio do e-mail à lista não foi confirmado.',
  }[request.list_notification as 'not_configured' | 'failed' | 'sending'];
  return (
    <ErrorNotice
      tone="warning"
      title={title}
      actions={
        request.can_notify_list && (
          <Button
            type="button"
            size="sm"
            variant="outline"
            disabled={busy}
            onClick={onSend}
          >
            <Mail className="h-4 w-4" /> Enviar e-mail à lista
          </Button>
        )
      }
    >
      <p className="text-muted-foreground">
        A solicitação está gravada e enviada à coordenação; só o e-mail à lista
        não saiu.
        {request.list_notification === 'sending' &&
          ' Confira com a lista antes de repetir.'}
      </p>
    </ErrorNotice>
  );
}
