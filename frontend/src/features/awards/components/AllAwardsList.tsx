import { Button } from '@/components/ui/button';
import { DataTable } from '@/components/ui/data-table';
import { Label } from '@/components/ui/label';
import { AwardDetailsDialog } from '@/features/awards/components/AwardDetailsDialog';
import { AwardFilters } from '@/features/awards/components/AwardFilters';
import { AwardWinners } from '@/features/awards/components/AwardWinners';
import { GrantedBy } from '@/features/awards/components/GrantedBy';
import { useAwardFilters } from '@/features/awards/hooks/useAwardFilters';
import { useAllAwards } from '@/features/awards/hooks/useAwards';
import { awardFullName, SCOPE_LABEL } from '@/features/awards/types';
import { PublicAward } from '@/services/modules/public.service';
import { ColumnDef, createColumnHelper, Row } from '@tanstack/react-table';
import { ChevronRight } from 'lucide-react';
import { useMemo, useState } from 'react';

const columnHelper = createColumnHelper<PublicAward>();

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

interface AllAwardsListProps {
  /** Largura a partir da qual a lista vira tabela; no portal, o menu lateral pede uma maior. */
  desktopBreakpoint?: 'md' | 'lg';
}

/** Todos os prêmios confirmados da plataforma, com filtros guardados na URL. */
export function AllAwardsList({ desktopBreakpoint = 'md' }: AllAwardsListProps) {
  const { data, isLoading, isError } = useAllAwards();
  const awards = useMemo(() => data ?? [], [ data ]);
  const filters = useAwardFilters(awards);
  const [ details, setDetails ] = useState<{ open: boolean; award: PublicAward | null }>({ open: false, award: null });
  const showDetails = (row: Row<PublicAward>) => setDetails({ open: true, award: row.original });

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
        onRowClick={showDetails}
        renderMobileCard={(row) => <AwardCard award={row.original} onShowDetails={() => showDetails(row)} />}
        className="[&_th]:text-left"
        desktopBreakpoint={desktopBreakpoint}
      />
      <AwardDetailsDialog
        award={details.award}
        open={details.open}
        onOpenChange={(open) => setDetails((current) => ({ ...current, open }))}
      />
    </>
  );
}
