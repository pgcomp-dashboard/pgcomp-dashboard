import { publisherService } from '@/services/modules/publisher.service';
import { Publisher } from '@/types/academic';
import { useQuery } from '@tanstack/react-query';

/** Conferência pendente é a que veio do Lattes sem casar com nenhuma cadastrada. */
export function isPendingConference(publisher?: Publisher | null): publisher is Publisher {
  return publisher?.publisher_type === 'conference' && publisher.is_approved === false;
}

export function usePublisherSuggestions(publisher: Publisher | null) {
  const enabled = isPendingConference(publisher);

  return useQuery({
    queryKey: [ 'publisher-suggestions', publisher?.name ],
    queryFn: () => publisherService.getConferenceSuggestions(publisher!.name),
    enabled,
    staleTime: 5 * 60 * 1000,
  });
}
