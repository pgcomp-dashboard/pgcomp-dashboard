import { AwardRecipientType } from '@/features/awards/types';
import { useMemo } from 'react';
import { useSearchParams } from 'react-router';

const FILTER_PARAMS = [ 'de', 'ate', 'pessoa', 'categoria', 'premio' ] as const;
type FilterParam = (typeof FILTER_PARAMS)[number];

/** O que a listagem pública e "Meus prêmios" têm em comum para filtrar. */
interface FilterableAward {
  id: number;
  year: number;
  category_name?: string | null;
  winners: { name: string; recipient_type: AwardRecipientType }[];
}

export interface PersonOption {
  key: string;
  name: string;
  type: AwardRecipientType;
}

/** Minúsculas, sem acentos e espaços colapsados: 'Ana  Souza' e 'ana souza' são a mesma pessoa. */
const normalize = (text: string) =>
  text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/\s+/g, ' ').trim();

/** Pessoa do filtro: tipo + nome normalizado, o mesmo critério da identidade de premiado sem conta. */
const personKey = (type: AwardRecipientType, name: string) => `${type}:${normalize(name)}`;

/** Filtros combináveis de prêmios, guardados na URL. */
export function useAwardFilters<T extends FilterableAward>(awards: T[]) {
  const [ params, setParams ] = useSearchParams();

  const from = params.get('de');
  const to = params.get('ate');
  const person = params.get('pessoa');
  const category = params.get('categoria');
  const onlyAward = params.get('premio');

  const setFilter = (name: FilterParam, value: string | null) => {
    const next = new URLSearchParams(params);
    if (value) next.set(name, value);
    else next.delete(name);
    setParams(next, { replace: true });
  };

  const clear = () => {
    const next = new URLSearchParams(params);
    FILTER_PARAMS.forEach((name) => next.delete(name));
    setParams(next, { replace: true });
  };

  const years = useMemo(
    () => [ ...new Set(awards.map((a) => a.year)) ].sort((a, b) => b - a),
    [ awards ],
  );
  const categories = useMemo(
    () =>
      [ ...new Set(awards.flatMap((a) => a.category_name ?? [])) ].sort((a, b) => a.localeCompare(b, 'pt-BR')),
    [ awards ],
  );
  const people = useMemo(() => {
    const byKey = new Map<string, PersonOption>();
    awards.forEach((award) =>
      award.winners.forEach((w) => {
        const key = personKey(w.recipient_type, w.name);
        if (!byKey.has(key)) byKey.set(key, { key, name: w.name, type: w.recipient_type });
      }),
    );
    return [ ...byKey.values() ].sort((a, b) => a.name.localeCompare(b.name, 'pt-BR'));
  }, [ awards ]);

  const filtered = useMemo(
    () =>
      awards.filter(
        (award) =>
          (!onlyAward || String(award.id) === onlyAward) &&
          (!from || award.year >= Number(from)) &&
          (!to || award.year <= Number(to)) &&
          (!category || award.category_name === category) &&
          (!person || award.winners.some((w) => personKey(w.recipient_type, w.name) === person)),
      ),
    [ awards, onlyAward, from, to, category, person ],
  );

  return {
    values: { from, to, person, category, onlyAward },
    options: { years, categories, people },
    filtered,
    total: awards.length,
    hasFilters: !!(from || to || person || category || onlyAward),
    setFilter,
    clear,
  };
}

export type AwardFiltersState = Omit<ReturnType<typeof useAwardFilters>, 'filtered'> & { filtered: unknown[] };
