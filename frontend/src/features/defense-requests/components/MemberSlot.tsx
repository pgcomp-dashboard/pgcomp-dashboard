import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from "@/components/ui/command";
import { Input } from "@/components/ui/input";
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
import { History, Pencil, Search, UserPlus, Users, X } from "lucide-react";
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
  { key: "lattes", label: "Lattes (ou perfil institucional)", aria: "Lattes", placeholder: "http://lattes.cnpq.br/…", required: true },
  { key: "email", label: "E-mail", aria: "e-mail", type: "email", placeholder: "nome@instituicao.br", required: true },
  { key: "orcid", label: "ORCID", aria: "ORCID", placeholder: "0000-0000-0000-0000 ou link" },
  { key: "document", label: "CPF/Passaporte (opcional)", aria: "CPF/Passaporte", placeholder: "Opcional" },
];

const OUTCOME: Record<ExternalMemberOutcome, (name: string) => [string, string?]> = {
  created: (name) => [`${name} entrou no cadastro de membros externos.`, "Da próxima vez, basta buscar pelo nome."],
  updated: (name) => [`Cadastro de ${name} atualizado.`],
  kept: (name) => [`${name} já está no cadastro, registrado por outra pessoa.`, "O que você preencheu vale só nesta banca; o cadastro não mudou."],
  professor: () => ["O e-mail ou o ORCID é de um docente do PGCOMP.", "Escolha a pessoa pela busca. O cadastro de externos não mudou."],
};

/**
 * Uma vaga da banca. O caminho normal é buscar e clicar: docente do PGCOMP traz os dados do
 * cadastro; externo já cadastrado traz os dele. Quem nunca apareceu é digitado e, em "Pronto",
 * entra no cadastro de externos (mesmo que a solicitação não seja enviada).
 */
export function MemberSlot({ field, value, onChange, error, isTaken, isAdvisor, onRemove }: MemberSlotProps) {
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState("");
  // Rascunho sem nome (só e-mail, por exemplo) reabre em edição: senão o digitado ficaria escondido.
  const [manual, setManual] = useState(!!value && !value.name);
  // Como a pessoa estava ao abrir a edição: sem mudança, "Pronto" não mexe no cadastro.
  const [before, setBefore] = useState<MemberValue | null>(null);
  const [problems, setProblems] = useState<Partial<Record<MemberKey, string>>>({});
  const [failure, setFailure] = useState<string | null>(null);
  // "Editando" só existe com valor: se a vaga for limpa por fora (remover/trocar), volta a "vazia".
  if (manual && !value) setManual(false);
  const lookup = useMemberLookup(query, open);
  const save = useSaveExternalMember();

  const id = `member-${field.key}`;
  const options = (lookup.data ?? []).filter((o) => !isTaken(o));
  const bySource = (source: MemberOption["source"]) => options.filter((o) => o.source === source);
  const groups: [string, MemberOption[]][] = [
    ["Docentes do PGCOMP", bySource("pgcomp")],
    ["Membros externos cadastrados", bySource("external")],
    ["Externos de bancas anteriores", bySource("previous")],
  ];

  const edit = (member: MemberValue, snapshot: MemberValue | null) => {
    setBefore(snapshot);
    setProblems({});
    setFailure(null);
    setManual(true);
    if (member !== value) onChange(member);
  };

  const closeSearch = () => {
    setOpen(false);
    setQuery("");
  };

  const pick = ({ source: _source, ...person }: MemberOption) => {
    const member = { ...EMPTY, ...person };
    closeSearch();
    const missing = memberProblems(field, member);
    if (Object.keys(missing).length === 0) {
      onChange(member);
      return;
    }
    // Cadastro incompleto (ex.: docente sem e-mail): completa aqui mesmo, já dizendo o que falta.
    edit(member, member);
    setProblems(missing);
  };

  const startManual = () => {
    edit({ ...EMPTY, name: query.trim() }, null);
    closeSearch();
  };

  const set = (key: MemberKey, text: string) => {
    setProblems(({ [key]: _drop, ...rest }) => rest);
    const required = key === "name" || key === "affiliation";
    onChange({ ...EMPTY, ...value, [key]: text || (required ? "" : null) });
  };

  const done = async () => {
    if (!value) return;
    const missing = memberProblems(field, value);
    setProblems(missing);
    setFailure(null);
    if (Object.keys(missing).length > 0) return;

    const person: MemberValue = {
      ...value,
      name: value.name.trim(),
      affiliation: value.affiliation.trim(),
      lattes: value.lattes?.trim() || null,
      email: value.email?.trim().toLowerCase() ?? null,
      orcid: parseOrcid(value.orcid) || null,
      document: value.document?.trim() || null,
    };
    const same = (a: MemberValue, b: MemberValue) =>
      (["name", "affiliation", "lattes", "email", "orcid"] as const).every((k) => (a[k] || null) === (b[k] || null));
    if (person.user_id || (person.external_member_id && before && same(before, person))) {
      onChange(person);
      setManual(false);
      return;
    }
    try {
      const saved = await save.mutateAsync(person);
      onChange({ ...person, external_member_id: saved.external_member_id });
      setManual(false);
      const [title, description] = OUTCOME[saved.outcome](person.name);
      if (saved.outcome === "created" || saved.outcome === "updated") toast.success(title, { description });
      else toast.warning(title, { description });
    } catch (e) {
      const apiError = e as ApiError;
      if (apiError.code === 422 && apiError.fieldErrors) {
        setProblems(Object.fromEntries(Object.entries(apiError.fieldErrors).map(([k, messages]) => [k, messages[0]])));
      } else if (apiError.code !== 401) {
        setFailure(`Não foi possível salvar no cadastro: ${parseApiError(e)}`);
      }
    }
  };

  const missingOrcid = !!value?.name && !memberOrcid(value);

  return (
    <div
      className={cn("space-y-2 rounded-lg border p-3", error && "border-destructive/60")}
      data-testid={`slot-${field.key}`}
      role="group"
      aria-label={field.label}
    >
      <div className="flex flex-wrap items-center justify-between gap-2">
        <Label htmlFor={id} className="text-sm font-medium">
          {field.label}
          {field.required && " *"}
        </Label>
        <div className="flex items-center gap-1">
          {isAdvisor && (
            <Badge variant="secondary" className="text-[11px] font-normal">
              Orientador
            </Badge>
          )}
          <Badge variant="outline" className="text-[11px] font-normal">
            {/* Conta para o mínimo de externos da resolução (Arts. 6º a 8º). */}
            {value?.name ? (isExternalMember(value) && !isAdvisor ? "Externo ao PGCOMP" : "PGCOMP") : field.substitute ? "Suplente" : "Titular"}
          </Badge>
          {onRemove && (
            <Button type="button" variant="ghost" size="icon" className="h-6 w-6" aria-label={`Remover ${field.label}`} onClick={onRemove}>
              <X className="h-3.5 w-3.5" />
            </Button>
          )}
        </div>
      </div>

      {value?.name && !manual ? (
        <div className="flex items-start justify-between gap-3 rounded-md bg-muted/50 px-3 py-2">
          <div className="min-w-0 text-sm">
            <p className="font-medium">{value.name}</p>
            <p className="text-muted-foreground">
              {value.affiliation || "sem afiliação"}
              <MemberLinks member={value} />
            </p>
            <p className="break-all text-muted-foreground">{value.email || "sem e-mail"}</p>
            {value.document && <p className="text-muted-foreground">CPF/Passaporte: {value.document}</p>}
          </div>
          <div className="flex shrink-0 gap-1">
            <Button type="button" variant="ghost" size="icon" className="h-7 w-7" aria-label={`Editar ${field.label}`} onClick={() => edit(value, value)}>
              <Pencil className="h-3.5 w-3.5" />
            </Button>
            <Button type="button" variant="ghost" size="icon" className="h-7 w-7" aria-label={`Trocar ${field.label}`} onClick={() => onChange(null)}>
              <X className="h-3.5 w-3.5" />
            </Button>
          </div>
        </div>
      ) : manual ? (
        <div className="grid grid-cols-1 gap-x-2 gap-y-3 sm:grid-cols-2">
          {FIELDS.map((f) => {
            // Docente do cadastro: o nome vem do cadastro (para trocar a pessoa, use "Trocar").
            const locked = f.key === "name" && !!value?.user_id;
            const inputId = `${id}-${f.key}`;
            return (
              <div key={f.key} className="min-w-0 space-y-1">
                <Label htmlFor={inputId} className="text-xs font-normal text-muted-foreground">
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
                  value={value?.[f.key] ?? ""}
                  readOnly={locked}
                  title={locked ? "Docente do cadastro: para trocar a pessoa, use Trocar" : undefined}
                  className={cn(locked && "bg-muted text-muted-foreground")}
                  onChange={(e) => set(f.key, e.target.value)}
                />
                {problems[f.key] && <p className="text-xs font-medium text-destructive">{problems[f.key]}</p>}
              </div>
            );
          })}
          <p className="text-xs text-muted-foreground sm:col-span-2">
            {value?.user_id
              ? "Vale só nesta banca; o cadastro do docente não muda."
              : "Em “Pronto”, os dados vão para o cadastro de membros externos, menos o CPF/Passaporte, que fica só nesta solicitação."}
          </p>
          {failure && (
            <p role="alert" className="text-xs font-medium text-destructive sm:col-span-2">
              {failure}
            </p>
          )}
          <div className="flex justify-end sm:col-span-2">
            <Button type="button" size="sm" variant="secondary" onClick={done} disabled={save.isPending}>
              {save.isPending ? "Salvando…" : "Pronto"}
            </Button>
          </div>
        </div>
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
            <Button id={id} type="button" variant="outline" className="w-full justify-start gap-2 font-normal text-muted-foreground">
              <Search className="h-4 w-4" />
              Buscar docente ou membro externo…
            </Button>
          </PopoverTrigger>
          <PopoverContent className="w-(--radix-popover-trigger-width) min-w-[320px] p-0" align="start">
            <Command shouldFilter={false}>
              <CommandInput placeholder="Digite um nome…" value={query} onValueChange={setQuery} />
              <CommandList>
                {/* "Cadastrar externo" está sempre na lista, então o CommandEmpty nunca aparece: o erro vem à parte. */}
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
                            {option.source === "previous" && <History className="h-3.5 w-3.5 text-muted-foreground" />}
                            {option.source === "external" && <Users className="h-3.5 w-3.5 text-muted-foreground" />}
                            <span className="truncate">{option.name}</span>
                            <span className="ml-auto shrink-0 text-xs text-muted-foreground">{option.affiliation}</span>
                          </CommandItem>
                        );
                      })}
                    </CommandGroup>
                  ) : null,
                )}
                <CommandGroup>
                  <CommandItem value="__manual__" onSelect={startManual}>
                    <UserPlus className="h-4 w-4" />
                    {query.trim() ? `Cadastrar externo "${query.trim()}"` : "Cadastrar membro externo"}
                  </CommandItem>
                </CommandGroup>
              </CommandList>
            </Command>
          </PopoverContent>
        </Popover>
      )}

      {missingOrcid && !manual && (
        <p className="text-xs text-amber-700 dark:text-amber-400">Sem ORCID: a CAPES pede quando a pessoa tem. Não impede o envio.</p>
      )}
      {error && (!manual || Object.keys(problems).length === 0) && <p className="text-xs font-medium text-destructive">{error}</p>}
    </div>
  );
}
