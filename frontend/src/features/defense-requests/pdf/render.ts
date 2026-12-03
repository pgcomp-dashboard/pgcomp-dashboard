import type { ReactElement } from "react";

/*
 * PDF no navegador com Forme (motor WASM, ~20 MB): carregado só no primeiro export.
 * Usa o build `pkg-web` (init explícito pela URL do .wasm) para o Vite não precisar de
 * plugin de WASM; o build "bundler" importa o .wasm como módulo ES.
 */
let engine: Promise<{
  renderPdf: (json: string) => Uint8Array;
  serialize: (el: ReactElement) => unknown;
}> | null = null;

function loadEngine() {
  engine ??= (async () => {
    const [wasm, wasmUrl, react] = await Promise.all([
      import("@formepdf/core/pkg-web/forme.js"),
      import("@formepdf/core/pkg-web/forme_bg.wasm?url"),
      import("@formepdf/react"),
    ]);
    await wasm.default({ module_or_path: wasmUrl.default });
    return {
      renderPdf: wasm.render_pdf,
      serialize: react.serialize as (el: ReactElement) => unknown,
    };
  })().catch((error) => {
    engine = null; // deixa tentar de novo
    throw error;
  });
  return engine;
}

type PdfNode = {
  kind?: { type: string; src?: string };
  children?: PdfNode[];
};

const dataUris = new Map<string, Promise<string>>();

/** O motor não busca URLs: cada imagem vira data URI (baixada só no primeiro export). */
function dataUri(url: string): Promise<string> {
  const cached = dataUris.get(url);
  if (cached) return cached;
  const loading = (async () => {
    const response = await fetch(url);
    if (!response.ok) throw new Error(`Imagem do PDF: ${response.status} ${url}`);
    const blob = await response.blob();
    return new Promise<string>((resolve, reject) => {
      const reader = new FileReader();
      reader.onload = () => resolve(reader.result as string);
      reader.onerror = () => reject(reader.error);
      reader.readAsDataURL(blob);
    });
  })().catch((error) => {
    dataUris.delete(url); // deixa tentar de novo
    throw error;
  });
  dataUris.set(url, loading);
  return loading;
}

async function embedImages(node: PdfNode): Promise<void> {
  if (node.kind?.type === "Image" && node.kind.src && !node.kind.src.startsWith("data:")) {
    node.kind.src = await dataUri(node.kind.src);
  }
  await Promise.all((node.children ?? []).map(embedImages));
}

export async function renderPdf(document: ReactElement): Promise<Blob> {
  const { renderPdf, serialize } = await loadEngine();
  const tree = serialize(document) as PdfNode;
  await embedImages(tree);
  const bytes = renderPdf(JSON.stringify(tree));
  return new Blob([bytes.slice().buffer], { type: "application/pdf" });
}

export async function downloadPdf(document: ReactElement, filename: string) {
  const url = URL.createObjectURL(await renderPdf(document));
  const link = Object.assign(window.document.createElement("a"), {
    href: url,
    download: filename,
  });
  link.click();
  setTimeout(() => URL.revokeObjectURL(url), 10_000);
}

/** "Qualificação de Mestrado - Fulano.pdf" sem caracteres que atrapalham o sistema de arquivos. */
export const pdfFilename = (...parts: string[]) =>
  `${parts
    .filter(Boolean)
    .join(" - ")
    .replace(/[\\/:*?"<>|]+/g, " ")
    .replace(/\s+/g, " ")
    .trim()}.pdf`;
