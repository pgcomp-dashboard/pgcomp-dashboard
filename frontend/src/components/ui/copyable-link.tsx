import { cn } from "@/lib/utils";
import { Check, Copy } from "lucide-react";
import { useEffect, useState } from "react";
import { toast } from "sonner";

/** O desenho fica do tamanho do texto; a área de toque (after) chega a 44px de altura no celular. */
const COMPACT_TARGET = "relative inline-flex min-h-0 min-w-0 items-center rounded-sm outline-none after:absolute after:-inset-y-2.5 focus-visible:ring-[3px] focus-visible:ring-ring/50";

interface CopyableLinkProps {
  url: string;
  /** De que é o link, para o leitor de tela distinguir vários "Link" na mesma página. */
  name?: string;
}

/** A palavra "Link" (abre em nova aba) e o botão de copiar, no lugar da URL por extenso. */
export function CopyableLink({ url, name }: CopyableLinkProps) {
  const [copied, setCopied] = useState(false);

  useEffect(() => {
    if (!copied) return;
    const timer = setTimeout(() => setCopied(false), 2000);
    return () => clearTimeout(timer);
  }, [copied]);

  const copy = async () => {
    try {
      await navigator.clipboard.writeText(url);
      setCopied(true);
      toast.success("Link copiado.");
    } catch {
      toast.error("Não foi possível copiar o link.");
    }
  };

  const Icon = copied ? Check : Copy;
  const copyLabel = name ? `Copiar link: ${name}` : "Copiar link";

  return (
    <span className="inline-flex items-center gap-1.5 whitespace-nowrap">
      <a
        href={url}
        target="_blank"
        rel="noopener noreferrer"
        title={url}
        aria-label={name ? `Link: ${name}` : undefined}
        className={cn(COMPACT_TARGET, "font-medium text-primary underline underline-offset-4 after:-left-2 after:right-0")}
      >
        Link
      </a>
      <button
        type="button"
        aria-label={copyLabel}
        title="Copiar link"
        onClick={copy}
        className={cn(COMPACT_TARGET, "-mr-1 cursor-pointer p-1 text-muted-foreground transition-colors after:-right-3 after:left-0 hover:bg-accent hover:text-foreground")}
      >
        <Icon className={cn("size-3.5", copied && "text-green-700 dark:text-green-400")} aria-hidden />
      </button>
    </span>
  );
}

/** Texto em que cada URL aparece como "Link" + copiar. Dentro de um <label>, o clique neles não marca a caixa. */
export function LinkedText({ text }: { text: string }) {
  return <>{text.split(/(https?:\/\/[^\s()]+)/).map((part, i) => (i % 2 ? <CopyableLink key={i} url={part} /> : part))}</>;
}
