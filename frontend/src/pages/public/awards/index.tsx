import { Button } from '@/components/ui/button';
import { AllAwardsList } from '@/features/awards/components/AllAwardsList';
import PublicLayout from '@/layouts/public/public-layout';
import { Plus } from 'lucide-react';
import { Link } from 'react-router';

/** Página aberta: prêmios recebidos pelo programa. */
export default function PublicAwardsPage() {
  return (
    <PublicLayout
      title="Prêmios"
      description="Prêmios e reconhecimentos recebidos por docentes, discentes e técnicos do PGCOMP."
    >
      <div className="flex flex-col sm:flex-row sm:justify-end">
        {/* Sem login, o portal leva ao login e volta para a página de cadastro. */}
        <Button asChild className="gap-2">
          <Link to="/portal/awards/new">
            <Plus className="h-4 w-4" />
            Cadastrar prêmio
          </Link>
        </Button>
      </div>

      <AllAwardsList />
    </PublicLayout>
  );
}
