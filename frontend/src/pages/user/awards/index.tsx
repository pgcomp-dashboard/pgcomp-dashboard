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
import { AwardFormDialog } from "@/features/awards/components/AwardFormDialog";
import { AwardImportDialog } from "@/features/awards/components/AwardImportDialog";
import { AwardsTable } from "@/features/awards/components/AwardsTable";
import { DeleteConfirmDialog } from "@/components/DeleteConfirmDialog";
import { useMyAwards } from "@/features/awards/hooks/useAwards";
import { Award, awardLabel, RECIPIENT_TYPE_LABEL } from "@/features/awards/types";
import useAuth from "@/hooks/auth";
import { myAwardService } from "@/services/modules/award.service";
import { Download, Loader2, Plus, UserCheck } from "lucide-react";
import { useCallback, useEffect, useState } from "react";
import { useSearchParams } from "react-router";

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
  const [importOpen, setImportOpen] = useState(false);

  // "Cadastrar prêmio" da página pública chega aqui com ?novo=1 (depois do login, se preciso).
  useEffect(() => {
    if (searchParams.get("novo") === "1") {
      setForm({ open: true, editing: null });
      const next = new URLSearchParams(searchParams);
      next.delete("novo");
      setSearchParams(next, { replace: true });
    }
  }, [searchParams, setSearchParams]);

  const canDelete = useCallback(
    (award: Award) => isAdmin || award.submitted_by?.id === userId,
    [isAdmin, userId],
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
          <h1 className="text-2xl sm:text-3xl font-bold tracking-tight">Meus Prêmios</h1>
          <p className="text-muted-foreground">
            Prêmios que você cadastrou ou em que é premiado. Cada prêmio é um só, compartilhado com as outras pessoas premiadas.
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button variant="outline" className="flex gap-2" onClick={() => setImportOpen(true)}>
            <Download className="h-4 w-4" />
            Importar Prêmios
          </Button>
          <Button className="flex gap-2" onClick={() => setForm({ open: true, editing: null })}>
            <Plus className="h-4 w-4" />
            Cadastrar Prêmio
          </Button>
        </div>
      </header>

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
      ) : !isLoading && awards.length === 0 ? (
        <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed p-8 text-center">
          <p className="text-muted-foreground">Você ainda não tem prêmios.</p>
          <Button className="gap-2" onClick={() => setForm({ open: true, editing: null })}>
            <Plus className="h-4 w-4" />
            Cadastrar prêmio
          </Button>
        </div>
      ) : (
        <AwardsTable
          awards={awards}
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
        onSave={async (input) => {
          if (form.editing) {
            await actions.update.mutateAsync({ id: form.editing.id, ...input });
          } else {
            await actions.add.mutateAsync(input);
          }
        }}
      />
      <AwardImportDialog
        open={importOpen}
        onOpenChange={setImportOpen}
        isImporting={actions.import.isPending}
        categories={categories}
        onImport={(records) => actions.import.mutateAsync(records)}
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
                <p className="font-medium">{award.title ?? award.category_name}</p>
                <p className="text-sm text-muted-foreground">
                  {award.category_name} · {award.year} · {award.winners.map((w) => w.name).join(", ")}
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
