# Spec: prêmios do Lattes, prêmio a revisar, origem na importação e retorno ao formulário

> **Status:** pronta para implementação (gerada em 2026-12-13). **Fontes:** a sessão de entrevista de 2026-12-13 (três etapas), o código no commit `c1125af1`, o glossário em `GLOSSARY.md`, as regras atuais em `docs/regras-de-negocio.md` e as ADRs `docs/adr/0001-chave-de-duplicata-de-premios.md` e `docs/adr/0002-importacao-de-premios-do-lattes.md`.
>
> Esta spec **continua** a `docs/spec-premios.md` (RF-01 a RF-12, CA-01 a CA-55), que segue valendo. Os IDs **RF-xx** e **CA-xx** são estáveis e únicos entre as duas specs. Tickets, testes e o gate de rastreabilidade os referenciam por busca textual. **Não renumere:** um critério removido vira "CA-xx — removido", e um critério novo recebe o próximo número livre.
>
> Termos em itálico seguem o `GLOSSARY.md`: *prêmio*, *nome do prêmio*, *categoria de prêmio*, *premiado* (vinculado ou não vinculado), *cadastrante*, *envolvido*, *duplicata*, *duplicata parcial*, *reivindicar prêmio*, *sair do prêmio*, *prêmio a revisar*, *descartar prêmio*, *origem do prêmio*, *técnico administrativo*.

## Problema

A cada quatro anos, os docentes do PGCOMP são avaliados também pelos prêmios recebidos. O cadastro manual de prêmios já existe, sem duplicatas e compartilhado entre os premiados. Ainda assim:

- Os prêmios que docentes e discentes já registraram no **Currículo Lattes** precisam ser digitados de novo no portal, e muitos nunca chegam lá.
- Quando o mesmo prêmio está no Lattes do discente e no do orientador, cada currículo traz só o próprio dono. Uma carga ingênua criaria dois registros do mesmo prêmio.
- O Lattes não informa categoria, abrangência nem coautores. Publicar direto exporia dados incompletos na página pública e na avaliação.
- Os prêmios divulgados nas **redes sociais** do PGCOMP serão reunidos à mão numa planilha, mas a importação em lote grava tudo como "planilha" e não guarda o link do post.
- Quem chega pela página pública sem conta e vai para o cadastro perde o caminho de volta ao formulário de prêmio.

## Solução

- Cada envio do XML do Lattes (e uma carga inicial a partir dos XMLs já guardados) traz os prêmios do currículo. Um item que **casa por ano + nome do prêmio** com um prêmio já registrado só vincula ou acrescenta o dono do currículo nesse prêmio. Um item que não casa vira um **prêmio a revisar**, conforme `docs/adr/0002-importacao-de-premios-do-lattes.md`.
- O *prêmio a revisar* fica fora da página pública e dos indicadores até um *envolvido* ou a coordenação completar categoria e abrangência e **confirmá-lo**, ou **descartá-lo**. Na revisão, "É este prêmio?" mostra os prêmios do mesmo ano do orientador ou dos orientandos, para a pessoa entrar no registro que já existe.
- A importação do Lattes **só acrescenta**: nunca apaga nem altera prêmios, e o que foi descartado não volta.
- Um contador em "Meus prêmios" e na barra lateral avisa quem tem prêmios a revisar ou foi incluído num prêmio pela importação. Não há e-mail.
- A importação em lote aceita **origem** (planilha ou redes sociais) e **link do post**.
- O destino ("voltar ao formulário de prêmio") sobrevive ao cadastro de conta, inclusive pelo link de confirmação enviado ao discente.
- *Técnico administrativo* continua aceito pelo sistema, mas a interface não oferece essa opção ao indicar premiados (já implementado em 2026-12-13).

## Histórias de usuário

**Lattes**
1. Como docente, quero que os prêmios do meu Lattes entrem no portal quando eu envio o XML, para não digitá-los de novo.
2. Como discente, quero o mesmo para os prêmios do meu Lattes.
3. Como discente, quero que um prêmio que já está no portal, cadastrado pelo meu orientador com o meu nome, passe a ficar vinculado à minha conta quando eu enviar o Lattes, para não precisar reivindicá-lo.
4. Como docente, quero ser incluído no prêmio que meu orientando já cadastrou quando o mesmo prêmio estiver no meu Lattes, para que exista um registro só.
5. Como usuário, quero que reenviar o Lattes não duplique, não apague e não altere meus prêmios, para poder atualizar o currículo sem medo.
6. Como usuário, quero que um prêmio que descartei não volte na próxima importação.
7. Como coordenação, quero rodar uma carga inicial com os XMLs que já temos, para trazer os prêmios de quem já enviou o currículo.
8. Como coordenação, quero que essa carga possa ser repetida sem criar nada em dobro.
9. Como coordenação, quero que, ao enviar o Lattes em nome de um docente, os prêmios dele entrem como se ele mesmo tivesse enviado.

**Revisão**
10. Como usuário, quero ver separados os prêmios que vieram do Lattes e ainda precisam de revisão, com o que falta preencher.
11. Como usuário, quero completar categoria, abrangência, descrição e coautores de um prêmio a revisar e confirmá-lo, para que ele apareça na página pública.
12. Como usuário, quero descartar um prêmio a revisar que não é um prêmio de verdade (ex.: um título acadêmico), para que ele não volte.
13. Como usuário, quero ver se o prêmio a revisar é o mesmo que meu orientador ou orientando já cadastrou e entrar nele com um clique, em vez de criar outro.
14. Como premiado incluído pelo Lattes de outra pessoa, quero poder sair de um prêmio que não é meu.
15. Como usuário, quero que a confirmação me avise de duplicata e de prêmio parecido, como no cadastro manual.
16. Como usuário, quero um contador que me avise de prêmios a revisar e de prêmios em que fui incluído pela importação.
17. Como coordenação, quero ver, filtrar, confirmar e descartar os prêmios a revisar de qualquer pessoa, para destravar quem não revisa.
18. Como coordenação, quero que prêmios a revisar não entrem no dashboard de prêmios, para os números da avaliação refletirem só prêmios confirmados.
19. Como visitante, quero ver na página pública só prêmios confirmados.

**Importação em lote**
20. Como quem monta a planilha das redes sociais, quero informar a origem "redes sociais" e o link do post em cada linha, para saber depois de onde veio cada prêmio.
21. Como coordenação, quero ver a origem e o link do post na lista de prêmios.

**Retorno ao formulário**
22. Como visitante sem conta, quero clicar em "Cadastrar prêmio", criar minha conta e cair no formulário de prêmio já aberto.
23. Como discente que já está na base do SIGAA, quero que o link de confirmação do e-mail me leve ao formulário de prêmio depois de criar a senha.
24. Como docente recém-cadastrado, quero ser levado à tela de aguardando aprovação, já que ainda não posso cadastrar prêmios.

**Técnico administrativo**
25. Como coordenação, quero que a opção de técnico administrativo fique visível, mas desabilitada, para poder liberá-la no futuro sem mudar o sistema.
26. Como envolvido num prêmio antigo que tem um técnico premiado, quero editar o prêmio sem perder esse premiado.

## Requisitos e critérios de aceite

Status HTTP e mensagens seguem o formato de erro da API (422 com erro por campo; 403/409 com `errors[].description`). "Usuário aprovado" é um docente ou administrador aprovado, ou qualquer discente. "Nome normalizado" ignora maiúsculas, acentos e espaços extras. Um **item do Lattes** é identificado pelo currículo (número identificador do Lattes), pelo ano e pelo nome do prêmio normalizado.

### RF-13: Importar prêmios no envio do Lattes (CA-56 a CA-67)

- **CA-56**: Ao enviar um XML válido, pelo próprio usuário ou pela coordenação em nome dele, cada item de prêmio que não casa com nenhum prêmio registrado vira um *prêmio a revisar*, com:
  - nome do prêmio do Lattes (ou o nome em inglês, se o nome em português estiver vazio);
  - ano;
  - descrição "Concedido por {entidade promotora}.";
  - sem categoria e sem abrangência;
  - *origem* "Currículo Lattes";
  - o dono do currículo como *cadastrante* e único *premiado vinculado*.
  
  O envio responde 201, como hoje, e traz também um resumo dos prêmios: criados a revisar, vinculados, acrescentados, já existentes e ignorados.
- **CA-57**: Se o item casa (ano + nome normalizado) com **exatamente um** prêmio, confirmado ou a revisar, que tem um *premiado não vinculado* com o nome normalizado igual ao do dono do currículo, esse premiado passa a ser vinculado à conta do dono, como numa reivindicação, independentemente do tipo. O prêmio mantém o estado e os outros dados.
- **CA-58**: Se o item casa com exatamente um prêmio em que o dono não aparece, o dono é **acrescentado** como premiado vinculado, com o tipo da conta dele. O prêmio mantém o estado e os outros dados. Se a mudança deixar o prêmio idêntico a outro, vale a marca de possível duplicata (CA-31, CA-34).
- **CA-59**: Se o dono já é premiado vinculado no prêmio que casa, nada muda, e o item conta como "já existente".
- **CA-60**: Se o item casa com **mais de um** prêmio, nenhum deles é alterado. O item vira um prêmio a revisar, e os prêmios que casaram aparecem como candidatos em "É este prêmio?" (CA-83).
- **CA-61**: Um item sem nome (em português e em inglês) ou com ano ausente ou fora do intervalo de 1900 até o ano atual é ignorado e conta como "ignorado". Os outros itens são importados. Um item sem entidade promotora recebe a descrição "Prêmio registrado no Currículo Lattes.".
- **CA-62**: Reenviar o mesmo XML não cria, não altera nem apaga nenhum prêmio. Todos os itens contam como "já existentes". Um prêmio removido do Lattes e reenviado continua no portal.
- **CA-63**: Um item cujo prêmio foi **descartado** (CA-79), ou do qual o dono **saiu** (CA-82), não volta em envios seguintes. Conta como "já existente".
- **CA-64**: Reenviar o Lattes continua substituindo produções e projetos como hoje, mas **nenhum prêmio é apagado**, nem os cadastrados manualmente, por planilha ou de outra origem.
- **CA-65**: Um discente com a função de envio de XML desligada recebe 403 no envio, como hoje, e nenhum prêmio é importado.
- **CA-66**: Um arquivo que não dá para ler (tipo errado, XML malformado, ZIP vazio ou com mais de um arquivo) é recusado com 422 no campo do arquivo e a mensagem "Não foi possível ler o currículo…", e nenhum prêmio é importado. Uma falha interna durante o envio responde 500 com uma mensagem para tentar de novo, sem o erro técnico, que só vai para o log, e nada é alterado. No envio pela página de produções, se só a importação dos prêmios falhar, produções e projetos ficam salvos e o envio responde 201 com `awards_error` (aviso para reenviar mais tarde) no lugar do resumo.
- **CA-67**: Dois itens do mesmo XML com o mesmo ano e o mesmo nome normalizado geram no máximo um prêmio, e o dono aparece nele uma vez.

### RF-14: Visibilidade do prêmio a revisar (CA-68 a CA-72)

- **CA-68**: "Meus prêmios" mostra os prêmios a revisar em que o usuário é envolvido numa seção própria, separada dos confirmados, com o selo "A revisar" e o que falta (categoria, abrangência).
- **CA-69**: A listagem pública **nunca** mostra prêmios a revisar.
- **CA-70**: Prêmios a revisar não entram no dashboard de prêmios da coordenação nem em nenhum outro indicador.
- **CA-71**: Na lista da coordenação, os prêmios a revisar aparecem com o selo "A revisar" e a origem "Currículo Lattes". Um filtro mostra só eles, ou só os confirmados.
- **CA-72**: Um contador em "Meus prêmios" e na barra lateral mostra quantos prêmios a revisar o usuário tem, mais quantos prêmios confirmados ganharam o usuário pela importação (CA-57, CA-58) sem que ele tenha dado ciência. O usuário dá ciência por prêmio ("Entendi") e o contador diminui. Sem pendências, o contador não aparece.

### RF-15: Confirmar prêmio a revisar (CA-73 a CA-78)

- **CA-73**: Um envolvido ou a coordenação confirma o prêmio a revisar enviando os dados completos, como numa edição: nome, categoria, ano, abrangência, descrição, URL, anexo e premiados. A resposta é 200, e o prêmio passa a ser confirmado: aparece na página pública, no dashboard e em "Meus prêmios" de todos os envolvidos.
- **CA-74**: Confirmar sem categoria ou sem abrangência resulta em 422 no campo, e o prêmio continua a revisar.
- **CA-75**: A confirmação segue o RF-02: a *duplicata* recebe 409 com o id do prêmio existente e nada muda; a *duplicata parcial* recebe 409 com os parecidos e é aceita quando reenviada com confirmação.
- **CA-76**: Quem confirma sem ser admin precisa continuar entre os premiados vinculados (CA-19) e pode incluir outros premiados, vinculados ou não.
- **CA-77**: Quem não é envolvido nem admin e tenta confirmar recebe 403, e nada muda.
- **CA-78**: Um prêmio confirmado nunca volta a ficar a revisar, nem por um envio novo do Lattes.

### RF-16: Descartar prêmio a revisar e sair dele (CA-79 a CA-82)

- **CA-79**: O *cadastrante* ou a coordenação descarta um prêmio a revisar com resposta **204**. O prêmio some para todos, e os itens do Lattes de todos os premiados que entraram nele pela importação passam a contar como descartados (CA-63).
- **CA-80**: Um premiado vinculado que não é o cadastrante recebe 403 ao tentar descartar e deve usar "Sair do prêmio". Quem não é envolvido também recebe 403.
- **CA-81**: Descartar um prêmio **confirmado** resulta em 422, com a orientação de usar a exclusão, e nada muda.
- **CA-82**: Um premiado acrescentado ou vinculado pela importação, que não é o cadastrante, sai do prêmio (confirmado ou a revisar) como no RF-04 (CA-23 a CA-25). Além disso, o item do Lattes dele passa a contar como recusado e não o recoloca no prêmio em envios seguintes (CA-63).

### RF-17: "É este prêmio?" (CA-83 a CA-88)

- **CA-83**: Para um prêmio a revisar, um envolvido obtém a lista de candidatos: os prêmios (confirmados ou a revisar, exceto o próprio) do **mesmo ano** em que o orientador, o coorientador, os orientandos ou os coorientandos do usuário são premiados vinculados, mais os candidatos do CA-60. Cada candidato traz id, nome do prêmio, ano, categoria (quando houver) e premiados (nome e tipo). Sem candidatos, a lista vem vazia.
- **CA-84**: Ao escolher "É este, me incluir" num candidato, o usuário passa a ser premiado vinculado do candidato. Se o candidato tiver um premiado não vinculado com o nome normalizado dele, esse premiado é vinculado; senão, o usuário é acrescentado. O usuário sai do prêmio a revisar. Se o prêmio a revisar ficar sem premiado vinculado, ele é removido. O item do Lattes do usuário passa a apontar para o candidato, então um envio seguinte conta como "já existente". A resposta é 200, com o candidato atualizado.
- **CA-85**: Se o usuário já é premiado vinculado no candidato, a resposta é 422 e nada muda.
- **CA-86**: Escolher um prêmio que não está na lista de candidatos resulta em 422, e nada muda.
- **CA-87**: Se a inclusão deixar o candidato idêntico a outro prêmio, ela é aceita e o mais novo recebe a marca de possível duplicata (CA-31).
- **CA-88**: Quem não é envolvido no prêmio a revisar recebe 403 ao pedir candidatos ou ao escolher um.

### RF-18: Carga inicial dos XMLs guardados (CA-89 a CA-92)

- **CA-89**: Um comando de manutenção processa o XML guardado de cada usuário (docente ou discente) com as regras do RF-13. O cadastrante é sempre o dono do currículo. O comando termina com um resumo por usuário e um resumo geral, nas mesmas categorias do CA-56.
- **CA-90**: Rodar o comando de novo não cria, não altera nem apaga nenhum prêmio (CA-62, CA-63).
- **CA-91**: Um usuário com arquivo ausente ou inválido é listado no resumo com o motivo, e os demais são processados. O comando termina com sucesso.
- **CA-92**: O comando processa também os XMLs de discentes, mesmo com a função de envio de XML por discentes desligada.

### RF-19: Origem e link do post na importação em lote (CA-93 a CA-96)

> Em 2026-12-20 a importação em lote foi removida: prêmios entram só pelo formulário ou pelo envio do Lattes. CA-94 e CA-95 deixaram de valer. CA-93 e CA-96 continuam valendo para os prêmios antigos com origem "Redes sociais".

- **CA-93**: Uma linha com origem "redes sociais" e link do post gera um prêmio com *origem* "Redes sociais", e o link fica guardado como referência na origem. A lista da coordenação mostra os dois.
- **CA-94**: Uma linha sem origem é importada com origem "Planilha", como hoje.
- **CA-95**: Uma linha com origem diferente de "planilha" ou "redes sociais", ou com link que não é uma URL válida, resulta em 422 com o erro no campo da linha, e nada do lote é importado (como os outros erros de validação da importação).
- **CA-96**: A listagem pública continua sem expor origem, link do post nem referência na origem (CA-48).

### RF-20: Retorno ao formulário depois do cadastro de conta (CA-97 a CA-101)

- **CA-97**: Na tela de login aberta com um destino (ex.: vindo de "Cadastrar prêmio"), o link "Cadastre-se" leva à tela de cadastro **com o mesmo destino**.
- **CA-98**: Um discente novo que cria a conta com um destino cai nesse destino (o formulário de prêmio já aberto) logo após o cadastro.
- **CA-99**: Um discente que já está na base e pede o cadastro com um destino recebe no e-mail um link que preserva o destino. Ao confirmar o cadastro por esse link, cai no destino.
- **CA-100**: Um docente que cria a conta com um destino é levado à tela de aguardando aprovação, como hoje.
- **CA-101**: Um destino que não seja um caminho interno do portal (não começa com "/", ou começa com "//") é ignorado em todos os passos, e o usuário cai na página padrão.

### RF-21: Técnico administrativo desabilitado na interface (CA-102 a CA-105) — implementado em 2026-12-13

- **CA-102**: No formulário de prêmio, a opção "Técnico Administrativo (indisponível)" aparece entre os tipos de premiado, mas não pode ser escolhida.
- **CA-103**: Um prêmio que já tem um técnico premiado abre no formulário com esse tipo e é salvo sem perdê-lo.
- **CA-104** (sem efeito desde a remoção da importação em lote, em 2026-12-20): A importação em lote pela interface recusa um premiado com tipo técnico, com a mensagem que lista os tipos aceitos.
- **CA-105**: A API continua aceitando técnico administrativo como tipo de premiado no cadastro e na edição.

### RF-22: Cadastro manual depois da importação (CA-106 a CA-110) — acrescentado em 2026-12-22

- **CA-106**: Cadastrar à mão um prêmio com o mesmo ano, o mesmo nome normalizado e o mesmo concedente (ou nenhum nos dois) de um *prêmio a revisar* em que o usuário é envolvido, com um premiado em comum, resulta em 409 com o id do prêmio a revisar e a indicação de que ele está a revisar. Nada é criado, e não há como confirmar.
- **CA-107**: Se o nome é o mesmo, mas o concedente difere ou falta em um dos dois, ou se o nome do Lattes já traz o concedente, o prêmio a revisar entra na lista de parecidos (409), junto com os da mesma categoria. Reenviado com confirmação, o cadastro é aceito.
- **CA-108**: Quem não é envolvido no prêmio a revisar recebe o mesmo aviso de parecido e pode confirmar.
- **CA-109**: Outro nome, outro ano, nenhum premiado em comum ou prêmio descartado não impedem o cadastro. Um prêmio cadastrado à mão e depois encontrado no Lattes continua um só (CA-59).
- **CA-110** (interface, 2026-12-25): Os avisos de CA-106 e CA-107 levam à revisão do prêmio que já existe, quando o usuário pode revisá-lo. O que foi digitado prevalece, os campos em branco vêm do prêmio do Lattes e os premiados dos dois são somados. A revisão abre na própria página de cadastro.

## Casos de borda do backend por operação

| Operação | Caso de borda | CA |
|---|---|---|
| Enviar Lattes (usuário ou coordenação) | Item sem casamento | CA-56 |
| | Casamento com prêmio em que o dono aparece só pelo nome (tipo diferente incluso) | CA-57 |
| | Casamento com prêmio em que o dono não aparece | CA-58 |
| | Acréscimo que deixa o prêmio idêntico a outro | CA-58 |
| | Dono já vinculado no prêmio que casa | CA-59 |
| | Casamento com mais de um prêmio | CA-60 |
| | Casamento com prêmio a revisar criado pelo Lattes de outra pessoa | CA-57, CA-58 |
| | Item sem nome, sem ano ou com ano fora do intervalo | CA-61 |
| | Item sem entidade promotora | CA-61 |
| | Mesmo XML reenviado | CA-62 |
| | Prêmio removido do Lattes e XML reenviado | CA-62 |
| | Item de prêmio descartado ou de prêmio do qual o dono saiu | CA-63 |
| | Reenvio com prêmios manuais e de planilha existentes | CA-64 |
| | Discente com envio desligado | CA-65 |
| | Arquivo inválido | CA-66 |
| | Itens repetidos no mesmo XML | CA-67 |
| | Envio pela coordenação em nome do usuário: cadastrante é o dono | CA-56 |
| Listar "Meus prêmios" | Prêmios a revisar separados, com o que falta | CA-68 |
| Listagem pública | Prêmio a revisar nunca aparece | CA-69 |
| Dashboard de prêmios | Prêmio a revisar não conta | CA-70 |
| Lista da coordenação | Selo, origem e filtro por estado | CA-71 |
| Contador | Prêmios a revisar mais inclusões sem ciência; ciência por prêmio | CA-72 |
| Confirmar | Dados completos | CA-73 |
| | Sem categoria ou abrangência | CA-74 |
| | Duplicata / duplicata parcial com e sem confirmação | CA-75 |
| | Quem confirma se retira dos premiados (não admin) | CA-76 |
| | Não envolvido | CA-77 |
| | Prêmio confirmado e reenvio do Lattes | CA-78 |
| Cadastrar à mão | Já importado do Lattes, a revisar, do próprio usuário | CA-106 |
| | Mesmo nome com concedente diferente ou ausente | CA-107 |
| | A revisar de outra pessoa | CA-108 |
| | Outro prêmio, ou descartado | CA-109 |
| Descartar | Cadastrante / coordenação | CA-79 |
| | Premiado não cadastrante / não envolvido | CA-80 |
| | Prêmio confirmado | CA-81 |
| Sair do prêmio | Premiado que entrou pela importação; o item não volta | CA-82 |
| Candidatos ("É este prêmio?") | Mesmo ano, com orientador, coorientador ou orientandos premiados | CA-83 |
| | Candidatos do casamento ambíguo | CA-60, CA-83 |
| | Sem candidatos: lista vazia | CA-83 |
| | Não envolvido | CA-88 |
| Escolher "É este" | Vincula o premiado de mesmo nome ou acrescenta | CA-84 |
| | Prêmio a revisar fica sem premiado vinculado e é removido | CA-84 |
| | Usuário já vinculado no candidato | CA-85 |
| | Prêmio fora da lista de candidatos | CA-86 |
| | Inclusão que gera coincidência | CA-87 |
| | Não envolvido | CA-88 |
| Carga inicial (comando) | Processa todos os XMLs guardados | CA-89 |
| | Segunda execução | CA-90 |
| | Arquivo ausente ou inválido | CA-91 |
| | XML de discente com envio desligado | CA-92 |
| Importar lote | Origem "redes sociais" com link | CA-93 |
| | Sem origem | CA-94 |
| | Origem inválida ou link inválido | CA-95 |
| | Listagem pública sem origem nem link | CA-96 |
| Cadastro de conta (discente novo, discente do SIGAA, docente) | Destino preservado / aguardando aprovação / destino externo ignorado | CA-97 a CA-101 |
| Cadastro, edição e importação pela API | Técnico administrativo aceito | CA-105 |

## Telas e estados

| Tela | Carregando | Vazio | Erro | Sucesso |
|---|---|---|---|---|
| **Envio do Lattes** (portal e coordenação) | Botão em andamento, sem permitir novo envio | — | Mensagem do erro do envio (CA-65, CA-66); aviso quando só os prêmios falham | Mensagem atual mais o resumo dos prêmios (criados a revisar, vinculados, acrescentados, já existentes, ignorados), com link para "Meus prêmios" quando houver algo a revisar |
| **Meus prêmios — seção "A revisar"** | Esqueleto da lista | Seção oculta quando não há prêmio a revisar | Mensagem de falha ao carregar, com "Tentar de novo" | Cada prêmio com o selo "A revisar", o que falta e as ações "Revisar", "Descartar" (só cadastrante) e "Sair do prêmio" (só não cadastrante) |
| **Meus prêmios — aviso de inclusão** | Junto com a lista | Sem aviso quando não há inclusão sem ciência | Igual à lista | Prêmio confirmado com o aviso "Você foi incluído a partir do seu Lattes" e a ação "Entendi" |
| **Revisar prêmio** (formulário de prêmio no modo revisão) | Formulário bloqueado enquanto carrega categorias e pessoas | — | Erros por campo (CA-74, CA-76); diálogo de duplicata ou de prêmio parecido (CA-75) | Prêmio confirmado, sai da seção "A revisar" e o contador diminui |
| **"É este prêmio?"** (painel dentro da revisão) | Esqueleto da lista de candidatos | "Nenhum prêmio parecido do seu orientador ou orientandos neste ano." | Mensagem do erro (CA-85, CA-86) | O usuário passa a aparecer no prêmio escolhido; o prêmio a revisar sai da lista (CA-84) |
| **Contador** (barra lateral e título de "Meus prêmios") | Sem número até carregar | Contador oculto | Contador oculto, sem bloquear a navegação | Número de pendências (CA-72) |
| **Prêmios da coordenação** | Esqueleto da tabela | "Nenhum prêmio a revisar." com o filtro ativo | Mensagem de falha ao carregar | Selo "A revisar", origem, link do post (quando houver) e as ações confirmar e descartar |
| **Importação em lote** | Botão em andamento | — | Erros por linha, incluindo origem e link (CA-95) | Resumo atual da importação |
| **Cadastro de conta** (docente, discente novo, discente do SIGAA) e **confirmação do discente** | Botão em andamento | — | Erros atuais do cadastro | Discente cai no destino (CA-98, CA-99); docente vai para aguardando aprovação (CA-100) |
| **Formulário de prêmio — tipo do premiado** | — | — | — | "Técnico Administrativo (indisponível)" visível e não selecionável (CA-102, CA-103) |

## Decisões de implementação

- **Estado do prêmio**: o prêmio ganha um estado, *confirmado* ou *a revisar*. Os prêmios existentes ficam todos confirmados. Categoria e abrangência podem ficar vazias **só** em prêmios a revisar. Listagem pública, dashboard e indicadores consideram apenas confirmados.
- **Duplicatas**: o prêmio a revisar não tem categoria, então não tem chave nem entra na checagem de duplicata parcial (`docs/adr/0001-chave-de-duplicata-de-premios.md`). A checagem acontece na confirmação, com o mesmo verificador e o mesmo contrato de 409 do cadastro.
- **Casamento do Lattes**: por ano + nome normalizado, contra prêmios confirmados e a revisar, só de acréscimo, conforme `docs/adr/0002-importacao-de-premios-do-lattes.md`. Toda mudança de premiados feita pela importação recalcula a chave pelo mecanismo existente.
- **Registro dos itens do Lattes por pessoa**: o sistema guarda, para cada pessoa e item do Lattes (currículo + ano + nome normalizado), o prêmio a que ele levou e a situação: *no prêmio*, *descartado* ou *recusado*. É isso que torna reenvio e carga inicial idempotentes (CA-62, CA-63, CA-84, CA-90). A referência na origem do prêmio continua existindo, mas um prêmio pode reunir itens de vários currículos.
- **Inclusão sem ciência**: guardada por pessoa e prêmio quando a importação vincula ou acrescenta alguém num prêmio confirmado, e removida quando a pessoa dá "Entendi".
- **Leitura do Lattes**: o leitor do XML passa a extrair a seção de prêmios e títulos (nome, nome em inglês, entidade promotora, ano), ao lado de produções e projetos. Os prêmios são importados no mesmo envio, depois de produções e projetos, e por um importador reutilizado pelo envio do portal, pelo envio da coordenação e pelo comando de carga inicial.
- **Resposta do envio do Lattes**: mantém o que devolve hoje e ganha um bloco com o resumo dos prêmios.
- **Endpoints novos** (portal com usuário aprovado e equivalentes na coordenação, em kebab-case): candidatos de um prêmio a revisar; "É este" (incluir-me no candidato); descartar; dar ciência de inclusão; contador de pendências.
- **Endpoints alterados**:
  - a edição de um prêmio a revisar é a confirmação;
  - "Meus prêmios" e a lista da coordenação trazem o estado, e a da coordenação aceita filtro por estado;
  - a importação em lote aceita origem e link do post por linha.
- **Autorização**: as mesmas checagens do módulo. Confirmar e pedir candidatos valem para envolvido ou admin; descartar, para cadastrante ou admin. As respostas 403 seguem o formato da API.
- **Comando de carga inicial**: um comando Artisan sem parâmetros obrigatórios, seguro de repetir, com resumo na saída.
- **Front**:
  - O destino é repassado do login para o cadastro e para o link de confirmação do discente, com a mesma validação de caminho interno que o login já faz.
  - O formulário de prêmio ganha o modo revisão e o painel "É este prêmio?".
  - "Meus prêmios" ganha a seção "A revisar" e o aviso de inclusão.
  - A barra lateral ganha o contador.
  - A tela da coordenação ganha selo, filtro e ações.
  - O técnico desabilitado já está pronto e sai de uma única chave de configuração no front.

## Decisões de teste

- **Junções de teste**: (1) a **API HTTP**, por onde passam o envio do Lattes, a revisão, o descarte, "É este", o contador e a importação em lote; e (2) o **comando Artisan** de carga inicial. Nenhuma outra junção é criada.
- **Bom teste**: verifica comportamento externo (status, corpo da resposta, o que outro usuário ou o visitante passa a ver por outra chamada), nunca nomes de classes, formato da referência do item ou tabelas internas. Cada teste cita o CA que prova (ex.: `test_ca62_...`).
- **Fixtures**: XMLs do Lattes mínimos e válidos no schema, com seção de prêmios. Os casos (casamento, ambiguidade, item inválido, itens repetidos) são montados no próprio teste, e o mesmo XML é enviado duas vezes para provar idempotência.
- **Banco**: `RefreshDatabase` com factories.
- **Referências no código**: os testes Feature de prêmios (cadastro, duplicata, reivindicação, envolvidos, catálogo, listagem pública), o teste de importação do Lattes existente e os testes de comandos na pasta de testes de console.
- **Front**: `npm run build` e `npm run lint`. Estados das telas e o retorno após o cadastro (CA-97 a CA-104) conferidos manualmente com o app rodando.

## Fora do escopo

- Coleta automática nas redes sociais. A planilha é montada à mão e importada (RF-19).
- Busca de currículos direto no CNPq. Só entram XMLs enviados ao portal.
- Casamento aproximado de nomes de prêmio ou de pessoa além da normalização (ex.: "Best Paper Award" vs. "Best Paper – SBES 2024"). Esses casos são resolvidos na revisão, por "É este prêmio?".
- Adivinhar a categoria ou a abrangência a partir do texto do Lattes.
- Aviso por e-mail sobre prêmios a revisar ou inclusões.
- Data exata do prêmio, além do ano.
- Conceito de quadriênio, atalhos de quadriênio nos filtros e relatório por docente no quadriênio.
- Papel de "orientador do trabalho premiado" diferente de premiado.
- Reclassificação de técnicos administrativos premiados (cancelada: técnico continua aceito).
- Restringir a importação em lote à coordenação (decidido manter aberta a usuários aprovados).
- Mudar o comportamento de apagar e recriar produções e projetos no reenvio do Lattes.

## Notas

Pontos que a entrevista não decidiu de forma explícita e que esta spec definiu (validar):

- **CA-60**: casamento com mais de um prêmio não mexe em nenhum e gera prêmio a revisar com candidatos.
- **CA-61**: textos padrão da descrição ("Concedido por {entidade}." e "Prêmio registrado no Currículo Lattes.") e uso do nome em inglês como alternativa.
- **CA-72**: a ciência da inclusão é dada por prêmio, com "Entendi".
- **CA-79**: descartar marca como descartados os itens de **todos** os premiados que entraram pelo Lattes naquele prêmio.
- **CA-81**: descartar prêmio confirmado resulta em 422 (para ele vale a exclusão).
- **CA-82**: sair do prêmio marca o item do Lattes como recusado.
- **CA-84** e **CA-86**: o prêmio a revisar sem premiado vinculado é removido, e só candidatos da lista podem ser escolhidos.
- **CA-95**: um erro de origem ou de link recusa o lote inteiro, seguindo a validação atual da importação.

Pendências de ferramenta:

- O comando pediu `{{dir_feature}}/descoberta.md` e `{{nome_da_feature}}`, mas os placeholders vieram sem preencher e esse arquivo não existe. Usei a entrevista de 2026-12-13 como registro da descoberta.
- Não há rastreador de issues configurado para publicar a spec com o rótulo `ready-for-agent`. Ela ficou neste arquivo.
- A `docs/spec-premios.md` (CA-01 a CA-55), citada pelos testes e continuada aqui, está apagada da cópia de trabalho. Ela existe no commit `c1125af1`.
