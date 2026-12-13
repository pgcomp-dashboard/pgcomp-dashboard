import { Button } from "@/components/ui/button";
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
import { Award, AwardCategory, awardLabel } from "@/features/awards/types";
import { awardService } from "@/services/modules/award.service";
import { Plus } from "lucide-react";
import { useState } from "react";

export default function AwardsPage() {
  const { awards, categories, categoriesStatus, isLoading, awardActions, categoryActions } =
    useAwards();

  const [tab, setTab] = useState("dashboard");
  const [selectedAwardYears, setSelectedAwardYears] = useState<
    Set<number> | null
  >(null);
  const [awardForm, setAwardForm] = useState<{ open: boolean; editing: Award | null }>({ open: false, editing: null });
  const [categoryForm, setCategoryForm] = useState<{ open: boolean; editing: AwardCategory | null }>({ open: false, editing: null });
  const [awardToDelete, setAwardToDelete] = useState<Award | null>(null);
  const [categoryToDelete, setCategoryToDelete] = useState<AwardCategory | null>(null);

  const awardYears = [...new Set(awards.map((award) => award.year))].sort(
    (first, second) => second - first,
  );
  const visibleAwards = selectedAwardYears
    ? awards.filter((award) => selectedAwardYears.has(award.year))
    : awards;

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
          <TabsTrigger value="awards">Todos os prêmios</TabsTrigger>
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
          <AwardsTable
            awards={visibleAwards}
            categories={categories}
            isLoading={isLoading}
            showSubmitter
            emptyMessage="Nenhum prêmio cadastrado ainda."
            onEdit={(award) => setAwardForm({ open: true, editing: award })}
            onDelete={setAwardToDelete}
            onDownload={awardService.downloadAttachment}
          />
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
