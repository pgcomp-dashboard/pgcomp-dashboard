import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import {
  Form,
  FormControl,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from '@/components/ui/form';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { CategoryPicker } from '@/features/awards/components/CategoryPicker';
import { GrantingTypePicker, GrantorPicker } from '@/features/awards/components/GrantingPickers';
import { PersonPicker } from '@/features/awards/components/PersonPicker';
import { useAwardPeople, useIsCreatingAwardOption } from '@/features/awards/hooks/useAwards';
import {
  ATTACHMENT_MAX_BYTES,
  asAwardDuplicate,
  awardFullName,
  Award,
  AwardCategory,
  AwardInput,
  AwardRecipientType,
  AwardScope,
  isToReview,
  RECIPIENT_TYPE_ENABLED,
  RECIPIENT_TYPE_LABEL,
  SCOPE_LABEL,
  SimilarAward,
} from '@/features/awards/types';
import useAuth from '@/hooks/auth';
import { useFormErrorToast } from '@/hooks/useFormErrorToast';
import { zodResolver } from '@hookform/resolvers/zod';
import { AlertTriangle, ClipboardCheck, Plus, Trash2 } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { FieldPath, useFieldArray, useForm } from 'react-hook-form';
import { ApiError } from '@/types/common';
import { Link } from 'react-router';
import { z } from 'zod';

const currentYear = new Date().getFullYear();

/** Quem não é admin precisa dar nome ao prêmio (é o que distingue prêmios parecidos). */
function buildSchema(titleRequired: boolean) {
  return z.object({
    title: z
      .string()
      .max(255, 'O nome do prêmio deve ter no máximo 255 caracteres')
      .refine((v) => !titleRequired || v.trim().length > 0, {
        message: 'Informe o nome do prêmio',
      }),
    granting_type_id: z.string(),
    grantor_id: z.string(),
    winners: z
      .array(
        z.object({
          linked: z.boolean(),
          user_id: z.number().nullable(),
          name: z.string(),
          recipient_type: z.enum([ 'professor', 'student', 'staff' ]),
        }),
      )
      .min(1, 'Informe pelo menos uma pessoa premiada')
      .max(20, 'No máximo 20 pessoas por prêmio'),
    year: z
      .string()
      .regex(/^\d{4}$/, 'Informe um ano com 4 dígitos')
      .refine((v) => Number(v) >= 1900 && Number(v) <= currentYear, {
        message: `O ano deve estar entre 1900 e ${currentYear}`,
      }),
    // Prêmio a revisar chega sem abrangência: o campo começa vazio e precisa ser escolhido.
    scope: z
      .string()
      .refine((v) => Object.keys(SCOPE_LABEL).includes(v), {
        message: 'Selecione a abrangência',
      }),
    category_id: z.string().min(1, 'Selecione uma categoria'),
    description: z.string().min(10, 'Descreva o prêmio em detalhes'),
    url: z
      .string()
      .refine((v) => v === '' || /^https?:\/\/\S+$/.test(v), {
        message: 'O link deve começar com http:// ou https://',
      }),
    remove_attachment: z.boolean(),
    attachment: z
      .instanceof(File)
      .nullable()
      .refine((f) => !f || f.size <= ATTACHMENT_MAX_BYTES, {
        message: 'O arquivo deve ter no máximo 10 MB',
      })
      .refine(
        (f) => !f || f.type === 'application/pdf' || f.type.startsWith('image/'),
        { message: 'Envie um PDF ou uma imagem' },
      ),
  }).superRefine((values, ctx) => {
    values.winners.forEach((winner, index) => {
      if (winner.linked && !winner.user_id) {
        ctx.addIssue({
          code: 'custom',
          path: [ 'winners', index, 'user_id' ],
          message: 'Escolha a pessoa premiada',
        });
      }
      if (!winner.linked && winner.name.trim().length < 2) {
        ctx.addIssue({
          code: 'custom',
          path: [ 'winners', index, 'name' ],
          message: 'Informe o nome completo da pessoa premiada',
        });
      }
    });
  });
}

export type AwardFormValues = z.infer<ReturnType<typeof buildSchema>>;
type WinnerValue = AwardFormValues['winners'][number];

const emptyWinner: WinnerValue = { linked: true, user_id: null, name: '', recipient_type: 'professor' };

const valuesOf = (award: Award): AwardFormValues => ({
  title: award.title ?? '',
  granting_type_id: String(award.granting_type_id ?? ''),
  grantor_id: String(award.grantor_id ?? ''),
  winners: award.winners.map((winner) => ({
    linked: !!winner.user_id,
    user_id: winner.user_id ?? null,
    name: winner.name,
    recipient_type: winner.recipient_type,
  })),
  year: String(award.year),
  scope: award.scope ?? '',
  category_id: award.category_id ? String(award.category_id) : '',
  description: award.description,
  url: award.url ?? '',
  remove_attachment: false,
  attachment: null,
});

const isSameWinner = (a: WinnerValue, b: WinnerValue) =>
  a.user_id && b.user_id
    ? a.user_id === b.user_id
    : a.name.trim().toLowerCase() === b.name.trim().toLowerCase();

/** O que foi digitado prevalece; o que ficou em branco vem do prêmio, e os premiados dos dois são somados. */
function mergeDraft(existing: AwardFormValues, draft: AwardFormValues): AwardFormValues {
  const typedWinners = draft.winners.filter((winner) => (winner.linked ? winner.user_id : winner.name.trim()));
  return {
    title: draft.title.trim() || existing.title,
    granting_type_id: draft.granting_type_id || existing.granting_type_id,
    grantor_id: draft.grantor_id || existing.grantor_id,
    winners: [
      ...typedWinners,
      ...existing.winners.filter((winner) => !typedWinners.some((typed) => isSameWinner(typed, winner))),
    ],
    year: draft.year || existing.year,
    scope: draft.scope || existing.scope,
    category_id: draft.category_id || existing.category_id,
    description: draft.description.trim() || existing.description,
    url: draft.url || existing.url,
    remove_attachment: false,
    attachment: draft.attachment,
  };
}

interface AwardFormProps {
  /** Prêmio em edição ou revisão; null no cadastro. */
  editing: Award | null;
  categories: AwardCategory[];
  /** Estado da lista de categorias, para o seletor mostrar carregando e erro. */
  categoriesStatus?: { isLoading: boolean; isError: boolean; refetch: () => unknown };
  onSave: (input: AwardInput) => Promise<void>;
  onSaved: () => void;
  onCancel: () => void;
  /** Troca o cadastro pela revisão do prêmio do Lattes que ele repetiria, levando o que foi digitado. */
  onReviewExisting?: (awardId: number, draft: AwardFormValues) => void;
  /** Se o usuário pode revisar o prêmio parecido; quem não é envolvido nele não pode. */
  canReviewExisting?: (awardId: number) => boolean;
  /** Dados digitados no cadastro que deu lugar a esta revisão. */
  draft?: AwardFormValues;
}

/** Campos do prêmio e avisos de duplicata, para a página de cadastro e a janela de edição. */
export function AwardForm({
  editing,
  categories,
  categoriesStatus,
  onSave,
  onSaved,
  onCancel,
  onReviewExisting,
  canReviewExisting,
  draft,
}: AwardFormProps) {
  const auth = useAuth();
  const isAdmin = !!auth?.isAdmin;
  const people = useAwardPeople(true);
  const creatingOption = useIsCreatingAwardOption();
  const reviewing = !!editing && isToReview(editing);
  const peopleList = useMemo(() => people.data ?? [], [ people.data ]);

  const schema = useMemo(() => buildSchema(!isAdmin), [ isAdmin ]);
  const initialValues = useMemo((): AwardFormValues => {
    if (editing) return draft ? mergeDraft(valuesOf(editing), draft) : valuesOf(editing);

    // Quem cadastra (sem ser admin) precisa estar entre os premiados: já vem na primeira linha.
    const me = auth?.user;
    const myType = me?.type === 'professor' || me?.type === 'student' ? me.type : null;
    return {
      title: '',
      granting_type_id: '',
      grantor_id: '',
      winners: [
        !isAdmin && me?.id && myType
          ? { linked: true, user_id: me.id, name: me.name, recipient_type: myType }
          : emptyWinner,
      ],
      year: String(currentYear),
      scope: 'national',
      category_id: '',
      description: '',
      url: '',
      remove_attachment: false,
      attachment: null,
    };
  }, [ editing, draft, auth?.user, isAdmin ]);
  // Sem os valores já na montagem, o Select da abrangência nasce vazio e descarta o valor que chega depois.
  const form = useForm<AwardFormValues>({ resolver: zodResolver(schema), defaultValues: initialValues });
  const winners = useFieldArray({ control: form.control, name: 'winners' });

  const [ duplicateOf, setDuplicateOf ] = useState<{ id: number; toReview: boolean } | null>(null);
  const [ similar, setSimilar ] = useState<{ awards: SimilarAward[]; input: AwardInput } | null>(null);
  const [ confirming, setConfirming ] = useState(false);

  useFormErrorToast(form.formState.errors);

  // O aviso fica no topo e o botão de salvar no fim: sem rolar, a recusa passa despercebida.
  const duplicateAlertRef = useRef<HTMLDivElement>(null);
  useEffect(() => {
    if (duplicateOf) duplicateAlertRef.current?.scrollIntoView({ block: 'center' });
  }, [ duplicateOf ]);

  useEffect(() => {
    setDuplicateOf(null);
    setSimilar(null);
    form.reset(initialValues);
  }, [ form, initialValues ]);

  const submit = async (input: AwardInput) => {
    setDuplicateOf(null);
    try {
      await onSave(input);
      setSimilar(null);
      onSaved();
    } catch (error) {
      const duplicate = asAwardDuplicate(error);
      if (duplicate?.kind === 'exact') {
        setDuplicateOf({ id: duplicate.duplicateOf, toReview: duplicate.toReview });
        setSimilar(null);
      }
      if (duplicate?.kind === 'similar') setSimilar({ awards: duplicate.similar, input });
      showServerFieldErrors(error);
      // Outros erros já viraram aviso no hook; o formulário fica aberto com o que foi digitado.
    }
  };

  /** 422 do servidor: cada mensagem vai para o campo dela (winners.0.name, award_category_id…). */
  const showServerFieldErrors = (error: unknown) => {
    const apiError = error as Partial<ApiError> | null;
    if (apiError?.code !== 422 || !apiError.fieldErrors) return;
    for (const [ apiField, messages ] of Object.entries(apiError.fieldErrors)) {
      const field = (apiField === 'award_category_id' ? 'category_id' : apiField) as FieldPath<AwardFormValues>;
      const known = field.startsWith('winners') || field in (form.getValues() ?? {});
      if (known) form.setError(field, { type: 'server', message: messages[0] });
    }
  };

  const handleSubmit = (values: AwardFormValues) =>
    submit({
      title: values.title.trim() || null,
      granting_type_id: Number(values.granting_type_id) || null,
      grantor_id: Number(values.grantor_id) || null,
      winners: values.winners.map((winner) => {
        if (winner.linked && winner.user_id) {
          const person = peopleList.find((p) => p.id === winner.user_id);
          return {
            user_id: winner.user_id,
            name: person?.name ?? winner.name,
            recipient_type: winner.recipient_type,
          };
        }
        return { user_id: null, name: winner.name.trim(), recipient_type: winner.recipient_type };
      }),
      year: Number(values.year),
      scope: values.scope as AwardScope,
      category_id: Number(values.category_id),
      description: values.description,
      url: values.url || null,
      attachment: values.attachment,
      remove_attachment: values.remove_attachment,
    });

  const canReview = (award: SimilarAward) =>
    !editing && award.to_review && !!onReviewExisting && !!canReviewExisting?.(award.id);
  const hasReviewableSimilar = !!similar?.awards.some(canReview);

  const locked = reviewing && (!!categoriesStatus?.isLoading || people.isLoading);

  const winnersError = form.formState.errors.winners?.message ?? form.formState.errors.winners?.root?.message;

  const chosenIds = (form.watch('winners') ?? [])
    .map((w) => w.user_id)
    .filter((id): id is number => id !== null);

  return (
    <>
      <Form {...form}>
        <form onSubmit={form.handleSubmit(handleSubmit)} className="space-y-4">
          {/* Na revisão, o formulário fica bloqueado até categorias e pessoas carregarem. */}
          <fieldset disabled={locked} aria-busy={locked} className="min-w-0 space-y-4 disabled:opacity-60">
            {duplicateOf !== null && (
              <div ref={duplicateAlertRef} role="alert" className="flex gap-2 rounded-md border border-destructive/50 bg-destructive/5 p-3 text-sm">
                <AlertTriangle className="h-4 w-4 shrink-0 text-destructive mt-0.5" />
                {duplicateOf.toReview ? (
                  <div className="space-y-2">
                    <p>Este prêmio já veio do seu Currículo Lattes e está em "A revisar".</p>
                    {onReviewExisting && (
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => onReviewExisting(duplicateOf.id, form.getValues())}
                      >
                        <ClipboardCheck className="h-4 w-4" />
                        Revisar o prêmio que já existe
                      </Button>
                    )}
                  </div>
                ) : (
                  <p>
                    Este prêmio já está registrado.{' '}
                    <Link to={`/portal/awards/all?premio=${duplicateOf.id}`} target="_blank" className="font-medium text-primary underline underline-offset-4">
                      Ver o prêmio registrado
                    </Link>
                    . Se você participa dele, ele já aparece em "Meus prêmios" ou em "Prêmios que podem ser seus".
                  </p>
                )}
              </div>
            )}

            <FormField
              control={form.control}
              name="title"
              render={({ field }) => (
                <FormItem>
                  <FormLabel>Nome do prêmio{isAdmin ? ' (opcional para a coordenação)' : ''}</FormLabel>
                  <FormControl>
                    <Input placeholder="Ex.: Best Paper" {...field} />
                  </FormControl>
                  <FormMessage />
                </FormItem>
              )}
            />

            <div className="grid grid-cols-1 items-end sm:grid-cols-2 gap-4">
              <FormField
                control={form.control}
                name="granting_type_id"
                render={({ field }) => (
                  <FormItem className="grid-cols-1">
                    <FormLabel>Forma de concessão (opcional)</FormLabel>
                    <GrantingTypePicker value={field.value ?? ''} onChange={field.onChange} enabled />
                    <FormMessage />
                  </FormItem>
                )}
              />
              <FormField
                control={form.control}
                name="grantor_id"
                render={({ field }) => (
                  <FormItem className="grid-cols-1">
                    <FormLabel>Concedido por (opcional)</FormLabel>
                    <GrantorPicker value={field.value ?? ''} onChange={field.onChange} enabled />
                    <FormMessage />
                  </FormItem>
                )}
              />
            </div>

            <div className="space-y-2">
              <FormLabel>Pessoas premiadas</FormLabel>
              {winnersError && <p role="alert" className="text-sm text-destructive">{winnersError}</p>}
              {winners.fields.map((field, index) => {
                const linked = form.watch(`winners.${index}.linked`);
                return (
                  <div key={field.id} className="space-y-2 rounded-md border p-3">
                    {linked ? (
                      <FormField
                        control={form.control}
                        name={`winners.${index}.user_id`}
                        render={({ field }) => (
                          <FormItem className="grid-cols-1">
                            <FormLabel>Docente ou discente</FormLabel>
                            <PersonPicker
                              people={peopleList}
                              value={field.value}
                              isLoading={people.isLoading}
                              isError={people.isError}
                              onRetry={() => people.refetch()}
                              excludeIds={chosenIds}
                              onChange={(person) => {
                                field.onChange(person.id);
                                form.setValue(`winners.${index}.name`, person.name);
                                form.setValue(`winners.${index}.recipient_type`, person.type);
                              }}
                              onUseNameOnly={(typedName) => {
                                form.setValue(`winners.${index}.linked`, false);
                                form.setValue(`winners.${index}.user_id`, null);
                                form.setValue(`winners.${index}.name`, typedName);
                              }}
                            />
                            <FormMessage />
                          </FormItem>
                        )}
                      />
                    ) : (
                      <div className="grid grid-cols-1 items-start gap-2 sm:grid-cols-2">
                        <FormField
                          control={form.control}
                          name={`winners.${index}.name`}
                          render={({ field }) => (
                            <FormItem>
                              <FormLabel>Nome completo</FormLabel>
                              <FormControl>
                                <Input placeholder="Informe o nome" {...field} />
                              </FormControl>
                              <FormMessage />
                            </FormItem>
                          )}
                        />
                        <FormField
                          control={form.control}
                          name={`winners.${index}.recipient_type`}
                          render={({ field }) => (
                            <FormItem>
                              <FormLabel>Vínculo</FormLabel>
                              <Select value={field.value} onValueChange={(v: AwardRecipientType) => field.onChange(v)}>
                                <FormControl>
                                  <SelectTrigger className="w-full">
                                    <SelectValue />
                                  </SelectTrigger>
                                </FormControl>
                                <SelectContent>
                                  {(Object.entries(RECIPIENT_TYPE_LABEL) as [ AwardRecipientType, string ][]).map(([ value, label ]) => (
                                    // Tipo desabilitado continua visível (e mantido em prêmios antigos), mas não pode ser escolhido.
                                    <SelectItem key={value} value={value} disabled={!RECIPIENT_TYPE_ENABLED[value]}>
                                      {label}
                                      {!RECIPIENT_TYPE_ENABLED[value] && ' (indisponível)'}
                                    </SelectItem>
                                  ))}
                                </SelectContent>
                              </Select>
                              <FormMessage />
                            </FormItem>
                          )}
                        />
                      </div>
                    )}

                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <FormField
                        control={form.control}
                        name={`winners.${index}.linked`}
                        render={({ field }) => (
                          <FormItem className="flex items-center gap-2">
                            <FormControl>
                              <Checkbox
                                className="min-h-0 min-w-0"
                                checked={!field.value}
                                onCheckedChange={(checked) => {
                                  field.onChange(checked !== true);
                                  if (checked === true) form.setValue(`winners.${index}.user_id`, null);
                                }}
                              />
                            </FormControl>
                            <FormLabel className="min-h-11 cursor-pointer font-normal leading-snug md:min-h-0">
                              Não tem conta no sistema (externo, técnico)
                            </FormLabel>
                            <FormMessage />
                          </FormItem>
                        )}
                      />
                      {winners.fields.length > 1 && (
                        <Button
                          type="button"
                          variant="ghost"
                          size="sm"
                          className="ml-auto text-destructive hover:text-destructive"
                          onClick={() => winners.remove(index)}
                        >
                          <Trash2 className="h-4 w-4" />
                          Remover
                        </Button>
                      )}
                    </div>
                  </div>
                );
              })}
              <Button
                type="button"
                variant="outline"
                size="sm"
                className="gap-2"
                disabled={winners.fields.length >= 20}
                onClick={() => winners.append(emptyWinner)}
              >
                <Plus className="h-4 w-4" />
                Adicionar pessoa premiada
              </Button>
            </div>

            <div className="grid grid-cols-1 items-start sm:grid-cols-2 gap-4">
              <FormField
                control={form.control}
                name="year"
                render={({ field }) => (
                  <FormItem>
                    <FormLabel>Ano do prêmio</FormLabel>
                    <FormControl>
                      <Input inputMode="numeric" maxLength={4} {...field} />
                    </FormControl>
                    <FormMessage />
                  </FormItem>
                )}
              />
              <FormField
                control={form.control}
                name="scope"
                render={({ field }) => (
                  <FormItem>
                    <FormLabel>Abrangência</FormLabel>
                    <Select value={field.value} onValueChange={field.onChange}>
                      <FormControl>
                        <SelectTrigger className="w-full">
                          <SelectValue placeholder="Selecione" />
                        </SelectTrigger>
                      </FormControl>
                      <SelectContent>
                        {Object.entries(SCOPE_LABEL).map(([ value, label ]) => (
                          <SelectItem key={value} value={value}>
                            {label}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                    <FormMessage />
                  </FormItem>
                )}
              />
            </div>
            <FormField
              control={form.control}
              name="category_id"
              render={({ field }) => (
                <FormItem className="grid-cols-1">
                  <FormLabel>Categoria</FormLabel>
                  <CategoryPicker
                    categories={categories}
                    value={field.value}
                    onChange={field.onChange}
                    isLoading={categoriesStatus?.isLoading}
                    isError={categoriesStatus?.isError}
                    onRetry={() => categoriesStatus?.refetch()}
                  />
                  <FormMessage />
                </FormItem>
              )}
            />
            <FormField
              control={form.control}
              name="description"
              render={({ field }) => (
                <FormItem>
                  <FormLabel>Descrição do prêmio</FormLabel>
                  <FormControl>
                    <Textarea rows={4} {...field} />
                  </FormControl>
                  <FormMessage />
                </FormItem>
              )}
            />
            <FormField
              control={form.control}
              name="url"
              render={({ field }) => (
                <FormItem>
                  <FormLabel>Link para o prêmio (URL) — opcional</FormLabel>
                  <FormControl>
                    <Input placeholder="https://" {...field} />
                  </FormControl>
                  <FormMessage />
                </FormItem>
              )}
            />
            <FormField
              control={form.control}
              name="attachment"
              render={({ field: { onChange, ref, name, onBlur } }) => (
                <FormItem>
                  <FormLabel className="leading-snug sm:leading-none">Comprovante — opcional (PDF ou imagem, até 10 MB)</FormLabel>
                  <FormControl>
                    <Input
                      type="file"
                      className="sm:py-1"
                      accept="application/pdf,image/*"
                      ref={ref}
                      name={name}
                      onBlur={onBlur}
                      onChange={(e) => onChange(e.target.files?.[0] ?? null)}
                    />
                  </FormControl>
                  {editing?.attachment_name && (
                    <p className="text-xs text-muted-foreground">
                      Arquivo atual: {editing.attachment_name}. Enviar outro arquivo o substitui.
                    </p>
                  )}
                  <FormMessage />
                </FormItem>
              )}
            />
            {editing?.attachment_name && (
              <FormField
                control={form.control}
                name="remove_attachment"
                render={({ field }) => (
                  <FormItem className="flex flex-row items-center gap-2">
                    <FormControl>
                      <Checkbox
                        className="min-h-0 min-w-0"
                        checked={field.value}
                        onCheckedChange={(checked) => field.onChange(checked === true)}
                      />
                    </FormControl>
                    <FormLabel className="min-h-11 cursor-pointer font-normal leading-snug md:min-h-0">Remover o arquivo atual</FormLabel>
                    <FormMessage />
                  </FormItem>
                )}
              />
            )}
          </fieldset>
          <div className="flex flex-col-reverse gap-2 pt-4 sm:flex-row sm:justify-end">
            <Button
              variant="outline"
              type="button"
              onClick={onCancel}
              disabled={form.formState.isSubmitting}
            >
              Cancelar
            </Button>
            <Button type="submit" disabled={form.formState.isSubmitting || locked || creatingOption}>
              {form.formState.isSubmitting ? 'Salvando…' : reviewing ? 'Confirmar prêmio' : 'Salvar'}
            </Button>
          </div>
        </form>
      </Form>

      <AlertDialog open={similar !== null} onOpenChange={(next) => !next && setSimilar(null)}>
        <AlertDialogContent className="max-h-[90vh] grid-rows-[auto_minmax(0,1fr)_auto]">
          <AlertDialogHeader>
            <AlertDialogTitle>Já existe um prêmio parecido</AlertDialogTitle>
            <AlertDialogDescription>
              Mesmo ano, pelo menos uma pessoa em comum e a mesma categoria ou o mesmo nome.{' '}
              {hasReviewableSimilar
                ? 'Se for o mesmo prêmio, revise o que já existe em vez de cadastrar outro.'
                : 'Se for o mesmo prêmio, cancele: ele já está registrado.'}{' '}
              Se for outro prêmio, confirme.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <ul className="space-y-2 overflow-y-auto text-sm">
            {similar?.awards.map((award) => (
              <li key={award.id} className="rounded-md border p-2">
                <p className="font-medium">{awardFullName(award) ?? 'Prêmio sem nome'}</p>
                <p className="text-muted-foreground">
                  {award.to_review ? 'A revisar, veio do Lattes' : award.category_name} · {award.year}
                </p>
                <p>{award.winners.map((w) => w.name).join(', ')}</p>
                {canReview(award) && (
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="mt-2"
                    disabled={confirming}
                    onClick={() => {
                      setSimilar(null);
                      onReviewExisting?.(award.id, form.getValues());
                    }}
                  >
                    <ClipboardCheck className="h-4 w-4" />
                    É este, revisar
                  </Button>
                )}
              </li>
            ))}
          </ul>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={confirming}>Cancelar</AlertDialogCancel>
            <AlertDialogAction
              disabled={confirming}
              onClick={async (event) => {
                event.preventDefault();
                if (!similar) return;
                setConfirming(true);
                await submit({ ...similar.input, confirm_similar: true });
                setConfirming(false);
              }}
            >
              {confirming ? 'Salvando…' : 'É outro prêmio'}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  );
}
