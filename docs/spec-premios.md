# Spec: prêmios sem duplicatas, reivindicação e listagem pública com filtros

> **Status:** pronta para implementação (gerada em 2026-12-12). **Fontes:** a sessão de entrevista de 2026-12-12, `docs/plano-premios.md` (registro da descoberta), o glossário em `docs/visao-geral.md` e a ADR `docs/adr/0001-chave-de-duplicata-de-premios.md`.
>
> Os IDs **RF-xx** (requisito) e **CA-xx** (critério de aceite) são estáveis. Tickets, testes e o gate de rastreabilidade os referenciam por busca textual. **Não renumere:** um critério removido vira "CA-xx — removido", e um critério novo recebe o próximo número livre.
>
> Termos em itálico seguem o glossário: *prêmio*, *nome do prêmio*, *categoria de prêmio*, *premiado* (vinculado ou não vinculado), *cadastrante*, *envolvido*, *identidade do premiado*, *duplicata*, *duplicata parcial*, *reivindicar prêmio*, *sair do prêmio* e *origem do prêmio*.

## Problema

A cada quatro anos, os docentes do PGCOMP são avaliados também pelos prêmios que receberam. Hoje:

- Quando duas pessoas premiadas juntas (orientador e orientanda, ou dois colegas discentes) cadastram o mesmo prêmio, surgem **dois registros**. Nada impede a duplicata.
- Um premiado que não foi quem cadastrou **não vê** o prêmio em "Meus prêmios" e não pode corrigi-lo.
- Docentes e discentes comuns **não conseguem escolher** os colegas na lista de premiados. A lista só carrega para administradores, então o premiado acaba digitado à mão e fica sem vínculo com a conta da pessoa.
- Prêmios da mesma categoria, no mesmo ano, para as mesmas pessoas (ex.: *Best Paper* em dois congressos) não têm como ser diferenciados, porque o prêmio não tem nome.
- Quando falta a categoria certa, só a coordenação pode criá-la.
- O visitante da página pública vê uma lista longa e não consegue filtrar por ano, pessoa ou categoria.
- Quem tem um prêmio antigo registrado só com o nome não tem como trazê-lo para a própria conta.

## Solução

- Um *prêmio* é **um registro só**, compartilhado por todos os *premiados*. Todo *envolvido* vê e edita esse mesmo registro.
- O sistema **recusa a *duplicata*** e pede **confirmação na *duplicata parcial***. Isso vale também para cadastros feitos ao mesmo tempo, conforme `docs/adr/0001-chave-de-duplicata-de-premios.md`.
- Para separar prêmios parecidos, o prêmio ganha um **nome** (ex.: "Best Paper – SBES 2024").
- Qualquer usuário aprovado escolhe docentes e discentes da lista, e o orientador ou os orientandos aparecem primeiro. Também dá para digitar o nome de quem não tem conta.
- A *categoria* pode ser criada durante o cadastro, sem gerar categorias repetidas.
- Um usuário pode *reivindicar* um premiado não vinculado com o mesmo nome dele, ou *sair* de um prêmio em que foi incluído por engano.
- A página pública ganha filtros combináveis (intervalo de anos, pessoa, categoria), que podem ser compartilhados por link, e o botão "Cadastrar prêmio".
- O prêmio registra sua *origem*, para receber importações futuras (Lattes, redes sociais) sem mudar o cadastro manual.

## Histórias de usuário

**Cadastro**
1. Como discente, quero cadastrar um prêmio que recebi com meu orientador, para que ele apareça para nós dois sem que um de nós precise cadastrar de novo.
2. Como discente, quero cadastrar um prêmio que recebi com um colega discente, para que o prêmio conte para os dois.
3. Como docente, quero cadastrar um prêmio que recebi com meus orientandos, para registrar a produção do grupo.
4. Como docente, quero ver meus orientandos no topo da lista de premiados, para encontrá-los rápido.
5. Como discente, quero ver meu orientador e meu coorientador no topo da lista de premiados, para encontrá-los rápido.
6. Como usuário, quero escolher o colega pela conta dele, e não só pelo nome, para que o prêmio fique vinculado à pessoa certa mesmo quando há homônimos.
7. Como usuário, quero incluir como premiado alguém que não tem conta (pesquisador externo, técnico), para registrar o prêmio por completo.
8. Como usuário, quero dar um nome ao prêmio, para diferenciá-lo de outro da mesma categoria e do mesmo ano.
9. Como usuário, quero criar uma categoria que não existe durante o cadastro, para não depender da coordenação.
10. Como usuário, quero que, ao criar uma categoria que já existe com outra grafia, o sistema use a existente, para não haver categorias repetidas.
11. Como usuário, quero anexar um comprovante e informar um link, para que o prêmio possa ser conferido.
12. Como administrador, quero cadastrar um prêmio em nome de outras pessoas sem estar entre os premiados, para registrar prêmios de quem não cadastrou.

**Duplicatas**
13. Como usuário, quero ser avisado de que o prêmio já está registrado quando um coautor já o cadastrou, para não criar uma cópia.
14. Como usuário, quero um link para o prêmio que já existe, para conferir se é o mesmo.
15. Como usuário, quero ver os prêmios parecidos e confirmar que o meu é outro, para registrar prêmios distintos com dados semelhantes.
16. Como usuário, quero que diferenças de maiúsculas, acentos, espaços e ordem dos premiados não enganem a verificação, para que a duplicata seja detectada de fato.
17. Como coordenação, quero que dois cadastros simultâneos do mesmo prêmio resultem em um registro só, para que a base continue confiável.

**Meus prêmios e edição**
18. Como premiado vinculado, quero ver em "Meus prêmios" os prêmios que outra pessoa cadastrou comigo, para acompanhar minha produção.
19. Como envolvido, quero editar o prêmio e que a correção valha para todos, para manter um registro só.
20. Como cadastrante, quero continuar vendo o prêmio mesmo se um coautor me tirar da lista de premiados, para não perder o acesso ao que cadastrei.
21. Como cadastrante, quero ser o único, além da coordenação, a poder excluir o prêmio, para que um coautor não o apague sozinho.
22. Como premiado incluído por engano, quero *sair do prêmio*, para que ele não conte para mim sem apagá-lo para os outros.
23. Como usuário, quero preencher o nome de um prêmio antigo quando o editar, para que ele passe a ser protegido contra duplicatas.

**Reivindicação**
24. Como usuário novo, quero ver os prêmios antigos registrados com o meu nome, para trazê-los para a minha conta.
25. Como usuário, quero *reivindicar* um desses prêmios e que o sistema confira se o nome bate, para que ninguém se vincule a prêmios de outra pessoa.
26. Como ex-discente que hoje é docente, quero reivindicar um prêmio que recebi como discente, para tê-lo na minha conta atual.
27. Como usuário, não quero ser vinculado automaticamente a prêmios de homônimos quando crio minha conta, para que meu histórico tenha só o que é meu.

**Coordenação**
28. Como coordenação, quero ver quais prêmios são *possíveis duplicatas* de outro, para decidir qual manter.
29. Como coordenação, quero saber a *origem* de cada prêmio, para distinguir o cadastro manual da importação.
30. Como coordenação, quero que, quando a conta de alguém é excluída, os prêmios dela continuem com o nome da pessoa e sigam protegidos contra duplicatas.
31. Como coordenação, quero que a importação em lote pule os prêmios já registrados e me diga quais pulou, para importar planilhas sem criar cópias.

**Listagem pública**
32. Como visitante, quero ver todos os prêmios do programa sem fazer login.
33. Como visitante, quero filtrar por intervalo de anos (ou por um ano só), para ver os prêmios de um período.
34. Como visitante, quero escolher um docente, um discente ou outro premiado numa lista com busca, para ver os prêmios dessa pessoa.
35. Como visitante, quero filtrar por categoria.
36. Como visitante, quero combinar os filtros, para fazer buscas específicas.
37. Como visitante, quero compartilhar o link com os filtros aplicados, para que outra pessoa veja o mesmo resultado.
38. Como visitante, quero clicar em "Cadastrar prêmio" e ser levado ao login e depois ao formulário, para cadastrar sem procurar o caminho.
39. Como usuário logado, quero que "Cadastrar prêmio" abra o formulário direto.
40. Como premiado, quero que a página pública não mostre meu e-mail, quem cadastrou nem o anexo.

## Requisitos e critérios de aceite

Status HTTP e mensagens seguem o formato de erro da API: 422 com erro por campo, 403/409 com `errors[].description`. "Usuário aprovado" é um docente ou administrador aprovado, ou qualquer discente.

### RF-01: Cadastrar prêmio (CA-01 a CA-07)

- **CA-01**: Um usuário aprovado envia nome do prêmio, categoria, ano, abrangência, descrição, URL opcional, anexo opcional e de 1 a 20 premiados, estando entre eles. O sistema cria **um** prêmio com todos os premiados e responde 201 com o prêmio criado. A *origem* é "manual".
- **CA-02**: Faltando campo obrigatório, ou com valor inválido (ano fora de 1900 até o ano atual, descrição com menos de 10 caracteres, URL inválida, anexo que não é PDF ou imagem, ou com mais de 10 MB, mais de 20 premiados, premiado sem nome nem conta), a resposta é 422 com o erro no campo, e nada é criado.
- **CA-03**: Sem login, a resposta é 401. Docente não aprovado recebe 403. Nada é criado.
- **CA-04**: Se quem cadastra não é admin e não está entre os premiados vinculados, a resposta é 422 no campo dos premiados.
- **CA-05**: Um administrador pode cadastrar sem estar entre os premiados e sem nome do prêmio. O prêmio é criado (201).
- **CA-06**: Um premiado escolhido pela conta fica vinculado **àquela** conta, mesmo que exista outro usuário com o mesmo nome.
- **CA-07**: Um premiado informado só pelo nome e pelo tipo (docente, discente ou técnico) é aceito como premiado não vinculado.

### RF-02: Recusar duplicata e confirmar duplicata parcial (CA-08 a CA-15)

Regra da chave: `docs/adr/0001-chave-de-duplicata-de-premios.md`.

- **CA-08**: Cadastrar ou editar para chegar a uma *duplicata* de um prêmio existente resulta em 409, com a mensagem "Este prêmio já está registrado." e o id do prêmio existente. Nenhum prêmio é criado ou alterado. Não há como confirmar.
- **CA-09**: A comparação ignora maiúsculas, acentos e espaços extras no nome do prêmio e nos nomes de premiados não vinculados, e ignora a ordem dos premiados. Premiados vinculados são comparados pela conta.
- **CA-10**: Uma *duplicata parcial* enviada sem confirmação resulta em 409, com a lista de prêmios parecidos (id, nome do prêmio, ano, categoria, premiados). Nada é criado.
- **CA-11**: A mesma duplicata parcial reenviada com confirmação é aceita (201 no cadastro, 200 na edição).
- **CA-12**: Um prêmio sem nome (anterior a esta entrega) nunca conta como duplicata exata. Se tiver mesma categoria, mesmo ano e um premiado em comum, conta como duplicata parcial.
- **CA-13**: Quando dois cadastros que formam uma duplicata chegam ao mesmo tempo, **exatamente um** é criado e o outro recebe a resposta do CA-08.
- **CA-14**: Mesma categoria, mesmo ano e mesmos premiados, mas nome do prêmio diferente (ex.: "Best Paper – SBES 2024" e "Best Paper – SBRC 2024"), conta como duplicata parcial (CA-10 e CA-11), não como duplicata.
- **CA-15**: Mesma categoria e mesmo ano, sem nenhum premiado em comum, é aceito sem pedir confirmação.

### RF-03: Envolvidos, edição e exclusão (CA-16 a CA-22)

- **CA-16**: "Meus prêmios" lista exatamente os prêmios em que o usuário é *cadastrante* ou *premiado vinculado*, do mais recente para o mais antigo. Prêmios de que ele não participa não aparecem.
- **CA-17**: Um envolvido edita o prêmio e recebe 200. A alteração aparece para todos os envolvidos e na listagem pública. A edição segue o RF-02, comparando o prêmio com os **outros** (o próprio prêmio nunca é duplicata de si mesmo).
- **CA-18**: Quem não é envolvido nem admin e tenta editar, baixar o anexo ou excluir recebe 403. Nada muda.
- **CA-19**: Um envolvido que não é admin e salva uma edição em que não está mais entre os premiados vinculados recebe 422 no campo dos premiados. Para sair, usa o RF-04.
- **CA-20**: Um cadastrante retirado da lista de premiados por um coautor continua vendo, editando e podendo excluir o prêmio.
- **CA-21**: Ao editar um prêmio sem nome, quem não é admin recebe 422 se não preencher o nome. Um admin consegue salvar sem nome.
- **CA-22**: O cadastrante ou um admin exclui o prêmio com resposta **204**, e o prêmio some para todos. Um premiado vinculado que não é o cadastrante recebe 403 ao tentar excluir.

### RF-04: Sair do prêmio (CA-23 a CA-25)

- **CA-23**: Um premiado vinculado que não é o cadastrante sai do prêmio com resposta **204**. O prêmio deixa de aparecer em "Meus prêmios" dele, e o nome dele continua no prêmio como premiado não vinculado.
- **CA-24**: O cadastrante que tenta sair recebe 422 com a orientação de excluir o prêmio. Nada muda.
- **CA-25**: Quem não é premiado vinculado do prêmio e tenta sair recebe 403.

### RF-05: Reivindicar prêmio (CA-26 a CA-32)

- **CA-26**: A lista "Prêmios que podem ser seus" traz os prêmios que têm um premiado não vinculado com o nome igual ao do usuário (ignorando maiúsculas, acentos e espaços), exceto os prêmios em que ele já é premiado vinculado. O tipo do premiado não é considerado.
- **CA-27**: A reivindicação de um premiado com nome igual responde 200. O premiado fica vinculado ao usuário, mantém o tipo com que foi registrado, e o prêmio passa a aparecer em "Meus prêmios".
- **CA-28**: Se o nome não bate, a resposta é 422 e nada muda.
- **CA-29**: Se o premiado já está vinculado a alguém, a resposta é 422 e nada muda.
- **CA-30**: Se o usuário já é premiado vinculado no mesmo prêmio, a resposta é 422 e nada muda.
- **CA-31**: Se a reivindicação deixa o prêmio idêntico a outro, ela é aceita. O mais novo dos dois passa a exibir "Possível duplicata de #id do mais antigo", e nenhum é apagado.
- **CA-32**: Criar uma conta nunca vincula o novo usuário a premiados já existentes, mesmo com nome igual.

### RF-06: Exclusão de usuário (CA-33 a CA-35)

- **CA-33**: Quando um usuário é excluído, os premiados vinculados a ele passam a não vinculados, com o nome que tinham, e os prêmios continuam existindo. Depois disso, um cadastro novo igual a um desses prêmios, informando o premiado pelo nome, é recusado como duplicata (CA-08).
- **CA-34**: Se a exclusão deixa dois prêmios idênticos, o mais novo passa a exibir "Possível duplicata de #id do mais antigo", e nenhum é apagado. A exclusão do usuário não falha por isso.
- **CA-35**: A marca "Possível duplicata" desaparece quando a coincidência deixa de existir, seja pela edição de um dos dois prêmios, seja pela exclusão do mais antigo.

### RF-07: Categorias de prêmio (CA-36 a CA-40)

- **CA-36**: Um usuário aprovado cria uma categoria com nome novo e recebe 201. A categoria aparece em seguida na lista de categorias do formulário.
- **CA-37**: Criar uma categoria com nome equivalente a uma existente (ignorando maiúsculas, acentos e espaços) devolve a **existente**, com resposta 200, e nenhuma categoria é criada.
- **CA-38**: Um nome vazio, com menos de 2 ou com mais de 255 caracteres resulta em 422.
- **CA-39**: Sem login, a resposta é 401. Docente não aprovado recebe 403.
- **CA-40**: Um admin exclui uma categoria sem prêmios e recebe **204**. Se a categoria tem prêmios, a resposta é 409 e nada muda.

### RF-08: Pessoas para escolher premiados (CA-41 a CA-42)

- **CA-41**: Um usuário aprovado obtém a lista de docentes e discentes, com id, nome e tipo de cada um, sem e-mail ou outro dado pessoal. O orientador e o coorientador (para discentes) ou os orientandos e coorientandos (para docentes) vêm marcados para aparecer primeiro.
- **CA-42**: Sem login, a resposta é 401. Docente não aprovado recebe 403.

### RF-09: Importação em lote (CA-43 a CA-45)

- **CA-43**: Cada linha da importação pode trazer o nome do prêmio, que é opcional. Uma linha com nome que seja duplicata de um prêmio existente, **ou de uma linha anterior do mesmo lote**, não é importada e aparece em `skipped_duplicates`, com o índice da linha e o id do prêmio existente quando houver. As outras linhas são importadas normalmente.
- **CA-44**: Uma linha sem nome é importada como antes, sem passar pela verificação de duplicata exata.
- **CA-45**: Os prêmios importados têm *origem* "planilha".

### RF-10: Origem do prêmio (CA-46)

- **CA-46**: A visão da coordenação mostra a *origem* de cada prêmio: "manual" para o cadastro manual, "planilha" para a importação, e "manual" para todos os prêmios anteriores a esta entrega.

### RF-11: Listagem pública com filtros (CA-47 a CA-54)

- **CA-47**: Sem login, o visitante vê todos os prêmios, do mais recente para o mais antigo. A lista mostra nome do prêmio (quando houver), ano, categoria, premiados (nome e tipo), concedente e abrangência. Clicar no prêmio abre os detalhes, que trazem também a forma de concessão, a descrição e o link.
- **CA-48**: A listagem pública **nunca** expõe quem cadastrou, e-mail, anexo, marca de possível duplicata nem id de usuário. Ela também não aceita escrita. Nos detalhes do prêmio, a página mostra o anexo só a quem já pode baixá-lo (envolvido ou coordenação, com login), pelas rotas autenticadas; para os demais, nada indica que ele existe.
- **CA-49**: O filtro de anos tem "de" e "até", e os dois limites entram no resultado. Só "de" mostra daquele ano em diante; só "até", daquele ano para trás; "de" igual a "até" mostra um ano só. Não dá para escolher um período invertido; se ele vier na URL, é posto em ordem.
- **CA-50**: O filtro de pessoa é uma lista com busca, que tem os nomes distintos dos premiados presentes na listagem, agrupados por tipo (Docentes, Discentes, Técnicos administrativos). Escolher um nome mostra os prêmios em que essa pessoa é premiada.
- **CA-51**: O filtro de categoria é uma lista com busca, que ignora acentos, e mostra só os prêmios da categoria escolhida.
- **CA-52**: Os filtros se combinam: um prêmio aparece só se atender a todos os filtros ativos. Quando nenhum prêmio atende, a página diz isso e oferece "Limpar filtros".
- **CA-53**: Os filtros ativos ficam na URL. Abrir essa URL em outro navegador mostra os mesmos filtros e o mesmo resultado.
- **CA-54** (revisto em 2026-12-25): "Cadastrar prêmio" abre a página de cadastro (`/portal/awards/new`) para quem está logado. O visitante é levado ao login e, depois de entrar, cai nessa página. O endereço antigo (`/portal/awards?novo=1`) redireciona para ela. Um docente ainda não aprovado vê a tela de aguardando aprovação.

### RF-12: Visão da coordenação (CA-55)

- **CA-55**: Na lista de prêmios da coordenação, cada prêmio marcado mostra o selo "Possível duplicata de #id" com acesso ao prêmio indicado. A coordenação continua podendo editar e excluir qualquer prêmio (CA-17, CA-22).

## Casos de borda do backend por operação

| Operação | Caso de borda | CA |
|---|---|---|
| Cadastrar prêmio | Sem login / docente não aprovado | CA-03 |
| | Quem cadastra não está entre os premiados (não admin) | CA-04 |
| | Admin sem estar entre os premiados e sem nome do prêmio | CA-05 |
| | Dois usuários com o mesmo nome; o escolhido pela conta é o vinculado | CA-06 |
| | Mesma pessoa repetida na lista de premiados (mesma conta duas vezes, ou mesmo tipo + nome normalizado) | CA-02 (422) |
| | Conta inexistente como premiado vinculado | CA-02 (422) |
| | Categoria inexistente | CA-02 (422) |
| | Duplicata com outra grafia (maiúsculas, acentos, espaços, ordem dos premiados) | CA-08, CA-09 |
| | Duplicata parcial sem e com confirmação | CA-10, CA-11 |
| | Prêmio antigo sem nome com premiado em comum | CA-12 |
| | Mesmo trio categoria/ano/premiados com nome diferente | CA-14 |
| | Mesma categoria e ano, sem premiado em comum | CA-15 |
| | Dois cadastros simultâneos que formam duplicata | CA-13 |
| | Envio com confirmação de algo que é duplicata exata: a confirmação é ignorada e o envio recusado | CA-08 |
| Editar prêmio | Não envolvido e não admin | CA-18 |
| | Editar para virar duplicata de outro prêmio | CA-08 |
| | Salvar sem mudar nada não acusa duplicata de si mesmo | CA-17 |
| | Quem edita se retira dos premiados | CA-19 |
| | Coautor retira o cadastrante | CA-20 |
| | Prêmio antigo sem nome editado por não admin / por admin | CA-21 |
| | Edição que desfaz uma coincidência marcada | CA-35 |
| Excluir prêmio | Cadastrante / admin / premiado não cadastrante / não envolvido | CA-22, CA-18 |
| | Excluir o mais antigo de um par marcado | CA-35 |
| Sair do prêmio | Premiado não cadastrante / cadastrante / quem não é premiado vinculado | CA-23, CA-24, CA-25 |
| | Sair muda a identidade e cria uma coincidência com outro prêmio: aceito e marcado | CA-23, CA-31 |
| Listar prêmios reivindicáveis | Nome igual com outra grafia / tipo diferente | CA-26 |
| | Prêmio em que o usuário já é premiado vinculado não aparece | CA-26 |
| Reivindicar | Nome igual, tipo diferente | CA-27 |
| | Nome diferente / premiado já vinculado / usuário já vinculado no prêmio | CA-28, CA-29, CA-30 |
| | Premiado que não pertence ao prêmio informado (404) | CA-29 |
| | Reivindicação que gera coincidência | CA-31 |
| Criar conta | Conta nova com nome igual a premiado não vinculado | CA-32 |
| Excluir usuário | Usuário com prêmios vinculados | CA-33 |
| | Exclusão que gera coincidência entre dois prêmios | CA-34 |
| Criar categoria | Nome equivalente a um existente | CA-37 |
| | Nome inválido / sem login / docente não aprovado | CA-38, CA-39 |
| Excluir categoria | Com e sem prêmios | CA-40 |
| Pessoas para escolher premiados | Sem login / docente não aprovado | CA-42 |
| | Discente sem orientador / docente sem orientandos: lista sem destaques | CA-41 |
| Importar lote | Linha com nome que duplica um prêmio existente / uma linha anterior do lote | CA-43 |
| | Linha sem nome | CA-44 |
| | Lote inteiro de duplicatas: nada importado, todas em `skipped_duplicates`, resposta de sucesso | CA-43 |
| Listagem pública | Campos privados nunca expostos; tentativa de escrita recusada | CA-48 |
| | Prêmio sem nome exibido sem campo vazio quebrado | CA-47 |

## Telas e estados

| Tela | Carregando | Vazio | Erro | Sucesso |
|---|---|---|---|---|
| **Prêmios (pública)** (CA-47 a CA-54) | Tabela em esqueleto; filtros desabilitados | Sem prêmios: "Nenhum prêmio cadastrado ainda." Filtros sem resultado: "Nenhum prêmio encontrado com esses filtros." + "Limpar filtros" | "Não foi possível carregar os prêmios. Tente novamente mais tarde." (filtros ocultos) | Contagem ("N prêmios"), filtros ativos e tabela (cartões no celular); botão "Cadastrar prêmio" sempre visível |
| **Meus prêmios** (CA-16 a CA-25) | Tabela em esqueleto | "Você ainda não tem prêmios." + "Cadastrar prêmio" | Mensagem de falha ao carregar, com ação de tentar de novo | Lista com editar (envolvido), excluir (só cadastrante) e sair (só premiado não cadastrante). Ação concluída: aviso de sucesso e lista atualizada |
| **Seção "Prêmios que podem ser seus"** (CA-26 a CA-31) | Indicador discreto na seção | Seção oculta | Aviso na seção, sem bloquear a página | Lista com "Reivindicar". Sucesso: aviso e o prêmio vai para "Meus prêmios". Recusa (CA-28 a CA-30): mensagem da API |
| **Formulário de prêmio** (CA-01 a CA-15, CA-19, CA-21) | Categorias e pessoas carregando: seletores desabilitados com indicador. Envio: botão desabilitado com "Salvando…" | Nenhuma pessoa encontrada na busca: oferece incluir só pelo nome | 422: erro em cada campo. 409 duplicata: "Este prêmio já está registrado." + link para o existente. 409 parcial: diálogo com os parecidos e "É outro prêmio" / "Cancelar". Falha ao carregar opções: aviso com tentar de novo | Aviso de sucesso, formulário fecha, lista atualizada |
| **Criar categoria (dentro do formulário)** (CA-36 a CA-38) | Botão desabilitado com indicador | — | 422: erro no campo do nome | A categoria nova (ou a existente equivalente) já vem selecionada |
| **Prêmios (coordenação)** (CA-46, CA-55) | Como hoje | Como hoje | Como hoje | Selo "Possível duplicata de #id" e origem do prêmio visíveis |
| **Login com retorno** (CA-54) | Como hoje | — | Como hoje | Depois de entrar, volta para "Meus prêmios" com o formulário aberto |

## Decisões de implementação

Ficam aqui só as decisões de contrato e de forma. O "como" fica nos tickets e em `docs/plano-premios.md`.

- **Duplicata**: chave calculada com índice único, conforme `docs/adr/0001-chave-de-duplicata-de-premios.md`. A verificação de duplicata é um módulo único, usado pelo cadastro, pela edição, pela importação, pela reivindicação, pela saída do prêmio, pela exclusão de usuário e pelos importadores futuros.
- **Dados novos no prêmio**: nome do prêmio (opcional no armazenamento, obrigatório na entrada para quem não é admin), origem (`manual`, `spreadsheet`, `lattes`, `social_media`), referência na origem (opcional), chave de duplicata e marca de possível duplicata. A carga inicial da origem dos prêmios existentes vai na migration, sem seeder.
- **Contrato do cadastro e da edição**: os premiados são enviados com a conta (quando vinculados) ou com nome e tipo (quando não). Há também um indicador de confirmação da duplicata parcial.
- **Contrato do 409**: tanto a duplicata quanto a parcial usam o formato de erro da API (`errors[].description`, campo dos premiados). A duplicata traz o id do prêmio existente; a parcial traz a lista de parecidos. O front distingue as duas para mostrar mensagem ou diálogo.
- **Endpoints novos**, no portal, para usuário aprovado e em kebab-case: pessoas para escolher premiados, criar categoria, prêmios reivindicáveis, reivindicar premiado, sair do prêmio.
- **Endpoints alterados**: "Meus prêmios" lista por envolvido; editar vale para envolvido; excluir só para o cadastrante. Toda exclusão do módulo responde 204: prêmio no portal, prêmio na coordenação, categoria e sair do prêmio. A listagem da coordenação inclui origem e marca. A listagem pública inclui o nome do prêmio.
- **Autorização por registro**: checagem explícita que responde 403 no formato da API (sem policy).
- **Front** (revisto em 2026-12-25): o cadastro tem página própria (`/portal/awards/new`); "Meus prêmios" continua com os prêmios próprios e ganha os filtros da página pública. Os filtros ficam na URL. "Todos os Prêmios" (`/portal/awards/all`) mostra no portal os prêmios confirmados de todas as pessoas, com a mesma lista e os mesmos filtros da página pública. Editar e revisar continuam numa janela em "Meus prêmios". A listagem pública continua devolvendo a lista completa, e os filtros rodam no navegador. A mutation de salvar prêmio trata os próprios erros, sem o aviso genérico duplicado.
- As decisões de padrão (D1 a D12) estão em `docs/padroes.md`, nas notas "Decidido para Prêmios".

## Decisões de teste

- **Junção de teste: a API HTTP.** Não há outra. Todo CA de backend é provado por testes Feature que chamam os endpoints como um cliente faz (usuário autenticado ou visitante, requisição JSON, verificação de status, corpo e estado visível por outra chamada). O teste nunca consulta classes internas.
- **Bom teste:** verifica comportamento externo (status, corpo da resposta, o que outro usuário passa a ver) e não detalhes de implementação, como o formato da chave ou o nome de métodos. Cada teste cita no nome ou num comentário o CA que prova (ex.: `test_ca08_...`), para o gate de rastreabilidade.
- **Banco**: `RefreshDatabase` com factories, conforme a definição de pronto do projeto.
- **Concorrência (CA-13)**: provada na API, simulando a corrida ao fazer a verificação prévia não encontrar o concorrente, e conferindo que o segundo cadastro recebe 409 e que só um prêmio existe. O teste prova o comportamento observável, não o mecanismo.
- **Referências no código**: os testes Feature atuais de prêmios (CRUD, anexo e importação, na pasta de testes da coordenação) e o teste das listagens públicas, que já prova que dados privados não vazam e que a rota pública é só leitura.
- **Front**: `npm run build` (tipos) e `npm run lint`. Os estados das telas e os filtros (CA-49 a CA-54) são conferidos manualmente com o app rodando. Testes Cypress são opcionais, já que o projeto tem a estrutura, mas o CI não exige.

## Fora do escopo

- Coleta automática de prêmios nas redes sociais do PGCOMP e nos currículos Lattes. Só o modelo fica pronto (origem, referência na origem, verificação de duplicata reutilizável).
- *Nome oculto* (esconder o próprio nome na listagem pública).
- Aviso por e-mail ou notificação a quem é incluído num prêmio, reivindica um prêmio ou sai dele.
- Vínculo automático de contas novas a premiados existentes, que foi substituído pela reivindicação.
- Correspondência aproximada de nomes na reivindicação (ex.: "Ana S. Souza" e "Ana Souza"). Nesses casos, a correção é feita por um envolvido na edição.
- Tela da coordenação para unir duplicatas automaticamente. A coordenação resolve editando ou excluindo.
- Campo de data exata do prêmio. O "intervalo de data" é um intervalo de anos.
- Paginação e filtragem no servidor da listagem pública.
- Aprovação de categorias criadas por usuários.
- Mudanças no dashboard de prêmios da coordenação além do selo e da origem.

## Notas

Pontos definidos nesta spec que a entrevista não decidiu de forma explícita (validar):
- **CA-24 e CA-25**: o cadastrante que tenta sair recebe 422, e quem não é premiado vinculado recebe 403.
- **Premiado repetido** na mesma lista resulta em 422.
- **Premiado que não pertence ao prêmio** na reivindicação resulta em 404.
- **CA-50**: o filtro de pessoa também agrupa os técnicos administrativos. A entrevista citou só Docentes e Discentes, mas a base tem premiados do tipo técnico, vindos da importação.

Pendências de ferramenta:
- O comando pediu `{{dir_feature}}/descoberta.md`, mas os placeholders vieram sem preencher e esse arquivo não existe no repositório. Usei `docs/plano-premios.md` como registro da descoberta.
- Fora desta spec: o CLAUDE.md diz que o front roda na porta 5000, mas a configuração do Cypress aponta para 5173.
