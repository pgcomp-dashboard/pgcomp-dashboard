import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DataTable } from '@/components/ui/data-table';
import { Input } from '@/components/ui/input';
import { AlumniResponse, formatAnswer, formatSubmittedAt } from '@/features/alumni/types';
import { ColumnDef, createColumnHelper, Row } from '@tanstack/react-table';
import { Eye, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';

interface ResponsesTableProps {
  responses: AlumniResponse[];
  isLoading: boolean;
  onView: (response: AlumniResponse) => void;
  onDelete: (response: AlumniResponse) => void;
}

const columnHelper = createColumnHelper<AlumniResponse>();

function Person({ response }: { response: AlumniResponse }) {
  return (
    <div className="flex flex-col gap-0.5">
      <span className="flex flex-wrap items-center gap-2 font-medium">
        {response.full_name}
        {!response.is_latest && <Badge variant="secondary">Substituída</Badge>}
      </span>
      <span className="text-xs text-muted-foreground">{response.ufba_email}</span>
    </div>
  );
}

export function ResponsesTable({ responses, isLoading, onView, onDelete }: ResponsesTableProps) {
  const [ search, setSearch ] = useState('');

  const filtered = useMemo(() => {
    const term = search.trim().toLowerCase();
    if (!term) return responses;
    return responses.filter((r) => `${r.full_name} ${r.ufba_email} ${formatAnswer(r.answers.advisor_name)}`.toLowerCase().includes(term));
  }, [ responses, search ]);

  const actions = (response: AlumniResponse) => (
    <div className="flex gap-1">
      <Button variant="ghost" size="icon" aria-label={`Ver respostas de ${response.full_name}`} onClick={() => onView(response)}>
        <Eye className="h-4 w-4" />
      </Button>
      <Button variant="ghost" size="icon" aria-label={`Excluir resposta de ${response.full_name}`} onClick={() => onDelete(response)}>
        <Trash2 className="h-4 w-4 text-destructive" />
      </Button>
    </div>
  );

  // Colunas de tipos diferentes (texto, número, sem valor) na mesma lista.
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  const columns: ColumnDef<AlumniResponse, any>[] = [
    columnHelper.accessor('full_name', { header: 'Egresso', cell: (info) => <Person response={info.row.original} /> }),
    columnHelper.accessor('course', { header: 'Curso', cell: (info) => <Badge variant="outline">{info.getValue()}</Badge> }),
    columnHelper.accessor('end_year', { header: 'Conclusão' }),
    columnHelper.display({ id: 'advisor', header: 'Orientador', cell: (info) => formatAnswer(info.row.original.answers.advisor_name) }),
    columnHelper.display({ id: 'occupation', header: 'Ocupação atual', cell: (info) => formatAnswer(info.row.original.answers.occupation) }),
    columnHelper.accessor('submitted_at', {
      header: 'Enviada em',
      cell: (info) => <span className="whitespace-nowrap">{formatSubmittedAt(info.getValue())}</span>,
    }),
    columnHelper.display({ id: 'actions', header: 'Ações', cell: (info) => actions(info.row.original) }),
  ];

  const renderMobileCard = (row: Row<AlumniResponse>) => {
    const response = row.original;
    return (
      <div className="flex flex-col gap-2">
        <Person response={response} />
        <p className="text-sm text-muted-foreground">
          {response.course} · concluiu em {response.end_year} · {formatAnswer(response.answers.occupation)}
        </p>
        <p className="text-xs text-muted-foreground">Enviada em {formatSubmittedAt(response.submitted_at)}</p>
        {actions(response)}
      </div>
    );
  };

  return (
    <div className="flex flex-col gap-4">
      <Input
        type="search"
        aria-label="Buscar por nome, e-mail ou orientador"
        placeholder="Buscar por nome, e-mail ou orientador"
        value={search}
        onChange={(event) => setSearch(event.target.value)}
        className="max-w-sm"
      />
      <DataTable
        columns={columns}
        data={filtered}
        isLoading={isLoading}
        emptyMessage={search ? 'Nenhuma resposta para essa busca.' : 'Nenhuma resposta ainda.'}
        renderMobileCard={renderMobileCard}
      />
    </div>
  );
}
