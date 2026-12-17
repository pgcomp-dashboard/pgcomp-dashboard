import { queryClient } from "@/lib/query-client";
import { awardService, myAwardService } from "@/services/modules/award.service";
import { parseApiError } from "@/services/http-client";
import { asAwardDuplicate, AwardOptionKind, ImportAwardInput } from "@/features/awards/types";
import { useIsMutating, useMutation, useQuery } from "@tanstack/react-query";
import { toast } from "sonner";

const AWARDS_KEY = ["awards"];
const CATEGORIES_KEY = ["award-categories"];
const DASHBOARD_KEY = ["awards-dashboard"];
const MY_AWARDS_KEY = ["my-awards"];
const MY_CATEGORIES_KEY = ["my-award-categories"];
const CLAIMABLE_KEY = ["my-claimable-awards"];
const PEOPLE_KEY = ["award-people"];
const PENDING_KEY = [ 'my-awards-pending-count' ];
/** Prefixo das listas de formas de concessão e de concedentes. */
const OPTIONS_KEY = [ 'award-options' ];
const CANDIDATES_KEY = 'award-candidates';
/** Criação, dentro do formulário, de categoria, concedente ou forma de concessão. */
const CREATE_OPTION_KEY = [ 'create-award-option' ];

function invalidate(keys: string[][]) {
  keys.forEach((queryKey) => queryClient.invalidateQueries({ queryKey }));
}

function useAwardMutation<TVars>(
  fn: (vars: TVars) => Promise<unknown>,
  keys: string[][],
  successMessage: string,
) {
  return useMutation({
    mutationFn: fn,
    onSuccess: () => {
      invalidate(keys);
      toast.success(successMessage);
    },
    onError: (error) => toast.error(parseApiError(error)),
  });
}

/**
 * Salvar prêmio trata os próprios erros (sem o aviso genérico): a recusa por
 * duplicata é mostrada pelo formulário, e os outros erros viram a mensagem da API.
 */
function useSaveAwardMutation<TVars>(
  fn: (vars: TVars) => Promise<unknown>,
  keys: string[][],
  successMessage: string,
) {
  return useMutation({
    mutationFn: fn,
    meta: { skipGlobalErrorToast: true },
    onSuccess: () => {
      invalidate(keys);
      toast.success(successMessage);
    },
    onError: (error) => {
      if (!asAwardDuplicate(error)) toast.error(parseApiError(error));
    },
  });
}

/**
 * "É este, me incluir": o erro (já incluído, fora da lista) aparece no painel,
 * sem o aviso genérico.
 */
function useIncludeMutation<TVars>(
  fn: (vars: TVars) => Promise<unknown>,
  keys: string[][],
  successMessage: string,
) {
  return useMutation({
    mutationFn: fn,
    meta: { skipGlobalErrorToast: true },
    onSuccess: () => {
      invalidate(keys);
      queryClient.invalidateQueries({ queryKey: [ CANDIDATES_KEY ] });
      toast.success(successMessage);
    },
  });
}

/** Depois de um envio do Lattes: prêmios a revisar, inclusões e contador podem ter mudado. */
export function refreshAwardsAfterLattes() {
  invalidate([ MY_AWARDS_KEY, PENDING_KEY, CLAIMABLE_KEY, AWARDS_KEY, OPTIONS_KEY ]);
}

/** Contador de "Meus prêmios" (a revisar + inclusões sem ciência). Falha fica silenciosa. */
export function useAwardsPendingCount(enabled = true) {
  return useQuery({
    queryKey: PENDING_KEY,
    queryFn: myAwardService.pendingCount,
    enabled,
    retry: false,
    staleTime: 1000 * 60,
  });
}

/** Candidatos de "É este prêmio?" de um prêmio a revisar. */
export function useAwardCandidates(
  area: 'portal' | 'admin',
  awardId: number | null,
  userId?: number,
) {
  const service = area === 'admin' ? awardService : myAwardService;
  return useQuery({
    queryKey: [ CANDIDATES_KEY, area, awardId, userId ?? 'all' ],
    queryFn: () => service.listCandidates({ awardId: awardId as number, userId }),
    enabled: awardId !== null,
    retry: false,
  });
}

export function useAwards() {
  const awardsQuery = useQuery({
    queryKey: AWARDS_KEY,
    queryFn: awardService.listAwards,
  });
  const categoriesQuery = useQuery({
    queryKey: CATEGORIES_KEY,
    queryFn: awardService.listCategories,
  });
  const awardKeys = [ AWARDS_KEY, CATEGORIES_KEY, DASHBOARD_KEY, MY_AWARDS_KEY, PENDING_KEY, OPTIONS_KEY ];

  // Categorias mostram a contagem de prêmios; o dashboard depende de ambos.
  return {
    awards: awardsQuery.data ?? [],
    categories: categoriesQuery.data ?? [],
    categoriesStatus: categoriesQuery,
    isLoading: awardsQuery.isLoading || categoriesQuery.isLoading,
    isError: awardsQuery.isError,
    refetch: awardsQuery.refetch,
    awardActions: {
      update: useSaveAwardMutation(awardService.updateAward, awardKeys, "Prêmio atualizado com sucesso!"),
      remove: useAwardMutation(awardService.deleteAward, awardKeys, "Prêmio excluído com sucesso!"),
      discard: useAwardMutation(awardService.discardAward, awardKeys, 'Prêmio descartado.'),
      include: useIncludeMutation(awardService.includeInCandidate, awardKeys, 'Pessoa incluída no prêmio escolhido.'),
    },
    categoryActions: {
      add: useAwardMutation(awardService.createCategory, [CATEGORIES_KEY, MY_CATEGORIES_KEY], "Categoria cadastrada com sucesso!"),
      update: useAwardMutation(awardService.updateCategory, [CATEGORIES_KEY, MY_CATEGORIES_KEY, AWARDS_KEY, DASHBOARD_KEY], "Categoria atualizada com sucesso!"),
      remove: useAwardMutation(awardService.deleteCategory, [CATEGORIES_KEY, MY_CATEGORIES_KEY], "Categoria excluída com sucesso!"),
    },
  };
}

export function useAwardsDashboard(years: number[] | undefined) {
  return useQuery({
    queryKey: [...DASHBOARD_KEY, years ?? "all"],
    queryFn: () => awardService.getDashboard(years),
    placeholderData: (previous) => previous,
  });
}

/** Docentes e discentes que o formulário oferece como premiados. */
export function useAwardPeople(enabled: boolean) {
  return useQuery({
    queryKey: PEOPLE_KEY,
    queryFn: myAwardService.listPeople,
    enabled,
  });
}

/** Categoria criada durante o cadastro: a API devolve a existente se o nome for equivalente. */
export function useCreateAwardCategory() {
  return useMutation({
    mutationKey: CREATE_OPTION_KEY,
    mutationFn: myAwardService.createCategory,
    onSuccess: () => invalidate([MY_CATEGORIES_KEY, CATEGORIES_KEY]),
    onError: (error) => toast.error(parseApiError(error)),
  });
}

/** Formas de concessão ou concedentes oferecidos no formulário. */
export function useAwardOptions(kind: AwardOptionKind, enabled: boolean) {
  return useQuery({
    queryKey: [ ...OPTIONS_KEY, kind, 'portal' ],
    queryFn: () => myAwardService.listOptions(kind),
    enabled,
  });
}

/** Concedente criado durante o cadastro: a API devolve o existente se o nome for equivalente. */
export function useCreateAwardGrantor() {
  return useMutation({
    mutationKey: CREATE_OPTION_KEY,
    mutationFn: myAwardService.createGrantor,
    onSuccess: () => invalidate([ OPTIONS_KEY ]),
    onError: (error) => toast.error(parseApiError(error)),
  });
}

/** Forma de concessão criada durante o cadastro; a API só aceita da coordenação. */
export function useCreateAwardGrantingType() {
  return useMutation({
    mutationKey: CREATE_OPTION_KEY,
    mutationFn: ({ name }: { name: string }) => awardService.createOption({ kind: 'granting-types', name }),
    onSuccess: () => invalidate([ OPTIONS_KEY ]),
    onError: (error) => toast.error(parseApiError(error)),
  });
}

/** Há item sendo criado no formulário: salvar agora gravaria o prêmio sem ele. */
export function useIsCreatingAwardOption() {
  return useIsMutating({ mutationKey: CREATE_OPTION_KEY }) > 0;
}

/** Gestão de uma das listas pela coordenação, com a contagem de prêmios. */
export function useManageAwardOptions(kind: AwardOptionKind) {
  const query = useQuery({
    queryKey: [ ...OPTIONS_KEY, kind, 'admin' ],
    queryFn: () => awardService.listOptions(kind),
  });
  // O nome aparece nos prêmios: renomear atualiza as listagens também.
  const keys = [ OPTIONS_KEY, AWARDS_KEY, MY_AWARDS_KEY ];

  return {
    query,
    add: useAwardMutation((name: string) => awardService.createOption({ kind, name }), [ OPTIONS_KEY ], 'Item cadastrado com sucesso!'),
    update: useAwardMutation(
      ({ id, name }: { id: number; name: string }) => awardService.updateOption({ kind, id, name }),
      keys,
      'Item atualizado com sucesso!',
    ),
    remove: useAwardMutation((id: number) => awardService.deleteOption({ kind, id }), [ OPTIONS_KEY ], 'Item excluído com sucesso!'),
  };
}

/** Prêmios em que o usuário logado é envolvido (área do portal). */
export function useMyAwards() {
  const awardsQuery = useQuery({
    queryKey: MY_AWARDS_KEY,
    queryFn: myAwardService.listAwards,
  });
  const categoriesQuery = useQuery({
    queryKey: MY_CATEGORIES_KEY,
    queryFn: myAwardService.listCategories,
  });
  const claimableQuery = useQuery({
    queryKey: CLAIMABLE_KEY,
    queryFn: myAwardService.listClaimable,
  });

  // Mudanças aqui também alteram o que a coordenação vê.
  const keys = [ MY_AWARDS_KEY, CLAIMABLE_KEY, AWARDS_KEY, CATEGORIES_KEY, DASHBOARD_KEY, PENDING_KEY, OPTIONS_KEY ];
  const importMutation = useMutation({
    mutationFn: (records: ImportAwardInput[]) =>
      myAwardService.importAwards(records),
    onSuccess: (result) => {
      invalidate(keys);
      toast.success(
        `${result.imported_count} prêmio(s) importado(s); ${result.linked_winners_count} vencedor(es) vinculado(s) a usuário.`,
      );
      if (result.skipped_duplicates.length > 0) {
        const rows = result.skipped_duplicates.map(({ award_index }) => award_index);
        toast.warning(
          `${rows.length} prêmio(s) já estavam registrados e foram pulados (itens ${rows.slice(0, 10).join(", ")}${rows.length > 10 ? ", ..." : ""}).`,
        );
      }
      if (result.unlinked_winners.length > 0) {
        const names = [...new Set(result.unlinked_winners.map(({ name }) => name))];
        toast.warning(
          `${result.unlinked_winners.length} vencedor(es) sem conta vinculada: ${names.slice(0, 5).join(", ")}${names.length > 5 ? ", ..." : ""}`,
        );
      }
    },
    onError: (error) => toast.error(parseApiError(error)),
  });

  return {
    awards: awardsQuery.data ?? [],
    categories: categoriesQuery.data ?? [],
    categoriesStatus: categoriesQuery,
    isLoading: awardsQuery.isLoading || categoriesQuery.isLoading,
    isError: awardsQuery.isError,
    refetch: awardsQuery.refetch,
    claimable: {
      awards: claimableQuery.data ?? [],
      isLoading: claimableQuery.isLoading,
      isError: claimableQuery.isError,
    },
    actions: {
      add: useSaveAwardMutation(myAwardService.createAward, keys, "Prêmio cadastrado com sucesso!"),
      update: useSaveAwardMutation(myAwardService.updateAward, keys, "Prêmio atualizado com sucesso!"),
      remove: useAwardMutation(myAwardService.deleteAward, keys, "Prêmio excluído com sucesso!"),
      leave: useAwardMutation(myAwardService.leave, keys, "Você saiu do prêmio."),
      claim: useAwardMutation(myAwardService.claim, keys, "Prêmio vinculado à sua conta!"),
      discard: useAwardMutation(myAwardService.discardAward, keys, 'Prêmio descartado.'),
      acknowledge: useAwardMutation(myAwardService.acknowledgeInclusion, [ MY_AWARDS_KEY, PENDING_KEY ], 'Aviso dispensado.'),
      include: useIncludeMutation(myAwardService.includeInCandidate, keys, 'Você foi incluído no prêmio escolhido.'),
      import: importMutation,
    },
  };
}
