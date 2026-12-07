import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useAlumniDashboard } from '@/features/alumni/hooks/useAlumni';
import { useState } from 'react';
import { Bar, BarChart, CartesianGrid, Legend, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';

const BAR_COLOR = '#2563eb';
const BEFORE_COLOR = '#94a3b8';

/** Nomes curtos para os gráficos (as perguntas inteiras não cabem no eixo). */
const IMPACT_LABEL: Record<string, string> = {
  promoted: 'Ascendeu de cargo',
  led: 'Função de liderança',
  patents: 'Criou patentes',
  startups: 'Criou empresa ou startup',
  coordinated_project: 'Coordenou projeto de P&D',
  program_committee: 'Comitê de programa',
  journal_reviewer: 'Revisor de periódico',
  editorial_board: 'Corpo editorial',
  partnerships: 'Parcerias externas',
  social_products: 'Produtos com fim social',
  innovation: 'Atividades de inovação',
  research_development: 'Atividades de P&D',
  teaching: 'Atividades de ensino',
};
const RATING_LABEL: Record<string, string> = {
  training_rating: 'Formação recebida',
  faculty_rating: 'Corpo docente',
  environment_rating: 'Ambiente de pesquisa',
  impact_rating: 'Impacto na atuação profissional',
  work_rating: 'Desenvolvimento do trabalho',
};
const shortBand = (name: string) => name.replace(/ salários? mínimos?/, ' SM');

function HorizontalBars({ data, name, width = 170 }: { data: { name: string; total: number }[]; name: string; width?: number }) {
  return (
    <div style={{ height: data.length * 36 + 40 }}>
      <ResponsiveContainer width="100%" height="100%">
        <BarChart data={data} layout="vertical" margin={{ left: 8, right: 16 }}>
          <CartesianGrid strokeDasharray="3 3" horizontal={false} />
          <XAxis type="number" allowDecimals={false} />
          <YAxis type="category" dataKey="name" width={width} tick={{ fontSize: 12 }} interval={0} />
          <Tooltip />
          <Bar dataKey="total" name={name} fill={BAR_COLOR} radius={[ 0, 4, 4, 0 ]} />
        </BarChart>
      </ResponsiveContainer>
    </div>
  );
}

function Panel({ title, note, className, children }: { title: string; note?: string; className?: string; children: React.ReactNode }) {
  return (
    <section className={`border rounded-lg p-4 ${className ?? ''}`}>
      <h2 className="font-semibold">{title}</h2>
      {note && <p className="text-sm text-muted-foreground">{note}</p>}
      <div className="mt-4">{children}</div>
    </section>
  );
}

export function AlumniDashboard() {
  const [ course, setCourse ] = useState('all');
  const { data, isLoading, isError } = useAlumniDashboard(course === 'all' ? undefined : course);

  if (isLoading && !data) return <p className="text-muted-foreground">Carregando indicadores de egressos...</p>;
  if (isError || !data) return <p className="text-destructive">Não foi possível carregar os indicadores de egressos.</p>;

  const byCourse = Object.fromEntries(data.by_course.map((row) => [ row.name, row.total ]));
  const cards = [
    { label: 'Egressos que responderam', value: data.total },
    { label: 'Mestrado', value: byCourse['Mestrado'] ?? 0 },
    { label: 'Doutorado', value: byCourse['Doutorado'] ?? 0 },
    { label: 'Trabalham', value: data.working },
    { label: 'Trabalham fora do Brasil', value: data.abroad },
    { label: 'Recomendariam o PGCOMP', value: `${data.recommend.yes} de ${data.recommend.answered}` },
  ];

  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-wrap gap-4 items-end bg-muted/40 p-4 rounded-lg border">
        <div className="flex flex-col gap-2">
          <Label className="text-xs uppercase tracking-wider text-muted-foreground font-semibold">Curso</Label>
          <Select value={course} onValueChange={setCourse}>
            <SelectTrigger className="w-44 bg-background" aria-label="Filtrar por curso">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">Todos os cursos</SelectItem>
              <SelectItem value="Mestrado">Mestrado</SelectItem>
              <SelectItem value="Doutorado">Doutorado</SelectItem>
            </SelectContent>
          </Select>
        </div>
        <p className="text-sm text-muted-foreground max-w-md">
          Cada egresso conta uma vez: quando alguém responde de novo, vale a resposta mais recente.
        </p>
      </div>

      <div className="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-3">
        {cards.map((card) => (
          <div key={card.label} className="bg-muted/40 border rounded-lg p-4 flex flex-col gap-1">
            <span className="text-xs uppercase tracking-wider text-muted-foreground font-semibold">{card.label}</span>
            <span className="font-bold text-2xl" data-testid="alumni-card-value">
              {card.value}
            </span>
          </div>
        ))}
      </div>

      {data.total === 0 ? (
        <p className="text-sm text-muted-foreground">Nenhuma resposta ainda. Divulgue o link do formulário para os egressos.</p>
      ) : (
        <div className="grid grid-cols-1 xl:grid-cols-2 gap-6">
          <Panel title="Ocupação atual">
            <HorizontalBars data={data.occupation} name="Egressos" />
          </Panel>
          <Panel title="Onde trabalham" note={`Natureza da empresa, entre os ${data.working} que trabalham.`}>
            <HorizontalBars data={data.company_nature} name="Egressos" />
          </Panel>

          <Panel title="Faixa salarial antes e depois do PGCOMP" note="Em salários mínimos (SM), entre quem trabalha e informou a faixa." className="xl:col-span-2">
            <div className="h-72">
              <ResponsiveContainer width="100%" height="100%">
                <BarChart data={data.salary.map((row) => ({ ...row, name: shortBand(row.name) }))} margin={{ left: -16 }}>
                  <CartesianGrid strokeDasharray="3 3" vertical={false} />
                  <XAxis dataKey="name" tick={{ fontSize: 12 }} interval={0} />
                  <YAxis allowDecimals={false} />
                  <Tooltip />
                  <Legend />
                  <Bar dataKey="before" name="Antes" fill={BEFORE_COLOR} radius={[ 4, 4, 0, 0 ]} />
                  <Bar dataKey="after" name="Depois" fill={BAR_COLOR} radius={[ 4, 4, 0, 0 ]} />
                </BarChart>
              </ResponsiveContainer>
            </div>
          </Panel>

          <Panel title="Atuação nos últimos 5 anos" note={`Quantos responderam "Sim", de ${data.total}.`}>
            <HorizontalBars data={data.impact.map((row) => ({ name: IMPACT_LABEL[row.key] ?? row.label, total: row.yes }))} name="Sim" width={180} />
          </Panel>

          <div className="flex flex-col gap-6">
            <Panel title="Avaliação do programa" note="Média das notas, de 0 a 10.">
              <ul className="flex flex-col gap-3">
                {data.ratings.map((rating) => (
                  <li key={rating.key} className="flex flex-col gap-1">
                    <div className="flex items-baseline justify-between gap-3 text-sm">
                      <span>{RATING_LABEL[rating.key] ?? rating.label}</span>
                      <span className="tabular-nums text-muted-foreground">
                        <strong className="text-foreground">{rating.average === null ? '—' : rating.average.toLocaleString('pt-BR', { minimumFractionDigits: 1 })}</strong>
                        {' · '}
                        {rating.answered} {rating.answered === 1 ? 'nota' : 'notas'}
                      </span>
                    </div>
                    <div className="h-2 rounded-full bg-muted">
                      <div className="h-2 rounded-full" style={{ width: `${(rating.average ?? 0) * 10}%`, background: BAR_COLOR }} />
                    </div>
                  </li>
                ))}
              </ul>
            </Panel>
            <Panel title="Respostas por ano de conclusão">
              <div className="h-56">
                <ResponsiveContainer width="100%" height="100%">
                  <BarChart data={data.per_end_year} margin={{ left: -16 }}>
                    <CartesianGrid strokeDasharray="3 3" vertical={false} />
                    <XAxis dataKey="year" />
                    <YAxis allowDecimals={false} />
                    <Tooltip />
                    <Bar dataKey="total" name="Egressos" fill={BAR_COLOR} radius={[ 4, 4, 0, 0 ]} />
                  </BarChart>
                </ResponsiveContainer>
              </div>
            </Panel>
          </div>
        </div>
      )}
    </div>
  );
}
