<?php
declare(strict_types=1);
require __DIR__.'/sqlite-bootstrap.php';require dirname(__DIR__).'/autoload.php';require __DIR__.'/fixtures/legacy-pricing.php';
use EducacionalERP\Infrastructure\Database\{Database,Installer};
use EducacionalERP\Infrastructure\WordPress\Access;
use EducacionalERP\Infrastructure\Educbank\Settings;
use EducacionalERP\Application\{CatalogService,AcademicService,Operations,StudentWorkflow,EducbankIntegration,EducbankPayload,ContractSignatures,ContractDiscounts,FinanceService,EnrollmentLifecycle,Coligadas};
use EducacionalERP\Domain\RuleViolation;
Access::install();$db=new Database($wpdb);$ops=new Operations($db);$cat=new CatalogService($db,$ops);$academic=new AcademicService($db,$ops);$flow=new StudentWorkflow($db,$ops,$cat,$academic);$integration=new EducbankIntegration($db);
function ek():string{return bin2hex(random_bytes(16));}
function ec(bool $v,string $label):void{if(!$v)throw new RuntimeException($label);echo "PASS: $label\n";}
function er(callable $f,string $label):void{try{$f();}catch(RuleViolation $e){ec(true,$label);return;}throw new RuntimeException($label);}
function ea(string $type,array $data):int{global $cat;return (int)$cat->create($type,$data,ek())['id'];}
function rest_url($p):string{return 'https://school.test/wp-json/'.$p;}
function wp_salt($scope):string{return 'salt-for-educbank-tests';}
$GLOBALS['eb_remote']=['enrollment'=>[],'invoice'=>[]];$GLOBALS['eb_requests']=[];$GLOBALS['eb_uuid']=1;
function wp_remote_request($url,$args){global $wpdb,$db;
 ec(!$wpdb->pdo->inTransaction(),'HTTP fora da transação local');$GLOBALS['eb_requests'][]=[$url,$args];parse_str(parse_url($url,PHP_URL_QUERY)??'',$query);$parts=explode('/',trim(parse_url($url,PHP_URL_PATH),'/'));$type=$parts[2];$id=$parts[3]??null;$method=$args['method'];$body=isset($args['body'])?json_decode($args['body'],true):[];
 foreach(['showCanceledEnrollments','showCanceledInvoices'] as $flag)if(isset($query[$flag])&&!in_array($query[$flag],['true','false'],true))return ['code'=>400,'body'=>json_encode(['title'=>'One or more validation errors occurred.','errors'=>[$flag=>["The value '".$query[$flag]."' is not valid."]]])];
 if(isset($GLOBALS['eb_http_error'])){$response=$GLOBALS['eb_http_error'];unset($GLOBALS['eb_http_error']);return $response;}
 if(in_array($method,['POST','PUT'],true)&&!isset($parts[4])&&isset($GLOBALS['eb_rejected_zip'])){$zip=$type==='enrollment'?($body['guardians'][0]['address']['zipCode']??null):($body['payer']['address']['zipCode']??null);if($zip===$GLOBALS['eb_rejected_zip'])return ['code'=>404,'body'=>json_encode(['error'=>['message'=>$GLOBALS['eb_postal_message']??'CEP '.$zip.' não encontrado']])];}
 if(!empty($GLOBALS['eb_fail']))return new WP_Error('timeout','Unconfirmed');
 if($method==='GET'&&!$id){$items=array_values(array_filter($GLOBALS['eb_remote'][$type],fn($r)=>!isset($query['externalId'])||$r['externalId']===$query['externalId']));$out=['items'=>$items,'totalCount'=>count($items)];}
 elseif($method==='GET')$out=$GLOBALS['eb_remote'][$type][$id];
 elseif($method==='POST'&&!$id){$id=sprintf('00000000-0000-0000-0000-%012d',$GLOBALS['eb_uuid']++);$out=$body+['id'=>$id,$type==='invoice'?'state':'enrollmentStatus'=>$type==='invoice'?'Pending':'Active'];if($type==='enrollment'&&$out['term']===null)$out['term']=1;if($type==='invoice'&&!empty($GLOBALS['eb_derive_student']))$out['items'][0]['studentExternalId']=$GLOBALS['eb_remote']['enrollment'][$out['items'][0]['enrollmentId']]['externalId'];$GLOBALS['eb_remote'][$type][$id]=$out;
  if(($GLOBALS['eb_timeout_type']??'')===$type){unset($GLOBALS['eb_timeout_type']);return new WP_Error('timeout','Response lost after remote commit');}
  if($type==='invoice'&&!empty($GLOBALS['eb_concurrent'])){unset($GLOBALS['eb_concurrent']);$title=(int)$body['externalId'];$db->update('lancamentos',$title,['vencimento'=>'2028-04-20']);}
 }elseif($method==='PUT'){$out=$GLOBALS['eb_remote'][$type][$id]=array_replace($GLOBALS['eb_remote'][$type][$id],$body);if($type==='invoice'&&!empty($GLOBALS['eb_derive_student'])){$out['items'][0]['studentExternalId']=$GLOBALS['eb_remote']['enrollment'][$out['items'][0]['enrollmentId']]['externalId'];$GLOBALS['eb_remote'][$type][$id]=$out;}if($type==='invoice'&&!empty($GLOBALS['eb_concurrent'])){unset($GLOBALS['eb_concurrent']);$db->update('lancamentos',(int)$body['externalId'],['vencimento'=>'2028-04-20']);}}
 elseif($method==='POST'&&($parts[4]??'')==='cancel'){
  $GLOBALS['eb_remote'][$type][$id]['state']='Canceled';$out=$GLOBALS['eb_remote'][$type][$id];
  if(!empty($GLOBALS['eb_empty_cancel']))return ['code'=>200,'body'=>''];
 }
 else throw new RuntimeException('Unexpected HTTP operation');
 return ['code'=>200,'body'=>json_encode($out)];
}
function wp_remote_retrieve_response_code($r){return $r['code'];}function wp_remote_retrieve_body($r){return $r['body'];}
function jobs(string $type=''):array{global $db;return $db->rows('SELECT * FROM '.$db->table('educbank_fila').($type!==''?' WHERE tipo=\''.$type.'\'':'').' ORDER BY idintegracao');}
function signE(int $id):void {global $db,$ops;(new \EducacionalERP\Application\Contracts($db,$ops))->sign($id,['versao'=>$db->get('contratos',$id)['versao'],'confirmado'=>true],ek());}
function retryAll():void{global $db;$db->query('UPDATE '.$db->table('educbank_fila')." SET proxima_tentativa=NULL WHERE status='erro'");}
$db->update('coligadas',1,['cnpj'=>'11222333000181']);$period=ea('periodos_letivos',['codigo'=>'2028','descricao'=>'Ano letivo 2028','data_inicio'=>'2028-01-01','data_fim'=>'2028-12-31']);$course=ea('cursos',['codigo'=>'EF','nome'=>'Fundamental']);$shift=ea('turnos',['codigo'=>'M','nome'=>'Manhã']);$plan=ea('planos_pagamento',['codperiodo'=>$period,'codigo'=>'2028','nome'=>'Anuidade','valor_anuidade'=>'2000.00']);$class=ea('turmas',['codperiodo'=>$period,'idcurso'=>$course,'idturno'=>$shift,'idplano'=>$plan,'capacidade'=>30,'codigo'=>'6ANOM','nome'=>'6º ANO M']);
$address=['pais'=>'BR','estado'=>'PR','cidade'=>'Curitiba','rua'=>'Rua Escola','numero'=>'10','cep'=>'80010000'];$rf=ea('pessoas',['nome'=>'Maria Educbank','data_nascimento'=>'1980-01-01','cpf'=>'52998224725','email'=>'maria@example.test']+$address);$rf2=ea('pessoas',['email'=>'fixture-educbank-4@example.test','nome'=>'José Educbank','data_nascimento'=>'1980-02-01','cpf'=>'11144477735']+$address);$studentPerson=ea('pessoas',['email'=>'fixture-educbank-3@example.test','nome'=>'Aluno Educbank','data_nascimento'=>'2015-01-01']);$student=ea('alunos',['codpessoa'=>$studentPerson,'ra'=>'001234']);$cat->link($student,['codpessoa_responsavel'=>$rf,'parentesco'=>'mae','responsavel_financeiro'=>1],ek());$cat->link($student,['codpessoa_responsavel'=>$rf2,'parentesco'=>'pai'],ek());
ec(jobs()===[],'Integração desativada não enfileira nem faz HTTP');update_option('ederp_schema_version',Installer::VERSION);
$config=['ativo'=>1,'ambiente'=>'sandbox','sandbox'=>['tenant'=>'escola-teste','token'=>'sandbox-secret-token'],'producao'=>['tenant'=>'escola','token'=>'production-secret-token'],'plano'=>'Gateway','item_nome'=>'mensalidade','multa'=>'2.00','juros_diarios'=>'0.03','periodos'=>[$period=>['ano'=>2028,'semestre'=>null]],'turmas'=>[$class=>'EF:6'],'versao'=>0];$integration->save($config);$public=$integration->settings();
ec(!str_contains(json_encode($public),'secret-token')&&!str_contains(json_encode(get_option('ederp_educbank')),'secret-token'),'Tokens criptografados e ausentes do retorno público');er(fn()=>$integration->save($config),'Versão antiga não sobrescreve configuração');
$connection=$integration->test();ec($connection['consultas']===['matriculas'=>true,'faturas'=>true]&&count($GLOBALS['eb_requests'])===2,'Teste exercita as consultas de matrícula e fatura sem criar registros');foreach($GLOBALS['eb_requests'] as [$url,$args]){parse_str(parse_url($url,PHP_URL_QUERY),$params);$flag=str_contains($url,'/invoice')?'showCanceledInvoices':'showCanceledEnrollments';ec($params[$flag]==='true','Filtro booleano no teste usa true, nunca 1');}ec($GLOBALS['eb_remote']['enrollment']===[]&&$GLOBALS['eb_remote']['invoice']===[],'Teste de consulta não emite matrícula ou fatura');$beforeEnrollment=count($GLOBALS['eb_requests']);
$initial=$flow->batch(['codperiodo'=>$period,'idturma'=>$class,'alunos'=>[$student],'quantidade_parcelas'=>2,'primeiro_vencimento'=>'2028-01-10'],ek())['items'][0];$enrollment=(int)$initial['idmatricula'];$contract=(int)$initial['idcontrato'];ec(count(jobs('matricula'))===1&&count(jobs('fatura'))===2,'Matrícula e cada mensalidade entram na mesma fila transacional sem duplicar');ec(count($GLOBALS['eb_requests'])===$beforeEnrollment,'Gravar matrícula não chama rede');
makeLegacyPricing($db,$contract);(new ContractDiscounts($db,$ops))->add($contract,['nome'=>'Bolsa','valor'=>'100.00','parcela_inicio'=>1,'parcela_fim'=>2],ek());update_option('ederp_pontualidade','50.00');
ec(count($integration->listing(1,'espera_assinatura')['items'])===3,'Matrícula e faturas aguardam assinatura');
$integration->backlog(['codperiodo'=>$period],ek());$integration->process(1,10);
ec(count($GLOBALS['eb_requests'])===$beforeEnrollment,'Processamento e inclusão do período não enviam contrato sem assinatura');
$db->query('UPDATE '.$db->table('educbank_fila')." SET status='pendente'");$integration->process(1,10);
ec(count($GLOBALS['eb_requests'])===$beforeEnrollment&&count($integration->listing(1,'espera_assinatura')['items'])===3,'Fila antiga pendente é bloqueada antes de qualquer envio');
$signature=new ContractSignatures($db);
$fingerprint=new ReflectionMethod($signature,'fingerprint');
$applySignature=new ReflectionMethod($signature,'apply');
$createdAt='2026-11-30 12:00:00';
$revisionHash=$fingerprint->invoke(null,$db->get('contratos',$contract));
$pdfHash=hash('sha256','Contrato Educbank de teste');
$attemptFields=['idcontrato'=>$contract,'api_base'=>'https://signing.example.test','original_hash'=>$pdfHash,
    'revisao_hash'=>$revisionHash,'responsavel_nome'=>'Maria','consultar_apos'=>$createdAt];
$prepared=$db->insert('assinatura_envios',$attemptFields+['referencia'=>'envio-educbank-1','revisao'=>1]);
$summary=['uuid'=>'a0000000-0000-0000-0000-000000000010','external_ref'=>'envio-educbank-1',
    'issued_sha256'=>$pdfHash,'source'=>'erp_pdf','is_signed'=>false];
$applySignature->invoke($signature,$db->get('assinatura_envios',$prepared),$summary+['status'=>'draft']);
$integration->process(1,10);
ec(count($integration->listing(1,'espera_assinatura')['items'])===3&&count($GLOBALS['eb_requests'])===$beforeEnrollment,
    'Contrato em rascunho no provedor não libera os envios');
$applySignature->invoke($signature,$db->get('assinatura_envios',$prepared),$summary+['status'=>'sent']);
ec(count($integration->listing(1,'pendente')['items'])===3&&count($GLOBALS['eb_requests'])===$beforeEnrollment,
    'Confirmação do envio para assinatura libera o lote sem HTTP Educbank na transação');
$applySignature->invoke($signature,$db->get('assinatura_envios',$prepared),$summary+['status'=>'cancelled']);
$integration->process(1,10);
ec(count($integration->listing(1,'espera_assinatura')['items'])===3&&count($GLOBALS['eb_requests'])===$beforeEnrollment,
    'Convite cancelado antes do cron bloqueia a primeira emissão');
$latest=$db->insert('assinatura_envios',$attemptFields+['referencia'=>'envio-educbank-2','revisao'=>2]);
$latestSummary=array_replace($summary,['uuid'=>'a0000000-0000-0000-0000-000000000011','external_ref'=>'envio-educbank-2']);
$applySignature->invoke($signature,$db->get('assinatura_envios',$latest),$latestSummary+['status'=>'viewed']);
$GLOBALS['eb_http_error']=['code'=>400,'body'=>json_encode(['title'=>'One or more validation errors occurred.','errors'=>['showCanceledEnrollments'=>["The value '1' is not valid."]]])];$integration->process(1,1);$failed=jobs('matricula')[0];ec($failed['status']==='erro'&&str_contains($failed['erro'],'ao consultar matrículas')&&str_contains($failed['erro'],'showCanceledEnrollments'),'Fila persiste o campo e motivo devolvidos pelo HTTP 400');ec($GLOBALS['eb_remote']['enrollment']===[]&&count(jobs('fatura'))===2,'Erro de consulta não cria matrícula remota e preserva as mensalidades locais');$integration->retry((int)$failed['idintegracao']);
// A valid format does not prove a CEP exists in the provider's postal database.
$GLOBALS['eb_rejected_zip']='80240091';$db->update('pessoas',$rf,['cep'=>'80240-091']);$integration->process(1,10);$failed=jobs('matricula')[0];$payerCode=$db->get('pessoas',$rf)['codigo_pessoa'];
ec($failed['status']==='erro'&&str_contains($failed['erro'],'HTTP 404 ao criar matrícula')&&str_contains($failed['erro'],'CEP 80240091 não encontrado'),'CEP recusado mantém a mensagem e operação originais do Educbank');
ec(str_contains($failed['erro'],'Responsável financeiro: código '.$payerCode)&&str_contains($failed['erro'],'Pessoas > Endereço')&&str_contains($failed['erro'],'sandbox'),'Erro identifica o código do responsável, campo e ambiente para conferência');
ec($db->get('pessoas',$rf)['cep']==='80240-091'&&$GLOBALS['eb_remote']['enrollment']===[]&&$GLOBALS['eb_remote']['invoice']===[],'CEP recusado não é substituído, não marca integração e mantém faturas aguardando');
$db->update('pessoas',$rf,['cep'=>'80010-000']);ec(jobs('matricula')[0]['status']==='pendente','Correção do endereço reenfileira a matrícula automaticamente');
$integration->process(1,10);ec(count($GLOBALS['eb_remote']['enrollment'])===1&&count($GLOBALS['eb_remote']['invoice'])===2,'Correção do CEP cria matrícula antes das duas faturas sem duplicação');
ec($db->get('contratos',$contract)['assinado_em']===null,'Faturas são emitidas com convite confirmado e assinatura ainda pendente');
$remote=array_values($GLOBALS['eb_remote']['invoice'])[0];$remoteM=array_values($GLOBALS['eb_remote']['enrollment'])[0];
ec($remoteM['guardians'][0]['address']['zipCode']==='80010000'&&$remote['payer']['address']['zipCode']==='80010000','CEP corrigido é enviado sem máscara na matrícula e fatura');unset($GLOBALS['eb_rejected_zip']);
ec($remoteM['academicProgram']==='EF:6'&&$remoteM['academicYear']===2028&&$remoteM['guardians'][0]['document']==='52998224725','Matrícula envia série, ano, aluno e responsável financeiro');
ec($remote['items'][0]['enrollmentId']===$remoteM['id']&&$remote['items'][0]['studentExternalId']==='001234'&&$remote['companyCnpj']==='11222333000181','Fatura aponta matrícula, RA e CNPJ corretos');
ec($remote['items'][0]['valueCents']===100000&&$remote['items'][0]['fixedDiscountCents']===10000&&$remote['earlyPaymentDiscounts']===[['days'=>0,'valueCents'=>5000]],'Original, bolsa e pontualidade enviados separados, em centavos');ec($remote['paymentFine']['overdueFine']===0.02&&$remote['paymentFine']['dailyInterest']===0.0003,'Percentuais convertidos sem confundir juros diários e multa');
$firstRequest=$GLOBALS['eb_requests'][0];ec(str_starts_with($firstRequest[0],'https://escola-teste.api.sandbox.educbank.com.br/')&&$firstRequest[1]['headers']['Authorization']==='Bearer sandbox-secret-token'&&$firstRequest[1]['redirection']===0,'Sandbox, token e HTTPS corretos, sem redirecionar credencial');
signE($contract);
$before=count($GLOBALS['eb_requests']);foreach(jobs() as $job)$integration->retry((int)$job['idintegracao']);$integration->process(1,10);ec(count($GLOBALS['eb_requests'])===$before,'Reprocessar conteúdo já sincronizado não cria nem atualiza novamente');
$title=(int)jobs('fatura')[0]['idlancamento'];$db->update('lancamentos',$title,['vencimento'=>'2028-03-15']);
$GLOBALS['eb_rejected_zip']='80010000';$GLOBALS['eb_postal_message']='CEP não encontrado. '.str_repeat('Validação inválida çã. ',40);$integration->process(1,10);$failedInvoice=jobs('fatura')[0];
ec($failedInvoice['status']==='erro'&&str_contains($failedInvoice['erro'],'HTTP 404 ao atualizar fatura')&&str_contains($failedInvoice['erro'],'Responsável financeiro: código '.$payerCode),'Recusa do CEP ao atualizar fatura também identifica o pagador correto');
ec(strlen($failedInvoice['erro'])<=480&&preg_match('//u',$failedInvoice['erro'])===1&&str_contains($failedInvoice['erro'],'base de CEPs em sandbox'),'Orientação permanece legível e cabe no histórico mesmo com retorno longo');
unset($GLOBALS['eb_rejected_zip'],$GLOBALS['eb_postal_message']);$integration->retry((int)$failedInvoice['idintegracao']);$integration->process(1,10);$remote=$GLOBALS['eb_remote']['invoice'][jobs('fatura')[0]['idremoto']];ec($remote['dueDate']==='2028-03-15'&&count($GLOBALS['eb_remote']['invoice'])===2,'Alteração de vencimento usa PUT e mantém a mesma fatura');
(new FinanceService($db,$ops))->changeGuardian($student,['codpessoa_nova'=>$rf2,'motivo'=>'Troca para teste'],ek());$integration->process(1,10);$remoteM=array_values($GLOBALS['eb_remote']['enrollment'])[0];ec($remoteM['guardians'][0]['document']==='11144477735'&&!array_filter($GLOBALS['eb_remote']['invoice'],fn($r)=>$r['payerDocument']!=='11144477735'),'Troca de responsável atualiza matrícula e faturas abertas');
$secondPerson=ea('pessoas',['email'=>'fixture-educbank-2@example.test','nome'=>'Segundo Educbank','data_nascimento'=>'2016-01-01']);$second=ea('alunos',['codpessoa'=>$secondPerson,'ra'=>'005678']);$cat->link($second,['codpessoa_responsavel'=>$rf,'parentesco'=>'mae','responsavel_financeiro'=>1],ek());$GLOBALS['eb_timeout_type']='enrollment';$secondM=$flow->batch(['codperiodo'=>$period,'idturma'=>$class,'alunos'=>[$second],'quantidade_parcelas'=>1,'primeiro_vencimento'=>'2028-02-10'],ek())['items'][0];signE((int)$secondM['idcontrato']);$integration->process(1,10);ec(count($GLOBALS['eb_remote']['enrollment'])===2,'Timeout depois do POST preserva matrícula criada no parceiro');$waiting=$db->row('SELECT * FROM '.$db->table('educbank_fila')." WHERE ambiente='sandbox' AND tipo='fatura' AND idmatricula=%d",[(int)$secondM['idmatricula']]);$db->update('educbank_fila',(int)$waiting['idintegracao'],['status'=>'revisao','tentativas'=>8]);$parent=$db->row('SELECT * FROM '.$db->table('educbank_fila')." WHERE ambiente='sandbox' AND tipo='matricula' AND idlocal=%d",[(int)$secondM['idmatricula']]);$integration->retry((int)$parent['idintegracao']);$integration->process(1,10);$resumed=$db->get('educbank_fila',(int)$waiting['idintegracao']);ec($resumed['status']==='pendente'&&(int)$resumed['tentativas']===0,'Matrícula recuperada libera automaticamente faturas que só aguardavam a matrícula');$integration->process(1,10);ec(count($GLOBALS['eb_remote']['enrollment'])===2&&count($GLOBALS['eb_remote']['invoice'])===3,'Consulta externalId recupera confirmação perdida sem duplicar matrícula');
// Cancel a future invoice, including the school enrollment lifecycle.
(new EnrollmentLifecycle($db,$ops))->cancel($enrollment,['versao'=>$db->get('matriculas',$enrollment)['versao']],ek());$integration->process(1,10);ec(count(array_filter($GLOBALS['eb_remote']['invoice'],fn($r)=>$r['state']==='Canceled'))===2,'Cancelamento local cancela só as faturas futuras da matrícula correspondente');
// Rollback must also discard queued intents.
$queueBefore=jobs();$count=count($queueBefore);try{$db->atomic(function()use($db,$title){$db->update('lancamentos',$title,['vencimento'=>'2028-07-07']);throw new RuleViolation('Rollback');});}catch(RuleViolation $e){}ec(jobs()===$queueBefore&&count(jobs())===$count&&$db->get('lancamentos',$title)['vencimento']==='2028-03-15','Rollback não altera lançamento ou quantidade de vínculos');
$before=count($GLOBALS['eb_remote']['invoice']);$GLOBALS['eb_timeout_type']='invoice';$GLOBALS['eb_derive_student']=true;$thirdPerson=ea('pessoas',['email'=>'fixture-educbank-1@example.test','nome'=>'Terceiro Educbank','data_nascimento'=>'2017-01-01']);$third=ea('alunos',['codpessoa'=>$thirdPerson,'ra'=>'009999']);$cat->link($third,['codpessoa_responsavel'=>$rf,'parentesco'=>'mae','responsavel_financeiro'=>1],ek());$thirdM=$flow->batch(['codperiodo'=>$period,'idturma'=>$class,'alunos'=>[$third],'quantidade_parcelas'=>1,'primeiro_vencimento'=>'2028-02-10'],ek())['items'][0];signE((int)$thirdM['idcontrato']);$integration->process(1,10);retryAll();$integration->process(1,10);ec(count($GLOBALS['eb_remote']['invoice'])===$before+1,'Timeout de fatura também recupera UUID sem outro POST');$recovered=jobs('fatura');$recovered=end($recovered);ec($recovered['status']==='sincronizado'&&$recovered['idremoto']!==null,'Resposta perdida com studentExternalId derivado da matrícula recupera o UUID com segurança');ec($GLOBALS['eb_remote']['invoice'][$recovered['idremoto']]['items'][0]['studentExternalId']===(string)$thirdM['idmatricula'],'Servidor simulado reproduz referência de matrícula diferente do RA');unset($GLOBALS['eb_derive_student']);
$allJobs=jobs('fatura');$j=end($allJobs);$GLOBALS['eb_concurrent']=true;$integration->retry((int)$j['idintegracao']);$db->update('lancamentos',(int)$j['idlancamento'],['vencimento'=>'2028-04-10']);$integration->process(1,10); ec($db->get('educbank_fila',(int)$j['idintegracao'])['status']==='pendente','Alteração concorrente durante HTTP permanece pendente');$integration->process(1,10);ec($GLOBALS['eb_remote']['invoice'][$j['idremoto']]['dueDate']==='2028-04-20','Próximo lote envia o valor mais recente após alteração concorrente');
// A collision must not take over another invoice from an older ERP.
$collisionJob=$db->get('educbank_fila',(int)$j['idintegracao']);$ownRemote=$GLOBALS['eb_remote']['invoice'][$collisionJob['idremoto']];$GLOBALS['eb_remote']['invoice'][$collisionJob['idremoto']]['items'][0]['studentExternalId']='OUTRA-PESSOA';$db->update('educbank_fila',(int)$j['idintegracao'],['idremoto'=>null,'hash_sincronizado'=>null,'identidade_hash'=>null,'status'=>'pendente']);$before=count(array_filter($GLOBALS['eb_requests'],fn($r)=>$r[1]['method']!=='GET'));$integration->process(1,10);ec(count(array_filter($GLOBALS['eb_requests'],fn($r)=>$r[1]['method']!=='GET'))===$before&&$db->get('educbank_fila',(int)$j['idintegracao'])['status']==='erro','Colisão de externalId com outro aluno bloqueia criação e atualização');$GLOBALS['eb_remote']['invoice'][$collisionJob['idremoto']]=$ownRemote;$db->update('educbank_fila',(int)$j['idintegracao'],['idremoto'=>$collisionJob['idremoto'],'hash_sincronizado'=>$collisionJob['hash_sincronizado'],'status'=>'sincronizado']);
// Credentials and mappings are scoped by legal entity, not by whoever opened the page.
$other=$db->insert('coligadas',['nome'=>'OUTRA ESCOLA','razao_social'=>'OUTRA ESCOLA','cnpj'=>'11444777000161']);Coligadas::within($other,function()use($integration,$j,$config){ec($integration->settings()['configuracao']['sandbox']['token_configurado']===false,'Outra coligada não recebe a credencial da principal');er(fn()=>$integration->retry((int)$j['idintegracao']),'Outra coligada não reprocessa vínculo da principal');er(fn()=>$integration->save($config),'Mapeamento de turma/período de outra coligada é rejeitado');});
// Deferred renewal composition creates an enrollment, never provisional installments.
$deferredPerson=ea('pessoas',['email'=>'fixture-educbank-0@example.test','nome'=>'Aluno Contrato Pendente','data_nascimento'=>'2018-01-01']);$deferredStudent=ea('alunos',['codpessoa'=>$deferredPerson,'ra'=>'007777']);$cat->link($deferredStudent,['codpessoa_responsavel'=>$rf,'parentesco'=>'mae','responsavel_financeiro'=>1],ek());$deferred=$db->atomic(function()use($academic,$deferredStudent,$period,$class){$m=$academic->placeInside($deferredStudent,$period,$class,ek());return $m+$academic->createContractInside((int)$m['idmatricula'],['quantidade_parcelas'=>2,'primeiro_vencimento'=>'2028-06-10'],ek(),true);});ec(!array_filter(jobs('fatura'),fn($r)=>(int)$r['idmatricula']===(int)$deferred['idmatricula']),'Contrato de rematrícula pendente não gera faturas');$deferredId=(int)$deferred['idcontrato'];$deferredEnrollment=(int)$deferred['idmatricula'];
$integration->process(1,10);
ec((int)$db->get('contratos',$deferredId)['parcelas_geradas']===0&&count($GLOBALS['eb_remote']['enrollment'])===3,'Rematrícula sem assinatura permanece sem parcelas e sem matrícula remota');
$time='2026-11-30 12:00:00';$uuid='a0000000-0000-0000-0000-000000000001';$hash=hash('sha256','Contrato de teste');
$attempt=$db->insert('assinatura_envios',['idcontrato'=>$deferredId,'revisao'=>1,'referencia'=>'assinatura-educbank',
 'api_base'=>'https://signing.example.test','uuid'=>$uuid,'situacao'=>'sent','original_hash'=>$hash,
 'revisao_hash'=>$fingerprint->invoke(null,$db->get('contratos',$deferredId)),'responsavel_nome'=>'Maria','consultar_apos'=>$time]);
$upgradeLock=(new ReflectionMethod($integration,'queueLock'))->invoke($integration,[1,'sandbox','escola-teste']);
delete_option($upgradeLock.'_liberar_envios_confirmados');
$integration->process(1,10);
ec((int)$db->get('contratos',$deferredId)['parcelas_geradas']===1&&$db->get('contratos',$deferredId)['assinado_em']===null
    &&count(array_filter(jobs('fatura'),fn($r)=>(int)$r['idmatricula']===$deferredEnrollment))===2,
    'Atualização recupera convite já enviado e gera parcelas de rematrícula antes da assinatura');
$message=['uuid'=>$uuid,'status'=>'signed','is_signed'=>true,'event'=>'contract.signed','event_id'=>$uuid.':signed',
 'external_ref'=>'assinatura-educbank','issued_sha256'=>$hash,'signed_at'=>$time,'pdf_sha256'=>hash('sha256','Contrato assinado')];
wp_set_current_user(0);
$signature->receive($db->get('assinatura_envios',$attempt),$message);
$queued=jobs();$signature->receive($db->get('assinatura_envios',$attempt),$message);
ec($db->get('contratos',$deferredId)['assinado_em']===$time&&jobs()===$queued,'Confirmação eletrônica mantém a assinatura registrada e repetição preserva a mesma intenção');
$integration->process(1,10);
ec((int)$db->get('contratos',$deferredId)['parcelas_geradas']===1&&count(array_filter(jobs('fatura'),fn($r)=>(int)$r['idmatricula']===$deferredEnrollment))===2,'Confirmação posterior da assinatura reaproveita as parcelas já geradas');
$integration->process(1,10);$beforeRetry=count($GLOBALS['eb_requests']);$integration->process(1,10);
wp_set_current_user(1);
$created=array_values(array_filter(jobs(),fn($r)=>(int)$r['idmatricula']===$deferredEnrollment));
ec(count($created)===3&&count(array_filter($created,fn($job)=>$job['status']==='sincronizado'))===3&&count($GLOBALS['eb_remote']['enrollment'])===4&&count($GLOBALS['eb_remote']['invoice'])===6&&count($GLOBALS['eb_requests'])===$beforeRetry,'Faturas da rematrícula recebem o vínculo confirmado e o processamento repetido não duplica cobranças');
$batchKey=ek();$before=count(jobs());$batch=$integration->backlog(['codperiodo'=>$period],$batchKey);$once=jobs();ec($integration->backlog(['codperiodo'=>$period],$batchKey)===$batch&&jobs()===$once&&count(jobs())===$before,'Enfileirar período e repetir requisição não duplica vínculos');
// Missing mapping prevents HTTP and remains visible in the queue.
$s=Settings::publicData(1);$s['turmas']=[];$integration->save($s);$before=count(array_filter($GLOBALS['eb_requests'],fn($r)=>$r[1]['method']!=='GET'));$integration->process(1,10);ec(count(array_filter($GLOBALS['eb_requests'],fn($r)=>$r[1]['method']!=='GET'))===$before&&count(array_filter(jobs(),fn($j)=>$j['status']==='erro'))>0,'Turma sem mapeamento não envia série inventada');
// A new environment has independent UUIDs and credentials; it is never silently enabled by upgrade.
$s=Settings::publicData(1);$s['ambiente']='producao';$s['turmas']=[$class=>'EF:6'];$integration->save($s);$integration->backlog(['codperiodo'=>$period],ek());$production=$db->rows('SELECT * FROM '.$db->table('educbank_fila')." WHERE ambiente='producao'");ec(count($production)>0&&!array_filter($production,fn($r)=>$r['idremoto']!==null),'Produção tem vínculos próprios e não reutiliza UUIDs de sandbox');

$s=Settings::publicData(1);$s['ambiente']='producao';$s['ativo']=0;$s['turmas']=[$class=>'EF:6'];$integration->save($s);ec($integration->process(1)['desativado']===true,'Desativada não processa nem usa produção');
wp_set_current_user(999);er(fn()=>$integration->settings(),'Usuário comum não lê configuração ou tokens');er(fn()=>$integration->retry((int)$j['idintegracao']),'Usuário comum não reprocessa cobrança');wp_set_current_user(1);
// Manual cancellation, queue controls, and date-based external transfers.
$s=Settings::publicData(1);$s['ativo']=1;$s['ambiente']='sandbox';$integration->save($s);
$integration->process(1,10);$integration->process(1,10);
$finance=new FinanceService($db,$ops);
$manual=$db->get('educbank_fila',(int)$j['idintegracao']);
$manualId=(int)$manual['idlancamento'];$manualJob=(int)$manual['idintegracao'];
$integration->control($manualJob,['acao'=>'pausar']);
$before=count($GLOBALS['eb_requests']);
$request=['versao'=>$db->get('lancamentos',$manualId)['versao'],'motivo'=>'Cancelamento manual de teste'];
$key=ek();$cancelled=$finance->cancel($manualId,$request,$key);
ec($cancelled['status']==='cancelado'&&$finance->cancel($manualId,$request,$key)===$cancelled,'Cancelamento manual auditável e idempotente');
ec(count($GLOBALS['eb_requests'])===$before&&$db->get('educbank_fila',$manualJob)['status']==='pendente','Cancelamento local inclui intenção durável sem fazer HTTP');
er(fn()=>(new EducacionalERP\Application\FinancialDeletion($db,$ops))->remove($manualId,['versao'=>$db->get('lancamentos',$manualId)['versao'],'motivo'=>'Retirar da lista'],ek()),'Exclusão não descarta cancelamento pendente da fatura');
$integration->controlQueue(['acao'=>'pausar']);
ec($integration->listing()['pausada']&&$integration->process(1,10)['pausada']&&count($GLOBALS['eb_requests'])===$before,'Pausa da fila interrompe o processamento');
$integration->controlQueue(['acao'=>'retomar']);$integration->process(1,10);
ec($GLOBALS['eb_remote']['invoice'][$manual['idremoto']]['state']==='Pending'&&count($integration->listing(1,'pausado')['items'])===1,'Pausa individual sobrevive ao reenfileiramento e à retomada da fila');
ec($integration->retry($manualJob)['pausado'],'Reprocessar mantém a pausa individual');
$integration->control($manualJob,['acao'=>'retomar']);
$GLOBALS['eb_empty_cancel']=true;
$integration->process(1,10);unset($GLOBALS['eb_empty_cancel']);
ec($GLOBALS['eb_remote']['invoice'][$manual['idremoto']]['state']==='Canceled'&&$db->get('educbank_fila',$manualJob)['status_remoto']==='Canceled','Cancelamento sem corpo só é confirmado após consultar a fatura');
$cancelPosts=array_values(array_filter($GLOBALS['eb_requests'],fn($r)=>str_ends_with($r[0],'/'.$manual['idremoto'].'/cancel')));
ec(count($cancelPosts)===1&&json_decode($cancelPosts[0][1]['body'],true)['reasonCancellation']==='Other','Cancelamento manual usa o motivo de API adequado uma única vez');
$history=$integration->history($manualJob);
ec(!array_diff(['pausar','solicitar_cancelamento','retomar','reprocessar','tentar','resultado'],array_column($history['items'],'acao'))&&!str_contains(json_encode($history),'secret-token'),'Histórico reúne tentativa, resultado e ações administrativas sem credenciais');
Coligadas::within($other,fn()=>er(fn()=>$integration->history($manualJob),'Histórico restrito à coligada do envio'));

$GLOBALS['ederp_fixture_time']=strtotime('2028-01-10 12:00:00 UTC');
$transferPerson=ea('pessoas',['email'=>'fixture-educbank-transfer@example.test','nome'=>'Estudante Transferência','data_nascimento'=>'2016-01-01']);
$transferStudent=ea('alunos',['codpessoa'=>$transferPerson,'ra'=>'EB-TRANSF']);
$cat->link($transferStudent,['codpessoa_responsavel'=>$rf,'parentesco'=>'mae','responsavel_financeiro'=>1],ek());
$transfer=$flow->batch(['codperiodo'=>$period,'idturma'=>$class,'alunos'=>[$transferStudent],'quantidade_parcelas'=>7,'primeiro_vencimento'=>'2028-01-10'],ek())['items'][0];
$transferId=(int)$transfer['idmatricula'];
signE((int)$transfer['idcontrato']);
$transferJobs=array_values(array_filter(jobs('fatura'),fn($row)=>(int)$row['idmatricula']===$transferId));
$first=(int)$transferJobs[0]['idintegracao'];$second=(int)$transferJobs[1]['idintegracao'];$last=(int)$transferJobs[6]['idintegracao'];
$integration->control($last,['acao'=>'pausar']);$integration->control($second,['acao'=>'priorizar']);
$integration->process(1,1);
ec(!$db->get('educbank_fila',$second)['idremoto'],'Prioridade mantém a matrícula como dependência');
$integration->process(1,1);
ec($db->get('educbank_fila',$second)['idremoto']!==null&&$db->get('educbank_fila',$first)['idremoto']===null,'Prioridade altera a ordem de faturas do lote');
$integration->control($second,['acao'=>'prioridade_normal']);
$integration->process(1,10);
$transferJobs=array_values(array_filter(jobs('fatura'),fn($row)=>(int)$row['idmatricula']===$transferId));
ec(count($integration->listing(1,'','EB-TRANSF')['items'])===8,'Busca por RA localiza matrícula e todas as faturas da fila');
$GLOBALS['ederp_fixture_time']=strtotime('2028-05-20 12:00:00 UTC');
$local=array_map(fn($row)=>$db->get('lancamentos',(int)$row['idlancamento']),$transferJobs);
$finance->pay((int)$local[3]['idlancamento'],['valor_pago'=>'10.00','forma_pagamento'=>'pix'],ek());
$finance->pay((int)$local[4]['idlancamento'],['valor_pago'=>$local[4]['saldo_aberto'],'forma_pagamento'=>'pix'],ek());
er(fn()=>$finance->cancel((int)$local[3]['idlancamento'],['versao'=>$db->get('lancamentos',(int)$local[3]['idlancamento'])['versao'],'motivo'=>'Teste de parcela parcial'],ek()),'Cancelamento manual preserva uma baixa parcial');
$latePaid=$transferJobs[5]['idremoto'];$GLOBALS['eb_remote']['invoice'][$latePaid]['state']='Paid';
$before=count($GLOBALS['eb_requests']);
(new EnrollmentLifecycle($db,$ops))->external($transferId,[
    'versao'=>$db->get('matriculas',$transferId)['versao'],'data_solicitacao'=>'2028-02-10',
    'solicitante_tipo'=>'outro','solicitante_nome'=>'Solicitante de teste','colegio_destino'=>'Nova escola',
],ek());
$localAfter=array_map(fn($row)=>$db->get('lancamentos',(int)$row['idlancamento']),$transferJobs);
ec(array_column($localAfter,'status')===['aberto','aberto','cancelado','parcial','quitado','cancelado','cancelado'],'Transferência retroativa cancela somente cobranças sem baixa posteriores à data informada');
ec(count($GLOBALS['eb_requests'])===$before&&$localAfter[3]['valor_baixa']==='10.00'&&$localAfter[2]['valor_cancelado']===$local[2]['saldo_aberto'],'Transferência preserva baixas, registra saldo cancelado e não faz HTTP na transação');
$integration->control($last,['acao'=>'retomar']);$integration->process(1,10);
$review=$db->get('educbank_fila',(int)$transferJobs[5]['idintegracao']);
ec($review['status']==='revisao'&&$review['status_remoto']==='Paid'&&$GLOBALS['eb_remote']['invoice'][$latePaid]['state']==='Paid','Pagamento ocorrido no Educbank impede cancelamento e aparece para conferência');
ec($db->get('educbank_fila',$last)['status']==='ignorado'&&!$db->get('educbank_fila',$last)['idremoto'],'Cancelamento antes do envio impede criação de cobrança');
ec($GLOBALS['eb_remote']['invoice'][$transferJobs[2]['idremoto']]['state']==='Canceled'&&$GLOBALS['eb_remote']['invoice'][$transferJobs[1]['idremoto']]['state']==='Pending','Educbank cancela apenas a fatura sem pagamento após a data de transferência');
unset($GLOBALS['ederp_fixture_time']);

// A replanned invoice must never coexist remotely with an issued invoice it substitutes.
$queuePerson=ea('pessoas',['email'=>'fixture-educbank-replan@example.test','nome'=>'Aluno Replanejamento','data_nascimento'=>'2016-01-01']);
$queueStudent=ea('alunos',['codpessoa'=>$queuePerson,'ra'=>'EB-REPLAN']);
$cat->link($queueStudent,['codpessoa_responsavel'=>$rf,'parentesco'=>'mae','responsavel_financeiro'=>1],ek());
$queueCase=$flow->batch(['codperiodo'=>$period,'idturma'=>$class,'alunos'=>[$queueStudent],'quantidade_parcelas'=>2,'primeiro_vencimento'=>'2028-02-10'],ek())['items'][0];
$oldContract=(int)$queueCase['idcontrato'];
signE($oldContract);
$integration->process(1,10);
$jobsBefore=array_values(array_filter(jobs('fatura'),fn($row)=>(int)$row['idmatricula']===(int)$queueCase['idmatricula']));
ec(count($jobsBefore)===2&&!in_array(null,array_column($jobsBefore,'idremoto'),true),'Faturas do plano antigo foram emitidas antes do replanejamento');
$integration->control((int)$jobsBefore[0]['idintegracao'],['acao'=>'pausar']);
$rescheduling=new EducacionalERP\Application\ContractRescheduling($db,$ops);
$dates=['quantidade_parcelas'=>1,'primeiro_vencimento'=>'2028-03-10'];
$result=$rescheduling->create($oldContract,$dates+['previa'=>$rescheduling->preview($oldContract,$dates)['previa'],
    'motivo'=>'Novo parcelamento','confirmado'=>true],ek());
$replaced=(int)$result['idcontrato'];
$db->update('contratos',$replaced,['assinado_em'=>'2026-12-17 12:00:00']);
ec($rescheduling->activateSigned($replaced)['aplicado'],'Substituição assinada gera a nova cobrança local');
$integration->process(1,10);
$updatedJobs=array_values(array_filter(jobs('fatura'),fn($row)=>(int)$row['idmatricula']===(int)$queueCase['idmatricula']));
$newJob=end($updatedJobs);
ec(!$newJob['idremoto']&&str_contains($newJob['erro'],'cancelamento das faturas'),'Nova fatura depende dos cancelamentos anteriores, inclusive de envios pausados');
$integration->control((int)$jobsBefore[0]['idintegracao'],['acao'=>'retomar']);
$integration->retry((int)$newJob['idintegracao']);
$integration->process(1,10);
ec($db->get('educbank_fila',(int)$newJob['idintegracao'])['idremoto']!==null
    &&$db->get('educbank_fila',(int)$jobsBefore[0]['idintegracao'])['status_remoto']==='Canceled'
    &&$db->get('educbank_fila',(int)$jobsBefore[1]['idintegracao'])['status_remoto']==='Canceled',
    'Educbank recebe o parcelamento novo somente quando confirma os dois cancelamentos');

// REST authorization is enforced independently of the visible settings tab.
$GLOBALS['eb_routes']=[];
function register_rest_route($ns,$path,$args){$GLOBALS['eb_routes'][$path.' '.$args['methods']]=$args;}
$access=new Access($db);$controller=new EducacionalERP\Presentation\Rest\Controller($db,$access,$academic,$cat,new FinanceService($db,$ops),new EducacionalERP\Application\ExportService($db),new EducacionalERP\Application\RenewalService($db,$ops,$academic,$access),$flow);$controller->register();
$routeId='(?P<id>[1-9][0-9]{0,17})';
$ordinaryUser=wp_insert_user(['user_login'=>'queue-read-only','user_email'=>'fixture-queue-reader@example.test','user_pass'=>'fixture-only','role'=>'subscriber']);
foreach(['/educbank/configuracao GET','/educbank/configuracao POST','/educbank/processar POST','/educbank/enfileirar POST',
    '/educbank/fila/controle POST','/educbank/fila/'.$routeId.'/controle POST','/educbank/fila/'.$routeId.'/historico GET',
    '/lancamentos/'.$routeId.'/cancelar POST'] as $route){$permission=$GLOBALS['eb_routes'][$route]['permission_callback'];wp_set_current_user($ordinaryUser);ec(is_wp_error($permission(null)),'REST bloqueia usuário comum em '.$route);wp_set_current_user(1);ec($permission(null)===true,'REST permite administrador em '.$route);}
echo "EDUCBANK_OK\n";
