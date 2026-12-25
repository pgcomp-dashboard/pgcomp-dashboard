import { AwardRecipientType, AwardScope } from '@/features/awards/types';
import { parseYearRange } from '@/features/awards/year-range';
import { normalizeText } from '@/utils/text';
import { useMemo } from 'react';
import { useSearchParams } from 'react-router';

const FILTER_PARAMS = [ 'de', 'ate', 'pessoa', 'categoria', 'concedente', 'abrangencia', 'premio' ] as const;
type FilterParam = (typeof FILTER_PARAMS)[number];

/** O que as listas de prêmios têm em comum para filtrar. */
interface FilterableAward {
  id: number;
  year: number;
  category_name?: string | null;
  grantor_name?: string | null;
  scope: AwardScope | null;
  winners: { name: string; recipient_type: AwardRecipientType }[];
}

export const SCOPE_PARAM = new Map<string, AwardScope>([
  [ 'nacional', 'national' ],
  [ 'internacional', 'international' ],
]);

const PERSON_GROUPS: { type: AwardRecipientType; heading: string }[] = [
  { type: 'professor', heading: 'Docentes' },
  { type: 'student', heading: 'Discentes' },
  { type: 'staff', heading: 'Técnicos administrativos' },
];

/** Pessoa do filtro: tipo + nome normalizado, o mesmo critério da identidade de premiado sem conta. */
const personKey = (type: AwardRecipientType, name: string) => `${type}:${normalizeText(name)}`;

const uniqueOptions = (names: (string | null | undefined)[]) =>
  [ ...new Set(names.flatMap((name) => name ?? [])) ]
    .sort((a, b) => a.localeCompare(b, 'pt-BR'))
    .map((name) => ({ value: name, label: name }));

function groupPeople(awards: FilterableAward[]) {
  const nameByKey = new Map<string, string>();
  const keysByType: Record<AwardRecipientType, string[]> = { professor: [], student: [], staff: [] };
  awards.forEach((award) =>
    award.winners.forEach((w) => {
      const key = personKey(w.recipient_type, w.name);
      if (nameByKey.has(key)) return;
      nameByKey.set(key, w.name);
      keysByType[w.recipient_type].push(key);
    }),
  );
  return PERSON_GROUPS.map(({ type, heading }) => ({
    heading,
    options: keysByType[type]
      .map((key) => ({ value: key, label: nameByKey.get(key) ?? key }))
      .sort((a, b) => a.label.localeCompare(b.label, 'pt-BR')),
  }));
}

/** Filtros combináveis de prêmios, guardados na URL. */
export function useAwardFilters<T extends FilterableAward>(awards: T[]) {
  const [ params, setParams ] = useSearchParams();

  const { from, to } = parseYearRange(params.get('de'), params.get('ate'));
  const person = params.get('pessoa');
  const category = params.get('categoria');
  const grantor = params.get('concedente');
  const scopeParam = params.get('abrangencia');
  const scope = SCOPE_PARAM.get(scopeParam ?? '') ?? null;
  const onlyAward = params.get('premio');

  const setFilters = (changes: Partial<Record<FilterParam, string | null>>) => {
    const next = new URLSearchParams(params);
    Object.entries(changes).forEach(([ name, value ]) => {
      if (value) next.set(name, value);
      else next.delete(name);
    });
    setParams(next, { replace: true });
  };

  const clear = () => setFilters(Object.fromEntries(FILTER_PARAMS.map((name) => [ name, null ])));

  const options = useMemo(
    () => ({
      years: [ ...new Set(awards.map((a) => a.year)) ].sort((a, b) => b - a),
      categories: uniqueOptions(awards.map((a) => a.category_name)),
      grantors: uniqueOptions(awards.map((a) => a.grantor_name)),
      people: groupPeople(awards),
    }),
    [ awards ],
  );

  const filtered = useMemo(
    () =>
      awards.filter(
        (award) =>
          (!onlyAward || String(award.id) === onlyAward) &&
          (!from || award.year >= Number(from)) &&
          (!to || award.year <= Number(to)) &&
          (!category || award.category_name === category) &&
          (!grantor || award.grantor_name === grantor) &&
          (!scope || award.scope === scope) &&
          (!person || award.winners.some((w) => personKey(w.recipient_type, w.name) === person)),
      ),
    [ awards, onlyAward, from, to, category, grantor, scope, person ],
  );

  return {
    values: { from, to, person, category, grantor, scopeParam: scope && scopeParam, onlyAward },
    options,
    filtered,
    total: awards.length,
    hasFilters: !!(from || to || person || category || grantor || scope || onlyAward),
    setFilters,
    clear,
  };
}

export type AwardFiltersState = Omit<ReturnType<typeof useAwardFilters>, 'filtered'> & { filtered: unknown[] };
