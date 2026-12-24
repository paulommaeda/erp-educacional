# ERP Educacional - 0.19.97

Em **Contratos**, abra o contrato do aluno, selecione **Termos aditivos** e confira o documento preenchido antes de enviar para assinatura. Acesse **Modelos de aditivo** para configurar textos reutilizáveis e consultar os shortcodes. O valor líquido usa os descontos incondicionais e as bolsas, sem abater a pontualidade. Cada aditivo tem um PDF e uma assinatura próprios.

Em **Atendimentos**, busque o aluno por nome ou RA. A aba também está disponível na ficha do aluno para perfis autorizados. Informe a data, selecione quem realizou o atendimento e escreva a pauta, a transcrição ou o registro. **Baixar PDF** gera o documento com a mesma identificação visual dos contratos. O ERP usa a turma atual da matrícula e gera o título e o nome do arquivo. O texto completo fica na abertura do atendimento. Em **Perfis e acessos → Atendimentos**, conceda acesso e exclusão separadamente. A edição usa o editor visual do WordPress.

Em **Alunos**, clique no nome para abrir a ficha. No cabeçalho, o administrador pode alterar o tipo entre **Regular** e **AEE** em **Editar cadastro**. A cor suave que destaca a linha e o cabeçalho dos alunos AEE é definida em **Configurações → Colégio e cores → Destaque para alunos AEE**.

Em **Matrículas → Checklist de matrículas**, a coluna **Educbank** mostra um check verde quando o Educbank confirma o envio da matrícula no ambiente configurado para a coligada.

O Educbank recebe a matrícula assim que o envio do contrato para assinatura é confirmado ou a assinatura é registrada no ERP. Depois de confirmar a matrícula, recebe as faturas das parcelas elegíveis. Alunos com bolsa integral ficam fora do envio. Consulte **Configurações → Educbank** para acompanhar a fila.

Nas telas de gestão, clique no nome do aluno para abrir a ficha quando o perfil tiver acesso. Na aba **Pais e responsáveis**, o nome de cada responsável abre seu cadastro em **Pessoas**. Na **Fila do Microsoft 365**, é possível corrigir um endereço institucional na ficha e reprocessar a criação de uma conta cujo endereço ainda esteja pendente de definição.

Em **Contratos → Contratos dos alunos**, a coluna **Envio para assinatura** usa rótulos coloridos para mostrar a situação da revisão mais recente ou a assinatura registrada na ficha. Use o filtro **Assinatura** para localizar contratos por situação. Em **Ações → Enviar lembrete**, escolha e-mail ou WhatsApp para encaminhar o convite vigente ao responsável financeiro. O mesmo botão fica na seção **Assinatura eletrônica** do contrato. O WhatsApp usa a configuração NX Systems da coligada. Os lembretes preservam a mesma revisão e o mesmo link de assinatura.

Em **Estrutura acadêmica → Grades curriculares → Grades das turmas**, use **Faixas de aula por curso e turno** para cadastrar as aulas numeradas e seus intervalos. Cada turma herda as faixas do seu curso e turno em qualquer período letivo. No **Horário da turma**, selecione a disciplina em cada dia e aula. A atualização copia as faixas anteriores para os turnos já vinculados às turmas do curso. Se o curso ainda estiver sem turmas, as faixas anteriores ficam disponíveis como referência.

Em **Estrutura acadêmica → Turmas**, a lista mostra o turno e as vagas ocupadas sobre a capacidade da turma. As reservas contam porque ocupam vaga. Use **Editar** para corrigir o turno. Quando houver aulas distribuídas, o turno de destino precisa ter as faixas correspondentes para preservar as disciplinas por número de aula. **Vida acadêmica** mostra disciplinas e horários apenas para matrículas **Cursando**.

Em **Contratos → Configurar assinatura eletrônica → WhatsApp**, o administrador pode habilitar o convite de assinatura pela API NX Systems por coligada. Informe a URL externa da API e o token Bearer. Atualize também o plugin Assinatura Eletrônica Educacional para 1.1.3. O envio por e-mail continua independente, e a ficha do contrato mostra a situação do WhatsApp.

Em **Sua família na escola**, o responsável com vínculo vigente pode abrir **Dados do aluno → Alterar foto** e salvar uma imagem JPG, PNG ou WebP de até 5 MB. O cartão do aluno é atualizado após o envio.

Em **Contratos → Configurar assinatura eletrônica**, o administrador pode ativar, por coligada, o envio ao responsável financeiro assim que todos os documentos obrigatórios aplicáveis ao aluno forem aprovados. O ERP considera o contrato da matrícula ativa mais recente. Para incluir alunos com documentos já aprovados, abra **Contratos → Documentos já aprovados**, revise os contratos sem envio anterior e coloque os selecionados na fila.

Em **Configurações → Microsoft 365**, configure a criação automática de e-mails de estudantes e a exclusão recuperável das contas gerenciadas pelo ERP após transferência externa. A mesma tela permite consultar e incluir alunos que já estavam matriculados, por período letivo. A integração começa desativada. Veja [configuração e primeiro acesso](docs/MICROSOFT-365.md).

Em **Matrículas → Checklist de matrículas**, consulte as etapas por período letivo, turma, nome ou RA. Os checks indicam a matrícula, o envio dos documentos aplicáveis, a entrega dos convites de acesso, a confirmação de senha no primeiro acesso e a assinatura do contrato. Convites e confirmações de senha são conferidos para o aluno e os responsáveis acadêmico e financeiro.

Portal Journey para gestão acadêmica e financeira em tabelas customizadas WordPress. PHP 8.1+, 64 bits; WordPress 6.4+; MySQL 5.7+ / MariaDB 10.3+, tabelas InnoDB. Versão para homologação.

## Ajuda no portal

Abra **Ajuda** no menu do portal para consultar e buscar as rotinas da secretaria. Os artigos incluem requerimentos, cadastro de alunos e responsáveis, matrículas, documentos e acesso das famílias. O conteúdo da wiki é distribuído com o plugin.

## Backup e restauração

Em **ERP Educacional → Backup e restauração**, crie um ponto de recuperação completo ou somente do banco. Para importar em outro WordPress, gere no site de origem o código de verificação do mesmo ZIP. Veja [como recuperar uma versão ou preparar uma cópia de testes](docs/BACKUP.md).

## Requerimentos de bolsa

Ao abrir um requerimento no ERP, use **Imprimir / salvar em PDF**. O documento reúne as respostas em um formulário com a logo, os contatos cadastrados para a coligada e a numeração de páginas.

Em **Requerimentos de bolsa → Configurar formulário público**, preencha os e-mails da administração, marque **Receber novos requerimentos**, salve e copie o link. Cada coligada tem sua própria configuração. O formulário público usa o shortcode `[erp_requerimento_bolsa coligada="1"]`.

Em **Perfis e acessos**, marque a área **Requerimentos de bolsa** para os perfis que podem consultar as respostas e vincular alunos, como o Comercial. Para os perfis que também vão decidir, marque **Aprovar ou rejeitar requerimentos de bolsa**. A decisão exige a atribuição explícita a um perfil, inclusive para quem administra o WordPress. A opção de configurar o formulário e editar os perfis continua disponível aos administradores.

Quando nome e nascimento identificam um único aluno ativo na coligada, o vínculo é automático. Use **Vincular aluno manualmente** para os demais casos. Aprovar cadastra uma bolsa ativa com o percentual escolhido pelo analista. O solicitante recebe uma confirmação com o protocolo e o percentual que pediu e, após a análise, um segundo e-mail com a decisão. A tela mostra o estado das notificações.

Em **Configurar formulário público**, selecione o **Gerente financeiro para aprovação por e-mail** entre os usuários autorizados a decidir. Em **Perfis e acessos**, marque **Conferir requerimentos de bolsa e enviar ao gerente** para o Comercial. Na análise do pedido, o Comercial marca **Conferido pelo Comercial** e confirma o envio. Só então o ERP envia ao gerente um link individual válido por 48 horas. O gerente pode ver o resumo e confirmar a decisão sem entrar no ERP. Pedidos sem aluno vinculado dependem do vínculo antes da aprovação. O histórico registra quem conferiu o pedido, o gerente vinculado à decisão e a referência do link. Mantenha o link em sigilo, pois quem o receber poderá usá-lo enquanto estiver válido.

## Relatórios

Em **Alunos**, abra **Campos do relatório** para escolher as colunas da consulta, do PDF e do Excel. Marque endereço, CPF, RG, gênero/sexo e data de nascimento do aluno, do pai, da mãe ou de outros responsáveis com vínculo vigente. Os novos campos começam desmarcados. **Somente dados do aluno** seleciona todos os campos do aluno. Seleções largas são distribuídas em páginas no PDF. Todo relatório com tabela oferece **Exportar para Excel** depois de **Ver na tela**. A planilha usa os filtros da consulta exibida e coloca cada turma ou mês em sua própria aba quando o relatório é dividido.

Em **Parcelas detalhadas**, filtre por turma, aluno, competência, vencimento e status. O relatório mostra uma linha por parcela, o valor após pontualidade e descontos incondicionais e o montante já pago. A consulta em tela e o PDF usam os mesmos filtros. Libere o relatório em **Perfis e acessos**.

Em **Perfis e acessos**, abra o perfil e marque os relatórios desejados na seção **Relatórios**. O acesso é definido por relatório para a prévia e o PDF.

Em **Relatórios**, selecione o período letivo e uma turma da coligada ativa ou a opção **Todas**. A **Lista de assinaturas** separa os alunos por turma. O relatório **Alunos** mostra os contatos do aluno e dos responsáveis com vínculo vigente e permite marcar várias situações de matrícula. Com nenhuma situação marcada, todas são incluídas. Use **Ver na tela** e **Salvar em PDF**. O relatório Alunos usa A4 em paisagem com margens de 5 mm.

O relatório **Parcelas** permite selecionar um aluno, um mês de vencimento ou **Todos** em cada filtro. Exibe uma linha por lançamento e usa o vencimento atual da Gestão financeira para agrupar a prévia e o PDF em A4 paisagem. A coluna **Pontualidade** mostra o desconto previsto para a parcela. O **Valor líquido** corresponde à parcela original menos o desconto incondicional. O rodapé apresenta a quantidade de alunos distintos e os totais original e líquido por mês. Quando o relatório reúne vários meses, o último rodapé inclui o total geral. Administradores podem liberar o relatório para outros perfis em **Perfis e acessos**.

Em **Meu financeiro**, o responsável escolhe o ano dos vencimentos e a coligada dentre os lançamentos da própria conta. Em **Relatórios → Declaração de Quitação Anual de Débitos**, a equipe com acesso pode filtrar também por aluno e período letivo. Quando os filtros retornam um único responsável financeiro, o ERP o seleciona automaticamente. A prévia e o PDF ficam disponíveis quando os títulos da seleção estão quitados e as baixas conferem. O documento soma os pagamentos efetivos vinculados ao responsável e usa a data da baixa válida mais recente em cada parcela. A emissão é manual, com permissão específica em **Perfis e acessos** para a área de Relatórios.

Em **Bolsas e descontos dos contratos**, clique no número do contrato para consultar condições, pagamentos, parcelas e descontos, ou para abrir o gerenciamento de bolsas. Em **Relatórios → Contratos**, a mesma visão está disponível em tela e PDF, com filtros de período letivo, turma, assinatura e situação, além da busca por aluno, RA ou contrato. Libere o relatório em **Perfis e acessos**.

No resumo, **Regerar ou trocar plano** permite recalcular as parcelas a partir dos descontos cadastrados, do desconto manual do contrato e de ajustes auditados. O recálculo mantém os vencimentos e preserva parcelas com histórico de baixa, canceladas ou excluídas. A troca de plano usa um plano ativo do mesmo período letivo e exige contrato sem assinatura e parcelas disponíveis, sem histórico de baixa. O motivo informado fica na auditoria. A tela de bolsas e o relatório exibem o valor original do contrato e das parcelas, o dia do vencimento e os valores de pontualidade e descontos incondicionais por parcela e no total.

## Atualizar e preparar

Em **Contratos → Ações → Ajustar competência**, corrija uma parcela ou informe a competência da primeira parcela para aplicar uma sequência mensal. O ajuste direto mantém vencimentos, valores e baixas, inclusive nas parcelas pagas. Parcelas canceladas ou excluídas ficam preservadas. Em **Regerar ou trocar plano**, informe a nova competência inicial para aplicar a mesma sequência. Contratos com parcelas pendentes usam a competência inicial salva na geração.

1. Atualize em **Plugins → ERP Educacional → Verificar atualizações** ou substitua o plugin anterior pelo ZIP `erp-educacional-0.19.58.zip` em uma cópia de homologação com backup.
2. Abra o wp-admin como administrador. A migração atualiza para o **schema 53**, que acrescenta os requerimentos de bolsa e sua fila de e-mails. Se não concluir, use **ERP → Configurações → Verificar/aplicar migrações**. A tela informa a etapa, a tabela e os vínculos pendentes. Veja [recuperação após restaurar backup](docs/RECUPERACAO-BANCO.md).
3. No Portal Journey → Configurações, confira o **Período letivo atual**.
4. Em Estrutura acadêmica → **Planos de pagamento**, cadastre código, nome e **valor da anuidade**. Somente administradores criam/editam/excluem planos.
5. Em Estrutura acadêmica → **Turmas**, edite as turmas existentes e selecione o plano. Para cadastrar uma turma nova, selecione período, curso, turno e plano. Uma turma sem plano ativo não pode gerar nova matrícula com contrato.
6. Em **Perfis e acessos → Atribuir perfil**, selecione a pessoa que opera o financeiro e adicione **Financeiro**. Esse é um perfil de funcionário, separado de **Responsável financeiro**, que representa o responsável pelo aluno.

As turmas antigas ficam inicialmente sem plano, para não inventar preços. Contratos e parcelas já existentes continuam com seus valores; a atualização não desfaz cobranças de rematrículas antigas. Não é preciso recriar matrículas ou contratos existentes.

Quando o backup contém anexos do chat sem mensagem válida na mesma coligada, os arquivos permanecem guardados com sua referência original. O administrador pode conferi-los em **ERP Educacional → Anexos preservados**. As mensagens e os anexos válidos continuam nas suas conversas; os arquivos pendentes são acessíveis somente ao administrador para conferência.

Se uma movimentação aponta para uma matrícula ausente, a cópia integral do registro e a referência ao documento ficam em **ERP Educacional → Registros preservados**. A preservação é confirmada antes da retirada desse histórico da tabela operacional. Matrículas e movimentações válidas permanecem intactas. Outros vínculos inconsistentes são apresentados juntos em Configurações e precisam de conferência antes da conclusão.

## Documentos, e-mails e primeira parcela

Novas matrículas e contratos aceitam o primeiro vencimento em **hoje ou data futura**, conforme a data local do WordPress. A secretaria pode enviar arquivos em **Documentos dos alunos → Enviar documento para aluno**, ou na aba Documentos da ficha. Os arquivos seguem para conferência.

O administrador configura destinatários, assuntos e mensagens em **Configurações → Documentos dos alunos → Configurar e-mails e lembretes**. Há avisos à equipe sobre envios familiares, retorno aos responsáveis sobre aprovação/rejeição e lembretes a cada dois dias. O início da família exibe um link para documentos ausentes ou rejeitados; arquivos em análise não são cobrados. Veja [o guia de documentos](docs/FAMILIA-DOCUMENTOS.md).

## Assinatura eletrônica dos contratos

Em **Contratos → Configurar assinatura eletrônica**, conecte cada coligada ao site de assinaturas. Depois, abra **Ver contrato → Enviar PDF para assinatura**. A tela mostra o protocolo de cada revisão e permite baixar o PDF assinado. Veja [a configuração e a conciliação dos retornos](docs/ASSINATURA-ELETRONICA.md).

## Bolsas do aluno

Na ficha do aluno, abra **Bolsas do aluno → Cadastrar bolsa do aluno** e informe o título, a descrição e o percentual. O mesmo cadastro está disponível em **Bolsas e descontos dos contratos → Bolsas por aluno**, inclusive antes da primeira matrícula. A bolsa ativa acompanha os contratos do aluno na coligada. Sobre R$ 1.500,00, uma bolsa de 10% com R$ 103,00 de pontualidade resulta em R$ 1.453,00 no lançamento e R$ 1.350,00 para pagamento em dia. Veja [as regras e os exemplos](docs/BOLSAS.md).

## Contratos em HTML e impressão

Em **Contratos → Modelos de contrato → Shortcodes externos**, o administrador seleciona os shortcodes de texto fornecidos por outros plugins ou pelo tema para a coligada. Eles aparecem no editor ao lado dos campos do ERP. Os marcadores sem provedor ativo permanecem visíveis entre colchetes na prévia e na emissão.

Novos modelos já trazem a frase “A CONTRATANTE pagará a anuidade escolar de…”, preenchida com o total e o parcelamento originais de cada aluno, antes de bolsas ou descontos. Em **Contratos → Modelos de contrato → Editar modelo**, selecione a redação a substituir e clique em **Inserir cláusula de anuidade**. Confira a prévia e informe uma nova versão do texto ao salvar. Veja [os campos e exemplos](docs/CONTRATOS.md).

O cadastro de modelos e a edição do texto aceitam HTML de formatação. A prévia respeita parágrafos, títulos, destaques, listas, tabelas e estilos seguros. **Imprimir contrato** prepara um PDF A4 com a logo configurada na primeira página e rodapé com endereço, telefone, site, e-mail e numeração em todas as páginas. Os dados vêm de **Configurações → Colégio e cores** da coligada do contrato. Veja [o guia de HTML e impressão](docs/CONTRATOS-HTML-IMPRESSAO.md).

## Texto do contrato assinado

Em **Contratos → Ver contrato**, confira o texto, marque **Contrato assinado** e confirme o registro. A marcação é permanente; redação, versão e origem do modelo ficam protegidas para todos os perfis. Antes do registro, alterações no modelo atualizam os contratos vinculados. Bolsas, descontos e operações financeiras seguem disponíveis. Veja [o guia do texto assinado](docs/CONTRATO-ASSINADO.md).

A **Gestão financeira** acompanha o período letivo da consulta e limpa os filtros locais ao trocar de período. A seleção também é mantida nos links de navegação.

## Gestão financeira e apresentação das matrículas

O menu **Financeiro** reúne as operações atuais. A nova **Gestão financeira** apresenta indicadores e resumo mensal com filtros combinados de competência, turma e aluno. O administrador libera esse painel separadamente em **Perfis e acessos → Editar acessos → Gestão financeira**. Veja [as bases de cálculo e o uso do painel](docs/GESTAO-FINANCEIRA.md).

A lista de matrículas usa os códigos de turno e curso, preservando o nome completo na identificação do campo, e mostra situações em tons pastéis. Os atalhos de contratos e benefícios do Financeiro ficam alinhados. As próximas ideias de contas a pagar, centros de custo, LTV e CAC estão registradas no [planejamento financeiro](docs/PLANEJAMENTO-FINANCEIRO.md).

## Acesso a contratos e benefícios por perfil

Em **Perfis e acessos → perfil desejado → Editar acessos**, o administrador pode marcar **Contratos** e **Bolsas e descontos dos contratos** separadamente. O primeiro acesso permite gerenciar contratos e modelos; o segundo oferece uma lista própria para aplicar, editar e retirar bolsas/descontos e gerenciar indicações. Os atalhos e as operações seguem as mesmas permissões, com revogação e isolamento por coligada. Veja [o guia dos perfis de contratos](docs/PERFIS-CONTRATOS.md).

O rodapé do portal mostra **Desenvolvido por Paulo Maeda**, com link para [paulomaeda.com](https://paulomaeda.com), e a versão do sistema.

## Bolsas na matrícula e nos contratos

Em **Configurações → Bolsas**, o administrador encontra **Bolsa Integral** e **Bolsa 50%** e pode cadastrar outras em percentual ou valor fixo. Na matrícula, selecione várias bolsas e a faixa de parcelas. Percentuais somam sobre a mesma base: 50% + 10% = 60%.

O plano contém o valor anual **sem desconto de pontualidade**, com o componente já incluído. Plano de R$ 16.236 em 12 parcelas mantém **R$ 1.353 por parcela**, com **R$ 1.250 em dia** se a pontualidade for R$ 103. A geração não soma R$ 103 novamente.

Bolsas percentuais usam a parcela integral: **50% sobre R$ 1.353** gera **R$ 779,50 sem pontualidade / R$ 676,50 em dia**. Uma bolsa fixa de **R$ 350** gera **R$ 1.003 / R$ 900**. Na percentual, a pontualidade compõe o benefício percentual total; na fixa, é adicional à redução em reais. Integral zera ambos os valores, sem baixa fictícia. Concessões anteriores mantêm a regra já gravada; novas concessões usam esta composição.

Na ficha do aluno → **Financeiro → Bolsas e descontos dos contratos → Bolsas cadastradas**, aplique, suspenda ou retire benefícios a partir da parcela escolhida. Parcelas, lançamentos e totais são recalculados juntos, preservando pagamentos, regras anteriores e identificadores das cobranças. Editar o catálogo vale para novas concessões. A migração não altera valores em lote; uma concessão explícita em contrato antigo adota a nova composição somente nas parcelas elegíveis da faixa. Veja [o guia de bolsas](docs/BOLSAS.md).

## Enviar alunos ao sistema de materiais (K8)

Em **Configurações → Integração API → Abrir envio ao K8**, configure a URL de importação do sistema de materiais, o login administrativo do K8, sua Senha de aplicação e o período dos alunos. Confira os dados, valide sem gravar e envie. O ERP utiliza o contrato de importação já existente do K8, com RA, nome, CPF opcional do aluno, turma e todos os responsáveis vigentes por RA. A busca por CPF é feita no K8 após a importação.

O envio utiliza o modo atualizar e mantém todos os responsáveis de um RA no mesmo lote. Há indicação de alunos sem turma apta, CPFs pendentes, progresso por lote e falhas sem confirmação. A conexão fica isolada por coligada. Veja [o guia de envio ao K8](docs/MATERIAIS-K8.md).

## Consultar requerimentos em outro sistema

A API de leitura entrega os requerimentos do formulário nativo, com aluno, responsáveis, respostas, dados originais/conferidos, situação e anexos protegidos. Em **Configurações → Integração API**, copie o endereço de consulta. Crie no WordPress um usuário com o perfil **Integração: leitura de requerimentos**, autorize a coligada na edição da conta e gere uma **Senha de aplicativo**.

As consultas ficam em **GET /wp-json/erp-educacional/v1/integracao/requerimentos**, com detalhe por ID, catálogo de campos e leitura de anexos. Há paginação e filtros por situação, protocolo, aluno e intervalo de atualização. O leitor não grava dados e só consulta a coligada autorizada. Veja [o guia da API de requerimentos](docs/API-REQUERIMENTOS.md) e a [especificação OpenAPI](docs/openapi.json).

## Editar meus dados

Em **Meu perfil → Editar meus dados**, a seção **Documentos e informações pessoais** começa por **CPF → RG → Nacionalidade → UF de nascimento → Local de nascimento → Raça/Etnia**. A nacionalidade utiliza uma lista com Brasil primeiro, e os municípios de nascimento acompanham a UF escolhida. **Exterior (EX)** mantém o local por texto. Valores anteriores são preservados. No celular, o perfil usa uma coluna; no computador, duas. Veja [o guia dos campos pessoais](docs/PESSOAS-CAMPOS.md).

## Requerimentos, contas e confirmação por e-mail

Ao receber o formulário público, o ERP guarda o requerimento pendente e encaminha a confirmação de recebimento. O administrador configura os destinatários em **Configurações → Requerimento público → Configurar recebimento, e-mails e textos**: responsável acadêmico, financeiro ou ambos e os e-mails do comercial, um por linha. Os endereços são privados e os envios individuais. Veja [o guia de confirmação dos requerimentos](docs/CONFIRMACAO-REQUERIMENTOS.md).

Depois da conferência e aprovação, o ERP cria ou aproveita pessoas, contas WordPress e a ficha do aluno. O convite para criar a senha continua sob envio manual em **Usuários e acessos**. A aprovação não efetiva matrícula, contrato ou cobrança. A confirmação por e-mail informa o recebimento para análise.

## Exclusão completa pelo administrador

Em **ERP Educacional → Excluir dados**, escolha o tipo de registro e pesquise por nome, RA, código ou descrição. **Conferir exclusão** mostra o registro e todas as dependências que serão apagadas, incluindo os alunos afetados, financeiro, históricos, chat, documentos e contas da seleção. Informe o motivo e digite **EXCLUIR** para confirmar. A opção também está no diálogo de exclusão dos cadastros principais e no atalho das Configurações.

Ao escolher um aluno, marque **Excluir também o cadastro da pessoa e a conta WordPress** se desejar essa exclusão conjunta. A prévia será atualizada com os demais vínculos da pessoa. Responsáveis e outros cadastros compartilhados não são incluídos como pais implícitos. Uma mudança nos dados exige outra prévia. A instalação da versão prepara o recurso; a exclusão depende da confirmação do administrador. Veja [o guia de exclusão definitiva](docs/EXCLUSAO-DEFINITIVA.md).

## Contratos e modelos

O administrador encontra a gestão no menu **Contratos**, no portal e no WordPress. A Gestão financeira e a ficha do aluno também oferecem um atalho. Consulte por nome, RA, número, período ou situação, visualize/imprima o texto e abra **Editar** ou **Excluir**.

Em **Contratos → Modelos de contrato**, cadastre o texto, a versão e os shortcodes. Há inserção por clique e prévia com dados de um contrato. Defina um modelo padrão ou escolha o modelo na matrícula. Cada emissão guarda seu texto preenchido; revisar um modelo atualiza apenas os contratos vinculados ainda não assinados. Os termos já aceitos nas ofertas de rematrícula continuam sendo respeitados.

Para qualificar o responsável financeiro como assinante, use `[responsavel_estado_civil]`, `[responsavel_profissao]` e `[responsavel_endereco_completo]`. Rua, número, complemento, bairro, cidade, estado/UF, CEP e país também estão disponíveis separadamente no editor. Os dados vêm do cadastro da pessoa definida como responsável financeiro atual do contrato.

Valores, bolsa, quantidade e primeiro vencimento podem ser alterados no contrato somente antes da geração de parcelas. Para excluir um contrato, primeiro exclua seus lançamentos na Gestão financeira, inclusive os cancelados ainda disponíveis. A exclusão guarda o histórico e permite configurar outro contrato na matrícula, com novo número. Veja o [guia de contratos e shortcodes](docs/CONTRATOS.md).

Se a matrícula foi cadastrada incorretamente, depois de excluir seus lançamentos e contratos, use **Excluir** na matrícula. Os contratos já excluídos são reconhecidos como histórico e permitem essa operação. A matrícula é preservada internamente, sai das consultas e libera a vaga, o curso/período e o vínculo do aluno para uma nova matrícula. Transferências e rematrículas com histórico acadêmico continuam protegidas.

## Integração Educbank

Em **Configurações → Educbank**, configure tenant/token por coligada e ambiente, plano contratado, período e série de cada turma. O envio confirmado do contrato para assinatura ou a assinatura já registrada libera a integração. A fila gera as parcelas pendentes do contrato ativo e cria as faturas após a confirmação da matrícula no Educbank. A integração começa desativada em sandbox e permite incluir cadastros existentes por período.

Para receber pagamentos, abra **Retorno de pagamentos → Ativar retorno e configurar webhook** no ambiente correto. O ERP confirma cada pagamento pela API e registra uma baixa com valor efetivamente pago, data, forma, descontos e encargos. Reenvios não duplicam dinheiro; há consulta periódica de recuperação, histórico e reprocessamento. A primeira parcela paga promove a matrícula reservada para cursando e libera o recibo.

O retorno começa desativado por ambiente e coligada: pagamentos de sandbox são simulações. Confira [o guia do retorno e baixa automática](docs/EDUCBANK-RETORNO.md) e [a configuração geral da integração](docs/EDUCBANK.md).

Na versão 0.17.1, o retorno também reconhece `studentExternalId` com o identificador externo da matrícula, conforme observado no sandbox. O vínculo é conferido pelo UUID da matrícula, contrato, lançamento, CNPJ e responsável. Não altera o RA. Após atualizar, use **Reprocessar retorno** e **Processar avisos** para os retornos que ficaram em conferência por esse motivo.

Na versão 0.17.2, incluir ou excluir bolsas em um contrato já integrado atualiza `fixedDiscountCents` nas faturas afetadas, preservando o plano confirmado no Educbank. O plano das configurações é usado na criação; faturas existentes conservam seu plano. Para os envios que falharam com a mensagem sobre EbpayPlan, use **Reprocessar** na fila de envios e depois **Processar fila**.

## Bolsas, edição e indicação

Na ficha do aluno → Financeiro → **Bolsas e descontos dos contratos**, cadastre nome, descrição, valor por parcela e faixa. Em **Editar**, informe a partir de qual parcela a nova regra vale. Para encerrar o benefício a partir da parcela 7, selecione **Suspenso** e aplique a partir da **7**. As anteriores mantêm suas regras; pagamentos integrais ou parciais são preservados.

O tipo **Indicação** permite buscar e selecionar o RA de outro aluno da mesma coligada. A regra acompanha o estado **Cursando** no período do contrato. Mudanças de situação ativam/desativam o benefício nas parcelas não vencidas sem pagamentos, com auditoria, fila durável e recuperação automática. Trocar indicado ou valor a partir de uma parcela conserva as regras das anteriores.

O financeiro do ERP oferece **Ver descontos**, com nomes, descrições e valores. O Educbank recebe o desconto fixo acumulado e informações descritivas pelos campos documentados; o texto exibido no bloco “Desconto fixo” depende do modelo deles. Veja [o guia de descontos e indicação](docs/DESCONTOS-INDICACAO.md).

## Fluxo da matrícula inicial

**Pessoa → Aluno e responsáveis → Matrícula / período → Curso → Turno → Turma → Plano da turma → Número de parcelas → Contrato.**

- Cadastre as pessoas, transforme a pessoa em aluno e vincule os responsáveis na ficha. Deve haver exatamente um responsável financeiro vigente.
- Em Matrículas, clique **Matricular aluno**, no alto à esquerda. Selecione período, curso, turno e turma. O plano e a anuidade aparecem automaticamente; o valor é consultado novamente e validado pelo servidor.
- Informe quantidade de parcelas, primeiro vencimento, eventual bolsa total e texto do contrato. A tela mostra uma estimativa do parcelamento. O limite técnico é 120 parcelas.
- Selecione um ou mais alunos. Até 100 por lote, com a mesma turma e condições; a seleção se mantém entre páginas de busca.
- Ao confirmar, o sistema cria matrícula, contrato, parcelas e lançamentos financeiros em uma única transação. Se um aluno tiver impedimento, o lote inteiro é revertido e a mensagem indica o RA.
- No caminho pela ficha, o vínculo inicial ao período continua podendo ser salvo antes. A confirmação da turma agora exige o parcelamento e gera também o contrato e as parcelas.

O contrato guarda plano, nome e versão do plano, anuidade, descontos, total líquido, quantidade de parcelas, primeiro vencimento, termo e responsável. Alterar um plano ou transferir o aluno de turma não recalcula contratos existentes. Os centavos são distribuídos nas primeiras parcelas e o vencimento é ajustado ao último dia dos meses menores. Descontos, juros, multas e baixas continuam separados.

## Rematrícula: geração financeira posterior

1. A Secretaria publica a oferta para o próximo período, com curso de origem/destino, turmas, janela de renovação, termo, quantidade sugerida de parcelas e primeiro vencimento. O valor vem do plano de cada turma; não é digitado na oferta.
2. O responsável acessa a oferta a partir da matrícula do período vigente, escolhe a turma, confere plano/anuidade, define a quantidade de parcelas e aceita o termo.
3. A confirmação cria a matrícula e o contrato, com **parcelas pendentes de geração**. Não cria parcelas nem lançamentos a receber.
4. O usuário com perfil interno **Financeiro**, ou o administrador, abre **Gestão financeira → Contratos aguardando parcelas**. Se necessário, seleciona o período de destino da rematrícula no filtro da consulta.
5. Confere aluno, turma, contrato, valor e quantidade, clica **Gerar parcelas** e confirma. O sistema gera as parcelas e os lançamentos uma única vez.

A geração usa as condições gravadas no contrato, mesmo que o plano tenha mudado depois. Se houver troca de responsável financeiro antes da geração, os lançamentos pertencem ao responsável atual. A Secretaria e o Responsável financeiro do aluno não podem executar essa geração posterior. O perfil Financeiro recebe consulta e geração; as demais operações financeiras conservam suas permissões específicas.

## Período vigente no portal pessoal

Aluno e responsáveis não recebem o seletor **Período da consulta**. Vida acadêmica e financeiro pessoal mostram o período vigente, e a API não permite que usuários sem autorização institucional contornem isso enviando outro período ou `todos`. Se não houver período vigente configurado, a consulta é bloqueada com uma mensagem para procurar a escola.

Na rematrícula, o vínculo de origem pertence ao período vigente; a oferta mostra a turma e o plano do próximo período. Usuários institucionais autorizados continuam consultando outros períodos nas telas de gestão. Um funcionário com papel de responsável também não vê o seletor em suas telas pessoais.

Pessoas, alunos, cursos e turnos são cadastros gerais, necessários inclusive antes da matrícula. O período filtra os dados acadêmicos/financeiros que pertencem a um período, sem substituir a autorização por vínculo.

## Consultas e exclusões

A tela Matrículas inicia com período atual e situação Ativa. Filtros: período, curso, turno, turma, nome/RA, situação, tipo Regular/AEE, origem e intervalo de datas. Resultado: RA, aluno, turma, turno, curso, período, situação, tipo e data. Há paginação e acesso à ficha.

Somente administradores excluem cadastros, com motivo, confirmação, verificação de versão e auditoria. Cursos com turmas, planos vinculados, alunos com dependências, turmas com histórico e matrículas com contratos não podem ser excluídos. O período vigente não pode ser excluído. Matrículas acadêmicas antigas sem contrato ou movimentações posteriores podem ser excluídas, reabrindo o vínculo ao período; o vínculo pendente pode ser excluído separadamente. Históricos de responsáveis são preservados.

Excluir aluno mantém a pessoa e sincroniza seus perfis. Excluir uma pessoa sem dependências também exclui sua conta WordPress. Posts e links são transferidos ao administrador que confirmou a exclusão, e os históricos do ERP e de acessos são preservados. Uma falha reverte a operação conjunta. Não é permitido excluir a própria conta da sessão; contas em rede WordPress exigem administração da rede. Exclusões são definitivas e não possuem lixeira.

## Pessoas, contas e importação

Pessoas centralizam nome, nascimento, CPF, RG, contato, endereço brasileiro/estrangeiro, estado civil, profissão, religião, igreja, sexo e foto. Alunos recebem RA e tipo Regular/AEE. Parentesco e atribuições acadêmica/financeira são independentes e cumulativos.

As contas WordPress são criadas com login `nome.sobrenome`, tentando sobrenomes anteriores em colisões; se necessário, a tela solicita um login manual. Novas contas recebem uma senha aleatória de 32 caracteres e ficam com convite **Não enviado**. Em **Usuários e acessos**, selecione as contas e confirme **Enviar convites selecionados**. Há tags **Na fila**, **Enviado** e **OK**, datas de envio/confirmação e o último acesso. O histórico fica disponível por usuário, conforme a permissão de consulta. Veja o [guia de usuários, convites e acessos](docs/USUARIOS-E-ACESSOS.md).

O e-mail é obrigatório nos novos cadastros e nas edições. Cadastros, importações e novos vínculos não disparam convites automaticamente; solicitações antigas da fila automática são interrompidas. Alterar nome/nascimento não altera login ou senha. Meu perfil permite editar somente os próprios dados e a foto; RA, vínculos e permissões ficam fora dessa edição.

Importação continua disponível ao administrador: CSV UTF-8 de pessoas primeiro, alunos depois. `codpessoa_origem` e RA são independentes e mantêm zeros à esquerda. Reimportação idêntica não duplica registros. Modelos estão em `modelos/` e na tela. Foto é avatar local do WordPress, sem alterar o serviço externo Gravatar.

## Acesso e páginas

Somente administradores acessam o wp-admin. Os demais usam o portal, com navegação mobile e permissões também na REST API. A página **Portal Journey**, com `[erp_app]`, é criada automaticamente ao abrir o painel como administrador. Perfis e acessos permite atribuir Secretaria, Financeiro ou perfis personalizados e configurar os menus. Aluno e responsáveis são definidos pelos vínculos.

| Página | Shortcode |
|---|---|
| Aplicativo completo | `[erp_app]` ou `[erp_portal]` |
| Pessoas | `[erp_pessoas]` |
| Alunos e ficha | `[erp_alunos]` |
| Estrutura acadêmica e planos | `[erp_academico]` |
| Matrículas | `[erp_matriculas]` |
| Gestão financeira / parcelas pendentes | `[erp_gestao_financeira]` |
| Ofertas de rematrícula | `[erp_rematriculas]` |
| Importação | `[erp_importacao]` |
| Meu perfil | `[erp_perfil]` |
| Perfis e acessos | `[erp_perfis]` |
| Configurações | `[erp_configuracoes]` |
| Vida acadêmica pessoal | `[erp_dados_academicos]` |
| Financeiro pessoal | `[erp_financeiro]` |
| Rematrícula do responsável | `[erp_rematricula]` |
| Navegação conforme permissões | `[erp_menu]` |

Um shortcode de página por página. A página principal tem template próprio; em outras páginas, os shortcodes convivem com o tema. O design utiliza a logo Journey fornecida, verde e amarelo, com tipografia do sistema. A interface é mobile first, mas ainda não registra service worker nem funciona offline. Exclua o portal e a API autenticada de caches externos.

## Validação e documentos

Testes locais de domínio, contas, importação, matrículas, permissões, gestão acadêmica, financeiro e formulários executados em PHP/SQLite e DOM simulado. Inclui 23 verificações específicas de estados civis e normalização. Sintaxe verificada para PHP 8.1 e JavaScript. Não houve homologação em WordPress/MySQL real nem teste visual em celular físico. Migração `dbDelta`, concorrência real, mídia, login e integração com plugins do site devem ser homologados antes da produção.

Consulte `docs/VALIDACAO.md`, `docs/API.md` e `docs/MIGRACAO-0.8.md`.

## Estados civis e padronização — 0.8

Em **Configurações → Estados civis**, o administrador cadastra um código numérico e um nome. Códigos iniciais: 1 SOLTEIRO; 2 CASADO; 3 VIÚVO; 4 DIVORCIADO; 5 SEPARADO. O código é imutável; o nome pode ser editado. Registros utilizados não podem ser excluídos.

No CSV de pessoas, mapeie a coluna `idestado_civil` e informe o código (ex.: `2`). O formulário apresenta `2 — CASADO`, armazena a referência e a ficha exibe o nome. A coluna antiga `estado_civil` também aceita nomes compatíveis ou códigos; se as duas forem enviadas, prevalece `idestado_civil`. Código desconhecido gera erro na linha. Confira o significado dos códigos de seu sistema anterior antes de importar.

Nomes, endereços, profissão, religião, igreja, RG, códigos alfanuméricos e demais textos cadastrais são normalizados em maiúsculas no servidor, tanto na importação quanto ao salvar formulários. E-mail é preservado; login, senha, URLs e chaves técnicas mantêm suas regras próprias. Rótulos das telas permanecem normais. Cadastros antigos serão padronizados ao serem editados e salvos; não há conversão indiscriminada de todo o histórico.

## Correção 0.8.2 — migração de contratos

Correção dos índices que anteriormente recebiam nomes posicionais (ix_0, ix_1…). A atualização preserva nomes de índices equivalentes e cria nomes estáveis para os novos. Não remove tabelas, dados ou FKs. Verifica os índices antes de concluir e inclui o erro do banco no diagnóstico de dbDelta.

Se aparecer “dbDelta falhou em contratos”: faça backup, substitua o plugin pelo ZIP 0.8.2 e abra ERP → Configurações → Verificar/aplicar migrações como administrador. Ao concluir, a versão do banco deve ser 7. Não desinstale nem apague tabelas. Se continuar falhando, envie a mensagem detalhada exibida.

## GitHub e atualizações

Repositório oficial: https://github.com/paulommaeda/erp-educacional. A versão 0.8.2 inclui o atualizador. Instale-a manualmente uma vez; versões posteriores publicadas em main serão consultadas pelo WordPress. Veja docs/GITHUB.md. O schema continua 7.

## Pessoas — 0.8.3

A página abre na listagem paginada, com filtros combinados por nome e código exato (interno ou de origem). Cadastrar novo abre um modal em quatro etapas; Editar reutiliza o modal com os dados preenchidos. Validação mantém o usuário na etapa com erro. Permissões de edição existentes preservadas; nenhuma migração adicional de banco.

## Ajustes 0.8.4

Seletores acadêmicos (período, curso, turno, turma e plano) sem busca duplicada. Mais resultados permanece disponível para listas paginadas. Edição de pessoas usa abas clicáveis, navegação por teclado e Salvar em qualquer aba; cadastro novo mantém etapas. Validação abre a aba que contém o campo inválido. Sem migração de banco.

## Planos por período e progressão — 0.9.0

Após atualizar, abra o wp-admin como administrador e confira ERP → Configurações → Verificar/aplicar migrações (schema 8).

1. Cadastre o próximo período e seu plano de pagamento, escolhendo o período no plano.
2. Cadastre as turmas do próximo período com os respectivos cursos, turnos e planos. O seletor de plano é filtrado pelo período da turma; a API também rejeita incompatibilidades.
3. Edite cada turma atual e defina Destino da rematrícula: próximo período, próximo curso e próxima turma. O curso efetivo é o curso da turma de destino.
4. Mantenha a oferta de rematrícula com janela, termo e turma de destino incluída. O portal mostra exclusivamente o destino configurado, sem seletor. Sem destino configurado ou oferta compatível, a renovação não fica disponível.

Planos antigos usados em apenas um período recebem esse período automaticamente. Planos sem uso ou utilizados em vários períodos ficam “Não definido — editar”. Crie planos separados para os períodos necessários e ajuste as turmas antes de matricular/rematricular. Contratos e parcelas existentes não são recalculados. O cadastro de turma permite deixar o destino vazio até o planejamento do próximo período.

A rematrícula continua criando contrato pendente de parcelas, geradas posteriormente pelo Financeiro. Alterar o destino afeta novas rematrículas, não rematrículas já concluídas. O backend bloqueia destino adulterado, turma de período anterior e uso de plano de outro período.

## Próximo período e abas de pessoa — 0.9.1

Em Estrutura acadêmica → Períodos letivos, cadastre primeiro o período futuro. Edite o período atual e selecione **Próximo período letivo** (por exemplo, 2026 → 2027). No cadastro da turma, o período de destino é apresentado automaticamente; escolha o próximo curso e a próxima turma desse período. O portal mantém o destino fixo para o responsável.

O campo é opcional durante a preparação, mas obrigatório para disponibilizar a rematrícula. A API rejeita autorreferências e destinos que não iniciem depois da origem. Não é possível remover ou trocar o próximo período enquanto houver próximas turmas incompatíveis: remova esses destinos, altere o período e configure as turmas novamente. As referências impedem a exclusão do período utilizado como próximo.

A atualização executa o schema 9 e mantém os dados. Se todas as próximas turmas já configuradas de um período apontarem para um único período futuro, esse vínculo será preenchido automaticamente. Quando houver destinos divergentes, configure o vínculo manualmente; as rematrículas ficam indisponíveis até corrigir a configuração. Matrículas, contratos e parcelas existentes não são recalculados.

As abas de edição de pessoa passam a ter larguras iguais, destaque somente no botão ativo, foco visível e alvos de toque maiores: duas colunas no celular e quatro no desktop. A navegação por clique/teclado e o botão de salvar a qualquer momento foram mantidos.

## Cadastros em modais — 0.9.2

A estrutura acadêmica mantém listagens e filtros na página. Os botões Cadastrar e Editar abrem um diálogo com o formulário. O padrão também é aplicado aos cadastros de aluno, vínculos de responsáveis, matrícula individual/em lote, contrato, transferência, ofertas de rematrícula, estados civis, configurações, perfil pessoal e gestão de perfis. A edição de pessoa mantém as abas existentes.

Os diálogos usam o elemento nativo dialog para restringir o foco ao formulário aberto, oferecem Fechar/Escape e devolvem o foco ao botão de origem quando ele continua presente. Durante um envio ou upload de perfil, o fechamento fica bloqueado. Uma falha do servidor mantém o diálogo e os valores para correção. O salvamento fecha o diálogo e executa a atualização da tela correspondente. Fechar sem salvar não envia alterações ao servidor; formulários reutilizáveis preservam o rascunho enquanto a página permanece aberta.

O componente compartilhado está em assets/modals.js e é carregado como dependência das interfaces do ERP. Não há migração de banco nesta versão (schema 9 mantido). Atualize pelo verificador do WordPress ou pelo ZIP.

## Importação e cópia de estrutura — 0.9.3

Disponível somente ao administrador WordPress.

**Importar turmas:** em Importação, selecione Turmas e baixe o modelo CSV UTF-8. As colunas são `codigo_periodo;codigo;nome;codigo_curso;codigo_turno;capacidade;codigo_plano`. Use os códigos dos cadastros, não seus IDs internos. Período, curso, turno e plano devem existir. O plano é opcional, mas a turma precisa de um plano para gerar contrato na matrícula. A importação valida o período do plano, mantém registros idênticos e relata conflitos sem sobrescrever turmas existentes. Cada linha é uma transação independente. Há mapeamento, prévia e relatório de resultados.

**Copiar para próximo período:** em Estrutura acadêmica, abra o botão correspondente. Escolha a origem e informe um novo período (código, descrição e datas) ou selecione um destino existente. Todos os planos e turmas ativos serão copiados, preservando valores, capacidades, cursos e turnos. Turmas que compartilham um plano continuam compartilhando um único novo plano no destino. Os códigos dos planos recebem o sufixo `-P<ID do destino>` para respeitar a unicidade global; códigos e nomes das turmas são preservados.

O novo período fica planejado e é vinculado como próximo período da origem. O período vigente das configurações não muda. A operação é atômica e idempotente: uma falha reverte todas as inserções, inclusive um novo período; reenvios da mesma solicitação não duplicam cadastros. Novas solicitações que encontrem códigos em conflito são bloqueadas. Limite: 1.000 planos e turmas por cópia.

Matrículas, contratos, parcelas, ofertas e vínculos de pessoas não são copiados. A próxima turma não é preenchida automaticamente: copiar a turma do 1º ano para outro período não significa que o aluno deva repetir o 1º ano. Configure a progressão depois da cópia, antes de publicar ofertas de rematrícula. Não há migração de banco nesta versão.

## Listagem de turmas — 0.9.4

Em Estrutura acadêmica → Turmas, selecione um curso para filtrar. O botão Todos os cursos remove esse filtro. A busca por nome e o período da consulta continuam combinados. Os resultados são ordenados pelo nome da turma (A–Z), com código e ID como desempate, antes da paginação. Não há migração de banco.

## Gestão de usuários e acesso assistido — 0.9.5 (histórico)

**A integração de acesso assistido descrita abaixo foi removida na versão 0.9.6.**

A nova área **Usuários** fica no portal e também pode ser usada pelo shortcode `[erp_usuarios]`. Possui busca por nome, login ou e-mail, paginação, perfis e pessoa vinculada. A edição em modal permite alterar e-mail e definir uma nova senha (mínimo 12 caracteres). Deixe a senha vazia para manter a atual. Não é possível consultar a senha atual. O login e os papéis não são alterados por esta tela.

**Configuração pelo administrador:**
1. Entre em Perfis e acessos e edite o perfil Secretaria. Marque o menu Usuários e as permissões Alterar e-mail e Redefinir senha. Se a política do perfil nunca foi personalizada, esses acessos já são padrão. Em instalações com a matriz salva anteriormente, habilite o novo menu explicitamente.
2. Para Coordenação, utilize o perfil existente ou crie um perfil personalizado e atribua-o às pessoas responsáveis. Marque Usuários e Acessar como usuário; não é necessário conceder edição de senha/e-mail.
3. No WordPress, configure **Login as a User PRO (Web357)**. O shortcode de front-end e a matriz de permissões por papel são recursos PRO segundo a documentação do fornecedor. Habilite o perfil de Coordenação em Edit Users Capability Assignment e autorize somente Pessoa/Aluno/Responsáveis na matriz de destinos. Mantenha a barra de retorno no front-end habilitada. A configuração do Web357 é feita pelo administrador; o ERP não altera a licença nem concede edit_users automaticamente.
4. Na tela Usuários, clique em Acessar como usuário e depois no botão oficial do Web357. O shortcode recebe o destino do portal e o retorno à tela Usuários. Para sair da sessão assistida, use a barra de retorno do plugin.

O adaptador utiliza `[login_as_user user_id="..." redirect_to="..." logout_redirect_url="..." button_name="..."]`, renderizado no servidor em uma página normal para permitir os recursos nativos do fornecedor. Plugin ausente, shortcode indisponível ou falta da permissão edit_users são mostrados na tela. As autorizações finais e a sessão de troca/retorno pertencem ao Web357. Esta integração não cria uma alternativa de autenticação própria.

A Secretaria pode consultar contas, mas só edita contas comuns do portal; contas administrativas, operacionais e com privilégios adicionais são protegidas. O acesso assistido pelo ERP também é restrito a contas comuns, inclusive para administradores. Ele é uma sessão real com as ações disponíveis ao usuário, não uma visualização somente leitura.

E-mail alterado é sincronizado com a Pessoa vinculada. `wp_update_user` realiza a atualização e aplica os mecanismos e notificações nativos WordPress. A auditoria guarda autor, alvo, mudança de e-mail e indicação de senha redefinida, nunca a senha. Um token de versão opaco bloqueia gravações sobre uma consulta desatualizada. Nenhum campo de senha é retornado na API. As novas permissões não permitem editar perfis nem atribuir privilégios. Não há migração de banco.

Referências do fornecedor (consultadas em 03/10/2026):
- https://docs.web357.com/login-as-a-user-wordpress-plugin/intro/
- https://docs.web357.com/login-as-a-user-wordpress-plugin/configuration/
- https://docs.web357.com/login-as-a-user-wordpress-plugin/guides/shortcode/

## Identidade do colégio — 0.9.6

Em **Configurações → Colégio e identidade visual → Personalizar colégio**, o administrador configura nome, razão social, CNPJ, telefone, e-mail, site e endereço completo. O formulário em modal permite selecionar/enviar o logo pela biblioteca de mídia e escolher as cores dos botões, destaques, cor secundária, texto, fundo e cartões/menus. Ao salvar, a página recarrega com a identidade atualizada.

O botão **Abrir personalizador do WordPress** abre a seção **ERP — Identidade do colégio**, com nome, logo e as mesmas seis cores. As duas interfaces compartilham a configuração. A identidade é usada no portal, login do portal e menus; o tema do site fora do ERP não é alterado. Sem configuração, a identidade Journey é preservada. Ao salvar sem logo, aparece o nome do colégio.

O botão Acessar como usuário e seu adaptador foram retirados do ERP. A edição de e-mail/senha permanece. O plugin Web357 instalado separadamente continua independente; suas permissões são administradas no próprio WordPress.

Esta etapa oferece uma identidade por instalação WordPress. Ainda não implementa isolamento de múltiplas escolas na mesma base, assinaturas ou provisionamento de um SaaS. Schema 9 mantido, sem migração de tabelas.

## Ofertas de rematrícula — 0.9.7

Na área Ofertas de rematrícula, a página principal exibe as ofertas cadastradas, turmas, cursos, período de destino, janela, situação e quantidade de rematrículas, com paginação e filtro por período de destino (inicialmente todos, incluindo os futuros).

**Nova oferta em lote** abre um modal. Selecione período de destino, curso atual e curso de destino; marque as turmas individualmente ou use Selecionar todas. Até 100 turmas do mesmo curso/período podem integrar uma oferta. As opções são carregadas também além da primeira página. A publicação é atômica, valida planos e turmas ativas e não duplica a oferta ao reenviar a mesma solicitação. Para outro par de cursos, publique outra oferta.

O administrador pode **Editar** ou **Excluir**, sempre em modal. A exclusão exige motivo e é bloqueada quando existem rematrículas vinculadas. Uma oferta utilizada permite somente alteração da janela e ativação/desativação; destinos e condições aceitas são preservados. A alteração do texto de um termo ainda não utilizado exige nova versão. Alterações concorrentes são detectadas e as ações são auditadas.

A seleção de turmas pertence à gestão. O responsável continua direcionado à próxima turma previamente configurada; a rematrícula continua criando contrato sem gerar parcelas. Schema 9 mantido.

## Login, códigos e ciclo de matrícula — 0.10.0

**Atualização:** esta versão usa o schema 10. Depois de instalar, entre no painel WordPress como administrador para executar a migração automática. Se houver diagnóstico de migração, use ERP Educacional → Configurações → Verificar banco. A migração preserva as chaves relacionais e os cadastros existentes.

**Acesso:** login, erro de senha, solicitação de recuperação e formulário de nova senha ficam no portal. A autenticação, a chave de recuperação e o salvamento da senha utilizam as APIs WordPress. O link do e-mail aponta ao ERP. Há nonce, validação de origem, mensagem genérica de recuperação e limite de tentativas. O formulário de nova senha exige 12 caracteres e confirmação. O envio do e-mail depende da configuração de correio da instalação. O administrador continua tendo seu painel WordPress.

**Usuários e mobile:** a listagem mostra nome, e-mail e Editar, alinhados no desktop e reorganizados no celular. Login, perfis e código não aparecem na linha. A paginação das matrículas tem uma linha de informação e dois botões alinhados no celular.

**Código da pessoa:** em Pessoas aparece apenas Código. Na importação, use `codigo_pessoa`; as colunas antigas `codpessoa` e `codpessoa_origem` continuam sendo reconhecidas no mapeamento. O código importado é mantido, inclusive zeros iniciais. RA continua separado do código da pessoa. As chaves internas não são renumeradas, preservando matrículas, usuários e referências anteriores.

Em Configurações → Numeração de pessoas, informe o último número utilizado. 600 gera 601 e o contador passa a 601 após o cadastro concluído. Falhas não consomem a sequência. A configuração não retrocede; códigos numéricos importados também elevam o contador quando maiores. Códigos externos alfanuméricos continuam aceitos. A sequência automática aceita até 12 dígitos. Na migração, códigos de origem têm prioridade; pessoas criadas manualmente mantêm o código interno antigo como código visível quando livre, ou recebem um novo código se houver conflito. O campo separado de código de origem foi retirado do cadastro/edição.

**Situações:** matrícula inicial e rematrícula começam em Reservado. A primeira parcela precisa ser integralmente quitada com pagamento para mudar para Cursando; pagamento parcial não confirma a matrícula. Estorno que reabre essa parcela retorna a Reservado. Situações encerradas não são reabertas por pagamentos. As vagas contam matrículas reservadas e cursando. Matrículas antigas ativas são migradas conforme a quitação da primeira parcela, com registro da alteração.

**Ficha do aluno → Matrículas:** o administrador dispõe de Trocar turma, Transferência externa, Resultado do período e Cancelar rematrícula, conforme a situação da matrícula. Todas as ações abrem modal. O histórico mostra situações, motivo, data/hora no fuso WordPress e autor, inclusive nas mudanças automáticas. A consulta do histórico exige acesso acadêmico.

**Transferência externa:** selecione um responsável vigente ou Outra pessoa e digite o nome, sem criar pessoa. Informe data da solicitação dentro do período letivo e colégio de destino. A declaração é opcional (PDF/JPG/PNG/WebP, 5 MB). O arquivo é criptografado e baixado mediante autorização do administrador no Histórico, sem URL pública legível. O servidor precisa de OpenSSL e Fileinfo. Backups devem preservar uploads e os salts WordPress usados na criptografia. A situação passa a Transferência externa; o financeiro existente permanece preservado.

**Resultado:** selecione Aprovado ou Reprovado. Se o reprovado já tiver uma rematrícula ativa vinculada à matrícula atual, ela será cancelada e substituída automaticamente pela turma de mesmo código, curso e turno no próximo período configurado. Essa turma deve existir (pode ser copiada do período atual), ter vagas e plano válido. Ausência/incompatibilidade bloqueia toda a operação, sem alteração parcial. A matrícula e a solicitação anteriores ficam no histórico; o contrato existente é reassociado à substituta, preservando valores, descontos, parcelas e pagamentos, sem novas cobranças. O destino regular de progressão da turma não é alterado para os demais alunos. Se corrigir posteriormente Reprovado para Aprovado, a correção da situação não reposiciona a matrícula substituta; ajuste sua turma pela ação Trocar turma.

**Cancelar rematrícula:** confirmação simples, sem excluir registros. Contratos ainda sem parcelas são cancelados e não podem gerar parcelas posteriormente. Cobranças e pagamentos já existentes não são apagados nem estornados automaticamente: devem ser tratados pelo financeiro. O banco permite uma nova matrícula vigente no mesmo curso/período mantendo as matrículas canceladas como histórico. Edição, transferência, resultados e cancelamento permanecem exclusivos do administrador.

## Versão 0.9.9 — financeiro

A migração 11 concilia índices existentes fora do dbDelta, sem recriar nomes legados. Se o ERP estava bloqueado por erro de banco, instale esta versão e execute **Verificar banco** como administrador. O log recebido contém erros de índices de 02/10 e avisos do Portal de 03/10. O menu foi corrigido para inicializar seu HTML e não usar variáveis da tela de login; a autenticação própria é chamada pela renderização do Portal. Valide o resultado com um log novo.

Na transferência externa e no cancelamento manual de matrícula/rematrícula, saldos não vencidos (vencimento hoje ou futuro, no fuso do WordPress) são cancelados na mesma transação. Valores pagos ficam preservados; débitos anteriores a hoje continuam exigíveis. O valor cancelado, data, motivo e auditoria são mantidos. Contratos ainda sem parcelas ficam cancelados. A substituição automática por reprovação transfere o contrato para a matrícula substituta e preserva suas cobranças.

Financeiro → selecione o aluno → filtre a situação. **Editar** abre modal individual; marque lançamentos e use **Editar selecionados** para alterar em lote (máximo 100). No lote, campos vazios são preservados, e o valor preenchido é aplicado a cada título. Vencimento e valor original atuais podem ser renegociados; líquido/saldo são recalculados com descontos, encargos e baixas existentes. Contrato e cronograma original permanecem como histórico. Títulos baixados/cancelados são bloqueados para edição. Permissão: `erp_ajustar_lancamentos`, além do menu Financeiro.

A situação pública dos títulos é `em_aberto`, `vencido`, `baixado` ou `cancelado`, calculada a cada consulta; o estado interno de liquidação continua em `status_liquidacao`. Baixas parciais permanecem em aberto ou vencidas pelo saldo restante. Não depende de cron. API: `POST /lancamentos/{id}/editar` e `POST /lancamentos/editar-lote`, com nonce, Idempotency-Key, versões e motivo. Exportação também apresenta essas situações.

Validação local: serviços transacionais em SQLite/PHP-WASM e modais com JSDOM. dbDelta, índices e bloqueios devem ser homologados em WordPress/MySQL antes de produção.

## Versão 0.10.0

Estrutura acadêmica → Turmas → **Rematrícula** abre modal para alterar somente o destino, mesmo em turma ocupada. Próximo período/turma continuam validados; matrículas e contratos atuais não são modificados.

APIs bidirecionais em `/wp-json/erp-educacional/v1/integracao`: consultas paginadas completas e operações de cadastro/edição de alunos, pessoas e vínculos, matrículas, geração/edição de cobranças e baixas/estornos. Autenticação WordPress por Senha de Aplicativo (HTTPS); acesso global restrito ao administrador nesta versão. Documentação e exemplos: [docs/integracao-api.md](docs/integracao-api.md); contrato OpenAPI: [docs/openapi.json](docs/openapi.json).

## Versão 0.10.1 — rematrícula entre cursos

Ofertas são elegíveis pelo vínculo turma atual → próxima turma ofertada, inclusive entre cursos diferentes. O curso de origem/referência da oferta permanece por compatibilidade, mas não restringe a elegibilidade: quem define o destino é a próxima turma cadastrada, cujo curso/período precisam corresponder à oferta. Isso permite 5º ano do Fundamental I → 6º ano do Fundamental II e 9º ano do Fundamental II → 1ª série do Médio, sem regras presas a nomes/códigos de curso.

Ofertas existentes passam a atender esses vínculos sem recriação. Continuam obrigatórios período vigente/próximo período, turma de destino ativa com plano, janela da oferta, autorização do responsável e ausência de matrícula ativa no curso/período de destino. O responsável não pode escolher outra turma. Aceite e exibição seguem o mesmo destino fixo; a rematrícula cria contrato e deixa parcelas para geração posterior pelo financeiro.

## Versão 0.10.2 — bolsas e descontos

Atualize e execute **Verificar banco** como administrador para a migração 12 (tabelas `contrato_descontos` e `desconto_lancamentos`, com FKs).

**Configurações → Desconto por pontualidade**: valor fixo em R$ por parcela, aplicado a todos os contratos nas consultas e novas quitações, incluindo contratos existentes. Zero desativa; baixas anteriores não são recalculadas. O benefício é limitado ao principal restante e concedido ao quitar até o vencimento, considerando a data do pagamento. Em pagamentos parciais, permanece previsto e só é efetivado na quitação. Pagamento acima do saldo com pontualidade é rejeitado para evitar sobrepagamento. Estorno integral restaura saldo e desconto concedido.

**Ficha do aluno → Financeiro → Bolsas e descontos dos contratos**: escolha o contrato e adicione descontos com nome, valor em R$ por parcela, parcela inicial e final. Vários descontos podem se acumular e somam à bolsa base já registrada na matrícula. Valores que geram líquido negativo são rejeitados. Cadastro/exclusão sempre em modal. A concessão modifica parcelas sem pagamentos na faixa, inclusive vencidas; parcelas pagas ou com baixa parcial são preservadas. Contratos ainda sem parcelas recebem os descontos na geração posterior.

Excluir desativa o desconto, mantém histórico e retira somente sua aplicação em parcelas com vencimento hoje ou futuro que ainda não tiveram pagamentos. Parcelas vencidas, canceladas ou com baixas são preservadas. Outros descontos continuam válidos. Uma concessão posterior não desfaz a preservação histórica de descontos excluídos.

Nas consultas: valor original, desconto condicional (previsto enquanto elegível ou efetivamente aplicado após quitação), desconto incondicional, valor líquido e valor pago. O líquido público é `original - incondicional - condicional`, com encargos separados. `valor_liquido_contratual` preserva o líquido antes da pontualidade; `saldo_aberto` preserva a cobrança contábil antes da condição, e `saldo_a_pagar` mostra o valor exigível com o benefício atual. Envie `saldo_a_pagar` ao quitar em dia. Após o vencimento, o benefício previsto desaparece; pagamentos pontuais registrados depois usam sua data comprovada.

Contratos/parcelas originais ficam como snapshot; renegociações aparecem nos lançamentos e na auditoria. APIs e exportação incluem a lista de descontos do contrato e os novos campos calculados. GET/POST `/integracao/contratos/{id}/descontos`; POST `/integracao/descontos/{id}/excluir` com `versao`. Cadastro requer `nome`, `valor`, `parcela_inicio`, `parcela_fim`; autenticação e Idempotency-Key seguem a documentação de integração.

Testes locais cobrem acumulação/faixas, exclusão prospectiva, preservação de pagamentos, excesso de descontos, pontualidade, estorno e contratos pendentes. Homologar migração em WordPress/MySQL.

## Versão 0.10.3

Valor líquido é sempre original menos descontos incondicionais. Pontualidade permanece separada como benefício previsto/aplicado e altera apenas o valor de quitação (`saldo_a_pagar`); `valor_com_pontualidade` mostra a simulação. Mesmo após pagamento, o líquido não é reduzido pelo desconto condicional.

Modal de bolsas possui escopo CSS próprio, layout responsivo, controles estilizados e título dimensionado. Contratos novos são numerados `RA-CODIGO_DO_PERIODO`, preservando zeros do RA. Havendo mais de um contrato para o mesmo RA/período, um sufixo numérico preserva unicidade. Migração 13 renomeia contratos antigos com padrão CT-, sem alterar parcelas/pagamentos. Execute Verificar banco como administrador.

## Versão 0.10.4

Modal de destino da rematrícula com escopo ERP próprio, formulário em coluna única, controles estilizados, título dimensionado e botões sem esticar na altura do formulário. Layout responsivo para celular e desktop. Sem alteração de banco.

### 0.10.5
Rematrícula no portal em três etapas: apresentação, destino fixo e aceite. Texto da apresentação em Configurações, junto ao período vigente. Qualquer saldo positivo não cancelado do aluno (inclusive parcelas futuras e pagamentos parciais, em qualquer período) bloqueia o início e a confirmação pela API. Após regularização, atualizar o portal. Mensagem de bloqueio em estilo danger. Não há migração de banco.

### 0.10.6
Configurações permite personalizar a mensagem de bloqueio da rematrícula por parcelas em aberto. A mesma mensagem é usada no portal e na validação da API. Alteração exclusiva do administrador, com auditoria e preservação do texto padrão nas instalações existentes.

### 0.10.7
Correção: rematrícula bloqueada somente por saldo positivo em lançamento não cancelado com vencimento anterior à data atual do WordPress. Parcelas futuras e que vencem hoje não bloqueiam. Regra aplicada ao portal e à confirmação pela API. Texto padrão atualizado para parcelas vencidas; textos personalizados preservados. Sem migração de banco.

### 0.10.8
Resumo financeiro sem nome do plano e vencimento em DD/MM/AAAA. Parcelamento exclusivamente definido pela oferta, inclusive na API. Manual PDF selecionável/enviável pela mídia em Configurações: quando configurado, surge antes do termo, com visualizador do navegador, tela cheia, download e aceite obrigatório. Versão SHA-256 validada pela API e registrada em auditoria com responsável/data. Sem manual configurado, mantém o fluxo anterior. Não usa serviço externo Issuu; navegação e zoom dependem do leitor PDF do navegador, com download para dispositivos sem suporte. Modais com controles e tipografia uniformizados.

### 0.10.9
Rematrícula no mobile até 700px em um único nível: removidos bordas, sombras, fundos e paddings dos cartões aninhados, mantendo apenas o espaçamento externo da página. Termo sem caixa interna, confirmação em largura total. Desktop e aviso danger preservados.

### 0.11.0
Correção do login: política Referrer-Policy same-origin evita origem opaca/null em POST local. Validação normaliza esquema, host e porta e aceita somente origens dos endereços home/site configurados no WordPress. Nonce e limite de tentativas preservados. Após atualizar, limpar cache e recarregar completamente a página de login.

### 0.12.0 — Coligadas
Coligadas/CNPJs em Configurações, com edição em modal. Pessoas, endereços pessoais, usuários e cadastros de apoio da pessoa permanecem globais. Alunos, vínculos acadêmicos/familiares da ficha, períodos, cursos, turnos, planos, turmas, matrículas e todo financeiro têm CODCOLIGADA. FKs compostas bloqueiam referências incompatíveis. RA e pessoa são únicos dentro de cada coligada. Seleção de trabalho por usuário da equipe; sem segregação de permissões por CNPJ nesta versão (os perfis existentes continuam autorizados a gerir as coligadas).

Migração 14 cria coligada 1 e atribui a ela os dados atuais. Configurações antigas permanecem na coligada 1. Após atualizar, entrar no WP Admin para migração automática, ou executar Verificar banco. A DDL MySQL não é transacional: fazer backup antes da atualização. Preencher o CNPJ da coligada inicial em Configurações.

Rematrícula entre coligadas: configurar o próximo período na origem, cadastrar período equivalente no destino (mesmo código e datas), escolher a coligada de destino na turma de origem e selecionar a próxima turma. Criar a oferta na coligada de destino. O portal mostra a razão social/CNPJ. A confirmação cria ou reutiliza a ficha local da mesma pessoa, preserva RA (conflito com outra pessoa bloqueia), replica vínculos vigentes se a ficha de destino não tiver vínculos e exige conferência administrativa se responsáveis financeiros existentes divergirem. Histórico/contratos/débitos de origem ficam na origem; novo contrato aguarda o Financeiro do destino. Pessoas e usuários nunca são duplicados. Parcelas vencidas continuam bloqueando. Na reprovação após troca de CNPJ, cancela cobranças futuras do destino e gera contrato pendente próprio na origem; não transfere recebimentos entre empresas.

Período vigente, identidade do colégio, pontualidade, apresentação, mensagem de bloqueio e manual são configurados por coligada. Numeração de pessoas é global. APIs de integração aceitam `codcoligada` na query e devolvem esse campo nos registros. Coleções usam a coligada selecionada por padrão. Detalhes por ID continuam disponíveis ao administrador para todas as coligadas. Documentação: [coligadas](docs/coligadas.md).

## Exportação seletiva — 0.12.1
No Portal, entre em **Exportação** (administrador) ou use `[erp_exportacao]`. Disponível também no WP Admin, ERP → Exportação, e nas Configurações. Selecione coligadas, categorias ou tabelas individuais; baixe um JSON com registros, códigos, referências, contagens e intervalo da coleta. Inclui alunos, pessoas, responsáveis, estrutura, matrículas, financeiro, auditoria e configurações de identidade visual/cores. Pessoas e contas vinculadas são globais. Contas exportadas não incluem senhas, hashes, chaves ou tokens; operações de idempotência não são exportadas.

Logo, foto, manual e documentos permanecem referências/IDs; os arquivos binários devem ser copiados separadamente. A exportação não é um backup nem uma restauração automática: relações com tabelas desmarcadas podem apontar para registros ausentes. Os lotes usam cursor pela chave primária (incluindo chaves compostas), 200 registros por requisição. Não existe snapshot entre requisições; evite mudanças enquanto exporta. Exportações grandes consomem memória do navegador. Não cria arquivo público no servidor.

REST autenticado e restrito a admin: `GET /exportacao/catalogo`, `POST /exportacao/dados` (`tabela`, `coligadas`, `cursor`), `POST /exportacao/configuracoes` (`coligadas`, `categorias`).

### 0.12.2 — Histórico escolar anterior
Na ficha do aluno, a aba **Histórico escolar anterior** permite consultar escolas anteriores. Administradores podem cadastrar/editar em modal uma escola com nome, CNPJ opcional, endereço completo e observações, vários anos letivos (período, ano, série, curso e resultado opcional), disciplinas, nota final ou conceito e tipo de disciplina. Os tipos ficam em Configurações e pertencem à coligada selecionada, com edição, ativação/inativação e exclusão bloqueada quando utilizados.

Migração 15 cria quatro tabelas próprias: tipos_disciplina, historicos_anteriores, historico_anos e historico_disciplinas, com FKs de propriedade e índices. O histórico pertence à ficha local do aluno e à sua coligada, sem criar matrícula ou financeiro. Após atualizar, entrar no WP Admin para aplicar a migração; fazer backup antes. Não homologado em MySQL/WordPress real.

Salvamento transacional com idempotência, versão do histórico para evitar sobreposição, IDs de filhos preservados e auditoria do conjunto antes/depois. Remover anos/disciplinas no modal e salvar exclui os registros removidos; excluir escola exclui seu histórico inteiro após confirmação. Histórico e tipos estão na exportação seletiva; as APIs de alunos incluem historicos_anteriores. Secretaria consulta na ficha, alterações somente por admin. Não gera ainda documento oficial do histórico escolar.

### 0.12.3 — Portal familiar, empresa financeira e tema
Pessoas e contas continuam globais. O portal familiar mostra uma entrada por pessoa/aluno, com todas as fichas autorizadas em coligadas diferentes; a troca é somente entre alunos, sem seletor ou rótulo de coligada. Acadêmico, financeiro e ofertas consultam o período vigente em cada coligada, independentemente de parâmetros enviados pelo navegador. Cada ficha é autorizada por escopo: vínculo financeiro não libera acadêmico e vice-versa. Equipe mantém seleção de trabalho. Não altera os vínculos de responsáveis nem transfere financeiro entre empresas.

Contratos e lançamentos das APIs de integração e exportação completa/seletiva recebem `coligada` (codcoligada, nome, razao_social, cnpj), `coligada_nome` e `coligada_cnpj`. Proprietário vem do registro, nunca da seleção do usuário.

Tema básico `ERP Educacional Portal` distribuído em theme/erp-educacional-portal, copiado para a pasta de temas do WordPress e ativado na ativação do plugin. Página do portal criada/reutilizada e definida como página inicial estática. Atualizações de uma instalação existente executam o primeiro preparo automaticamente ao entrar no WP Admin, após o banco estar pronto. Reativar o plugin reaplica tema/página inicial. O preparo concluído não é imposto em todos os acessos: alterações posteriores de tema feitas pelo admin permanecem. Configuração anterior fica guardada em ederp_portal_previous_site; não há restauração automática ao desativar.

A instalação requer escrita na pasta de temas. Falha fica explícita em aviso administrativo e será tentada novamente no próximo acesso. Não substitui diretório de tema não marcado como pertencente ao ERP. Fonte Inter carregada pelo Google Fonts com display=swap e alternativas locais; fonte não é embutida no ZIP. Tema evita dependência PHP fatal se o plugin for desativado. Sem nova migração de banco além da versão 15 já existente. Testado com SQLite/WP stubs e JSDOM; ativação real de tema, autenticação e MySQL precisam de homologação.

### 0.12.4 — Visão dos responsáveis
Tabela acadêmica no portal familiar apresenta Situação, Data da matrícula (dd/mm/aaaa), Contratos, Período (nome/código legível), Curso (nome), Turma e Turno. Oculta IDs internos de matrícula, período, curso e turma. APIs e telas de gestão mantêm os campos originais. Cartão inicial de rematrícula identifica o período de destino e exibe Disponível de dd/mm/aaaa até dd/mm/aaaa; a turma continua na etapa própria. Oferta inclui periodo_destino (codperiodo, codigo, descricao). Sem migração de banco.

### 0.12.5 — Gestão financeira mobile
Consultas separadas em Lançamentos e Contratos aguardando parcelas. Filtros em seção própria, resumo dos valores filtrados e operações em botões que abrem modais, sem formulários escondidos dentro de acordeões. Celular até 700px usa cartões com valores essenciais; Detalhes mostra descontos e valor líquido. Datas dd/mm/aaaa e moeda brasileira. Seleção individual/em lote, Selecionar todos disponível no mobile, limite de 100 preservado. Registrar baixa no cartão abre a operação com lançamento preenchido. Operações atualizam consultas ao concluir, preservando endpoints, permissões e regras financeiras.

Validado em Chromium com tela de 390px, sem transbordamento horizontal; detalhes e baixa em modal, envio da baixa, testes de edição individual/lote e sintaxe. Sem migração de banco.


## Chat por canais — 0.12.9

Após atualizar, entre no WP Admin com o administrador para aplicar a migração 16 e instalar os novos perfis. No Portal, abra Conversas → Gerenciar canais → Novo canal. Escolha nome, coligada e usuários de Secretaria, Coordenação ou Orientação. Perfis personalizados com estes nomes também podem ser incluídos. Atribua os perfis na tela Perfis e acessos; o perfil Supervisão vê e responde em todos os canais, mas não administra seus cadastros. O administrador do WordPress vê tudo e configura os canais.

Menu Conversas e shortcode `[erp_chat]`. Responsáveis com vínculo vigente acadêmico, financeiro ou de rematrícula só iniciam conversa com canais das coligadas dos filhos. Não há conversa direta com usuários. Cada conversa pertence ao canal e à pessoa responsável. A equipe do canal inicia contato em Nova conversa, escolhendo canal e responsável com conta vinculada. Histórico permanece ao desativar o canal; novos envios ficam bloqueados. Remover um atendente retira seu acesso ao canal. Supervisão não concede administração WordPress nem acesso automático às demais áreas do ERP.

API autenticada `/wp-json/erp-educacional/v1/chat`: canais GET/POST; atendentes GET (admin); canais/{id}/responsaveis GET (equipe); conversas GET/POST; conversas/{id} GET; conversas/{id}/mensagens GET/POST; conversas/{id}/leitura POST; anexos/{id} GET. Escritas de canais, início e mensagens exigem Idempotency-Key e possuem transações. A leitura atualiza somente o cursor da própria conta. Paginação de conversas por before, mensagens por before/after. Respostas privadas/no-store. Anexos enviados no JSON com nome/conteudo base64, validados por Fileinfo e tipo real. Limite: 3 arquivos e 5 MB no total; PDF, JPG, PNG, WEBP e TXT. Conteúdo salvo em tabela privada, sem URLs públicas do WordPress. Download autorizado por conversa. Requer PHP Fileinfo; limite post_max_size e pacote MySQL precisam acomodar uma requisição de aproximadamente 7 MB.

Atualização das mensagens a cada 7 segundos com o portal aberto; sem integração com WhatsApp, push fora do portal, presença, chamadas ou áudios gravados nesta versão. Nenhum envio offline é confirmado; o texto e anexos ficam disponíveis para tentar novamente. Horários armazenados em UTC, exibidos no fuso do dispositivo. As tabelas chat_canais/chat_membros/chat_conversas/chat_mensagens/chat_anexos/chat_leituras usam FKs e propriedade de coligada. Contas/pessoas compartilhadas permanecem sem coligada.

Validação: SQLite com stubs WordPress para autorização entre famílias, canais e coligadas, supervisão, histórico, idempotência e anexos privados; JSDOM para fluxo; Chromium 390px/desktop para layout. Migração dbDelta/MySQL, autenticação e limites do servidor devem ser homologados na instalação real.

Exportação seletiva inclui categoria Chat com canais, membros, conversas, mensagens, anexos privados em base64 e leituras. A exportação de anexos pode produzir arquivos grandes e é exclusiva do administrador.


### Campos adicionais (0.12.13)
Em Configurações → Campos adicionais, cadastrar nome, chave imutável, tipo, opções, ordem e visibilidade. Os campos são globais, pois Pessoas são compartilhadas entre coligadas. Não exibidos no cadastro permanecem na aba Campos adicionais da ficha do aluno. Apenas administradores configuram campos e editam valores na ficha. O perfil pessoal não permite editar os campos adicionais nesta versão. Inativação preserva os valores armazenados.

As rotas existentes POST /integracao/pessoas e PATCH /integracao/pessoas/{id} aceitam `campos_adicionais` como objeto de chave/valor, por exemplo `{"campos_adicionais":{"nacionalidade":"BRASILEIRA"}}`. Datas usam AAAA-MM-DD, números ponto decimal e listas valores exatos cadastrados. Omitir uma chave preserva seu valor; string vazia limpa o valor. Os payloads de pessoas/alunos incluem esse objeto. A conexão e conferência dos requerimentos do Fluent Forms será uma etapa posterior.

Validado com PHP-WASM/SQLite e JSDOM; migração dbDelta/foreign keys não executada em um MySQL de produção.


### Grupos de campos (0.12.14)
Configurações → Grupos de campos permite criar/editar nome, ordem e situação. Cada campo adicional deve pertencer a um grupo. Na ficha do aluno, cada grupo ativo com campos ativos aparece como aba usando seu nome. Edição dos valores continua exclusiva do administrador.

Em Perfis e acessos, marque os grupos autorizados na seção Grupos na ficha do aluno. Autorizações de múltiplos perfis se somam. O acesso ao grupo não libera sozinho a tela geral de alunos; a área Alunos precisa estar liberada também. Novos grupos ficam exclusivos do administrador até concessão explícita. Dados retornados em pessoas/alunos e definições de campos respeitam as permissões, evitando acesso por chamada direta de API. Grupos inativos não exibem dados e preservam seus valores. Não são novos itens no menu principal: são botões dentro da ficha.

Migração 18 cria o grupo inicial Dados complementares para os campos existentes, sem alterar suas chaves ou valores. Definições e grupos são compartilhados entre coligadas. Exportações incluem grupos e permissões. As rotas /grupos-campos (GET/POST) consultam/configuram grupos; /campos-adicionais passa a receber idgrupo.

Validação: PHP-WASM/SQLite para migração lógica e autorização; JSDOM para abas por grupo e modais de perfis. dbDelta em MySQL e aparência no WordPress precisam de validação no ambiente da escola.


### Exclusão e labels (0.12.15)
Os botões Excluir em Configurações removem campos e grupos, exclusivamente para administradores. A exclusão de campo exige confirmação em modal e remove seus valores nas pessoas na mesma transação, com auditoria e idempotência. Grupos com campos vinculados não podem ser excluídos: transfira ou exclua seus campos primeiro. Nomes de campos e grupos preservam a capitalização digitada; valores pessoais continuam seguindo sua normalização. Não há conversão automática de nomes antigos, que podem ser corrigidos via Editar.

A ficha mostra Dados do aluno → Pais e responsáveis → Matrículas e turmas → Financeiro → Histórico escolar anterior → grupos adicionais (por ordem configurada), respeitando permissões e mantendo os nomes próprios dos grupos.


### Ajustes de configurações (0.12.16)
Corrigida a definição do identificador antes do registro das rotas de exclusão. Teste de registro verifica correspondência de URLs numéricas e permissões. Tipos de disciplina recebem linhas com espaçamento, nome à esquerda e ações alinhadas; no mobile as ações ficam abaixo do nome. O desconto por pontualidade mostra o valor cadastrado por parcela fora do modal e atualiza após salvar. Removido o link do personalizador WordPress da tela do colégio; personalização interna permanece.


### Pessoas por API (0.13.0)
Em Configurações → Integração de pessoas por API, o administrador informa URL HTTPS pública, usuário e senha HTTP Basic, caminho da lista (data por padrão; vazio para raiz) e parâmetro de página (page). O Testar conexão retorna campos descobertos e até três registros de exemplo. Depois Mapear campos associa caminhos JSON com ponto a campos nativos ou adicionais, por bloco Aluno/Pai/Mãe/Outro/Responsável financeiro. Cada destino aparece uma vez por bloco. Pode configurar valor padrão e tradução JSON, por exemplo {"C":"2","S":"1"} para IDs de estados civis. Nascimento DD/MM/AAAA e sexo M/F são convertidos. País e estado requerem códigos ISO/UF; demais códigos podem ser traduzidos. Número e complemento combinados precisam de conferência, sem divisão automática.

É obrigatório escolher um ID externo estável do requerimento antes de buscar. O JSON Fluent Forms analisado anteriormente não incluía entry_id: ajustar endpoint na origem. A identidade combina host, caminho do endpoint e esse ID; mudanças em per_page não duplicam registros. Mudanças de ID, host ou caminho definem outra fonte. Buscar para conferência lê uma página por acionamento (sem polling ou laço automático). Recebidos ficam congelados; nova busca não sobrescreve requerimentos existentes. A configuração aceita uma conexão nesta versão.

Tela Requerimentos / shortcode [erp_requerimentos]: selecione criar pessoa, aproveitar pessoa existente por sugestão de CPF ou nome+nascimento, repetir pessoa já selecionada em outro bloco, ou ignorar. Confira e corrija os dados antes da confirmação. Sugestões não mesclam nem sobrescrevem pessoas. Confirmar cria somente pessoas e contas WordPress; atribuição de Aluno/RA, vínculos familiares e matrícula continuam na ficha do aluno, em etapa posterior. O cadastro usa a numeração normal do ERP; o ID do requerimento não vira código da pessoa. Repetições de confirmação são idempotentes e erros revertem toda a confirmação. Homônimos podem exigir preencher o nome de usuário manualmente no modal.

O administrador configura/testa/busca; perfis com Requerimentos liberado e capability de gestão de pessoas conferem e confirmam. Libere o menu em Perfis e acessos para a Secretaria já configurada. Campos adicionais mapeados exigem acesso ao grupo ativo: não é permitido confirmar campos que o perfil não pode conferir. Pais/mães/financeiro não ganham automaticamente atribuições sem aluno.

A senha é criptografada AES-GCM com chave derivada do salt WordPress e jamais devolvida nas respostas; deixar o campo vazio mantém a senha. Alteração do salt exige recadastrar senha. HTTP seguro do WordPress bloqueia URLs não públicas, usa HTTPS e valida TLS, não segue redirecionamentos (evita encaminhar credenciais) e limita resposta a 2 MB / 20s. Bloqueios de Cloudflare/autenticação aparecem como HTTP de origem. Anexos, fotos, arrays de contatos e dados não mapeados não são importados automaticamente.

REST: /api-pessoas/configuracao GET/POST, /testar POST, /buscar POST (pagina), /requerimentos GET, /requerimentos/{id} GET, /requerimentos/{id}/confirmar POST. Escritas de configuração, busca e confirmação usam Idempotency-Key; permissões e nonce seguem o ERP. A fila é global porque os cadastros de pessoas são compartilhados entre coligadas. Exportação de Pessoas inclui a fila; credenciais não são exportadas.

Validado com resposta HTTP simulada, PHP-WASM/SQLite e JSDOM: criptografia/autenticação, descoberta, conversões, fila sem criar pessoas, duplicidade, confirmação idempotente e rollback, além de registro de rotas existente. Não foi validada conexão real com o CRM nem migração dbDelta em MySQL.


### CPF e configurações sob demanda (0.13.2)
Esta versão substitui o ID externo pelo CPF da pessoa principal para identificar requerimentos. Mapear CPF no bloco Aluno (ou na pessoa principal quando não houver bloco Aluno) é obrigatório para buscar; documento normalizado em 11 dígitos. campo_id é mantido apenas para compatibilidade e deixa de ser necessário. A tabela da fila ganha cpf_origem com unicidade. Migração associa CPF aos registros anteriores quando disponível; registros antigos sem CPF continuam conferíveis. Não converte CODPESSOA em CPF: a PK interna permanece intacta.

Conferência sugere somente cadastros pelo CPF, evitando consultas por nascimento ausente. Na criação, um CPF já cadastrado reaproveita a pessoa sem atualizar dados. Novas pessoas continuam submetidas à validação existente de CPF e demais campos.

Configurações agora possuem dez abas: período/rematrícula, colégio/cores, coligadas, pontualidade, numeração, estados civis, tipos de disciplina, grupos, campos e API. Somente a aba inicial busca dados no carregamento; as demais carregam ao abrir. Conteúdos são mantidos enquanto a página está aberta e atualizados após salvar. Testes comprovam uma consulta inicial e ausência de novas chamadas ao revisitar abas já carregadas.

### Requerimento público (0.19.0)

A página **Requerimento de matrícula** é criada automaticamente ao abrir o painel WordPress após atualizar. Em **Configurações → Requerimento público**, copie o endereço da coligada e personalize os textos ou encerre o recebimento. Também é possível usar `[erp_requerimento coligada="1"]` em outra página.

Os envios entram em **Requerimentos → Formulário público**. Pessoas, contas WordPress, aluno e vínculos só são criados após conferência e aprovação. A matrícula e a cobrança continuam no fluxo próprio da secretaria. Consulte [o guia](docs/REQUERIMENTO-PUBLICO.md) para permissões, campos, documentos e PDF.

### Ajustes do requerimento (0.19.1)

Nacionalidade aparece primeiro nos dados de cada pessoa. Para brasileiros, a UF de nascimento filtra as cidades. Outra nacionalidade permite informar a nacionalidade e o local de nascimento. Curso pretendido e ano/série são listas, com faixas do Fundamental I, Fundamental II e Ensino Médio; cursos ativos vêm da coligada do requerimento. O responsável financeiro oferece Pai, Mãe ou Outro. Nas autorizações de retirada, Pai/Mãe reaproveitam os dados informados e Outro abre o cadastro. A versão mantém o schema 36 e preserva os valores de requerimentos anteriores durante a conferência.


### Requerimento da API em etapas (0.19.2)

Turno pretendido oferece somente Matutino e Vespertino. A conexão existente com o endpoint de requerimentos do CRM recebe automaticamente o mapeamento preparado ao abrir a administração após a atualização. Usuário, senha criptografada e opções de conexão são preservados. Em Configurações → Integração de pessoas por API também é possível aplicar o modelo, revisar o mapeamento e conferir a coligada de destino.

Em Requerimentos → Importados por API, Conferir abre as mesmas cinco etapas do formulário público. A aprovação cria ou aproveita pessoas, aluno, responsáveis e autorizações de retirada, sem matrícula ou cobranças. O responsável acadêmico não é presumido quando a origem não o informar. Campos adicionais mapeados são conferidos e importados mesmo fora do cadastro/ficha. Listas preservam todas as respostas, uma por linha. URLs de foto e documentos são preservadas como referências de origem; não há download remoto automático.

O modelo foi preparado com o formulário exportado e os 86 nomes de campos do retorno anterior. Campos ausentes na resposta da origem, como pai/mãe no retorno anterior, precisam ser enviados pela API ou completados pela secretaria. A consulta real neste ambiente retornou HTTP 403; a integração ao vivo precisa ser verificada no WordPress da escola. O mapeamento pode ser aberto sem testar novamente a conexão.

Detalhes: [Requerimento público e API](docs/REQUERIMENTO-PUBLICO.md). Migração 36 mantida.


### Compatibilidade com o retorno atual do CRM (0.19.3)

O modelo de requerimento também reconhece `aluno_nome`, `endereco_aluno_rua`, `endereco_aluno_complemento`, `endereco_aluno_cidade`, `endereco_aluno_estado`, `endereco_aluno_pais`, `endereco_aluno_bairro` e o CEP em `endereco_aluno_dep`. Mantém os nomes anteriores do Fluent Forms como alternativas. Mapeamentos já salvos são preservados. A busca e a conferência foram verificadas no ERP da escola; nenhum cadastro foi aprovado durante essa verificação. Migração 36 mantida.


### Largura do portal e resumo da parcela (0.19.4)

No desktop, a partir de 1100 px, `.journey-content` utiliza `width: 100%` e `max-width: 100%`, com margens laterais iguais. Os contêineres das telas e as tabelas acompanham essa largura; um único seletor de contexto ocupa a linha inteira.

O número da parcela é um link visual para **Resumo da parcela**, na ficha do aluno e no portal da família. Na gestão, o vínculo Contrato / parcela e a ação Detalhes abrem o mesmo modal. Removido o botão Ver descontos das linhas. As ações Abrir fatura/Pagar e Recibo têm espaçamento uniforme e se acomodam à largura disponível.

O resumo exibe aluno/RA quando presentes na tela, contrato, vencimento, situação, valor original, desconto incondicional, valor líquido, pontualidade prevista/concedida, juros, multa, valor pago e saldo. Inclui detalhamento das bolsas e cancelamento quando disponíveis. Fatura e recibo conservam as permissões e condições anteriores. O valor líquido continua sem deduzir a pontualidade prevista. A abertura usa os dados autorizados já carregados, sem consultar o Educbank ou alterar lançamentos. Fechar devolve o foco ao link.

Validação: testes dos fluxos financeiros, ficha, permissões, recibos, edição/baixa, descontos e paginação; Chromium nas três telas em 320, 390, 1024, 1280, 1440 e 1920 px, sem rolagem horizontal da página e com modais ajustados ao viewport. Os testes antigos `payment-ui.cjs` e `workflow-ui.cjs` continuam com as mesmas falhas reproduzidas na versão 0.19.3, relacionadas aos fluxos anteriores de rematrícula e formulários. Nenhuma alteração de schema ou regra financeira.


### Convites para criação de senha (0.19.5)

Novas pessoas recebem usuários WordPress com senha aleatória; o nascimento deixa de ser usado como senha inicial. A criação e a edição de pessoas exigem e-mail válido, incluindo importação CSV, conferência de requerimentos/API, Meu perfil e edição dos contatos do aluno pela família. O envio público permanece pendente até a aprovação da secretaria.

O convite de primeiro acesso é enviado ao e-mail da pessoa. Ao tornar a pessoa aluno e vincular responsáveis acadêmicos, eles também recebem o convite da conta do aluno. Assunto, nome completo, RA, usuário e botão **Criar senha do aluno** deixam explícito qual conta será ativada. Responsáveis apenas financeiros não recebem essa cópia. Contatos compartilhados são aceitos; cada convite identifica o usuário, e a recuperação de senha dessas contas deve ser solicitada pelo nome de usuário.

O HTML acompanha nome, logo e cores da identidade visual da coligada, com a fonte Inter usada no portal e fontes alternativas para clientes de e-mail sem suporte a fontes externas. O transporte continua sendo `wp_mail`, compatível com o serviço SMTP já instalado. O link utiliza as chaves nativas WordPress (validade padrão de 24 horas e uso único após a definição), apontando para a página de criação de senha do ERP.

Uma fila em metadados dos usuários compartilha a transação do cadastro. O WP-Cron processa até 10 contas por execução e tenta novamente falhas de transporte, com espera progressiva e limite de cinco tentativas. É necessário manter o WP-Cron ou o cron de servidor funcionando. Em **Usuários → Editar**, quem possui permissão de redefinir senha pode consultar o estado e reenviar o convite enquanto a conta ainda não tiver senha própria. Chaves reutilizadas entre destinatários são armazenadas criptografadas; senhas e chaves não entram na auditoria nem nas respostas da API.

Mudanças de contato e revogação de atribuição acadêmica invalidam convites pendentes anteriores. Senhas já definidas e contas existentes antes desta versão são preservadas; não ocorre redefinição nem disparo em massa durante a atualização. Schema 36 mantido.


### Ordem do requerimento (0.19.6)

A etapa do aluno começa por Curso pretendido, Ano/série pretendido e Turno pretendido, seguida de Nome completo e Data de nascimento. Os demais campos seguem na ordem anterior. A alteração é somente de apresentação no formulário compartilhado de preenchimento e conferência, preservando validações, valores e mapeamentos. Schema 36 mantido.


### Endereço do aluno e consulta por CEP (0.19.7)

No requerimento e na conferência, o aluno deve ter rua/logradouro, número (aceita S/N), bairro, CEP, país, UF e cidade preenchidos para endereços brasileiros. Complemento é opcional. A validação também ocorre no servidor, inclusive na aprovação dos requerimentos recebidos por API. Os endereços dos responsáveis continuam podendo copiar o endereço do aluno. Para exterior, rua, número, país, estado/região e cidade são obrigatórios; complemento, bairro e código postal são opcionais.

O CEP vem primeiro no bloco de endereço. Ao digitar oito dígitos ou sair do campo, o formulário consulta `GET /wp-json/erp-educacional/v1/publico/cep/{cep}` e preenche rua, bairro, UF e cidade. O servidor consulta somente o host HTTPS fixo do ViaCEP, sem enviar dados da família, com cinco segundos de timeout, sem redirecionamentos e com resposta limitada a 16 KB. Há cache de um dia para encontrados, cinco minutos para não encontrados e limite por IP de 180 consultas por hora. Essa rota retorna somente dados postais públicos; as demais permissões do ERP são preservadas.

Número e complemento são informados pelo usuário. Correções feitas durante a consulta e respostas antigas de outro CEP são preservadas/ignoradas conforme o caso. Se o serviço falhar, não encontrar o CEP ou retornar informações parciais, é possível completar o endereço manualmente. Abrir um requerimento já salvo não dispara consultas nem substitui seus dados. Não há alteração de schema.


### Requerimento em celulares (0.19.8)

Até 767 px de largura, os campos do requerimento público e da conferência em modal passam a uma coluna. Campos têm pelo menos 52 px de altura, texto de 16 px e 22 px entre as linhas; botões e rótulos de opções têm alvos de toque de pelo menos 48 px. A navegação entre etapas usa botões em largura total. A partir de 768 px, permanecem duas colunas. As regras de cadastro, obrigatoriedade, consulta por CEP e dados não mudam.

Os CEPs são consultados online no ViaCEP, sem uma lista completa importada no ERP. Cada resultado encontrado pode permanecer em cache por até 24 horas, e um CEP não encontrado por até cinco minutos. Após a expiração, a próxima consulta busca os dados então disponíveis no serviço; não há importação periódica de toda a base de CEPs.


### Exclusão de lançamentos financeiros (0.19.9)

Em Gestão financeira → Consultar lançamentos, selecione o aluno e abra ☰ → **Excluir lançamento** na parcela. O modal identifica aluno, contrato, parcela, situação e valores; exige motivo antes da confirmação. O administrador do WordPress pode excluir também títulos pagos ou com baixa parcial. O funcionário com perfil **Financeiro**, capacidade `erp_excluir_lancamentos` e menu financeiro habilitado pode excluir apenas títulos sem pagamentos. Secretaria, responsáveis, alunos e perfis com mera consulta não recebem essa autorização. A regra é conferida no servidor com o registro bloqueado, inclusive em chamadas diretas à API.

A exclusão é lógica: o lançamento deixa de compor listas, totais, portal, recibos, APIs operacionais e inadimplência que bloqueia rematrícula. Preserva valores originais, cronograma contratual, baixas, estornos, vínculos e auditoria com data UTC, usuário e motivo. Não muda a situação acadêmica e não recria a parcela ao pedir geração novamente. A exportação administrativa completa mantém os títulos excluídos com seus metadados para backup.

**A exclusão afeta somente o ERP. Não cancela fatura, não estorna nem devolve pagamento no Educbank.** As filas e os retornos posteriores ficam ignorados para esse título, com histórico do resultado. Uma cobrança remota que precisar ser cancelada ou estornada exige tratamento financeiro separado. Requisições remotas que já estavam em execução não podem ser desfeitas pela exclusão local.

Endpoint autenticado: `POST /wp-json/erp-educacional/v1/lancamentos/{id}/excluir`, corpo `{"versao": 1, "motivo": "Registro duplicado"}`, nonce WordPress (ou autenticação REST nativa autorizada) e cabeçalho `Idempotency-Key`. A operação verifica coligada de trabalho, papel, capacidade, menu, versão e pagamentos atuais; retorna o identificador e a data da exclusão. Não aceita situação ou valores enviados para contornar a regra.

Validação automatizada: `tests/financial-deletion.php`, `tests/financial-deletion-educbank.php` e `tests/financial-deletion-ui.cjs`. As suítes SQLite e mocks não substituem homologação das migrações e bloqueios concorrentes em WordPress/MySQL real.


### Requerimento e e-mail escolar do aluno (0.19.10)

O requerimento público e sua conferência não pedem e-mail, empresa nem profissão na seção do aluno. Empresa e profissão permanecem nos responsáveis; o e-mail de cada responsável continua obrigatório. O cadastro geral de Pessoas conserva seus campos. Dados profissionais já recebidos por mapeamento da API permanecem disponíveis para importação e não são apagados de cadastros existentes.

Em **Configurações → Colégio**, informe **Domínio dos e-mails dos alunos** (por exemplo, `alunos.colegio.com.br`). Se estiver vazio, a aprovação usa o domínio do e-mail cadastrado do colégio ou, como alternativa, o host de seu site cadastrado. Não utiliza o Host enviado pelo visitante. Sem nenhuma dessas configurações válidas, o requerimento permanece pendente e a aprovação solicita configurar o domínio. A configuração é por coligada.

Na aprovação, a nova Pessoa do aluno e sua conta WordPress recebem `usuario.final@dominio`. A geração ocorre sob o mesmo controle de criação das contas: homônimos tentam sobrenomes anteriores; usuário ou e-mail escolar ocupado exige outra combinação ou escolha manual na conferência. O endereço respeita o limite de 100 caracteres da conta WordPress. O endereço enviado no requerimento não determina o e-mail escolar de uma nova pessoa. Aprovar novamente é idempotente; aproveitar uma pessoa existente ou trocar o domínio não altera seus contatos anteriores. A aprovação guarda o endereço gerado no histórico, inclusive nos requerimentos da API.

A geração cadastra o endereço no ERP e no WordPress; **não cria uma caixa postal** no Google Workspace ou outro provedor. Os convites mantêm a senha inicial aleatória e o link de criação de senha, incluindo o envio do acesso do aluno ao responsável acadêmico vinculado.

Em **Pessoas autorizadas a retirar o aluno**, marque **Pai**, **Mãe** ou ambos. É obrigatório selecionar ao menos um dos dois já informados na filiação. Não é preciso repetir o cadastro deles; os dados são aproveitados dos vínculos. **Adicionar outra pessoa autorizada** permite registrar outros nomes, parentesco, contatos e documentos. A exigência é validada também no servidor, para envio e conferência. Os requerimentos pendentes anteriores podem precisar dessa seleção antes da aprovação.

Sem novas tabelas ou alterações de schema. Validação específica: `tests/admission-student-identity.php`, `tests/admissions-ui.cjs`, `tests/public-admissions.php`, `tests/fluent-admission-api.php` e `tests/school-identity.php`.


### Correção do carregamento do ERP (0.19.11)

Corrige o erro crítico `Class "EducacionalERP\Presentation\Admin\Access" not found` ao carregar os recursos do ERP no `wp-admin` ou portal. A classe `Pages` importa `EducacionalERP\Infrastructure\WordPress\Access`, usada ao publicar as permissões para a interface. A atualização não requer migração de banco; schema 37 mantido.

O teste `tests/admin-assets.php` reproduz a falha antes da correção pelo hook `admin_enqueue_scripts` e executa o método compartilhado com o portal. Verifica administrador, Financeiro, Secretaria e Aluno, configuração REST, nonce, scripts, estilos e revogação de permissões. `tests/portal-render.php` também executa o carregamento completo da renderização. Testes automatizados usam funções WordPress simuladas e SQLite, sem acesso ao site de produção.


### Exclusão financeira em lote (0.19.12)

Em **Gestão financeira → Consultar lançamentos**, selecione o aluno, aplique o filtro e marque as parcelas nas caixas de seleção. **Selecionar todos** marca os lançamentos disponíveis do resultado atual. Use **Excluir selecionados** para conferir aluno, quantidade, valores, contrato, parcela, vencimento e situação, informar um motivo e confirmar. O limite é de **100 lançamentos por operação**. Mudar de filtro ou aluno limpa a seleção; itens selecionados que não permitem edição desabilitam **Editar selecionados**.

A exclusão aplica as mesmas regras da opção individual: administrador do WordPress pode excluir pagos ou baixas parciais; funcionário com perfil Financeiro e permissão de exclusão pode excluir somente sem pagamentos. Apenas consultar ou editar o financeiro não concede exclusão. A autorização considera os registros atuais no servidor, e o lote inteiro deve pertencer à coligada de trabalho.

O processamento é atômico: todos os itens são bloqueados e validados antes das exclusões. Versão desatualizada, pagamento posterior à seleção, falta de permissão, título inexistente ou falha de gravação desfazem todo o lote. Reenviar a mesma operação não duplica exclusões. Cada título recebe motivo, usuário, data e auditoria própria, ligados pela mesma chave da operação.

A exclusão continua sendo lógica, preservando pagamentos, contratos, cronogramas e backup. **Não cancela faturas nem estorna pagamentos no Educbank.** Filas e retornos dos títulos excluídos ficam ignorados. Sem alteração de schema.

REST autenticado: `POST /wp-json/erp-educacional/v1/lancamentos/excluir-lote` com `{"lancamentos":[{"idlancamento":123,"versao":4}],"motivo":"Registros duplicados"}`, nonce ou autenticação nativa REST autorizada e cabeçalho `Idempotency-Key`. Retorna `excluidos` e a lista dos identificadores com a data de exclusão. Não aceita IDs duplicados ou situação enviada pelo cliente como autorização.

Validação específica: `tests/financial-deletion-batch.php`, `tests/financial-deletion-batch-ui.cjs` e cenários de lote em `tests/financial-deletion-educbank.php`, além da regressão da exclusão individual e do carregamento do admin/portal. Testes com SQLite e WordPress simulado não substituem a homologação de bloqueios concorrentes em MySQL real.
