import { Badge } from '@/components/ui/badge';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { AlumniResponse, AlumniSurveySchema, applies, formatAnswer, formatSubmittedAt } from '@/features/alumni/types';

interface ResponseDialogProps {
  response: AlumniResponse | null;
  schema?: AlumniSurveySchema;
  onOpenChange: (open: boolean) => void;
}

/** Todas as respostas de um egresso, na ordem do formulário. Seções que não se aplicaram ficam de fora. */
export function ResponseDialog({ response, schema, onOpenChange }: ResponseDialogProps) {
  return (
    <Dialog open={!!response} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
        {response && (
          <>
            <DialogHeader>
              <DialogTitle className="flex flex-wrap items-center gap-2">
                {response.full_name}
                {!response.is_latest && <Badge variant="secondary">Substituída por resposta mais nova</Badge>}
              </DialogTitle>
              <DialogDescription>Enviada em {formatSubmittedAt(response.submitted_at)}</DialogDescription>
            </DialogHeader>
            {schema?.sections
              .filter((section) => applies(section, response.answers))
              .map((section) => (
                <section key={section.key} className="flex flex-col gap-3">
                  <h3 className="border-b pb-1 text-sm font-semibold uppercase tracking-wider text-muted-foreground">{section.title}</h3>
                  <dl className="flex flex-col gap-3">
                    {section.fields
                      .filter((field) => applies(field, response.answers))
                      .map((field) => (
                        <div key={field.key}>
                          <dt className="text-sm text-muted-foreground">{field.label}</dt>
                          <dd className="break-words font-medium">{formatAnswer(response.answers[field.key])}</dd>
                        </div>
                      ))}
                  </dl>
                </section>
              ))}
          </>
        )}
      </DialogContent>
    </Dialog>
  );
}
