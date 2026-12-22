# Como fazer o deploy

Passo a passo para publicar o sistema a partir do seu computador. O servidor é o Dokku da Rede IC (`app.ic.ufba.br`, porta 9999), descrito na [documentação da Rede IC](https://graco-ufba.github.io/app/).

| Parte | Aplicação no Dokku | Remote do git | URL |
|---|---|---|---|
| Backend | `pgcomp-api` | `dokku-api` | https://pgcomp-api.app.ic.ufba.br |
| Frontend | `pgcomp` | `dokku` | https://pgcomp.app.ic.ufba.br |

- **Primeira vez neste computador:** faça a [configuração inicial](#configuração-inicial-uma-vez).
- **Já configurou:** vá para [Fazer o deploy](#fazer-o-deploy).

No Windows, rode tudo no WSL.

## Configuração inicial (uma vez)

### 1. Criar a chave SSH

Veja se você já tem uma:

```sh
ls ~/.ssh/id_rsa.pub
```

Se o arquivo não existir, crie a chave e aceite o caminho sugerido:

```sh
ssh-keygen -t rsa
```

### 2. Enviar a chave pública ao professor Rodrigo

Mostre a chave **pública** e copie a linha inteira:

```sh
cat ~/.ssh/id_rsa.pub
```

Envie essa linha ao professor Rodrigo e peça que ele autorize no Dokku:

> Professor Rodrigo, poderia autorizar minha chave SSH no Dokku para as aplicações `pgcomp-api` e `pgcomp`? Preciso fazer deploy e rodar comandos nelas.
>
> `<cole aqui a linha do id_rsa.pub>`

> **Atenção:** envie só o arquivo que termina em `.pub`. O `id_rsa`, sem `.pub`, é a chave privada e não deve sair do seu computador.

Cadastrar a chave não basta: o usuário também precisa de permissão nas duas aplicações.

### 3. Configurar o SSH

Acrescente ao arquivo `~/.ssh/config`:

```
Host app.ic.ufba.br
    HostName app.ic.ufba.br
    Port 9999
    User dokku
    IdentityFile ~/.ssh/id_rsa
    IdentitiesOnly yes
```

Sem isso, o `git push` tenta a porta 22 em vez da 9999.

### 4. Criar os remotes

Na raiz do projeto:

```sh
git remote add dokku-api dokku@app.ic.ufba.br:pgcomp-api
git remote add dokku dokku@app.ic.ufba.br:pgcomp
git remote -v
```

Confira se `dokku-api` aponta para `pgcomp-api` e `dokku` aponta para `pgcomp`. Se um deles já existir com outro endereço, corrija:

```sh
git remote set-url dokku dokku@app.ic.ufba.br:pgcomp
```

### 5. Testar o acesso

```sh
ssh -t -p 9999 dokku@app.ic.ufba.br run pgcomp-api php artisan migrate:status
```

Na primeira conexão, o SSH mostra a fingerprint do servidor e pergunta se você confia nele. Confirme a fingerprint com o professor Rodrigo antes de responder `yes`.

O acesso está pronto quando aparece a lista de migrations. Se aparecer `Access denied`, veja [Problemas comuns](#problemas-comuns).

## Fazer o deploy

Siga esta ordem: backend, migrations, frontend.

### 1. Atualizar a `main`

```sh
git switch main
git pull origin main
```

### 2. Ver o que vai subir

```sh
git fetch dokku-api
git log --oneline dokku-api/master..main
git log --oneline main..dokku-api/master
```

O primeiro `git log` lista os commits que vão para produção. **O segundo não deve mostrar nada.** Se mostrar, há commits em produção que não estão na `main`, e o deploy com `-f` os apagaria: descubra de quem são antes de continuar.

Veja também se há migrations novas:

```sh
git diff --name-only dokku-api/master main -- backend/database/migrations
```

### 3. Fazer backup, se houver migration nova

A Rede IC não faz backup dos dados.

```sh
ssh -p 9999 dokku@app.ic.ufba.br mysql:export dashboard-pgcomp-api > ~/backup-pgcomp-$(date +%F).sql
```

Confira se o arquivo não está vazio e não o coloque no repositório, porque ele tem dados pessoais. O `mysql:export` exige uma permissão à parte: se der `Access denied`, peça-a ao professor Rodrigo antes de aplicar a migration.

### 4. Enviar o backend

```sh
git push -f dokku-api main:master
```

Espere a mensagem `Application deployed` e abra https://pgcomp-api.app.ic.ufba.br/api/healthcheck. A resposta deve ter `"success":true`.

### 5. Aplicar as migrations

Se houver migration nova, rode logo após o envio do backend, porque o código novo já está no ar esperando por ela:

```sh
ssh -t -p 9999 dokku@app.ic.ufba.br run pgcomp-api php artisan migrate
```

O Laravel avisa que o ambiente é de produção e pede confirmação. Para pular a pergunta, acrescente `--force`.

Confira se não sobrou nenhuma `Pending`:

```sh
ssh -t -p 9999 dokku@app.ic.ufba.br run pgcomp-api php artisan migrate:status
```

### 6. Enviar o frontend

```sh
git push -f dokku main:master
```

### 7. Conferir

Abra https://pgcomp.app.ic.ufba.br, entre no sistema e teste o que mudou.

> **Sobre o `-f`:** ele força o envio e sobrescreve o que está no servidor. Quando a conferência do passo 2 está limpa, o push também funciona sem `-f`, e assim o git recusa o envio se houver algo a perder.

## Rodar comandos no backend

```sh
ssh -t -p 9999 dokku@app.ic.ufba.br run pgcomp-api <comando>
```

O comando roda num container novo, com a versão que está no ar e o **banco de produção**. Exemplos:

| Para | Comando |
|---|---|
| Ver as migrations | `run pgcomp-api php artisan migrate:status` |
| Aplicar as migrations | `run pgcomp-api php artisan migrate` |
| Listar os comandos disponíveis | `run pgcomp-api php artisan list` |

Para ver os logs, não use `run`:

```sh
ssh -t -p 9999 dokku@app.ic.ufba.br logs pgcomp-api
```

> **Nunca rode em produção** `migrate:fresh`, `migrate:refresh`, `migrate:reset` ou `db:wipe`: eles apagam os dados.

## Voltar para a versão anterior

Ache o commit que estava no ar (o passo 2 mostra os commits enviados depois dele) e reenvie-o:

```sh
git push -f dokku-api <commit>:master
git push -f dokku <commit>:master
```

Isso volta o código, mas não o banco. Se o deploy aplicou migrations, confira antes se a versão anterior funciona com o banco atual.

## Problemas comuns

| Mensagem | O que fazer |
|---|---|
| `Permission denied (publickey)` | A chave não está cadastrada. Refaça o [passo 2](#2-enviar-a-chave-pública-ao-professor-rodrigo) da configuração. |
| `User ... does not have permissions to run ...` | A chave foi reconhecida, mas falta permissão na aplicação, ou o nome dela está errado. Confira o nome e peça a permissão ao professor Rodrigo. |
| `Could not resolve hostname` | Confira o endereço: é `app.ic.ufba.br`, sem espaços. |
| `Host key verification failed` | O servidor não é conhecido ou a chave dele mudou. Confirme a fingerprint com o professor Rodrigo. |
| `Table ... doesn't exist` no sistema | Falta aplicar uma migration. Veja o [passo 5](#5-aplicar-as-migrations) do deploy. |
| `non-fast-forward` | Produção tem commits que não estão na `main`. Volte ao [passo 2](#2-ver-o-que-vai-subir) do deploy. |
