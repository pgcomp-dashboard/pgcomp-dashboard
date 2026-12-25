import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { AwardForm } from '@/features/awards/components/AwardForm';
import { Award, AwardCategory, AwardInput, isToReview, missingFieldsText } from '@/features/awards/types';
import { ReactNode } from 'react';

interface AwardFormDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  editing: Award | null;
  categories: AwardCategory[];
  /** Estado da lista de categorias, para o seletor mostrar carregando e erro. */
  categoriesStatus?: { isLoading: boolean; isError: boolean; refetch: () => unknown };
  onSave: (input: AwardInput) => Promise<void>;
  /** Modo revisão (prêmio a revisar): painel "É este prêmio?" mostrado acima do formulário. */
  reviewPanel?: ReactNode;
}

/** Edição ou revisão de um prêmio que já existe. O cadastro tem página própria. */
export function AwardFormDialog({
  open,
  onOpenChange,
  editing,
  categories,
  categoriesStatus,
  onSave,
  reviewPanel,
}: AwardFormDialogProps) {
  const reviewing = !!editing && isToReview(editing);
  const missing = editing ? missingFieldsText(editing) : null;

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="grid-cols-1 sm:max-w-xl max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{reviewing ? 'Revisar Prêmio' : 'Editar Prêmio'}</DialogTitle>
          <DialogDescription>
            {reviewing
              ? `Este prêmio veio do Currículo Lattes. ${missing ? `${missing}. ` : ''}Complete os dados e confirme para ele aparecer na página pública.`
              : 'Um prêmio é registrado uma vez só e aparece para todas as pessoas premiadas.'}
          </DialogDescription>
        </DialogHeader>
        {reviewing && reviewPanel}
        {editing && (
          <AwardForm
            editing={editing}
            categories={categories}
            categoriesStatus={categoriesStatus}
            onSave={onSave}
            onSaved={() => onOpenChange(false)}
            onCancel={() => onOpenChange(false)}
          />
        )}
      </DialogContent>
    </Dialog>
  );
}
