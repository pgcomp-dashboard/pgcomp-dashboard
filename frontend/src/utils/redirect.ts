/**
 * Destino recebido pela URL: só caminhos internos do portal ("/x"; nunca
 * "//host", "/\host" ou URL absoluta). Tabulação e quebra de linha ficam de fora
 * porque o navegador as remove, e "/<tab>/host" viraria "//host".
 */
export function internalPath(value: string | null): string | null {
  return value && /^\/(?![/\\])[^\t\r\n]*$/.test(value) ? value : null;
}
