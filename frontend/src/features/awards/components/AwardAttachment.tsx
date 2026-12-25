import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { AwardDetail } from '@/features/awards/components/AwardDetail';
import { useAwardAttachment } from '@/features/awards/hooks/useAwardAttachment';
import { ExternalLink } from 'lucide-react';
import { useEffect, useState } from 'react';

function useObjectUrl(file: Blob | undefined) {
  const [ url, setUrl ] = useState<string>();
  useEffect(() => {
    if (!file) return;
    const objectUrl = URL.createObjectURL(file);
    setUrl(objectUrl);
    return () => {
      URL.revokeObjectURL(objectUrl);
      setUrl(undefined);
    };
  }, [ file ]);
  return url;
}

function AttachmentFile({ name, file }: { name: string; file: Blob | undefined }) {
  const url = useObjectUrl(file);
  if (!url) return <Skeleton className="h-5 w-48" aria-label="Carregando anexo" />;

  const isImage = file?.type.startsWith('image/');
  return (
    <a href={url} target="_blank" rel="noopener noreferrer" className="text-primary underline underline-offset-4">
      {isImage && <img src={url} alt="" className="mb-2 max-h-80 max-w-full rounded-md border object-contain" />}
      {name} <ExternalLink className="inline h-3.5 w-3.5" aria-hidden />
    </a>
  );
}

/** Comprovante do prêmio. Não mostra nada para quem não pode vê-lo ou quando não há anexo. */
export function AwardAttachment({ awardId }: { awardId: number }) {
  const { name, file, isError, retry } = useAwardAttachment(awardId);
  if (!name) return null;

  return (
    <AwardDetail label="Anexo" className="col-span-2">
      {isError ? (
        <div className="flex flex-wrap items-center gap-3">
          <span>Não foi possível carregar o anexo.</span>
          <Button variant="outline" size="sm" onClick={retry}>Tentar novamente</Button>
        </div>
      ) : (
        <AttachmentFile name={name} file={file} />
      )}
    </AwardDetail>
  );
}
