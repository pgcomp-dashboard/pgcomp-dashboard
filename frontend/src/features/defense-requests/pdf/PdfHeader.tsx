import logoUrl from "@/features/defense-requests/pdf/logo-pgcomp.png";
import { Heading } from "@/components/pdf/heading/heading";
import { Text } from "@/components/pdf/text/text";
import { Image, View } from "@/lib/pdf-primitives";

const PROGRAM = "Programa de Pós-Graduação em Ciência da Computação";

// Proporção do arquivo do logo (320 × 528 px).
const LOGO = { width: 40, height: 66 };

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
        marginBottom: 8,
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
