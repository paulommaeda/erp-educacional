# Contas de estudantes no Microsoft 365

O ERP cria a conta no domínio institucional após a matrícula, atribui uma licença de estudante e acompanha a disponibilidade da caixa de e-mail em **Matrículas → Checklist de matrículas**. O padrão é primeiro nome e último sobrenome. Em caso de homônimo, o ERP acrescenta um sufixo único. O e-mail de contato cadastrado na ficha continua disponível para convites e mensagens do ERP.

Na transferência externa, a fila move a conta gerenciada pelo ERP para os usuários excluídos do Entra quando o aluno fica sem matrícula vigente. Uma matrícula ainda aberta, em período letivo que não terminou, mantém a conta. Se o aluno retornar enquanto a conta estiver recuperável, a fila tenta restaurar o mesmo objeto. A Microsoft mantém o objeto excluído recuperável por até 30 dias. A operação não dispara exclusões retroativas nem assume o controle de contas que já existiam quando a integração foi ativada.

## Configurar no Microsoft Entra

1. Registre um aplicativo de locatário único em **Microsoft Entra → Registros de aplicativo**. Anote a **ID do diretório** e a **ID do aplicativo**. Crie uma credencial de cliente própria para o ERP.
2. Em **Permissões de API → Adicionar uma permissão → Microsoft Graph → Permissões de aplicativo**, adicione `User.ReadWrite.All` para consultar, criar e excluir usuários comuns, `LicenseAssignment.Read.All` e `LicenseAssignment.ReadWrite.All` para consultar e atribuir licenças e `User.DeleteRestore.All` para restaurar uma conta. Conceda consentimento de administrador. O aplicativo deve gerenciar somente contas de alunos comuns. As operações não exigem atribuir ao aplicativo um papel administrativo privilegiado no diretório.
3. Confirme que o domínio dos alunos está verificado no tenant e que a licença de estudante oferece Exchange Online. Para **Office 365 A1 para estudantes**, o código é `STANDARDWOFFPACK_STUDENT`. A integração define o local de uso como Brasil.

Referências da Microsoft para [criar usuários](https://learn.microsoft.com/graph/api/user-post-users?view=graph-rest-1.0), [consultar licenças](https://learn.microsoft.com/graph/api/subscribedsku-list?view=graph-rest-1.0), [atribuir licenças](https://learn.microsoft.com/graph/api/user-assignlicense?view=graph-rest-1.0), [excluir usuários](https://learn.microsoft.com/graph/api/user-delete?view=graph-rest-1.0) e [restaurar usuários](https://learn.microsoft.com/graph/api/directory-deleteditems-restore?view=graph-rest-1.0).

## Configurar no ERP

1. Atualize o plugin e conclua a migração para o esquema 57 no painel do WordPress. No `wp-config.php` do ERP autorizado, informe a URL exata do site e a credencial do aplicativo. Use o valor do segredo, e não seu identificador. Exemplo com a credencial armazenada na variável de ambiente `ERP_MICROSOFT365_SECRET` do servidor.

   ```php
   define('EDERP_M365_SITE_URL', 'https://erp.exemplo.com.br');
   define('EDERP_M365_CLIENT_SECRET', getenv('ERP_MICROSOFT365_SECRET'));
   ```

2. Abra **Configurações → Microsoft 365** e salve a ID do diretório, a ID do aplicativo, o domínio e a licença. Use **Testar conexão** para conferir o número de licenças disponíveis. Esse teste consulta a licença e roda com a automação desativada.
3. Teste o fluxo com conta e diretório de testes antes de usar o ambiente do colégio. A vinculação à URL do ERP impede que uma cópia em outro domínio reutilize a automação automaticamente. Use credenciais separadas se quiser ativar a integração no sandbox.
4. Habilite a integração. As próximas matrículas e transferências entram na fila, processada automaticamente pelo WordPress a cada cinco minutos. A tela de configuração permite processar um lote ou reenfileirar um registro que precisa de conferência. As contas preexistentes continuam sob gestão direta do Microsoft 365.

## Incluir alunos já matriculados

Em **Configurações → Microsoft 365 → Alunos já matriculados**, selecione o período e clique em **Consultar alunos**. A prévia fica disponível com a configuração salva, mesmo com a automação desativada. Ela considera matrículas abertas no período da coligada selecionada e mostra quantos alunos podem ser incluídos, quantos já estão na integração e quantos dos novos cadastros já informam um endereço institucional.

Com a credencial configurada, clique em **Enfileirar alunos** após a consulta. A inclusão manual funciona também com **Criar na matrícula e excluir na transferência externa** desmarcado. O WordPress processa os lotes manuais em segundo plano e **Processar fila** executa um lote na hora. A opção de automação controla as criações por nova matrícula e as exclusões por transferência externa. Um e-mail da ficha no domínio configurado é usado se a conta ainda não existir. Se o ERP encontrar uma conta preexistente no Microsoft 365 para o endereço da ficha ou para o endereço sugerido, ela fica para conferência antes de qualquer criação.

## Primeiro acesso e conferência

Na **Fila do Microsoft 365**, o nome do aluno abre a ficha. Se o endereço institucional estiver ocupado no diretório, salve um endereço livre no domínio configurado e use **Reprocessar**. Se a tentativa ainda estiver sem **Conta Microsoft**, o ERP confere o novo endereço antes de criar a conta. Em seguida, clique em **Processar fila** ou aguarde o processamento automático. A conta preexistente continua sob gestão direta do Microsoft 365.

Na **Fila do Microsoft 365**, abra **Acesso inicial** ao lado da conta. Para contas criadas a partir da versão 0.19.74, a senha temporária fica cifrada até ser exibida uma única vez, por até sete dias depois de confirmada a caixa. A Microsoft solicita que o aluno troque a senha no primeiro login.

Para notificar a família automaticamente, marque **Avisar responsáveis quando a caixa estiver pronta** em **Configurações → Microsoft 365** e salve. O WordPress envia a mensagem aos responsáveis acadêmicos e financeiros vigentes com e-mail cadastrado. A mensagem contém o usuário institucional, o endereço do Outlook e um link para o Portal Escolar, onde o responsável entra com a própria conta para consultar a senha. A coluna **Aviso aos responsáveis** mostra o resultado do envio.

Para contas criadas em versões anteriores, ou cujo acesso inicial expirou ou já foi exibido, gere uma nova senha temporária em **Centro de administração do Microsoft 365 → Usuários → Usuários ativos → Redefinir senha** e entregue pelo canal adotado pelo colégio.

Se faltarem licenças, a matrícula segue confirmada e a fila mostra o motivo. Se o Graph aceitar a criação, mas a caixa ainda não tiver sido provisionada, a fila aguarda a confirmação antes de marcar o checklist. Divergências entre a conta encontrada e o identificador de propriedade do ERP vão para conferência. O ERP não faz exclusão permanente pelo Graph.
