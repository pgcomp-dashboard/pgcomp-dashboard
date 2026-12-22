import { useQuery } from "@tanstack/react-query";
import {
  Bar,
  BarChart,
  CartesianGrid,
  LabelList,
  Legend,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from "recharts";

import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import useAuth from "@/hooks/auth";
import { useIsMobile } from "@/hooks/use-mobile";
import { dashboardService } from "@/services/modules/dashboard.service";

const QUALIS_ORDER = ["A1", "A2", "A3", "A4"] as const;
const QUALIS_COLORS: Record<(typeof QUALIS_ORDER)[number], string> = {
  A1: "#ec4899",
  A2: "#e879f9",
  A3: "#818cf8",
  A4: "#38bdf8",
};

type Qualis = (typeof QUALIS_ORDER)[number];
type ComparativeProgram = {
  university: string;
} & Record<Qualis, number>;
type QualisProductionData = {
  years: number[];
  data: { label: string; data: number[] }[];
};

const CONCEPT_SEVEN_PROGRAMS: ComparativeProgram[] = [
  { university: "PUCRS", A1: 27, A2: 37, A3: 31, A4: 26 },
  { university: "PUC-Rio", A1: 64, A2: 31, A3: 73, A4: 7 },
  { university: "UFRGS", A1: 113, A2: 90, A3: 39, A4: 34 },
  { university: "UNICAMP", A1: 146, A2: 86, A3: 45, A4: 26 },
  { university: "UFF", A1: 101, A2: 112, A3: 55, A4: 28 },
  { university: "UFPE", A1: 177, A2: 113, A3: 56, A4: 64 },
  { university: "UFMG", A1: 234, A2: 109, A3: 50, A4: 38 },
  { university: "USP-SC", A1: 300, A2: 120, A3: 59, A4: 54 },
];

const CONCEPT_SIX_PROGRAMS: ComparativeProgram[] = [
  { university: "UFPEL-A6-C", A1: 25, A2: 28, A3: 16, A4: 42 },
  { university: "UFAM-A6-I", A1: 50, A2: 34, A3: 28, A4: 18 },
  { university: "UFSC-A6-CC", A1: 43, A2: 58, A3: 26, A4: 29 },
  { university: "UNB-A6-I", A1: 79, A2: 54, A3: 28, A4: 26 },
  { university: "UFPR-A6-I", A1: 86, A2: 49, A3: 19, A4: 42 },
  { university: "UFPA-A6-C", A1: 71, A2: 81, A3: 36, A4: 35 },
  { university: "UFRJ-A6-ESC", A1: 73, A2: 57, A3: 46, A4: 20 },
];

const CONCEPT_SEVEN_FACULTY_2024: Record<string, number> = {
  PUCRS: 20,
  "PUC-Rio": 20,
  UFRGS: 47,
  UNICAMP: 48,
  UFF: 48,
  UFPE: 75,
  UFMG: 68,
  "USP-SC": 63,
};

const CONCEPT_SIX_FACULTY_2024: Record<string, number> = {
  "UFPEL-A6-C": 22,
  "UFAM-A6-I": 22,
  "UFSC-A6-CC": 26,
  "UNB-A6-I": 31,
  "UFPR-A6-I": 41,
  "UFPA-A6-C": 23,
  "UFRJ-A6-ESC": 34,
};

type PerFacultyProgram = {
  university: string;
  average: number;
  facultyCount: number;
};

function sumQualis(program: ComparativeProgram): number {
  return QUALIS_ORDER.reduce((total, qualis) => total + program[qualis], 0);
}

function ufbaProgramForPeriod(
  production: QualisProductionData,
  startYear: number,
  endYear: number,
): ComparativeProgram {
  const program: ComparativeProgram = {
    university: `PGCOMP/UFBA (${startYear}–${endYear})`,
    A1: 0,
    A2: 0,
    A3: 0,
    A4: 0,
  };

  for (const qualis of QUALIS_ORDER) {
    const series = production.data.find((entry) => entry.label === qualis);
    program[qualis] =
      series?.data.reduce((sum, value, index) => {
        const year = production.years[index];
        return year >= startYear && year <= endYear ? sum + value : sum;
      }, 0) ?? 0;
  }

  return program;
}

function sortByKnownSubtotal(
  programs: ComparativeProgram[],
): ComparativeProgram[] {
  return [...programs].sort(
    (left, right) =>
      sumQualis(left) - sumQualis(right) ||
      left.university.localeCompare(right.university, "pt-BR"),
  );
}

function sortPerFaculty(programs: PerFacultyProgram[]): PerFacultyProgram[] {
  return [...programs].sort(
    (left, right) =>
      left.average - right.average ||
      left.university.localeCompare(right.university, "pt-BR"),
  );
}

function roundAverage(value: number): number {
  return Math.round((value + Number.EPSILON) * 100) / 100;
}

function formatAverage(value: unknown): string {
  return new Intl.NumberFormat("pt-BR", {
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
  }).format(Number(value));
}

function ProgramQualisChart({
  title,
  description,
  programs,
}: {
  title: string;
  description: string;
  programs: ComparativeProgram[];
}) {
  const isMobile = useIsMobile();
  const orderedPrograms = sortByKnownSubtotal(programs).map((program) => ({
    ...program,
    total: sumQualis(program),
  }));
  const maximum = Math.max(...orderedPrograms.map((program) => program.total));

  return (
    <Card>
      <CardHeader>
        <CardTitle>{title}</CardTitle>
        <p className="text-sm text-muted-foreground">{description}</p>
      </CardHeader>
      <CardContent>
        <div className="h-[600px] w-full overflow-x-auto">
          <div className="h-full min-w-[1100px]">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart
                data={orderedPrograms}
                margin={{ top: 48, right: 24, bottom: 116, left: 16 }}
                barCategoryGap="18%"
              >
                <CartesianGrid strokeDasharray="3 3" vertical={false} />
                <XAxis
                  dataKey="university"
                  interval={0}
                  angle={-65}
                  textAnchor="end"
                  height={108}
                  tick={{ fontSize: isMobile ? 11 : 12 }}
                />
                <YAxis
                  allowDecimals={false}
                  domain={[0, maximum + Math.max(20, Math.ceil(maximum * 0.1))]}
                  tick={{ fontSize: 12 }}
                />
                <Tooltip
                  itemSorter={(item) =>
                    QUALIS_ORDER.length -
                    QUALIS_ORDER.indexOf(item.dataKey as Qualis)
                  }
                  formatter={(value, name) => [value, `Qualis ${name}`]}
                  labelFormatter={(label, payload) => {
                    const program = payload[0]?.payload as
                      | (ComparativeProgram & { total: number })
                      | undefined;
                    return `${label} — subtotal A1–A4: ${program?.total ?? 0}`;
                  }}
                />
                <Legend verticalAlign="top" wrapperStyle={{ paddingBottom: 18 }} />
                {QUALIS_ORDER.map((qualis) => (
                  <Bar
                    key={qualis}
                    dataKey={qualis}
                    name={qualis}
                    stackId="qualis"
                    fill={QUALIS_COLORS[qualis]}
                    maxBarSize={96}
                  >
                    <LabelList
                      dataKey={qualis}
                      position="inside"
                      content={({ x, y, width, height, value }) => {
                        if (!value || Number(value) < 12) return null;
                        return (
                          <text
                            x={Number(x) + Number(width) / 2}
                            y={Number(y) + Number(height) / 2}
                            fill="#111827"
                            fontSize={12}
                            fontWeight="bold"
                            textAnchor="middle"
                            dominantBaseline="middle"
                          >
                            {value}
                          </text>
                        );
                      }}
                    />
                    {qualis === "A4" && (
                      <LabelList
                        dataKey="total"
                        position="top"
                        offset={10}
                        style={{
                          fill: "#111827",
                          fontSize: 13,
                          fontWeight: 700,
                        }}
                      />
                    )}
                  </Bar>
                ))}
              </BarChart>
            </ResponsiveContainer>
          </div>
        </div>
        <p className="mt-3 text-xs text-muted-foreground">
          Totais e ordem das colunas consideram somente os valores A1–A4
          disponíveis. Os estratos sem contagem confirmada na imagem não foram
          estimados nem incluídos.
        </p>
      </CardContent>
    </Card>
  );
}

function PerFacultyChart({
  title,
  programs,
}: {
  title: string;
  programs: PerFacultyProgram[];
}) {
  const isMobile = useIsMobile();
  const orderedPrograms = sortPerFaculty(
    programs.map((program) => ({
      ...program,
      average: roundAverage(program.average),
    })),
  );
  const maximum = Math.max(...orderedPrograms.map((program) => program.average), 0);

  return (
    <Card>
      <CardHeader>
        <CardTitle>{title}</CardTitle>
        <p className="text-sm text-muted-foreground">
          Média de periódicos A1–A4 por docente
        </p>
        <p className="text-xs text-muted-foreground">
          Para os programas externos, os docentes permanentes considerados são
          referentes a 2024.
        </p>
      </CardHeader>
      <CardContent>
        <div className="h-[600px] w-full overflow-x-auto">
          <div className="h-full min-w-[1000px]">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart
                data={orderedPrograms}
                margin={{ top: 48, right: 24, bottom: 116, left: 16 }}
                barCategoryGap="28%"
              >
                <CartesianGrid strokeDasharray="3 3" vertical={false} />
                <XAxis
                  dataKey="university"
                  interval={0}
                  angle={-65}
                  textAnchor="end"
                  height={108}
                  tick={{ fontSize: isMobile ? 11 : 12 }}
                />
                <YAxis
                  allowDecimals={false}
                  domain={[0, maximum + Math.max(1, maximum * 0.12)]}
                  tick={{ fontSize: 12 }}
                  tickFormatter={(value) => String(Math.round(Number(value)))}
                  label={{
                    value: "Periódicos por docente",
                    angle: -90,
                    position: "insideLeft",
                  }}
                />
                <Tooltip
                  formatter={(value) => [
                    formatAverage(value),
                    "Média",
                  ]}
                  labelFormatter={(label, payload) => {
                    const program = payload[0]?.payload as PerFacultyProgram | undefined;
                    return `${label}${program?.facultyCount ? ` — ${program.facultyCount} docentes` : ""}`;
                  }}
                />
                <Bar dataKey="average" fill="#2563eb" maxBarSize={96}>
                  <LabelList
                    dataKey="average"
                    position="top"
                    offset={8}
                    formatter={(value: unknown) => formatAverage(value)}
                    style={{ fill: "#111827", fontSize: 12, fontWeight: 700 }}
                  />
                </Bar>
              </BarChart>
            </ResponsiveContainer>
          </div>
        </div>
      </CardContent>
    </Card>
  );
}

export default function QualisUniversityComparisons() {
  const auth = useAuth();
  const {
    data: localJournalQualis,
    isLoading,
    isError,
  } = useQuery<QualisProductionData>({
    queryKey: ["dashboard-comparative-journal-qualis-ufba"],
    queryFn: () => dashboardService.productionPerQualis("journal"),
    enabled: !!auth?.isAdmin,
  });
  const {
    data: ufbaProfessors,
  } = useQuery<{ id: number; name: string; category?: string }[]>({
    queryKey: ["dashboard-comparative-professors-ufba"],
    queryFn: () => dashboardService.professors(),
    enabled: !!auth?.isAdmin,
  });

  if (isLoading) {
    return (
      <p className="text-sm text-muted-foreground">
        Carregando publicações da UFBA...
      </p>
    );
  }

  if (isError || !localJournalQualis) {
    return (
      <p className="text-sm text-destructive">
        Não foi possível carregar as publicações da UFBA.
      </p>
    );
  }

  const ufbaProgram2021To2024 = ufbaProgramForPeriod(
    localJournalQualis,
    2021,
    2024,
  );
  const ufbaProgram2025To2026 = ufbaProgramForPeriod(
    localJournalQualis,
    2025,
    2026,
  );

  const ufbaPermanentAndCollaboratorCount =
    ufbaProfessors?.filter((professor) => {
      const category = professor.category?.toLowerCase();
      return category === "permanente" || category === "colaborador";
    }).length ?? 0;

  const conceptSevenPerFaculty = CONCEPT_SEVEN_PROGRAMS
    .filter((program) => CONCEPT_SEVEN_FACULTY_2024[program.university])
    .map((program) => {
      const facultyCount = CONCEPT_SEVEN_FACULTY_2024[program.university];
      return {
        university: program.university,
        average: roundAverage(sumQualis(program) / facultyCount),
        facultyCount,
      };
    });

  const conceptSixPerFaculty = CONCEPT_SIX_PROGRAMS
    .filter((program) => CONCEPT_SIX_FACULTY_2024[program.university])
    .map((program) => {
      const facultyCount = CONCEPT_SIX_FACULTY_2024[program.university];
      return {
        university: program.university,
        average: roundAverage(sumQualis(program) / facultyCount),
        facultyCount,
      };
    });

  const ufba2021To2024FacultyCount =
    (27 + 32 + 28 + 25) / 4;
  const ufba2021To2024PerFaculty = {
    university: "PGCOMP/UFBA (2021–2024)",
    average: roundAverage(
      sumQualis(ufbaProgram2021To2024) / ufba2021To2024FacultyCount,
    ),
    facultyCount: ufba2021To2024FacultyCount,
  };
  const ufba2025To2026PerFaculty = {
    university: "PGCOMP/UFBA (2025–2026)",
    average: roundAverage(
      ufbaPermanentAndCollaboratorCount > 0
        ? sumQualis(ufbaProgram2025To2026) / ufbaPermanentAndCollaboratorCount
        : 0,
    ),
    facultyCount: ufbaPermanentAndCollaboratorCount,
  };

  return (
    <div className="space-y-6">
      <ProgramQualisChart
        title="Periódicos por Qualis — UFBA vs. programas conceito 7"
        description="Dados dos programas conceito 7 obtidos na plataforma APOEMA-PG/USP; dados da UFBA/PGCOMP obtidos no sistema nos períodos 2021–2024 e 2025–2026."
        programs={sortByKnownSubtotal([
          ...CONCEPT_SEVEN_PROGRAMS,
          ufbaProgram2021To2024,
          ufbaProgram2025To2026,
        ])}
      />
      <ProgramQualisChart
        title="Periódicos por Qualis — programas conceito 6"
        description="Dados dos programas conceito 6 obtidos na plataforma APOEMA-PG/USP; dados da UFBA/PGCOMP obtidos no sistema nos períodos 2021–2024 e 2025–2026."
        programs={sortByKnownSubtotal([
          ...CONCEPT_SIX_PROGRAMS,
          ufbaProgram2021To2024,
          ufbaProgram2025To2026,
        ])}
      />

      <PerFacultyChart
        title="Periódicos por docente — UFBA vs. programas conceito 7"
        programs={[
          ...conceptSevenPerFaculty,
          ufba2021To2024PerFaculty,
          ufba2025To2026PerFaculty,
        ]}
      />
      <PerFacultyChart
        title="Periódicos por docente — UFBA vs. programas conceito 6"
        programs={[
          ...conceptSixPerFaculty,
          ufba2021To2024PerFaculty,
          ufba2025To2026PerFaculty,
        ]}
      />

      <p className="text-xs text-muted-foreground">
        Fonte dos dados externos: análise da plataforma{" "}
        <a
          className="underline"
          href="https://sistemas.prpg.usp.br/apoema-pg/"
          target="_blank"
          rel="noreferrer"
        >
          APOEMA-PG/USP
        </a>
        . Quantidades de docentes permanentes dos programas externas são de
        2024 e foram fornecidas pelo usuário.
        UFBA 2025–2026: docentes permanentes + colaboradores cadastrados no sistema.
      </p>
    </div>
  );
}
