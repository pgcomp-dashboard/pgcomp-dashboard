import { Button } from '@/components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useLattesXmlUploadAvailability } from '@/features/system-functions/hooks/useLattesXmlUploadAvailability';
import { parseApiError } from '@/services/http-client';
import { FileText, Loader2, Upload, X } from 'lucide-react';
import { ChangeEvent, useEffect, useRef, useState } from 'react';

const MAX_FILE_BYTES = 5 * 1024 * 1024;

interface LattesAwardsImportDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  isImporting: boolean;
  onImport: (file: File) => Promise<unknown>;
}

/** Envia o currículo ao mesmo endpoint do cadastro manual; só os prêmios são importados. */
export function LattesAwardsImportDialog({ open, onOpenChange, isImporting, onImport }: LattesAwardsImportDialogProps) {
  const availability = useLattesXmlUploadAvailability();
  const [ file, setFile ] = useState<File | null>(null);
  const [ error, setError ] = useState<string | null>(null);
  const inputRef = useRef<HTMLInputElement>(null);

  useEffect(() => {
    if (!open) {
      setFile(null);
      setError(null);
    }
  }, [ open ]);

  const handleFileChange = (event: ChangeEvent<HTMLInputElement>) => {
    const selected = event.target.files?.[0];
    event.target.value = '';
    if (!selected) return;

    if (!/\.(xml|zip)$/i.test(selected.name)) {
      setError('Selecione o XML exportado do Lattes ou o ZIP dessa exportação.');
      return;
    }
    if (selected.size > MAX_FILE_BYTES) {
      setError('O arquivo excede o limite de 5 MB.');
      return;
    }
    setFile(selected);
    setError(null);
  };

  const handleImport = async () => {
    if (!file) return;
    try {
      await onImport(file);
      onOpenChange(false);
    } catch (importError) {
      setError(parseApiError(importError));
    }
  };

  const unavailable = availability.shouldCheck && (availability.isLoading || availability.isUnavailable);

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="grid-cols-1 sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Importar do Lattes</DialogTitle>
          <DialogDescription>
            Envie o XML exportado do Lattes ou o ZIP dessa exportação. Só os prêmios do currículo são
            importados: suas produções e projetos não mudam. Os que ficarem incompletos aparecem em “A revisar”.
          </DialogDescription>
        </DialogHeader>

        {availability.shouldCheck && availability.isLoading ? (
          <p className="text-sm text-muted-foreground">Verificando se o envio de XML está disponível…</p>
        ) : availability.isUnavailable ? (
          <p role="status" className="text-sm text-muted-foreground">
            {availability.hasError
              ? 'Não foi possível verificar se o envio de XML está disponível.'
              : 'Não é possível enviar o XML agora: a função foi desabilitada pela coordenação.'}
          </p>
        ) : (
          <div className="space-y-3">
            <Input
              ref={inputRef}
              type="file"
              accept=".xml,.zip"
              className="hidden"
              aria-label="Arquivo do Currículo Lattes"
              disabled={isImporting}
              onChange={handleFileChange}
            />
            {file ? (
              <div className="flex items-center justify-between gap-2 rounded-lg bg-muted/50 p-3">
                <div className="flex min-w-0 items-center gap-2">
                  <FileText className="h-5 w-5 shrink-0 text-muted-foreground" />
                  <span className="truncate text-sm font-medium">{file.name}</span>
                </div>
                <Button
                  type="button"
                  variant="ghost"
                  size="icon"
                  aria-label="Remover arquivo selecionado"
                  disabled={isImporting}
                  onClick={() => setFile(null)}
                >
                  <X className="h-4 w-4" />
                </Button>
              </div>
            ) : (
              <Button type="button" variant="outline" className="w-full gap-2" onClick={() => inputRef.current?.click()}>
                <Upload className="h-4 w-4" />
                Selecionar arquivo (máximo 5 MB)
              </Button>
            )}
            {error && (
              <p role="alert" className="whitespace-pre-line rounded-md border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive">
                {error}
              </p>
            )}
          </div>
        )}

        <DialogFooter>
          <Button type="button" variant="outline" disabled={isImporting} onClick={() => onOpenChange(false)}>
            Cancelar
          </Button>
          <Button type="button" disabled={!file || isImporting || unavailable} onClick={handleImport}>
            {isImporting && <Loader2 className="h-4 w-4 animate-spin" />}
            {isImporting ? 'Importando…' : 'Importar prêmios'}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
