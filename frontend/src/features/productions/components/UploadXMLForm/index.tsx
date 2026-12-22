import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from "@/components/ui/alert-dialog";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
  SheetTrigger,
} from "@/components/ui/sheet";
import { queryClient } from "@/lib/query-client";
import { parseApiError } from "@/services/http-client";
import { LattesUpdateResponse, productionService } from '@/services/modules/production.service';
import { useLattesXmlUploadAvailability } from "@/features/system-functions/hooks/useLattesXmlUploadAvailability";
import { refreshAwardsAfterLattes } from '@/features/awards/hooks/useAwards';
import { lattesAwardsSummaryText } from '@/features/awards/types';
import {
  FileText,
  HelpCircle,
  Loader2,
  PlayCircle,
  Upload,
  X,
} from "lucide-react";
import { ChangeEvent, DragEvent, useState } from "react";
import { useNavigate } from "react-router";
import { toast } from "sonner";

type UploadStatus = "idle" | "uploading" | "success" | "error";

function uploadWarnings(response?: LattesUpdateResponse): string[] {
  return [ response?.awards_error, response?.internationalization_error ].filter((warning): warning is string => Boolean(warning));
}

export default function UploadXMLForm({
  professorId,
  onSuccess,
}: {
  professorId?: string;
  onSuccess?: () => void;
}) {
  const navigate = useNavigate();
  const {
    shouldCheck,
    isLoading: isAvailabilityLoading,
    isUnavailable,
    hasError: availabilityError,
  } = useLattesXmlUploadAvailability();
  const [file, setFile] = useState<File | null>(null);
  const [status, setStatus] = useState<UploadStatus>("idle");
  const [showConfirmDialog, setShowConfirmDialog] = useState(false);
  const [isDragging, setIsDragging] = useState(false);
  const [uploadError, setUploadError] = useState("");

  function setSelectedFile(selectedFile?: File) {
    if (!selectedFile) return;
    if (!/\.(xml|zip)$/i.test(selectedFile.name)) {
      toast.error("Selecione um arquivo .XML ou .ZIP.");
      return;
    }
    setFile(selectedFile);
    setStatus("idle");
    setUploadError("");
  }

  function handleFileChange(e: ChangeEvent<HTMLInputElement>) {
    setSelectedFile(e.target.files?.[0]);
  }

  function handleDrop(event: DragEvent<HTMLLabelElement>) {
    event.preventDefault();
    setIsDragging(false);
    setSelectedFile(event.dataTransfer.files?.[0]);
  }

  async function onSubmit() {
    if (!file) return;
    setStatus("uploading");

    const formData = new FormData();
    formData.append("file", file);

    try {
      const response = professorId
        ? await productionService.uploadUserLattes(Number(professorId), formData)
        : await productionService.uploadLattes(formData);
      const awards = response?.awards_summary;
      const talks = response?.internationalization_summary;
      const reviews = response?.internationalization_review_summary;
      const summaries = [];
      if (awards) summaries.push(lattesAwardsSummaryText(awards));
      if (talks && (talks.created || talks.already_existing)) {
        summaries.push(`Palestras internacionais — ${talks.created} novas, ${talks.already_existing} já cadastradas.`);
      }
      if (reviews && (reviews.created || reviews.already_existing)) {
        summaries.push(`Revisões internacionais — ${reviews.created} novas, ${reviews.already_existing} já cadastradas.`);
      }
      if (talks?.created || reviews?.created) {
        void queryClient.invalidateQueries({ queryKey: ["my-intl-actions"] });
        void queryClient.invalidateQueries({ queryKey: ["my-intl-categories"] });
        void queryClient.invalidateQueries({ queryKey: ["intl-actions"] });
        void queryClient.invalidateQueries({ queryKey: ["intl-categories"] });
        void queryClient.invalidateQueries({ queryKey: ["intl-dashboard"] });
        void queryClient.invalidateQueries({ queryKey: ["public", "internationalization"] });
      }
      // Com algo a revisar, o aviso leva a quem revisa: o próprio usuário ou a coordenação.
      const reviewPath = professorId ? '/admin/awards' : '/portal/awards';
      const warnings = uploadWarnings(response);
      const notify = warnings.length > 0 ? toast.warning : toast.success;
      notify('Produções cadastradas com sucesso', {
        description: [ ...warnings, ...summaries ].join(' ') || undefined,
        duration: warnings.length > 0 || (awards && awards.created_to_review > 0) ? 15000 : undefined,
        action:
          awards && awards.created_to_review > 0
            ? {
              label: professorId ? 'Ver prêmios' : 'Ver Meus prêmios',
              onClick: () => navigate(reviewPath),
            }
            : undefined,
      });
      refreshAwardsAfterLattes();
      setStatus("success");

      await queryClient.invalidateQueries({
        queryKey: ["productions", professorId || "own"],
      });

      if (onSuccess) {
        onSuccess();
      } else {
        const redirectPath = professorId
          ? `/portal/productions?professorId=${professorId}`
          : "/portal/productions";
        navigate(redirectPath);
      }
    } catch (err) {
      setStatus("error");
      const message = parseApiError(err);
      setUploadError(message);
      toast.error(message);
      console.error("Erro ao criar produções:", err);
    }
  }

  async function handleConfirm() {
    setShowConfirmDialog(false);
    await onSubmit();
  }

  if (shouldCheck && isAvailabilityLoading) {
    return (
      <p className="text-sm text-muted-foreground">
        Verificando disponibilidade do envio de XML...
      </p>
    );
  }

  if (isUnavailable) {
    return (
      <p role="status" className="text-center text-sm text-muted-foreground">
        {availabilityError
          ? "Não foi possível verificar se o envio de XML está disponível."
          : "Não é possível enviar o xml agora, a função foi desabilitada"}
      </p>
    );
  }

  return (
    <div className="flex flex-col w-full items-center">
      <div className="flex flex-col w-full max-w-md gap-4 items-center">
        <div className="text-center w-full">
          <h2 className="text-lg sm:text-xl font-semibold">
            Adicionar com XML
          </h2>
          <div className="flex items-center justify-center gap-2 mt-1">
            <p className="text-sm text-muted-foreground">
              Envie o XML exportado do Lattes ou o ZIP dessa exportação,
              contendo somente um arquivo XML do currículo.
            </p>
            <Sheet>
              <SheetTrigger asChild>
                <Button
                  variant="ghost"
                  size="icon"
                  className="h-6 w-6 rounded-full hover:bg-primary/10"
                >
                  <HelpCircle className="h-4 w-4 text-primary" />
                </Button>
              </SheetTrigger>
              <SheetContent side="right" className="sm:max-w-xl">
                <SheetHeader className="mb-6 text-left">
                  <SheetTitle className="flex items-center gap-2 text-2xl">
                    <PlayCircle className="h-6 w-6 text-primary" />
                    Como exportar o XML do Lattes?
                  </SheetTitle>
                  <SheetDescription>
                    Siga o passo a passo no vídeo abaixo para obter seu arquivo
                    de produções.
                  </SheetDescription>
                </SheetHeader>
                <div className="relative aspect-video w-full overflow-hidden rounded-xl border bg-muted shadow-lg">
                  <iframe
                    className="h-full w-full"
                    src="https://www.youtube.com/embed/5n7aV5sUzMA?si=ZQvk35-fod67sV_8"
                    title="Como exportar currículo Lattes"
                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                    allowFullScreen
                  ></iframe>
                </div>
                <div className="mt-8 space-y-4">
                  <h4 className="font-semibold text-lg">Resumo simples:</h4>
                  <ol className="list-decimal list-inside space-y-2 text-sm text-muted-foreground">
                    <li>Acesse a Plataforma Lattes</li>
                    <li>Va em atualizar currículo lattes</li>
                    <li>
                      Clique em{" "}
                      <span className="font-medium text-foreground">
                        "Exportar"
                      </span>{" "}
                      no menu lateral
                    </li>
                    <li>
                      Selecione o formato{" "}
                      <span className="font-medium text-foreground">"XML"</span>
                    </li>
                    <li>
                      Clique em{" "}
                      <span className="font-medium text-foreground">
                        "Confirmar"
                      </span>{" "}
                      para baixar o arquivo
                    </li>
                  </ol>
                </div>
              </SheetContent>
            </Sheet>
          </div>
        </div>

        <div className="w-full space-y-3">
          {!file ? (
            <Label
              onDragOver={(event) => {
                event.preventDefault();
                setIsDragging(true);
              }}
              onDragLeave={(event) => {
                if (
                  !event.currentTarget.contains(event.relatedTarget as Node)
                ) {
                  setIsDragging(false);
                }
              }}
              onDrop={handleDrop}
              className={`flex h-32 w-full flex-col items-center justify-center rounded-lg border-2 border-dashed cursor-pointer transition-colors ${isDragging ? "border-primary bg-primary/10" : "bg-muted/30 hover:bg-muted/50"}`}
            >
              <div className="flex flex-col items-center justify-center py-4">
                <Upload className="h-8 w-8 text-muted-foreground mb-2" />
                <p className="text-sm text-muted-foreground">
                  <span className="font-medium text-primary">
                    {isDragging
                      ? "Solte o arquivo aqui"
                      : "Clique ou arraste o arquivo"}
                  </span>
                </p>
                <p className="text-xs text-muted-foreground">
                  XML do Lattes ou ZIP com apenas um XML do currículo
                </p>
              </div>
              <Input
                type="file"
                onChange={handleFileChange}
                accept=".zip,.xml"
                className="hidden"
              />
            </Label>
          ) : (
            <div className="flex items-center justify-between p-3 bg-muted/50 rounded-lg">
              <div className="flex items-center gap-2 min-w-0">
                <FileText className="h-5 w-5 text-muted-foreground shrink-0" />
                <div className="min-w-0">
                  <p className="text-sm font-medium line-clamp-1 break-all">
                    {file.name}
                  </p>
                  <p className="text-xs text-muted-foreground">
                    {(file.size / 1024).toFixed(1)} KB
                  </p>
                </div>
              </div>
              <Button
                variant="ghost"
                size="icon"
                className="h-8 w-8 shrink-0"
                onClick={() => setFile(null)}
              >
                <X className="h-4 w-4" />
              </Button>
            </div>
          )}

          {/* Submit Button */}
          <Button
            disabled={!file || status === "uploading"}
            onClick={() => setShowConfirmDialog(true)}
            className="w-full"
          >
            {status === "uploading" && (
              <Loader2 className="mr-2 h-4 w-4 animate-spin" />
            )}
            {status === "uploading" ? "Enviando..." : "Enviar arquivo"}
          </Button>

          <AlertDialog
            open={showConfirmDialog}
            onOpenChange={setShowConfirmDialog}
          >
            <AlertDialogContent>
              <AlertDialogHeader>
                <AlertDialogTitle>Importar Produções</AlertDialogTitle>
                <AlertDialogDescription>
                  Atenção: todas as produções registradas anteriormente serão
                  apagadas. Deseja continuar?
                </AlertDialogDescription>
              </AlertDialogHeader>
              <AlertDialogFooter>
                <AlertDialogCancel>Cancelar</AlertDialogCancel>
                <AlertDialogAction onClick={handleConfirm}>
                  Continuar
                </AlertDialogAction>
              </AlertDialogFooter>
            </AlertDialogContent>
          </AlertDialog>

          {/* Status Messages */}
          {status === "success" && (
            <div className="p-3 bg-green-50 text-green-700 rounded-lg text-sm border border-green-200 text-center">
              Arquivo enviado com sucesso!
            </div>
          )}
          {status === "error" && (
            <div className="whitespace-pre-line p-3 bg-red-50 text-red-700 rounded-lg text-sm border border-red-200 text-center">
              {uploadError}
            </div>
          )}
        </div>
      </div>
    </div>
  );
}
