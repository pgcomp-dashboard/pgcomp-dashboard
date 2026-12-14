import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { ComboField } from '@/features/alumni/components/ComboField';
import { AlumniAnswer, AlumniField, isBlank } from '@/features/alumni/types';
import { cn } from '@/lib/utils';
import * as RadioGroupPrimitive from '@radix-ui/react-radio-group';
import { Fragment, ReactNode } from 'react';

const OTHER = '__other__';
const SCALE = Array.from({ length: 11 }, (_, n) => n);

interface SurveyFieldProps {
  field: AlumniField;
  value: AlumniAnswer;
  error?: string;
  onChange: (value: AlumniAnswer) => void;
}

/** Texto de ajuda com os endereços clicáveis. */
function Help({ id, text }: { id: string; text: string }) {
  return (
    <p id={id} className="text-sm text-muted-foreground">
      {text.split(/(https?:\/\/\S+)/).map((part, index) =>
        part.startsWith('http') ? (
          <a key={index} href={part} target="_blank" rel="noopener noreferrer" className="text-primary underline underline-offset-4">
            {part}
          </a>
        ) : (
          <Fragment key={index}>{part}</Fragment>
        ),
      )}
    </p>
  );
}

function Option({ id, children, control }: { id: string; children: ReactNode; control: ReactNode }) {
  return (
    <div className="flex items-center gap-2.5">
      {control}
      <label htmlFor={id} className="cursor-pointer text-sm leading-snug">
        {children}
      </label>
    </div>
  );
}

/** Uma pergunta do formulário de egressos, conforme o tipo do campo. */
export function SurveyField({ field, value, error, onChange }: SurveyFieldProps) {
  const id = `q-${field.key}`;
  const labelId = `${id}-label`;
  const describedBy = [ field.help && `${id}-help`, error && `${id}-error` ].filter(Boolean).join(' ') || undefined;
  const options = field.options ?? [];
  const aria = { 'aria-labelledby': labelId, 'aria-describedby': describedBy, 'aria-invalid': !!error };
  // Só perguntas opcionais deixam desmarcar; em campo de texto basta apagar.
  const clearable = !field.required && !isBlank(value) && [ 'choice', 'select', 'combo', 'scale' ].includes(field.type);

  let control: ReactNode;
  if (field.type === 'text' || field.type === 'email') {
    control = (
      <Input
        id={id}
        type={field.type}
        autoComplete={field.key === 'full_name' ? 'name' : field.type === 'email' ? 'email' : 'off'}
        maxLength={255}
        value={(value as string) ?? ''}
        onChange={(event) => onChange(event.target.value)}
        className="max-w-xl"
        {...aria}
      />
    );
  } else if (field.type === 'year') {
    control = (
      <Input
        id={id}
        type="number"
        inputMode="numeric"
        min={1970}
        max={new Date().getFullYear()}
        placeholder="aaaa"
        value={value === null ? '' : String(value)}
        onChange={(event) => onChange(event.target.value === '' ? null : Number(event.target.value))}
        className="w-28"
        {...aria}
      />
    );
  } else if (field.type === 'choice') {
    // Texto livre: qualquer valor fora das opções ("" = "Outro" marcado e ainda não descrito).
    const isOther = !!field.other && typeof value === 'string' && !options.includes(value);
    control = (
      <RadioGroup
        id={id}
        value={isOther ? OTHER : ((value as string) ?? '')}
        onValueChange={(next) => onChange(next === OTHER ? '' : next)}
        className="gap-2.5"
        {...aria}
      >
        {options.map((option) => (
          <Option key={option} id={`${id}-${option}`} control={<RadioGroupItem id={`${id}-${option}`} value={option} />}>
            {option}
          </Option>
        ))}
        {field.other && (
          <div className="flex flex-wrap items-center gap-2.5">
            <Option id={`${id}-other`} control={<RadioGroupItem id={`${id}-other`} value={OTHER} />}>
              Outro:
            </Option>
            {isOther && (
              <Input
                autoFocus
                aria-label={`${field.label} Outro`}
                maxLength={255}
                value={value as string}
                onChange={(event) => onChange(event.target.value)}
                className="h-8 w-64 max-w-full"
              />
            )}
          </div>
        )}
      </RadioGroup>
    );
  } else if (field.type === 'select') {
    control = (
      // A chave remonta o Select ao limpar: o Radix não volta ao placeholder com value "".
      <Select key={isBlank(value) ? 'empty' : 'set'} value={(value as string) ?? undefined} onValueChange={onChange}>
        <SelectTrigger id={id} className="w-full max-w-xl" {...aria}>
          <SelectValue placeholder="Escolher" />
        </SelectTrigger>
        <SelectContent className="max-h-72">
          {options.map((option) => (
            <SelectItem key={option} value={option}>
              {option}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
    );
  } else if (field.type === 'combo') {
    control = <ComboField id={id} options={options} value={(value as string) ?? null} onChange={onChange} {...aria} />;
  } else if (field.type === 'multi') {
    const selected = (value as string[] | null) ?? [];
    control = (
      <div id={id} role="group" className="grid grid-cols-2 gap-2.5 sm:grid-cols-3" {...aria}>
        {options.map((option) => (
          <Option
            key={option}
            id={`${id}-${option}`}
            control={
              <Checkbox
                id={`${id}-${option}`}
                checked={selected.includes(option)}
                onCheckedChange={(checked) =>
                  // Mantém a ordem do formulário, não a ordem dos cliques.
                  onChange(options.filter((o) => (o === option ? checked === true : selected.includes(o))))
                }
              />
            }
          >
            {option}
          </Option>
        ))}
      </div>
    );
  } else {
    control = (
      <div className="flex flex-col gap-1.5">
        <RadioGroupPrimitive.Root
          id={id}
          value={value === null ? '' : String(value)}
          onValueChange={(next) => onChange(Number(next))}
          className="flex flex-wrap gap-1.5"
          {...aria}
        >
          {SCALE.map((n) => (
            <RadioGroupPrimitive.Item
              key={n}
              value={String(n)}
              aria-label={String(n)}
              className={cn(
                'size-9 rounded-md border text-sm font-medium tabular-nums outline-none transition-colors hover:bg-muted',
                'focus-visible:ring-[3px] focus-visible:ring-ring/50',
                'data-[state=checked]:border-primary data-[state=checked]:bg-primary data-[state=checked]:text-primary-foreground',
              )}
            >
              {n}
            </RadioGroupPrimitive.Item>
          ))}
        </RadioGroupPrimitive.Root>
        <div className="flex max-w-[30.5rem] justify-between text-xs text-muted-foreground">
          <span>0 · {field.low}</span>
          <span>{field.high} · 10</span>
        </div>
      </div>
    );
  }

  return (
    <div className="flex flex-col gap-2.5" data-field={field.key}>
      <div className="flex flex-col gap-1">
        <label id={labelId} htmlFor={field.type === 'text' || field.type === 'email' || field.type === 'year' ? id : undefined} className="font-medium leading-snug">
          {field.label}
          {field.required ? (
            <span className="text-destructive" aria-hidden="true"> *</span>
          ) : (
            <span className="font-normal text-muted-foreground"> (opcional)</span>
          )}
        </label>
        {field.help && <Help id={`${id}-help`} text={field.help} />}
      </div>
      {control}
      {clearable && (
        <button type="button" onClick={() => onChange(null)} className="self-start text-xs text-muted-foreground underline underline-offset-4 hover:text-foreground">
          Limpar resposta
        </button>
      )}
      {error && (
        <p id={`${id}-error`} role="alert" className="text-sm text-destructive">
          {error}
        </p>
      )}
    </div>
  );
}
