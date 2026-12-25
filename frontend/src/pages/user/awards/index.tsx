import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from "@/components/ui/alert-dialog";
import { Skeleton } from '@/components/ui/skeleton';
import { AwardCandidatesPanel } from '@/features/awards/components/AwardCandidatesPanel';
import { DiscardAwardDialog } from '@/features/awards/components/DiscardAwardDialog';
import { LattesAwardsImportDialog } from '@/features/awards/components/LattesAwardsImportDialog';
import { AwardFormDialog } from "@/features/awards/components/AwardFormDialog";
import { AwardsTable, ToReviewBadge } from '@/features/awards/components/AwardsTable';
import { DeleteConfirmDialog } from "@/components/DeleteConfirmDialog";
import { useAwardsPendingCount, useMyAwards } from '@/features/awards/hooks/useAwards';
import { Award, awardFullName, awardLabel, isToReview, RECIPIENT_TYPE_LABEL, winnerNames } from '@/features/awards/types';
import { useLattesXmlUploadAvailability } from '@/features/system-functions/hooks/useLattesXmlUploadAvailability';
import useAuth from "@/hooks/auth";
import { myAwardService } from "@/services/modules/award.service";
import { Check, ClipboardCheck, FileUp, Info, Loader2, LogOut, Plus, Trophy, UserCheck, XCircle } from 'lucide-react';
import { useCallback, useEffect, useState } from "react";
import { Link, useSearchParams } from "react-router";

/** Área do usuário: prêmios em que ele é envolvido (cadastrante ou premiado vinculado). */
export default function MyAwardsPage() {
  const { awards, categories, categoriesStatus, isLoading, isError, refetch, claimable, actions } = useMyAwards();
  const auth = useAuth();
  const userId = auth?.user?.id;
  const isAdmin = !!auth?.isAdmin;
  const [searchParams, setSearchParams] = useSearchParams();

  const [form, setForm] = useState<{ open: boolean; editing: Award | null }>({ open: false, editing: null });
  const [awardToDelete, setAwardToDelete] = useState<Award | null>(null);
  const [awardToLeave, setAwardToLeave] = useState<Award | null>(null);
  const [ awardToDiscard, setAwardToDiscard ] = useState<Award | null>(null);
  const pending = useAwardsPendingCount();
  const pendingTotal = pending.data?.total ?? 0;

  // Prêmios a revisar ficam numa seção própria; a tabela mostra só os confirmados.
  const toReview = awards.filter(isToReview);
  const confirmed = awards.filter((award) => !isToReview(award));
  const inclusionNotices = confirmed.filter((award) => award.inclusion_notice);
  const [ lattesOpen, setLattesOpen ] = useState(false);
  const submission = useAwardSubmissionAvailability();

  // "Cadastrar prêmio" da página pública chega aqui com ?novo=1 (depois do login, se preciso).
  useEffect(() => {
    if (searchParams.get("novo") !== "1" || submission.isPending) return;
    if (submission.canSubmit) setForm({ open: true, editing: null });
    const next = new URLSearchParams(searchParams);
    next.delete("novo");
    setSearchParams(next, { replace: true });
  }, [ searchParams, setSearchParams, submission.isPending, submission.canSubmit ]);

  const canDelete = useCallback(
    (award: Award) => isAdmin || award.submitted_by?.id === userId,
    [isAdmin, userId],
  );
  const canDiscard = useCallback(
    (award: Award) => isToReview(award) && (isAdmin || award.submitted_by?.id === userId),
    [ isAdmin, userId ],
  );
  const canLeave = useCallback(
    (award: Award) =>
      award.submitted_by?.id !== userId && award.winners.some((w) => w.user_id === userId),
    [userId],
  );

  return (
    <div className="space-y-6">
      <header className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="flex items-center gap-2 text-2xl sm:text-3xl font-bold tracking-tight">
            Meus Prêmios
            {pendingTotal > 0 && (
              <Badge variant="notification" title={`${pendingTotal} pendência(s) de prêmios`}>
                {pendingTotal}
              </Badge>
            )}
          </h1>
          <p className="text-muted-foreground">
            Prêmios que você cadastrou ou em que é premiado. Cada prêmio é um só, compartilhado com as outras pessoas premiadas.
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button asChild variant="ghost" className="flex gap-2">
            <Link to="/premios">
              <Trophy className="h-4 w-4" />
              Ver prêmios do programa
            </Link>
          </Button>
          <Button
            variant="outline"
            className="flex gap-2"
            disabled={!submission.canSubmit}
            onClick={() => setLattesOpen(true)}
          >
            <FileUp className="h-4 w-4" />
            Importar do Lattes
          </Button>
          <Button
            className="flex gap-2"
            disabled={!submission.canSubmit}
            onClick={() => setForm({ open: true, editing: null })}
          >
            <Plus className="h-4 w-4" />
            Cadastrar Prêmio
          </Button>
        </div>
      </header>

      {submission.isBlocked && <SubmissionBlockedNotice hasError={submission.hasError} />}

      <ClaimableSection
        awards={claimable.awards}
        isLoading={claimable.isLoading}
        isError={claimable.isError}
        claimingId={actions.claim.isPending ? actions.claim.variables?.awardId ?? null : null}
        onClaim={(award) => {
          if (award.claimable_winner_id) {
            actions.claim.mutate({ awardId: award.id, winnerId: award.claimable_winner_id });
          }
        }}
      />

      {isError ? (
        <div role="alert" className="rounded-md border border-destructive/50 p-4 text-sm">
          Não foi possível carregar seus prêmios.{" "}
          <button type="button" className="font-medium text-primary hover:underline" onClick={() => refetch()}>
            Tentar de novo
          </button>
        </div>
      ) : (
        <>
          <ToReviewSection
            awards={toReview}
            isLoading={isLoading}
            canDiscard={canDiscard}
            canLeave={canLeave}
            onReview={(award) => setForm({ open: true, editing: award })}
            onDiscard={setAwardToDiscard}
            onLeave={setAwardToLeave}
          />
          <InclusionNoticesSection
            awards={inclusionNotices}
            acknowledgingId={actions.acknowledge.isPending ? actions.acknowledge.variables ?? null : null}
            onAcknowledge={(award) => actions.acknowledge.mutate(award.id)}
          />
        </>
      )}

      {isError ? null : !isLoading && awards.length === 0 ? (
        <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed p-8 text-center">
          <p className="text-muted-foreground">Você ainda não tem prêmios.</p>
          <Button
            className="gap-2"
            disabled={!submission.canSubmit}
            onClick={() => setForm({ open: true, editing: null })}
          >
            <Plus className="h-4 w-4" />
            Cadastrar prêmio
          </Button>
        </div>
      ) : (
        <AwardsTable
          awards={confirmed}
          emptyMessage="Nenhum prêmio confirmado ainda."
          categories={categories}
          isLoading={isLoading}
          onEdit={(award) => setForm({ open: true, editing: award })}
          onDelete={setAwardToDelete}
          onDownload={myAwardService.downloadAttachment}
          canDelete={canDelete}
          canLeave={canLeave}
          onLeave={setAwardToLeave}
        />
      )}

      <AwardFormDialog
        open={form.open}
        onOpenChange={(open) => setForm((s) => ({ ...s, open }))}
        editing={form.editing}
        categories={categories}
        categoriesStatus={categoriesStatus}
        reviewPanel={
          form.editing && isToReview(form.editing) ? (
            <AwardCandidatesPanel
              area="portal"
              award={form.editing}
              isIncluding={actions.include.isPending}
              onInclude={async (candidate) => {
                if (!form.editing) return;
                await actions.include.mutateAsync({ awardId: form.editing.id, candidateId: candidate.id });
                setForm({ open: false, editing: null });
              }}
            />
          ) : undefined
        }
        onSave={async (input) => {
          if (form.editing) {
            await actions.update.mutateAsync({ id: form.editing.id, ...input });
          } else {
            await actions.add.mutateAsync(input);
          }
        }}
      />
      <LattesAwardsImportDialog
        open={lattesOpen}
        onOpenChange={setLattesOpen}
        isImporting={actions.importLattes.isPending}
        onImport={actions.importLattes.mutateAsync}
      />
      <DeleteConfirmDialog
        open={!!awardToDelete}
        onOpenChange={(open) => !open && setAwardToDelete(null)}
        title="Excluir Prêmio"
        itemLabel={awardToDelete ? awardLabel(awardToDelete) : undefined}
        isDeleting={actions.remove.isPending}
        onConfirm={async () => {
          if (awardToDelete) {
            await actions.remove.mutateAsync(awardToDelete.id).catch(() => undefined);
          }
          setAwardToDelete(null);
        }}
      />
      <DiscardAwardDialog
        award={awardToDiscard}
        isDiscarding={actions.discard.isPending}
        onDiscard={actions.discard.mutateAsync}
        onClose={() => setAwardToDiscard(null)}
      />
      <AlertDialog open={!!awardToLeave} onOpenChange={(open) => !open && setAwardToLeave(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Sair do prêmio?</AlertDialogTitle>
            <AlertDialogDescription>
              {awardToLeave ? `“${awardLabel(awardToLeave)}” ` : ""}deixa de aparecer para você. Seu nome continua no
              prêmio, sem vínculo com a sua conta, e o prêmio segue existindo para as outras pessoas.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={actions.leave.isPending}>Cancelar</AlertDialogCancel>
            <AlertDialogAction
              disabled={actions.leave.isPending}
              onClick={async (event) => {
                event.preventDefault();
                if (awardToLeave) await actions.leave.mutateAsync(awardToLeave.id).catch(() => undefined);
                setAwardToLeave(null);
              }}
            >
              {actions.leave.isPending ? "Saindo…" : "Sair do prêmio"}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  );
}

/** Com o "Envio de XML Lattes" desligado, discente não cadastra nem importa prêmios; editar continua liberado. */
function useAwardSubmissionAvailability() {
  const availability = useLattesXmlUploadAvailability();
  const isPending = availability.shouldCheck && availability.isLoading;

  return {
    isPending,
    isBlocked: availability.isUnavailable,
    canSubmit: !isPending && !availability.isUnavailable,
    hasError: availability.hasError,
  };
}

function SubmissionBlockedNotice({ hasError }: { hasError: boolean }) {
  return (
    <p role="status" className="rounded-md border bg-muted/40 p-3 text-sm text-muted-foreground">
      {hasError
        ? 'Não foi possível verificar se o envio de prêmios está disponível. Você ainda pode editar os prêmios que já tem.'
        : 'O envio de prêmios por discentes está desligado pela coordenação. Você ainda pode editar os prêmios que já tem.'}
    </p>
  );
}

interface ToReviewSectionProps {
  awards: Award[];
  isLoading: boolean;
  canDiscard: (award: Award) => boolean;
  canLeave: (award: Award) => boolean;
  onReview: (award: Award) => void;
  onDiscard: (award: Award) => void;
  onLeave: (award: Award) => void;
}

/** Prêmios que vieram do Lattes e ainda precisam de categoria ou abrangência. Some quando não há nenhum. */
function ToReviewSection({ awards, isLoading, canDiscard, canLeave, onReview, onDiscard, onLeave }: ToReviewSectionProps) {
  if (isLoading) {
    return (
      <div className="space-y-2" aria-label="Carregando prêmios a revisar">
        <Skeleton className="h-6 w-40" />
        <Skeleton className="h-16 w-full" />
      </div>
    );
  }
  if (awards.length === 0) return null;

  return (
    <section aria-labelledby="to-review-heading" className="space-y-3 rounded-lg border p-4">
      <div>
        <h2 id="to-review-heading" className="text-lg font-semibold">A revisar</h2>
        <p className="text-sm text-muted-foreground">
          Prêmios encontrados no seu Currículo Lattes. Complete os dados e confirme para que apareçam na página pública.
        </p>
      </div>
      <ul className="divide-y">
        {awards.map((award) => (
          <li key={award.id} className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
            <div className="min-w-0 space-y-1">
              <p className="font-medium">{awardLabel(award)}</p>
              <p className="text-sm text-muted-foreground">
                {award.year} · {winnerNames(award)}
              </p>
              <ToReviewBadge award={award} />
            </div>
            <div className="flex shrink-0 flex-wrap gap-2">
              <Button className="gap-2" onClick={() => onReview(award)}>
                <ClipboardCheck className="h-4 w-4" />
                Revisar
              </Button>
              {canDiscard(award) && (
                <Button variant="outline" className="gap-2 text-destructive hover:text-destructive" onClick={() => onDiscard(award)}>
                  <XCircle className="h-4 w-4" />
                  Descartar
                </Button>
              )}
              {canLeave(award) && (
                <Button variant="outline" className="gap-2" onClick={() => onLeave(award)}>
                  <LogOut className="h-4 w-4" />
                  Sair do prêmio
                </Button>
              )}
            </div>
          </li>
        ))}
      </ul>
    </section>
  );
}

interface InclusionNoticesSectionProps {
  awards: Award[];
  acknowledgingId: number | null;
  onAcknowledge: (award: Award) => void;
}

/** Prêmios confirmados em que a importação do Lattes incluiu o usuário, até ele dar "Entendi". */
function InclusionNoticesSection({ awards, acknowledgingId, onAcknowledge }: InclusionNoticesSectionProps) {
  if (awards.length === 0) return null;

  return (
    <ul aria-label="Avisos de inclusão pelo Lattes" className="space-y-2">
      {awards.map((award) => (
        <li
          key={award.id}
          role="status"
          className="flex flex-col gap-2 rounded-md border border-primary/30 bg-primary/5 p-3 text-sm sm:flex-row sm:items-center sm:justify-between"
        >
          <p className="flex gap-2">
            <Info className="mt-0.5 h-4 w-4 shrink-0 text-primary" />
            <span>
              Você foi incluído a partir do seu Lattes em <strong>{awardLabel(award)}</strong> ({award.year}).
            </span>
          </p>
          <Button
            variant="outline"
            size="sm"
            className="shrink-0 gap-2"
            disabled={acknowledgingId !== null}
            onClick={() => onAcknowledge(award)}
          >
            {acknowledgingId === award.id ? <Loader2 className="h-4 w-4 animate-spin" /> : <Check className="h-4 w-4" />}
            Entendi
          </Button>
        </li>
      ))}
    </ul>
  );
}

interface ClaimableSectionProps {
  awards: Award[];
  isLoading: boolean;
  isError: boolean;
  claimingId: number | null;
  onClaim: (award: Award) => void;
}

/** Prêmios com uma pessoa premiada sem conta que tem o seu nome. Some quando não há nenhum. */
function ClaimableSection({ awards, isLoading, isError, claimingId, onClaim }: ClaimableSectionProps) {
  if (isLoading) {
    return (
      <p className="flex items-center gap-2 text-sm text-muted-foreground">
        <Loader2 className="h-4 w-4 animate-spin" /> Procurando prêmios registrados com o seu nome…
      </p>
    );
  }
  if (isError) {
    return (
      <p role="status" className="text-sm text-muted-foreground">
        Não foi possível procurar prêmios registrados com o seu nome agora.
      </p>
    );
  }
  if (awards.length === 0) return null;

  return (
    <section aria-labelledby="claimable-heading" className="space-y-3 rounded-lg border p-4">
      <div>
        <h2 id="claimable-heading" className="text-lg font-semibold">Prêmios que podem ser seus</h2>
        <p className="text-sm text-muted-foreground">
          Estes prêmios têm uma pessoa premiada com o seu nome, ainda sem conta vinculada. Se forem seus, reivindique.
        </p>
      </div>
      <ul className="divide-y">
        {awards.map((award) => {
          const winner = award.winners.find((w) => w.id === award.claimable_winner_id);
          return (
            <li key={award.id} className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
              <div className="min-w-0">
                <p className="font-medium">{awardFullName(award) ?? award.category_name ?? 'Prêmio sem nome'}</p>
                <p className="text-sm text-muted-foreground">
                  {award.category_name ?? 'Sem categoria'} · {award.year} · {award.winners.map((w) => w.name).join(', ')}
                </p>
                {winner && (
                  <Badge variant="outline" className="mt-1">
                    Registrado como {RECIPIENT_TYPE_LABEL[winner.recipient_type]}
                  </Badge>
                )}
              </div>
              <Button
                variant="outline"
                className="gap-2 shrink-0"
                disabled={claimingId !== null}
                onClick={() => onClaim(award)}
              >
                {claimingId === award.id ? <Loader2 className="h-4 w-4 animate-spin" /> : <UserCheck className="h-4 w-4" />}
                Reivindicar
              </Button>
            </li>
          );
        })}
      </ul>
    </section>
  );
}
