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
import { Badge } from '@/components/ui/badge';
import { Button } from "@/components/ui/button";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { AwardCandidatesPanel } from '@/features/awards/components/AwardCandidatesPanel';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { AwardFormDialog } from "@/features/awards/components/AwardFormDialog";
import { AwardsDashboard } from "@/features/awards/components/AwardsDashboard";
import { AwardsAnnualAnalysis } from "@/features/awards/components/AwardsAnnualAnalysis";
import { AwardsTable } from "@/features/awards/components/AwardsTable";
import { CategoriesTable } from "@/features/awards/components/CategoriesTable";
import { CategoryFormDialog } from "@/features/awards/components/CategoryFormDialog";
import { DeleteConfirmDialog } from "@/components/DeleteConfirmDialog";
import { useAwards } from "@/features/awards/hooks/useAwards";
import { Award, AwardCategory, awardLabel, AwardStatus, isToReview } from '@/features/awards/types';
import { awardService } from "@/services/modules/award.service";
import { Plus } from "lucide-react";
import { useState } from "react";

export default function AwardsPage() {
  const { awards, categories, categoriesStatus, isLoading, isError, refetch, awardActions, categoryActions } =
    useAwards();

  const [tab, setTab] = useState("dashboard");
  const [selectedAwardYears, setSelectedAwardYears] = useState<
    Set<number> | null
  >(null);
  const [awardForm, setAwardForm] = useState<{ open: boolean; editing: Award | null }>({ open: false, editing: null });
  const [categoryForm, setCategoryForm] = useState<{ open: boolean; editing: AwardCategory | null }>({ open: false, editing: null });
  const [awardToDelete, setAwardToDelete] = useState<Award | null>(null);
  const [ awardToDiscard, setAwardToDiscard ] = useState<Award | null>(null);
  const [ statusFilter, setStatusFilter ] = useState<AwardStatus | 'all'>('all');
  const toReviewCount = awards.filter(isToReview).length;
  const [categoryToDelete, setCategoryToDelete] = useState<AwardCategory | null>(null);

  const awardYears = [...new Set(awards.map((award) => award.year))].sort(
    (first, second) => second - first,
  );
  const visibleAwards = awards.filter(
    (award) =>
      (!selectedAwardYears || selectedAwardYears.has(award.year)) &&
      (statusFilter === 'all' || (award.status ?? 'confirmed') === statusFilter),
  );

  function setSelectedAwardYear(year: number, checked: boolean) {
    const next = new Set(selectedAwardYears ?? awardYears);
    if (checked) next.add(year);
    else next.delete(year);

    setSelectedAwardYears(next.size === awardYears.length ? null : next);
  }

  function selectAllAwardYears(checked: boolean) {
    setSelectedAwardYears(checked ? null : new Set<number>());
  }

  return (
    <div className="space-y-6">
      <header className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl sm:text-3xl font-bold tracking-tight">Gestão de Prêmios</h1>
          <p className="text-muted-foreground">
            Acompanhe os prêmios cadastrados por docentes e discentes e gerencie as categorias.
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          {tab === "categories" && (
            <Button className="flex gap-2" onClick={() => setCategoryForm({ open: true, editing: null })}>
              <Plus className="h-4 w-4" />
              Adicionar Categoria
            </Button>
          )}
        </div>
      </header>

      <Tabs value={tab} onValueChange={setTab}>
        <TabsList>
          <TabsTrigger value="dashboard">Dashboard</TabsTrigger>
          <TabsTrigger value="annual-analysis">Análise anual</TabsTrigger>
          <TabsTrigger value="awards" className="gap-2">
            Todos os prêmios
            {toReviewCount > 0 && (
              <Badge variant="secondary" title={`${toReviewCount} prêmio(s) a revisar`}>
                {toReviewCount}
              </Badge>
            )}
          </TabsTrigger>
          <TabsTrigger value="categories">Categorias</TabsTrigger>
        </TabsList>

        <TabsContent value="dashboard" className="pt-4">
          <AwardsDashboard
            years={awardYears}
            selectedYears={selectedAwardYears}
            onYearChange={setSelectedAwardYear}
            onSelectAllYears={selectAllAwardYears}
          />
        </TabsContent>
        <TabsContent value="annual-analysis" className="pt-4">
          <AwardsAnnualAnalysis
            years={awardYears}
            selectedYears={selectedAwardYears}
            onYearChange={setSelectedAwardYear}
            onSelectAllYears={selectAllAwardYears}
          />
        </TabsContent>
        <TabsContent value="awards" className="pt-4">
          {awardYears.length > 0 && (
            <fieldset className="mb-4 rounded-lg border bg-muted/40 p-4">
              <legend className="px-1 text-sm font-medium">
                Filtrar prêmios por ano
              </legend>
              <div className="flex flex-wrap gap-x-5 gap-y-3">
                <div className="flex items-center gap-2">
                  <Checkbox
                    id="award-year-all"
                    checked={selectedAwardYears === null}
                    onCheckedChange={(checked) =>
                      selectAllAwardYears(checked === true)
                    }
                  />
                  <Label htmlFor="award-year-all" className="cursor-pointer">
                    Todos
                  </Label>
                </div>
                {awardYears.map((year) => (
                  <div key={year} className="flex items-center gap-2">
                    <Checkbox
                      id={`award-year-${year}`}
                      checked={
                        selectedAwardYears === null ||
                        selectedAwardYears.has(year)
                      }
                      onCheckedChange={(checked) =>
                        setSelectedAwardYear(year, checked === true)
                      }
                    />
                    <Label
                      htmlFor={`award-year-${year}`}
                      className="cursor-pointer"
                    >
                      {year}
                    </Label>
                  </div>
                ))}
              </div>
            </fieldset>
          )}
          <div className="mb-4 flex flex-wrap items-center gap-2">
            <Label htmlFor="award-status-filter">Estado</Label>
            <Select value={statusFilter} onValueChange={(value) => setStatusFilter(value as AwardStatus | 'all')}>
              <SelectTrigger id="award-status-filter" className="w-48">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="all">Todos</SelectItem>
                <SelectItem value="to_review">A revisar</SelectItem>
                <SelectItem value="confirmed">Confirmados</SelectItem>
              </SelectContent>
            </Select>
          </div>
          {isError ? (
            <div role="alert" className="rounded-md border border-destructive/50 p-4 text-sm">
              Não foi possível carregar os prêmios.{' '}
              <button type="button" className="font-medium text-primary hover:underline" onClick={() => refetch()}>
                Tentar de novo
              </button>
            </div>
          ) : (
            <AwardsTable
              awards={visibleAwards}
              categories={categories}
              isLoading={isLoading}
              showSubmitter
              emptyMessage={
                statusFilter === 'to_review'
                  ? 'Nenhum prêmio a revisar.'
                  : statusFilter === 'confirmed'
                    ? 'Nenhum prêmio confirmado.'
                    : 'Nenhum prêmio cadastrado ainda.'
              }
              onEdit={(award) => setAwardForm({ open: true, editing: award })}
              onDelete={setAwardToDelete}
              onDiscard={setAwardToDiscard}
              onDownload={awardService.downloadAttachment}
            />
          )}
        </TabsContent>
        <TabsContent value="categories" className="pt-4">
          <CategoriesTable
            categories={categories}
            isLoading={isLoading}
            onEdit={(category) => setCategoryForm({ open: true, editing: category })}
            onDelete={setCategoryToDelete}
          />
        </TabsContent>
      </Tabs>

      <AwardFormDialog
        open={awardForm.open}
        onOpenChange={(open) => setAwardForm((s) => ({ ...s, open }))}
        editing={awardForm.editing}
        categories={categories}
        categoriesStatus={categoriesStatus}
        reviewPanel={
          awardForm.editing && isToReview(awardForm.editing) ? (
            <AwardCandidatesPanel
              area="admin"
              award={awardForm.editing}
              isIncluding={awardActions.include.isPending}
              onInclude={async (candidate, userId) => {
                if (!awardForm.editing || !userId) return;
                await awardActions.include.mutateAsync({
                  awardId: awardForm.editing.id,
                  candidateId: candidate.id,
                  userId,
                });
                setAwardForm({ open: false, editing: null });
              }}
            />
          ) : undefined
        }
        onSave={async (input) => {
          if (awardForm.editing) {
            await awardActions.update.mutateAsync({ id: awardForm.editing.id, ...input });
          }
        }}
      />
      <CategoryFormDialog
        open={categoryForm.open}
        onOpenChange={(open) => setCategoryForm((s) => ({ ...s, open }))}
        editing={categoryForm.editing}
        onSave={async (name) => {
          if (categoryForm.editing) {
            await categoryActions.update.mutateAsync({ id: categoryForm.editing.id, name });
          } else {
            await categoryActions.add.mutateAsync({ name });
          }
        }}
      />
      <DeleteConfirmDialog
        open={!!awardToDelete}
        onOpenChange={(open) => !open && setAwardToDelete(null)}
        title="Excluir Prêmio"
        itemLabel={awardToDelete ? awardLabel(awardToDelete) : undefined}
        isDeleting={awardActions.remove.isPending}
        onConfirm={async () => {
          if (awardToDelete) {
            await awardActions.remove.mutateAsync(awardToDelete.id).catch(() => undefined);
          }
          setAwardToDelete(null);
        }}
      />
      <AlertDialog open={!!awardToDiscard} onOpenChange={(open) => !open && setAwardToDiscard(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Descartar prêmio?</AlertDialogTitle>
            <AlertDialogDescription>
              {awardToDiscard ? `“${awardLabel(awardToDiscard)}” ` : ''}some para todas as pessoas envolvidas e não volta
              nos próximos envios do Lattes.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={awardActions.discard.isPending}>Cancelar</AlertDialogCancel>
            <AlertDialogAction
              disabled={awardActions.discard.isPending}
              onClick={async (event) => {
                event.preventDefault();
                if (awardToDiscard) await awardActions.discard.mutateAsync(awardToDiscard.id).catch(() => undefined);
                setAwardToDiscard(null);
              }}
            >
              {awardActions.discard.isPending ? 'Descartando…' : 'Descartar'}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
      <DeleteConfirmDialog
        open={!!categoryToDelete}
        onOpenChange={(open) => !open && setCategoryToDelete(null)}
        title="Excluir Categoria"
        itemLabel={categoryToDelete?.name}
        isDeleting={categoryActions.remove.isPending}
        onConfirm={async () => {
          if (categoryToDelete) {
            await categoryActions.remove.mutateAsync(categoryToDelete.id).catch(() => undefined);
          }
          setCategoryToDelete(null);
        }}
      />
    </div>
  );
}
