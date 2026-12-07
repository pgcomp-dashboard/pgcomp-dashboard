# Instalação do lote revisado de bancas

O pacote privado contém as 13 tabelas da carga, as datas originais e as decisões de revisão. Use-o junto de um backup institucional correspondente. Os dados pessoais ficam fora do Git. Durante a captura e instalação, suspenda as edições de bancas. O corte de 7 de dezembro de 2026 vale para a classificação inicial deste lote.

1. Restaure o banco institucional no destino do ensaio e execute as migrações do backend com `php artisan migrate --force`. Para uma implantação, guarde o backup de antes da mudança até concluir a conferência.
2. Configure `PGCOMP_MYSQL_OPTIONS` com o caminho de um arquivo privado de opções do cliente MySQL. Use uma conta de instalação com acesso de leitura, DDL e DML aos dois schemas. Nos ensaios Docker, `PGCOMP_LOCAL_CONTAINER` seleciona o contêiner MySQL local. Use MySQL 8 e Python 3.
3. Instale o pacote em schemas sem carga anterior. O instalador confere a identidade dos cadastros usados nos vínculos antes de criar tabelas. As views são criadas pela conta de instalação, que precisa conservar suas permissões. A conta do Laravel precisa de leitura das views e leitura/gravação de `board_answer_reviews`, `historical_board_placement` e `board_review_edits` no schema do app, além das permissões normais do portal.
4. Confira Ativas e Arquivadas, abra uma ficha pela coordenação e confira os perfis de discente e orientador. Para este backup, espere 9 ativas e 595 arquivadas no registro unificado. Uma ativa tem duas datas em conferência. O formulário correspondente é acessível pela ficha nativa.
5. Para recuperar uma instalação, restaure o backup institucional do mesmo ponto e o pacote privado em destino isolado. Se o carregamento falhar antes da publicação, refaça a instalação a partir da cópia limpa. Se apenas a publicação das views falhar depois da carga dos dados, corrija a causa e execute `publish`. Para reverter a implantação, retorne à versão e ao backup anteriores à mudança durante a janela sem edições.

A partir de `backend/scripts`, substitua os nomes e caminhos pelos do ambiente.

```sh
python3 board_release.py restore --app APP_SCHEMA --history HISTORY_SCHEMA --file /privado/bancas-revisadas.zip
python3 board_release.py publish --app APP_SCHEMA --history HISTORY_SCHEMA
python3 board_release.py backup --app APP_SCHEMA --history HISTORY_SCHEMA --file /privado/novo-snapshot.zip
```

No replay dos quatro XLSX, configure também `PGCOMP_HISTORY_SCHEMA` e `PGCOMP_APP_SCHEMA`. O importador requer `openpyxl`. Os identificadores do banco de testes em `fixture_match` são anotações de origem. O vínculo usado pelo app vem da revisão sobre o cadastro institucional.
