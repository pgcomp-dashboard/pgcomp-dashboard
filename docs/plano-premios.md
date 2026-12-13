# Plano: prêmios sem duplicatas, reivindicação e listagem pública com filtros

> **Status: implementado em 2026-12-12** (branch `alisson/premios-duplicatas`). Este é o acordo fechado com o usuário. Na implementação, siga este documento; se o código pedir algo diferente, pergunte antes de mudar. Ao terminar, atualize `docs/funcionalidades.md` e troque o status para "implementado".

A spec com critérios de aceite (CA-xx) está em `docs/spec-premios.md`. Termos em itálico seguem o glossário de `docs/visao-geral.md`. A decisão do índice único está em `docs/adr/0001-chave-de-duplicata-de-premios.md`. O pedido original está em `problema.md`, na raiz.

## Ponto de partida

O módulo de prêmios já existe: CRUD do usuário (`User/AwardController`), do admin (`Admin/AwardController`), CRUD de categorias, importação em JSON e listagem pública `/premios`. A entrega é **evolução**, não reescrita, e mantém as tabelas `awards`, `award_winners` e `award_categories`.

Lacunas encontradas no código atual:

- Não há verificação de duplicata (`AwardService::create` insere direto).
- `Award::scopeOfUser` filtra por quem cadastrou (`awards.user_id`). Um premiado que não cadastrou não vê o prêmio em "Meus prêmios" nem consegue editar (`denyUnlessOwner`).
- **Bug:** `AwardFormDialog.tsx` carrega os nomes de `/api/admin/professors` e `/api/admin/students`, que são rotas só de admin. Para docente e discente comuns, o combo de premiados não carrega.
- O front envia só o nome do premiado, e o back adivinha o usuário por nome e tipo (`resolveWinnerUsers`). Quando há homônimos, o premiado fica sem vínculo.
- O prêmio não tem nome. Tem só `description`, `year`, `scope`, categoria e URL.
- Só o admin cria categorias.

## Modelo de dados (migration nova)

Na tabela `awards`:

| Coluna | Regra |
|---|---|
| `title` (string, nulo) | *Nome do prêmio* (ex.: "Best Paper – SBES 2024"). Obrigatório no cadastro e na edição, exceto para admin. Os prêmios antigos ficam nulos |
| `source` (string, enum `AwardSource`) | `manual`, `spreadsheet`, `lattes` ou `social_media`. O cadastro manual grava `manual`, a importação JSON grava `spreadsheet` e os prêmios existentes recebem `manual` |
| `source_reference` (string, nulo) | Id ou URL na origem, para os importadores futuros não importarem o mesmo prêmio duas vezes |
| `duplicate_key` (string, nulo, **índice único**) | Hash de categoria + ano + nome do prêmio normalizado + identidades dos premiados ordenadas. Fica `NULL` quando o prêmio não tem nome. Veja a ADR 0001 |
| `possible_duplicate_of` (FK para `awards`, nulo, `nullOnDelete`) | Marca o prêmio mais novo quando duas chaves passam a coincidir sem que ninguém esteja cadastrando (veja "Recálculo da chave") |

**Normalização** do nome do prêmio, de categoria e de pessoa: minúsculas, sem acentos e com espaços colapsados e aparados.

**Identidade do premiado:** o `user_id`, se vinculado; senão, `recipient_type` + nome normalizado.

Nada é preenchido por seeder. Valores padrão e o backfill de `source` ficam na própria migration.

## Regras de negócio

### Duplicata e duplicata parcial

- **Duplicata**: mesma `duplicate_key`. É recusada sem opção de confirmar, com 409 "Este prêmio já está registrado" e o id do prêmio existente. A edição ignora o próprio prêmio.
- **Duplicata parcial**: mesma categoria e mesmo ano, pelo menos um premiado em comum (pela identidade) e não é duplicata. Isso cobre o nome do prêmio diferente, o conjunto de premiados diferente e o prêmio antigo sem nome. O back responde 409 com a lista `similar` (id, título, ano, premiados). O front pergunta "Já existe um prêmio parecido: … É outro prêmio?" e, se o usuário confirmar, reenvia com `confirm_similar=true`.
- **Corrida**: o `AwardDuplicateChecker` consulta antes de gravar. Se dois cadastros chegarem juntos, o índice único barra o segundo. A violação de chave do banco (SQLSTATE 23000 em `duplicate_key`) é capturada e vira o mesmo 409 de duplicata.
- A verificação fica num lugar só (`AwardDuplicateChecker`), usado pelo cadastro, pela edição, pela importação, pela reivindicação e pelos importadores futuros.

### Quem participa

- Qualquer docente ou discente cadastrado pode ser premiado vinculado. Também dá para digitar o nome de alguém sem conta (externo ou técnico) como premiado não vinculado.
- O front envia o `user_id` de quem foi escolhido no combo, e o cadastro manual deixa de adivinhar o usuário pelo nome. A importação continua resolvendo pelo nome.
- Quem não é admin precisa estar entre os premiados ao cadastrar. Um admin pode cadastrar em nome de outros.
- No combo, aparecem primeiro os orientandos e coorientandos (se quem cadastra é docente) ou o orientador e o coorientador (se é discente).

### Envolvidos, edição e exclusão

- "Meus prêmios" lista os prêmios em que o usuário é *envolvido* (cadastrante ou premiado vinculado).
- Qualquer envolvido edita, e a edição vale para todos. Quem edita sem ser admin precisa continuar entre os premiados.
- Se um coautor retirar o cadastrante da lista de premiados, o cadastrante continua envolvido.
- Só o cadastrante ou um admin exclui.
- **Sair do prêmio**: vale para quem é premiado vinculado e não é o cadastrante. O vínculo some, o nome continua como premiado sem vínculo e a chave é recalculada.
- Não há aviso por e-mail a quem é incluído num prêmio (melhoria futura).

### Reivindicar prêmio

- Uma conta nova **nunca** é vinculada automaticamente a premiados antigos.
- O usuário reivindica um premiado sem vínculo. O sistema confere se o nome normalizado do premiado é igual ao nome normalizado do usuário. O tipo não precisa bater: um ex-discente que hoje é docente pode reivindicar, e o premiado continua registrado com o tipo original.
- A reivindicação vale na hora, sem aprovação.
- É recusada com 422 em três casos: o premiado já tem vínculo, o usuário já é premiado vinculado no mesmo prêmio, ou o nome não bate.
- Se a chave recalculada coincidir com a de outro prêmio, a reivindicação **é aceita** e segue a regra do recálculo abaixo (marca de possível duplicata).

### Recálculo da chave

- A chave é recalculada em toda gravação do prêmio: ao criar, editar, sair, reivindicar ou importar.
- **Exclusão de usuário:** um observer em `User` guarda, no `deleting`, os ids dos prêmios em que o usuário é premiado vinculado. No `deleted` (depois de o banco anular o vínculo por `nullOnDelete`), recalcula a chave desses prêmios. Roda na mesma requisição, sem fila.
- **Colisão no recálculo:** o prêmio mais antigo (menor id) fica com a chave. O mais novo fica com chave `NULL` e com `possible_duplicate_of` apontando para o mais antigo. O admin vê o selo "Possível duplicata de #id" e decide; nada é apagado automaticamente.
- Quando um prêmio é editado ou excluído, os prêmios marcados como `possible_duplicate_of` dele são recalculados. Se a colisão desaparecer, eles recebem a chave de volta e a marca é limpa.

### Categorias

- No formulário, "Não encontrou? Criar categoria" chama `POST portal/award-categories`, disponível a qualquer usuário logado e aprovado.
- Se já existir uma categoria com o mesmo nome normalizado, o back devolve a categoria existente.
- A categoria fica em uso imediato, sem aprovação. O admin continua podendo renomear ou excluir.

### Importação em lote

- `ImportAwardsRequest` aceita `awards.*.title` como opcional.
- Linhas com título que forem duplicata exata são **puladas** e aparecem em `skipped_duplicates`, sem abortar o lote. Duplicatas parciais entram normalmente.

## API (backend)

Rotas novas no grupo `portal` com `approved` (`routes/api.php`), em kebab-case:

| Rota | Função |
|---|---|
| `GET portal/award-people` | Docentes e discentes (id, nome, tipo), com orientador e orientandos de quem chama marcados para aparecerem primeiro. Substitui as rotas de admin no formulário |
| `POST portal/award-categories` | Cria uma categoria ou devolve a existente |
| `GET portal/awards/claimable` | Prêmios com premiado sem vínculo cujo nome normalizado é igual ao do usuário |
| `POST portal/awards/{award}/winners/{winner}/claim` | Reivindicar |
| `POST portal/awards/{award}/leave` | Sair do prêmio (204) |

Rotas que mudam:

- `GET portal/awards` passa a listar os prêmios em que o usuário é envolvido (`scopeInvolving`).
- `POST portal/awards` e `POST portal/awards/{award}` recebem `title`, `winners.*.user_id` e `confirm_similar`. O update passa a valer para qualquer envolvido.
- `DELETE portal/awards/{award}` fica só para o cadastrante e responde **204**.
- `DELETE admin/awards/{award}` e `DELETE admin/award-categories/{id}` passam a responder **204**.
- `GET admin/awards` inclui `possible_duplicate_of`.
- `GET public/awards` inclui `title` e continua sem expor cadastrante, e-mail, anexo ou marca de duplicata.

Erros, conforme o CLAUDE.md: 422 por FormRequest ou `ValidationException`, 403 por JSON inline, 409 pela exceção `AwardDuplicate` com `render()`, registrada em `$dontReport` do `Handler`.

## Front

- **`AwardFormDialog.tsx`**: campo "Nome do prêmio / evento", combo de pessoas vindo de `portal/award-people` (envia o `user_id`), criação de categoria no select e diálogo de confirmação da duplicata parcial.
- **"Meus prêmios"** (`pages/user/awards`):
  - lista os prêmios em que o usuário é envolvido;
  - mostra a seção "Prêmios que podem ser seus" com o botão "Reivindicar";
  - tem a ação "Sair do prêmio";
  - mostra o botão de excluir só para o cadastrante;
  - abre o formulário sozinho com `?novo=1`.
- **Página pública `/premios`**:
  - **Botão "Cadastrar prêmio"**: com login, leva a `/portal/awards?novo=1`; sem login, leva a `/login?redirect=/portal/awards?novo=1`. Um docente ainda não aprovado cai em `waiting-approval`.
  - **Filtros combináveis**, aplicados no front (lista completa, D4) e espelhados na URL:
    - intervalo de anos ("de / até"), que também cobre o filtro "ano";
    - pessoa, num combo com busca, agrupado em Docentes e Discentes, com os nomes distintos de premiados da lista;
    - categoria.
  - **Coluna nova:** nome do prêmio.
- **Tela do admin**: selo "Possível duplicata de #id".
- **Tipos e services**: `features/awards/types.ts`, `services/modules/award.service.ts` e `public.service.ts` acompanham os Resources, e as exclusões passam a esperar 204 com mensagem de sucesso fixa.
- **Nenhuma rota nova no front** (evita a D14).

## Padrões decididos (divergências de `docs/padroes.md`)

| Divergência | Decisão |
|---|---|
| D1 regra de negócio | Opção 1: `AwardService` + `AwardDuplicateChecker` em `app/Services/` |
| D2 autorização por registro | Opção 2: checagem inline com 403 JSON (`denyUnlessInvolved`, `denyUnlessSubmitter`) |
| D3 resposta | Opção 1 (`JsonResource`), com 204 em toda exclusão do módulo (inclusive categorias) |
| D4 listagem | Lista completa e filtros no front |
| D5 FormRequest | Opção 2: `AwardRequest` único + `AwardCategorySuggestRequest` |
| D6 conflito | Opção 3: exceção `AwardDuplicate` com `render()`, 409 no formato `errors` |
| D7 URL | kebab-case |
| D8 testes | Classes PHPUnit com `RefreshDatabase` e factories |
| D11 hooks | Hook único (`useAwards` / `useMyAwards`) |
| D12 erro de mutation | Opção 3 na mutation de salvar (`skipGlobalErrorToast` + tratamento do 409). As outras mutations ficam como estão |
| D14 rotas do front | Não se aplica (nenhuma rota nova) |

Essas decisões valem para o módulo de prêmios. Os blocos ⚠ continuam em `docs/padroes.md`, com a nota "Decidido para Prêmios (2026-12)".

## Verificação (definição de pronto)

- Testes Feature em PHPUnit em `backend/tests/Feature/` (`admin/AwardTest.php` atualizado e arquivos novos), cobrindo:
  - caminho feliz, 422 e 401/403;
  - duplicata (409), duplicata parcial com e sem confirmação, e corrida no índice;
  - envolvido editando, cadastrante excluindo e não cadastrante recebendo 403;
  - sair do prêmio e reivindicar (sucesso e os três 422);
  - exclusão de usuário com recálculo e colisão marcada;
  - criação de categoria devolvendo a existente;
  - importação pulando duplicatas;
  - listagem pública com `title` e sem campos privados.
- `sail test --filter`, `npm run build` e `npm run lint` passando. O que não puder ser rodado é declarado.
- Atualizar `docs/funcionalidades.md`.

## Fora do escopo (melhorias futuras)

- Varredura das redes sociais do PGCOMP e do Lattes. O modelo já fica pronto, com `source`, `source_reference` e `AwardDuplicateChecker`.
- *Nome oculto* na listagem pública.
- Aviso por e-mail a quem é incluído num prêmio.
