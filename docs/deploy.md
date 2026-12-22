# Deploy

O backend e o frontend rodam no [serviço de hospedagem da Rede IC](https://graco-ufba.github.io/app/), um Dokku em `app.ic.ufba.br` (SSH na porta 9999). Cada pasta do monorepo é uma aplicação Dokku construída pelo seu `Dockerfile`. As duas recebem o repositório inteiro, e o Dokku constrói só a pasta configurada como `build-dir` em cada uma:

| Pasta | Aplicação Dokku | URL |
|---|---|---|
| `backend/` | `pgcomp-api` | https://pgcomp-api.app.ic.ufba.br |
| `frontend/` | `pgcomp` | https://pgcomp.app.ic.ufba.br |

## Como fazer o deploy

O workflow [`.github/workflows/deploy.yml`](../.github/workflows/deploy.yml) só roda quando alguém o aciona; merge na `main` não faz deploy. É preciso ter permissão de escrita no repositório.

1. No GitHub, abra *Actions → Testes e deploy → Run workflow*.
2. Deixe a branch em `main`. Com outra branch, o workflow falha sem fazer nada.
3. Clique em *Run workflow* e acompanhe a execução. O deploy do backend e o do frontend esperam, cada um, a aprovação de um revisor do ambiente `production`.

O workflow executa, nesta ordem:

1. **Testes do backend**: MySQL 8 e Redis como serviços, `migrate` num banco vazio e a suíte inteira do Pest.
2. **Typecheck e build do frontend**: `npm ci` e `npm run build` (`tsc -b` + `vite build`).
3. **Deploy do backend**: só se os dois passos anteriores passarem.
4. **Deploy do frontend**: só se o deploy do backend passar, para o frontend novo não ir ao ar sem a API correspondente.

Se qualquer etapa falhar, as seguintes não rodam e o workflow fica vermelho; o GitHub avisa por e-mail quem o acionou. O lint do ESLint continua no `eslint.yml` e só reporta, sem bloquear o deploy.

A opção *Fazer o deploy mesmo se os testes do backend falharem* vem desmarcada. Marque-a só depois de conferir que as falhas já existiam e não têm relação com o que vai subir. Ela vale só para os testes do backend: o build do frontend e as migrations continuam obrigatórios.

O deploy envia o commit da `main` à branch `master` do Dokku (a ação [`.github/actions/dokku-deploy`](../.github/actions/dokku-deploy/action.yml)) e confere em seguida se a URL responde. O push não é forçado: se produção tiver um commit que não está na `main`, o deploy falha em vez de apagá-lo.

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

2. Em *Settings → Environments → production → Environment secrets*, crie os secrets abaixo. Não os crie como secrets do repositório: ali, qualquer pessoa com permissão de escrita poderia lê-los com um workflow alterado em outra branch.

   | Secret | Valor |
   |---|---|
   | `DOKKU_SSH_PRIVATE_KEY` | conteúdo de `pgcomp-deploy` (a chave privada) |
   | `DOKKU_SSH_KNOWN_HOSTS` | saída de `ssh-keyscan -p 9999 app.ic.ufba.br`, conferida com o suporte |

3. Opcional: as variáveis `DOKKU_BACKEND_APP` e `DOKKU_FRONTEND_APP` trocam os nomes das aplicações (padrão `pgcomp-api` e `pgcomp`).

4. O ambiente `production` só aceita deploy a partir da `main` e exige aprovação. Os aprovadores ficam em *Settings → Environments → production → Required reviewers*.

As variáveis de ambiente das aplicações (`APP_KEY`, `DB_*`, etc.) ficam no Dokku (`config:set`, ver a documentação da Rede IC), não no repositório.
