import { BoardHeader } from '@/features/defense-requests/components/BoardProfile';
import useAuth from '@/hooks/auth';
import { useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, CalendarDays, UsersRound } from 'lucide-react';
import { toast } from 'sonner';
import { apiClient, parseApiError } from '@/services/http-client';
import { Button } from '@/components/ui/button';
import {
  useAllDefenseRequests,
  useDefenseRequestForms,
  useDefenseRequestForEditing,
  useSaveDefenseRequest,
} from '@/features/defense-requests/hooks/useDefenseRequests';
import { DefenseRequestDetailsDialog } from '@/features/defense-requests/components/DefenseRequestDetailsDialog';
import { DefenseRequestWizard } from '@/features/defense-requests/components/DefenseRequestWizard';
import {
  formatDay,
  labels,
  type Kind,
} from '@/features/defense-requests/board-labels';

type Member = {
  role: string;
  slot: number;
  name_affiliation: string | null;
  profile: string | null;
  orcid?: string | null;
};
type Detail = {
  source?: {
    request_id: number | null;
    portal_date: string;
    form_date: string;
  } | null;
  record: {
    kind: Kind;
    submitted_at: string;
    student_id: number | null;
    student_name: string;
    title: string;
    advisor: string;
    abstract: string;
    scheduled_date: string | null;
    suggested_date: string | null;
    defense_date: string | null;
    composition_unconfirmed: number;
    bucket: 'active' | 'archived';
    fingerprint: string;
    review_version: number;
    edit_version: number | null;
  };
  fields: {
    members: Member[];
    time: string | null;
    pending: string[];
    composition_confirmed: boolean;
  };
  students: { id: number; name: string; registration: string | null }[];
  versions: {
    row: number;
    stamp: string;
    members: Member[];
    questions: { label: string; answer: unknown; original: unknown }[];
  }[];
};
const control =
  'mt-1 block w-full rounded-md border bg-background px-3 py-2 text-sm';
const section = 'space-y-4 rounded-lg border bg-card p-5';
const text = (value: unknown) =>
  value === null || value === '' ? 'Sem resposta' : String(value);
const fieldLabel = 'text-sm font-medium';

export default function BoardDetailPage() {
  const { family = '', ref = '' } = useParams();
  const [ params ] = useSearchParams();
  const back = '/admin/defense-requests?' + params.toString();
  return (
    <main className="mx-auto max-w-5xl space-y-5 pb-12">
      <Link
        className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:underline"
        to={back}
      >
        <ArrowLeft size={16} /> Solicitações de banca
      </Link>
      {family === 'portal' ? (
        <NativeDetail id={Number(ref)} back={back} />
      ) : (
        <ReviewPage
          path={
            '/api/admin/board-register/' +
            family +
            '/' +
            encodeURIComponent(ref)
          }
          back={back}
        />
      )}
    </main>
  );
}
function NativeDetail({ id, back }: { id: number; back: string }) {
  const auth = useAuth();
  const all = useAllDefenseRequests();
  const query = useDefenseRequestForEditing('admin', id, true);
  const forms = useDefenseRequestForms();
  const save = useSaveDefenseRequest('admin');
  const [ editing, setEditing ] = useState(false);
  const nav = useNavigate();
  if (query.isError || forms.isError)
    return <p>Não foi possível abrir esta solicitação.</p>;
  if (!query.data || !forms.data) return <p>Carregando ficha…</p>;
  const r = query.data;
  return (
    <>
      {editing && (
        <h1 className="text-2xl font-semibold">
          {String(r.answers.title || r.type_label)}
        </h1>
      )}
      {editing ? (
        <DefenseRequestWizard
          key={r.id}
          forms={forms.data}
          persona={r.my_role ?? 'admin'}
          reviewing={r}
          me={{ id: auth?.user?.id ?? 0, name: auth?.user?.name ?? '' }}
          existing={all.requests}
          onViewExisting={(other) =>
            nav('/admin/defense-requests/portal/' + other.id)
          }
          onReload={() => query.refetch()}
          onDiscardDraft={() => setEditing(false)}
          onStale={(msg) => {
            toast.error(msg);
            query.refetch();
            setEditing(false);
          }}
          isSubmitting={save.isPending}
          onCancel={() => setEditing(false)}
          onSave={async (input) => {
            const updated = await save.mutateAsync({ id: r.id, ...input });
            await query.refetch();
            setEditing(false);
            return updated;
          }}
        />
      ) : (
        <DefenseRequestDetailsDialog
          inline
          request={r}
          scope="admin"
          forms={forms.data}
          onEdit={() => setEditing(true)}
          onOpenChange={(open) => {
            if (!open) nav(back);
          }}
        />
      )}
    </>
  );
}
function ReviewPage({ path, back }: { path: string; back: string }) {
  const query = useQuery({
    queryKey: [ 'board-detail', path ],
    queryFn: () => apiClient.get<Detail>(path),
  });
  if (query.isError)
    return (
      <Button onClick={() => query.refetch()}>
        Tentar abrir a ficha novamente
      </Button>
    );
  if (!query.data) return <p>Carregando ficha…</p>;
  return (
    <ReviewForm
      key={
        path +
        ':' +
        query.data.record.review_version +
        ':' +
        query.data.record.edit_version
      }
      data={query.data}
      path={path}
      back={back}
    />
  );
}
function ReviewForm({
  data,
  path,
  back,
}: {
  data: Detail;
  path: string;
  back: string;
}) {
  const { record: r, fields } = data;
  const client = useQueryClient();
  const nav = useNavigate();
  const [ studentFilter, setStudentFilter ] = useState('');
  const [ student, setStudent ] = useState(String(r.student_id ?? ''));
  const [ date, setDate ] = useState(r.scheduled_date ?? '');
  const [ time, setTime ] = useState(fields.time?.slice(0, 5) ?? '');
  const [ members, setMembers ] = useState(fields.members);
  const [ confirmed, setConfirmed ] = useState(fields.composition_confirmed);
  const edit = (
    index: number,
    key: 'name_affiliation' | 'profile' | 'orcid',
    value: string,
  ) => {
    setMembers((old) =>
      old.map((m, i) => (i === index ? { ...m, [key]: value || null } : m)),
    );
    if (key === 'name_affiliation') setConfirmed(false);
  };
  const save = useMutation({
    mutationFn: () =>
      apiClient.put<Detail>(path, {
        fingerprint: r.fingerprint,
        edit_version: r.edit_version ?? 0,
        review_version: r.review_version ?? 0,
        student_id: student ? Number(student) : null,
        date: date || null,
        time: time || null,
        composition_confirmed: confirmed,
        members,
      }),
    onSuccess: (result) => {
      client.setQueryData([ 'board-detail', path ], result);
      client.invalidateQueries({ queryKey: [ 'defense-requests', 'board-register' ] });
      toast.success('Conferência salva.');
    },
    onError: (e) => toast.error(parseApiError(e)),
  });
  const move = useMutation({
    mutationFn: () =>
      apiClient.put('/api/admin/defense-requests/history', {
        kind: r.kind,
        submitted_at: r.submitted_at,
        bucket: r.bucket === 'active' ? 'archived' : 'active',
      }),
    onSuccess: () => {
      client.invalidateQueries({ queryKey: [ 'defense-requests', 'board-register' ] });
      client.invalidateQueries({ queryKey: [ 'board-detail', path ] });
      nav(back);
    },
    onError: (e) => toast.error(parseApiError(e)),
  });
  return (
    <>
      <BoardHeader
        title={r.title}
        kind={labels[r.kind]}
        status={
          <span className="rounded-full border px-2.5 py-0.5 text-xs font-medium">
            {r.bucket === 'active' ? 'Ativa' : 'Arquivada'}
          </span>
        }
        student={r.student_name}
        advisor={r.advisor}
        dateLabel={
          r.defense_date
            ? 'Defesa documentada'
            : r.suggested_date
              ? 'Data provável'
              : 'Sessão prevista'
        }
        date={
          r.defense_date || r.scheduled_date || r.suggested_date
            ? formatDay(
              (r.defense_date || r.scheduled_date || r.suggested_date)!,
            )
            : undefined
        }
        time={r.defense_date ? undefined : (fields.time ?? undefined)}
      />
      {data.source?.request_id && (
        <section className={section}>
          <strong>Conferência da data</strong>
          <p>
            Formulário · {formatDay(data.source.form_date)}. Portal ·{' '}
            {formatDay(data.source.portal_date)}.
          </p>
          <Link
            className="underline"
            to={'/admin/defense-requests/portal/' + data.source.request_id}
          >
            Abrir solicitação vinculada
          </Link>
        </section>
      )}
      {!data.source?.request_id && (
        <>
          <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border px-4 py-3">
            <div>
              <strong className="text-sm">
                {fields.pending.length
                  ? 'Para conferir'
                  : 'Sem pendências de conferência'}
              </strong>
              {!!fields.pending.length && (
                <p className="text-sm text-muted-foreground">
                  {fields.pending.join(' · ')}
                </p>
              )}
            </div>
            <Button
              size="sm"
              variant="outline"
              disabled={move.isPending}
              onClick={() => move.mutate()}
            >
              {r.bucket === 'active' ? 'Arquivar' : 'Restaurar'}
            </Button>
          </div>
          <form
            className="space-y-4"
            onSubmit={(e) => {
              e.preventDefault();
              save.mutate();
            }}
          >
            <section className={section}>
              <h2 className="flex gap-2 font-semibold">
                <CalendarDays size={19} /> Discente e agenda
              </h2>
              <div className="grid gap-3 sm:grid-cols-[1fr_2fr]">
                <label className={fieldLabel}>
                  Procurar no cadastro
                  <input
                    className={control}
                    value={studentFilter}
                    onChange={(e) => setStudentFilter(e.target.value)}
                    placeholder="Nome ou matrícula"
                  />
                </label>
                <label className={fieldLabel}>
                  Cadastro do discente
                  <select
                    className={control + (!student ? ' border-amber-500' : '')}
                    value={student}
                    onChange={(e) => setStudent(e.target.value)}
                  >
                    <option value="">Nome informado · sem vínculo</option>
                    {data.students
                      .filter(
                        (s) =>
                          String(s.id) === student ||
                          (s.name + ' ' + s.registration)
                            .toLocaleLowerCase()
                            .includes(studentFilter.toLocaleLowerCase()),
                      )
                      .map((s) => (
                        <option key={s.id} value={s.id}>
                          {s.name} · {s.registration ?? 'sem matrícula'}
                        </option>
                      ))}
                  </select>
                </label>
              </div>
              <div className="grid gap-4 sm:grid-cols-2">
                <label className={fieldLabel}>
                  Data prevista
                  <input
                    type="date"
                    className={
                      control +
                      (!date && !r.defense_date ? ' border-amber-500' : '')
                    }
                    value={date}
                    onChange={(e) => setDate(e.target.value)}
                  />
                </label>
                <label className={fieldLabel}>
                  Horário previsto
                  <input
                    type="time"
                    className={control + (!time ? ' border-amber-500' : '')}
                    value={time}
                    onChange={(e) => setTime(e.target.value)}
                  />
                </label>
              </div>
              {r.suggested_date && (
                <p className="text-sm">
                  Data provável: {formatDay(r.suggested_date)}. Confira antes de
                  usar como prevista.
                </p>
              )}
              {r.defense_date && (
                <p className="text-sm">
                  Defesa documentada: {formatDay(r.defense_date)}
                </p>
              )}
            </section>
            <section className={section}>
              <h2 className="flex gap-2 font-semibold">
                <UsersRound size={19} /> Composição da banca
              </h2>
              {!!r.composition_unconfirmed && data.versions.length > 1 && (
                <label className={fieldLabel}>
                  Preencher a partir de uma resposta
                  <select
                    className={control}
                    defaultValue=""
                    onChange={(e) => {
                      const v = data.versions.find(
                        (x) => x.stamp === e.target.value,
                      );
                      if (v) {
                        setMembers(v.members);
                        setConfirmed(false);
                      }
                      e.target.value = '';
                    }}
                  >
                    <option value="">Escolha após comparar as versões</option>
                    {data.versions
                      .filter((v) => v.members.length === members.length)
                      .map((v) => (
                        <option key={v.stamp} value={v.stamp}>
                          Linha {v.row} · {formatDay(v.stamp)}
                        </option>
                      ))}
                  </select>
                </label>
              )}
              {members.map((m, i) => (
                <fieldset key={m.role + m.slot} className="border-t pt-3">
                  <legend className="pr-3 text-sm font-semibold capitalize">
                    {m.role} {m.slot}
                  </legend>
                  <label className={fieldLabel}>
                    Nome e afiliação
                    <input
                      className={
                        control +
                        (!m.name_affiliation ? ' border-amber-500' : '')
                      }
                      value={m.name_affiliation ?? ''}
                      onChange={(e) =>
                        edit(i, 'name_affiliation', e.target.value)
                      }
                      placeholder="Nome pendente"
                    />
                  </label>
                  <div className="mt-3 grid gap-3 sm:grid-cols-2">
                    <label className={fieldLabel}>
                      Lattes ou perfil institucional
                      <input
                        type="url"
                        className={
                          control +
                          (!m.profile && !m.orcid ? ' border-amber-500' : '')
                        }
                        value={m.profile ?? ''}
                        onChange={(e) => edit(i, 'profile', e.target.value)}
                        placeholder={
                          m.orcid ? 'Perfil complementar' : 'https://'
                        }
                      />
                    </label>
                    <label className={fieldLabel}>
                      ORCID{' '}
                      <span className="font-normal text-muted-foreground">
                        (opcional)
                      </span>
                      <input
                        className={control}
                        value={m.orcid ?? ''}
                        onChange={(e) => edit(i, 'orcid', e.target.value)}
                        placeholder="0000-0000-0000-0000"
                      />
                    </label>
                  </div>
                </fieldset>
              ))}
              {!!r.composition_unconfirmed && (
                <label className="flex gap-2 text-sm">
                  <input
                    type="checkbox"
                    checked={confirmed}
                    onChange={(e) => setConfirmed(e.target.checked)}
                  />{' '}
                  Conferi a composição final com as versões abaixo.
                </label>
              )}
            </section>
            <div className="flex justify-end">
              <Button type="submit" disabled={save.isPending}>
                {save.isPending ? 'Salvando…' : 'Salvar conferência'}
              </Button>
            </div>
          </form>
        </>
      )}
      <section className={section}>
        <h2 className="font-semibold">Perguntas e respostas do formulário</h2>
        {data.versions.map((v, i) => (
          <details key={v.stamp} open={i === 0} className="border-t pt-3">
            <summary className="cursor-pointer text-sm font-medium">
              Resposta de {formatDay(v.stamp)} · linha {v.row}
            </summary>
            <dl className="divide-y">
              {v.questions.map((q, index) => (
                <div className="py-3" key={index}>
                  <dt className="text-sm text-muted-foreground">{q.label}</dt>
                  <dd className="mt-1 whitespace-pre-wrap break-words">
                    {text(q.answer)}
                  </dd>
                  {q.answer !== q.original && (
                    <dd className="text-xs text-muted-foreground">
                      Original: {text(q.original)}
                    </dd>
                  )}
                </div>
              ))}
            </dl>
          </details>
        ))}
      </section>
    </>
  );
}
