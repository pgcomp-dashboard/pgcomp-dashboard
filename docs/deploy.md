# Deploy

O backend e o frontend rodam no [serviço de hospedagem da Rede IC](https://graco-ufba.github.io/app/), um Dokku em `app.ic.ufba.br` (SSH na porta 9999). Cada pasta do monorepo é uma aplicação Dokku construída pelo seu `Dockerfile`:

| Pasta | Aplicação Dokku | URL |
|---|---|---|
| `backend/` | `pgcomp-api` | https://pgcomp-api.app.ic.ufba.br |
| `frontend/` | `pgcomp` | https://pgcomp.app.ic.ufba.br |

## Fluxo automático

O workflow [`.github/workflows/deploy.yml`](../.github/workflows/deploy.yml) roda a cada push na `main` (ou manualmente, em *Actions → Testes e deploy → Run workflow*):

1. **Testes do backend**: MySQL 8 e Redis como serviços, `migrate` num banco vazio e a suíte inteira do Pest.
2. **Typecheck e build do frontend**: `npm ci` e `npm run build` (`tsc -b` + `vite build`).
3. **Deploy do backend**: só se os dois passos anteriores passarem.
4. **Deploy do frontend**: só se o deploy do backend passar, para o frontend novo não ir ao ar sem a API correspondente.

Se qualquer etapa falhar, as seguintes não rodam e o workflow fica vermelho; o GitHub avisa por e-mail quem fez o push. O lint do ESLint continua no `eslint.yml` e só reporta, sem bloquear o deploy.

O deploy envia ao Dokku um commit cuja raiz é a pasta da aplicação (a ação [`.github/actions/dokku-deploy`](../.github/actions/dokku-deploy/action.yml)) e confere em seguida se a URL responde.

## Migrations e rollback

O Dokku roda o `predeploy` do [`backend/app.json`](../backend/app.json) num container da imagem nova, antes de trocar os containers que estão no ar. Ele chama `php artisan deploy:migrate`, que:

- aplica as migrations pendentes com `migrate --force`;
- se uma falhar, roda `migrate:rollback` no lote que esta execução criou, desfazendo as migrations que ela chegou a aplicar. Se nenhuma foi aplicada, não desfaz nada (um rollback ali reverteria o deploy anterior);
- termina com erro, o que faz o Dokku abortar o deploy. A versão anterior continua no ar e o job fica vermelho.

Limites:

- O MySQL não desfaz DDL em transação. A migration que falhou pode deixar alterações parciais (uma tabela criada antes de o índice falhar, por exemplo). O comando avisa no log; confira o banco antes de tentar de novo.
- O rollback depende de cada `down()` desfazer seu `up()`. Escreva o `down()` de toda migration nova.
- Se as migrations passarem mas o container novo não subir, o Dokku mantém o anterior no ar com o schema novo. Mantenha as migrations compatíveis com a versão anterior do código (adicione antes, remova depois).

## Configuração (uma vez)

1. Gere um par de chaves só para o CI e peça ao suporte do IC (tópico "Suporte TI: hospedagem de aplicação") que cadastre a pública nas duas aplicações:

   ```sh
   ssh-keygen -t ed25519 -N "" -C "github-actions-pgcomp" -f pgcomp-deploy
   ```

2. Em *Settings → Secrets and variables → Actions* do repositório (ou no ambiente `production`), crie:

   | Secret | Valor |
   |---|---|
   | `DOKKU_SSH_PRIVATE_KEY` | conteúdo de `pgcomp-deploy` (a chave privada) |
   | `DOKKU_SSH_KNOWN_HOSTS` | saída de `ssh-keyscan -p 9999 app.ic.ufba.br`, conferida com o suporte |

3. Opcional: as variáveis `DOKKU_BACKEND_APP` e `DOKKU_FRONTEND_APP` trocam os nomes das aplicações (padrão `pgcomp-api` e `pgcomp`).

4. Opcional: em *Settings → Environments → production*, exija aprovação de um revisor antes de cada deploy.

As variáveis de ambiente das aplicações (`APP_KEY`, `DB_*`, etc.) ficam no Dokku (`config:set`, ver a documentação da Rede IC), não no repositório.
