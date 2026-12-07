import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from "@/components/ui/command";
import { Input } from "@/components/ui/input";
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Label } from "@/components/ui/label";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import { MemberLinks } from "@/features/defense-requests/components/MemberLinks";
import { LookupFailed } from "@/features/defense-requests/components/StudentPicker";
import { useMemberLookup, useSaveExternalMember } from "@/features/defense-requests/hooks/useDefenseRequests";
import { identities, MemberKey, memberOrcid, memberProblems, parseOrcid } from "@/features/defense-requests/member";
import { DefenseFormField, ExternalMemberOutcome, isExternalMember, MemberOption, MemberValue } from "@/features/defense-requests/types";
import { cn } from "@/lib/utils";
import { parseApiError } from "@/services/http-client";
import { ApiError } from "@/types/common";
import { Pencil, Search, Trash2, UserPlus, X } from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";

interface MemberSlotProps {
  field: DefenseFormField;
  value: MemberValue | null;
  onChange: (value: MemberValue | null) => void;
  error?: string;
  /** Quem não pode ser escolhido aqui (já está em outra vaga, coorientador…). */
  isTaken: (option: MemberOption) => boolean;
  /** Pessoa da vaga é o orientador do discente. */
  isAdvisor: boolean;
  /** Vaga opcional aberta pelo usuário: pode ser fechada. */
  onRemove?: () => void;
}

const EMPTY: MemberValue = { user_id: null, name: "", affiliation: "", lattes: null, email: null, orcid: null, document: null };

const FIELDS: { key: MemberKey; label: string; aria: string; type?: string; placeholder: string; required?: boolean }[] = [
  { key: "name", label: "Nome", aria: "nome", placeholder: "Nome completo", required: true },
  { key: "affiliation", label: "Afiliação", aria: "afiliação", placeholder: "Ex.: UFPE", required: true },
  { key: "lattes", label: "Lattes ou perfil", aria: "Lattes", placeholder: "http://lattes.cnpq.br/…", required: true },
  { key: "email", label: "E-mail", aria: "e-mail", type: "email", placeholder: "nome@instituicao.br", required: true },
  { key: "orcid", label: "ORCID", aria: "ORCID", placeholder: "Opcional" },
  { key: "document", label: "CPF ou passaporte", aria: "CPF/Passaporte", placeholder: "Opcional" },
];

const OUTCOME: Record<ExternalMemberOutcome, (name: string) => [string, string?]> = {
  created: (name) => [`${name} salvo no cadastro.`],
  updated: (name) => [`Cadastro de ${name} atualizado.`],
  kept: (name) => [`${name} já estava no cadastro.`, "Suas alterações valem só nesta banca."],
  professor: () => ["Esta pessoa é docente do PGCOMP.", "Escolha pela busca."],
};

/**
 * Uma vaga da banca, em uma linha. Buscar e clicar preenche; quem nunca apareceu é
 * cadastrado num diálogo e entra no cadastro de externos (mesmo sem envio da solicitação).
 */
export function MemberSlot({ field, value, onChange, error, isTaken, isAdvisor, onRemove }: MemberSlotProps) {
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState("");
  // Pessoa em edição no diálogo; a vaga só muda em "Salvar".
  const [draft, setDraft] = useState<MemberValue | null>(null);
  // Como a pessoa estava ao abrir: sem mudança, "Salvar" não mexe no cadastro.
  const [before, setBefore] = useState<MemberValue | null>(null);
  const [problems, setProblems] = useState<Partial<Record<MemberKey, string>>>({});
  const [failure, setFailure] = useState<string | null>(null);
  const lookup = useMemberLookup(query, open);
  const save = useSaveExternalMember();

  const id = `member-${field.key}`;
  const options = (lookup.data ?? []).filter((o) => !isTaken(o));
  const bySource = (source: MemberOption["source"]) => options.filter((o) => o.source === source);
  const groups: [string, MemberOption[]][] = [
    ["Docentes do PGCOMP", bySource("pgcomp")],
    ["Externos", [...bySource("external"), ...bySource("previous")]],
  ];

  const edit = (member: MemberValue, snapshot: MemberValue | null, missing: Partial<Record<MemberKey, string>> = {}) => {
    setBefore(snapshot);
    setProblems(missing);
    setFailure(null);
    setDraft(member);
  };

  const closeSearch = () => {
    setOpen(false);
    setQuery("");
  };

  const pick = ({ source: _source, ...person }: MemberOption) => {
    const member = { ...EMPTY, ...person };
    closeSearch();
    const missing = memberProblems(field, member);
    // Cadastro incompleto (ex.: docente sem e-mail): completa no diálogo, já dizendo o que falta.
    if (Object.keys(missing).length === 0) onChange(member);
    else edit(member, member, missing);
  };

  const set = (key: MemberKey, text: string) => {
    setProblems(({ [key]: _drop, ...rest }) => rest);
    const required = key === "name" || key === "affiliation";
    setDraft((d) => ({ ...EMPTY, ...d, [key]: text || (required ? "" : null) }));
  };

  const done = async () => {
    if (!draft) return;
    const missing = memberProblems(field, draft);
    setProblems(missing);
    setFailure(null);
    if (Object.keys(missing).length > 0) return;

    const person: MemberValue = {
      ...draft,
      name: draft.name.trim(),
      affiliation: draft.affiliation.trim(),
      lattes: draft.lattes?.trim() || null,
      email: draft.email?.trim().toLowerCase() ?? null,
      orcid: parseOrcid(draft.orcid) || null,
      document: draft.document?.trim() || null,
    };
    const same = (a: MemberValue, b: MemberValue) =>
      (["name", "affiliation", "lattes", "email", "orcid"] as const).every((k) => (a[k] || null) === (b[k] || null));
    if (person.user_id || (person.external_member_id && before && same(before, person))) {
      onChange(person);
      setDraft(null);
      return;
    }
    try {
      const saved = await save.mutateAsync(person);
      onChange({ ...person, external_member_id: saved.external_member_id });
      setDraft(null);
      const [title, description] = OUTCOME[saved.outcome](person.name);
      if (saved.outcome === "created" || saved.outcome === "updated") toast.success(title, { description });
      else toast.warning(title, { description });
    } catch (e) {
      const apiError = e as ApiError;
      if (apiError.code === 422 && apiError.fieldErrors) {
        setProblems(Object.fromEntries(Object.entries(apiError.fieldErrors).map(([k, messages]) => [k, messages[0]])));
      } else if (apiError.code !== 401) {
        setFailure(`Não foi possível salvar: ${parseApiError(e)}`);
      }
    }
  };

  const filled = !!value?.name;
  const external = filled && isExternalMember(value) && !isAdvisor;

  return (
    <div data-testid={`slot-${field.key}`} role="group" aria-label={field.label} className="space-y-1">
      <div className="flex items-center gap-3">
        <Label htmlFor={id} className="w-20 shrink-0 text-sm font-normal text-muted-foreground">
          {field.label}
        </Label>

        {filled ? (
          <div className={cn("flex h-14 min-w-0 flex-1 items-center gap-2 rounded-md border bg-muted/30 pl-3 pr-1", error && "border-destructive/60")}>
            <div className="min-w-0 flex-1 text-sm">
              <p className="truncate font-medium">{value.name}</p>
              <p className="truncate text-xs text-muted-foreground">
                {[value.affiliation, value.email].filter(Boolean).join(" · ")}
                <MemberLinks member={value} />
              </p>
            </div>
            {isAdvisor && <Badge variant="secondary" className="shrink-0 text-[11px] font-normal">Orientador</Badge>}
            {external && <Badge variant="outline" className="shrink-0 text-[11px] font-normal">Externo</Badge>}
            {!memberOrcid(value) && (
              <button type="button" onClick={() => edit(value, value)} className="shrink-0 rounded-full border border-amber-500/50 bg-amber-500/10 px-2 py-0.5 text-[11px] text-amber-700 hover:bg-amber-500/20 dark:text-amber-400">
                Sem ORCID
              </button>
            )}
            <Button type="button" variant="ghost" size="icon" className="h-8 w-8 shrink-0" aria-label={`Editar ${field.label}`} onClick={() => edit(value, value)}>
              <Pencil className="h-3.5 w-3.5" />
            </Button>
            <Button type="button" variant="ghost" size="icon" className="h-8 w-8 shrink-0" aria-label={`Trocar ${field.label}`} onClick={() => onChange(null)}>
              <X className="h-3.5 w-3.5" />
            </Button>
          </div>
        ) : value ? (
          // Rascunho antigo com a pessoa pela metade.
          <Button id={id} type="button" variant="outline" className="h-14 flex-1 justify-start font-normal" onClick={() => edit(value, null)}>
            <Pencil className="h-4 w-4" /> Completar os dados
          </Button>
        ) : (
          <Popover
            open={open}
            onOpenChange={(next) => {
              setOpen(next);
              // Ao fechar sem escolher, a próxima abertura começa sem a busca antiga.
              if (!next) setQuery("");
            }}
          >
            <PopoverTrigger asChild>
              <Button
                id={id}
                type="button"
                variant="outline"
                className={cn("h-14 min-w-0 flex-1 justify-start gap-2 border-dashed font-normal text-muted-foreground", error && "border-destructive/60")}
              >
                <Search className="h-4 w-4" />
                Buscar por nome
              </Button>
            </PopoverTrigger>
            <PopoverContent className="w-(--radix-popover-trigger-width) min-w-[320px] p-0" align="start">
              <Command shouldFilter={false}>
                <CommandInput placeholder="Nome" value={query} onValueChange={setQuery} />
                <CommandList>
                  {/* "Cadastrar" está sempre na lista, então o CommandEmpty nunca aparece: o erro vem à parte. */}
                  {lookup.isError && !lookup.isFetching && (
                    <div className="px-3 py-2 text-sm">
                      <LookupFailed onRetry={() => lookup.refetch()} />
                    </div>
                  )}
                  <CommandEmpty>{lookup.isFetching ? "Buscando…" : "Ninguém encontrado."}</CommandEmpty>
                  {groups.map(([heading, items]) =>
                    items.length ? (
                      <CommandGroup key={heading} heading={heading}>
                        {items.map((option) => {
                          const key = `${option.source}-${identities(option)[0]}-${option.external_member_id ?? ""}`;
                          return (
                            <CommandItem key={key} value={key} onSelect={() => pick(option)}>
                              <span className="truncate">{option.name}</span>
                              <span className="ml-auto shrink-0 text-xs text-muted-foreground">{option.affiliation}</span>
                            </CommandItem>
                          );
                        })}
                      </CommandGroup>
                    ) : null,
                  )}
                  <CommandGroup>
                    <CommandItem
                      value="__manual__"
                      onSelect={() => {
                        edit({ ...EMPTY, name: query.trim() }, null);
                        closeSearch();
                      }}
                    >
                      <UserPlus className="h-4 w-4" />
                      {query.trim() ? `Cadastrar "${query.trim()}"` : "Cadastrar nova pessoa"}
                    </CommandItem>
                  </CommandGroup>
                </CommandList>
              </Command>
            </PopoverContent>
          </Popover>
        )}

        {onRemove && (
          <Button type="button" variant="ghost" size="icon" className="h-8 w-8 shrink-0" aria-label={`Remover ${field.label}`} onClick={onRemove}>
            <Trash2 className="h-3.5 w-3.5" />
          </Button>
        )}
      </div>
      {error && value && <p className="pl-[5.75rem] text-xs font-medium text-destructive">{error}</p>}

      <Dialog open={!!draft} onOpenChange={(next) => !next && !save.isPending && setDraft(null)}>
        <DialogContent className="sm:max-w-lg">
          <DialogHeader>
            <DialogTitle>{field.label}</DialogTitle>
          </DialogHeader>
          <form
            noValidate
            className="grid grid-cols-1 gap-x-3 gap-y-4 sm:grid-cols-2"
            onSubmit={(e) => {
              e.preventDefault();
              e.stopPropagation();
              void done();
            }}
          >
            {FIELDS.map((f) => {
              // Docente do cadastro: o nome vem do cadastro (para trocar a pessoa, use "Trocar").
              const locked = f.key === "name" && !!draft?.user_id;
              const inputId = `${id}-${f.key}`;
              return (
                <div key={f.key} className={cn("min-w-0 space-y-1.5", (f.key === "name" || f.key === "lattes") && "sm:col-span-2")}>
                  <Label htmlFor={inputId}>
                    {f.label}
                    {f.required && " *"}
                  </Label>
                  <Input
                    id={inputId}
                    type={f.type ?? "text"}
                    autoComplete="off"
                    aria-label={`${field.label}: ${f.aria}`}
                    aria-invalid={!!problems[f.key]}
                    placeholder={f.placeholder}
                    maxLength={f.key === "document" ? 40 : undefined}
                    value={draft?.[f.key] ?? ""}
                    readOnly={locked}
                    className={cn(locked && "bg-muted text-muted-foreground")}
                    onChange={(e) => set(f.key, e.target.value)}
                  />
                  {problems[f.key] && <p className="text-xs font-medium text-destructive">{problems[f.key]}</p>}
                </div>
              );
            })}
            {failure && (
              <p role="alert" className="text-xs font-medium text-destructive sm:col-span-2">
                {failure}
              </p>
            )}
            <DialogFooter className="sm:col-span-2">
              <Button type="button" variant="ghost" onClick={() => setDraft(null)} disabled={save.isPending}>
                Cancelar
              </Button>
              <Button type="submit" disabled={save.isPending}>
                {save.isPending ? "Salvando…" : "Salvar"}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
