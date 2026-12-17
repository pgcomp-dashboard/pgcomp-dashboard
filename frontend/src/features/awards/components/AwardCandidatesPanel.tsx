import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { useAwardCandidates } from '@/features/awards/hooks/useAwards';
import { Award, AwardCandidate, awardFullName, RECIPIENT_TYPE_LABEL } from '@/features/awards/types';
import { parseApiError } from '@/services/http-client';
import { Loader2, UserCheck } from 'lucide-react';
import { useEffect, useState } from 'react';

interface AwardCandidatesPanelProps {
  /** Portal: candidatos do usuário logado. Coordenação: escolhe em nome de qual premiado. */
  area: 'portal' | 'admin';
  award: Award;
  /** Inclui a pessoa no candidato; no portal, `userId` fica vazio. */
  onInclude: (candidate: AwardCandidate, userId?: number) => Promise<unknown>;
  isIncluding: boolean;
}

/** "É este prêmio?": prêmios do mesmo ano que podem ser o mesmo que o prêmio a revisar. */
export function AwardCandidatesPanel({ area, award, onInclude, isIncluding }: AwardCandidatesPanelProps) {
  const linkedWinners = award.winners.filter((w) => !!w.user_id);
  const [ userId, setUserId ] = useState<number | undefined>(undefined);
  const [ includingId, setIncludingId ] = useState<number | null>(null);
  const [ includeError, setIncludeError ] = useState<string | null>(null);

  // A coordenação age em nome de uma pessoa: começa pela primeira premiada vinculada.
  useEffect(() => {
    setIncludeError(null);
    setUserId(area === 'admin' ? linkedWinners[0]?.user_id ?? undefined : undefined);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [ award.id, area ]);

  const candidates = useAwardCandidates(area, award.id, userId);

  const include = async (candidate: AwardCandidate) => {
    setIncludeError(null);
    setIncludingId(candidate.id);
    try {
      await onInclude(candidate, userId);
    } catch (error) {
      setIncludeError(parseApiError(error));
    } finally {
      setIncludingId(null);
    }
  };

  return (
    <section aria-labelledby="award-candidates-heading" className="space-y-3 rounded-md border bg-muted/40 p-3">
      <div>
        <h3 id="award-candidates-heading" className="font-semibold">É este prêmio?</h3>
        <p className="text-sm text-muted-foreground">
          {area === 'admin'
            ? 'Se o prêmio já está registrado, inclua a pessoa nele em vez de confirmar um novo.'
            : 'Se o prêmio já foi registrado por seu orientador ou orientando, entre nele em vez de confirmar um novo.'}
        </p>
      </div>

      {area === 'admin' && linkedWinners.length > 1 && (
        <Select value={userId ? String(userId) : undefined} onValueChange={(value) => setUserId(Number(value))}>
          <SelectTrigger className="w-full" aria-label="Incluir em nome de">
            <SelectValue placeholder="Incluir em nome de" />
          </SelectTrigger>
          <SelectContent>
            {linkedWinners.map((winner) => (
              <SelectItem key={winner.user_id} value={String(winner.user_id)}>
                {winner.name}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      )}

      {includeError && (
        <p role="alert" className="text-sm text-destructive">{includeError}</p>
      )}

      {candidates.isLoading ? (
        <div className="space-y-2" aria-label="Carregando prêmios parecidos">
          <Skeleton className="h-14 w-full" />
          <Skeleton className="h-14 w-full" />
        </div>
      ) : candidates.isError ? (
        <p role="alert" className="text-sm text-destructive">
          {parseApiError(candidates.error)}{' '}
          <button type="button" className="font-medium text-primary hover:underline" onClick={() => candidates.refetch()}>
            Tentar de novo
          </button>
        </p>
      ) : (candidates.data ?? []).length === 0 ? (
        <p className="text-sm text-muted-foreground">
          Nenhum prêmio parecido do seu orientador ou orientandos neste ano.
        </p>
      ) : (
        <ul className="divide-y rounded-md border bg-background">
          {(candidates.data ?? []).map((candidate) => (
            <li key={candidate.id} className="flex flex-col gap-2 p-3 sm:flex-row sm:items-center sm:justify-between">
              <div className="min-w-0 text-sm">
                <p className="font-medium">
                  {awardFullName(candidate) ?? 'Prêmio sem nome'}{' '}
                  <span className="text-xs font-normal text-muted-foreground">#{candidate.id}</span>
                </p>
                <p className="text-muted-foreground">
                  {candidate.category_name ?? 'Sem categoria'} · {candidate.year}
                </p>
                <p>
                  {candidate.winners
                    .map((w) => `${w.name} (${RECIPIENT_TYPE_LABEL[w.recipient_type]})`)
                    .join(', ')}
                </p>
                {candidate.status === 'to_review' && (
                  <Badge variant="secondary" className="mt-1">A revisar</Badge>
                )}
              </div>
              <Button
                type="button"
                variant="outline"
                size="sm"
                className="shrink-0 gap-2"
                disabled={isIncluding || (area === 'admin' && !userId)}
                onClick={() => include(candidate)}
              >
                {includingId === candidate.id ? <Loader2 className="h-4 w-4 animate-spin" /> : <UserCheck className="h-4 w-4" />}
                {area === 'admin' ? 'É este, incluir' : 'É este, me incluir'}
              </Button>
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}
