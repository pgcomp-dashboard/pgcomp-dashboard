import { DeleteConfirmDialog } from '@/components/DeleteConfirmDialog';
import { Button } from '@/components/ui/button';
import { CategoriesTable } from '@/features/awards/components/CategoriesTable';
import { CategoryFormDialog } from '@/features/awards/components/CategoryFormDialog';
import { useManageAwardOptions } from '@/features/awards/hooks/useAwards';
import { AwardOption, AwardOptionKind } from '@/features/awards/types';
import { Plus } from 'lucide-react';
import { useState } from 'react';

const TEXTS: Record<AwardOptionKind, { noun: string; description: string; placeholder: string; empty: string }> = {
  'granting-types': {
    noun: 'Forma de concessão',
    description: 'Como o prêmio foi dado. Só a coordenação cria formas novas.',
    placeholder: 'Ex: Votação',
    empty: 'Nenhuma forma de concessão cadastrada.',
  },
  grantors: {
    noun: 'Concedente',
    description: 'Evento, instituição ou grupo que dá prêmios. Qualquer pessoa pode acrescentar ao cadastrar um prêmio.',
    placeholder: 'Ex: SBES',
    empty: 'Nenhum concedente cadastrado.',
  },
};

/** Gestão, pela coordenação, das formas de concessão ou dos concedentes. */
export function AwardOptionsManager({ kind }: { kind: AwardOptionKind }) {
  const { query, add, update, remove } = useManageAwardOptions(kind);
  const [ form, setForm ] = useState<{ open: boolean; editing: AwardOption | null }>({ open: false, editing: null });
  const [ toDelete, setToDelete ] = useState<AwardOption | null>(null);
  const texts = TEXTS[kind];

  return (
    <div className="space-y-4">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <p className="text-sm text-muted-foreground">{texts.description}</p>
        <Button className="gap-2" onClick={() => setForm({ open: true, editing: null })}>
          <Plus className="h-4 w-4" />
          Adicionar {texts.noun}
        </Button>
      </div>
      {query.isError ? (
        <div role="alert" className="rounded-md border border-destructive/50 p-4 text-sm">
          Não foi possível carregar a lista.{' '}
          <button type="button" className="font-medium text-primary hover:underline" onClick={() => query.refetch()}>
            Tentar de novo
          </button>
        </div>
      ) : (
        <CategoriesTable
          categories={query.data ?? []}
          isLoading={query.isLoading}
          onEdit={(option) => setForm({ open: true, editing: option })}
          onDelete={setToDelete}
          noun={texts.noun}
          emptyMessage={texts.empty}
        />
      )}
      <CategoryFormDialog
        open={form.open}
        onOpenChange={(open) => setForm((current) => ({ ...current, open }))}
        editing={form.editing}
        noun={texts.noun}
        description={texts.description}
        placeholder={texts.placeholder}
        onSave={async (name) => {
          if (form.editing) await update.mutateAsync({ id: form.editing.id, name });
          else await add.mutateAsync(name);
        }}
      />
      <DeleteConfirmDialog
        open={!!toDelete}
        onOpenChange={(open) => !open && setToDelete(null)}
        title={`Excluir ${texts.noun}`}
        itemLabel={toDelete?.name}
        isDeleting={remove.isPending}
        onConfirm={async () => {
          if (toDelete) await remove.mutateAsync(toDelete.id).catch(() => undefined);
          setToDelete(null);
        }}
      />
    </div>
  );
}
