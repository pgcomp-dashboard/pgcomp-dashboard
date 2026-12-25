import { Button } from '@/components/ui/button';
import { Plus } from 'lucide-react';
import { Link, useLocation } from 'react-router';

/** Leva à página de cadastro, que depois volta para a tela de onde a pessoa saiu. */
export function RegisterAwardButton({ canSubmit }: { canSubmit: boolean }) {
  const { pathname, search } = useLocation();
  const label = (
    <>
      <Plus className="h-4 w-4" />
      Cadastrar Prêmio
    </>
  );
  // Um link não tem estado desabilitado: sem permissão, vira botão.
  return canSubmit ? (
    <Button asChild className="gap-2">
      <Link to="/portal/awards/new" state={{ from: pathname + search }}>{label}</Link>
    </Button>
  ) : (
    <Button disabled className="gap-2">{label}</Button>
  );
}
