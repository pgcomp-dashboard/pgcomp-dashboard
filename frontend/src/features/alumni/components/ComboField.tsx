import { Button } from '@/components/ui/button';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { cn } from '@/lib/utils';
import { Check, ChevronsUpDown, PenLine } from 'lucide-react';
import { useState } from 'react';

/** Busca sem diferenciar acento nem caixa: "joao" encontra "João". */
const fold = (text: string) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();

interface ComboFieldProps {
  id: string;
  options: string[];
  value: string | null;
  onChange: (value: string) => void;
  'aria-labelledby'?: string;
  'aria-describedby'?: string;
  'aria-invalid'?: boolean;
}

/** Lista com busca; quem não se acha na lista usa o que digitou. */
export function ComboField({ id, options, value, onChange, ...aria }: ComboFieldProps) {
  const [ open, setOpen ] = useState(false);
  const [ query, setQuery ] = useState('');
  const needle = fold(query);
  const matches = needle ? options.filter((option) => fold(option).includes(needle)) : options;
  const typed = query.trim();
  const offerTyped = typed.length > 1 && !options.some((option) => fold(option) === needle);

  const choose = (next: string) => {
    onChange(next);
    setOpen(false);
    setQuery('');
  };

  return (
    <Popover
      open={open}
      onOpenChange={(next) => {
        setOpen(next);
        if (!next) setQuery('');
      }}
    >
      <PopoverTrigger asChild>
        <Button id={id} type="button" variant="outline" role="combobox" aria-expanded={open} className="w-full max-w-xl justify-between font-normal" {...aria}>
          {value ? <span className="truncate">{value}</span> : <span className="text-muted-foreground">Escolher</span>}
          <ChevronsUpDown className="h-4 w-4 shrink-0 opacity-50" />
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-(--radix-popover-trigger-width) min-w-[280px] p-0" align="start">
        <Command shouldFilter={false}>
          <CommandInput placeholder="Buscar pelo nome…" value={query} onValueChange={setQuery} />
          <CommandList>
            <CommandEmpty>Ninguém com esse nome na lista.</CommandEmpty>
            {matches.length > 0 && (
              <CommandGroup>
                {matches.map((option) => (
                  <CommandItem key={option} value={option} onSelect={() => choose(option)}>
                    <Check className={cn('h-4 w-4', option === value ? 'opacity-100' : 'opacity-0')} />
                    <span className="truncate">{option}</span>
                  </CommandItem>
                ))}
              </CommandGroup>
            )}
            {offerTyped && (
              <CommandGroup heading="Não está na lista?">
                <CommandItem value={`__typed__${typed}`} onSelect={() => choose(typed)}>
                  <PenLine className="h-4 w-4 text-muted-foreground" />
                  <span className="truncate">Usar “{typed}”</span>
                </CommandItem>
              </CommandGroup>
            )}
          </CommandList>
        </Command>
      </PopoverContent>
    </Popover>
  );
}
