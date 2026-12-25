import { Skeleton } from '@/components/ui/skeleton';
import { AwardCandidatesPanel } from '@/features/awards/components/AwardCandidatesPanel';
import { AwardForm, type AwardFormValues } from '@/features/awards/components/AwardForm';
import { SubmissionBlockedNotice } from '@/features/awards/components/SubmissionBlockedNotice';
import { useMyAwards } from '@/features/awards/hooks/useAwards';
import { useAwardSubmissionAvailability } from '@/features/awards/hooks/useAwardSubmissionAvailability';
import { Award, isToReview } from '@/features/awards/types';
import { ArrowLeft } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router';

const ALL_AWARDS_PATH = '/portal/awards/all';

/** Cadastro de prêmio. Se ele já veio do Lattes, a mesma página passa a revisar o que existe. */
export default function NewAwardPage() {
  const { awards, categories, categoriesStatus, refetch, actions } = useMyAwards();
  const submission = useAwardSubmissionAvailability();
  const navigate = useNavigate();
  // `from` traz os filtros junto; quem chega direto (login, página pública) volta para os próprios prêmios.
  const from = (useLocation().state as { from?: string } | null)?.from ?? '/portal/awards';
  const fromAll = from.startsWith(ALL_AWARDS_PATH);
  const [ review, setReview ] = useState<{ award: Award; draft: AwardFormValues } | null>(null);
  const headerRef = useRef<HTMLElement>(null);

  useEffect(() => {
    if (review) headerRef.current?.scrollIntoView({ block: 'end' });
  }, [ review ]);

  const backToAwards = () => navigate(from);

  const reviewExisting = async (awardId: number, draft: AwardFormValues) => {
    const find = (list: Award[]) => list.find((award) => award.id === awardId);
    // A lista pode estar desatualizada (Lattes enviado em outra aba): busca antes de desistir.
    const award = find(awards) ?? find((await refetch()).data ?? []);
    if (award) setReview({ award, draft });
  };

  return (
    <div className="mx-auto w-full max-w-3xl space-y-6">
      <header ref={headerRef} className="space-y-2">
        <Link
          to={from}
          className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:underline"
        >
          <ArrowLeft className="h-4 w-4" />
          {fromAll ? 'Todos os Prêmios' : 'Meus Prêmios'}
        </Link>
        <h1 className="text-2xl sm:text-3xl font-bold tracking-tight">
          {review ? 'Revisar Prêmio' : 'Cadastrar Prêmio'}
        </h1>
        <p className="text-muted-foreground">
          {review
            ? 'Este prêmio veio do Currículo Lattes. Mantivemos o que você já digitou: confira os dados e confirme para ele aparecer na página pública.'
            : 'Um prêmio é registrado uma vez só e aparece para todas as pessoas premiadas.'}
        </p>
      </header>

      {submission.isPending ? (
        <Skeleton className="h-96 w-full" />
      ) : submission.isBlocked ? (
        <SubmissionBlockedNotice hasError={submission.hasError} />
      ) : (
        <>
          {review && (
            <AwardCandidatesPanel
              area="portal"
              award={review.award}
              isIncluding={actions.include.isPending}
              onInclude={async (candidate) => {
                await actions.include.mutateAsync({ awardId: review.award.id, candidateId: candidate.id });
                backToAwards();
              }}
            />
          )}
          <div className="rounded-lg border p-4 sm:p-6">
            <AwardForm
              editing={review?.award ?? null}
              draft={review?.draft}
              categories={categories}
              categoriesStatus={categoriesStatus}
              canReviewExisting={(awardId) => awards.some((award) => award.id === awardId && isToReview(award))}
              onReviewExisting={reviewExisting}
              onSave={async (input) => {
                if (review) await actions.update.mutateAsync({ id: review.award.id, ...input });
                else await actions.add.mutateAsync(input);
              }}
              onSaved={backToAwards}
              onCancel={backToAwards}
            />
          </div>
        </>
      )}
    </div>
  );
}
