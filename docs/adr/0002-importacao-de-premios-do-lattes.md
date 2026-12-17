# Prêmios do Lattes entram só por acréscimo e são casados por ano + nome do prêmio

**Status:** accepted (2026-12-13)

O Currículo Lattes informa, para cada prêmio, só o nome, a entidade promotora e o ano. Não informa categoria, abrangência nem coautores, e cada currículo traz o prêmio apenas com o próprio dono. Por isso, a importação de prêmios do Lattes não usa a chave de duplicata (ADR 0001). Ela casa cada item com os prêmios já registrados por **ano + nome do prêmio normalizado**. Quando casa, o dono do currículo é vinculado ao premiado não vinculado com o mesmo nome dele, se houver, ou acrescentado como premiado. Quando não casa, o item vira um *prêmio a revisar*, que um envolvido completa e confirma, ou descarta. A importação é **só de acréscimo**: reenviar o XML nunca apaga nem altera prêmios já registrados, e um item descartado não volta, porque o sistema guarda a referência dele no Lattes.

## Opções consideradas

- **Apagar e recriar a cada upload, como produções e projetos.** Rejeitado. Um prêmio é compartilhado por vários envolvidos, e o currículo de uma pessoa não pode apagar nem sobrescrever o prêmio de outra, nem desfazer a revisão já feita.
- **Usar a chave de duplicata da ADR 0001.** Não funciona. Sem categoria e com um premiado só por currículo, o mesmo prêmio no Lattes do discente e no do orientador geraria dois registros.
- **Publicar direto, adivinhando a categoria pelo nome.** Rejeitado. Uma categoria errada iria para a página pública e para a avaliação quadrienal sem ninguém conferir.

## Consequências

- Nomes muito genéricos no Lattes (ex.: "Best Paper") no mesmo ano podem casar com o prêmio errado. A tela de revisão mitiga parte disso: oferece "É este prêmio?" com os prêmios do mesmo ano do orientador ou dos orientandos. O vínculo automático acontece **só** com o dono do currículo, nunca com terceiros.
- O Lattes traz o evento dentro do nome. Desde 2026-12-15, com o concedente em campo separado, um prêmio com concedente casa por ano + nome + concedente, sem contar pontuação nem o ano no texto. Só o nome basta se o prêmio ainda está a revisar ou se a entidade promotora é o próprio concedente.
- O vínculo automático é uma exceção à regra de que criar conta nunca vincula premiados. Aqui a evidência é o próprio currículo da pessoa, e não a coincidência de nomes.
