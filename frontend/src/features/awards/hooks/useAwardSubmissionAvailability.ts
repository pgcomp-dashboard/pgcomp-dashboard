import { useLattesXmlUploadAvailability } from '@/features/system-functions/hooks/useLattesXmlUploadAvailability';

/** Com o "Envio de XML Lattes" desligado, discente não cadastra nem importa prêmios; editar continua liberado. */
export function useAwardSubmissionAvailability() {
  const availability = useLattesXmlUploadAvailability();
  const isPending = availability.shouldCheck && availability.isLoading;

  return {
    isPending,
    isBlocked: availability.isUnavailable,
    canSubmit: !isPending && !availability.isUnavailable,
    hasError: availability.hasError,
  };
}
