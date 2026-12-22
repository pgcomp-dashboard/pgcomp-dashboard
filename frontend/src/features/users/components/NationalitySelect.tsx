import { Button } from '@/components/ui/button';
import { Command, CommandEmpty, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Check, ChevronsUpDown } from 'lucide-react';
import { type ComponentProps, useState } from 'react';
import { useNationalities } from '../nationalities';

type NationalitySelectProps = Omit<ComponentProps<'button'>, 'value' | 'onChange'> & {
  value?: string | null;
  onChange: (nationality: string) => void;
};

function searchText(value: string) {
  return value.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLocaleLowerCase('pt-BR').trim();
}

export function NationalitySelect({ value, onChange, ref, ...props }: NationalitySelectProps) {
  const [ open, setOpen ] = useState(false);
  const [ query, setQuery ] = useState('');
  const catalog = useNationalities(open);
  const search = searchText(query);
  const countries = catalog.data?.filter((country) => searchText(country).includes(search)) ?? [];

  function changeOpen(next: boolean) {
    setOpen(next);
    if (!next) setQuery('');
  }

  return (
    <Popover modal open={open} onOpenChange={changeOpen}>
      <PopoverTrigger asChild>
        <Button
          {...props}
          ref={ref}
          type="button"
          variant="outline"
          role="combobox"
          aria-expanded={open}
          className="w-full min-w-0 justify-between font-normal"
        >
          <span className={value ? 'truncate' : 'truncate text-muted-foreground'}>
            {value || 'Selecione o país'}
          </span>
          <ChevronsUpDown aria-hidden="true" className="opacity-50" />
        </Button>
      </PopoverTrigger>
      <PopoverContent aria-label="Selecionar nacionalidade" align="start" className="w-(--radix-popover-trigger-width) max-w-(--radix-popover-content-available-width) p-0">
        <Command label="Nacionalidades" shouldFilter={false}>
          <CommandInput aria-label="Buscar país" placeholder="Buscar país…" value={query} onValueChange={setQuery} />
          <CommandList className="max-h-[min(18rem,calc(var(--radix-popover-content-available-height)-2.75rem))]">
            {catalog.data && <CommandEmpty>Nenhum país encontrado.</CommandEmpty>}
            {countries.map((country) => (
              <CommandItem
                key={country}
                value={country}
                onSelect={() => {
                  onChange(country);
                  changeOpen(false);
                }}
              >
                <span>{country}</span>
                {value === country && <Check className="ml-auto" aria-label="País selecionado" />}
              </CommandItem>
            ))}
          </CommandList>
        </Command>
        {catalog.isFetching && (
          <p role="status" className="p-3 text-sm text-muted-foreground">Carregando países…</p>
        )}
        {catalog.isError && !catalog.isFetching && (
          <div className="space-y-2 p-3">
            <p role="alert" className="text-sm text-destructive">Não foi possível carregar os países.</p>
            <Button type="button" variant="outline" size="sm" onClick={() => void catalog.refetch()}>
              Tentar novamente
            </Button>
          </div>
        )}
      </PopoverContent>
    </Popover>
  );
}
