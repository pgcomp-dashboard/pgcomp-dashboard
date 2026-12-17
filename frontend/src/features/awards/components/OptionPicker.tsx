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
import { AwardOption } from '@/features/awards/types';
import { Check, ChevronsUpDown, Loader2, Plus, X } from 'lucide-react';
import { useState } from 'react';

interface OptionPickerProps {
  options: AwardOption[];
  /** Id escolhido, ou vazio. */
  value: string;
  onChange: (optionId: string) => void;
  texts: {
    placeholder: string;
    search: string;
    empty: string;
    loading: string;
    loadError: string;
    create?: (name: string) => string;
  };
  /** Cria o item digitado. Sem isto, só dá para escolher da lista. */
  onCreate?: (name: string) => Promise<AwardOption>;
  /** Campo opcional: oferece limpar a escolha. */
  clearable?: boolean;
  isLoading?: boolean;
  isError?: boolean;
  onRetry?: () => void;
}

/** Normalização igual à da API: minúsculas, sem acentos, espaços colapsados. */
const normalize = (text: string) =>
  text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/\s+/g, ' ').trim();

/**
 * Escolhe um item de uma lista cadastrada e, se `onCreate` vier, permite criar o que faltar.
 * Se o nome digitado equivaler a um existente, a criação não é oferecida.
 */
export function OptionPicker({
  options,
  value,
  onChange,
  texts,
  onCreate,
  clearable = false,
  isLoading = false,
  isError = false,
  onRetry,
}: OptionPickerProps) {
  const [ open, setOpen ] = useState(false);
  const [ query, setQuery ] = useState('');
  const [ creating, setCreating ] = useState(false);
  const selected = options.find((c) => String(c.id) === value);
  const typed = query.trim();
  const exists = typed !== '' && options.some((c) => normalize(c.name) === normalize(typed));
  const tooShort = typed.length > 0 && typed.length < 2;

  const choose = (optionId: string) => {
    onChange(optionId);
    setOpen(false);
    setQuery('');
  };

  const create = async () => {
    if (!onCreate) return;
    setCreating(true);
    try {
      choose(String((await onCreate(typed)).id));
    } catch {
      // A mensagem da API já foi mostrada pelo hook.
    } finally {
      setCreating(false);
    }
  };

  if (isError) {
    return (
      <div role="alert" className="flex items-center justify-between gap-2 rounded-md border border-destructive/50 px-3 py-2 text-sm">
        <span>{texts.loadError}</span>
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
        if (!next) setQuery('');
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
              <Loader2 className="h-4 w-4 animate-spin" /> {texts.loading}
            </span>
          ) : selected ? (
            <span className="truncate">{selected.name}</span>
          ) : (
            <span className="text-muted-foreground">{texts.placeholder}</span>
          )}
          <ChevronsUpDown className="h-4 w-4 opacity-50" />
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-(--radix-popover-trigger-width) min-w-[300px] p-0" align="start">
        <Command>
          <CommandInput placeholder={texts.search} value={query} onValueChange={setQuery} />
          <CommandList className="max-h-72">
            <CommandEmpty>{texts.empty}</CommandEmpty>
            <CommandGroup>
              {options.map((option) => (
                <CommandItem
                  key={option.id}
                  value={`${option.name} ${option.id}`}
                  onSelect={() => choose(String(option.id))}
                >
                  <Check className={String(option.id) === value ? 'h-4 w-4' : 'h-4 w-4 opacity-0'} />
                  {option.name}
                </CommandItem>
              ))}
            </CommandGroup>
          </CommandList>
          {clearable && value !== '' && typed === '' && (
            <div className="border-t p-1">
              <Button type="button" variant="ghost" className="w-full justify-start gap-2" onClick={() => choose('')}>
                <X className="h-4 w-4" />
                Limpar escolha
              </Button>
            </div>
          )}
          {onCreate && typed !== '' && !exists && (
            <div className="border-t p-1">
              <Button
                type="button"
                variant="ghost"
                className="w-full justify-start gap-2"
                disabled={creating || tooShort}
                onClick={create}
              >
                {creating ? <Loader2 className="h-4 w-4 animate-spin" /> : <Plus className="h-4 w-4" />}
                {tooShort ? 'Digite pelo menos 2 caracteres' : texts.create?.(typed) ?? `Criar “${typed}”`}
              </Button>
            </div>
          )}
        </Command>
      </PopoverContent>
    </Popover>
  );
}
