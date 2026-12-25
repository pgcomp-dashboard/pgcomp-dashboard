import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { DataTable } from "@/components/ui/data-table";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { AwardDetailsDialog } from '@/features/awards/components/AwardDetailsDialog';
import { AwardWinners } from '@/features/awards/components/AwardWinners';
import { GrantedBy } from '@/features/awards/components/GrantedBy';
import { SearchableFilter } from "@/features/awards/components/SearchableFilter";
import { YearFilter } from "@/features/awards/components/YearFilter";
import { parseYearRange } from '@/features/awards/year-range';
import { awardFullName, AwardRecipientType, AwardScope, SCOPE_LABEL } from "@/features/awards/types";
import PublicLayout from "@/layouts/public/public-layout";
import { publicService, PublicAward } from "@/services/modules/public.service";
import { normalizeText } from "@/utils/text";
import { useQuery } from "@tanstack/react-query";
import { ColumnDef, createColumnHelper, Row } from "@tanstack/react-table";
import { ChevronRight, Plus, X } from 'lucide-react';
import { useMemo, useState } from "react";
import { Link, useSearchParams } from "react-router";

const columnHelper = createColumnHelper<PublicAward>();
const ANY = "todos";

/** Pessoa do filtro: tipo + nome normalizado, o mesmo critério da identidade de premiado sem conta. */
const personKey = (type: AwardRecipientType, name: string) => `${type}:${normalizeText(name)}`;

const SCOPE_PARAM = new Map<string, AwardScope>([
  [ 'nacional', 'national' ],
  [ 'internacional', 'international' ],
]);

const uniqueOptions = (names: (string | null)[]) =>
  [...new Set(names.filter((name) => name !== null))]
    .sort((a, b) => a.localeCompare(b, "pt-BR"))
    .map((name) => ({ value: name, label: name }));

const PERSON_GROUPS: { type: AwardRecipientType; heading: string }[] = [
  { type: "professor", heading: "Docentes" },
  { type: "student", heading: "Discentes" },
  { type: "staff", heading: "Técnicos administrativos" },
];

const columns: ColumnDef<PublicAward, any>[] = [
  columnHelper.accessor('year', {
    header: () => <div className="text-center">Ano</div>,
    cell: (info) => <div className="text-center font-medium">{info.getValue()}</div>,
  }),
  columnHelper.accessor('title', {
    header: 'Prêmio',
    cell: (info) => (
      <div className="max-w-sm whitespace-normal">
        {/* Sem onClick: o clique, inclusive pelo teclado, sobe para a linha da tabela. */}
        <button type="button" aria-haspopup="dialog" className="line-clamp-3 cursor-pointer text-left font-medium wrap-anywhere hover:underline">
          {info.getValue() ?? info.row.original.category_name}
        </button>
        {info.getValue() && <p className="text-sm text-muted-foreground">{info.row.original.category_name}</p>}
      </div>
    ),
  }),
  columnHelper.display({
    id: 'winners',
    header: 'Premiado(s)',
    cell: (info) => <AwardWinners winners={info.row.original.winners} />,
  }),
  columnHelper.accessor('grantor_name', {
    header: 'Concedido por',
    cell: (info) => <GrantedBy award={info.row.original} />,
  }),
  columnHelper.accessor('scope', {
    header: 'Abrangência',
    cell: (info) => SCOPE_LABEL[info.getValue() as PublicAward['scope']],
  }),
  columnHelper.display({
    id: 'details',
    header: () => <span className="sr-only">Detalhes</span>,
    cell: () => <ChevronRight className="ml-auto h-4 w-4 min-w-4 text-muted-foreground" aria-hidden />,
  }),
];

function AwardCard({ award, onShowDetails }: { award: PublicAward; onShowDetails: () => void }) {
  return (
    <div className="flex flex-col gap-3">
      <div>
        <Label className="text-xs text-muted-foreground">
          {award.year} · {SCOPE_LABEL[award.scope]}
        </Label>
        <h3 className="font-semibold text-base wrap-anywhere">{awardFullName(award) ?? award.category_name}</h3>
        {award.title && <p className="text-sm text-muted-foreground">{award.category_name}</p>}
      </div>
      <AwardWinners winners={award.winners} />
      <Button variant="outline" aria-haspopup="dialog" onClick={onShowDetails}>Ver detalhes</Button>
    </div>
  );
}

/** Página aberta: prêmios recebidos pelo programa, com filtros combináveis guardados na URL. */
export default function PublicAwardsPage() {
  const { data, isLoading, isError } = useQuery({
    queryKey: ["public", "awards"],
    queryFn: publicService.listAwards,
  });
  const [params, setParams] = useSearchParams();
  const awards = useMemo(() => data ?? [], [data]);

  const { from, to } = parseYearRange(params.get('de'), params.get('ate'));
  const person = params.get("pessoa");
  const category = params.get("categoria");
  const grantor = params.get("concedente");
  const scopeParam = params.get("abrangencia") ?? "";
  const scope = SCOPE_PARAM.get(scopeParam) ?? null;
  const onlyAward = params.get("premio");

  const updateParams = (changes: Record<string, string | null>) => {
    const next = new URLSearchParams(params);
    Object.entries(changes).forEach(([name, value]) => {
      if (value) next.set(name, value);
      else next.delete(name);
    });
    setParams(next, { replace: true });
  };

  const years = useMemo(
    () => [...new Set(awards.map((a) => a.year))].sort((a, b) => b - a),
    [awards],
  );
  const categories = useMemo(() => uniqueOptions(awards.map((a) => a.category_name)), [awards]);
  const grantors = useMemo(() => uniqueOptions(awards.map((a) => a.grantor_name)), [awards]);
  const people = useMemo(() => {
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
        .sort((a, b) => a.label.localeCompare(b.label, "pt-BR")),
    }));
  }, [awards]);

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
    [awards, onlyAward, from, to, category, grantor, scope, person],
  );

  const [ details, setDetails ] = useState<{ open: boolean; award: PublicAward | null }>({ open: false, award: null });
  const showDetails = (row: Row<PublicAward>) => setDetails({ open: true, award: row.original });

  const hasFilters = !!(from || to || person || category || grantor || scope || onlyAward);
  const [clearCount, setClearCount] = useState(0);
  const clearFilters = () => {
    setParams(new URLSearchParams(), { replace: true });
    setClearCount((count) => count + 1);
  };

  return (
    <PublicLayout
      title="Prêmios"
      description="Prêmios e reconhecimentos recebidos por docentes, discentes e técnicos do PGCOMP."
    >
      <div className="flex justify-end">
        {/* Sem login, o portal leva ao login e volta para o formulário já aberto. */}
        <Button asChild className="gap-2">
          <Link to="/portal/awards?novo=1">
            <Plus className="h-4 w-4" />
            Cadastrar prêmio
          </Link>
        </Button>
      </div>

      {isError ? (
        <p className="text-destructive">Não foi possível carregar os prêmios. Tente novamente mais tarde.</p>
      ) : (
        <>
          <fieldset className="grid grid-cols-1 items-start gap-4 rounded-lg border bg-muted/40 p-4 sm:grid-cols-2 lg:grid-cols-3" disabled={isLoading}>
            <legend className="px-1 text-sm font-medium">Filtrar prêmios</legend>
            {/* A key recolhe o período aberto quando os filtros são limpos. */}
            <YearFilter
              key={clearCount}
              years={years}
              from={from}
              to={to}
              onChange={(nextFrom, nextTo) => updateParams({ de: nextFrom, ate: nextTo })}
              disabled={isLoading}
            />
            <div className="space-y-1.5">
              <Label htmlFor="filter-person">Pessoa premiada</Label>
              <SearchableFilter
                id="filter-person"
                groups={people}
                value={person}
                onChange={(value) => updateParams({ pessoa: value })}
                texts={{
                  any: "Qualquer pessoa",
                  search: "Buscar pelo nome…",
                  empty: "Ninguém com esse nome entre os premiados.",
                  missing: 'Pessoa não encontrada',
                }}
                disabled={isLoading}
              />
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="filter-category">Categoria</Label>
              <SearchableFilter
                id="filter-category"
                groups={[{ options: categories }]}
                value={category}
                onChange={(value) => updateParams({ categoria: value })}
                texts={{
                  any: "Qualquer categoria",
                  search: "Buscar categoria…",
                  empty: "Nenhuma categoria com esse nome.",
                }}
                disabled={isLoading}
              />
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="filter-scope">Abrangência</Label>
              <Select
                value={scope ? scopeParam : ANY}
                onValueChange={(v) => updateParams({ abrangencia: v === ANY ? null : v })}
              >
                <SelectTrigger id="filter-scope" className="w-full"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem value={ANY}>Qualquer abrangência</SelectItem>
                  {[ ...SCOPE_PARAM ].map(([value, option]) => (
                    <SelectItem key={value} value={value}>{SCOPE_LABEL[option]}</SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="filter-grantor">Concedido por</Label>
              <SearchableFilter
                id="filter-grantor"
                groups={[{ options: grantors }]}
                value={grantor}
                onChange={(value) => updateParams({ concedente: value })}
                texts={{
                  any: "Qualquer concedente",
                  search: "Buscar evento ou instituição…",
                  empty: "Nenhum concedente com esse nome.",
                }}
                disabled={isLoading}
              />
            </div>
          </fieldset>

          {data && (
            <div className="flex flex-wrap items-center gap-3">
              <p className="text-sm text-muted-foreground" data-testid="public-count">
                {filtered.length} {filtered.length === 1 ? "prêmio" : "prêmios"}
                {hasFilters && ` de ${awards.length}`}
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
          <DataTable
            columns={columns}
            data={filtered}
            isLoading={isLoading}
            emptyMessage={
              hasFilters && awards.length > 0
                ? "Nenhum prêmio encontrado com esses filtros."
                : "Nenhum prêmio cadastrado ainda."
            }
            onRowClick={showDetails}
            renderMobileCard={(row) => <AwardCard award={row.original} onShowDetails={() => showDetails(row)} />}
            className="[&_th]:text-left"
          />
          <AwardDetailsDialog
            award={details.award}
            open={details.open}
            onOpenChange={(open) => setDetails((current) => ({ ...current, open }))}
          />
        </>
      )}
    </PublicLayout>
  );
}
