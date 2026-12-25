import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { AwardWinners } from '@/features/awards/components/AwardWinners';
import { SCOPE_LABEL } from '@/features/awards/types';
import { PublicAward } from '@/services/modules/public.service';
import { ExternalLink } from 'lucide-react';
import { ReactNode, useRef } from 'react';

interface AwardDetailsDialogProps {
  award: PublicAward | null;
  open: boolean;
  onOpenChange: (open: boolean) => void;
}

function Detail({ label, className, children }: { label: string; className?: string; children: ReactNode }) {
  return (
    <div className={className}>
      <dt className="text-xs text-muted-foreground">{label}</dt>
      <dd className="mt-0.5 wrap-anywhere">{children}</dd>
    </div>
  );
}

/** Todos os dados públicos de um prêmio. */
export function AwardDetailsDialog({ award, open, onOpenChange }: AwardDetailsDialogProps) {
  const opener = useRef<Element | null>(null);
  if (!award) return null;

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent
        className="max-h-[90vh] w-[calc(100%-2rem)] grid-cols-1 overflow-y-auto rounded-lg outline-none"
        // Sem DialogTrigger, o Radix não devolve o foco ao prêmio de onde a pessoa saiu.
        onOpenAutoFocus={(event) => {
          opener.current = document.activeElement;
          event.preventDefault();
          if (event.currentTarget instanceof HTMLElement) event.currentTarget.focus();
        }}
        onCloseAutoFocus={(event) => {
          event.preventDefault();
          if (opener.current instanceof HTMLElement) opener.current.focus();
        }}
      >
        <DialogHeader className="pr-6 text-left">
          <DialogTitle className="leading-snug wrap-anywhere">{award.title ?? award.category_name}</DialogTitle>
          <DialogDescription>Detalhes do prêmio</DialogDescription>
        </DialogHeader>
        <dl className="grid grid-cols-2 gap-4 text-sm">
          <Detail label="Ano">{award.year}</Detail>
          <Detail label="Abrangência">{SCOPE_LABEL[award.scope]}</Detail>
          <Detail label="Categoria" className="col-span-2">{award.category_name}</Detail>
          <Detail label="Concedido por">{award.grantor_name ?? 'Não informado'}</Detail>
          <Detail label="Forma de concessão">{award.granting_type_name ?? 'Não informada'}</Detail>
          <Detail label="Premiado(s)" className="col-span-2"><AwardWinners winners={award.winners} /></Detail>
          <Detail label="Descrição" className="col-span-2 whitespace-pre-line">{award.description}</Detail>
          {award.url && (
            <Detail label="Link" className="col-span-2">
              <a
                href={award.url}
                target="_blank"
                rel="noopener noreferrer"
                className="text-primary underline underline-offset-4"
              >
                {award.url} <ExternalLink className="inline h-3.5 w-3.5" aria-hidden />
              </a>
            </Detail>
          )}
        </dl>
      </DialogContent>
    </Dialog>
  );
}
