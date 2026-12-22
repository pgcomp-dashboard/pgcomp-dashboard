# Documentação do PGCOMP Dashboard

| Documento | Conteúdo |
|---|---|
| [arquitetura.md](arquitetura.md) | Stack, camadas do backend e do frontend, autenticação e perfis, contrato de erros, arquivos, e-mail, fila e agendamento, integrações externas, modelo de dados e mapa de telas |
| [regras-de-negocio.md](regras-de-negocio.md) | Regras de cada funcionalidade: cadastro e aprovação, pessoas e orientação, prazo de defesa, produções e Lattes, Qualis, projetos, credenciamento, ranking discente, prêmios, internacionalização, solicitação e registro de bancas, dashboards, scraping e funções do sistema |
| [spec-premios-lattes.md](spec-premios-lattes.md) | Spec dos prêmios do Lattes, do prêmio a revisar, da origem na importação e do retorno ao formulário (RF-13 a RF-21, CA-56 a CA-105) |
| [../deploy.md](../deploy.md) | Passo a passo do deploy: chave SSH, remotes do Dokku, migrations, comandos no backend e volta à versão anterior |
| `adr/` | Registros de decisão de arquitetura |
| `../GLOSSARY.md` | Glossário do domínio |

Para instalar e rodar o projeto, veja o [README da raiz](../README.md). Para a carga histórica de bancas, veja [`backend/scripts/board_release.md`](../backend/scripts/board_release.md).

Ao mudar uma regra no código, atualize a seção correspondente em `regras-de-negocio.md` no mesmo PR.
