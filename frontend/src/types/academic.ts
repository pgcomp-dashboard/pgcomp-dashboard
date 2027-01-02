export interface Area {
  id: number;
  name: string;
  students_count: number;
}

export interface Course {
  id: number;
  name: string;
}

export interface StratumQualis {
  id: number;
  type: string;
  code: string;
  score: number;
  created_at: string;
  updated_at: string;
}

export interface Publisher {
  id: number;
  initials: string | null;
  name: string;
  publisher_type: string;
  issns: string[];
  percentile: string | null;
  update_date: string | null;
  tentative_date: string | null;
  logs: string | null;
  stratum_qualis_id: number | null;
  created_at: string;
  updated_at: string;
  stratum_qualis: StratumQualis | null;
  is_approved?: boolean;
  /** 0–100, só nas sugestões de conferência. */
  similarity?: number;
}

export interface Production {
  id: number;
  title: string;
  year: number;
  created_at: string;
  updated_at: string;
  publisher_type: string | null;
  publisher_id: number | null;
  last_qualis: string | null;
  stratum_qualis_id: number | null;
  sequence_number: number | null;
  doi: string | null;
  home_page: string | null;
  nature: string | null;
  publisher: Publisher | null;
  source: string;
  is_featured?: boolean;
}

export type RankingProduction = Pick<
  Production,
  "title" | "year" | "publisher_type"
> & {
  id: number;
  code: string;
  score: number;
};

export type Ranking = {
  user_id: number;
  name: string;
  category: string;
  pq: boolean;
  is_senior: boolean;
  total_score: number;
  position: number;
  a1_a4_count: number;
  a1_a2_count: number;
  qualis_breakdown: Record<string, number>;
  qualis_breakdown_a1a2: Record<string, number>;
  is_accredited: boolean;
  reasons: string[];
  status_hints: string[];
  lattes_url: string;
  lattes_xml_uploaded_at: string;
  productions: RankingProduction[];
};

export type StudentRanking = {
  user_id: number;
  name: string;
  position: number;
  lattes_xml_uploaded_at: string | null;
  course_name: string | null;
  ano_ingresso: number | null;
  ano_limite: number | null;
  area_name: string | null;
  productions_count: number;
  a1_a4_count: number;
  a1_a2_count: number;
  ja1: number;
  ja2: number;
  ja3: number;
  ja4: number;
  ca1: number;
  ca2: number;
  ca3: number;
  ca4: number;
  total_score: number;
  is_eligible: boolean;
  reasons: string[];
};
export interface Project {
  id: number;
  name: string;
  home_page: string | null;
  start_year: number;
  end_year: number | null;
  status: string | null;
  nature: string | null;
  workload: number | null;
  value: number | null;
  funding_source: string | null;
  created_at: string;
  updated_at: string;
  pivot?: {
    role: string | null;
  };
}
