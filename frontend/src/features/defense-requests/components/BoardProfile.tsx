import { useState, type ReactNode } from 'react';
import { CalendarDays, ChevronDown } from 'lucide-react';
import { Tabs, TabsList, TabsTrigger, TabsContent } from '@/components/ui/tabs';
import { AnswersSummary } from './AnswersSummary';
import {
  type DefenseAnswers,
  type DefenseForm,
  type DefenseRequest,
} from '../types';

interface HeaderProps {
  title: string;
  kind: string;
  status: ReactNode;
  student: string;
  advisor: string;
  coAdvisor?: string;
  date?: string;
  time?: string;
  dateLabel?: string;
  note?: string;
}

export function BoardHeader({
  title,
  kind,
  status,
  student,
  advisor,
  coAdvisor,
  date,
  time,
  dateLabel = 'Sessão prevista',
  note,
}: HeaderProps) {
  return (
    <header className="overflow-hidden rounded-xl border bg-card">
      <div className="space-y-4 px-5 py-6 sm:px-8">
        <div className="flex flex-wrap items-center gap-3">
          <span className="text-xs font-semibold tracking-wide text-teal-800 dark:text-teal-300">
            {kind}
          </span>
          {status}
        </div>
        <h1 className="max-w-[38ch] break-words font-serif text-3xl font-medium leading-[1.12] tracking-tight sm:text-4xl">
          {title || 'Título não informado'}
        </h1>
      </div>
      <dl className="grid gap-4 border-t bg-muted/35 px-5 py-4 sm:grid-cols-3 sm:px-8">
        <div>
          <dt className="text-xs text-muted-foreground">Discente</dt>
          <dd className="mt-1 font-medium">{student || 'Não informado'}</dd>
        </div>
        <div>
          <dt className="text-xs text-muted-foreground">Orientação</dt>
          <dd className="mt-1 font-medium">{advisor || 'Não informada'}</dd>
          {coAdvisor && (
            <dd className="text-sm text-muted-foreground">
              Coorientação · {coAdvisor}
            </dd>
          )}
        </div>
        <div>
          <dt className="flex items-center gap-1.5 text-xs text-muted-foreground">
            <CalendarDays size={14} />
            {dateLabel}
          </dt>
          <dd className="mt-1 font-medium">
            {date || 'Data a conferir'}
            {time && ' · ' + time.slice(0, 5)}
          </dd>
        </div>
      </dl>
      {note && (
        <p className="border-t px-5 py-2 text-xs text-muted-foreground sm:px-8">
          {note}
        </p>
      )}
    </header>
  );
}

function ReadingBlock({ heading, value }: { heading: string; value: string }) {
  const [ open, setOpen ] = useState(false);
  if (!value) return null;
  const long = value.length > 580;
  return (
    <section className="space-y-2">
      <h3 className="text-lg font-semibold">{heading}</h3>
      <p
        className={
          'max-w-[72ch] whitespace-pre-line break-words text-[15px] leading-7 ' +
          (long && !open ? 'line-clamp-5' : '')
        }
      >
        {value}
      </p>
      {long && (
        <button
          type="button"
          aria-expanded={open}
          onClick={() => setOpen(!open)}
          className="inline-flex items-center gap-1 text-sm font-semibold text-teal-800 hover:underline dark:text-teal-300"
        >
          {open ? 'Recolher' : 'Ler ' + heading.toLowerCase() + ' completo'}
          <ChevronDown size={15} className={open ? 'rotate-180' : ''} />
        </button>
      )}
    </section>
  );
}

export function BoardSections({
  form,
  answers,
  request,
}: {
  form: DefenseForm;
  answers: DefenseAnswers;
  request: DefenseRequest;
}) {
  const shown = new Set([
    'title',
    'student_name',
    'advisor',
    'co_advisor',
    'date',
    'time',
    'abstract',
    'impacts',
    'keywords',
  ]);
  const rest = form.fields.filter((f) => !shown.has(f.key));
  const groups = [
    {
      key: 'members',
      label: 'Banca examinadora',
      fields: rest.filter((f) => f.type === 'member'),
    },
    {
      key: 'confirm',
      label: 'Confirmações',
      fields: rest.filter(
        (f) =>
          f.type === 'confirm' && (!request.submitted_at || f.key in answers),
      ),
    },
    {
      key: 'other',
      label: 'Outras respostas',
      fields: rest.filter((f) => f.type !== 'confirm' && f.type !== 'member'),
    },
  ].filter((g) => g.fields.length);
  const keywords = String(answers.keywords || '')
    .split(/[;,]/)
    .map((x) => x.trim())
    .filter(Boolean);
  return (
    <Tabs defaultValue="work" className="space-y-4">
      <div className="overflow-x-auto border-b">
        <TabsList className="h-auto w-max gap-1 bg-transparent pb-2">
          <TabsTrigger value="work">Trabalho</TabsTrigger>
          {groups.map((g) => (
            <TabsTrigger key={g.key} value={g.key}>
              {g.label}
            </TabsTrigger>
          ))}
        </TabsList>
      </div>
      <TabsContent
        value="work"
        className="space-y-6 rounded-xl border bg-card p-5 sm:p-7"
      >
        <ReadingBlock heading="Resumo" value={String(answers.abstract || '')} />
        {keywords.length > 0 && (
          <section>
            <h3 className="mb-2 text-sm font-semibold">Palavras-chave</h3>
            <ul className="flex flex-wrap gap-2">
              {keywords.map((k, i) => (
                <li key={i} className="rounded-md bg-muted px-2.5 py-1 text-sm">
                  {k}
                </li>
              ))}
            </ul>
          </section>
        )}
        <ReadingBlock
          heading="Impactos"
          value={String(answers.impacts || '')}
        />
        {!answers.abstract && !answers.impacts && !keywords.length && (
          <p className="text-sm text-muted-foreground">
            Resumo, palavras-chave e impactos ainda não informados.
          </p>
        )}
      </TabsContent>
      {groups.map((g) => (
        <TabsContent
          key={g.key}
          value={g.key}
          className="rounded-xl border bg-card p-5 sm:p-7"
        >
          <AnswersSummary
            form={{ ...form, fields: g.fields }}
            answers={answers}
            labels={request.confirmation_labels}
            sent={!!request.submitted_at}
            hideEmptyOptional
          />
        </TabsContent>
      ))}
    </Tabs>
  );
}
