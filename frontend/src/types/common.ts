export interface ApiError {
  code: number;
  errors: { description: string }[];
  fieldErrors?: Record<string, string[]>;
  message?: string;
  error?: string;
  retryAfter?: number;
  /** Corpo da resposta de erro, para campos além de errors/message (ex.: duplicate_of). */
  body?: Record<string, unknown>;
}

export interface PaginatedResponse<T> {
  data: T[];
  links: {
    first: string;
    last: string;
    prev: string | null;
    next: string | null;
  };
  meta: {
    current_page: number;
    from: number;
    last_page: number;
    links: {
      url: string | null;
      label: string;
      active: boolean;
    }[];
    path: string;
    per_page: number;
    to: number;
    total: number;
  };
}

export type RequestBodyType = BodyInit | object | null | undefined;
