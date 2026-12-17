# Duplicata de prêmio barrada por índice único sobre uma chave calculada

Um prêmio é único: duas pessoas que cadastram o mesmo prêmio não podem gerar dois registros. Uma verificação só na aplicação deixa passar dois cadastros simultâneos, e o conjunto de premiados não cabe num índice composto. Por isso, `awards.duplicate_key` guarda o hash de categoria + ano + nome do prêmio normalizado + identidades dos premiados ordenadas, e a coluna tem um índice único. A identidade de um premiado é o usuário quando ele é vinculado, e tipo + nome normalizado quando não é. A aplicação consulta a chave antes de gravar, para dar uma mensagem clara. O índice cobre a corrida: a violação de chave duplicada é capturada e devolvida como o mesmo 409 "Este prêmio já está registrado".

## Opções consideradas

- **Travar a linha da categoria (`lockForUpdate`) e verificar na aplicação.** Seria o caso mais simples e não exigiria migration de dados. Foi rejeitado porque a garantia dependeria de todo caminho de escrita lembrar de travar, inclusive os importadores futuros (Lattes, redes sociais). O índice garante mesmo quando um caminho esquece.
- **Índice composto sem hash.** Não funciona, porque os premiados ficam em outra tabela e são um conjunto de tamanho variável.

## Consequências

- **Prêmios sem nome têm chave `NULL`.** É o caso de todos os anteriores a esta decisão. O MySQL aceita vários `NULL` num índice único, então duplicatas já existentes na base não quebram a migration. Isso bate com o glossário: sem nome do prêmio não existe duplicata exata, só *duplicata parcial*, que é confirmada pelo usuário e verificada sem usar a chave.
- **A chave é um dado derivado e precisa ser recalculada.** Isso acontece em toda gravação do prêmio (criar, editar, sair do prêmio) e também quando muda a identidade de um premiado sem que o prêmio seja editado: quando um usuário vinculado é excluído e o premiado passa a ser identificado pelo nome, ou quando um premiado sem vínculo é ligado a um usuário. Um caminho de escrita que altere premiados sem recalcular a chave reabre a possibilidade de duplicatas.
- **Duas chaves podem coincidir depois de um recálculo** (dois prêmios que só diferiam pela identidade que mudou). O recálculo trata esse caso explicitamente, sem deixar o erro do índice estourar.
- **O concedente entra na chave, pelo id, só quando informado** (acréscimo de 2026-12-15, quando ele virou um campo separado do nome). O mesmo nome dado por dois concedentes são dois prêmios. As chaves dos prêmios sem concedente continuam válidas, e renomear um concedente não muda chave nenhuma. A forma de concessão fica fora da chave, porque duas pessoas podem classificá-la de modo diferente. Se só um dos registros tem concedente, há duplicata parcial, não exata.
