import { Button } from "@/components/ui/button";
import {
  Command,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
} from "@/components/ui/command";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import { useCreateAwardCategory } from "@/features/awards/hooks/useAwards";
import { AwardCategory } from "@/features/awards/types";
import { Check, ChevronsUpDown, Loader2, Plus } from "lucide-react";
import { useState } from "react";

interface CategoryPickerProps {
  categories: AwardCategory[];
  value: string;
  onChange: (categoryId: string) => void;
  isLoading?: boolean;
  isError?: boolean;
  onRetry?: () => void;
}

/** Normalização igual à da API: minúsculas, sem acentos, espaços colapsados. */
const normalize = (text: string) =>
  text.normalize("NFD").replace(/[̀-ͯ]/g, "").toLowerCase().replace(/\s+/g, " ").trim();

/**
 * Escolhe a categoria entre as cadastradas ou cria uma nova. Se o nome digitado
 * equivaler a uma existente, a API devolve a existente, que já vem selecionada.
 */
export function CategoryPicker({ categories, value, onChange, isLoading = false, isError = false, onRetry }: CategoryPickerProps) {
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState("");
  const create = useCreateAwardCategory();
  const selected = categories.find((c) => String(c.id) === value);
  const typed = query.trim();
  const exists = typed !== "" && categories.some((c) => normalize(c.name) === normalize(typed));
  const tooShort = typed.length > 0 && typed.length < 2;

  const createCategory = async () => {
    try {
      const category = await create.mutateAsync({ name: typed });
      onChange(String(category.id));
      setOpen(false);
      setQuery("");
    } catch {
      // A mensagem da API já foi mostrada pelo hook.
    }
  };

  if (isError) {
    return (
      <div role="alert" className="flex items-center justify-between gap-2 rounded-md border border-destructive/50 px-3 py-2 text-sm">
        <span>Não foi possível carregar as categorias.</span>
        {onRetry && (
          <Button type="button" variant="ghost" size="sm" onClick={onRetry}>
            Tentar de novo
          </Button>
        )}
      </div>
    );
  }

  return (
    <Popover
      open={open}
      onOpenChange={(next) => {
        setOpen(next);
        if (!next) setQuery("");
      }}
    >
      <PopoverTrigger asChild>
        <Button
          type="button"
          variant="outline"
          role="combobox"
          aria-expanded={open}
          disabled={isLoading}
          className="w-full justify-between font-normal"
        >
          {isLoading ? (
            <span className="flex items-center gap-2 text-muted-foreground">
              <Loader2 className="h-4 w-4 animate-spin" /> Carregando categorias…
            </span>
          ) : selected ? (
            <span className="truncate">{selected.name}</span>
          ) : (
            <span className="text-muted-foreground">Selecione uma categoria</span>
          )}
          <ChevronsUpDown className="h-4 w-4 opacity-50" />
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-(--radix-popover-trigger-width) min-w-[300px] p-0" align="start">
        <Command>
          <CommandInput placeholder="Buscar ou digitar uma nova categoria…" value={query} onValueChange={setQuery} />
          <CommandList className="max-h-72">
            <CommandEmpty>Nenhuma categoria com esse nome.</CommandEmpty>
            <CommandGroup>
              {categories.map((category) => (
                <CommandItem
                  key={category.id}
                  value={`${category.name} ${category.id}`}
                  onSelect={() => {
                    onChange(String(category.id));
                    setOpen(false);
                    setQuery("");
                  }}
                >
                  <Check className={String(category.id) === value ? "h-4 w-4" : "h-4 w-4 opacity-0"} />
                  {category.name}
                </CommandItem>
              ))}
            </CommandGroup>
          </CommandList>
          {typed !== "" && !exists && (
            <div className="border-t p-1">
              <Button
                type="button"
                variant="ghost"
                className="w-full justify-start gap-2"
                disabled={create.isPending || tooShort}
                onClick={createCategory}
              >
                {create.isPending ? <Loader2 className="h-4 w-4 animate-spin" /> : <Plus className="h-4 w-4" />}
                {tooShort ? "Digite pelo menos 2 caracteres" : `Criar categoria “${typed}”`}
              </Button>
            </div>
          )}
        </Command>
      </PopoverContent>
    </Popover>
  );
}
