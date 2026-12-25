import { AllAwardsList } from '@/features/awards/components/AllAwardsList';
import { RegisterAwardButton } from '@/features/awards/components/RegisterAwardButton';
import { SubmissionBlockedNotice } from '@/features/awards/components/SubmissionBlockedNotice';
import { useAwardSubmissionAvailability } from '@/features/awards/hooks/useAwardSubmissionAvailability';

/** Prêmios de todas as pessoas, para quem está no portal. */
export default function AllAwardsPage() {
  const submission = useAwardSubmissionAvailability();

  return (
    <div className="space-y-6">
      <header className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl sm:text-3xl font-bold tracking-tight">Todos os Prêmios</h1>
          <p className="text-muted-foreground">
            Prêmios confirmados de docentes, discentes e técnicos do PGCOMP, cadastrados por qualquer pessoa.
          </p>
        </div>
        <RegisterAwardButton canSubmit={submission.canSubmit} />
      </header>

      {submission.isBlocked && <SubmissionBlockedNotice hasError={submission.hasError} />}

      <AllAwardsList desktopBreakpoint="lg" />
    </div>
  );
}
