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
  /** `missing`: rótulo de um valor que não está na lista, como o de um link antigo. Sem ele, mostra o próprio valor. */
  texts: { any: string; search: string; empty: string; missing?: string };
  disabled?: boolean;
}

/** Acha a opção que tem todas as palavras da busca, em qualquer ordem e sem diferenciar acentos. */
const matchLabel = (_value: string, search: string, keywords: string[] = []) => {
  const label = normalizeText(keywords.join(' '));
  return normalizeText(search).split(' ').every((word) => label.includes(word)) ? 1 : 0;
};

/** Filtro de escolha única em lista com busca. Escolher de novo o item marcado limpa o filtro. */
export function SearchableFilter({ id, groups, value, onChange, texts, disabled }: SearchableFilterProps) {
  const [ open, setOpen ] = useState(false);
  const selected = groups.flatMap((group) => group.options).find((option) => option.value === value);
  const label = selected?.label ?? (value && !disabled ? texts.missing ?? value : null);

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
            {label ?? <span className="text-muted-foreground">{texts.any}</span>}
          </span>
          <ChevronsUpDown className="h-4 w-4 opacity-50" />
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-(--radix-popover-trigger-width) min-w-[280px] p-0" align="start">
        {/* O filtro padrão do cmdk também procura no `value`, que para pessoas traz o tipo. */}
        <Command filter={matchLabel}>
          <CommandInput placeholder={texts.search} />
          <CommandList className="max-h-72">
            <CommandEmpty>{texts.empty}</CommandEmpty>
            {groups.filter((group) => group.options.length > 0).map((group, index) => (
              <CommandGroup key={group.heading ?? index} heading={group.heading}>
                {group.options.map((option) => (
                  <CommandItem
                    key={option.value}
                    value={option.value}
                    keywords={[ option.label ]}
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
