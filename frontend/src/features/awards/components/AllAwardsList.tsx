import { Badge } from '@/components/ui/badge';
import { DataTable } from '@/components/ui/data-table';
import { Label } from '@/components/ui/label';
import { AwardFilters } from '@/features/awards/components/AwardFilters';
import { GrantedBy } from '@/features/awards/components/GrantedBy';
import { useAwardFilters } from '@/features/awards/hooks/useAwardFilters';
import { useAllAwards } from '@/features/awards/hooks/useAwards';
import { awardFullName, RECIPIENT_TYPE_LABEL, SCOPE_LABEL } from '@/features/awards/types';
import { PublicAward } from '@/services/modules/public.service';
import { ColumnDef, createColumnHelper, Row } from '@tanstack/react-table';
import { ExternalLink } from 'lucide-react';
import { useMemo } from 'react';

const columnHelper = createColumnHelper<PublicAward>();

function Winners({ award }: { award: PublicAward }) {
  return (
    <ul className="flex flex-col gap-1.5 whitespace-normal">
      {award.winners.map((winner, index) => (
        <li key={`${winner.name}-${index}`} className="flex flex-wrap items-center gap-x-2 gap-y-0.5">
          <span className="font-medium">{winner.name}</span>
          <Badge variant="outline" className="whitespace-nowrap">{RECIPIENT_TYPE_LABEL[winner.recipient_type]}</Badge>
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
      Ver <ExternalLink className="h-3.5 w-3.5 min-w-3.5" />
    </a>
  );
}

const columns: ColumnDef<PublicAward, any>[] = [
  columnHelper.accessor('year', {
    header: () => <div className="text-center">Ano</div>,
    cell: (info) => <div className="text-center font-medium">{info.getValue()}</div>,
  }),
  columnHelper.accessor('title', {
    header: 'Prêmio',
    cell: (info) => (
      <div className="max-w-xs whitespace-normal">
        {info.getValue() && <p className="font-medium">{info.getValue()}</p>}
        <p className={info.getValue() ? 'text-sm text-muted-foreground' : 'font-medium'}>
          {info.row.original.category_name}
        </p>
      </div>
    ),
  }),
  columnHelper.accessor('grantor_name', {
    header: 'Concedido por',
    cell: (info) => <GrantedBy award={info.row.original} />,
  }),
  columnHelper.display({
    id: 'winners',
    header: 'Vencedor(es)',
    cell: (info) => <Winners award={info.row.original} />,
  }),
  columnHelper.accessor('scope', {
    header: 'Abrangência',
    cell: (info) => SCOPE_LABEL[info.getValue() as PublicAward['scope']],
  }),
  columnHelper.accessor('description', {
    header: 'Descrição',
    cell: (info) => <p className="min-w-24 max-w-md whitespace-normal wrap-anywhere">{info.getValue()}</p>,
  }),
  columnHelper.display({
    id: 'link',
    header: 'Link',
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
      <p className="text-sm wrap-anywhere">{award.description}</p>
      <LinkCell url={award.url} />
    </div>
  );
};

/** Todos os prêmios confirmados da plataforma, com filtros guardados na URL. */
export function AllAwardsList() {
  const { data, isLoading, isError } = useAllAwards();
  const awards = useMemo(() => data ?? [], [ data ]);
  const filters = useAwardFilters(awards);

  if (isError) {
    return <p className="text-destructive">Não foi possível carregar os prêmios. Tente novamente mais tarde.</p>;
  }

  return (
    <>
      <AwardFilters filters={filters} isLoading={isLoading} />
      <DataTable
        columns={columns}
        data={filters.filtered}
        isLoading={isLoading}
        emptyMessage={
          filters.hasFilters && awards.length > 0
            ? 'Nenhum prêmio encontrado com esses filtros.'
            : 'Nenhum prêmio cadastrado ainda.'
        }
        renderMobileCard={renderMobileCard}
        className="[&_th]:text-left"
        desktopBreakpoint="lg"
      />
    </>
  );
}
