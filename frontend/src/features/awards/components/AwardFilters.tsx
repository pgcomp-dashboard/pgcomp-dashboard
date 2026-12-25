import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { SearchableFilter } from '@/features/awards/components/SearchableFilter';
import { YearFilter } from '@/features/awards/components/YearFilter';
import { AwardFiltersState, SCOPE_PARAM } from '@/features/awards/hooks/useAwardFilters';
import { SCOPE_LABEL } from '@/features/awards/types';
import { X } from 'lucide-react';
import { useState } from 'react';

const ANY = 'todos';

/** Filtros das listas de prêmios, com a contagem do resultado. */
export function AwardFilters({ filters, isLoading }: { filters: AwardFiltersState; isLoading: boolean }) {
  const { filtered, total, hasFilters, setFilters, clear } = filters;
  const { from, to, person, category, grantor, scopeParam, onlyAward } = filters.values;
  const { years, categories, grantors, people } = filters.options;
  const [ clearCount, setClearCount ] = useState(0);

  const clearFilters = () => {
    clear();
    setClearCount((count) => count + 1);
  };

  return (
    <>
      <fieldset className="grid grid-cols-1 items-start gap-4 rounded-lg border bg-muted/40 p-4 sm:grid-cols-2 lg:grid-cols-3" disabled={isLoading}>
        {/* float tira a legend de cima da borda; como item do grid, ela fica dentro do quadro. */}
        <legend className="float-left col-span-full text-sm font-medium">Filtrar prêmios</legend>
        {/* A key recolhe o período aberto quando os filtros são limpos. */}
        <YearFilter
          key={clearCount}
          years={years}
          from={from}
          to={to}
          onChange={(nextFrom, nextTo) => setFilters({ de: nextFrom, ate: nextTo })}
          disabled={isLoading}
        />
        <div className="space-y-1.5">
          <Label htmlFor="filter-person">Pessoa premiada</Label>
          <SearchableFilter
            id="filter-person"
            groups={people}
            value={person}
            onChange={(value) => setFilters({ pessoa: value })}
            texts={{
              any: 'Qualquer pessoa',
              search: 'Buscar pelo nome…',
              empty: 'Ninguém com esse nome entre os premiados.',
              missing: 'Pessoa não encontrada',
            }}
            disabled={isLoading}
          />
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="filter-category">Categoria</Label>
          <SearchableFilter
            id="filter-category"
            groups={[ { options: categories } ]}
            value={category}
            onChange={(value) => setFilters({ categoria: value })}
            texts={{
              any: 'Qualquer categoria',
              search: 'Buscar categoria…',
              empty: 'Nenhuma categoria com esse nome.',
            }}
            disabled={isLoading}
          />
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="filter-scope">Abrangência</Label>
          <Select
            value={scopeParam ?? ANY}
            onValueChange={(v) => setFilters({ abrangencia: v === ANY ? null : v })}
          >
            <SelectTrigger id="filter-scope" className="w-full"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value={ANY}>Qualquer abrangência</SelectItem>
              {[ ...SCOPE_PARAM ].map(([ value, option ]) => (
                <SelectItem key={value} value={value}>{SCOPE_LABEL[option]}</SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="filter-grantor">Concedido por</Label>
          <SearchableFilter
            id="filter-grantor"
            groups={[ { options: grantors } ]}
            value={grantor}
            onChange={(value) => setFilters({ concedente: value })}
            texts={{
              any: 'Qualquer concedente',
              search: 'Buscar evento ou instituição…',
              empty: 'Nenhum concedente com esse nome.',
            }}
            disabled={isLoading}
          />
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
            <Button variant="ghost" size="sm" className="gap-1" onClick={clearFilters}>
              <X className="h-4 w-4" />
              Limpar filtros
            </Button>
          )}
        </div>
      )}
    </>
  );
}
