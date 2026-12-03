import logoUrl from "@/features/defense-requests/pdf/logo-pgcomp.png";
import { Heading } from "@/components/pdf/heading/heading";
import { Text } from "@/components/pdf/text/text";
import { Image, View } from "@/lib/pdf-primitives";

const PROGRAM = "Programa de Pós-Graduação em Ciência da Computação";

// Proporção do arquivo do logo (320 × 528 px). O logo entra um pouco na margem (marginTop) para o
// topo ocupar o mesmo que o título sozinho: mais alto, o rodapé sobra numa página em branco.
const LOGO = { width: 35, height: 57.75 };

/** Topo dos PDFs da banca: logo do PGCOMP, nome do programa por extenso e título do documento. */
export function PdfHeader({
  title,
  level,
  context,
}: {
  title: string;
  level: 1 | 2;
  /** Complemento depois do nome do programa. */
  context?: string;
}) {
  return (
    <View
      style={{
        flexDirection: "row",
        alignItems: "center",
        gap: 14,
        marginTop: -16,
        marginBottom: 6,
      }}
    >
      <Image src={logoUrl} {...LOGO} alt="PGCOMP UFBA" />
      <View style={{ flex: 1 }}>
        <Text variant="xs" color="#6b7280" noMargin>
          {[PROGRAM, context].filter(Boolean).join(" · ")}
        </Text>
        <Heading level={level} noMargin>
          {title}
        </Heading>
      </View>
    </View>
  );
}
