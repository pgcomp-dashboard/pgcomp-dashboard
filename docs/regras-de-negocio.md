# Regras de negócio do PGCOMP Dashboard

> Documento gerado a partir da leitura do código em 2026-12-13 (commit `c1125af1`). Cada seção aponta os arquivos onde a regra está implementada. Quando o código e este texto divergirem, vale o código: atualize este arquivo junto com a mudança. Divergências e riscos encontrados estão em [pontos-de-atencao.md](pontos-de-atencao.md).

## Sumário

1. [Glossário](#1-glossário)
2. [Cadastro, acesso e aprovação](#2-cadastro-acesso-e-aprovação)
3. [Pessoas: docentes, discentes e orientação](#3-pessoas-docentes-discentes-e-orientação)
4. [Prazo de defesa do discente](#4-prazo-de-defesa-do-discente)
5. [Produções acadêmicas](#5-produções-acadêmicas)
6. [Veículos (publishers) e Qualis](#6-veículos-publishers-e-qualis)
7. [Projetos de pesquisa](#7-projetos-de-pesquisa)
8. [Credenciamento docente](#8-credenciamento-docente)
9. [Ranking de discentes](#9-ranking-de-discentes)
10. [Prêmios](#10-prêmios)
11. [Ações de internacionalização](#11-ações-de-internacionalização)
12. [Solicitação de banca (qualificação e defesa)](#12-solicitação-de-banca-qualificação-e-defesa)
13. [Registro de bancas (histórico + portal)](#13-registro-de-bancas-histórico--portal)
14. [Dashboards](#14-dashboards)
15. [Scraping e sincronizações](#15-scraping-e-sincronizações)
16. [Funções do sistema e e-mails automáticos](#16-funções-do-sistema-e-e-mails-automáticos)

---

## 1. Glossário

| Termo | Significado no sistema |
|---|---|
| **Docente** | `users.type = professor`. Categoria: *permanente*, *colaborador* ou *visitante*. Pode ser bolsista **PQ** (`pq`) e **sênior** (`is_senior`). |
| **Discente** | `users.type = student`, com matrícula (`registration`) e curso (*Mestrado* ou *Doutorado*). |
| **Coordenação / admin** | Qualquer usuário com `is_admin = true`. |
| **Manager** | `users.type = manager`: perfil técnico (desenvolvedores). |
| **Orientador / coorientador** | Vínculo `user_user` com `relation_type = advisor` ou `co-advisor`. |
| **Veículo (publisher)** | Periódico (`journal`, identificado por ISSN) ou conferência (`conference`, por sigla/nome). *Aprovado* = tem estrato Qualis. *Pendente* = criado automaticamente, sem Qualis. |
| **Estrato Qualis** | `stratum_qualis` (A1…A4, B1…B4, C, NI), separado por tipo (periódico/conferência), com uma **pontuação** (`score`). |
| **Prêmio** | Registro único, compartilhado por todos os *premiados*. |
| **Premiado vinculado / não vinculado** | `award_winners.user_id` preenchido (aponta uma conta) ou nulo (só nome + tipo). |
| **Cadastrante** | Quem criou o prêmio (`awards.user_id`). |
| **Envolvido** | Cadastrante ou premiado vinculado. |
| **Duplicata / duplicata parcial** | Mesma categoria + ano + nome do prêmio + concedente + mesmos premiados / mesma categoria + ano com ao menos um premiado em comum. |
| **Solicitação de banca** | Pedido de composição de banca de qualificação ou defesa (`defense_requests`). |
| **Ativas / Arquivadas** | Os dois "baldes" do registro de bancas. |

## 2. Cadastro, acesso e aprovação

Código: `app/Actions/Fortify/CreateNewUser.php`, `app/Http/Controllers/User/UserController.php`, `app/Http/Controllers/Admin/ApprovalRequestController.php`, `app/Http/Controllers/Admin/AdminApprovalController.php`, `app/Http/Controllers/User/AdminRequestController.php`, `app/Http/Middleware/EnsureIsApproved.php`.

### 2.1 Docente

- Autocadastro por `POST /api/register`: só aceita `type = professor` ("Atualmente, apenas docentes podem se cadastrar no sistema"). E-mail único (case-insensitive, `UniqueUserEmail`).
- Nasce com `is_approved = false`. A coordenação recebe e-mail (`AdminMail`) e o docente recebe confirmação de recebimento.
- Enquanto não aprovado, o docente faz login mas só acessa a tela de espera e as próprias ações de internacionalização; o resto do portal responde 403 "Seu acesso ainda não foi aprovado…".
- A coordenação aprova (individualmente ou em lote) em **Solicitações**. Aprovar envia e-mail. **Rejeitar um cadastro apaga o usuário** (e seus vínculos de orientação).

### 2.2 Discente

Discentes **não passam por aprovação** (o middleware `approved` ignora `type = student`). Há dois caminhos:

1. **Discente já existente na base** (vindo do SIGAA): informa a matrícula (`POST /student-registration/request`).
   - Matrícula inexistente → 404.
   - E-mail institucional obrigatório e terminado em **`@ufba.br`**; e-mail secundário obrigatório e diferente do institucional. Nenhum dos dois pode estar em uso por outra conta.
   - O sistema envia ao e-mail institucional um link (`/student-set-password`) com token do broker de senhas.
   - Na confirmação (`/student-registration/confirm`): o token precisa ser válido; se a matrícula já tinha e-mail, ele precisa ser o mesmo informado. A senha (mín. 8) é gravada, o e-mail fica verificado, `is_approved = true` e o login é feito na hora (token devolvido).
2. **Discente novo** (`POST /student-registration`): nome, matrícula (única), e-mails (mesmas regras), senha, nível (*mestrado*/*doutorado*) e **orientador** (docente cadastrado). A conta já nasce aprovada, com o vínculo de orientação, e o login é feito na hora.

Campos opcionais nos dois caminhos: `is_external` (discente externo) e ORCID.

### 2.3 Solicitação de privilégio de administrador

- Um usuário aprovado pode pedir para ser admin (`POST /portal/admin-request`): não pode já ter um pedido pendente nem já ser admin. Marca `admin_status = pending` e avisa a coordenação por e-mail.
- Aprovação: `is_admin = true`, `admin_status = approved`. Rejeição: `admin_status = rejected`. O usuário recebe e-mail nos dois casos.
- Pela rota `admin-request/{user}` (policy `UserPolicy::approve`), **ninguém aprova o próprio pedido**.
- Ao editar um usuário pela tela de usuários, marcar/desmarcar `is_admin` também ajusta `admin_status` (approved/rejected).

### 2.4 Senha e sessão

- Reset de senha por e-mail (Fortify); o link aponta para `FRONT_URL/reset-password`.
- Troca de senha no perfil: mín. 8 caracteres, com confirmação.
- Login limitado a 5 tentativas/min por e-mail+IP. Sessão é um token Sanctum sem expiração configurada no front; 401 desloga e volta ao login preservando a página de origem.

### 2.5 Destino depois do cadastro de conta

Código: `frontend/src/utils/redirect.ts`, `frontend/src/pages/auth/{login,register,student-set-password}`, `UserController::requestStudentRegistration`.

- Quem chega ao login com um destino (ex.: o botão "Cadastrar prêmio" da página pública) e clica em "Criar conta" leva o destino (`?redirect=`) para o cadastro.
- **Discente novo** cai no destino logo após o cadastro. **Discente já existente na base** recebe no e-mail um link que preserva o destino e cai nele ao definir a senha.
- **Docente** não usa o destino: volta ao login e, enquanto não aprovado, só acessa a tela de espera (§2.1).
- Só vale **caminho interno do portal**: começa com `/`, não com `//` nem `/\`, e não tem tabulação nem quebra de linha. Qualquer outro valor é ignorado, sem erro, e o usuário cai na página padrão.

## 3. Pessoas: docentes, discentes e orientação

Código: `app/Services/UserService.php`, `app/Models/User.php`, `app/Domain/DefenseRequests/AdvisorLinkGuard.php`.

- **Perfil próprio**: o usuário edita os próprios dados; o discente mantém um **e-mail secundário** (`user_emails`).
- **Ano de ingresso** do discente é derivado da matrícula quando vazio (hook `saving`):
  - 10 dígitos → os 4 primeiros (ex.: `2021xxxxxx` → 2021);
  - 9 dígitos começando com 2 → `20` + 2º e 3º dígitos (ex.: `221xxxxxx` → 2021);
  - outros formatos → indefinido.
- **Orientadores** só mudam por `UserService::syncAdvisors` (cadastro e SIGAA). **Regra de proteção**: não é possível deixar sem orientador um discente que tem **solicitação de banca aguardando o orientador**; nem excluir um docente que é o único orientador de um discente nessa situação (`AdvisorLinkGuard`).
- **Excluir usuário** (coordenação): apaga as produções dele, remove vínculos de orientação e, nos prêmios em que era premiado vinculado, o premiado passa a ser identificado só pelo nome (a chave de duplicata é recalculada — ver §10.4).
- Docente pode ser criado automaticamente pelo scraping se aparecer como orientador de um discente e ainda não existir (por SIAPE).

## 4. Prazo de defesa do discente

Código: `User::getAnoLimiteAttribute`, `User::getStatusPrazoAttribute`, `app/Enums/StudentDefenseStatus.php`.

- **Ano limite** = ano de ingresso + **2** (Mestrado) ou + **4** (Doutorado).
- **Status do prazo**:

| Status | Condição |
|---|---|
| `CONCLUIDO` | Há defesa registrada (`users.defended_at` ou um registro em `defenses`), **ignorando a data fictícia `2024-12-31`** (`ESTIMATED_DEFENSE_DATE`) |
| `INDEFINIDO` | Sem ano de ingresso ou curso desconhecido |
| `ATRASADO` | Ano atual > ano limite |
| `ANO_LIMITE` | Ano atual = ano limite |
| `NO_PRAZO` | Ano atual < ano limite |

- O dashboard da coordenação conta discentes por status (`/admin/dashboard/student-defense-statuses`).

## 5. Produções acadêmicas

Código: `app/Services/ProductionService.php`, `app/Models/Production.php`, `app/Domain/Lattes/LattesZipXml.php`, `app/Policies/ProductionPolicy.php`, `app/Services/UserService.php::toggleFeatured`.

### 5.1 Origem (`productions.source`)

| Origem | Como entra |
|---|---|
| `xml` | Upload do Currículo Lattes |
| `doi` | Cadastro pelo DOI (CrossRef) |
| `manual` | Cadastro manual, **ou qualquer produção editada** (editar sempre muda a origem para `manual`, e o reenvio do Lattes não volta para `xml`) |
| `script` | Carga por scraping |

### 5.2 Importação do Lattes

- Arquivo `.zip` com **um único** XML (ou XML direto). Arquivo ilegível (tipo errado, XML malformado, ZIP vazio ou com mais de um arquivo) é recusado com 422 no campo do arquivo. A validação contra o XSD do Lattes 2022 existe, mas está desligada (`LattesZipXml::loadFile`).
- **Discentes só podem enviar se a função "Envio de XML Lattes" estiver ligada** (§16); docentes sempre podem.
- O XML enviado fica guardado e `lattes_xml_uploaded_at` é atualizado.
- **Produções no reenvio** (decisão da coordenação de 15/12/2026: proteger só o que foi ajustado à mão):
  - cada item do XML é casado com a produção existente pelo DOI ou, se não achar, por título + ano (item com DOI só casa por título com produção sem DOI). A comparação também usa o valor do Lattes guardado nos campos editados, então uma produção com o título corrigido continua sendo reconhecida;
  - os campos **editados à mão** (`productions.manual_fields`: título, ano, DOI, natureza, veículo, tipo, página) **não são sobrescritos**; os outros se atualizam pelo Lattes. Vale também quando o reenvio é de um coautor;
  - produções de origem `xml`/`script` que **saíram do XML** deixam de ser da pessoa (com outros autores sai só o vínculo; sem outros, a produção é apagada). As de origem **`manual` ou `doi` ficam**: só a própria pessoa apaga;
  - produções **cadastradas** à mão ou por DOI têm **todos** os campos protegidos: se aparecem no XML, a pessoa só é vinculada. O mesmo vale para as que já eram `manual` ou `doi` antes desta regra, porque não há registro de quais campos mudaram.
- Entram apenas **artigos publicados** e **trabalhos em eventos** com natureza **`COMPLETO`**.
- Deduplicação global: a produção é reaproveitada pelo **DOI**; se não achar, por **título + ano**. O DOI é gravado sempre como `http://dx.doi.org/10...` (`App\Support\Doi`), venha curto, como URL ou com `doi:`. O usuário é vinculado como autor (sem remover outros autores).
- O mesmo upload também importa os **projetos** (§7).
- O mesmo upload também importa os **prêmios**, depois de produções e projetos e **só por acréscimo**: nenhum prêmio é apagado (§10.8). A resposta traz o resumo em `awards_summary`.
- **Produções, projetos e o XML guardado mudam juntos**: se algo falha antes dos prêmios, nada é alterado, o arquivo é descartado e o usuário recebe uma mensagem para tentar de novo, sem o erro técnico (`LattesCurriculumUpload`).
- Prêmios e ações de internacionalização entram depois, cada um em transação própria. Se um deles falha, o envio é aceito: produções e projetos ficam salvos, o resumo daquela importação vem nulo e a resposta traz `awards_error` ou `internationalization_error`. Reenviar o currículo importa o que faltou, sem duplicar.
- Associação ao veículo:
  - **Artigo**: pelo ISSN (sem hífen) e depois pelo nome, primeiro entre veículos **aprovados**, depois entre quaisquer; se não houver, cria um **periódico pendente** com o ISSN.
  - **Trabalho em evento**: busca a conferência pelo nome normalizado (sem ano, ordinais, números por extenso, "International/IEEE/Annual"), tentando também a sigla entre parênteses. Depois compara o **nome sem edição** (`publishers.normalized_name`, ver §6) com as conferências aprovadas: liga só se houver **uma única** com o mesmo nome. Se falhar, consulta o DOI no CrossRef; se ainda falhar, cria uma **conferência pendente** com o nome do evento.

### 5.3 Cadastro manual e por DOI

- Manual: o usuário informa título, ano, tipo e veículo; a produção é vinculada a ele.
- Por DOI: busca no CrossRef. Se o DOI já existe na base, o usuário é apenas vinculado como coautor (erro se já for autor). Se não, cria a produção e localiza/cria o veículo (periódico pelo ISSN/nome, conferência pelo nome do evento) como **pendente** quando não encontrado; a resposta avisa `publisher_not_found`.

### 5.4 Qualis da produção

- Ao criar ou editar, a produção copia o estrato atual do veículo (`stratum_qualis_id`, `last_qualis`). Mudanças posteriores no Qualis do veículo **não** são propagadas para produções antigas até que sejam editadas (mas credenciamento e ranking usam o Qualis atual do veículo — ver [pontos-de-atencao.md](pontos-de-atencao.md)).

### 5.5 Permissões e destaque

- Editar/excluir pelo portal: autor da produção ou admin. **A exclusão pelo portal apaga a produção para todos os coautores** (não só o vínculo de quem excluiu).
- Pelas telas da coordenação (produções de um docente ou discente), excluir remove só o vínculo daquela pessoa; a produção só é apagada se ela for a única autora.
- "Excluir todas" (portal e coordenação) segue a regra de coautoria: com outros autores, sai só o vínculo; sem outros, a produção é apagada.
- **Produções em destaque**: cada autor marca até **4** produções próprias (`users_productions.is_featured`). A coordenação vê a lista de destaques.

## 6. Veículos (publishers) e Qualis

Código: `app/Services/PublisherService.php`, `app/Domain/Qualis/*`, `app/Console/Commands/MergePendingPublishersCommand.php`, `DeleteUnusedPublishersCommand.php`.

- **Aprovado ⇔ tem estrato Qualis**: ao editar um veículo, `is_approved` é recalculado a partir de `stratum_qualis_id`.
- **Importação de planilha Qualis** (admin):
  - Conferências: chave **sigla + nome**; cria ou atualiza como aprovada com o estrato.
  - Periódicos: localiza por **ISSN**, senão por nome; atualiza nome/estrato e adiciona o ISSN; senão cria. Sempre aprovado.
  - O estrato é procurado pelo código **dentro do tipo** (periódico/conferência). Código inexistente → veículo sem estrato.
- **Nome sem edição** (`normalized_name`, `App\Domain\Qualis\ConferenceNameNormalizer`): gravado junto com o nome. Tira edição (25th, 9º, Twelfth, romano até L no início), ano, "The" inicial, "Proceedings of"/"Anais do" no início, o que está entre parênteses, IEEE/ACM/IFIP/Annual, acentos e pontuação. **Mantém** Conference, Workshop, Symposium, International e o tema, para não juntar eventos diferentes (um workshop não vira a conferência principal).
- **Sugestões** (`GET /portal/publishers/suggestions?name=`): até 3 conferências **aprovadas** com nome sem edição parecido (≥ 80%, Levenshtein). Aparecem no "Editar Produção" quando a conferência da produção está pendente (link **Sem Qualis** na lista); se não houver parecida, o modal avisa e orienta a buscar. **Nunca são aplicadas sem a escolha da pessoa**, e salvar marca a produção como `manual`.
- A busca do "Editar Produção" também procura pelo nome sem edição, e o resultado idêntico vem primeiro.
- Usuários aprovados podem cadastrar veículos (`POST /portal/publishers`) e consultar por ISSN/sigla; a coordenação aprova, edita, exclui e pode **excluir todos os pendentes** de uma vez.
- Manutenção por comando:
  - `publishers:merge-pending`: para cada conferência pendente, se achar uma aprovada equivalente (mesma busca da importação), move as produções para a aprovada e copia o Qualis. **Sem `--apply` só lista** o que faria. Produções `manual` não são movidas; a pendente só é apagada se ficar sem produções. Com `--apply`, grava em `storage/app/publishers-merge/` um CSV com a conferência anterior de cada produção.
  - `publishers:delete-unused`: apaga pendentes sem produções.
- **Estratos Qualis** (`stratum_qualis`): CRUD pela coordenação; o par (tipo, código) é único e a **pontuação** alimenta credenciamento e ranking.

## 7. Projetos de pesquisa

Código: `app/Services/ProjectService.php`, `app/Services/ProjectDashboardService.php`, `LattesZipXml::extractProjects`.

- Importados do Lattes (participações em projetos de pesquisa) no mesmo upload das produções, ou pela coordenação para um docente.
- **A importação substitui** os projetos do usuário: com outros integrantes sai só o vínculo; sem outros, o projeto é apagado.
- Deduplicação global por **nome + ano de início**; o vínculo guarda o papel: **Coordenador** se o projeto tem algum integrante marcado como responsável, senão **Integrante**.
- O usuário só lista os próprios projetos; a coordenação gerencia projetos por docente.
- **Dashboard de projetos** (filtros: docente, intervalo de anos, situação):
  - Resumo: total; *internacional* = natureza contém "INTERN", *nacional* = o resto; *abertos* = situação contém "ANDAMENTO"; *concluídos* = contém "CONCLU"; soma de valor. O intervalo filtra por **ano de início**.
  - Tabela: considera projetos **ativos no intervalo** (início ≤ ano final e fim ≥ ano inicial ou sem fim).

## 8. Credenciamento docente

Código: `app/Services/Admin/AccreditationService.php`, `app/Http/Controllers/Admin/AccreditationController.php`, `app/Console/Commands/Mail/SendAccreditationWarningEmail.php`.

- Parâmetros editáveis (`configurations: accreditation/rules`): ano inicial e final, `min_score`, `min_journals` (periódicos A1–A4), `min_journals_a1a2`, `is_pq_required`, `is_senior_required`. A tela pode sobrescrever a janela de anos.
- Para cada docente, no período:
  - **Pontuação** = soma do `score` do estrato **atual do veículo** de cada produção;
  - **A1–A4** e **A1–A2** contam **apenas periódicos**.
- **Regra de credenciamento**:

```
credenciado = (pontuação ≥ min_score E (A1–A4 ≥ min_journals OU A1–A2 ≥ min_journals_a1a2))
              OU (is_pq_required E docente é PQ)
              OU (is_senior_required E docente é sênior)
```

  Os flags `is_pq_required`/`is_senior_required` funcionam como **caminhos alternativos** de credenciamento (não como exigências adicionais). Quando não credenciado, a resposta lista os motivos.
- O ranking é ordenado por pontuação e mostra a colocação de todos, inclusive de quem tem zero. O status traz dicas (`status_hints`) com o que falta para credenciar e por que a pontuação é zero; o e-mail de alerta usa `reasons`. O detalhe de um docente lista as produções com estrato e pontuação.
- **Alerta anual** (1º de julho, 08:00): e-mail aos docentes **permanentes** não credenciados na janela `ano atual − 4` a `ano atual − 1`, com os motivos.

## 9. Ranking de discentes

Código: `app/Services/Admin/StudentRankingService.php`.

- Parâmetros (`configurations: student_ranking/rules`): janela de anos (padrão: últimos 4 anos até o atual), `min_score`, `min_journals`, `min_journals_a1a2`.
- Métricas por discente: nº de produções, pontuação (estrato atual do veículo), periódicos A1–A4/A1–A2 e contagem por estrato separada em periódico (JA1–JA4) e conferência (CA1–CA4).
- **Elegível** = pontuação ≥ `min_score` **e** (A1–A4 ≥ `min_journals` **ou** A1–A2 ≥ `min_journals_a1a2`).
- Por padrão a lista traz **só elegíveis**; há opções para incluir inelegíveis, filtrar pontuação > 0 e filtrar por curso. Posição = ordem por pontuação, depois nº de produções.

## 10. Prêmios

Código: `app/Services/AwardService.php`, `app/Services/AwardDuplicateChecker.php`, `app/Services/LattesAwardImporter.php`, `app/Services/AwardReviewService.php`, `app/Console/Commands/ImportLattesAwardsCommand.php`, `app/Http/Requests/Admin/Award/AwardRequest.php`, `app/Http/Controllers/User/AwardController.php`, `app/Http/Controllers/Admin/Award*Controller.php`, `app/Exceptions/AwardDuplicate.php`. Decisões de arquitetura: ADR 0001 (chave de duplicata) e ADR 0002 (importação do Lattes). Spec dos itens de Lattes, revisão e origem: [spec-premios-lattes.md](spec-premios-lattes.md).

### 10.1 Dados

- Prêmio: **nome do prêmio** (`title`, sem concedente nem ano), **forma de concessão** opcional (`granting_type_id`: evento, votação, título honorífico…), **concedente** opcional (`grantor_id`, "Concedido por": evento, instituição ou grupo), ano (1900…ano atual), abrangência (**nacional/internacional**), **categoria**, descrição (10–5000), link opcional, **comprovante** opcional (PDF/imagem até 10 MB), **origem** (`manual`, `lattes` e, só em registros antigos da importação em lote, `spreadsheet` e `social_media`) e **premiados** (1 a 20).
- **Estado** (`awards.status`): **confirmado** (`confirmed`) ou **a revisar** (`to_review`). Só o prêmio a revisar, criado pela importação do Lattes, pode ficar sem categoria e sem abrangência. Os demais nascem confirmados.
- **Referência na origem** (`source_reference`): o endereço do currículo Lattes ou o link do post (`post_url`). Só a coordenação vê o link do post.
- Premiado: conta vinculada (docente ou discente) **ou** nome + tipo (*Docente*, *Discente*, *Técnico Administrativo*). Para o vinculado, nome e tipo vêm sempre da conta, não do que o cliente enviou.
- *Técnico Administrativo* é aceito pela API, mas **fica desabilitado no formulário**, por decisão de 2026-12-13. Prêmios antigos com técnicos continuam aparecendo e podem ser editados. Para liberar, troque `staff` para `true` em `RECIPIENT_TYPE_ENABLED` (`frontend/src/features/awards/types.ts`).

### 10.2 Cadastro e edição

| Regra | Detalhe |
|---|---|
| Nome do prêmio | Obrigatório para não-admin; opcional para admin. |
| Forma de concessão e concedente | Opcionais para todos. Prêmios anteriores aos campos ficam sem eles; o nome deles não é separado automaticamente. |
| Autoinclusão | Não-admin **precisa estar entre os premiados** ao cadastrar. Admin cadastra em nome de outros. |
| Repetição | A mesma pessoa não pode aparecer duas vezes na lista (422). |
| Quem edita | Qualquer **envolvido** (cadastrante ou premiado vinculado) ou admin. Editar um prêmio a revisar é **confirmá-lo** (§10.9). |
| Sair pela edição | O envolvido não pode se retirar da lista editando: deve usar **Sair do prêmio**. |
| Quem exclui | Só o **cadastrante** ou admin (204). Os demais usam "Sair do prêmio". |
| Comprovante | Pode ser trocado ou removido; o arquivo antigo só é apagado depois que a edição foi gravada. Download só para envolvidos/admin. |
| Visibilidade | "Meus prêmios" lista os prêmios em que o usuário é envolvido, com os a revisar numa seção própria e os mesmos filtros da página pública, que valem para as duas listas. "Todos os Prêmios" (`/portal/awards/all`) mostra a qualquer usuário aprovado os prêmios **confirmados** de todas as pessoas, com a lista, os filtros e os detalhes da página pública. O cadastro fica em página separada (`/portal/awards/new`), aberta pelas duas telas. A coordenação vê todos (com estado, origem, link do post e marca de possível duplicata) e filtra por estado. |

### 10.3 Categorias

- Durante o cadastro, qualquer usuário aprovado pode **criar uma categoria**: se já existir uma com nome equivalente (ignorando maiúsculas, acentos e espaços extras), a existente é devolvida (200) em vez de criar outra (201).
- A coordenação faz o CRUD de categorias (nome único). **Categoria com prêmios não pode ser excluída** (409).

- **Formas de concessão**: só a coordenação cria, renomeia e exclui (`/api/admin/award-granting-types`); os demais só escolhem. Iniciais: Evento, Votação, Título honorífico, Edital ou concurso e Outro.
- **Concedentes**: qualquer usuário aprovado acrescenta durante o cadastro, e um nome equivalente devolve o existente, como nas categorias. A coordenação renomeia e exclui (`/api/admin/award-grantors`).
- Forma ou concedente **em uso não pode ser excluído** (409).

### 10.4 Duplicatas

- **Identidade do premiado**: a conta (`u:<id>`) quando vinculado; senão tipo + nome normalizado.
- **Chave de duplicata** (`awards.duplicate_key`, índice único) = hash de categoria + ano + nome do prêmio normalizado + concedente (id, se houver) + identidades ordenadas. **Sem nome do prêmio ou sem categoria não há chave** (logo, não há duplicata exata). O prêmio a revisar não tem chave: ele passa pela checagem na confirmação, e o cadastro manual o compara pelo nome (abaixo).
- **Duplicata exata** → sempre recusada: 409 "Este prêmio já está registrado." com `duplicate_of`. Inclui cadastros simultâneos (a violação do índice é convertida no mesmo 409).
- **Duplicata parcial** (mesma categoria e ano, ≥ 1 premiado em comum) → 409 com a lista `similar`; o usuário pode confirmar reenviando com `confirm_similar = true`.
- **Cadastro manual de um prêmio que já veio do Lattes** e está a revisar (mesmo ano e nome, ≥ 1 premiado em comum):
  - mesmo concedente (ou nenhum nos dois) e quem cadastra é envolvido nele → recusado sempre: 409 com `duplicate_of` e `to_review = true`. A pessoa deve revisar o que já existe.
  - concedente diferente, ou ausente em um dos dois, ou quem cadastra não é envolvido → duplicata parcial: 409 com `similar`, que aceita confirmação. Quem não é envolvido não conseguiria revisar o prêmio, por isso não fica bloqueado.
  - Prêmio descartado não conta: pode ser cadastrado à mão.
- **Recálculo da chave** quando a identidade de um premiado muda sem edição do prêmio (sair, reivindicar, usuário excluído). Se dois prêmios passarem a ter a mesma chave, **o mais antigo fica com a chave** e o mais novo fica sem chave, marcado com `possible_duplicate_of` (selo para a coordenação resolver). Editar um prêmio marcado sem mexer em categoria/ano/nome/concedente/premiados mantém a marca; excluir ou editar o prêmio "original" reavalia os marcados.

### 10.5 Reivindicar e sair

- **Reivindicar**: o usuário vê prêmios com premiado **não vinculado** cujo nome normalizado é **igual** ao seu (o tipo não é comparado) e nos quais ainda não é premiado vinculado. Ao reivindicar, o premiado passa a apontar para a conta dele. Recusado se o premiado já estiver vinculado, se o usuário já for premiado ou se os nomes não baterem.
- **Sair do prêmio**: um premiado vinculado que **não é o cadastrante** desfaz o próprio vínculo; o nome continua no prêmio (premiado não vinculado). O cadastrante recebe 422 (deve excluir); quem não é premiado vinculado recebe 403.
- Quem sai **não volta pelo Lattes**, mesmo que nunca tenha enviado o currículo (tenha entrado por cadastro ou reivindicação): a recusa é registrada por pessoa, ano e nome do prêmio com o concedente.

### 10.6 Como os prêmios entram

- Só por dois caminhos: o **cadastro manual** pelo formulário (§10.2) ou o **Currículo Lattes** (§10.8).
- Na página de prêmios, os dois usam o mesmo endpoint, `POST /api/portal/awards`:
  - **sem** o campo `lattes`: cadastro manual, com as regras do §10.2; responde 201 com o prêmio;
  - **com** o campo `lattes` (XML do Lattes ou ZIP com um só XML, até 5 MB): importa **só os prêmios** do currículo, com as regras do §10.8; responde 201 com `awards_summary`. Não substitui produções nem projetos e não troca o currículo guardado do usuário (o arquivo é apagado depois da leitura). Arquivo ilegível dá 422 no campo `lattes`.
- Com a função "Envio de XML Lattes" desligada (§16), discente recebe 403 nos **dois** envios (formulário e Lattes), e a página desabilita "Cadastrar Prêmio" e "Importar do Lattes". Editar os prêmios que já existem continua liberado. Docentes não são afetados.
- O envio do Lattes em Produções (`POST /api/portal/lattes-update`, ou `POST /api/admin/lattes-update/{user}` pela coordenação) segue importando os prêmios junto com produções e projetos.
- A importação em lote por JSON foi removida em 2026-12-20. Os prêmios que vieram por ela continuam no banco com origem "Planilha" ou "Redes sociais", e o link do post segue visível só para a coordenação.

### 10.7 Listagem pública e dashboard

- Só prêmios **confirmados** aparecem na página pública e contam no dashboard; os a revisar ficam de fora de todos os indicadores.
- `GET /api/public/awards` (sem login, 60 req/min): os prêmios confirmados com nome, forma de concessão, concedente, ano, categoria, abrangência, descrição, link e premiados (**só nome e tipo** — sem e-mail, conta, cadastrante ou comprovante). Os filtros (ano ou período, pessoa, categoria, abrangência e concedente) se combinam, rodam no navegador e ficam na URL de `/premios`. No período, o "Até" não aceita ano anterior ao "De", nem o contrário; um link com o período invertido é posto em ordem, e um valor que não é ano é ignorado. O prêmio só guarda o ano, então não há filtro por dia ou mês.
- A lista de `/premios` mostra ano, nome, categoria, premiados, concedente e abrangência. Forma de concessão, descrição e link aparecem nos detalhes, abertos ao clicar no prêmio. O comprovante também aparece ali, só para envolvidos e coordenação com login.
- `/premio` redireciona para `/premios` com os mesmos filtros. A tela de login tem link para a página. No cabeçalho das páginas públicas, quem está com a sessão ativa vê "Voltar ao portal" no lugar de "Entrar".
- Dashboard da coordenação: totais por tipo de premiado (contando pessoas), por abrangência, por categoria e por ano; análise anual com prêmios nacionais/internacionais e prêmios com ao menos um discente/docente. Filtro por ano(s).

### 10.8 Importação do Lattes

Vale para o envio pelo portal (em Produções ou na página de prêmios), o envio pela coordenação em nome de alguém e a carga inicial dos XMLs guardados (`php artisan awards:import-lattes`, segura de repetir). O dono do currículo é sempre o cadastrante.

Um **item** é identificado pelo currículo, pelo ano e pelo nome do prêmio normalizado (nome em inglês quando o português está vazio). Um item **casa** com os prêmios, confirmados ou a revisar, do mesmo ano e nome normalizado. O Lattes costuma trazer o evento dentro do nome. Por isso, um prêmio **com concedente** casa por nome + concedente, sem contar pontuação nem o ano: o item "Best Paper – SBES 2024" casa com o prêmio "Best Paper" concedido por "SBES". Só o nome igual basta quando o prêmio não tem concedente, ainda está a revisar, já cita o concedente no nome ou tem como concedente a entidade promotora do item. Nos demais casos não vincula, mas o prêmio é oferecido em "É este prêmio?". Para cada item, na ordem:

| Situação | Resultado no resumo | Efeito |
|---|---|---|
| Sem nome, ou ano ausente ou fora de 1900…ano atual | ignorado | Nada. |
| Item já registrado (no prêmio, descartado ou recusado), ou o dono saiu de um prêmio com esse ano e nome, ou de um que casa | já existente | Nada. |
| O dono já é premiado vinculado num prêmio que casa | já existente | Nada muda no prêmio. |
| Casa com exatamente um prêmio que tem premiado não vinculado com o nome do dono | vinculado | O premiado passa a apontar para a conta dele. |
| Casa com exatamente um prêmio sem o dono | acrescentado | O dono entra como premiado. |
| Não casa, ou casa com mais de um | criado a revisar | Prêmio novo, sem categoria nem abrangência, origem Currículo Lattes, concedente = entidade promotora (criado se não existir), descrição "Concedido por {entidade}." (ou "Prêmio registrado no Currículo Lattes."). |

- A importação **nunca apaga** prêmios nem muda o estado ou os dados de um prêmio existente; só acrescenta ou vincula o dono.
- Envios simultâneos são **enfileirados**: uma importação de prêmios por vez, para o mesmo prêmio não ser criado duas vezes.
- Na carga inicial, arquivo ausente ou inválido é listado com o motivo e não interrompe os demais. Ela inclui discentes mesmo com o envio de XML desligado (§16).

### 10.9 Prêmio a revisar

- **Confirmar**: um envolvido ou a coordenação salva o prêmio com os dados completos, como numa edição (categoria e abrangência obrigatórias; vale a checagem de duplicata, §10.4). Um prêmio confirmado **nunca volta** a ficar a revisar.
- **Descartar**: só o cadastrante ou a coordenação (204). O prêmio some para todos, e os itens do Lattes de todos que entraram nele pela importação ficam descartados e não voltam. Prêmio confirmado não é descartado (422; use a exclusão). Os demais premiados usam "Sair do prêmio".
- **"É este prêmio?"**: os candidatos são os prêmios do mesmo ano (exceto o próprio) em que o orientador, o coorientador ou os orientandos da pessoa são premiados vinculados, mais os de mesmo nome. Ao escolher um, a pessoa passa a ser premiada dele (vincula o premiado de mesmo nome ou é acrescentada) e sai do prêmio a revisar, que é removido se ficar sem premiado vinculado. Recusado (422) se ela já é premiada no candidato ou se o prêmio não está entre os candidatos. A coordenação faz isso em nome de um premiado vinculado (`user_id`).
- Confirmar, descartar e "É este" simultâneos não se desfazem: quem chega depois de o prêmio ter sido confirmado ou removido recebe 422 ao descartar ou incluir.

### 10.10 Aviso de inclusão e contador

- Quando a importação vincula ou acrescenta alguém num prêmio **confirmado**, a pessoa vê o aviso "Você foi incluído a partir do seu Lattes" até dar **"Entendi"**.
- O **contador** de "Meus prêmios" e da barra lateral soma os prêmios a revisar em que a pessoa é envolvida e as inclusões sem ciência. Sem pendências, não aparece.

## 11. Ações de internacionalização

Código: `app/Services/InternationalizationService.php`, `app/Http/Controllers/User/InternationalizationActionController.php`, `app/Http/Requests/*/Internationalization*`.

- Qualquer usuário **logado** (mesmo docente ainda não aprovado) registra as próprias ações.
- Campos: categoria, nome completo, matrícula/SIAPE, nível (*docente/discente*), curso (*mestrado/doutorado/docente*), se já registrou no Lattes (*sim* / *não, mas irei*), orientador, país, instituição, grupo e pesquisador estrangeiros, descrição (10–5000), **início e fim** (fim ≥ início), edital, link.
- Arquivos por "slot": **1 comprovante PDF até 1 MB** e **até 3 fotos** (jpg/png/gif/webp, até 10 MB cada). Enviar num slot substitui o arquivo anterior; é possível esvaziar slots.
- **Só o dono** edita, exclui e baixa arquivos (403 para os demais). A coordenação lista, vê, edita e exclui todas e gerencia as categorias (nome único).
- Listagem pública (`/internacionalizacao`): categoria, nome, nível, curso, país, instituição, período, descrição e link. **Não expõe** matrícula, orientador, arquivos nem a conta.

## 12. Solicitação de banca (qualificação e defesa)

Código: `app/Domain/DefenseRequests/*`, `app/Policies/DefenseRequestPolicy.php`, `app/Http/Controllers/User/DefenseRequestController.php`, `app/Http/Controllers/Admin/DefenseRequestController.php`. Base normativa citada no código: **Resolução nº 05/2026** do PGCOMP.

### 12.1 Tipos e formulários

| Tipo | Nível | Titulares mínimos | Titulares externos mínimos |
|---|---|---|---|
| `masters_qualification` (Qualificação de Mestrado) | mestrado | 3 | 0 |
| `masters_defense` (Defesa de Mestrado) | mestrado | 3 | 1 |
| `doctoral_qualification` (Qualificação de Doutorado) | doutorado | 3 | 1 |
| `doctoral_defense` (Defesa de Doutorado) | doutorado | 4 | 2 |

- O formulário (`DefenseRequestForms`, versão de schema **4**) tem seções: discente e orientação; trabalho (título, resumo, palavras-chave; nas defesas, impactos); banca (até 6 titulares e 4 suplentes); data e horário; confirmações. Cada solicitação grava a versão do schema com que foi respondida.
- O tipo precisa ser do **nível do curso** do discente.

### 12.2 Estados

```
          (discente envia)                (orientador/coordenação envia)
DRAFT ───────────────────▶ AWAITING_ADVISOR ─────────────────────────▶ SUBMITTED
  │                                                                      ▲
  └──────────────── (orientador ou coordenação envia direto) ────────────┘
```

- **Abrir** já enviando: se quem abre é o próprio discente → `AWAITING_ADVISOR`; se é orientador ou coordenação → `SUBMITTED`. Também é possível abrir como **rascunho**.
- `SUBMITTED` é final (não volta). Depois de enviada, a solicitação ainda pode ser **alterada**, e cada alteração registra **quem, quando, com que papel e quais campos** (`edits`).
- **Arquivar** (soft delete) tira da lista e da regra de "uma em andamento"; **restaurar** devolve ao estado anterior; **apagar de vez** é definitivo.

### 12.3 Quem pode o quê

Papel na solicitação: **discente** (o próprio), **orientador atual** (lido do cadastro no momento — se a secretaria trocar o orientador, o novo assume) ou **coordenação**.

| Ação | Discente | Orientador atual | Coordenação |
|---|---|---|---|
| Abrir | só para si | só para orientandos | para qualquer discente |
| Salvar rascunho | em rascunho | em rascunho/aguardando | em rascunho/aguardando |
| Enviar | rascunho → orientador | → coordenação | → coordenação |
| Alterar depois de enviada | sim, **sem trocar o tipo** e sem mexer nas confirmações | sim | sim |
| Marcar confirmações | não (começam desmarcadas ao chegar ao orientador) | sim | sim |
| Arquivar / restaurar | sim | sim | sim |
| Apagar de vez | só antes de enviada | só antes de enviada | sempre |
| Ver CPF/Passaporte dos membros | sim | sim | sim (inclusive arquivadas) |
| Reenviar e-mail à lista | não | sim | sim |

Visibilidade da lista no portal: as solicitações do próprio discente, as dos orientandos atuais e as enviadas que o usuário abriu.

### 12.4 Regras de validação

- **Uma em andamento por discente e tipo** (rascunho, aguardando ou enviada; arquivadas não contam). Também bloqueia se houver banca **ativa** do mesmo tipo no registro histórico.
- Para sair do rascunho, o discente **precisa ter orientador** no cadastro.
- **Banca**:
  - ninguém ocupa duas vagas (mesma pessoa = mesmo id, nome normalizado, e-mail ou ORCID);
  - o **coorientador não ocupa vaga**;
  - o **orientador** só pode ser titular e no máximo uma vez;
  - membro escolhido da lista precisa ser **docente**;
  - todo membro precisa de **Lattes** ou **ORCID**/perfil institucional.
- **Composição mínima** (Art. 2º e 5º–8º): pelo menos **5 indicados no total** (incluindo o orientador se ocupar uma vaga), dos quais **≥ 2 suplentes**; mínimo de titulares e de externos conforme a tabela; **≥ 1 titular do PGCOMP** (o orientador conta, se estiver na banca). Externo = não é docente do portal e a afiliação não contém "PGCOMP".
- **Data e horário**: obrigatórios e com formato válido. A data pode ser passada. De hoje até menos de **30 dias** (Art. 3º) gera só aviso na tela.
- **Concorrência**: cada gravação incrementa `version`; se outra pessoa alterou depois que o usuário abriu, a gravação é recusada (409) dizendo quem e quando.
- **CPF/Passaporte** dos membros é gravado **cifrado** (APP_KEY); sem chave válida, nada é salvo (503). Nunca sai na listagem nem no e-mail à lista.

### 12.5 Notificações

| Evento | Quem recebe (exceto quem agiu) |
|---|---|
| Entregue ao orientador (`opened`) | orientadores do discente |
| Enviada à coordenação (`submitted`) | discente, orientadores (se quem enviou não for orientador) e o e-mail da coordenação (`PGCOMP_COORDINATION_EMAIL`) |
| Arquivada / restaurada / apagada | quem abriu, discente e orientadores |

- Rascunhos não geram aviso. Os e-mails só saem se a transação terminar com sucesso.
- **E-mail à lista** (`PGCOMP_DEFENSE_LIST_EMAIL`): disparado uma única vez ao enviar à coordenação, com tipo, discente, orientador, coorientador, título, resumo, palavras-chave, data/hora e membros (nome e afiliação). Estado: `sending` → `sent` / `failed` / `not_configured`. Orientador ou coordenação podem reenviar se falhou ou não estava configurado; um `sending` com mais de 5 minutos é considerado travado e pode ser repetido; `sent` nunca é reenviado.

### 12.6 Membros externos

- Externos digitados podem ser salvos num cadastro reutilizável (`external_members`), identificado por **e-mail ou ORCID**.
- Se o e-mail/ORCID for de um **docente do portal**, não vira externo. Se já existir um externo cadastrado **por outra pessoa**, ele não é alterado (o que foi digitado vale só nessa banca). Só quem cadastrou o externo o corrige.

## 13. Registro de bancas (histórico + portal)

Código: `app/Http/Controllers/Admin/BoardRegisterController.php`, `Admin/DefenseRequestController::history/moveHistorical`, `backend/scripts/board_release.md`.

- Une, numa só lista paginada (20 por página), as **respostas históricas** (carga revisada dos formulários antigos, em tabelas/views fora das migrations) e as **solicitações do portal**. Abas **Ativas** e **Arquivadas**.
- Para cada registro histórico, a coordenação vê as **pendências**: vínculo do discente, data, horário, composição não confirmada, dados dos membros (afiliação e Lattes/ORCID). A coordenação pode editar a ficha (respostas revisadas).
- Ordenação: por data (ativas em ordem crescente, arquivadas decrescente), nome, mais recentes ou nº de pendências. Busca por discente, título ou orientador. Data provável = data sugerida quando não há data marcada.
- Visão pessoal (`/portal/board-register`): o discente e seus orientadores atuais veem **só o resumo** das bancas dele (sem pendências nem dados dos membros).
- **Mover entre Ativas e Arquivadas** (coordenação): para reativar, o registro precisa ter discente vinculado, data prevista não passada e sem data de defesa, e não pode haver outra solicitação/banca ativa do mesmo discente e tipo; uma resposta histórica já integrada a uma solicitação do portal não volta.

## 14. Dashboards

Código: `app/Http/Controllers/Admin/DashboardController.php`, `app/Services/DashboardService.php`, `app/Models/StratumQualis.php`, `app/Http/Controllers/Admin/AwardDashboardController.php`, `InternationalizationDashboardController.php`.

Todos ficam na área da coordenação (`/admin/dashboard`, `/admin/comparative-analysis`, abas de prêmios, internacionalização e projetos):

- Produções por ano (filtro periódico/conferência e tipo de autor), produções de discentes, **produções por Qualis** por ano desde 2014 (ordem A1…C, NI; só estratos com dados), estatísticas de produção por docente e por docente/ano.
- Discentes por área (ativos, mestrandos, doutorandos ou concluídos — "ativo" = sem `defended_at`), por curso, por status de prazo; orientadores com contagem de orientandos e lista de orientandos.
- **Defesas por ano** (tabela `defenses`, mestrado/doutorado) e **matrículas por ano** (ano = 4 primeiros dígitos da matrícula, entre 2000 e o ano atual).
- Resumo de pendências para a coordenação: cadastros de docentes, pedidos de admin e **veículos pendentes** (sem Qualis).

## 15. Scraping e sincronizações

Código: `app/Console/Commands/Scraping/*`, `app/Domain/Sigaa/*`, `app/Http/Controllers/Admin/ScrapingExecutionController.php`.

- `scraping:run` executa em sequência: áreas, SIGAA, URLs do Lattes, Qualis de conferências, Qualis de periódicos, produções. Pode ser disparado pela coordenação (vai para a fila).
- **SIGAA** (`scraping:sigaa-scraping {programId=1820}`):
  - **Docentes** (página "equipe") por **SIAPE**, criados ou atualizados; área preenchida pela página de áreas do pgcomp.ufba.br.
  - **Discentes** por **matrícula**, com orientadores e coorientadores (docente inexistente é criado); a área do discente vem do primeiro orientador. A troca de orientador respeita a regra de proteção das bancas (§3).
  - **Defesas**: marca `defended_at` do discente **pelo nome**, se ainda não tinha; usuários protegidos (`is_protected`) não são sobrescritos.
- Outros: `students:sync-defenses`, `students:sync-enrollment-data` (ano de ingresso pela matrícula), `defenses:migrate-legacy` (copia `defended_at` para `defenses`), `students:export-cohort {ano}`/`students:import-cohort` (mover uma turma de discentes entre ambientes, upsert por matrícula), `export:students` (CSV), `user:create-admin`.

## 16. Funções do sistema e e-mails automáticos

- **Envio de XML Lattes por discentes** (`system_functions/lattes_xml_upload`, padrão ligado): quando desligado, discentes recebem 403 "Não é possível enviar o xml agora, a função foi desabilitada" ao importar produções ou projetos, e 403 "Não é possível enviar prêmios agora, a função foi desabilitada" ao cadastrar um prêmio pelo formulário ou pelo Lattes (§10.6). Docentes não são afetados. Consultável por qualquer usuário aprovado; alterável pela coordenação.
- **Regras** de credenciamento e de ranking discente: editáveis em telas próprias (§8, §9).
- **XMLs enviados**: só o perfil *manager* lista e baixa os arquivos Lattes enviados por docentes.
- **E-mails agendados**:

| Quando | O quê | Para quem |
|---|---|---|
| 1º de julho, 08:00 | Alerta de risco de descredenciamento, com motivos | Docentes permanentes não credenciados na janela dos 4 anos anteriores |
| 1º de abril e 1º de outubro, 08:00 | Lembrete para atualizar o Lattes | Todos os docentes permanentes com e-mail |
