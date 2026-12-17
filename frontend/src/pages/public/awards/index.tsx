import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Command,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
} from "@/components/ui/command";
import { DataTable } from "@/components/ui/data-table";
import { Label } from "@/components/ui/label";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { GrantedBy } from '@/features/awards/components/GrantedBy';
import { awardFullName, AwardRecipientType, RECIPIENT_TYPE_LABEL, SCOPE_LABEL } from "@/features/awards/types";
import PublicLayout from "@/layouts/public/public-layout";
import { publicService, PublicAward } from "@/services/modules/public.service";
import { useQuery } from "@tanstack/react-query";
import { ColumnDef, createColumnHelper, Row } from "@tanstack/react-table";
import { Check, ChevronsUpDown, ExternalLink, Plus, X } from "lucide-react";
import { useMemo, useState } from "react";
import { Link, useSearchParams } from "react-router";

const columnHelper = createColumnHelper<PublicAward>();
const ANY = "todos";

/** Minúsculas, sem acentos e espaços colapsados: "Ana  Souza" e "ana souza" são a mesma pessoa. */
const normalize = (text: string) =>
  text.normalize("NFD").replace(/[̀-ͯ]/g, "").toLowerCase().replace(/\s+/g, " ").trim();

/** Pessoa do filtro: tipo + nome normalizado, o mesmo critério da identidade de premiado sem conta. */
const personKey = (type: AwardRecipientType, name: string) => `${type}:${normalize(name)}`;

const PERSON_GROUPS: { type: AwardRecipientType; heading: string }[] = [
  { type: "professor", heading: "Docentes" },
  { type: "student", heading: "Discentes" },
  { type: "staff", heading: "Técnicos administrativos" },
];

function Winners({ award }: { award: PublicAward }) {
  return (
    <ul className="flex flex-col gap-1">
      {award.winners.map((winner, index) => (
        <li key={`${winner.name}-${index}`} className="flex flex-wrap items-center gap-2">
          <span className="font-medium">{winner.name}</span>
          <Badge variant="outline">{RECIPIENT_TYPE_LABEL[winner.recipient_type]}</Badge>
        </li>
      ))}
    </ul>
  );
}

function LinkCell({ url }: { url: string | null }) {
  if (!url) return null;
  return (
    <a
      href={url}
      target="_blank"
      rel="noopener noreferrer"
      className="inline-flex items-center gap-1 text-primary underline-offset-4 hover:underline"
    >
      Ver <ExternalLink className="h-3.5 w-3.5" />
    </a>
  );
}

const columns: ColumnDef<PublicAward, any>[] = [
  columnHelper.accessor("year", {
    header: "Ano",
    cell: (info) => <span className="font-medium">{info.getValue()}</span>,
  }),
  columnHelper.accessor("title", {
    header: "Prêmio",
    cell: (info) => (
      <div className="max-w-xs whitespace-normal">
        {info.getValue() && <p className="font-medium">{info.getValue()}</p>}
        <p className={info.getValue() ? "text-sm text-muted-foreground" : "font-medium"}>
          {info.row.original.category_name}
        </p>
      </div>
    ),
  }),
  columnHelper.accessor("grantor_name", {
    header: "Concedido por",
    cell: (info) => <GrantedBy award={info.row.original} />,
  }),
  columnHelper.display({
    id: "winners",
    header: "Vencedor(es)",
    cell: (info) => <Winners award={info.row.original} />,
  }),
  columnHelper.accessor("scope", {
    header: "Abrangência",
    cell: (info) => SCOPE_LABEL[info.getValue() as PublicAward["scope"]],
  }),
  columnHelper.accessor("description", {
    header: "Descrição",
    cell: (info) => <p className="max-w-md whitespace-normal">{info.getValue()}</p>,
  }),
  columnHelper.display({
    id: "link",
    header: "Link",
    cell: (info) => <LinkCell url={info.row.original.url} />,
  }),
];

const renderMobileCard = (row: Row<PublicAward>) => {
  const award = row.original;
  return (
    <div className="flex flex-col gap-3">
      <div>
        <Label className="text-xs text-muted-foreground">
          {award.year} · {SCOPE_LABEL[award.scope]}
          {award.granting_type_name && ` · ${award.granting_type_name}`}
        </Label>
        <h3 className="font-semibold text-base">{awardFullName(award) ?? award.category_name}</h3>
        {award.title && <p className="text-sm text-muted-foreground">{award.category_name}</p>}
      </div>
      <Winners award={award} />
      <p className="text-sm">{award.description}</p>
      <LinkCell url={award.url} />
    </div>
  );
};

interface PersonOption {
  key: string;
  name: string;
  type: AwardRecipientType;
}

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
  const [open, setOpen] = useState(false);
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
          className="w-full justify-between font-normal"
        >
          <span className="truncate">{selected ? selected.name : <span className="text-muted-foreground">Qualquer pessoa</span>}</span>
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
                      keywords={[option.name]}
                      onSelect={() => {
                        onChange(option.key === value ? null : option.key);
                        setOpen(false);
                      }}
                    >
                      <Check className={option.key === value ? "h-4 w-4" : "h-4 w-4 opacity-0"} />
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

/** Página aberta: prêmios recebidos pelo programa, com filtros combináveis guardados na URL. */
export default function PublicAwardsPage() {
  const { data, isLoading, isError } = useQuery({
    queryKey: ["public", "awards"],
    queryFn: publicService.listAwards,
  });
  const [params, setParams] = useSearchParams();
  const awards = useMemo(() => data ?? [], [data]);

  const from = params.get("de");
  const to = params.get("ate");
  const person = params.get("pessoa");
  const category = params.get("categoria");
  const onlyAward = params.get("premio");

  const setParam = (name: string, value: string | null) => {
    const next = new URLSearchParams(params);
    if (value === null || value === "") next.delete(name);
    else next.set(name, value);
    setParams(next, { replace: true });
  };

  const years = useMemo(
    () => [...new Set(awards.map((a) => a.year))].sort((a, b) => b - a),
    [awards],
  );
  const categories = useMemo(
    () => [...new Set(awards.map((a) => a.category_name))].sort((a, b) => a.localeCompare(b, "pt-BR")),
    [awards],
  );
  const people = useMemo(() => {
    const byKey = new Map<string, PersonOption>();
    awards.forEach((award) =>
      award.winners.forEach((w) => {
        const key = personKey(w.recipient_type, w.name);
        if (!byKey.has(key)) byKey.set(key, { key, name: w.name, type: w.recipient_type });
      }),
    );
    return [...byKey.values()].sort((a, b) => a.name.localeCompare(b.name, "pt-BR"));
  }, [awards]);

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
    [awards, onlyAward, from, to, category, person],
  );

  const hasFilters = !!(from || to || person || category || onlyAward);
  const clearFilters = () => setParams(new URLSearchParams(), { replace: true });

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
          <fieldset className="grid grid-cols-1 gap-4 rounded-lg border bg-muted/40 p-4 sm:grid-cols-2 lg:grid-cols-4" disabled={isLoading}>
            <legend className="px-1 text-sm font-medium">Filtrar prêmios</legend>
            <div className="space-y-1.5">
              <Label htmlFor="filter-from">Ano de</Label>
              <Select value={from ?? ANY} onValueChange={(v) => setParam("de", v === ANY ? null : v)}>
                <SelectTrigger id="filter-from" className="w-full"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem value={ANY}>Qualquer ano</SelectItem>
                  {years.map((y) => <SelectItem key={y} value={String(y)}>{y}</SelectItem>)}
                </SelectContent>
              </Select>
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="filter-to">até</Label>
              <Select value={to ?? ANY} onValueChange={(v) => setParam("ate", v === ANY ? null : v)}>
                <SelectTrigger id="filter-to" className="w-full"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem value={ANY}>Qualquer ano</SelectItem>
                  {years.map((y) => <SelectItem key={y} value={String(y)}>{y}</SelectItem>)}
                </SelectContent>
              </Select>
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="filter-person">Pessoa premiada</Label>
              <PersonFilter options={people} value={person} onChange={(key) => setParam("pessoa", key)} disabled={isLoading} />
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="filter-category">Categoria</Label>
              <Select value={category ?? ANY} onValueChange={(v) => setParam("categoria", v === ANY ? null : v)}>
                <SelectTrigger id="filter-category" className="w-full"><SelectValue /></SelectTrigger>
                <SelectContent className="max-h-72">
                  <SelectItem value={ANY}>Qualquer categoria</SelectItem>
                  {categories.map((c) => <SelectItem key={c} value={c}>{c}</SelectItem>)}
                </SelectContent>
              </Select>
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
            renderMobileCard={renderMobileCard}
          />
        </>
      )}
    </PublicLayout>
  );
}
