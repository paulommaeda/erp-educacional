<?php
declare(strict_types=1);
require __DIR__.'/sqlite-bootstrap.php';
require dirname(__DIR__).'/autoload.php';
require __DIR__.'/fixtures/scholarships.php';

use EducacionalERP\Application\{Coligadas,EnrollmentChecklist};
use EducacionalERP\Domain\RuleViolation;
use EducacionalERP\Infrastructure\Database\Database;
use EducacionalERP\Infrastructure\WordPress\{Access,AccountInvitations,MenuPolicy};

function update_meta_cache($type,$ids):void {}
function checkChecklist(bool $ok,string $scenario):void {
    if(!$ok)throw new RuntimeException($scenario);
    echo "PASS: $scenario\n";
}
function rejectChecklist(callable $request,string $scenario):void {
    try{$request();}catch(RuleViolation){checkChecklist(true,$scenario);return;}
    throw new RuntimeException($scenario);
}

Access::install();
$db=new Database($wpdb);
$fixture=seedScholarships($db);
$enrollment=createScholarshipContract($db,$fixture,'000010');
$academic=$db->insert('pessoas',['nome'=>'RESPONSÁVEL ACADÊMICO']);
$academicLink=$db->insert('aluno_responsaveis',['idaluno'=>$enrollment['idaluno'],'codpessoa_responsavel'=>$academic,
    'parentesco'=>'pai','responsavel_academico'=>1,'inicio_vigencia'=>'2000-01-01 00:00:00']);
$pendingPerson=$db->insert('pessoas',['nome'=>'PENDENTE DE TURMA']);
$pending=$db->insert('alunos',['codpessoa'=>$pendingPerson,'ra'=>'000020']);
$db->insert('aluno_periodos',['idaluno'=>$pending,'codperiodo'=>$fixture['period']]);
$db->insert('matriculas',['idaluno'=>$enrollment['idaluno'],'codperiodo'=>$fixture['period'],'idcurso'=>$fixture['course'],
    'idturma_atual'=>$fixture['class'],'data_matricula'=>'2000-01-01','origem'=>'secretaria','status'=>'cancelada','ativo_unico'=>null]);
$checklist=new EnrollmentChecklist($db);
$query=['codperiodo'=>$fixture['period']];
$row=fn()=>$checklist->listing($query+['search'=>'000010'])['items'][0];
$secretary=wp_insert_user(['user_login'=>'secretaria.checklist','role'=>'erp_secretaria']);
wp_set_current_user($secretary);
$list=$checklist->listing($query);
checkChecklist(MenuPolicy::route('/matriculas/checklist','GET')&&$list['total']===2,'secretaria vê uma linha por aluno do período');
checkChecklist($row()['matriculado']&&$row()['ra']==='000010'&&$row()['situacao']==='reservado','preserva zeros do RA e prefere matrícula ativa ao histórico cancelado');
checkChecklist(!$list['items'][1]['matriculado']&&$list['items'][1]['turma']===null,'vínculo aguardando turma aparece pendente');
checkChecklist($checklist->listing($query+['idturma'=>$fixture['class']])['total']===1,'turma filtra as linhas');
checkChecklist($checklist->listing($query+['search'=>'PENDENTE'])['total']===1&&$checklist->listing($query+['search'=>'%'])['total']===0,'busca por nome e RA trata curingas como texto');
checkChecklist($checklist->listing($query+['page'=>2])['items']===[],'paginação consulta só a página solicitada');
checkChecklist(!$row()['documentos']&&!$row()['envio_usuario']&&!$row()['senha_alterada']&&!$row()['contrato_assinado'],'etapas sem registro começam pendentes');

$general=$db->insert('tipos_documento_aluno',['nome'=>'Certidão','obrigatorio'=>1]);
$father=$db->insert('tipos_documento_aluno',['nome'=>'Documento do pai','condicao'=>'pai','obrigatorio'=>1]);
$db->insert('tipos_documento_aluno',['nome'=>'Laudo','condicao'=>'aee','obrigatorio'=>1]);
$upload=fn($type,$status='pendente')=>$db->insert('aluno_documentos',['idaluno'=>$enrollment['idaluno'],
    'idtipo_documento'=>$type,'status'=>$status,'arquivo_nome'=>'teste.pdf','arquivo_mime'=>'application/pdf',
    'tamanho'=>1,'sha256'=>str_repeat('a',64),'enviado_por_wp_user_id'=>1]);
$upload($general,'aprovado');
checkChecklist(!$row()['documentos'],'envio parcial mantém documentos pendentes');
$latest=$upload($father);
checkChecklist($row()['documentos'],'documentos aplicáveis enviados contam enquanto aguardam revisão');
$db->update('aluno_documentos',$latest,['status'=>'rejeitado','ativo_unico'=>null]);
checkChecklist(!$row()['documentos'],'documento rejeitado reabre a etapa');
$upload($father);
checkChecklist($row()['documentos'],'um novo envio substitui a rejeição anterior');

$users=[];
foreach(['aluno'=>$enrollment['codpessoa'],'academico'=>$academic,'financeiro'=>$fixture['responsible']] as $role=>$person){
    $users[$role]=wp_insert_user(['user_login'=>'checklist.'.$role,'role'=>'erp_pessoa']);
    $db->insert('pessoa_usuarios',['codpessoa'=>$person,'wp_user_id'=>$users[$role]]);
}
$date='2026-11-20 15:30:00';
$sent=['status'=>'enviado','entregas'=>['conta'=>$date]];
$confirmed=['status'=>'definida','confirmado_em'=>$date]+$sent;
update_user_meta($users['aluno'],AccountInvitations::META,$confirmed);
update_user_meta($users['academico'],AccountInvitations::META,$confirmed);
checkChecklist(!$row()['envio_usuario']&&!$row()['senha_alterada']&&$row()['senha_por_papel']['aluno'],'dois papéis concluídos deixam a etapa pendente');
update_user_meta($users['financeiro'],AccountInvitations::META,['status'=>'definida']+$sent);
checkChecklist($row()['envio_usuario']&&!$row()['senha_alterada'],'convites entregues completam envio, troca sem confirmação deixa senha pendente');
update_user_meta($users['financeiro'],AccountInvitations::META,$confirmed);
checkChecklist($row()['senha_alterada'],'as três confirmações completam a etapa de senha');
$db->update('aluno_responsaveis',$academicLink,['fim_vigencia'=>$date]);
checkChecklist(!$row()['senha_alterada'],'papel acadêmico sem vínculo atual fica pendente');
$financialLink=$db->row('SELECT idvinculo FROM '.$db->table('aluno_responsaveis').' WHERE idaluno=%d AND responsavel_financeiro=1',[$enrollment['idaluno']]);
$db->update('aluno_responsaveis',(int)$financialLink['idvinculo'],['responsavel_academico'=>1]);
checkChecklist($row()['senha_alterada'],'uma pessoa com ambos os papéis atende às duas conferências');
$db->update('contratos',(int)$enrollment['idcontrato'],['assinado_em'=>$date]);
checkChecklist($row()['contrato_assinado'],'assinatura registrada para a matrícula selecionada completa a etapa');

$educbank=['ambiente'=>'producao','sandbox'=>['tenant'=>'escola-teste'],'producao'=>['tenant'=>'escola']];
update_option(Coligadas::option('ederp_educbank'),$educbank);
$enrollmentId=(int)$enrollment['idmatricula'];
$queue=['ambiente'=>'producao','tenant'=>'escola','tipo'=>'matricula','idlocal'=>$enrollmentId,'idmatricula'=>$enrollmentId,'external_id'=>(string)$enrollmentId];
$uuid='00000000-0000-0000-0000-000000000001';
$hash=str_repeat('a',64);
$db->insert('educbank_fila',['ambiente'=>'sandbox','tenant'=>'escola-teste','idremoto'=>$uuid,'hash_sincronizado'=>$hash]+$queue);
$db->insert('educbank_fila',['tipo'=>'fatura','idremoto'=>$uuid,'hash_sincronizado'=>$hash]+$queue);
$job=$db->insert('educbank_fila',$queue);
checkChecklist(!$row()['educbank_enviado'],'fila pendente, fatura confirmada e envio de sandbox não marcam a matrícula em produção');
$db->update('educbank_fila',$job,['idremoto'=>$uuid]);
checkChecklist(!$row()['educbank_enviado'],'identificador remoto sem confirmação da sincronização não completa a etapa');
$db->update('educbank_fila',$job,['status'=>'sincronizado','hash_sincronizado'=>$hash]);
checkChecklist($row()['educbank_enviado']&&!$checklist->listing($query)['items'][1]['educbank_enviado'],'check aparece apenas na matrícula confirmada');
$db->update('educbank_fila',$job,['status'=>'pendente']);
checkChecklist($row()['educbank_enviado'],'atualização pendente preserva a confirmação anterior da matrícula');

wp_set_current_user($users['aluno']);
rejectChecklist(fn()=>$checklist->listing($query),'perfil de família não pode consultar o checklist');
checkChecklist(!MenuPolicy::route('/matriculas/checklist','GET'),'API aplica a política do menu Matrículas');
wp_set_current_user(1);
$otherCompany=$db->insert('coligadas',['nome'=>'OUTRO COLÉGIO','razao_social'=>'OUTRO COLÉGIO']);
rejectChecklist(fn()=>Coligadas::within($otherCompany,fn()=>$checklist->listing($query)),'período de outra coligada é recusado');
