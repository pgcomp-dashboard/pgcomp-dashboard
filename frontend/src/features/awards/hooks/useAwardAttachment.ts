import { AWARDS_KEY, MY_AWARDS_KEY } from '@/features/awards/hooks/useAwards';
import useAuth from '@/hooks/auth';
import { awardService, myAwardService } from '@/services/modules/award.service';
import { useQuery } from '@tanstack/react-query';

/**
 * Comprovante de um prêmio da página pública. A API pública não informa que ele existe:
 * o nome vem da lista a que o usuário logado já tem acesso (os próprios prêmios ou, na
 * coordenação, todos). Sem login, nada é requisitado.
 */
export function useAwardAttachment(awardId: number) {
  const auth = useAuth();
  const isAdmin = !!auth?.isAdmin;
  const service = isAdmin ? awardService : myAwardService;

  const awardsQuery = useQuery({
    queryKey: isAdmin ? AWARDS_KEY : MY_AWARDS_KEY,
    queryFn: service.listAwards,
    enabled: !!auth?.isAuthenticated,
  });
  const name = awardsQuery.data?.find((award) => award.id === awardId)?.attachment_name;

  const fileQuery = useQuery({
    queryKey: [ 'award-attachment', awardId ],
    queryFn: () => service.getAttachment(awardId),
    enabled: !!name,
    // O arquivo pode ser trocado na edição e chega a 10 MB: não fica guardado.
    staleTime: 0,
    gcTime: 0,
  });

  return { name, file: fileQuery.data, isError: fileQuery.isError, retry: () => fileQuery.refetch() };
}
