# Atualizações pelo GitHub

O ERP Educacional usa o [repositório do plugin](https://github.com/paulommaeda/erp-educacional) e o Plugin Update Checker 5.7 (licença MIT em `plugin-update-checker/license.txt`). O arquivo `src/Infrastructure/WordPress/Updates.php` seleciona a branch `main`. O pacote deve manter a pasta `erp-educacional` e todos os arquivos do plugin.

## Revisão de cada entrega

1. Parta da `main` atual, faça uma alteração por branch e abra um pull request para `main`. Descreva riscos, testes, pendências e reversão. Uma revisão de processo ou documentação mantém o número de versão.
2. Verifique o resultado **Validação do ERP** e os testes de homologação pertinentes. A validação automática não publica, não instala e não acessa o WordPress da escola.
3. Para distribuir uma versão solicitada, atualize na branch o cabeçalho `Version` e a constante `EDERP_VERSION` em `erp-educacional.php`, o `Stable tag` em `readme.txt`, o changelog e o README. O número precisa ser superior ao da versão distribuída. Aguarde as verificações do último commit.
4. Obtenha a aprovação explícita de Paulo para o conteúdo final de cada entrega. Somente então integre o pull request à `main`. Não use envio direto nem merge automático. Uma alteração após a aprovação requer nova revisão.
5. Confira no GitHub a versão nos três campos e o resultado na `main`. Para consultar sem aguardar a verificação periódica, abra **Plugins → ERP Educacional → Verificar atualizações**. A instalação segue as configurações do WordPress, inclusive a opção de atualizações automáticas do site.

## Verificações no GitHub

O fluxo `.github/workflows/validar-erp.yml` roda em propostas para a `main` e em cada envio à `main`. O token tem somente leitura de conteúdo. As ações são fixadas por commit e o binário do Gitleaks é verificado por SHA-256. Quando atualizar uma dependência, confira origem, versão e hash. A busca verifica a árvore atual e os commits da alteração com os valores ocultos nos logs. As duas exceções em `.gitleaks.toml` combinam a regra, o caminho e a linha exata de um exemplo de idempotência e de um identificador de campo. Nenhuma pasta é dispensada.

- A validação de versão rejeita divergências, ausências, duplicidades e formato inválido. Ela admite a mesma versão para propostas internas.
- O PHP de 8.1 a 8.5 passa pela análise de sintaxe de todos os arquivos rastreados e pela suíte isolada. O PHP 8.1 é o mínimo e o 8.5 é a versão de produção informada.
- O Node.js 24 verifica a sintaxe e executa todos os arquivos `tests/*.cjs` com o jsdom do arquivo de dependências travadas. Os atalhos do `package.json` cobrem somente parte dos testes.
- Os arquivos são executados em processos separados. Falha, interrupção, ausência de saída ou aviso explícito de teste pulado impedem o sucesso da suíte. O resumo de cada execução identifica os testes de integração que ficaram de fora.

Para repetir localmente, use uma cópia isolada do repositório, PHP CLI com DOM, fileinfo, GD, intl, mbstring, OpenSSL, PDO SQLite, SQLite3 e ZIP, além do Node.js 24. O teste `fluent-brevo.php` usa o código oficial do FluentSMTP com transporte simulado e sem credenciais. Execute na raiz do projeto, com uma pasta de dependências descartável ao lado.

```sh
node --test .github/ci/versao.test.cjs
git clone --no-checkout https://github.com/WPManageNinja/fluent-smtp.git ../fluent-smtp-teste
git -C ../fluent-smtp-teste checkout --detach 134bc3cf610cc4546dc0fe3e23d1409b12e54e97
node .github/ci/testes.cjs php ../fluent-smtp-teste
npm ci --prefix tests --ignore-scripts --no-audit --no-fund
node .github/ci/testes.cjs js
```

### Homologação com WordPress e banco

Os arquivos `tests/wordpress-*.php` (exceto o auxiliar `wordpress-migration-fixtures.php`) e `tests/scholarship-requests.php` exigem uma instalação descartável com MySQL ou MariaDB. O fluxo lista esses arquivos como **não executados**. Os testes `contract-repricing.php` e `contract-rescheduling.php` rodam com SQLite e também admitem o ambiente WordPress. Os arquivos `mail-bootstrap.php`, `sqlite-bootstrap.php` e as fixtures são arquivos de apoio.

Para a integração, use um banco exclusivo de testes, dados fictícios e transportes simulados para e-mail e serviços externos. Desative tarefas e saídas para as integrações reais. Configure `EDERP_TEST_DATABASE` como `true` apenas no WordPress descartável e indique seu `wp-load.php` em `EDERP_TEST_BOOTSTRAP` apenas no processo de teste. Leia os requisitos de cada arquivo antes de executar `php tests/nome-do-teste.php`. Algumas suítes criam, restauram ou excluem dados. Nunca aponte esses testes para o site em uso.

## Proteção da branch

O arquivo de fluxo registra resultados. Para tornar o bloqueio obrigatório, um administrador do repositório deve criar ou ajustar uma regra para `main` em **Settings → Rules → Rulesets**, depois que o fluxo estiver visível. Exija pull request, o resultado **Validação do ERP**, bloqueio de exclusão e de envio forçado. Confira se há exceções que permitam contornar as regras. Valide primeiro com uma proposta sem mudanças funcionais.

Se houver outro revisor habilitado, exija revisão e descarte aprovações desatualizadas. Em repositório com um único mantenedor, exigir aprovação de terceiro sem um revisor disponível pode travar os merges. Preserve a decisão de publicação com Paulo e registre a aprovação da versão antes do merge. Revise quem tem permissão para alterar workflows e regras.

## Instalação, credenciais e reversão

Na primeira instalação, use o ZIP revisado em **Plugins → Adicionar plugin → Enviar plugin**. Para atualizar manualmente, substitua a versão existente sem desinstalar o ERP.

Um repositório público dispensa token. Se o repositório se tornar privado, configure no servidor a constante `EDERP_GITHUB_TOKEN` no `wp-config.php`, antes do carregamento do WordPress. Use um token de leitura de conteúdo restrito a esse repositório e guarde o segredo fora do código versionado, do ZIP e dos logs. Esse token é usado pelo atualizador e não é necessário para executar as verificações.

Antes de instalar uma versão que altere dados, guarde o pacote anterior e valide a restauração do banco, arquivos, documentos privados e configuração original, com as chaves preservadas, em ambiente isolado. Confira login administrativo, documentos, permissões e fluxos afetados. Mantenha e-mails, cobranças, agendamentos e integrações de produção desconectados da cópia.

Uma proposta ainda sem merge pode ser fechada sem efeito no site. Após o merge, use um PR de reversão sujeito às mesmas verificações. Reverter a `main` não reverte um plugin já instalado. Com banco compatível, reinstale o pacote anterior testado sem desinstalar o plugin. Para migrações, planeje também a reconciliação de dados recebidos desde o backup antes de qualquer restauração.
