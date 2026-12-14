import { Button } from '@/components/ui/button';
import { SurveyField } from '@/features/alumni/components/SurveyField';
import { useAlumniForm, useAlumniPrefill } from '@/features/alumni/hooks/useAlumni';
import {
  AlumniAnswer,
  AlumniAnswers,
  AlumniField,
  AlumniSurveySchema,
  applies,
  isBlank,
  visibleFields,
} from '@/features/alumni/types';
import { ErrorNotice } from '@/features/defense-requests/components/ErrorNotice';
import { parseApiError } from '@/services/http-client';
import { alumniService } from '@/services/modules/alumni.service';
import { ApiError } from '@/types/common';
import { useMutation } from '@tanstack/react-query';
import { CheckCircle2, Loader2 } from 'lucide-react';
import { FormEvent, useEffect, useRef, useState } from 'react';

const FALLBACK_TITLE = 'Egressos PGCOMP';
const draftKey = (version: number) => `alumni-survey-draft-v${version}`;

/** O formulário é longo: o que foi respondido sobrevive a um recarregar da aba (e some ao fechá-la). */
function loadDraft(version: number): AlumniAnswers {
  try {
    return JSON.parse(sessionStorage.getItem(draftKey(version)) ?? '{}');
  } catch {
    return {};
  }
}

function checkField(field: AlumniField, answers: AlumniAnswers): string | undefined {
  const value = answers[field.key];
  if (isBlank(value)) {
    // "Outro" marcado sem descrever conta como resposta vazia.
    if (value === '' && field.other) return 'Descreva a opção “Outro” ou escolha outra resposta.';
    return field.required ? 'Responda a esta pergunta.' : undefined;
  }
  if (field.type === 'email' && !/^\S+@\S+\.\S+$/.test(String(value))) return 'Informe um e-mail válido.';
  if (field.key === 'ufba_email' && !/@([a-z0-9-]+\.)*ufba\.br$/i.test(String(value))) {
    return 'Informe o seu e-mail da UFBA (termina em ufba.br).';
  }
  if (field.type === 'year') {
    const year = Number(value);
    const current = new Date().getFullYear();
    if (!Number.isInteger(year) || year < 1970 || year > current) return `Informe um ano entre 1970 e ${current}.`;
    if (field.key === 'end_year' && Number(answers.start_year) > year) return 'O ano de fim não pode ser anterior ao ano de início.';
  }
  return undefined;
}

function SurveyForm({ schema, onDone }: { schema: AlumniSurveySchema; onDone: () => void }) {
  const [ answers, setAnswers ] = useState<AlumniAnswers>(() => loadDraft(schema.version));
  const [ errors, setErrors ] = useState<Record<string, string>>({});
  const [ failure, setFailure ] = useState<string | null>(null);
  const formRef = useRef<HTMLFormElement>(null);

  // Ninguém digita o que o portal já sabe. Só entra em pergunta ainda sem resposta:
  // o que a pessoa já escreveu (ou tem no rascunho) nunca é trocado.
  const prefill = useAlumniPrefill();
  const [ prefilled, setPrefilled ] = useState<string[]>([]);
  const applied = useRef(false);
  useEffect(() => {
    if (!prefill.data || applied.current) return;
    applied.current = true;
    const known = new Set(schema.sections.flatMap((section) => section.fields.map((field) => field.key)));
    const fresh = Object.entries(prefill.data).filter(([ key ]) => known.has(key) && isBlank(answers[key]));
    if (fresh.length === 0) return;
    setAnswers((current) => ({ ...current, ...Object.fromEntries(fresh.filter(([ key ]) => isBlank(current[key]))) }));
    setPrefilled(fresh.map(([ key ]) => key));
  }, [ prefill.data, schema, answers ]);

  useEffect(() => {
    try {
      sessionStorage.setItem(draftKey(schema.version), JSON.stringify(answers));
    } catch {
      // Sem sessionStorage (navegação privada restrita): o formulário segue funcionando.
    }
  }, [ answers, schema.version ]);

  const submit = useMutation({ mutationFn: alumniService.submit });

  const setAnswer = (key: string, value: AlumniAnswer) => {
    setAnswers((current) => ({ ...current, [key]: value }));
    setErrors((current) => Object.fromEntries(Object.entries(current).filter(([ field ]) => field !== key)));
  };

  const showErrors = (found: Record<string, string>) => {
    setErrors(found);
    const first = visibleFields(schema, answers).find((field) => found[field.key]);
    if (!first) return;
    // Depois do render: a mensagem de erro já está na tela quando a pergunta ganha foco.
    requestAnimationFrame(() => {
      const question = formRef.current?.querySelector<HTMLElement>(`[data-field="${first.key}"]`);
      question?.scrollIntoView({ behavior: 'smooth', block: 'center' });
      question?.querySelector<HTMLElement>('input, button')?.focus({ preventScroll: true });
    });
  };

  const onSubmit = async (event: FormEvent) => {
    event.preventDefault();
    setFailure(null);
    const fields = visibleFields(schema, answers);
    const found = Object.fromEntries(
      fields.flatMap((field) => {
        const message = checkField(field, answers);
        return message ? [ [ field.key, message ] ] : [];
      }),
    );
    if (Object.keys(found).length > 0) return showErrors(found);

    // Só o que está na tela é enviado (o servidor descarta o resto de qualquer forma).
    const data = Object.fromEntries(fields.map((field) => [ field.key, answers[field.key] ?? null ]));
    try {
      await submit.mutateAsync({ data });
      sessionStorage.removeItem(draftKey(schema.version));
      onDone();
    } catch (error) {
      const fieldErrors = (error as ApiError).fieldErrors;
      if (fieldErrors) {
        // "data.roles.1" → "roles"
        showErrors(Object.fromEntries(Object.entries(fieldErrors).map(([ path, messages ]) => [ path.split('.')[1], messages[0] ])));
      } else {
        setFailure(parseApiError(error));
      }
    }
  };

  const errorCount = Object.keys(errors).length;

  return (
    <form ref={formRef} onSubmit={onSubmit} noValidate className="flex max-w-3xl flex-col gap-10">
      <p className="text-sm text-muted-foreground">
        Perguntas com <span className="text-destructive">*</span> são obrigatórias.
        {prefilled.length > 0 && <span role="status"> Algumas respostas já vieram do seu cadastro no portal: confira.</span>}
      </p>

      {schema.sections
        .filter((section) => applies(section, answers))
        .map((section) => (
          <section key={section.key} aria-labelledby={`section-${section.key}`} className="flex flex-col gap-6">
            <div className="border-b pb-3">
              <h2 id={`section-${section.key}`} className="text-xl font-semibold tracking-tight">
                {section.title}
              </h2>
              {section.help && <p className="mt-1 text-sm text-muted-foreground">{section.help}</p>}
            </div>
            {section.fields
              .filter((field) => applies(field, answers))
              .map((field) => (
                <SurveyField
                  key={field.key}
                  field={field}
                  value={answers[field.key] ?? null}
                  error={errors[field.key]}
                  onChange={(value) => setAnswer(field.key, value)}
                />
              ))}
          </section>
        ))}

      <div className="flex flex-col gap-4 border-t pt-6">
        {errorCount > 0 && (
          <ErrorNotice title={errorCount === 1 ? 'Falta corrigir 1 resposta.' : `Falta corrigir ${errorCount} respostas.`}>
            <p>As perguntas com problema estão marcadas em vermelho.</p>
          </ErrorNotice>
        )}
        {failure && (
          <ErrorNotice title="Não foi possível enviar sua resposta.">
            <p>{failure}</p>
          </ErrorNotice>
        )}
        <p className="text-sm text-muted-foreground">Suas respostas ficam visíveis apenas para a coordenação do PGCOMP.</p>
        <Button type="submit" size="lg" disabled={submit.isPending} className="self-start">
          {submit.isPending && <Loader2 className="h-4 w-4 animate-spin" />}
          Enviar respostas
        </Button>
      </div>
    </form>
  );
}

/** Área do usuário: formulário de acompanhamento de egressos do programa. */
export default function AlumniSurveyPage() {
  const { data: schema, isLoading, isError, refetch } = useAlumniForm();
  const [ done, setDone ] = useState(false);

  useEffect(() => {
    if (done) window.scrollTo({ top: 0 });
  }, [ done ]);

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-2xl sm:text-3xl font-bold tracking-tight">{schema?.title ?? FALLBACK_TITLE}</h1>
        <p className="text-muted-foreground">{done ? 'Obrigado por contribuir com o programa.' : (schema?.description ?? '')}</p>
      </header>
      {done ? (
        <div role="status" className="flex max-w-3xl items-start gap-3 rounded-lg border p-6">
          <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0 text-emerald-600" />
          <div className="space-y-1">
            <h2 className="text-lg font-semibold">Resposta registrada</h2>
            <p className="text-muted-foreground">
              Recebemos suas respostas. Se algo mudar na sua trajetória, você pode responder de novo: vale a resposta mais recente.
            </p>
          </div>
        </div>
      ) : isError ? (
        <ErrorNotice title="Não foi possível carregar o formulário." actions={<Button variant="outline" size="sm" onClick={() => refetch()}>Tentar de novo</Button>} />
      ) : isLoading || !schema ? (
        <p className="text-muted-foreground">Carregando formulário...</p>
      ) : (
        <SurveyForm schema={schema} onDone={() => setDone(true)} />
      )}
    </div>
  );
}
