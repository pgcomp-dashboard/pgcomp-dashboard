import { Divider } from "@/components/pdf/divider/divider";
import { Heading } from "@/components/pdf/heading/heading";
import { KeyValue } from "@/components/pdf/key-value/key-value";
import { PageNumber } from "@/components/pdf/page-number/page-number";
import { Section } from "@/components/pdf/section/section";
import { PdfcnThemeProvider } from "@/components/pdf/theme-provider";
import {
  DefenseAnswers,
  DefenseForm,
  DefenseFormField,
  DefenseRequest,
  formatDate,
  groupBySection,
  isMember,
  lastEditText,
  MemberValue,
  STATUS_LABEL,
} from "@/features/defense-requests/types";
import { memberLinks, normalizeName } from "@/features/defense-requests/member";
import { PdfHeader } from "@/features/defense-requests/pdf/PdfHeader";
import { pgcompPdfTheme } from "@/features/defense-requests/pdf/theme";
// Link direto do Forme: o serializador não reconhece um Link embrulhado dentro de Text.
import { Document, Link, Page } from "@formepdf/react";
import type { ReactNode } from "react";

const when = (iso: string | null) =>
  iso
    ? new Date(iso).toLocaleString("pt-BR", {
        dateStyle: "short",
        timeStyle: "short",
      })
    : "—";

/** Pessoa da banca no PDF: links clicáveis; CPF/Passaporte nunca entra. */
function memberValue(member: MemberValue, advisor: unknown): ReactNode[] {
  const isAdvisor =
    typeof advisor === "string" &&
    normalizeName(advisor) === normalizeName(member.name);
  const head = `${member.name}${isAdvisor ? " (orientador)" : ""} · ${member.affiliation || "sem afiliação"}`;
  return [
    member.email ? `${head} · ${member.email}` : head,
    ...memberLinks(member).flatMap((link) => [
      ` · ${link.label}: `,
      <Link key={link.label} href={link.href}>
        {link.text}
      </Link>,
    ]),
  ];
}

function answerValue(
  field: DefenseFormField,
  answers: DefenseAnswers,
): ReactNode {
  const value = answers[field.key];
  if (field.type === "confirm") return value ? "Sim" : "Não";
  if (field.type === "date") return formatDate(value as string);
  if (field.type === "member")
    return isMember(value) ? memberValue(value, answers.advisor) : "—";
  return typeof value === "string" && value.trim() ? value : "—";
}

/** PDF de uma solicitação: situação e todas as respostas, na ordem do formulário. */
export function DefenseRequestPdf({
  request,
  form,
}: {
  request: DefenseRequest;
  form: DefenseForm;
}) {
  const answers = request.answers;
  // O provider fica por fora: ele fixa o tema e devolve o próprio Document para o serializador.
  return (
    <PdfcnThemeProvider theme={pgcompPdfTheme}>
      <Document
        title={`${request.type_label} - ${answers.student_name ?? ""}`}
        author="PGCOMP - UFBA"
        lang="pt-BR"
      >
        <Page size="A4" margin={48}>
          <PdfHeader
            level={1}
            title={request.type_label}
            context="Solicitação de banca"
          />
          <KeyValue
            divided
            size="sm"
            items={[
              { key: "Discente", value: String(answers.student_name ?? "—") },
              {
                key: "Orientador(a)",
                value: request.advisor?.name ?? String(answers.advisor ?? "—"),
              },
              {
                key: "Situação",
                value: request.archived_at
                  ? `${STATUS_LABEL[request.status]} (arquivada)`
                  : STATUS_LABEL[request.status],
              },
              { key: "Aberta em", value: when(request.created_at) },
              {
                key: "Enviada à coordenação",
                value: when(request.submitted_at),
              },
              ...(lastEditText(request)
                ? [{ key: "Alteração", value: lastEditText(request)! }]
                : []),
            ]}
          />
          {groupBySection(form.fields).map(([section, fields]) => {
            const shown = fields.filter(
              (f) =>
                // Confirmação que não existia quando foi enviada não vira "Não".
                !(
                  request.submitted_at &&
                  f.type === "confirm" &&
                  !(f.key in answers)
                ) &&
                (f.required ||
                !["", null, undefined, false].includes(answers[f.key] as never)),
            );
            if (shown.length === 0) return null;
            return (
              <Section key={section} spacing="sm">
                <Heading level={3}>{section}</Heading>
                {shown.map((f) => (
                  // Cada resposta inteira na mesma página (rótulo e valor juntos).
                  <KeyValue
                    key={f.key}
                    direction="vertical"
                    size="sm"
                    noWrap
                    items={[
                      {
                        key: request.confirmation_labels[f.key] ?? f.label,
                        value: answerValue(f, answers),
                        valueStyle:
                          f.type === "textarea"
                            ? { textAlign: "justify" }
                            : undefined,
                      },
                    ]}
                  />
                ))}
              </Section>
            );
          })}
          <Divider spacing="md" />
          <PageNumber
            format="Página {page} de {total}"
            align="right"
            size="xs"
            muted
            fixed
          />
        </Page>
      </Document>
    </PdfcnThemeProvider>
  );
}
