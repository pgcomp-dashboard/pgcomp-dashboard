import { queryClient } from '@/lib/query-client';
import { parseApiError } from '@/services/http-client';
import { alumniService } from '@/services/modules/alumni.service';
import { useMutation, useQuery } from '@tanstack/react-query';
import { toast } from 'sonner';

const RESPONSES_KEY = [ 'alumni-responses' ];
const DASHBOARD_KEY = [ 'alumni-dashboard' ];

/** O schema muda só com deploy: não precisa buscar de novo a cada foco. */
export function useAlumniForm() {
  return useQuery({ queryKey: [ 'alumni-form' ], queryFn: alumniService.getForm, staleTime: Infinity });
}

/** O que o portal já sabe sobre quem está logado. */
export function useAlumniPrefill() {
  return useQuery({ queryKey: [ 'alumni-prefill' ], queryFn: alumniService.getPrefill, staleTime: Infinity, retry: false });
}

export function useAlumniResponses() {
  const query = useQuery({ queryKey: RESPONSES_KEY, queryFn: alumniService.listResponses });
  const remove = useMutation({
    mutationFn: alumniService.deleteResponse,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: RESPONSES_KEY });
      queryClient.invalidateQueries({ queryKey: DASHBOARD_KEY });
      toast.success('Resposta excluída.');
    },
    onError: (error) => toast.error(parseApiError(error)),
  });

  return { responses: query.data ?? [], isLoading: query.isLoading, isError: query.isError, remove };
}

export function useAlumniDashboard(course?: string) {
  return useQuery({
    queryKey: [ ...DASHBOARD_KEY, course ?? 'all' ],
    queryFn: () => alumniService.getDashboard(course),
    placeholderData: (previous) => previous,
  });
}
