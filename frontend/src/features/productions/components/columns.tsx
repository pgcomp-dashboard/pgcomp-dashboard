import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogOverlay,
  AlertDialogPortal,
  AlertDialogTitle,
  AlertDialogTrigger,
} from "@/components/ui/alert-dialog";
import { Button } from "@/components/ui/button";
import { DataTableColumnHeader } from "@/components/ui/data-table-column-header";
import {
  Tooltip,
  TooltipContent,
  TooltipProvider,
  TooltipTrigger,
} from "@/components/ui/tooltip";
import { Production } from "@/types/academic";
import { ColumnDef, createColumnHelper } from "@tanstack/react-table";
import { SquarePenIcon, Star, Trash } from "lucide-react";
import { Link } from "react-router";
import { isPendingConference } from '../hooks/usePublisherSuggestions';

const columnHelper = createColumnHelper<Production>();

interface GetProductionColumnsProps {
  onEdit: (production: Production) => void;
  onDelete: (production: Production) => void;
  confirmDelete: (id: number) => void;
  selectedProduction?: Production;
  setProductionToDelete: (production: Production | undefined) => void;
  onToggleFeatured?: (production: Production) => void;
  isTogglingFeatured?: boolean;
  podeFavoritar?: boolean;
  readOnly?: boolean;
}

export const getProductionColumns = ({
  onEdit,
  onDelete,
  confirmDelete,
  selectedProduction,
  setProductionToDelete,
  onToggleFeatured,
  isTogglingFeatured,
  podeFavoritar,
  readOnly,
}: GetProductionColumnsProps): ColumnDef<Production, any>[] =>
  [
    columnHelper.accessor("title", {
      id: "titulo",
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title="Título" />
      ),
      cell: (info) => (
        <div className="text-left align-top">
          <Link
            to={info.row.original.doi || info.row.original.home_page || "#"}
            target={
              info.row.original.doi || info.row.original.home_page
                ? "_blank"
                : ""
            }
            rel={
              info.row.original.doi || info.row.original.home_page
                ? "noopener noreferrer"
                : undefined
            }
          >
            <div
              className="text-sm leading-snug whitespace-normal wrap-break-word text-justify"
              title={info.getValue()}
            >
              {info.getValue()}
            </div>
          </Link>
        </div>
      ),
      meta: {
        className: "w-[20%]",
      },
    }),
    columnHelper.accessor((row) => row.publisher?.name, {
      id: "local",
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title="Local" />
      ),
      cell: (info) => (
        <div
          className="text-sm leading-snug whitespace-normal wrap-break-word capitalize text-center"
          title={info.getValue() || "--"}
        >
          {info.getValue()?.toLowerCase() || "N/A"}
        </div>
      ),
      meta: {
        className: "w-[15%]",
      },
    }),
    // columnHelper.accessor("nature", {
    //   id: "natureza",
    //   header: ({ column }) => (
    //     <DataTableColumnHeader column={column} title="Natureza" />
    //   ),
    //   cell: (info) => (
    //     <div className="text-center text-sm capitalize">
    //       {info.getValue().toLowerCase() || "--"}
    //     </div>
    //   ),
    //   meta: {
    //     className: "w-[10%]",
    //   },
    // }),
    columnHelper.accessor("year", {
      id: "year",
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title="Ano" />
      ),
      cell: (info) => (
        <div className="text-center text-sm">{info.getValue()}</div>
      ),
      meta: {
        className: "w-[8%]",
      },
    }),
    columnHelper.accessor("publisher_type", {
      id: "tipo",
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title="Tipo" />
      ),
      cell: (info) => (
        <div className="text-center text-sm">
          {info.getValue() === "journal" ? "Periódico" : "Conferência"}
        </div>
      ),
      meta: {
        className: "w-[10%]",
      },
    }),
    columnHelper.accessor("source", {
      id: "origem",
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title="Origem" />
      ),
      cell: (info) => (
        <div className="text-center text-sm">
          {info.getValue() === "manual"
            ? "Manual"
            : info.getValue().toUpperCase()}
        </div>
      ),
      meta: {
        className: "w-[10%]",
      },
    }),
    columnHelper.accessor((row) => row.publisher?.stratum_qualis?.code, {
      id: "qualis",
      header: () => "Qualis",
      cell: (info) =>
        !readOnly && isPendingConference(info.row.original.publisher) ? (
          <div className='text-center'>
            <Button
              variant='link'
              size='sm'
              className='h-auto p-0 text-xs text-amber-700'
              onClick={() => onEdit(info.row.original)}
              title='Conferência sem Qualis: escolher uma cadastrada'
            >
              Sem Qualis
            </Button>
          </div>
        ) : (
          <div className="text-center text-sm">{info.getValue() || "--"}</div>
        ),
      meta: {
        className: "w-[8%]",
      },
    }),
    columnHelper.accessor((row) => row.publisher?.stratum_qualis?.score, {
      id: "pontuacao",
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title="Pts" />
      ),
      cell: (info) => {
        const score = info.getValue();

        return (
          <div className="text-center text-sm">
            {score !== undefined && score >= 0
              ? Number.isInteger(score)
                ? score
                : score.toFixed(2)
              : "--"}
          </div>
        );
      },
      meta: {
        className: "w-[8%]",
      },
    }),
    columnHelper.display({
      id: "actions",
      header: () => "Ações",
      cell: ({ row }) => {
        const production = row.original;
        return (
          <div className="flex justify-center">
            {readOnly ? null : (
              <>
                {onToggleFeatured && (
                  <TooltipProvider>
                    <Tooltip>
                      <TooltipTrigger asChild>
                        <span className="inline-block">
                          <Button
                            variant="ghost"
                            size="icon"
                            onClick={() => onToggleFeatured(production)}
                            disabled={
                              isTogglingFeatured ||
                              (!production.is_featured && !podeFavoritar)
                            }
                            title={
                              production.is_featured
                                ? "Remover favorito"
                                : "Favoritar"
                            }
                          >
                            <Star
                              className={`h-5 w-5 ${production.is_featured ? "fill-amber-400 text-amber-500" : ""}`}
                            />
                          </Button>
                        </span>
                      </TooltipTrigger>
                      {!podeFavoritar && !production.is_featured && (
                        <TooltipContent>
                          <span>
                            Você já atingiu o limite de 4 produções favoritas,
                            remova uma para favoritar outra
                          </span>
                        </TooltipContent>
                      )}
                    </Tooltip>
                  </TooltipProvider>
                )}
                <Button
                  variant="ghost"
                  size="icon"
                  onClick={() => onEdit(production)}
                  title="Editar"
                >
                  <SquarePenIcon className="h-5 w-5" />
                </Button>
                <AlertDialog>
                  <AlertDialogTrigger asChild>
                    <Button
                      variant="ghost"
                      size="icon"
                      onClick={() => onDelete(production)}
                      title="Deletar"
                    >
                      <Trash className="text-red-500 h-5 w-5" />
                    </Button>
                  </AlertDialogTrigger>
                  <AlertDialogPortal>
                    <AlertDialogOverlay />
                    <AlertDialogContent>
                      <AlertDialogTitle>Você tem certeza?</AlertDialogTitle>
                      <AlertDialogDescription>
                        Essa ação não pode ser desfeita. Isso vai
                        permanentemente deletar a produção{" "}
                        {selectedProduction?.title}.
                      </AlertDialogDescription>
                      <div className="flex justify-end gap-4">
                        <AlertDialogCancel asChild>
                          <Button
                            className="bg-white text-black"
                            onClick={() => setProductionToDelete(undefined)}
                          >
                            Cancelar
                          </Button>
                        </AlertDialogCancel>
                        <AlertDialogAction asChild>
                          <Button
                            className="bg-red-400 hover:bg-red-500"
                            onClick={() =>
                              selectedProduction &&
                              confirmDelete(selectedProduction.id)
                            }
                          >
                            Sim, deletar produção
                          </Button>
                        </AlertDialogAction>
                      </div>
                    </AlertDialogContent>
                  </AlertDialogPortal>
                </AlertDialog>
              </>
            )}
          </div>
        );
      },
      meta: {
        className: "w-[11%]",
      },
    }),
  ].filter((column) => !readOnly || column.id !== "actions");
