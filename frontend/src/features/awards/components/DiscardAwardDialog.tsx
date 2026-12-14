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
import { Award, awardLabel } from '@/features/awards/types';

interface DiscardAwardDialogProps {
  /** Prêmio a revisar a descartar; null mantém o diálogo fechado. */
  award: Award | null;
  isDiscarding: boolean;
  onDiscard: (awardId: number) => Promise<unknown>;
  onClose: () => void;
}

/** Confirmação de "Descartar prêmio", igual no portal e na coordenação. */
export function DiscardAwardDialog({ award, isDiscarding, onDiscard, onClose }: DiscardAwardDialogProps) {
  return (
    <AlertDialog open={!!award} onOpenChange={(open) => !open && onClose()}>
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Descartar prêmio?</AlertDialogTitle>
          <AlertDialogDescription>
            {award ? `“${awardLabel(award)}” ` : ''}some para todas as pessoas envolvidas e não volta nos próximos
            envios do Lattes.
          </AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel disabled={isDiscarding}>Cancelar</AlertDialogCancel>
          <AlertDialogAction
            disabled={isDiscarding}
            onClick={async (event) => {
              event.preventDefault();
              // O erro da API já vira aviso na própria mutação.
              if (award) await onDiscard(award.id).catch(() => undefined);
              onClose();
            }}
          >
            {isDiscarding ? 'Descartando…' : 'Descartar'}
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  );
}
