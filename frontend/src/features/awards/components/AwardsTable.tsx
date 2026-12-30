import { GrantedBy } from '@/features/awards/components/GrantedBy';
import { Badge, badgeVariants } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { CardFooter } from "@/components/ui/card";
import { DataTable } from "@/components/ui/data-table";
import { Label } from "@/components/ui/label";
import {
  Award,
  AwardCategory,
  isToReview,
  missingFieldsText,
  RECIPIENT_TYPE_LABEL,
  SCOPE_LABEL,
  sourceLabel,
} from "@/features/awards/types";
import { ColumnDef, createColumnHelper, Row } from "@tanstack/react-table";
import { Link } from "react-router";
import { cn } from "@/lib/utils";
import { ClipboardCheck, ExternalLink, LogOut, Paperclip, Pencil, Trash2, XCircle } from 'lucide-react';
import { useMemo } from "react";
import { toast } from "sonner";

interface AwardsTableProps {
  awards: Award[];
  categories: AwardCategory[];
  isLoading: boolean;
  onEdit: (award: Award) => void;
  onDelete: (award: Award) => void;
  onDownload: (award: Award) => Promise<unknown>;
  /** Colunas da coordenação: "Cadastrado por", origem e selo de possível duplicata. */
  showSubmitter?: boolean;
  emptyMessage?: string;
  /** Sem a função, todos podem excluir (coordenação). */
  canDelete?: (award: Award) => boolean;
  /** "Sair do prêmio": só aparece onde a função diz que pode. */
  canLeave?: (award: Award) => boolean;
  onLeave?: (award: Award) => void;
  /** "Descartar" (só prêmio a revisar): aparece onde a função diz que pode. */
  canDiscard?: (award: Award) => boolean;
  onDiscard?: (award: Award) => void;
}

const columnHelper = createColumnHelper<Award>();

function PossibleDuplicateBadge({ award }: { award: Award }) {
  if (!award.possible_duplicate_of) return null;
  return (
    <Link
      to={`/portal/awards/all?premio=${award.possible_duplicate_of}`}
      target="_blank"
      className={cn(badgeVariants({ variant: "destructive" }), "w-fit hover:underline")}
      title="Ficou igual a um prêmio mais antigo. Abra o outro prêmio e edite ou exclua um dos dois."
    >
      Possível duplicata de #{award.possible_duplicate_of}
    </Link>
  );
}

/** Selo "A revisar" com o que falta para confirmar (categoria, abrangência). */
export function ToReviewBadge({ award }: { award: Award }) {
  const missing = missingFieldsText(award);
  return (
    <span className="flex flex-wrap items-center gap-1">
      <Badge variant="secondary" className="w-fit">A revisar</Badge>
      {missing && <span className="text-xs text-muted-foreground">{missing}</span>}
    </span>
  );
}

function SourceCell({ award }: { award: Award }) {
  return (
    <div className="flex flex-col gap-1">
      <span>{sourceLabel(award) ?? '—'}</span>
      {award.post_url && (
        <a
          href={award.post_url}
          target="_blank"
          rel="noopener noreferrer"
          className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
        >
          <ExternalLink className="h-3 w-3" />
          Ver post
        </a>
      )}
    </div>
  );
}

function TitleCell({ award, showDuplicate }: { award: Award; showDuplicate: boolean }) {
  return (
    <div className="flex max-w-xs flex-col gap-1 whitespace-normal">
      <span className="font-medium">
        {award.title ?? <span className="text-muted-foreground italic">Sem nome</span>}
      </span>
      <span className="text-xs text-muted-foreground">#{award.id}</span>
      {isToReview(award) && <ToReviewBadge award={award} />}
      {showDuplicate && <PossibleDuplicateBadge award={award} />}
    </div>
  );
}

function WinnersList({ winners }: { winners: Award["winners"] }) {
  return (
    <ul className="flex flex-col gap-1.5 whitespace-normal">
      {winners.map((winner, index) => (
        <li key={`${winner.name}-${index}`} className="flex flex-wrap items-center gap-x-2 gap-y-0.5">
          <span className="font-medium">{winner.name}</span>
          <Badge variant="outline" className="whitespace-nowrap">{RECIPIENT_TYPE_LABEL[winner.recipient_type]}</Badge>
        </li>
      ))}
    </ul>
  );
}

export function AwardsTable({
  awards,
  categories,
  isLoading,
  onEdit,
  onDelete,
  onDownload,
  showSubmitter = false,
  emptyMessage = "Nenhum prêmio cadastrado.",
  canDelete = () => true,
  canLeave = () => false,
  onLeave,
  canDiscard = isToReview,
  onDiscard,
}: AwardsTableProps) {
  const categoryName = (award: Award) =>
    categories.find((c) => c.id === award.category_id)?.name ?? award.category_name ?? '—';

  const download = (award: Award) =>
    onDownload(award).catch(() => toast.error("Não foi possível baixar o anexo."));

  const columns = useMemo<ColumnDef<Award, any>[]>(
    () => [
      columnHelper.accessor("title", {
        header: "Prêmio",
        cell: (info) => <TitleCell award={info.row.original} showDuplicate={showSubmitter} />,
      }),
      columnHelper.accessor("grantor_name", {
        header: "Concedido por",
        cell: (info) => <GrantedBy award={info.row.original} />,
      }),
      columnHelper.accessor("winners", {
        header: "Vencedor(es)",
        enableSorting: false,
        cell: (info) => <WinnersList winners={info.getValue()} />,
      }),
      columnHelper.accessor("scope", {
        header: "Abrangência",
        cell: (info) => {
          const scope = info.getValue() as Award['scope'];
          return scope ? SCOPE_LABEL[scope] : '—';
        },
      }),
      columnHelper.accessor("category_id", {
        header: "Categoria",
        cell: (info) => <div className="whitespace-normal">{categoryName(info.row.original)}</div>,
      }),
      columnHelper.accessor("year", {
        header: () => <div className="text-center">Ano</div>,
        cell: (info) => <div className="text-center">{info.getValue()}</div>,
      }),
      columnHelper.accessor("attachment_name", {
        header: () => <div className="text-center">Anexo</div>,
        cell: (info) =>
          info.getValue() ? (
            <Button
              variant="ghost"
              size="icon"
              className="mx-auto flex h-8 w-8"
              title={info.getValue() ?? undefined}
              aria-label={`Baixar anexo ${info.getValue()}`}
              onClick={() => download(info.row.original)}
            >
              <Paperclip className="h-4 w-4" />
            </Button>
          ) : null,
      }),
      ...(showSubmitter
        ? [
            columnHelper.display({
              id: "submitted_by",
              header: "Cadastrado por",
              cell: (info) => info.row.original.submitted_by?.name ?? "—",
            }),
            columnHelper.accessor("source", {
              header: "Origem",
            cell: (info) => <SourceCell award={info.row.original} />,
            }),
          ]
        : []),
      columnHelper.display({
        id: "actions",
        header: () => <div className="text-center">Ações</div>,
        cell: (info) => (
          <div className="flex gap-2 justify-center">
            <Button
              variant="ghost"
              size="icon"
              className="h-8 w-8"
              aria-label={isToReview(info.row.original) ? 'Revisar e confirmar prêmio' : 'Editar prêmio'}
              title={isToReview(info.row.original) ? 'Revisar e confirmar' : undefined}
              onClick={() => onEdit(info.row.original)}
            >
              {isToReview(info.row.original) ? <ClipboardCheck className="h-4 w-4" /> : <Pencil className="h-4 w-4" />}
            </Button>
            {onDiscard && isToReview(info.row.original) && canDiscard(info.row.original) && (
              <Button
                variant="ghost"
                size="icon"
                className="h-8 w-8 text-destructive hover:text-destructive"
                aria-label="Descartar prêmio"
                title="Descartar"
                onClick={() => onDiscard(info.row.original)}
              >
                <XCircle className="h-4 w-4" />
              </Button>
            )}
            {!isToReview(info.row.original) && canDelete(info.row.original) && (
              <Button
                variant="ghost"
                size="icon"
                className="h-8 w-8 text-destructive hover:text-destructive"
                aria-label="Excluir prêmio"
                onClick={() => onDelete(info.row.original)}
              >
                <Trash2 className="h-4 w-4" />
              </Button>
            )}
            {onLeave && canLeave(info.row.original) && (
              <Button
                variant="ghost"
                size="icon"
                className="h-8 w-8"
                aria-label="Sair do prêmio"
                title="Sair do prêmio"
                onClick={() => onLeave(info.row.original)}
              >
                <LogOut className="h-4 w-4" />
              </Button>
            )}
          </div>
        ),
      }),
    ],
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [ categories, onEdit, onDelete, onLeave, onDiscard, canDelete, canLeave, canDiscard, showSubmitter ],
  );

  const renderMobileCard = (row: Row<Award>) => {
    const award = row.original;
    return (
      <div className="flex flex-col gap-3">
        <TitleCell award={award} showDuplicate={showSubmitter} />
        <div>
          <Label className="text-xs text-muted-foreground">Vencedor(es)</Label>
          <WinnersList winners={award.winners} />
        </div>
        <div>
          <Label className="text-xs text-muted-foreground">Categoria</Label>
          <p>
            {categoryName(award)} · {award.year}
          </p>
        </div>
        <div className="grid grid-cols-2 gap-3">
          <div>
            <Label className="text-xs text-muted-foreground">Concedido por</Label>
            <GrantedBy award={award} />
          </div>
          <div>
            <Label className="text-xs text-muted-foreground">Abrangência</Label>
            <p>{award.scope ? SCOPE_LABEL[award.scope] : '—'}</p>
          </div>
        </div>
        {showSubmitter && (
          <div>
            <Label className="text-xs text-muted-foreground">Origem</Label>
            <SourceCell award={award} />
          </div>
        )}
        <div>
          <Label className="text-xs text-muted-foreground">Descrição</Label>
          <p className="wrap-anywhere">{award.description}</p>
        </div>
        {award.attachment_name && (
          <Button variant="outline" onClick={() => download(award)}>
            <Paperclip className="h-4 w-4" />
            <span className="truncate">{award.attachment_name}</span>
          </Button>
        )}
        <CardFooter className="flex gap-2 px-0 sm:px-0 pt-2 border-t">
          <Button variant="outline" className="flex-1" onClick={() => onEdit(award)}>
            {isToReview(award) ? <ClipboardCheck className="h-4 w-4" /> : <Pencil className="h-4 w-4" />}
            {isToReview(award) ? 'Confirmar' : 'Editar'}
          </Button>
          {onDiscard && isToReview(award) && canDiscard(award) && (
            <Button
              variant="outline"
              className="flex-1 text-destructive hover:text-destructive"
              onClick={() => onDiscard(award)}
            >
              <XCircle className="h-4 w-4" />
              Descartar
            </Button>
          )}
          {!isToReview(award) && canDelete(award) && (
            <Button
              variant="outline"
              className="flex-1 text-destructive hover:text-destructive"
              onClick={() => onDelete(award)}
            >
              <Trash2 className="h-4 w-4" />
              Excluir
            </Button>
          )}
          {onLeave && canLeave(award) && (
            <Button variant="outline" className="flex-1" onClick={() => onLeave(award)}>
              <LogOut className="h-4 w-4" />
              Sair do prêmio
            </Button>
          )}
        </CardFooter>
      </div>
    );
  };

  return (
    <DataTable
      columns={columns}
      data={awards}
      isLoading={isLoading}
      emptyMessage={emptyMessage}
      renderMobileCard={renderMobileCard}
      className="[&_th]:text-left"
      desktopBreakpoint={showSubmitter ? "md" : "lg"}
    />
  );
}
