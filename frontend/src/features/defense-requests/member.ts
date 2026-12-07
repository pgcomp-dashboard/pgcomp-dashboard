import { DefenseFormField, MemberValue } from "@/features/defense-requests/types";

/*
 * Pessoa da banca: ORCID, identidade e o que falta preencher.
 * Espelha App\Support\Orcid e App\Domain\DefenseRequests\CommitteeMember (a API confere de novo).
 */

const ORCID_FORMAT = /^(?:(?:https?:\/\/)?(?:www\.)?orcid\.org\/)?(\d{4})-?(\d{4})-?(\d{4})-?(\d{3}[\dX])\/?$/i;

/** Número ou link → 0000-0002-1825-0097; null = vazio (inclusive 0000-0000-0000-0000); false = inválido. */
export function parseOrcid(value: string | null | undefined): string | null | false {
  const text = (value ?? "").trim();
  if (!text) return null;
  const match = ORCID_FORMAT.exec(text);
  if (!match) return false;
  const digits = match.slice(1).join("").toUpperCase();
  if (/^0{16}$/.test(digits)) return null;
  // ISO 7064 mod 11-2.
  const total = [...digits.slice(0, 15)].reduce((sum, d) => (sum + Number(d)) * 2, 0);
  const check = (12 - (total % 11)) % 11;
  if ((check === 10 ? "X" : String(check)) !== digits[15]) return false;
  return match.slice(1).join("-").toUpperCase();
}

/** ORCID do campo próprio ou, em registros antigos, o link posto no lugar do Lattes. */
export const memberOrcid = (member: MemberValue) => parseOrcid(member.orcid) || parseOrcid(member.lattes) || null;

export interface MemberLink {
  label: string;
  text: string;
  href: string;
}

/** Links da pessoa: Lattes (ou perfil) e ORCID. */
export function memberLinks(member: MemberValue): MemberLink[] {
  const links: MemberLink[] = [];
  const { lattes } = member;
  if (lattes && /^https?:\/\//i.test(lattes) && !parseOrcid(lattes)) {
    links.push({ label: /lattes\.cnpq\.br/i.test(lattes) ? "Lattes" : "Perfil", text: lattes, href: lattes });
  }
  const orcid = memberOrcid(member);
  if (orcid) links.push({ label: "ORCID", text: orcid, href: `https://orcid.org/${orcid}` });
  return links;
}

export const normalizeName = (name: string) => name.trim().replace(/\s+/g, " ").toLowerCase();

/** Marcas que identificam a pessoa; uma em comum = a mesma pessoa. */
export function identities(member: MemberValue): string[] {
  const email = member.email?.trim().toLowerCase();
  const orcid = memberOrcid(member);
  return [
    member.user_id ? `id:${member.user_id}` : "",
    member.name.trim() ? `nome:${normalizeName(member.name)}` : "",
    email ? `email:${email}` : "",
    orcid ? `orcid:${orcid}` : "",
  ].filter(Boolean);
}

/** É um destes docentes? Com user_id vale o cadastro; digitado à mão, qualquer marca em comum. */
export function isOneOf(member: MemberValue, people: MemberValue[]): boolean {
  if (member.user_id) return people.some((p) => p.user_id === member.user_id);
  const mine = identities(member);
  return people.some((p) => identities(p).some((i) => mine.includes(i)));
}

export type MemberKey = "name" | "affiliation" | "lattes" | "email" | "orcid" | "document";

const URL_PATTERN = /^https?:\/\/\S+$/i;
const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

/** O que falta ou está errado em cada campo da pessoa. */
export function memberProblems(field: DefenseFormField, member: MemberValue): Partial<Record<MemberKey, string>> {
  const problems: Partial<Record<MemberKey, string>> = {};
  if (!member.name.trim()) problems.name = "Informe o nome.";
  if (!member.affiliation?.trim()) problems.affiliation = "Informe a afiliação.";
  if (!member.email?.trim()) problems.email = "Informe o e-mail.";
  else if (!EMAIL_PATTERN.test(member.email.trim())) problems.email = "E-mail inválido.";
  if (parseOrcid(member.orcid) === false) problems.orcid = "ORCID inválido: confira os 16 dígitos ou o link orcid.org.";
  if (member.lattes && !URL_PATTERN.test(member.lattes.trim())) problems.lattes = "O Lattes ou perfil deve ser um link (http://…).";
  else if (field.lattes_required && !member.lattes && !memberOrcid(member) && !problems.orcid) {
    problems.lattes = "Informe o link do Lattes (para estrangeiros ou sem Lattes, o ORCID ou o perfil institucional).";
  }
  return problems;
}
