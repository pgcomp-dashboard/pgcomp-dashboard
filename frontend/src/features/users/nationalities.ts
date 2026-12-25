import { publicService } from '@/services/modules/public.service';
import { useQuery } from '@tanstack/react-query';

export const BRAZIL = 'Brasil';

const storageKey = 'pgcomp:nationalities:v1';
let catalogRequest: Promise<string[]> | undefined;

function isCatalog(value: unknown): value is string[] {
  return Array.isArray(value) &&
    value[0] === BRAZIL &&
    value.every((country) => typeof country === 'string' && country.length > 0);
}

function readStoredCatalog(): string[] | undefined {
  try {
    const stored = sessionStorage.getItem(storageKey);
    const catalog: unknown = stored ? JSON.parse(stored) : null;
    return isCatalog(catalog) ? catalog : undefined;
  } catch {
    return undefined;
  }
}

async function fetchCatalog(): Promise<string[]> {
  const catalog = await publicService.listNationalities();
  if (!isCatalog(catalog)) {
    throw new Error('Catálogo de nacionalidades inválido.');
  }
  try {
    sessionStorage.setItem(storageKey, JSON.stringify(catalog));
  } catch {
    // O catálogo público ainda fica em memória até o fim da página.
  }
  return catalog;
}

function loadCatalog(): Promise<string[]> {
  catalogRequest ??= fetchCatalog().catch((error: unknown) => {
    catalogRequest = undefined;
    throw error;
  });
  return catalogRequest;
}

export function useNationalities(enabled: boolean) {
  return useQuery({
    queryKey: [ 'nationalities' ],
    queryFn: loadCatalog,
    enabled: (query) => enabled && query.state.status !== 'error',
    initialData: readStoredCatalog,
    staleTime: Infinity,
    gcTime: Infinity,
    networkMode: 'always',
    retry: false,
    refetchOnReconnect: false,
  });
}
