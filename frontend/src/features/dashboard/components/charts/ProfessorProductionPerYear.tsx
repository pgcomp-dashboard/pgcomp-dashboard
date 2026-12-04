import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { ChartContainer } from '@/components/ui/chart';
import {
  Dialog,
  DialogClose,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from '@/components/ui/dialog';
import {
  Form,
  FormControl,
  FormDescription,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from '@/components/ui/form';
import { Input } from '@/components/ui/input';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';
import { configurationService } from '@/services/modules/configuration.service';
import { zodResolver } from '@hookform/resolvers/zod';
import { useQuery } from '@tanstack/react-query';
import { RotateCw, Settings2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useForm } from 'react-hook-form';
import {
  Bar,
  BarChart,
  CartesianGrid,
  Legend,
  ResponsiveContainer,
  Tooltip,
  TooltipProps,
  XAxis,
  YAxis,
} from 'recharts';
import {
  NameType,
  ValueType,
} from 'recharts/types/component/DefaultTooltipContent';
import { z } from 'zod';
import './chart.css';

import ExpandChartButton from '@/components/ui/ExpandChartButton';
import { MultiSelect } from '@/components/ui/multi-select';
import { useExpandableChart } from '@/features/dashboard/hooks/useExpandableChart';
import useAuth from '@/hooks/auth';
import { dashboardService } from '@/services/modules/dashboard.service';
import ChartScrollWrapper from './ChartScrollWrapper';

const MAX_VISIBLE_BARS = 15;

const publicationTypes = [ 'conference', 'journal' ] as const;
type PublicationType = (typeof publicationTypes)[number];
type AnnualProduction = { year: string } & Partial<Record<PublicationType, number>>;

const series = {
  conference: { label: 'Conferências', color: '#8884d8' },
  journal: { label: 'Periódicos', color: '#82ca9d' },
};

const periodFormSchema = z.object({
  from: z.coerce.number().min(2014, 'Ano não pode ser antes de 2014'),
  to: z.coerce
    .number()
    .max(new Date().getFullYear(), 'Ano não pode ser maior que o atual'),
});

const QUALIS_OPTIONS = [
  { label: 'A1', value: 'A1' },
  { label: 'A2', value: 'A2' },
  { label: 'A3', value: 'A3' },
  { label: 'A4', value: 'A4' },
  { label: 'B1', value: 'B1' },
  { label: 'B2', value: 'B2' },
  { label: 'B3', value: 'B3' },
  { label: 'B4', value: 'B4' },
];

const CustomTooltip = ({
  active,
  payload,
  label,
}: TooltipProps<ValueType, NameType>) => {
  if (active && payload?.length) {
    return (
      <div className="bg-white p-3 border-2 rounded">
        <b>{label}</b>
        <br />
        {payload.map((ele, index) => (
          <div key={index}>
            {ele.name}: {ele.value}
          </div>
        ))}
      </div>
    );
  }
  return null;
};

export default function ProfessorProductionPerYear() {
  const auth = useAuth();
  const [ currentProfessorId, setCurrentProfessorId ] = useState<number | null>(
    null,
  );
  const [ period, setPeriod ] = useState<{
    from?: number;
    to?: number;
  }>({
    from: undefined,
    to: undefined,
  });
  const [ publisherType, setPublisherType ] = useState<
    PublicationType | undefined
  >(undefined);
  const [ selectedQualis, setSelectedQualis ] = useState<string[]>(
    QUALIS_OPTIONS.map((o) => o.value),
  );

  const { data: professors, error: professorsError } = useQuery({
    queryKey: [ 'professors', 'dashboard' ],
    queryFn: () => dashboardService.professors(),
    enabled: !!auth?.isAdmin,
  });

  const { data: rulesData } = useQuery({
    queryKey: [ 'configuration', 'rules' ],
    queryFn: () => configurationService.getRulesEndAndStartYears(),
    enabled: !!auth?.isAdmin,
  });

  const qualisFilter =
    selectedQualis.length === QUALIS_OPTIONS.length
      ? undefined
      : selectedQualis;

  const visibleTypes = publisherType ? [ publisherType ] : publicationTypes;

  const {
    data: chartData,
    error,
    isFetching,
    refetch,
  } = useQuery({
    queryKey: [
      'professorProductionPerYear',
      currentProfessorId,
      period.from,
      period.to,
      publisherType,
      qualisFilter,
    ],
    queryFn: async () => {
      const countsByType = await Promise.all(
        visibleTypes.map(async (type) => {
          const counts = await dashboardService.professorProductionPerYear(
            currentProfessorId as number,
            period.from,
            period.to,
            type,
            qualisFilter,
          );
          return { type, counts };
        }),
      );
      const rows = new Map<string, AnnualProduction>();
      for (const { type, counts } of countsByType) {
        for (const [ year, count ] of Object.entries(counts)) {
          const row = rows.get(year) ?? { year };
          row[type] = count;
          rows.set(year, row);
        }
      }
      return [ ...rows.values() ].sort((a, b) => Number(a.year) - Number(b.year));
    },
    enabled: currentProfessorId !== null,
  });

  const periodForm = useForm<z.infer<typeof periodFormSchema>>({
    resolver: zodResolver(periodFormSchema),
    defaultValues: {
      from: new Date().getFullYear() - 5,
      to: new Date().getFullYear(),
    },
  });

  function onSubmitPeriodForm(values: z.infer<typeof periodFormSchema>) {
    setPeriod({
      from: values.from ? values.from : period.from,
      to: values.to ? values.to : period.to,
    });
  }

  useEffect(() => {
    if (rulesData) {
      setPeriod({
        from: rulesData.startYear,
        to: rulesData.endYear,
      });
      periodForm.reset({
        from: rulesData.startYear,
        to: rulesData.endYear,
      });
    }
  }, [ rulesData, periodForm ]);

  useEffect(() => {
    if (professors && professors.length > 0 && auth?.user?.id) {
      // Verifica se o usuário logado está na lista de docentes
      const loggedProfessor = professors.find((p) => p.id === auth?.user?.id);

      if (loggedProfessor) {
        // Se achou na lista, seleciona o próprio usuário automaticamente
        setCurrentProfessorId(loggedProfessor.id);
      } else {
        // Se não achou (ex: é apenas admin), deixa como null para forçar a seleção manual
        setCurrentProfessorId(null);
      }
    }
  }, [ professors, auth?.user?.id ]);

  if (auth?.isAdmin) {
    if (professorsError) return <>Falha ao carregar professores!</>;
    if (!professors) return <>Carregando professores...</>;
    if (professors.length === 0)
      return <>Não existem professores cadastrados!</>;
  }

  return (
    <Card>
      <CardHeader className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 sm:gap-4">
        <CardTitle>Produções de um professor por ano</CardTitle>
        <div className="flex flex-wrap items-center gap-2">
          <Dialog>
            <DialogTrigger asChild>
              <Button variant="outline">
                <Settings2 />
              </Button>
            </DialogTrigger>
            <DialogContent>
              <Form {...periodForm}>
                <form
                  onSubmit={periodForm.handleSubmit(onSubmitPeriodForm)}
                  className="space-y-8"
                >
                  <DialogHeader>
                    <DialogTitle>Selecionar período</DialogTitle>
                    <DialogDescription>
                      Você está atualizando o período apresentado no gráfico.
                    </DialogDescription>
                    <div className="border-t-1 w-full h-1 my-2" />
                    <FormField
                      control={periodForm.control}
                      name="from"
                      render={({ field }) => (
                        <FormItem>
                          <FormLabel>De</FormLabel>
                          <FormControl>
                            <Input placeholder="Ano" {...field} />
                          </FormControl>
                          <FormDescription>Ano inicial.</FormDescription>
                          <FormMessage />
                        </FormItem>
                      )}
                    />
                    <FormField
                      control={periodForm.control}
                      name="to"
                      render={({ field }) => (
                        <FormItem>
                          <FormLabel>Até</FormLabel>
                          <FormControl>
                            <Input placeholder="Ano" {...field} />
                          </FormControl>
                          <FormDescription>Ano final.</FormDescription>
                          <FormMessage />
                        </FormItem>
                      )}
                    />
                    <div className="border-t-1 w-full h-1 my-2" />
                    <br className="w-full" />
                    <div className="w-full flex justify-start space-x-2">
                      <DialogClose asChild>
                        <Button variant="outline">Voltar</Button>
                      </DialogClose>
                      <DialogClose asChild>
                        <Button type="submit">Salvar</Button>
                      </DialogClose>
                    </div>
                  </DialogHeader>
                </form>
              </Form>
            </DialogContent>
          </Dialog>

          <Button
            variant="outline"
            size="icon"
            onClick={() => refetch()}
            disabled={isFetching}
            title="Atualizar"
          >
            <RotateCw className={cn('h-4 w-4', isFetching && 'animate-spin')} />
          </Button>

          <MultiSelect
            options={QUALIS_OPTIONS}
            selected={selectedQualis}
            onChange={setSelectedQualis}
            placeholder="Qualis"
          />

          <select
            value={publisherType ?? ''}
            onChange={(e) =>
              setPublisherType(
                e.target.value === ''
                  ? undefined
                  : (e.target.value as 'journal' | 'conference'),
              )
            }
            className="border rounded px-2 py-1 text-sm h-10 bg-background"
          >
            <option value="">Todos</option>
            <option value="journal">Periódicos</option>
            <option value="conference">Conferências</option>
          </select>

          {/* O Select de professor agora só aparece para admin */}
          {auth?.isAdmin && (
            <Select
              value={currentProfessorId?.toString() || 'none'}
              onValueChange={(v) =>
                setCurrentProfessorId(v === 'none' ? null : parseInt(v))
              }
            >
              <SelectTrigger className="w-[280px]">
                <SelectValue placeholder="Selecione um professor" />
              </SelectTrigger>
              <SelectContent>
                {/* Opção para limpar a busca */}
                <SelectItem
                  value="none"
                  className="text-muted-foreground italic"
                >
                  Selecione um professor...
                </SelectItem>

                {professors?.map((p) => (
                  <SelectItem key={p.id} value={p.id.toString()}>
                    {p.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          )}
        </div>
      </CardHeader>
      <CardContent>
        {currentProfessorId === null ? (
          <p className="text-sm text-muted-foreground text-center py-8">
            Selecione um professor para visualizar.
          </p>
        ) : error ? (
          <p className="text-sm text-muted-foreground text-center py-8">
            Erro ao carregar o gráfico.
          </p>
        ) : !chartData || isFetching ? (
          <p className="text-sm text-muted-foreground text-center py-8">
            Carregando...
          </p>
        ) : chartData.length === 0 ? (
          <p className="text-sm text-muted-foreground text-center py-8">
            Nenhuma produção encontrada.
          </p>
        ) : (
          <InternalProductionChartWithScroll chartData={chartData} visibleTypes={visibleTypes} />
        )}
      </CardContent>
    </Card>
  );
}

// Componente interno para o gráfico com rolagem, expansão e a linha de média
function InternalProductionChartWithScroll({
  chartData,
  visibleTypes,
}: {
  chartData: AnnualProduction[];
  visibleTypes: readonly PublicationType[];
}) {
  const chartRef = useRef<HTMLDivElement>(null);
  const [ , setChartHeight ] = useState<number>(0);

  useEffect(() => {
    if (chartRef.current) {
      setChartHeight(chartRef.current.clientHeight);
    }
  }, []);

  const { expanded, toggleExpand, isScrollable, chartWidth, isMobile } =
    useExpandableChart(chartData.length, MAX_VISIBLE_BARS);

  const marginBottom = isScrollable ? 'mb-24' : 'mb-16';

  // Tamanhos de fonte responsivos
  const fontSize = isMobile ? 11 : 18;
  const labelFontSize = isMobile ? 12 : 18;

  return (
    <>
      {chartData.length > MAX_VISIBLE_BARS && (
        <ExpandChartButton expanded={expanded} toggleExpand={toggleExpand} />
      )}

      <ChartScrollWrapper
        minWidth={chartWidth}
        isScrollable={isScrollable}
        className={marginBottom}
      >
        <div ref={chartRef}>
          <ChartContainer
            config={series}
            className="w-full h-[400px]"
          >
            <ResponsiveContainer width="100%" height={400}>
              <BarChart
                margin={{ top: 20, right: 5, left: 5, bottom: 80 }}
                data={chartData}
              >
                <CartesianGrid strokeDasharray="3 3" />
                <XAxis
                  dataKey="year"
                  interval={0}
                  tickFormatter={(name) =>
                    String(name).length > 15
                      ? String(name).slice(0, 15) + '...'
                      : String(name)
                  }
                  style={{ fontSize }}
                />
                <YAxis style={{ fontSize }} />
                <Tooltip
                  content={
                    <CustomTooltip active={false} payload={[]} label={''} />
                  }
                />
                <Legend verticalAlign="top" height={48} />
                {visibleTypes.map((type) => (
                  <Bar
                    key={type}
                    dataKey={type}
                    name={series[type].label}
                    fill={series[type].color}
                    label={{ position: 'top', style: { fontSize: labelFontSize } }}
                  />
                ))}
              </BarChart>
            </ResponsiveContainer>
          </ChartContainer>
        </div>
      </ChartScrollWrapper>
    </>
  );
}
