/** ORCID para mostrar no campo: os zeros que o cadastro gravava na falta de um valem como vazio (ver App\Support\Orcid). */
export const orcidOrEmpty = (value: string | null | undefined) =>
  /^[0\s-]*$/.test(value ?? "") ? "" : (value ?? "");
