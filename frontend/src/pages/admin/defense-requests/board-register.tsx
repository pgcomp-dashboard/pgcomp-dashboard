import { useState } from 'react';
import {
  Dialog,
  DialogContent,
  DialogTitle,
  DialogDescription,
} from '@/components/ui/dialog';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { Search, ChevronRight } from 'lucide-react';
import { apiClient } from '@/services/http-client';
import { Button } from '@/components/ui/button';
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table';
import {
  STATUS_LABEL,
  type DefenseStatus,
} from '@/features/defense-requests/types';

import {
  labels,
  formatDay,
  type Kind,
} from '@/features/defense-requests/board-labels';
type Row = {
  family: string;
  ref: string;
  kind: Kind;
  student_name: string;
  advisor: string;
  title: string;
  date: string | null;
  probable: boolean;
  pending: string[];
  abstract?: string;
  status?: DefenseStatus;
};
export default function BoardRegister({
  bucket,
  onNative,
  viewerId,
}: {
  bucket: 'active' | 'archived';
  onNative?: (id: number) => void;
  viewerId?: number;
}) {
  const [ detail, setDetail ] = useState<Row | null>(null);
  const personal = !!onNative;
  const [ params, setParams ] = useSearchParams();
  const q = params.get('q') || '';
  const sort = params.get('sort') || 'date';
  const page = Math.max(1, Number(params.get('page')) || 1);
  const setPage = (value: number) =>
    setParams({ tab: bucket, q, sort, page: String(value) });
  const setQuery = (value: string) =>
    setParams({ tab: bucket, q: value, sort, page: '1' }, { replace: true });
  const navigate = useNavigate();
  const list = useQuery({
    queryKey: [ 'defense-requests', 'board-register', personal, viewerId, bucket, q, sort, page ],
    queryFn: () =>
      apiClient.get<{ total: number; last_page: number; data: Row[] }>(
        personal ? '/api/portal/board-register' : '/api/admin/board-register',
        { bucket, q, page, sort },
      ),
  });
  return (
    <section className="space-y-3">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="relative max-w-full">
          <Search className="absolute left-3 top-3 h-4 w-4 text-muted-foreground" />
          <input
            className="h-10 w-80 max-w-full rounded-md border bg-background pl-9 pr-3 text-sm"
            aria-label="Pesquisar bancas"
            placeholder="Buscar discente, título ou orientador"
            value={q}
            onChange={(e) => {
              setQuery(e.target.value);
            }}
          />
        </div>
        <label className="ml-auto flex items-center gap-2 text-sm">
          Ordenar por
          <select
            className="h-10 rounded-md border bg-background px-2"
            value={sort}
            onChange={(e) =>
              setParams({ tab: bucket, q, sort: e.target.value, page: '1' })
            }
          >
            <option value="date">
              {bucket === 'active' ? 'Data crescente' : 'Data decrescente'}
            </option>
            <option value="name">Discente (A–Z)</option>
            <option value="pending">Mais pendências</option>
            <option value="recent">Envio mais recente</option>
          </select>
        </label>
        {list.data && (
          <span className="text-sm text-muted-foreground">
            {list.data.total} solicitações
          </span>
        )}
      </div>
      {list.isError ? (
        <Button onClick={() => list.refetch()}>
          Tentar carregar as solicitações novamente
        </Button>
      ) : (
        <div className="overflow-hidden rounded-lg border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead className="text-left">Discente e trabalho</TableHead>
                <TableHead className="hidden text-left md:table-cell">Banca</TableHead>
                <TableHead className="hidden text-left md:table-cell">Data</TableHead>
                <TableHead className="text-left">Situação</TableHead>
                <TableHead className="w-8">
                  <span className="sr-only">Detalhes</span>
                </TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {list.data?.data.map((r) => {
                const path =
                  '/admin/defense-requests/' +
                  r.family +
                  '/' +
                  encodeURIComponent(r.ref) +
                  '?' +
                  new URLSearchParams({
                    tab: bucket,
                    q,
                    sort,
                    page: String(page),
                  }).toString();
                const open = () =>
                  personal
                    ? r.family === 'portal'
                      ? onNative!(Number(r.ref))
                      : setDetail(r)
                    : navigate(path);
                return (
                  <TableRow
                    key={path}
                    className="cursor-pointer hover:bg-muted/60 focus-within:bg-muted/60"
                    onClick={open}
                  >
                    <TableCell className="max-w-md whitespace-normal py-3">
                      {personal ? (
                        <button
                          className="text-left font-semibold hover:underline"
                          onClick={(e) => {
                            e.stopPropagation();
                            open();
                          }}
                        >
                          {r.student_name}
                        </button>
                      ) : (
                        <Link
                          to={path}
                          onClick={(e) => e.stopPropagation()}
                          className="font-semibold hover:underline"
                        >
                          {r.student_name}
                        </Link>
                      )}
                      <p className="mt-1 line-clamp-2 text-xs text-muted-foreground">
                        {r.title || 'Título não informado'}
                      </p>
                      <p className="mt-1 text-xs text-muted-foreground md:hidden">
                        {labels[r.kind]} ·{' '}
                        {r.date ? formatDay(r.date) : 'Data a conferir'}
                        {r.probable ? ' (provável)' : ''}
                      </p>
                    </TableCell>
                    <TableCell className="hidden min-w-36 md:table-cell">
                      <div>{labels[r.kind]}</div>
                      <div className="mt-1 text-xs text-muted-foreground">
                        {r.advisor}
                      </div>
                    </TableCell>
                    <TableCell className="hidden whitespace-nowrap md:table-cell">
                      {r.date ? formatDay(r.date) : 'A conferir'}
                      {r.probable && <small className="block">Provável</small>}
                    </TableCell>
                    <TableCell>
                      {r.pending.length ? (
                        <span
                          title={r.pending.join(' · ')}
                          className="rounded bg-amber-100 px-2 py-1 text-xs font-medium text-amber-900"
                        >
                          {r.pending.length}{' '}
                          {r.pending.length === 1 ? 'pendência' : 'pendências'}
                        </span>
                      ) : (
                        <span className="text-sm">
                          {r.status
                            ? STATUS_LABEL[r.status]
                            : personal
                              ? bucket === 'active'
                                ? 'Em andamento'
                                : 'Arquivada'
                              : 'Sem pendências'}
                        </span>
                      )}
                    </TableCell>
                    <TableCell>
                      <ChevronRight
                        className="h-4 w-4 text-muted-foreground"
                        aria-hidden
                      />
                    </TableCell>
                  </TableRow>
                );
              })}
              {!list.data?.data.length && (
                <TableRow>
                  <TableCell colSpan={5}>
                    {list.isLoading
                      ? 'Carregando…'
                      : 'Nenhuma solicitação encontrada.'}
                  </TableCell>
                </TableRow>
              )}
            </TableBody>
          </Table>
        </div>
      )}
      {list.data && list.data.last_page > 1 && (
        <div className="flex items-center justify-end gap-3">
          <Button
            variant="outline"
            disabled={page === 1}
            onClick={() => setPage(page - 1)}
          >
            Anterior
          </Button>
          <span className="text-sm">
            {page} / {list.data.last_page}
          </span>
          <Button
            variant="outline"
            disabled={page >= list.data.last_page}
            onClick={() => setPage(page + 1)}
          >
            Próxima
          </Button>
        </div>
      )}
      <Dialog
        open={!!detail}
        onOpenChange={(v) => {
          if (!v) setDetail(null);
        }}
      >
        <DialogContent>
          <DialogTitle>
            {detail?.title || 'Trabalho sem título informado'}
          </DialogTitle>
          <DialogDescription>
            {detail && labels[detail.kind]} · {detail?.student_name}
          </DialogDescription>
          <p>Orientação · {detail?.advisor || 'A conferir'}</p>
          <p>
            {detail?.date
              ? (detail.probable ? 'Data provável · ' : 'Data · ') +
                formatDay(detail.date)
              : 'Data a conferir'}
          </p>
          {detail?.abstract && (
            <details>
              <summary>Resumo do trabalho</summary>
              <p className="max-h-64 overflow-auto whitespace-pre-wrap">
                {detail.abstract}
              </p>
            </details>
          )}
        </DialogContent>
      </Dialog>
    </section>
  );
}
