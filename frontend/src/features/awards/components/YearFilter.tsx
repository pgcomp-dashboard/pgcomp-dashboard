import { Label } from '@/components/ui/label';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { useState } from 'react';

const ANY = 'todos';
const PERIOD = 'periodo';

interface YearFilterProps {
  years: number[];
  from: string | null;
  to: string | null;
  onChange: (from: string | null, to: string | null) => void;
  disabled?: boolean;
}

function YearSelect({
  id,
  years,
  isDisabled,
  value,
  onChange,
}: {
  id: string;
  years: number[];
  isDisabled: (year: number) => boolean;
  value: string | null;
  onChange: (year: string | null) => void;
}) {
  return (
    <Select value={value ?? ANY} onValueChange={(v) => onChange(v === ANY ? null : v)}>
      <SelectTrigger id={id} className="w-full"><SelectValue /></SelectTrigger>
      <SelectContent className="max-h-72">
        <SelectItem value={ANY}>Qualquer</SelectItem>
        {years.map((year) => (
          <SelectItem key={year} value={String(year)} disabled={isDisabled(year)}>{year}</SelectItem>
        ))}
      </SelectContent>
    </Select>
  );
}

/** Um ano só ou um período. Um ano só é o período que começa e termina nele. */
export function YearFilter({ years, from, to, onChange, disabled }: YearFilterProps) {
  // Sem isto, os campos do período sumiriam sempre que "de" e "até" ficassem vazios ou iguais.
  const [ keepPeriod, setKeepPeriod ] = useState(false);
  const isPeriod = keepPeriod || from !== to;
  // Um link pode trazer um ano sem prêmios: fora da lista, o campo apareceria vazio.
  const options = [ ...new Set([ ...years, ...[ from, to ].filter((year) => year !== null).map(Number) ]) ]
    .sort((a, b) => b - a);

  const chooseYear = (choice: string) => {
    setKeepPeriod(choice === PERIOD);
    if (choice === ANY) onChange(null, null);
    else if (choice !== PERIOD) onChange(choice, choice);
  };

  const changePeriod = (nextFrom: string | null, nextTo: string | null) => {
    setKeepPeriod(true);
    onChange(nextFrom, nextTo);
  };

  return (
    <div className="space-y-1.5">
      <Label htmlFor="filter-year">Ano</Label>
      <Select value={isPeriod ? PERIOD : from ?? ANY} onValueChange={chooseYear} disabled={disabled}>
        <SelectTrigger id="filter-year" className="w-full"><SelectValue /></SelectTrigger>
        <SelectContent className="max-h-72">
          <SelectItem value={ANY}>Qualquer ano</SelectItem>
          <SelectItem value={PERIOD}>Período…</SelectItem>
          {options.map((year) => <SelectItem key={year} value={String(year)}>{year}</SelectItem>)}
        </SelectContent>
      </Select>
      {isPeriod && (
        <div className="grid grid-cols-2 gap-2 pt-1">
          <div className="space-y-1.5">
            <Label htmlFor="filter-from" className="text-xs text-muted-foreground">De</Label>
            <YearSelect
              id="filter-from"
              years={options}
              isDisabled={(year) => to !== null && year > Number(to)}
              value={from}
              onChange={(year) => changePeriod(year, to)}
            />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="filter-to" className="text-xs text-muted-foreground">Até</Label>
            <YearSelect
              id="filter-to"
              years={options}
              isDisabled={(year) => from !== null && year < Number(from)}
              value={to}
              onChange={(year) => changePeriod(from, year)}
            />
          </div>
        </div>
      )}
    </div>
  );
}
