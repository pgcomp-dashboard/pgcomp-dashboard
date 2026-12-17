import { OptionPicker } from '@/features/awards/components/OptionPicker';
import { useCreateAwardCategory } from '@/features/awards/hooks/useAwards';
import { AwardCategory } from '@/features/awards/types';

interface CategoryPickerProps {
  categories: AwardCategory[];
  value: string;
  onChange: (categoryId: string) => void;
  isLoading?: boolean;
  isError?: boolean;
  onRetry?: () => void;
}

const texts = {
  placeholder: 'Selecione uma categoria',
  search: 'Buscar ou digitar uma nova categoria…',
  empty: 'Nenhuma categoria com esse nome.',
  loading: 'Carregando categorias…',
  loadError: 'Não foi possível carregar as categorias.',
  create: (name: string) => `Criar categoria “${name}”`,
};

/** Escolhe a categoria entre as cadastradas ou cria uma nova. */
export function CategoryPicker({ categories, ...props }: CategoryPickerProps) {
  const create = useCreateAwardCategory();
  return <OptionPicker {...props} options={categories} texts={texts} onCreate={(name) => create.mutateAsync({ name })} />;
}
