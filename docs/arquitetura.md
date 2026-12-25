# Arquitetura do PGCOMP Dashboard

> Documento gerado a partir da leitura do código em 2026-12-13 (commit `c1125af1`). Quando o código e este texto divergirem, vale o código: atualize este arquivo junto com a mudança.

## 1. Visão geral

O sistema é o portal do Programa de Pós-Graduação em Ciência da Computação (PGCOMP/UFBA). Ele reúne:

- **Produção acadêmica** de docentes e discentes (artigos em periódicos e conferências), classificada pelo **Qualis**;
- **Cadastro de pessoas** (docentes, discentes, coordenação), alimentado por *scraping* do SIGAA e por autocadastro;
- **Módulos de gestão**: credenciamento docente, ranking de discentes, projetos de pesquisa, prêmios, ações de internacionalização, solicitação de bancas (qualificação/defesa) e registro histórico de bancas;
- **Dashboards** para a coordenação e duas **listagens públicas** (prêmios e internacionalização).

```
┌──────────────────────────┐        HTTPS/JSON         ┌─────────────────────────────┐
│ frontend/ (SPA React 19) │ ───────────────────────▶ │ backend/ (Laravel 12, API)   │
│ Vite + Tailwind + shadcn │  Authorization: Bearer   │ Sanctum + Fortify            │
│ React Router 7, TanStack │ ◀─────────────────────── │ Services / Domain / Eloquent │
└──────────────────────────┘                          └──────┬───────────┬──────────┘
                                                             │           │
                                               MySQL 8 ◀─────┘           └────▶ Redis (cache/fila)
                                                                                SMTP (e-mails)
                         Fontes externas: SIGAA (scraping), pgcomp.ufba.br, CrossRef (DOI),
                         XML/ZIP do Currículo Lattes (upload), planilhas Qualis (XLSX)
```

## 2. Repositório

| Pasta | Conteúdo |
|---|---|
| `backend/` | API Laravel 12 (PHP 8.3/8.4), migrations, testes PHPUnit/Pest, comandos Artisan, scripts de carga histórica (`backend/scripts/`) |
| `frontend/` | SPA React 19 + TypeScript + Vite; testes e2e Cypress (opcionais) |
| `docs/` | Esta documentação e ADRs (`docs/adr/`) |
| `imgs/` | Capturas de tela e diagramas antigos usados pelo `README.md` |
| `.github/workflows/eslint.yml` | Único workflow de CI: lint do frontend |

> O `README.md` da raiz está parcialmente desatualizado (cita Laravel 9, Bootstrap e Chart.js, e descreve um dashboard público que hoje fica em `/admin/dashboard`).

## 3. Backend

### 3.1 Stack

- **Laravel 12**, **Sanctum 4** (tokens pessoais), **Fortify** (login, registro de docente, reset de senha), **spatie/laravel-query-builder** (filtros/ordenação via query string), **Telescope**, **Scramble/Scribe** (documentação de API), **QueryPath** (parsing HTML do scraping), **Guzzle** (CrossRef).
- **MySQL 8** (há SQL específico de MySQL: `GROUP_CONCAT`, `ROW_NUMBER() OVER`, colações `utf8mb4_0900_ai_ci`, código de erro 1062).
- **Redis** para cache e fila (`QUEUE_CONNECTION`); ambiente local via **Laravel Sail** (`backend/docker-compose.yml`).

### 3.2 Camadas

| Camada | Local | Papel |
|---|---|---|
| Rotas | `routes/api.php` | Todas as rotas da API (prefixo `/api`). `routes/web.php` só devolve um JSON de status. |
| Middleware | `app/Http/Middleware` | `auth:sanctum`, `approved` (`EnsureIsApproved`), `IsAdmin`, `is_manager` (`EnsureIsManager`), `throttle` |
| Controllers | `app/Http/Controllers/{Admin,User}` + `PublicController` | `User/*` = portal do usuário logado; `Admin/*` = coordenação; `PublicController` = sem login |
| Form Requests | `app/Http/Requests` | Validação de entrada (e regras cruzadas em `after()`, ex.: `AwardRequest`) |
| Resources | `app/Http/Resources` | Formato de saída JSON (ex.: `PublicAwardResource` não expõe dados privados) |
| Services | `app/Services` | Regras de negócio por módulo (`AwardService`, `ProductionService`, `PublisherService`, `UserService`, `Admin/AccreditationService`, `Admin/StudentRankingService`…) |
| Domain | `app/Domain` | Módulos mais ricos: `DefenseRequests` (workflow de bancas), `Lattes` (parser do XML), `Qualis` (leitura das planilhas), `Sigaa` (scraping) |
| Policies | `app/Policies` | `DefenseRequestPolicy` (papéis por solicitação), `ProductionPolicy`, `UserPolicy` |
| Models | `app/Models` | Eloquent; regras derivadas em accessors (ex.: prazo de defesa em `User`) e hooks (`saving`, `deleting`) |
| Console | `app/Console/Commands`, `app/Console/Kernel.php` | Scraping, sincronizações, e-mails agendados, utilitários de migração de dados |
| Mail | `app/Mail`, `resources/views/emails` | E-mails transacionais |

### 3.3 Autenticação e autorização

- **Login**: `POST /api/login` (Fortify). A resposta customizada (`app/Http/Responses/LoginResponse.php`) devolve um **token Sanctum** (`token`, `name`, `role: admin|basic`). Limite: 5 tentativas/min por e-mail+IP.
- O front guarda o token no `localStorage` e o envia como `Authorization: Bearer`. `GET /api/user` devolve o usuário com campos derivados (`ano_ingresso`, `ano_limite`, `status_prazo`, `is_atrasado`).
- **Registro de docente**: `POST /api/register` (Fortify → `app/Actions/Fortify/CreateNewUser.php`). **Discentes** usam rotas próprias (`/api/student-registration*`). Ver regras em [regras-de-negocio.md §2](regras-de-negocio.md#2-cadastro-acesso-e-aprovação).
- **Perfis** (combinação de `users.type` e `users.is_admin`):

| Perfil | Como é identificado | Acesso |
|---|---|---|
| Visitante | sem token | `/api/public/*` (throttle 60/min), cadastro, login, reset de senha |
| Discente | `type = student` | Portal (`/api/portal/*`). Nunca precisa de aprovação (`EnsureIsApproved` deixa passar). |
| Docente | `type = professor` | Portal, **depois de aprovado** (`is_approved = true`) |
| Coordenação / Admin | `is_admin = true` (qualquer tipo) | Portal + `/api/admin/*` (exige também `approved`) |
| Manager (desenvolvedor) | `type = manager` | Rotas `is_manager` (download dos XML Lattes enviados) |

- Grupos de rota em `routes/api.php`:
  - `auth:sanctum` → `portal/internationalization-*` (sem exigir aprovação);
  - `auth:sanctum` + `approved` → resto do `portal/*`;
  - `auth:sanctum` + `IsAdmin` + `approved` → `admin/*`; dentro, `is_manager` para `lattes-uploads`.
- Autorização **por registro** é feita de três formas no código: Policies (`DefenseRequestPolicy`, `ProductionPolicy`), checagens explícitas no controller que respondem 403 no formato da API (prêmios e internacionalização) e o `Gate` dentro do workflow de bancas.

### 3.4 Contrato de erros da API

`app/Exceptions/Handler.php` padroniza as respostas:

| Situação | Status | Corpo |
|---|---|---|
| Validação | 422 | `{"errors":[{"description": "...", "field": "campo"}]}` |
| Não autenticado | 401 | `errors[].description` = "Sua sessão expirou…" |
| Não autorizado (policy) | 403 | `errors[].description` = "Não autorizado" (ou mensagem específica nos controllers) |
| Registro/rota inexistente | 404 | "Registro não encontrado…" |
| Outras exceções HTTP (400, 405, 413, 419, 429, 503…) | o da exceção | mensagem em português escolhida pelo status, nunca a da exceção; cabeçalhos preservados (ex.: `Retry-After`) |
| `UserFacingException` | o escolhido ao lançar | `errors[].description` = mensagem da exceção (em 5xx também em `error`) |
| Prêmio duplicado | 409 | `errors[]` + `duplicate_of` e `to_review` (duplicata exata; `to_review` indica que o existente veio do Lattes e está a revisar) ou `similar[]` (duplicata parcial) — `app/Exceptions/AwardDuplicate.php` |
| Conflitos/negativas do workflow de bancas | 403/409/503 | `DefenseRequestDenied`, `DefenseRequestConflict`, `DefenseRequestUnavailable` |
| Qualquer outra exceção | 500 | "Erro interno do servidor…" em `errors[].description` e `error`; a mensagem técnica só vai para o log |

Só chega ao usuário a mensagem de `UserFacingException` e das exceções que se renderizam sozinhas (`render()`, que têm precedência sobre os callbacks). Para um erro que o usuário precisa entender, lance `UserFacingException`; nunca devolva `$e->getMessage()` numa resposta, porque ela pode trazer SQL, host e nomes de tabela. Em 5xx o frontend só mostra o campo `error` (`parseApiError`). Algumas rotas antigas ainda devolvem `{"message": ...}` diretamente.

### 3.5 Arquivos

Armazenados no disco padrão (`FILESYSTEM_DISK`), servidos sempre via rota autenticada com checagem de permissão:

| Pasta | Origem |
|---|---|
| `lattes-files/` | ZIP/XML do Lattes enviados por usuários (`users.lattes_xml_path`) |
| `award-attachments/` | Comprovante do prêmio (1 arquivo) |
| `internationalization-files/` | Comprovante PDF + até 3 fotos por ação |
| `teachers-*.json`, `students-*.json`, `defenses-*.json` | Saída bruta do scraping do SIGAA |

### 3.6 E-mail, fila e agendamento

- **E-mails** (`app/Mail`): cadastro/aprovação (`RegistrationMail`, `AdminMail`, `UserMail`), verificação de discente, avisos de banca (`DefenseRequestMail`), e-mail à lista de bancas (`DefenseRequestListMail`), alerta de credenciamento e lembrete de Lattes. Destinos institucionais vêm de `PGCOMP_COORDINATION_EMAIL` e `PGCOMP_DEFENSE_LIST_EMAIL` (`config/services.php`); alguns endereços estão fixos no código (`CreateNewUser`, `AdminRequestController`).
- **Fila**: só o job `RunScraping` (disparado pela coordenação).
- **Comando manual** `awards:import-lattes`: carga inicial dos prêmios a partir dos XMLs do Lattes guardados; não é agendado e é seguro repetir.
- **Trava** `lattes-award-import` (`Cache::lock`): enfileira as importações de prêmios. O `CACHE_DRIVER` precisa ser compartilhado entre os processos (`redis`, `file` ou `database`; nunca `array`).
- **Agendador** (`app/Console/Kernel.php`):
  - `mail:send-accreditation-warning` — 1º de julho, 08:00;
  - `mail:send-lattes-reminder` — 1º de abril e 1º de outubro, 08:00.
  - O scraping periódico está **comentado**: o intervalo salvo pela tela de scraping não dispara nada sozinho.

### 3.7 Integrações externas

| Fonte | Uso | Código |
|---|---|---|
| SIGAA UFBA (páginas públicas do programa `1820`) | Docentes (equipe), discentes (com orientador/coorientador), defesas | `app/Domain/Sigaa/*`, `scraping:sigaa-scraping` |
| pgcomp.ufba.br/area-de-concentracao | Área de cada docente | `TeacherScraping::fillProfessorsWithArea` |
| Currículo Lattes (upload ZIP/XML, validado pelo XSD 2022) | Produções (artigos e trabalhos em eventos) e projetos | `app/Domain/Lattes/LattesZipXml.php` |
| CrossRef API | Cadastro de produção por DOI; descobrir a conferência de um trabalho | `ProductionService::createFromDoi`, `LattesZipXml::getConferenceInfoFromDOI` |
| Planilhas Qualis (XLSX) | Estrato de periódicos (por ISSN) e conferências (por sigla+nome) | `app/Domain/Qualis/*`, `PublisherService::importQualis` |

### 3.8 Configurações em banco

A tabela `configurations` (`group`, `key`, `value`, `type`) guarda parâmetros editáveis pela coordenação, lidos com `Configuration::get(group, key, default)`:

| Grupo / chave | Uso |
|---|---|
| `accreditation` / `rules` (json) | Janela de anos e mínimos do credenciamento docente |
| `accreditation` / `resolution_link` | Link da resolução exibido na tela |
| `student_ranking` / `rules` (json) | Janela de anos e mínimos do ranking discente |
| `system_functions` / `lattes_xml_upload` (bool) | Liga/desliga o envio de XML Lattes **por discentes** |

## 4. Modelo de dados (principais tabelas)

```
users ──< user_user >── users          (orientador/coorientador: relation_type = advisor | co-advisor)
users ──< users_productions >── productions ──> publishers ──> stratum_qualis
                                              publishers ──< publisher_issns
users ──< project_user(role) >── projects
users ──< user_emails (e-mail secundário do discente)
users ──< defenses (cópia de users.defended_at)
award_categories ──< awards ──< award_winners ──> users (nullable)
users ──< lattes_award_items >── awards (nullable)   (itens de prêmio do Lattes por pessoa)
users ──< award_inclusion_notices >── awards         (inclusões pelo Lattes sem ciência)
internationalization_categories ──< internationalization_actions ──< internationalization_files
users ──< defense_requests (user_id = quem abriu, student_user_id, advisor_user_id; soft delete)
external_members (membros externos de banca reutilizáveis)
configurations, scraping_executions, personal_access_tokens, jobs
Tabelas/views da carga histórica de bancas (fora das migrations): classified_historical_requests,
  historical_board_placement, board_source_answers, board_answer_reviews, board_portal_sources, board_review_edits
```

Prêmios (regras em [regras-de-negocio.md](regras-de-negocio.md), §10):

- `awards.status`: `confirmed` ou `to_review`; `award_category_id` e `scope` só ficam vazios em `to_review`. Página pública e indicadores usam `Award::confirmed()`.
- `lattes_award_items`: um registro por pessoa, currículo (`lattes_id`), ano e nome normalizado (`title_key`, hash), com o prêmio e a situação (`in_award`, `discarded`, `declined`). É o que torna o reenvio e a carga inicial idempotentes. `lattes_id` vazio marca a recusa de quem saiu de um prêmio.
- `award_inclusion_notices`: pessoa e prêmio, até o "Entendi".

Campos de `users` que carregam regra de negócio: `type` (student/professor/manager), `is_admin`, `is_approved`, `admin_status` (pending/approved/rejected), `category` (permanente/colaborador/visitante), `pq`, `is_senior`, `is_external`, `registration` (matrícula), `siape`, `enrollment_year`, `defended_at`, `is_protected`, `lattes_xml_path`, `lattes_xml_uploaded_at`, `orcid`.

## 5. Frontend

### 5.1 Stack

React 19, TypeScript, Vite, Tailwind 4 + componentes shadcn/Radix (`src/components/ui`), React Router 7, TanStack Query (cache de servidor) e Table, react-hook-form + zod, Recharts (gráficos), sonner (toasts), `@formepdf` (geração de PDF das solicitações de banca).

### 5.2 Organização

| Pasta | Papel |
|---|---|
| `src/routes/AppRoutes.tsx` | Mapa de rotas; guards em `src/routes/guards` (`EnsureAuthenticated`, `EnsureIsApproved`, `EnsureAdmin`, `EnsureManager`) |
| `src/pages/{public,auth,user,admin}` | Telas por área |
| `src/features/<módulo>` | Componentes, hooks e tipos por módulo (awards, defense-requests, productions…) |
| `src/services/http-client.ts` + `src/services/modules/*.service.ts` | Cliente HTTP (token, tratamento do contrato de erros, 401 → logout) e um serviço por recurso da API |
| `src/providers/AuthProvider.tsx` | Sessão: token e usuário no `localStorage`; `isAdmin` = `role === "admin"`, `isManager` = `type === "manager"` |
| `src/layouts/admin` | Layout com sidebar; os itens aparecem conforme `isAdmin`/`isManager` |

### 5.3 Mapa de telas

| Rota | Quem acessa | Tela |
|---|---|---|
| `/premios`, `/internacionalizacao` | Público | Listagens públicas (a de prêmios tem filtros na URL; `/premio` redireciona para ela) |
| `/login`, `/register`, `/forgot-password`, `/reset-password`, `/student-set-password`, `/student-registration-sent`, `/waiting-approval` | Público | Autenticação e cadastro |
| `/portal/internationalization` | Logado (sem aprovação) | Minhas ações de internacionalização |
| `/` | Logado e aprovado | Boas-vindas |
| `/portal/productions`, `/portal/projects`, `/portal/awards`, `/portal/defense-requests`, `/portal/profile` | Logado e aprovado | Portal do usuário |
| `/admin/*` (dashboard, comparative-analysis, professors, students, student/ranking, student/rules, student/requests, publishers, qualis, users, admin-requests, awards, internationalization, defense-requests, credenciamento, projects-dashboard, featured-productions, rules, system-config, system-functions, orientacoes, areas) e `/portal/student/productions` | Admin | Coordenação |
| `/admin/lattes-uploads` | Manager | XMLs enviados |

## 6. Testes e qualidade

- Backend: `backend/tests/Feature` (prêmios, bancas, dashboards, admin, console) com `RefreshDatabase`; `tests/FeatureOld` são testes antigos. Rodar com `./vendor/bin/sail test`.
- Frontend: `npm run build` (checagem de tipos) e `npm run lint`; Cypress em `frontend/cypress` (não exigido pelo CI).
- CI: apenas `eslint.yml`.
