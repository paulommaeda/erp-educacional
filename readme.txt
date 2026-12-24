=== ERP Educacional ===
Contributors: paulommaeda
Requires at least: 6.4
Requires PHP: 8.1
Stable tag: 0.19.97
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

ERP acadêmico e financeiro do Colégio Journey em tabelas próprias.

== Description ==
Pessoas, alunos, responsáveis, matrículas, períodos, turmas, planos de pagamento e financeiro. Portal mobile e permissões WordPress.

== Installation ==
Instale o ZIP mantendo a pasta erp-educacional. Faça backup antes de atualizar. Para migrações, abra ERP > Configurações.

== Changelog ==

= 0.19.97 =
* Linha A receber na Gestão financeira mostra o saldo com pontualidade descontado da taxa de 7,36% do Educbank.

= 0.19.96 =
* Educbank libera matrículas e faturas de contratos ativos após a confirmação do envio para assinatura.
* A fila recupera convites já enviados e pode gerar parcelas de rematrícula antes da assinatura.

= 0.19.95 =
* Relatório Alunos com endereço, CPF, RG, gênero/sexo e data de nascimento do aluno e dos responsáveis vigentes, disponíveis na tela, no PDF e no Excel.
* PDF distribui seleções largas entre páginas A4 em paisagem.

= 0.19.94 =
* Replanejamento da quantidade de parcelas e do primeiro vencimento com prévia dos valores e opção de trocar o plano.
* Contratos assinados recebem uma proposta para nova assinatura, com preservação do PDF anterior e substituição após a confirmação.
* Educbank aguarda os cancelamentos das faturas anteriores para emitir o novo parcelamento.

= 0.19.93 =
* Cancelamento auditável de lançamentos em aberto com cancelamento das faturas vinculadas no Educbank.
* Transferências externas usam a data da solicitação para cancelar cobranças posteriores sem pagamento.
* Fila Educbank com busca, histórico por registro, pausa da fila e pausa, prioridade e reprocessamento individuais.

= 0.19.92 =
* Download de atendimentos em PDF com logo e rodapé dos contratos.
* Seleção de quem realizou o atendimento, preservando quem digitou o registro.

= 0.19.91 =
* Atendimentos usam a turma atual, inclusive ao abrir registros anteriores sem turma.
* O editor visual ganhou títulos, fontes, listas, alinhamento, cores, links e tela cheia.
* Perfis podem receber acesso e exclusão separadamente. O conteúdo fica na abertura do atendimento.

= 0.19.90 =
* Termos aditivos de bolsas e descontos por contrato, com modelos, shortcodes, PDF e assinatura própria.
* Atendimentos do aluno com editor de texto, título automático e acesso para Coordenação, Orientação e administração.

= 0.19.89 =
* Corrige o alinhamento dos botões Matricular aluno e Checklist de matrículas no cabeçalho da tela.

= 0.19.88 =
* A lista de alunos abre a ficha pelo nome. O cabeçalho oferece edição de cadastro para alterar o tipo entre Regular e AEE.
* Alunos AEE recebem um destaque suave na lista e na ficha, com cor definida nas configurações do colégio.

= 0.19.87 =
* Alinha os botões Matricular aluno e Checklist de matrículas. O checklist mostra um check verde após a confirmação do envio da matrícula ao Educbank.

= 0.19.86 =
* Exclui do envio ao Educbank matrículas e parcelas de alunos com bolsa integral. As parcelas continuam registradas no ERP.

= 0.19.85 =
* A criação automática de contas no Microsoft 365 confere o endereço institucional informado, inclusive ao reprocessar cadastros corrigidos.
* Nomes de alunos abrem a ficha nas telas de gestão e nos relatórios. Responsáveis da ficha abrem o cadastro em Pessoas.

= 0.19.84 =
* Lista de contratos com estados de assinatura em cores e filtro para cada situação, incluindo o andamento do envio automático.
* A assinatura registrada aparece na coluna de situação de envio. A confirmação manual continua na ficha do contrato.

= 0.19.83 =
* Lembretes manuais de assinatura por e-mail e WhatsApp para o responsável financeiro, com o link de convite vigente.
* Coluna Envio para assinatura na lista de contratos e acesso rápido aos lembretes.

= 0.19.82 =
* Faixas de aula por curso e turno, com migração das faixas anteriores para os turnos já vinculados e formulário adaptado a telas menores.
* Turno visível na lista de turmas e editável em turmas com matrículas, com ajuste das aulas cadastradas às faixas do turno de destino.
* Coluna Vagas mostra ocupação e capacidade por turma e período letivo.

= 0.19.81 =
* Faixas de aula compartilhadas por curso, com horários semanais distribuídos por turma.

= 0.19.80 =
* Cadastro de faixas de aula numeradas, distribuição semanal por turma e consulta das disciplinas e horários restrita a matrículas com status Cursando.

= 0.19.79 =
* Disciplinas da turma na Vida acadêmica, grade em lote para várias turmas e cadastro de horário semanal por turma.

= 0.19.78 =
* Convite de assinatura por WhatsApp via NX Systems, com configuração por coligada e situação na ficha do contrato.

= 0.19.77 =
* Troca da foto do aluno pelo responsável no portal, com atualização do cartão em Sua família na escola.

= 0.19.76 =
* Prévia de contratos com documentos obrigatórios já aprovados e envio em lote à fila de assinatura eletrônica.

= 0.19.75 =
* Envio automático do contrato ao responsável financeiro após aprovação de todos os documentos obrigatórios do aluno, com opção por coligada e acompanhamento na ficha do contrato.

= 0.19.74 =
* Microsoft 365 oferece acesso inicial autenticado e aviso opcional por e-mail aos responsáveis quando a caixa do aluno fica pronta.

= 0.19.73 =
* Microsoft 365 confirma a gravação da configuração no banco e recarrega a revisão persistida, com mensagens separadas para salvar e testar a conexão.

= 0.19.72 =
* Microsoft 365 permite enfileirar e processar alunos já matriculados com a automação de novas matrículas e transferências desligada.

= 0.19.71 =
* Microsoft 365 mantém a seção Alunos já matriculados visível e permite consultar o período antes de ativar o envio.

= 0.19.70 =
* Microsoft 365 inclui em lote alunos já matriculados por período letivo, com prévia e conferência de contas preexistentes.

= 0.19.69 =
* Microsoft 365 para estudantes com criação na matrícula, atribuição de licença e exclusão recuperável na transferência externa. Fila administrativa e status no checklist de matrículas.

= 0.19.68 =
* Importação e restauração em outro WordPress com código de verificação gerado no site de origem, inclusive para backups existentes.

= 0.19.67 =
* Educbank passa a aguardar a assinatura do contrato para criar matrícula e faturas. A fila gera automaticamente as parcelas pendentes da rematrícula assinada.

= 0.19.66 =
* Checklist de matrículas por período, turma e aluno, com checks automáticos de matrícula, documentos, convites de acesso, senhas e contrato assinado.

= 0.19.65 =
* Seleção de campos em Alunos para tela, PDF e Excel. Exportação em XLSX nos relatórios com tabelas, conforme os filtros da prévia.

= 0.19.64 =
* Relatório Parcelas detalhadas em tela e PDF, com filtros por turma, aluno, competência, vencimento e status, valor com pontualidade, descontos e valor pago.

= 0.19.63 =
* Permite corrigir a competência de uma parcela ou da sequência mensal pelo contrato, com motivo e auditoria. A regeração e a troca de plano aceitam a nova competência inicial e preservam os vencimentos.

= 0.19.62 =
* Padroniza os blocos de rótulos e valores nas fichas e nos resumos acadêmicos, financeiros e de requerimentos, com cartões que se ajustam à largura disponível.

= 0.19.61 =
* Melhora o espaçamento das ações de bolsas, descontos e modelos de contrato. Reorganiza a busca de alunos e agrupa os dados pessoais da ficha do aluno para facilitar a leitura no computador e no celular.

= 0.19.60 =
* Impressão e PDF na conferência dos requerimentos de bolsa, com logo, respostas em formulário, contatos do colégio e numeração de páginas.

= 0.19.59 =
* Conferência do Comercial antes do envio do link individual ao gerente financeiro. O link permite aprovar requerimentos de bolsa sem login, com validade de 48 horas, uso único e trilha de auditoria.

= 0.19.58 =
* Permissões separadas para consulta e vínculo e para decisão de requerimentos de bolsa. Confirmação ao solicitante com protocolo e percentual solicitado.

= 0.19.57 =
* Formulário público de requerimento de bolsa, vínculo de aluno, análise com percentual ajustável e avisos de recebimento e decisão por e-mail.

= 0.19.56 =
* Recálculo de contratos e troca do plano de pagamento com auditoria e preservação das baixas. A visão de bolsas e o relatório de contratos mostram valores originais, dia de vencimento e descontos e pontualidade por parcela e no total.

= 0.19.55 =
* Nova visão de Bolsas e descontos dos contratos com resumo por contrato e relatório Contratos em tela e PDF.

= 0.19.54 =
* Responsáveis financeiros emitem suas declarações anuais em Meu financeiro. Em Relatórios, a equipe pode filtrar a declaração por aluno e período letivo.

= 0.19.53 =
* Declaração de Quitação Anual de Débitos em Relatórios, com prévia e PDF por ano de vencimento e responsável financeiro, conferência de baixas e permissão própria.

= 0.19.52 =
* Relatório Parcelas mostra a quantidade de alunos, o total original e o total líquido no rodapé da prévia e do PDF.

= 0.19.51 =
* Relatório Parcelas usa o vencimento atual para listar meses, filtrar lançamentos e agrupar a prévia e o PDF.

= 0.19.50 =
* Relatório Parcelas com filtros por aluno e mês de competência, descontos em colunas separadas e exportação em PDF.

= 0.19.49 =
* A aprovação de requerimento com resposta Sim em dificuldades ou necessidades de aprendizagem classifica o aluno como AEE e solicita Laudos como documento obrigatório.

= 0.19.48 =
* Permissões por relatório e perfil, opção Todas nos relatórios por turma e relatório Alunos com contatos, múltiplas situações de matrícula e PDF em paisagem.

= 0.19.47 =
* Área Relatórios com lista de assinaturas por período letivo e turma, prévia na tela e PDF com a identidade da escola.

= 0.19.46 =
* Opção por coligada para enviar novas matrículas ao K8 em segundo plano, com situação por aluno, novas tentativas em falhas temporárias e envio manual disponível.

= 0.19.45 =
* Os contratos exibem uma coluna Assinado com o indicador de assinatura e um menu compacto de ações por linha.

= 0.19.44 =
* Ajusta a seleção de contratos e deixa os botões de envio e conferência ao lado da seleção da página.

= 0.19.43 =
* Contratos podem ser filtrados pela assinatura e selecionados para envio e conferência em lote, com confirmação e resultado por contrato.

= 0.19.42 =
* Avisa sobre e-mails repetidos enquanto a família preenche o requerimento e bloqueia duplicidades entre pessoas diferentes. Quando uma pessoa tem duas atribuições, o formulário permite reaproveitar seus dados.

= 0.19.41 =
* Menu Ajuda no portal com busca e artigos para a secretaria sobre requerimentos, cadastro, responsáveis, matrículas, documentos e acesso das famílias.

= 0.19.40 =
* Documentos do aluno podem ser solicitados para todos, conforme a presença de pai, mãe ou ambos, ou quando o responsável financeiro for Outro. A regra vale para envios e lembretes.

= 0.19.39 =
* A tela de backup aceita uma pasta privada explícita quando o PHP não resolve DOCUMENT_ROOT. Os avisos identificam a pasta e a configuração da hospedagem que precisam de atenção.

= 0.19.38 =
* Backup completo ou apenas do banco, com data, versão do ERP, WordPress e esquema. O administrador pode baixar, importar e restaurar um ponto anterior em destino isolado.

= 0.19.37 =
* Envio do PDF de cada revisão ao plugin Assinatura Eletrônica Educacional, com convite por e-mail ao responsável financeiro. A tela de contratos acompanha o protocolo e disponibiliza o PDF assinado.
* A confirmação por webhook ou consulta atualiza o texto correspondente à revisão assinada. O histórico conserva as revisões anteriores, com configuração de credenciais por coligada.

= 0.19.36 =
* O cadastro de bolsas por aluno aceita título, descrição e percentual sobre a parcela original. Bolsas ativas acompanham os contratos ativos e as novas matrículas do aluno na coligada.
* O financeiro combina a bolsa com a pontualidade em cada parcela sem pagamento. O contrato guarda o título e a descrição, disponíveis para impressão com [bolsas_do_aluno].

= 0.19.35 =
* Modelos e textos personalizados aceitam marcadores externos. O administrador pode disponibilizar shortcodes de texto de outros plugins ou do tema por coligada, inclusive com parâmetros fixos.
* O editor insere as expressões selecionadas no cursor. A prévia e a emissão mostram o texto do provedor. Marcadores desconhecidos continuam visíveis entre colchetes.

= 0.19.34 =
* O texto sugerido para novos modelos de contrato inclui a cláusula de anuidade com o total e o parcelamento originais de cada aluno.
* Ao editar um modelo, use Inserir cláusula de anuidade para inserir a frase na posição do cursor ou substituir o trecho selecionado. Confira a prévia e a nova versão do texto antes de salvar.

= 0.19.33 =
* Novos campos [contrato_valor_parcela_original] e [contrato_parcelamento_original] mostram os valores antes de qualquer bolsa ou desconto, junto ao total [contrato_valor_original].
* O exemplo inicial de novos modelos usa valores originais. A lista de campos identifica explicitamente os campos líquidos com benefícios.
* Valores originais são preservados mesmo com bolsa integral ou parcial; diferenças reais de centavos continuam discriminadas.
* Mantém schema 48, textos assinados e cobranças existentes.

= 0.19.32 =
* Campos do contrato preenchem o total, valor das parcelas e parcelamento com as condições contratadas para cada aluno, incluindo bolsas por faixa e divisão exata dos centavos.
* Novo shortcode [contrato_dia_vencimento] retorna somente o dia, para cláusulas como vencimento todo dia 10.
* Edição das condições de um contrato pendente atualiza os campos do modelo vinculado. Textos assinados permanecem bloqueados.
* Sem mudança de schema ou recálculo automático de cobranças existentes.

= 0.19.31 =
* Primeira parcela de novas matrículas e contratos deve vencer hoje ou em data futura, com validação no formulário e no servidor usando a data local do WordPress.
* Secretaria pode enviar documentos recebidos por WhatsApp, e-mail ou presencialmente, com permissão, origem registrada e armazenamento privado criptografado.
* Modelos de e-mail e destinatários por coligada: recebimento pela equipe, aprovação/rejeição aos responsáveis e lembretes de pendências a cada 48 horas.
* Início mostra documentos obrigatórios ausentes e documentos a reenviar, com link direto para envio. Arquivos aguardando análise não geram cobrança.
* Schema 48 preserva arquivos e dados anteriores, registra notificações e controla os ciclos de lembretes sem recalcular parcelas.

= 0.19.30 =
* Textos e modelos de contrato aceitam HTML de formatação, com títulos, destaques, listas, tabelas e estilos seguros; shortcodes são preenchidos sem executar conteúdo.
* Impressão em PDF A4 segue o modelo visual: logo configurada no cabeçalho da primeira página, rodapé com endereço/contatos do colégio e numeração em todas as páginas.
* PDF privado exige acesso a Contratos e respeita a coligada atual, sem guardar o documento em uploads públicos.
* Schema 47 adiciona o formato do texto, preservando contratos e modelos anteriores como texto simples, assinaturas, hashes e cobranças.

= 0.19.29 =
* Contratos permitem registrar a assinatura com confirmação, data e autor; a marcação não pode ser desfeita e o texto/origem ficam bloqueados para todos os perfis.
* Alterações do modelo atualizam os contratos vinculados ainda não assinados, preservando textos assinados e financeiros. Bolsas, descontos, pagamentos e estornos continuam disponíveis.
* Gestão financeira acompanha o período letivo da consulta, atualiza filtros ao trocar o período e mantém a seleção na navegação.
* Schema 46 acrescenta os dados do registro de assinatura e preserva os textos anteriores, sem presumir assinaturas nem recalcular cobranças.

= 0.19.28 =
* Nova Gestão financeira com previsto, realizado e inadimplência bruta/líquida por competência, turma e aluno, com permissão própria nos perfis.
* Bolsas e descontos incondicionais ficam fora das bases; inadimplência bruta sem pontualidade e líquida com projeção da pontualidade restante. Baixas parciais, estornos e encargos têm composição separada.
* Menu operacional renomeado para Financeiro e atalhos de contratos/benefícios alinhados.
* Matrículas exibem códigos de turno/curso e situações com bordas e fundos em tons pastéis.
* Schema 45 mantido; painel somente de consulta, sem alterar cobranças ou pagamentos.

= 0.19.27 =
* Perfis e acessos permite liberar Contratos e Bolsas e descontos dos contratos separadamente, inclusive para perfis personalizados.
* A permissão de contratos inclui consulta, edição, exclusão validada e modelos. A de benefícios inclui bolsas, descontos comuns e indicação, com lista própria por aluno, RA ou contrato.
* Telas, atalhos, serviços e REST aplicam as mesmas permissões. Revogação impede novas operações; dados seguem isolados por coligada e a gestão de benefícios utiliza resumo do contrato.
* Rodapé do portal com Desenvolvido por Paulo Maeda e link para https://paulomaeda.com, mantendo a versão do sistema.
* Schema 45 mantido; atualização não libera as novas áreas automaticamente aos funcionários nem altera os cálculos financeiros.

= 0.19.26 =
* Corrige a cotação e a geração: o plano já contém a pontualidade. Parcela cadastrada de 1353 permanece 1353 e cai para 1250 em dia com pontualidade 103.
* Novas bolsas percentuais usam a parcela integral: 50% de 1353 gera 779,50 sem pontualidade e 676,50 em dia. Percentuais continuam somados sobre a mesma base.
* Bolsa fixa de 350 sobre 1353 gera parcela 1003, com 900 em dia. Percentual, valor fixo e pontualidade têm composição financeira própria e são enviados assim ao Educbank.
* Formulários com cotação anterior exigem recarregamento. Regras de concessões já emitidas e pagamentos permanecem preservados; schema 45 mantido.

= 0.19.25 =
* Cadastro de bolsas por coligada com Integral e 50% padrão e outras bolsas em percentual ou valor fixo por parcela.
* Seleção de várias bolsas e faixas durante a matrícula; percentuais somados sobre a mesma mensalidade-base.
* Novos contratos acrescentam a pontualidade à base: base 1000, bolsa 50% e pontualidade 103 geram parcela 603 e pagamento em dia de 500.
* Integral isenta também a pontualidade, gerando zero sem baixa fictícia e liberando a situação acadêmica pela primeira parcela isenta.
* Aplicar, suspender ou retirar bolsas recalcula parcelas, lançamentos e totais juntos, preservando pagamentos, histórico e identificadores das cobranças.
* Regras concedidas e pontualidade ficam guardadas; editar o catálogo não altera concessões anteriores. Educbank atualiza faturas existentes ou cancela as zeradas sem pagamento.
* Schema 45 acrescenta cadastros e campos sem recalcular contratos anteriores; migração 44 → 45 e cálculos validados em WordPress/MariaDB locais.

= 0.19.24 =
* Configurações → Integração API permite enviar alunos do ERP à API de importação já existente do K8 Produtos.
* Conexão por coligada, com URL HTTPS, login administrativo do K8, Senha de aplicação cifrada e seleção do período letivo.
* Envio de RA, nome, CPF opcional do aluno, turma e todos os responsáveis vigentes com nome, CPF e telefone, no formato JSON do K8.
* Conferência mostra alunos sem turma apta e responsáveis sem CPF. CPF inválido ou múltiplas turmas incompatíveis impedem o preparo.
* Validação sem gravação antes do envio pela interface, modo atualizar e lotes que mantêm todos os responsáveis do RA juntos. Consulta por CPF permanece no sistema de materiais.
* Transporte sem redirecionamentos, controle de tentativas, proteção contra conferência desatualizada e histórico de resultados sem credenciais. Schema 44 mantido.

= 0.19.23 =
* API de leitura dos requerimentos do formulário nativo: coleção paginada, consulta individual, catálogo de campos e anexos protegidos.
* Consultas por situação, protocolo, aluno e intervalo de atualização. Respostas separam dados originais e conferidos, mantendo referências do cadastro aprovado.
* Novo perfil Integração: leitura de requerimentos com coligada autorizada explicitamente pelo administrador na edição do usuário. Autenticação por Senha de aplicativo do WordPress; revogação da coligada ou da senha interrompe o acesso.
* Configurações → Integração API mostra o endereço da consulta e orientações de conexão. JSON não revela credenciais, chaves de envio ou tokens de arquivos.
* Novos requerimentos gravam horários técnicos explicitamente em UTC para sincronização, sem recalcular dados antigos. Schema 44 mantido.

= 0.19.22 =
* Editar meus dados move CPF para Documentos e informações pessoais e organiza o início da seção em CPF, RG, Nacionalidade, UF de nascimento, Local de nascimento e Raça/Etnia.
* Nacionalidade passa a ser uma lista de países, com Brasil na primeira opção. Valores anteriores são preservados, inclusive nacionalidades descritas por texto.
* Local de nascimento acompanha a UF escolhida; mudar a UF limpa a cidade anterior. Exterior mantém preenchimento por texto. Naturalidade e nacionalidade permanecem independentes do endereço.
* Perfil valida novas combinações de município/UF no servidor e mantém locais legados quando não foram alterados. Carregamento incompleto das listas impede salvar dados parciais.
* Perfil em uma coluna no celular, preservando duas colunas no computador. Schema 44 mantido, sem nova migração.

= 0.19.21 =
* Novos requerimentos do formulário público geram confirmação de recebimento por e-mail aos responsáveis e ao comercial configurado por coligada.
* Configurações → Requerimento público permite ativar a confirmação, escolher responsável acadêmico, financeiro ou ambos e cadastrar até 30 e-mails do comercial. Endereços repetidos são normalizados e recebem uma única notificação por requerimento.
* Mensagens individuais com identidade do colégio e protocolo. A confirmação do responsável não expõe outros destinatários; respostas médicas, documentos, anexos e links de senha ficam fora do e-mail.
* Fila transacional: transporte somente após a gravação, tentativas automáticas com intervalo e estado por destinatário. Conferência mostra enviados, pendentes e falhas; administrador pode tentar novamente os pendentes sem repetir os já enviados.
* Destinatários privados não são incluídos na API pública nem no formulário de conferência. Aprovação mantém o provisionamento de pessoas/contas e o envio manual dos convites de senha em Usuários e acessos.
* Schema 44 adiciona notificações vinculadas ao requerimento, incluídas na exportação e na exclusão definitiva. Não cria confirmações retroativas para requerimentos antigos.

= 0.19.20 =
* Administrador pode excluir definitivamente qualquer tipo de registro do ERP e seus vínculos pela nova tela Excluir dados, com busca por nome, RA, código ou descrição.
* Prévia apresenta quantidades, exemplos, alunos afetados, contas WordPress, documentos e configurações da seleção. Exige motivo e confirmação digitada EXCLUIR.
* Aluno permite escolher a exclusão conjunta da pessoa e da conta WordPress. Pais compartilhados, como responsáveis, turmas e planos, entram somente quando forem explicitamente selecionados ou forem dependências do registro escolhido.
* Confirmação vinculada ao administrador e ao conteúdo integral da seleção: alterações ou novos vínculos exigem outra prévia. Exclusão transacional e idempotente, com comprovante global sem cópia dos dados excluídos.
* Documentos privados são removidos após a confirmação do banco; arquivos compartilhados são mantidos até a última referência. Falhas ficam em fila para nova tentativa e aparecem como pendências na resposta.
* Resolve vínculos compostos e ciclos opcionais mantendo as FKs ativas. Período atual e configurações das coligadas excluídas são limpos; a última coligada deixa um espaço vazio para nova configuração.
* Recurso exclusivo de administradores WordPress, com verificação no servidor. Schema 43 acrescenta comprovantes e fila de arquivos; instalar a versão apenas prepara o recurso para uso mediante confirmação.

= 0.19.19 =
* Recupera a migração de backups com movimentações cujo código de matrícula não existe no banco restaurado.
* Preserva uma cópia integral de cada movimentação, seus códigos originais e a referência ao documento antes de retirá-la do histórico ativo. Movimentações válidas permanecem intactas.
* Novo menu administrativo Registros preservados, com exportação privada do registro completo e download do documento original quando disponível.
* Preservação verificada, auditada e transacional. Repetir a migração ou restaurar novamente o mesmo histórico não duplica sua cópia; versões diferentes são mantidas separadamente.
* Confere todas as referências declaradas e reúne os demais vínculos pendentes na tela de Configurações. Não cria matrículas ou dados financeiros ausentes, nem confirma uma atualização incompleta.
* Schema 42 acrescenta a tabela de preservação. Chaves estrangeiras continuam protegendo os registros operacionais.

= 0.19.18 =
* Cadastro e importação criam a conta sem enviar automaticamente o convite de criação de senha. Convites antigos ainda na fila automática também aguardam uma solicitação manual.
* Usuários e acessos permite selecionar até 100 contas entre páginas, conferir a seleção e encaminhar convites em lote. Permissões, versões e idempotência são conferidas no servidor.
* Tags Não enviado, Na fila, Enviado e OK, com datas de envio e confirmação. OK exige a conclusão da senha inicial pelo link; uma senha definida pelo administrador não simula essa confirmação.
* Último acesso com data/hora e histórico de entradas e retornos com sessão ativa, no fuso do WordPress. Schema 41 acrescenta o histórico sem gravar senhas ou links de redefinição.
* Excluir pessoa também exclui sua conta WordPress, preservando os históricos e transferindo os conteúdos ao administrador. Falhas revertem a exclusão conjunta; a própria conta da sessão e pessoas com dependências continuam protegidas.

= 0.19.17 =
* Recupera a migração de backups com anexos do chat cuja mensagem não existe ou pertence a outra coligada.
* Mantém cada arquivo no registro original, com nome, conteúdo, coligada, referência anterior e motivo da recuperação. Anexos válidos permanecem nas suas conversas.
* Administrador encontra os arquivos em ERP Educacional → Anexos preservados, com download privado para conferência e aviso em Configurações.
* Recuperação auditada em lotes transacionais, com repetição sem duplicação. Não cria mensagens nem atribui arquivos a outra conversa ou coligada.
* Schema 40: vínculo opcional para anexos preservados e metadados de recuperação. Chaves estrangeiras continuam protegendo os novos vínculos.

= 0.19.16 =
* Corrige a substituição de índices antigos após restauração: cria os índices necessários antes de remover os anteriores, preservando as chaves estrangeiras.
* Uma nova versão do plugin pode tentar novamente uma migração que falhou em uma versão anterior, sem repetir a falha a cada acesso.
* Configurações no WordPress e no portal mostram a recuperação do banco e o botão de migração sem depender da API bloqueada.
* Diagnóstico informa etapa, tabela e detalhe do banco, com valores dos registros omitidos. Migração incompleta não confirma uma nova versão do banco.
* Migração 36 → 39, repetição, recuperação de índices e preservação de registros verificadas em WordPress/MariaDB reais de teste. Schema 39 mantido.

= 0.19.15 =
* Novos shortcodes do responsável financeiro/assinante: estado civil, profissão e endereço completo, incluindo país.
* Campos de endereço também disponíveis separadamente: rua, número, complemento, bairro, cidade, estado/UF, CEP e país.
* Estado civil usa o nome do cadastro referenciado e mantém compatibilidade com texto legado. Os campos usam o responsável financeiro atual do contrato.
* Prévia e emissão compartilham os preenchimentos; textos já emitidos permanecem preservados. Mantido o shortcode anterior de endereço.
* Botões de shortcodes longos se ajustam à largura do editor. Schema 39 mantido, sem nova migração.

= 0.19.14 =
* Corrige exclusão de matrícula após excluir seus lançamentos e contratos: os contratos guardados no histórico deixam de impedir a operação.
* Matrícula excluída sai das consultas, ficha, portal e APIs, reabre o vínculo ao período e libera a vaga e uma nova matrícula no mesmo curso/período.
* Preserva contratos, parcelas, baixas, movimentações financeiras, vínculos e auditoria; contratos ainda disponíveis e históricos acadêmicos de transferência/rematrícula permanecem protegidos.
* Motivo, administrador, coligada, versão e idempotência conferidos em transação; falha na gravação reverte toda a operação.
* Filas e retornos Educbank da matrícula excluída permanecem ignorados, inclusive em reprocessamento e respostas tardias. A ação local não cancela registros remotos.
* Migração aditiva para schema 39: data, autor e motivo da exclusão em matrículas.

= 0.19.13 =
* Menu Contratos para o administrador: consulta por aluno/RA/número, período, situação, paginação, visualização, impressão, edição e exclusão.
* Modelos de contrato por coligada, com versão, situação, modelo padrão, shortcodes inseridos por clique e prévia com dados reais de um contrato.
* Matrículas permitem escolher um modelo ou texto personalizado; o conteúdo preenchido é salvo no contrato e não muda quando o modelo é revisado ou excluído.
* Edição financeira somente antes da geração de parcelas. Textos revisados exigem nova versão, motivo, controle de concorrência, idempotência e auditoria.
* Exclusão de contrato exige confirmação e exclusão prévia dos lançamentos vinculados. Preserva textos, parcelas, baixas e matrícula; não cancela faturas no Educbank.
* Migração aditiva para schema 38: modelos, origem do texto e metadados de exclusão do contrato. Contratos anteriores são preservados.

= 0.19.12 =
* Exclusão de lançamentos financeiros em lote, com seleção individual ou de todos os itens disponíveis do filtro atual, até 100 por operação.
* Confirmação com aluno, parcelas, situações, totais e motivo obrigatório; seleção respeita as permissões de cada perfil.
* Lote atômico, com versões e idempotência: erro em qualquer item impede toda a exclusão. Auditoria individual com correlação comum.
* Administrador pode incluir pagos e baixas parciais; Financeiro exclui apenas sem pagamentos.
* Preserva históricos e ignora retornos dos títulos excluídos; não cancela nem estorna faturas no Educbank. Schema 37 mantido.

= 0.19.11 =
* Corrige erro crítico Class EducacionalERP\Presentation\Admin\Access not found no carregamento de recursos do ERP.
* Importa a classe correta de permissões em Pages, restaurando o carregamento no wp-admin e no portal.
* Teste de regressão executa o hook de assets com diferentes perfis, permissões e contextos. Schema 37 mantido.

= 0.19.10 =
* Requerimento sem e-mail, empresa ou profissão na seção do aluno; responsáveis mantêm seus campos e e-mail obrigatório.
* Aprovação gera o e-mail escolar com o usuário final e o domínio do colégio, inclusive em homônimos e escolha manual.
* Campo de domínio nas configurações do colégio, com alternativa pelo e-mail ou site cadastrado. Não cria caixa postal no provedor.
* Retirada exige selecionar pai ou mãe por checkbox e continua aceitando outras pessoas autorizadas.
* Conferência nativa, importação de requerimentos da API e PDF seguem o fluxo atualizado. Schema 37 mantido.

= 0.19.9 =
* Administrador do WordPress pode excluir lançamentos inclusive pagos; Financeiro exclui somente sem pagamentos.
* Exclusão individual pelo menu de ações, com motivo obrigatório, controle de versão, idempotência e auditoria.
* Títulos excluídos saem das consultas, totais, portal, recibos, bloqueio por inadimplência e APIs operacionais.
* Baixas e vínculos são preservados para auditoria e backup. Não cancela nem estorna faturas no Educbank.
* Filas, consultas e retornos Educbank não reativam títulos excluídos. Migração aditiva para schema 37.

= 0.19.8 =
* Requerimento em uma coluna no celular, inclusive na conferência em modal, até 767 px de largura.
* Campos, botões e opções com tamanho e espaçamento adequados ao toque; desktop mantém duas colunas.
* Preserva dados, validações e consulta por CEP. Schema 36 mantido.

= 0.19.7 =
* Endereço do aluno obrigatório no requerimento e na conferência, com complemento opcional e número aceitando S/N.
* Consulta automática pelo CEP preenche rua, bairro, UF e município e preserva número, complemento e correções manuais.
* Consulta pelo servidor com cache e limites; preenchimento manual disponível em caso de falha ou CEP não encontrado.
* Schema 36 mantido.

= 0.19.6 =
* Reordena o requerimento: curso, série e turno pretendidos; nome e nascimento do aluno; demais campos na sequência existente.
* Preserva validações, campos, mapeamentos e dados. Schema 36 mantido.

= 0.19.5 =
* Novos usuários com senha aleatória e convite por e-mail para criar a senha no portal.
* E-mail obrigatório no cadastro e na edição de pessoas, inclusive importações e requerimentos.
* Convite da conta do aluno também enviado aos responsáveis acadêmicos, com nome, RA e usuário explícitos.
* E-mail HTML com logo, cores e tipografia do colégio/coligada; envio pelo WordPress e SMTP configurado.
* Fila após confirmação do cadastro, retentativas e reenvio por usuários autorizados na edição da conta.
* Senhas existentes preservadas. Schema 36 mantido.

= 0.19.4 =
* Área do portal ocupa a largura disponível no desktop, incluindo contêineres internos e tabelas.
* Botões das parcelas com espaçamento consistente; remove Ver descontos das linhas.
* Número da parcela abre resumo em modal com situação, valores, pontualidade, bolsas, juros, multa e saldo.
* Resumo compartilhado entre ficha do aluno, gestão financeira e portal da família, com fatura e recibo quando disponíveis.
* Valores em reais e tabelas responsivas preservam os dados e as regras financeiras. Schema 36 mantido.

= 0.19.3 =
* Reconhece aluno_nome e os campos de endereço do retorno atual do CRM, incluindo endereco_aluno_dep para CEP.
* Preserva caminhos anteriores do Fluent Forms e mapeamentos já configurados. Schema 36 mantido.

= 0.19.2 =
* Turno pretendido limitado a Matutino e Vespertino.
* Mapeamento preparado para o requerimento Fluent Forms, incluindo aluno, responsáveis, saúde, listas e campos adicionais.
* Requerimentos da API usam a mesma conferência em cinco etapas e aprovação transacional do formulário público.
* Mantém credenciais, dados pendentes, histórico, permissões, isolamento por coligada e conexões genéricas. Schema 36 mantido.
* Corrige quebra de textos de múltipla escolha nos modais mobile.

= 0.19.1 =
* Nacionalidade no início e seleção de UF/cidade de nascimento para brasileiros.
* Curso e ano/série por listas, com opções compatíveis e cursos ativos da coligada.
* Corrige a opção duplicada de responsável no financeiro.
* Autorizações de retirada por Pai, Mãe ou Outro; parentesco e dados dos pais são automáticos.
* Preserva dados de requerimentos anteriores na conferência. Schema 36 mantido.


= 0.19.0 =
* Requerimento público nativo, sem login, com formulário em etapas e conferência antes de criar pessoas e usuários.
* Cadastro de aluno, pai, mãe e outros responsáveis com reaproveitamento explícito de pessoas existentes.
* Ficha médica e aprendizagem estruturadas, 78 campos complementares, contatos de emergência e autorizações de retirada.
* Foto, documentos de guarda/adoção protegidos, PDF do requerimento, histórico e isolamento por coligada.
* Configuração dos textos e do recebimento; página pública e shortcode criados pelo plugin. Migração 36.


= 0.18.0 =
* Descontos com descrição, edição por parcela inicial, suspensão e histórico de regras; preserva parcelas anteriores e pagamentos.
* Tipo Indicação com seleção do RA: ativa apenas com matrícula Cursando do indicado na coligada/período do contrato, desativando e reativando parcelas futuras automaticamente.
* Recálculo após confirmação da operação, fila com retentativa e recuperação por cron, auditoria e controle de versões; falhas não desfazem pagamentos do indicado.
* Detalhamento por nome, descrição e valor no financeiro do ERP, com modais e cartões responsivos; dados do indicado ficam restritos à gestão.
* Educbank mantém desconto fixo acumulado e plano da fatura; nomes enviados em variável extra na criação e justificativa da atualização, conforme recursos da API.
* Schema 35 acrescenta descrições, regras por parcela, snapshots e controle de indicações. Exibição do rótulo na página Educbank depende do modelo do parceiro.

= 0.17.2 =
* Corrige envio de bolsas após integração: atualiza fixedDiscountCents somente nas parcelas afetadas e preserva o EbpayPlan confirmado na fatura Educbank.
* Inclusão, soma e exclusão de bolsas sincronizam faturas existentes, incluindo desconto zero, sem duplicar cobranças ou alterar parcelas pagas.
* O plano das configurações vale para criações; atualizações usam o plano existente. Plano ausente ou divergente exige conferência.
* Normaliza o controle de conteúdo sem reenviar faturas apenas pela troca da configuração de plano; compatibilidade com hashes anteriores. Schema 34 mantido.

= 0.17.1 =
* Corrige conferência de studentExternalId quando o Educbank devolve o identificador externo da matrícula em vez do RA.
* Preserva validação de UUID, contrato, lançamento, CNPJ e responsável financeiro; mantém o RA e os dados recebidos intactos.
* Aplica a mesma compatibilidade na recuperação de resposta perdida, sem criar outra fatura.
* Diagnósticos específicos para divergência de matrícula, contrato e aluno. Schema 34 mantido.

= 0.17.0 =
* Retorno Educbank autenticado e persistente, com confirmação da fatura na API antes da baixa pelo valor efetivamente pago.
* Data, forma, pontualidade concedida, bolsa, juros e multa preservados; recibo e situação cursando passam a refletir a baixa automática.
* Proteção contra avisos repetidos, conciliação com baixas manuais e estorno confirmado de recebimentos da integração, com auditoria.
* Retorno de pagamentos em Configurações > Educbank: ativação por ambiente/coligada, webhook, consulta de recuperação, histórico e reprocessamento em modal.
* Schema 34 cria caixa de retornos e vínculos de recebimento. Retorno começa desativado; ative explicitamente no ambiente escolhido.

= 0.16.5 =
* Meu financeiro inclui número da parcela e vencimento em dd/mm/aaaa.
* Parcelas pagas mostram Recibo, com visualização e download de PDF autenticado, logo da coligada, aluno, responsável, contrato, valores e pagamentos efetivos.
* Recibos também disponíveis na gestão e na ficha do aluno; baixas estornadas são desconsideradas e dados sem comprovação exigem conferência.
* Geração local sob demanda, sem acesso público ao arquivo, com identidade por coligada e biblioteca PDF isolada de outros plugins.

= 0.16.4 =
* Meu financeiro exibe valor original, desconto condicional previsto, desconto incondicional, valor líquido, status colorido e botão Pagar para a fatura Educbank.
* Abrir fatura disponível no menu de ações da gestão, nos detalhes e no financeiro da ficha do aluno.
* Links por responsável, coligada, tenant e ambiente; responsável aguarda confirmação de atualizações e não recebe diagnósticos técnicos da fila.
* Layout em cartões no mobile, sem deduzir pontualidade antecipadamente do líquido ou oferecer novo pagamento para parcelas pagas/canceladas.

= 0.16.3 =
* Falhas de CEP na criação/alteração de matrícula ou fatura identificam o código do responsável financeiro e o campo em Pessoas > Endereço.
* Orientação para conferência nos Correios e revisão da base Educbank no ambiente selecionado, preservando o motivo original e os dados cadastrados.
* Testes cobrem recusa 404, correção de CEP, liberação das faturas e reenvio sem duplicar registros.

= 0.16.2 =
* Corrige filtros booleanos das consultas Educbank: true/false em vez de 1/0, evitando erro de validação antes do envio.
* Testar conexão verifica as consultas de matrículas e faturas com os filtros utilizados na integração; informa que criações são validadas pela fila.
* Erros passam a mostrar operação e validações devolvidas pelo parceiro, com campos e mensagens, sem registrar credenciais ou o corpo bruto da resposta.
* Ao confirmar uma matrícula, retoma as faturas que estavam bloqueadas exclusivamente pela espera dessa matrícula.

= 0.16.1 =
* Indicador Educbank ao lado da situação de cada lançamento na gestão financeira, detalhes e ficha do aluno.
* Integrado em verde somente com UUID e sincronização confirmada; não integrado em vermelho para envio ausente, pendente ou com erro.
* Consulta em lote por coligada, tenant e ambiente, sem chamadas ao parceiro; preservados valores e situações de pagamento.

= 0.16.0 =
* Primeira etapa Educbank: matrícula e mensalidades enviadas em fila persistente, com credenciais por coligada e ambiente.
* Configuração, mapeamento de ano/semestre e série por turma, teste de conexão, histórico, reprocessamento e inclusão dos cadastros existentes em lotes de 20.
* Faturas com matrícula Educbank, aluno/RA, responsável financeiro atual, CNPJ, bolsa e pontualidade separados em centavos.
* Atualiza turma, responsável, valores, descontos e vencimentos; comunica cancelamentos de faturas. Rematrícula só gera faturas após a geração financeira das parcelas.
* Schema 33 acrescenta vínculos/fila com FKs; integração começa desativada. Baixa automática por retorno/webhook ainda não faz parte desta etapa.

= 0.15.4 =
* Documentos e informações pessoais: local e UF de nascimento, raça/etnia, nacionalidade e grau de instrução; profissão mantida na mesma seção.
* Novos campos disponíveis no cadastro, edição, perfil pessoal, importação CSV, conferência da API e ficha do aluno com a proteção de acesso existente.
* Schema 32 acrescenta colunas opcionais, preservando pessoas e campos adicionais já cadastrados.

= 0.15.3 =
* Várias conexões de requerimentos, com nome, URL, autenticação, situação e mapeamento independentes.
* Mapeamento por blocos de Aluno, Pai, Mãe, Responsável acadêmico, Responsável financeiro e Outro responsável; todos importados como pessoas após conferência.
* Conexão de origem identificada na fila e no histórico. Preservadas configuração anterior, credenciais criptografadas e detecção de requerimentos já aceitos.
* Schema 31 acrescenta a identificação da conexão e índice aos requerimentos existentes.

= 0.15.2 =
* Novo login com apresentação institucional e formulário lado a lado; no mobile, apresentação compacta acima do acesso.
* Textos editáveis, nome automático do colégio, logo do sistema e escolha entre cores herdadas ou paleta própria.
* Mantidos fundo sólido, degradê, imagem, largura e arredondamento, com prévia reativa nas configurações.
* Mostrar/ocultar senha acessível, recuperação e redefinição no próprio portal.

= 0.15.1 =
* Sua família na escola: foto, nome, RA, turma atual e período letivo alinhados à esquerda, com layout responsivo.
* Usa o período vigente de cada coligada autorizada, sem antecipar a turma da rematrícula.
* Exibe iniciais quando não há foto e mantém o acesso ao modal de contatos e documentos pelo nome do aluno.

= 0.15.0 =
* Responsável abre os contatos do aluno clicando no nome em Sua família na escola. Edição de e-mail, telefone e endereço em modal, com sincronização da conta e auditoria.
* Documentos solicitados configuráveis por colégio: nome, orientações, obrigatoriedade, ordem e situação.
* Upload privado de PDF/JPG/PNG/WebP, até 5 MB; aprovação com OK ou rejeição com motivo, exclusão do arquivo e liberação para novo envio.
* Secretaria recebe fila com filtros e conferência em modal; documentos também aparecem na ficha do aluno conforme permissões.
* Schema 30 adiciona tipos de documentos e histórico de envios, com FKs por coligada. Metadados disponíveis na exportação seletiva.

= 0.14.17 =
* Foto da pessoa volta a ser aplicada como avatar do usuário WordPress: verificação do banco acompanha a versão atual, inclusive para fotos já cadastradas.
* Salvar ou remover a foto no perfil atualiza o avatar do cabeçalho imediatamente, sem manter o srcset do avatar anterior.
* Remove a setinha ao lado do primeiro nome, mantendo o submenu Meu perfil / Sair por mouse, toque e teclado.

= 0.14.16 =
* E-mail ao responsável preserva nome e e-mail da conta autenticada no FluentSMTP/Brevo, inclusive com remetente forçado na conexão.
* Ajuste limitado à mensagem do ERP, com restauração do provedor após sucesso ou falha.
* Modal de e-mail fecha após confirmação do envio pelo WordPress; resultado aparece no cartão do responsável. Erros e pendências mantêm o modal aberto.

= 0.14.15 =
* Ações de lançamentos financeiros reunidas em menu flutuante, sem alterar a altura da linha.
* Dados pessoais do aluno passam a exigir liberação em Perfis e acessos; a API omite documentos, contatos, endereço e conta quando não autorizados.
* Margens dos botões de vínculo ajustadas e atalho Conversar abre o responsável/aluno no canal do atendente.
* E-mail do responsável abre modal com assunto e corpo; wp_mail utiliza a conta autenticada em From/Reply-To e destinatário conferido no vínculo.
* Envios reservados antes de wp_mail impedem cópias em tentativas concorrentes; resultados são registrados na auditoria.


= 0.14.14 =
* Dados pessoais do aluno apresentados como ficha com identificação, contatos e endereço.
* Áreas Ficha médica, Dificuldades de aprendizagem e Laudos com liberação independente em Perfis e acessos, validada nos dados e definições da API.
* Campos adicionais podem ser destinados às áreas protegidas; campos/grupos existentes com esses nomes mantêm valores e mapeamentos.
* Cartões de pais e responsáveis exibem e-mail/telefone, atribuições espaçadas e ações alinhadas.
* Corrige carregamento de campos adicionais após atualização do banco. Migração 29 disponibiliza as áreas padrão, exclusivas do administrador até sua liberação.


= 0.14.13 =
* Ícone da conta mostra apenas o primeiro nome e abre submenu com Meu perfil e Sair, por mouse, toque ou teclado.

= 0.14.12 =
* Conversas por canal, responsável e aluno, com primeiro nome do responsável, primeiro nome do aluno e RA no cabeçalho e na lista.
* Cabeçalho abre modal com nome completo, foto e turmas do período vigente.
* Nova conversa exige escolha entre os alunos vinculados. Histórico antigo pode ser identificado sem perder mensagens; a identificação é necessária para continuar o envio.
* Migração de banco 28: vínculo opcional de aluno para preservar conversas antigas, chave única por aluno e FK de coligada.


= 0.14.11 =
* Personalização do login: logo do sistema, fundo sólido, degradê ou imagem e cores, largura e arredondamento do formulário, com prévia.

= 0.14.10 =
* Menu de ações das matrículas sobreposto à tabela, sem alterar a altura das linhas.

= 0.14.9 =
* Ações das matrículas na ficha do aluno reunidas em menu hambúrguer, no desktop e mobile.

= 0.14.8 =
* Dados do professor sem nome repetido e sem botões de editar; e-mail, nascimento e usuário.
* Diretório de usuários exibe login e perfis; administrador inclui e remove perfis operacionais no modal.
* Espaçamento entre pesquisa e lista de usuários.


= 0.14.7 =
* Situações financeiras com fundos pastéis: Pago verde, Vencido vermelho e Em aberto amarelo.
* Exibição Pago substitui Baixado nos lançamentos e filtros.


= 0.14.6 =
* Retorno das fichas acima dos seletores alinhados de coligada e período.
* Ficha do professor com cabeçalho, foto e navegação no padrão da ficha do aluno.


= 0.14.5 =
* Período da consulta de professores ao lado da coligada, preservando a ficha aberta ao trocar período.
* Seta discreta e acessível de voltar nas fichas do professor, aluno e matrícula.


= 0.14.4 =
* Ações dos professores alinhadas na mesma linha no desktop.
* Ficha do aluno com menu de áreas excedentes conforme a largura disponível da tela.


= 0.14.3 =
* Planos de pagamento ao lado de Disciplinas e listagem filtrada pelo período da consulta.
* Lista de professores com colunas Pessoa, Situação e ações à direita, adaptada ao mobile.


= 0.14.2 =
* Professores em menu próprio, ficha com disciplinas, turmas e valor da hora por período letivo.
* Reorganização da estrutura acadêmica e alinhamento das ações de copiar e importar turmas.


= 0.14.1 =
* Tipos de disciplina com subtipos opcionais na estrutura acadêmica e histórico escolar anterior.
* Seleção filtrada pelo tipo; vínculos em uso impedem excluir ou mudar o tipo do subtipo.

= 0.14.0 =
* Disciplinas com tipos existentes; grades por curso, composição e vínculo com turmas.
* Professores a partir de pessoas, com perfil WordPress, disciplinas e turmas por período.
* Valores da hora por professor, disciplina e período, sem cálculo de centro de custo.
* CSV de pessoas e alunos permite mapear campos adicionais, inclusive ocultos.
* Vínculos protegidos por FKs, coligada, regras de curso e período e auditoria.

= 0.13.10 =
* CSV de vínculos aluno-responsáveis e matrículas, com modelos e mapeamento de colunas.
* Validação de códigos por coligada, parentescos, atribuições e duplicados; log por linha.
* Importação acadêmica preserva data e situação, sem gerar contratos ou parcelas.

= 0.13.9 =
* CSV continua após linhas inválidas ou duplicadas, com total de sucessos e erros.
* Log em tela e download das linhas puladas com número físico da linha, dados e motivo.

= 0.13.8 =
* Listas aninhadas da API preservam todos os valores, um por linha.
* Ocultar e restaurar requerimentos na conferência, com auditoria e proteção contra reimportação.
* Conversão de pessoa em aluno usa automaticamente seu código como RA; importações legadas preservam RA informado.

= 0.13.7 =
* Listas retornadas pela API são reunidas no mesmo campo, um valor por linha.
* Conferência e edição de campos de texto preservam quebras de linha.

= 0.13.6 =
* Requerimentos pendentes atualizados com o mapeamento vigente, sem duplicação.
* Dados de origem preservados para reaplicar mapeamentos.
* Campos adicionais ocultos continuam na conferência e importação, inclusive ao aproveitar pessoa existente.

= 0.13.5 =
* Grupo opcional nos campos adicionais; destino independente no cadastro da pessoa e na ficha do aluno.
* Campos sem grupo podem usar as áreas existentes da ficha; condições e valores preservados.
* Permissões dos grupos continuam em vigor; campos sem grupo seguem o acesso à área.

= 0.13.4 =
* Regras selecionáveis de exibição dos campos adicionais na ficha do aluno.
* Saudação acima dos seletores de coligada e período, dispostos lado a lado.
* Versão no rodapé; nome e descrição do site nas configurações do colégio.
* Log paginado das importações da API com autor, data, ações, códigos e retrato dos dados aprovados.

= 0.13.3 =
* Requerimentos identificados pelo ID de origem ou assinatura, sem chave CPF. Aceitos saem da fila e da API de listagem e não reaparecem na busca.

= 0.13.2 =
* Conferência por CPF sem comparação de datas vazias.
* CPF identifica requerimentos e aproveita pessoas existentes sem sobrescrever dados.
* Configurações em dez seções carregadas sob demanda e mantidas em memória.


= 0.13.1 =
* Estilização completa e responsiva dos modais de integração e mapeamento da API.


= 0.13.0 =
* Conexão HTTPS com autenticação Basic para importar pessoas via API.
* Teste de conexão, descoberta de campos e mapeamento por bloco de pessoa, incluindo campos adicionais.
* Requerimentos pendentes para conferência, aproveitamento de cadastros e criação transacional de pessoas.
* Busca manual por página, senha criptografada e prevenção de importações repetidas.


= 0.12.16 =
* Corrige rotas de exclusão de grupos e campos.
* Alinha tipos de disciplina e seus botões no desktop e mobile.
* Exibe valor do desconto por pontualidade fora do modal.
* Remove botão de acesso ao personalizador do WordPress.


= 0.12.15 =
* Exclusão de campos com confirmação e remoção dos respectivos valores; grupos com campos são protegidos.
* Nomes de campos e grupos preservam capitalização.
* Ordem da ficha: dados, responsáveis, matrículas, financeiro, histórico e grupos adicionais.


= 0.12.14 =
* Grupos de campos adicionais com botões próprios na ficha do aluno.
* Permissões por perfil aplicadas também aos dados retornados pelas APIs.
* Migração dos campos existentes para Dados complementares, preservando valores.


= 0.12.14 =
* Campos adicionais configuráveis e compartilhados: tipos, chave da API, seção, visibilidade, ordem e inativação.
* Valores na ficha do aluno e APIs de pessoas, com edição em modal e normalização.
* Cadastro de pessoas sempre com dois campos por linha.


= 0.12.14 =
* Paginação financeira bloqueia requisições simultâneas e páginas inexistentes; controles ocultos com página única. Inicialização do app protegida contra execução duplicada.

= 0.12.11 =
* Exibe desconto condicional previsto, mantém líquido sem pontualidade e calcula previsão da baixa pela data de pagamento. Espaçamento dos filtros financeiros.

= 0.12.10 =
* Chat com campo de mensagem na largura total e ações lado a lado. Primeiro nome do responsável. Perfil removido da navegação inferior.

= 0.12.9 =
* Chat por canais com responsáveis, Secretaria, Coordenação, Orientação e Supervisão. Histórico, não lidas e anexos privados. Migração 16.

= 0.12.8 =
* Baixa pela parcela abre com aluno, contrato e parcela fixos; apenas valor, data e forma de pagamento editáveis.

= 0.12.7 =
* Resumo financeiro: valor total, valor pago, valor líquido e saldo inadimplente das parcelas vencidas.

= 0.12.6 =
* Operações financeiras com seleção de aluno, contrato, parcela, baixa e responsável, sem digitação de IDs.

= 0.12.5 =
Gestão financeira organizada em consultas, resumo de valores, operações em modais e cartões mobile. Detalhes e baixa no próprio lançamento, com datas e moeda brasileiras.

= 0.12.4 =
Visão familiar sem códigos internos na tabela acadêmica, data da matrícula em dd/mm/aaaa. Cartão inicial da rematrícula identifica o próximo período e as datas de disponibilidade.

= 0.12.3 =
Portal familiar unificado entre coligadas, contratos e lançamentos com nome/CNPJ da coligada. Tema básico e página inicial configurados automaticamente, com fonte Inter.

= 0.12.2 =
Históricos escolares anteriores na ficha do aluno: escola, endereço, anos, séries, cursos, disciplinas, tipos e notas finais. Tipos nas Configurações. Modais, auditoria, exportação e FKs. Migração 15.

= 0.12.1 =
Exportação seletiva por tabela e coligada, incluindo identidade visual, cores e configurações. JSON paginado, acesso exclusivo ao administrador, sem senhas ou tokens.

= 0.12.0 =
* Login, recuperação e redefinição de senha no portal do ERP.
* Lista de usuários simplificada e paginação adaptada ao mobile.
* Código de pessoa preservado na importação e sequência configurável.
* Matrículas Reservado/Cursando integradas à baixa da primeira parcela.
* Transferência externa com solicitante, destino e documento privado.
* Resultado aprovado/reprovado, substituição automática por reprovação e cancelamento de rematrícula.
* Histórico de alterações com data, hora e autor. Migração schema 10.


= 0.9.7 =
* Ofertas de rematrícula em lote com seleção de várias turmas.
* Listagem paginada, filtro por período de destino, edição e exclusão em modal.
* Preservação de ofertas utilizadas, auditoria e controle de edição concorrente.


= 0.9.6 =
* Configuração institucional do colégio, endereço, contatos e logo.
* Cores do ERP e identidade integradas ao personalizador WordPress.
* Removida integração Acessar como usuário; edição de e-mail e senha preservada.
* Uma identidade por instalação, sem alteração no schema.

= 0.9.5 =
* Tela Usuários com pesquisa, paginação e edição de e-mail/senha em modal.
* Permissões de consulta, e-mail, senha e acesso assistido independentes.
* Integração pelo shortcode oficial Login as a User PRO (Web357), com configuração requerida no fornecedor.
* Proteção de contas privilegiadas, sincronização de e-mail e auditoria sem senhas.

= 0.9.4 =
* Filtro por curso na listagem de turmas.
* Ordenação alfabética por nome antes da paginação.

= 0.9.3 =
* Importação de turmas por CSV com códigos de período, curso, turno e plano.
* Cópia integral de turmas e planos para novo período ou destino existente, em modal.
* Vínculos financeiros preservados nos novos cadastros; operação atômica e idempotente.

= 0.9.2 =
* Cadastros e edições em modais no admin e no portal.
* Estrutura acadêmica com listagens, filtros e botão de cadastrar.
* Matrículas individuais/em lote, responsáveis, estados civis e perfis com o mesmo padrão.
* Navegação mobile preservada com múltiplos diálogos na página.

= 0.9.1 =
* Próximo período letivo com validação e integração ao destino da rematrícula.
* Migração segura das progressões existentes quando o destino é inequívoco.
* Abas do modal de pessoa alinhadas e responsivas.

= 0.9.0 =
Planos por período letivo e destino fixo de rematrícula configurado na turma.
= 0.8.4 =
Seletores acadêmicos sem campo de busca duplicado. Edição de pessoa por abas com salvamento em qualquer aba.
= 0.8.3 =
Pessoas com filtros por nome e código, cadastro e edição em modal por etapas.
= 0.8.2 =
Atualizador GitHub integrado com Plugin Update Checker 5.7, branch main e slug erp-educacional.
= 0.8.1 =
Correção de nomes de índices na migração de contratos. Schema 7.
