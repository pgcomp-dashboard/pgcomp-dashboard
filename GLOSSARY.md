# PGCOMP Dashboard

Portal do Programa de Pós-Graduação em Ciência da Computação da UFBA. Ele registra a produção, a formação e os reconhecimentos de docentes e discentes, usados também na avaliação quadrienal do programa.

## Pessoas

**Docente**:
Professor do programa (permanente, colaborador ou visitante) com conta no portal.
_Avoid_: Professor (sozinho), orientador (quando não se trata de uma orientação)

**Discente**:
Aluno de mestrado ou doutorado do programa, identificado pela matrícula.
_Avoid_: Aluno, estudante

**Coordenação**:
Quem administra o programa no portal e pode agir em nome de qualquer pessoa.
_Avoid_: Admin (na linguagem com usuários), secretaria

**Técnico administrativo**:
Servidor técnico do programa. Pode ser premiado, embora hoje a interface não ofereça essa opção ao indicar premiados.
_Avoid_: Staff, funcionário

**Orientador / Coorientador**:
Docente vinculado a um discente para orientá-lo ou coorientá-lo.

## Prêmios

**Prêmio**:
Reconhecimento recebido por uma ou mais pessoas. É um registro único, compartilhado por todos os premiados.
_Avoid_: Premiação (como registro), título

**Nome do prêmio**:
Identifica um prêmio específico dentro da categoria, por exemplo "Best Paper". Não inclui o concedente nem o ano, que são dados próprios.
_Avoid_: Título (ambíguo com título acadêmico)

**Forma de concessão**:
Como o prêmio foi dado: evento, votação, título honorífico, edital ou concurso, outro. Só a coordenação cria formas novas.
_Avoid_: Tipo de prêmio, origem (que é a do registro)

**Concedente**:
Evento, instituição ou grupo que deu o prêmio, por exemplo "SBES" ou "UFBA". Na interface, "Concedido por". Qualquer usuário aprovado pode acrescentar.
_Avoid_: Evento (nem todo concedente é um), entidade promotora (termo do Lattes)

**Categoria de prêmio**:
Tipo de reconhecimento, por exemplo "Melhor dissertação de mestrado" ou "Best paper".
_Avoid_: Tipo de prêmio

**Premiado**:
Pessoa que recebeu o prêmio: docente, discente ou técnico administrativo. Não existe papel separado para quem orientou o trabalho premiado: o orientador que recebe junto também é premiado.
_Avoid_: Vencedor, ganhador, autor

**Premiado vinculado**:
Premiado ligado a uma conta do portal.

**Premiado não vinculado**:
Premiado indicado só pelo nome e pelo tipo, porque ainda não tem conta no portal ou o cadastrante não o encontrou na lista. Quem criar conta com o mesmo nome pode reivindicá-lo.
_Avoid_: Externo, convidado, pessoa sem cadastro

**Cadastrante**:
Quem registrou o prêmio no portal.
_Avoid_: Dono, autor

**Envolvido**:
Cadastrante ou premiado vinculado de um prêmio.
_Avoid_: Participante

**Duplicata**:
Prêmio com a mesma categoria, o mesmo ano, o mesmo nome do prêmio, o mesmo concedente e os mesmos premiados de outro já registrado. Um prêmio a revisar ainda não tem categoria nem todos os premiados: para um envolvido nele, cadastrar à mão outro com o mesmo ano, nome e concedente também é duplicata.

**Duplicata parcial**:
Prêmio com a mesma categoria e o mesmo ano de outro, com pelo menos um premiado em comum, que não é duplicata. Com um prêmio a revisar, vale o mesmo nome do prêmio no lugar da categoria.
_Avoid_: Prêmio parecido (fora da interface)

**Reivindicar prêmio**:
Um usuário assume um premiado não vinculado cujo nome é igual ao dele.

**Sair do prêmio**:
Um premiado vinculado que não é o cadastrante desfaz o próprio vínculo. O nome dele continua no prêmio.

**Prêmio a revisar**:
Prêmio trazido do Currículo Lattes que ainda não foi confirmado por um envolvido. Não aparece na página pública nem conta nos indicadores.
_Avoid_: Rascunho, pendente

**Descartar prêmio**:
Recusar um prêmio a revisar. Ele some e não volta nas próximas importações do mesmo currículo.

**Origem do prêmio**:
De onde veio o registro: cadastro manual ou Currículo Lattes. Registros antigos da importação em lote, removida em 2026-12-20, têm origem planilha ou redes sociais.
_Avoid_: Fonte
