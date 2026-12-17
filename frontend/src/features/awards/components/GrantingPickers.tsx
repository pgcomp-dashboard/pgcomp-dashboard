import { OptionPicker } from '@/features/awards/components/OptionPicker';
import { useAwardOptions, useCreateAwardGrantingType, useCreateAwardGrantor } from '@/features/awards/hooks/useAwards';
import useAuth from '@/hooks/auth';

interface GrantingPickerProps {
  value: string;
  onChange: (optionId: string) => void;
  /** Só busca a lista com o formulário aberto. */
  enabled: boolean;
}

const grantingTypeTexts = {
  placeholder: 'Selecione a forma',
  search: 'Buscar forma de concessão…',
  empty: 'Nenhuma forma com esse nome.',
  loading: 'Carregando formas…',
  loadError: 'Não foi possível carregar as formas.',
  create: (name: string) => `Criar forma “${name}”`,
};

const grantorTexts = {
  placeholder: 'Selecione ou adicione',
  search: 'Buscar ou digitar um novo nome…',
  empty: 'Nenhum nome encontrado. Digite para adicionar.',
  loading: 'Carregando nomes…',
  loadError: 'Não foi possível carregar os nomes.',
  create: (name: string) => `Adicionar “${name}”`,
};

/** Como o prêmio foi dado. Só a coordenação cria formas novas. */
export function GrantingTypePicker({ value, onChange, enabled }: GrantingPickerProps) {
  const isAdmin = !!useAuth()?.isAdmin;
  const options = useAwardOptions('granting-types', enabled);
  const create = useCreateAwardGrantingType();
  return (
    <OptionPicker
      options={options.data ?? []}
      value={value}
      onChange={onChange}
      texts={grantingTypeTexts}
      onCreate={isAdmin ? (name) => create.mutateAsync({ name }) : undefined}
      clearable
      isLoading={options.isLoading}
      isError={options.isError}
      onRetry={() => options.refetch()}
    />
  );
}

/** Evento, instituição ou grupo que deu o prêmio. Qualquer pessoa acrescenta o que faltar. */
export function GrantorPicker({ value, onChange, enabled }: GrantingPickerProps) {
  const options = useAwardOptions('grantors', enabled);
  const create = useCreateAwardGrantor();
  return (
    <OptionPicker
      options={options.data ?? []}
      value={value}
      onChange={onChange}
      texts={grantorTexts}
      onCreate={(name) => create.mutateAsync({ name })}
      clearable
      isLoading={options.isLoading}
      isError={options.isError}
      onRetry={() => options.refetch()}
    />
  );
}
