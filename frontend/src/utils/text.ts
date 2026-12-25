/** Normalização igual à da API: minúsculas, sem acentos, espaços colapsados. */
export const normalizeText = (text: string) =>
  text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/\s+/g, ' ').trim();
