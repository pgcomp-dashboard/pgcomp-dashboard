export function SubmissionBlockedNotice({ hasError }: { hasError: boolean }) {
  return (
    <p role="status" className="rounded-md border bg-muted/40 p-3 text-sm text-muted-foreground">
      {hasError
        ? 'Não foi possível verificar se o envio de prêmios está disponível. Você ainda pode editar os prêmios que já tem.'
        : 'O envio de prêmios por discentes está desligado pela coordenação. Você ainda pode editar os prêmios que já tem.'}
    </p>
  );
}
