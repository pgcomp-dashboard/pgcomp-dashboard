import { ChartContainer } from '@/components/ui/chart';
import { dashboardService } from '@/services/modules/dashboard.service';
import { useQuery } from '@tanstack/react-query';
import { Cell, LabelList, Legend, Pie, PieChart, Tooltip } from 'recharts';

const DEFENSE_STATUSES = [
  {
    status: 'CONCLUIDO',
    label: 'Já defenderam',
    color: '#16a34a',
    description: 'Há uma defesa registrada no sistema.',
  },
  {
    status: 'ATRASADO',
    label: 'Em atraso',
    color: '#dc2626',
    description: 'O ano atual já passou do ano limite para defesa.',
  },
  {
    status: 'ANO_LIMITE',
    label: 'No ano limite',
    color: '#d97706',
    description: 'O ano atual coincide com o ano limite para defesa.',
  },
  {
    status: 'NO_PRAZO',
    label: 'No prazo',
    color: '#2563eb',
    description: 'O ano atual ainda é anterior ao ano limite.',
  },
  {
    status: 'INDEFINIDO',
    label: 'Inconclusivo',
    color: '#6b7280',
    description: 'Falta ano de ingresso cadastrado ou o curso não tem prazo reconhecido.',
  },
] as const;

export default function StudentDefenseStatusesChart() {
  const { data, isLoading, error } = useQuery({
    queryKey: [ 'student-defense-statuses' ],
    queryFn: () => dashboardService.studentDefenseStatuses(),
  });

  if (isLoading) return <>Carregando...</>;
  if (error) return <>Erro ao carregar a situação das defesas.</>;

  const counts = new Map((data ?? [ ]).map(({ status, count }) => [ status, count ]));
  const chartData = DEFENSE_STATUSES.map(({ status, label, color }) => ({
    name: label,
    count: counts.get(status) ?? 0,
    color,
  }));
  const totalCount = chartData.reduce((total, entry) => total + entry.count, 0);
  const chartDataWithPercentages = chartData.map((entry) => ({
    ...entry,
    percentage: totalCount > 0 ? (entry.count / totalCount) * 100 : 0,
  }));

  return (
    <div className="space-y-4">
      <ChartContainer
        config={{ count: { label: 'Discentes', color: '#2563eb' } }}
        className="h-[400px] w-full"
      >
        <PieChart>
          <Pie
            data={chartDataWithPercentages}
            dataKey="count"
            nameKey="name"
            cx="50%"
            cy="45%"
            outerRadius={120}
          >
            <LabelList
              dataKey="percentage"
              position="inside"
              formatter={(value: number) =>
                value > 0 && value < 1 ? '<1%' : `${value.toFixed(0)}%`
              }
              fill="#fff"
              stroke="#1f2937"
              strokeWidth={3}
              paintOrder="stroke"
              fontSize={14}
              fontWeight={700}
            />
            {chartData.map((entry) => (
              <Cell key={entry.name} fill={entry.color} />
            ))}
          </Pie>
          <Tooltip formatter={(value) => [ `${value} discentes` ]} />
          <Legend verticalAlign="bottom" />
        </PieChart>
      </ChartContainer>
      <div className="space-y-2">
        <h3 className="text-sm font-semibold">Significado das classificações</h3>
        <ul className="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
          {DEFENSE_STATUSES.map(({ label, color, description }) => (
            <li key={label} className="flex items-start gap-2">
              <span
                className="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full"
                style={{ backgroundColor: color }}
                aria-hidden="true"
              />
              <span>
                <strong>{label}:</strong> {description}
              </span>
            </li>
          ))}
        </ul>
      </div>
    </div>
  );
}
