import { Button } from '@/components/ui/button';
import {
  Command,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
} from '@/components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { normalizeText } from '@/utils/text';
import { Check, ChevronsUpDown } from 'lucide-react';
import { useState } from 'react';

export interface SearchableFilterOption {
  value: string;
  label: string;
}

interface SearchableFilterProps {
  id: string;
  groups: { heading?: string; options: SearchableFilterOption[] }[];
  value: string | null;
  onChange: (value: string | null) => void;
  texts: { any: string; search: string; empty: string };
  disabled?: boolean;
}

/** Filtro de escolha única em lista com busca. Escolher de novo o item marcado limpa o filtro. */
export function SearchableFilter({ id, groups, value, onChange, texts, disabled }: SearchableFilterProps) {
  const [ open, setOpen ] = useState(false);
  const selected = groups.flatMap((group) => group.options).find((option) => option.value === value);

  const choose = (next: string | null) => {
    onChange(next);
    setOpen(false);
  };

  return (
    <Popover open={open} onOpenChange={setOpen}>
      <PopoverTrigger asChild>
        <Button
          id={id}
          type="button"
          variant="outline"
          role="combobox"
          aria-expanded={open}
          disabled={disabled}
          className="w-full justify-between font-normal"
        >
          <span className="truncate">
            {selected ? selected.label : <span className="text-muted-foreground">{texts.any}</span>}
          </span>
          <ChevronsUpDown className="h-4 w-4 opacity-50" />
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-(--radix-popover-trigger-width) min-w-[280px] p-0" align="start">
        <Command>
          <CommandInput placeholder={texts.search} />
          <CommandList className="max-h-72">
            <CommandEmpty>{texts.empty}</CommandEmpty>
            {groups.filter((group) => group.options.length > 0).map((group, index) => (
              <CommandGroup key={group.heading ?? index} heading={group.heading}>
                {group.options.map((option) => (
                  <CommandItem
                    key={option.value}
                    value={option.value}
                    // A busca do cmdk diferencia acentos: sem a forma normalizada, "mencao" não acha "Menção".
                    keywords={[ option.label, normalizeText(option.label) ]}
                    onSelect={() => choose(option.value === value ? null : option.value)}
                  >
                    <Check className={option.value === value ? 'h-4 w-4' : 'h-4 w-4 opacity-0'} />
                    {option.label}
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
