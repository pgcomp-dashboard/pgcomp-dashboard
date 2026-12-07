import { queryClient } from "@/lib/query-client";
import { DefenseRequest } from "@/features/defense-requests/types";
import { parseApiError } from "@/services/http-client";
import { DefenseRequestInput, DefenseScope, defenseRequestService } from "@/services/modules/defense-request.service";
import { keepPreviousData, useMutation, useQuery } from "@tanstack/react-query";
import { useEffect, useState } from "react";
import { toast } from "sonner";

const FORMS_KEY = ["defense-request-forms"];
const MINE_KEY = ["defense-requests", "mine"];
const ALL_KEY = ["defense-requests", "all"];

export function useDefenseRequestForms() {
  return useQuery({
    queryKey: FORMS_KEY,
    queryFn: defenseRequestService.listForms,
    staleTime: Infinity,
  });
}

export function useMyDefenseRequests(archived = false) {
  const list = useQuery({ queryKey: [...MINE_KEY, archived], queryFn: () => defenseRequestService.listMine(archived) });
  const refresh = () => queryClient.invalidateQueries({ queryKey: ["defense-requests"] });
  return { requests: list.data ?? [], isLoading: list.isLoading, isError: list.isError, refetch: list.refetch, refresh };
}

/** Gravar rascunho, enviar ou salvar alterações: diz o que aconteceu, inclusive com o e-mail à lista. */
export function useSaveDefenseRequest(scope: DefenseScope) {
  return useMutation({
    mutationFn: ({ id, ...input }: DefenseRequestInput & { id: number | null }) =>
      id ? defenseRequestService.update(scope, id, input) : defenseRequestService.create(scope, input),
    meta: { skipGlobalErrorToast: true },
    // As respostas levam CPF/Passaporte: não ficam no cache depois de usadas.
    gcTime: 0,
    onSuccess: (request, { intent }) => {
      if (intent === "draft") toast.success("Rascunho salvo.", { description: "Dá para continuar em qualquer navegador, em Acompanhar." });
      else if (intent === "save")
        toast.success("Alterações salvas.", { description: request.status === "submitted" ? "Nenhum e-mail foi reenviado." : undefined });
      else if (request.status === "awaiting_advisor") toast.success(`Solicitação enviada para ${request.advisor?.name ?? "seu orientador"} revisar.`);
      else listToast(request);
    },
    // Com erro também: pode ter mudado por fora. O wizard mostra o erro no lugar certo.
    onSettled: () => queryClient.invalidateQueries({ queryKey: ["defense-requests"] }),
  });
}

function listToast(request: DefenseRequest) {
  if (request.list_notification === "sent") toast.success("Solicitação enviada para a lista.");
  else if (request.list_notification === "not_configured")
    toast.warning("A solicitação foi gravada, mas a lista ainda não está configurada.", { description: "Nenhum e-mail foi enviado à lista." });
  else toast.warning("A solicitação foi gravada, mas o e-mail à lista falhou.", { description: "Use “Enviar e-mail à lista” nos detalhes para tentar de novo." });
}

export function useAllDefenseRequests(archived = false) {
  const list = useQuery({ queryKey: [...ALL_KEY, archived], queryFn: () => defenseRequestService.listAll(archived) });
  return { requests: list.data ?? [], isLoading: list.isLoading, isError: list.isError, refetch: list.refetch };
}

/** Arquivadas (só a lista), carregadas quando a aba abre. */
export function useArchivedDefenseRequests(scope: DefenseScope, enabled: boolean) {
  const list = useQuery({
    queryKey: [...(scope === "admin" ? ALL_KEY : MINE_KEY), true],
    queryFn: () => (scope === "admin" ? defenseRequestService.listAll(true) : defenseRequestService.listMine(true)),
    enabled,
  });
  return { requests: list.data ?? [], isLoading: list.isLoading, isError: list.isError, refetch: list.refetch };
}

/** Uma solicitação com CPF/Passaporte (quem edita e a coordenação). Não fica em cache depois de fechar. */
export function useDefenseRequestForEditing(scope: DefenseScope, id: number | undefined, enabled: boolean) {
  return useQuery({
    queryKey: ["defense-requests", "editing", scope, id],
    queryFn: () => defenseRequestService.show(scope, id!),
    enabled: enabled && id !== undefined,
    gcTime: 0,
  });
}

/** Abre a solicitação para editar, com CPF/Passaporte; 403 diz o motivo (arquivada, outro orientador). */
export function useOpenForEditing(scope: DefenseScope, onOpen: (request: DefenseRequest) => void) {
  return useMutation({
    mutationFn: (id: number) => defenseRequestService.show(scope, id),
    meta: { skipGlobalErrorToast: true },
    gcTime: 0,
    onSuccess: onOpen,
    onError: (error) => {
      queryClient.invalidateQueries({ queryKey: ["defense-requests"] });
      toast.error(parseApiError(error));
    },
  });
}

/** "Pronto": guarda a pessoa no cadastro de externos e a busca passa a trazê-la. */
export function useSaveExternalMember() {
  return useMutation({
    mutationFn: defenseRequestService.saveExternalMember,
    meta: { skipGlobalErrorToast: true },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ["defense-lookup", "members"] }),
  });
}

/** Arquivar, restaurar e apagar de vez (DefenseRequestPolicy decide quem pode). */
export function useDefenseRequestActions(scope: DefenseScope) {
  const refresh = () => queryClient.invalidateQueries({ queryKey: ["defense-requests"] });
  const onError = (error: unknown) => {
    refresh(); // pode ter mudado por fora (outra pessoa arquivou, apagou…)
    toast.error(parseApiError(error));
  };
  const meta = { skipGlobalErrorToast: true };

  const restore = useMutation({
    mutationFn: (id: number) => defenseRequestService.restore(scope, id),
    meta,
    onSuccess: () => {
      refresh();
      toast.success("Solicitação restaurada.");
    },
    onError,
  });

  const archive = useMutation({
    mutationFn: (id: number) => defenseRequestService.archive(scope, id),
    meta,
    onSuccess: (request) => {
      refresh();
      toast.success("Solicitação arquivada.", {
        description: "Ela fica em Arquivadas e pode ser restaurada.",
        action: { label: "Desfazer", onClick: () => restore.mutate(request.id) },
      });
    },
    onError,
  });

  const destroy = useMutation({
    mutationFn: (id: number) => defenseRequestService.destroy(scope, id),
    meta,
    onSuccess: () => {
      refresh();
      toast.success("Solicitação apagada.");
    },
    onError,
  });

  const notifyList = useMutation({
    mutationFn: (id: number) => defenseRequestService.notifyList(scope, id),
    meta,
    onSuccess: (request) => {
      refresh();
      listToast(request);
    },
    onError,
  });

  return { archive, restore, destroy, notifyList };
}

function useDebounced<T>(value: T, delay = 250) {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const id = setTimeout(() => setDebounced(value), delay);
    return () => clearTimeout(id);
  }, [value, delay]);
  return debounced;
}

/** Discentes para o autocompletar (sem busca: os orientandos de quem está logado). */
export function useStudentLookup(q: string, enabled = true, scope: DefenseScope = "portal") {
  const term = useDebounced(q.trim());
  return useQuery({
    queryKey: ["defense-lookup", "students", scope, term],
    queryFn: () => defenseRequestService.lookupStudents(scope, term),
    placeholderData: keepPreviousData,
    enabled,
  });
}

/** Membros de banca: docentes do PGCOMP e externos de bancas anteriores. */
export function useMemberLookup(q: string, enabled = true) {
  const term = useDebounced(q.trim());
  return useQuery({
    queryKey: ["defense-lookup", "members", term],
    queryFn: () => defenseRequestService.lookupMembers(term),
    placeholderData: keepPreviousData,
    enabled,
  });
}
