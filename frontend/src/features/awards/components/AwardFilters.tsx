import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
  Command,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
} from '@/components/ui/command';
import { Label } from '@/components/ui/label';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { AwardFiltersState, PersonOption } from '@/features/awards/hooks/useAwardFilters';
import { AwardRecipientType } from '@/features/awards/types';
import { Check, ChevronsUpDown, X } from 'lucide-react';
import { useState } from 'react';

const ANY = 'todos';

const PERSON_GROUPS: { type: AwardRecipientType; heading: string }[] = [
  { type: 'professor', heading: 'Docentes' },
  { type: 'student', heading: 'Discentes' },
  { type: 'staff', heading: 'Técnicos administrativos' },
];

/** Lista com busca dos premiados presentes na listagem, agrupados por tipo. */
function PersonFilter({
  options,
  value,
  onChange,
  disabled,
}: {
  options: PersonOption[];
  value: string | null;
  onChange: (key: string | null) => void;
  disabled: boolean;
}) {
  const [ open, setOpen ] = useState(false);
  const selected = options.find((o) => o.key === value);

  return (
    <Popover open={open} onOpenChange={setOpen}>
      <PopoverTrigger asChild>
        <Button
          id="filter-person"
          type="button"
          variant="outline"
          role="combobox"
          aria-expanded={open}
          disabled={disabled}
          className="w-full justify-between bg-transparent font-normal"
        >
          <span className="truncate">{selected ? selected.name : 'Qualquer pessoa'}</span>
          <ChevronsUpDown className="h-4 w-4 opacity-50" />
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-(--radix-popover-trigger-width) min-w-[280px] p-0" align="start">
        <Command>
          <CommandInput placeholder="Buscar pelo nome…" />
          <CommandList className="max-h-72">
            <CommandEmpty>Ninguém com esse nome entre os premiados.</CommandEmpty>
            {PERSON_GROUPS.map(({ type, heading }) => {
              const items = options.filter((o) => o.type === type);
              if (items.length === 0) return null;
              return (
                <CommandGroup key={type} heading={heading}>
                  {items.map((option) => (
                    <CommandItem
                      key={option.key}
                      value={option.key}
                      keywords={[ option.name ]}
                      onSelect={() => {
                        onChange(option.key === value ? null : option.key);
                        setOpen(false);
                      }}
                    >
                      <Check className={option.key === value ? 'h-4 w-4' : 'h-4 w-4 opacity-0'} />
                      {option.name}
                    </CommandItem>
                  ))}
                </CommandGroup>
              );
            })}
          </CommandList>
        </Command>
      </PopoverContent>
    </Popover>
  );
}

/** Filtros de prêmios por ano, pessoa e categoria, com a contagem do resultado. */
export function AwardFilters({ filters, isLoading }: { filters: AwardFiltersState; isLoading: boolean }) {
  const { filtered, total, hasFilters, setFilter, clear } = filters;
  const { from, to, person, category, onlyAward } = filters.values;
  const { years, categories, people } = filters.options;

  return (
    <>
      <fieldset className="grid grid-cols-1 gap-4 rounded-lg border bg-muted/40 p-4 sm:grid-cols-2 xl:grid-cols-4" disabled={isLoading}>
        <legend className="px-1 text-sm font-medium">Filtrar prêmios</legend>
        <div className="space-y-1.5">
          <Label htmlFor="filter-from">Ano de</Label>
          <Select value={from ?? ANY} onValueChange={(v) => setFilter('de', v === ANY ? null : v)}>
            <SelectTrigger id="filter-from" className="w-full"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value={ANY}>Qualquer ano</SelectItem>
              {years.map((y) => <SelectItem key={y} value={String(y)}>{y}</SelectItem>)}
            </SelectContent>
          </Select>
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="filter-to">até</Label>
          <Select value={to ?? ANY} onValueChange={(v) => setFilter('ate', v === ANY ? null : v)}>
            <SelectTrigger id="filter-to" className="w-full"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value={ANY}>Qualquer ano</SelectItem>
              {years.map((y) => <SelectItem key={y} value={String(y)}>{y}</SelectItem>)}
            </SelectContent>
          </Select>
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="filter-person">Pessoa premiada</Label>
          <PersonFilter options={people} value={person} onChange={(key) => setFilter('pessoa', key)} disabled={isLoading} />
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="filter-category">Categoria</Label>
          <Select value={category ?? ANY} onValueChange={(v) => setFilter('categoria', v === ANY ? null : v)}>
            <SelectTrigger id="filter-category" className="w-full"><SelectValue /></SelectTrigger>
            <SelectContent className="max-h-72">
              <SelectItem value={ANY}>Qualquer categoria</SelectItem>
              {categories.map((c) => <SelectItem key={c} value={c}>{c}</SelectItem>)}
            </SelectContent>
          </Select>
        </div>
      </fieldset>
      {!isLoading && (
        <div className="flex flex-wrap items-center gap-3">
          <p className="text-sm text-muted-foreground" data-testid="public-count">
            {filtered.length} {filtered.length === 1 ? 'prêmio' : 'prêmios'}
            {hasFilters && ` de ${total}`}
          </p>
          {onlyAward && <Badge variant="secondary">Mostrando o prêmio #{onlyAward}</Badge>}
          {hasFilters && (
            <Button variant="ghost" size="sm" className="gap-1" onClick={clear}>
              <X className="h-4 w-4" />
              Limpar filtros
            </Button>
          )}
        </div>
      )}
    </>
  );
}
