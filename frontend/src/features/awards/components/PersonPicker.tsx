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
import { AwardPerson, RECIPIENT_TYPE_LABEL } from "@/features/awards/types";
import { Check, ChevronsUpDown } from "lucide-react";
import { useMemo, useState } from "react";

interface PersonPickerProps {
  people: AwardPerson[];
  value: number | null;
  onChange: (person: AwardPerson) => void;
  isLoading: boolean;
  isError: boolean;
  onRetry: () => void;
  /** Premiados já escolhidos em outras linhas, que não aparecem de novo. */
  excludeIds?: number[];
  /** Sem ninguém na busca: oferece incluir só pelo nome. */
  onUseNameOnly: (typedName: string) => void;
}

/** Escolhe um docente ou discente pela conta; orientador e orientandos aparecem primeiro. */
export function PersonPicker({
  people,
  value,
  onChange,
  isLoading,
  isError,
  onRetry,
  excludeIds = [],
  onUseNameOnly,
}: PersonPickerProps) {
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState("");
  const selected = people.find((p) => p.id === value) ?? null;

  const groups = useMemo(() => {
    const available = people.filter((p) => p.id === value || !excludeIds.includes(p.id));
    return [
      { heading: "Orientação", items: available.filter((p) => p.related) },
      { heading: "Docentes", items: available.filter((p) => !p.related && p.type === "professor") },
      { heading: "Discentes", items: available.filter((p) => !p.related && p.type === "student") },
    ].filter((g) => g.items.length > 0);
  }, [people, excludeIds, value]);

  const placeholder = isLoading
    ? "Carregando pessoas…"
    : isError
      ? "Não foi possível carregar as pessoas"
      : "Escolha a pessoa premiada…";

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
          {selected ? (
            <span className="truncate">
              {selected.name}{" "}
              <span className="text-muted-foreground">· {RECIPIENT_TYPE_LABEL[selected.type]}</span>
            </span>
          ) : (
            <span className="text-muted-foreground">{placeholder}</span>
          )}
          <ChevronsUpDown className="h-4 w-4 opacity-50" />
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-(--radix-popover-trigger-width) min-w-[300px] p-0" align="start">
        <Command>
          <CommandInput placeholder="Buscar pelo nome…" value={query} onValueChange={setQuery} />
          <CommandList className="max-h-72">
            <CommandEmpty>
              {isError ? (
                <span className="text-destructive">
                  Não foi possível carregar as pessoas.{" "}
                  <button type="button" className="font-medium text-primary hover:underline" onClick={onRetry}>
                    Tentar de novo
                  </button>
                </span>
              ) : (
                <span>
                  Ninguém encontrado.{" "}
                  <button
                    type="button"
                    className="font-medium text-primary hover:underline"
                    onClick={() => {
                      onUseNameOnly(query.trim());
                      setOpen(false);
                      setQuery("");
                    }}
                  >
                    Incluir só pelo nome
                  </button>
                </span>
              )}
            </CommandEmpty>
            {groups.map((group) => (
              <CommandGroup key={group.heading} heading={group.heading}>
                {group.items.map((person) => (
                  <CommandItem
                    key={person.id}
                    value={`${person.name} ${person.id}`}
                    onSelect={() => {
                      onChange(person);
                      setOpen(false);
                      setQuery("");
                    }}
                  >
                    <Check className={person.id === value ? "h-4 w-4" : "h-4 w-4 opacity-0"} />
                    <span className="truncate">{person.name}</span>
                    <span className="ml-auto shrink-0 text-xs text-muted-foreground">
                      {RECIPIENT_TYPE_LABEL[person.type]}
                    </span>
                  </CommandItem>
                ))}
              </CommandGroup>
            ))}
          </CommandList>
        </Command>
      </PopoverContent>
    </Popover>
  );
}
