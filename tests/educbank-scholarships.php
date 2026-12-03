<?php
declare(strict_types=1);
require __DIR__.'/sqlite-bootstrap.php';require dirname(__DIR__).'/autoload.php';
require __DIR__.'/fixtures/legacy-pricing.php';
use EducacionalERP\Infrastructure\Database\{Database,Installer};
use EducacionalERP\Infrastructure\WordPress\Access;
use EducacionalERP\Infrastructure\Educbank\{Settings,ReturnSettings};
use EducacionalERP\Application\{CatalogService,AcademicService,Operations,StudentWorkflow,EducbankIntegration,EducbankPayload,EducbankReturns,ContractDiscounts,PaymentReceipt};
use EducacionalERP\Domain\RuleViolation;
$checks=0;
function signS(int $id):void {global $db,$ops;(new \EducacionalERP\Application\Contracts($db,$ops))->sign($id,['versao'=>$db->get('contratos',$id)['versao'],'confirmado'=>true],sk());}
function sk():string{return bin2hex(random_bytes(16));}
function sc(bool $v,string $label):void{global $checks;if(!$v)throw new RuntimeException($label);$checks++;echo "PASS: $label\n";}
function sr(callable $f,string $label):void{try{$f();}catch(RuleViolation $e){sc(true,$label);return;}throw new RuntimeException($label);}
function sa(string $type,array $data):int{global $cat;return (int)$cat->create($type,$data,sk())['id'];}
function wp_salt($scope):string{return 'test-scholarships-salt';}
function rest_url($p):string{return 'https://school.test/wp-json/'.$p;}
function wp_remote_retrieve_response_code($r){return $r['code'];}function wp_remote_retrieve_body($r){return $r['body'];}
$GLOBALS['sch_remote']=['enrollment'=>[],'invoice'=>[]];$GLOBALS['sch_requests']=[];$GLOBALS['sch_uuid']=1;
function wp_remote_request($url,$args){global $wpdb;
 if($wpdb->pdo->inTransaction())throw new RuntimeException('HTTP dentro da transação');
 $GLOBALS['sch_requests'][]=[$url,$args];parse_str(parse_url($url,PHP_URL_QUERY)??'',$q);$parts=explode('/',trim(parse_url($url,PHP_URL_PATH),'/'));$type=$parts[2];$id=$parts[3]??null;$method=$args['method'];$body=isset($args['body'])?json_decode($args['body'],true):[];
 if($method==='GET'&&!$id){$items=array_values(array_filter($GLOBALS['sch_remote'][$type],fn($r)=>!isset($q['externalId'])||$r['externalId']===$q['externalId']));$out=['items'=>$items,'totalCount'=>count($items)];}
 elseif($method==='GET')$out=$GLOBALS['sch_remote'][$type][$id];
 elseif($method==='POST'&&!$id){$id=sprintf('00000000-0000-0000-0000-%012d',$GLOBALS['sch_uuid']++);$out=$body+['id'=>$id,$type==='invoice'?'state':'enrollmentStatus'=>$type==='invoice'?'Pending':'Active'];
  if($type==='invoice'){$out['ebpayPlan']='ZeroDefault';$out['items'][0]['ebpayPlan']='ZeroDefault';$out['items'][0]['studentExternalId']=$GLOBALS['sch_remote']['enrollment'][$out['items'][0]['enrollmentId']]['externalId'];}
  $GLOBALS['sch_remote'][$type][$id]=$out;
 }elseif($method==='POST'&&($parts[4]??'')==='cancel'){
  $out=$GLOBALS['sch_remote'][$type][$id];if($out['state']==='Paid')return ['code'=>400,'body'=>json_encode(['error'=>['message'=>'Fatura já paga']])];$out['state']='Canceled';$GLOBALS['sch_remote'][$type][$id]=$out;
 }elseif($method==='PUT'){
  $old=$GLOBALS['sch_remote'][$type][$id];
  if($type==='invoice'){
   if(($body['items'][0]['ebpayPlan']??'ZeroDefault')!==$old['ebpayPlan'])return ['code'=>400,'body'=>json_encode(['error'=>['message'=>'Não é possível mudar o EbpayPlan da Fatura']])];
   if(array_diff(array_keys($body),['externalId','payerDocument','payer','dueDate','items','earlyPaymentDiscounts','paymentFine','reason']))return ['code'=>400,'body'=>json_encode(['error'=>['message'=>'InvoiceUpdateDto contém campos inválidos.']])];
  }
  $out=$GLOBALS['sch_remote'][$type][$id]=array_replace($old,$body);
 }else throw new RuntimeException('Unexpected HTTP operation');return ['code'=>200,'body'=>json_encode($out)];
}
function schJobs():array{global $db;return $db->rows('SELECT * FROM '.$db->table('educbank_fila')." WHERE tipo='fatura' ORDER BY idintegracao");}
function schPuts():array{return array_values(array_filter($GLOBALS['sch_requests'],fn($r)=>$r[1]['method']==='PUT'&&str_contains($r[0],'/invoice/')));}
function schPaid(array $r,int $conditional):array{$r['state']='Paid';$r['totalFixedDiscountCents']=$r['items'][0]['fixedDiscountCents'];$r['totalDiscountCents']=$r['totalFixedDiscountCents']+$conditional;$r['totalFineCents']=0;$r['paidCents']=$r['items'][0]['valueCents']-$r['totalDiscountCents'];$r['paidDate']='2026-01-01T00:00:00Z';$r['paidMethod']='pix';return $r;}
Access::install();$db=new Database($wpdb);$ops=new Operations($db);$cat=new CatalogService($db,$ops);$academic=new AcademicService($db,$ops);$flow=new StudentWorkflow($db,$ops,$cat,$academic);$integration=new EducbankIntegration($db);$discounts=new ContractDiscounts($db,$ops);$returns=new EducbankReturns($db);
$db->update('coligadas',1,['cnpj'=>'11222333000181']);update_option('ederp_schema_version',Installer::VERSION);
$period=sa('periodos_letivos',['codigo'=>'2028','descricao'=>'Ano letivo','data_inicio'=>'2028-01-01','data_fim'=>'2028-12-31']);$course=sa('cursos',['codigo'=>'EF','nome'=>'Fundamental']);$shift=sa('turnos',['codigo'=>'M','nome'=>'Manhã']);$plan=sa('planos_pagamento',['codperiodo'=>$period,'codigo'=>'A','nome'=>'Anual','valor_anuidade'=>'4000.00']);$class=sa('turmas',['codperiodo'=>$period,'idcurso'=>$course,'idturno'=>$shift,'idplano'=>$plan,'capacidade'=>30,'codigo'=>'6ANO','nome'=>'6º Ano']);
$rf=sa('pessoas',['nome'=>'Maria Teste','data_nascimento'=>'1980-01-01','cpf'=>'52998224725','email'=>'maria@example.test','pais'=>'BR','estado'=>'PR','cidade'=>'Curitiba','rua'=>'Rua Escola','numero'=>'10','cep'=>'80010000']);$person=sa('pessoas',['email'=>'fixture-educbank-scholarships-0@example.test','nome'=>'Aluno Teste','data_nascimento'=>'2015-01-01']);$student=sa('alunos',['codpessoa'=>$person,'ra'=>'000123']);$cat->link($student,['codpessoa_responsavel'=>$rf,'parentesco'=>'mae','responsavel_financeiro'=>1],sk());
$integration->save(['ativo'=>1,'ambiente'=>'sandbox','sandbox'=>['tenant'=>'school','token'=>'test-api-secret'],'producao'=>['tenant'=>'school-prod','token'=>'prod-api-secret'],'plano'=>'Gateway','item_nome'=>'mensalidade','multa'=>'2.00','juros_diarios'=>'0.03','periodos'=>[$period=>['ano'=>2028,'semestre'=>null]],'turmas'=>[$class=>'EF:6'],'versao'=>0]);update_option('ederp_pontualidade','50.00');
$m=$flow->batch(['codperiodo'=>$period,'idturma'=>$class,'alunos'=>[$student],'quantidade_parcelas'=>4,'primeiro_vencimento'=>'2028-01-10'],sk())['items'][0];$contract=(int)$m['idcontrato'];makeLegacyPricing($db,$contract);signS($contract);$integration->process(1,10);$jobs=schJobs();
sc(count($GLOBALS['sch_remote']['invoice'])===4&&!array_filter($jobs,fn($j)=>$j['status']!=='sincronizado'),'Integra quatro faturas antes de conceder bolsa');
$firstPost=array_values(array_filter($GLOBALS['sch_requests'],fn($r)=>$r[1]['method']==='POST'&&str_ends_with($r[0],'/invoice')))[0];sc(json_decode($firstPost[1]['body'],true)['items'][0]['ebpayPlan']==='Gateway','Criação usa o plano selecionado nas configurações');
sc(!array_filter($GLOBALS['sch_remote']['invoice'],fn($r)=>$r['ebpayPlan']!=='ZeroDefault'),'Servidor simulado devolve o plano confirmado ZeroDefault, como no diagnóstico');
$builder=new EducbankPayload($db);$settings=Settings::read(1);$context=$builder->context((int)$m['idmatricula'],$settings);$enrollmentId=array_values($GLOBALS['sch_remote']['enrollment'])[0]['id'];$payload=$builder->invoice($context,$db->get('lancamentos',(int)$jobs[1]['idlancamento']),$enrollmentId,$settings);
$oldUpdate=$payload;unset($oldUpdate['companyCnpj'],$oldUpdate['closeInvoice'],$oldUpdate['referenceDate']);$oldUpdate['reason']='Atualização pelo ERP Educacional';$failure='';try{(new EducacionalERP\Infrastructure\Educbank\Client($settings))->request('PUT','/invoice/'.$jobs[1]['idremoto'],$oldUpdate);}catch(RuleViolation $e){$failure=$e->getMessage();}sc(str_contains($failure,'HTTP 400')&&str_contains($failure,'Não é possível mudar o EbpayPlan da Fatura'),'Reproduz a recusa original quando PUT tenta usar o plano das configurações');
$db->update('educbank_fila',(int)$jobs[1]['idintegracao'],['hash_sincronizado'=>hash('sha256',wp_json_encode($payload))]);$before=count($GLOBALS['sch_requests']);$integration->retry((int)$jobs[1]['idintegracao']);$integration->process(1,10);sc(count($GLOBALS['sch_requests'])===$before&&$db->get('educbank_fila',(int)$jobs[1]['idintegracao'])['hash_sincronizado']===EducbankPayload::syncHash('fatura',$payload),'Hash anterior é promovido sem HTTP quando os dados não mudaram');
$config=Settings::publicData(1);$config['plano']='EducbankGateway';$before=count($GLOBALS['sch_requests']);$integration->save($config);$integration->process(1,10);sc(count($GLOBALS['sch_requests'])===$before,'Mudar configuração do plano não tenta trocar plano de faturas existentes');
ReturnSettings::write(1,'sandbox',['ativo'=>1,'tenant'=>'school']);$firstRemote=schPaid($GLOBALS['sch_remote']['invoice'][$jobs[0]['idremoto']],5000);$GLOBALS['sch_remote']['invoice'][$jobs[0]['idremoto']]=$firstRemote;$returns->consume($jobs[0],$firstRemote);$paidBefore=$db->get('lancamentos',(int)$jobs[0]['idlancamento']);$firstSnapshot=$GLOBALS['sch_remote']['invoice'][$jobs[0]['idremoto']];$fourthSnapshot=$GLOBALS['sch_remote']['invoice'][$jobs[3]['idremoto']];
$grant=$discounts->add($contract,['nome'=>'Bolsa após integração','descricao'=>'Bolsa acadêmica','valor'=>'100.00','parcela_inicio'=>1,'parcela_fim'=>3],sk());$queued=schJobs();sc($queued[1]['status']==='pendente'&&$queued[2]['status']==='pendente'&&$queued[0]['status']==='sincronizado'&&$queued[3]['status']==='sincronizado','Bolsa enfileira somente parcelas afetadas e preserva parcela paga e fora da faixa');
sc($GLOBALS['sch_remote']['invoice'][$jobs[1]['idremoto']]['items'][0]['fixedDiscountCents']===0,'Salvar bolsa não faz HTTP dentro da transação');$putBefore=count(schPuts());$integration->process(1,10);sc(count(schPuts())-$putBefore===2&&count($GLOBALS['sch_remote']['invoice'])===4,'Bolsa após integração atualiza duas faturas existentes, sem criar outras');
foreach([1,2] as $i){$r=$GLOBALS['sch_remote']['invoice'][$jobs[$i]['idremoto']];sc($r['items'][0]['fixedDiscountCents']===10000&&$r['items'][0]['valueCents']===100000&&$r['items'][0]['ebpayPlan']==='ZeroDefault'&&$r['ebpayPlan']==='ZeroDefault','Bolsa vira desconto fixo sem mudar original ou plano: parcela '.($i+1));}
sc($GLOBALS['sch_remote']['invoice'][$jobs[0]['idremoto']]===$firstSnapshot&&$GLOBALS['sch_remote']['invoice'][$jobs[3]['idremoto']]===$fourthSnapshot&&$db->get('lancamentos',(int)$jobs[0]['idlancamento'])===$paidBefore,'Parcela paga e fatura fora da faixa permanecem intactas');
sc(!array_filter(schJobs(),fn($j)=>$j['status']!=='sincronizado'),'Atualização da bolsa é confirmada na fila');$body=json_decode(end($GLOBALS['sch_requests'])[1]['body'],true);sc($body['earlyPaymentDiscounts']===[['days'=>0,'valueCents'=>5000]]&&!array_intersect(['companyCnpj','referenceDate','closeInvoice'],array_keys($body)),'Pontualidade permanece separada e PUT usa apenas o DTO de atualização');
$grant2=$discounts->add($contract,['nome'=>'Indicação','descricao'=>'Campanha de indicação','valor'=>'50.00','parcela_inicio'=>3,'parcela_fim'=>4],sk());$integration->process(1,10);sc($GLOBALS['sch_remote']['invoice'][$jobs[2]['idremoto']]['items'][0]['fixedDiscountCents']===15000&&$GLOBALS['sch_remote']['invoice'][$jobs[3]['idremoto']]['items'][0]['fixedDiscountCents']===5000,'Múltiplas bolsas somam apenas nas respectivas faixas');$multiple=json_decode(array_values(array_filter(schPuts(),fn($r)=>str_ends_with($r[0],'/'.$jobs[2]['idremoto'])))[count(array_filter(schPuts(),fn($r)=>str_ends_with($r[0],'/'.$jobs[2]['idremoto'])))-1][1]['body'],true);sc(str_contains($multiple['reason'],'BOLSA APÓS INTEGRAÇÃO')&&str_contains($multiple['reason'],'INDICAÇÃO')&&str_contains($multiple['reason'],'CAMPANHA DE INDICAÇÃO')&&!isset($multiple['customVariables']),'PUT envia nomes e descrições na justificativa sem campo extra não suportado');
$createWithDetails=$builder->invoice($builder->context((int)$m['idmatricula'],Settings::read(1)),$db->get('lancamentos',(int)$jobs[2]['idlancamento']),$enrollmentId,Settings::read(1));sc($createWithDetails['customVariables'][0]['name']==='ERP_DESCONTOS_INCONDICIONAIS'&&str_contains($createWithDetails['customVariables'][0]['value'],'R$ 100,00')&&str_contains($createWithDetails['customVariables'][0]['value'],'R$ 50,00')&&$createWithDetails['items'][0]['itemName']===Settings::read(1)['item_nome'],'Criação inclui detalhamento em variável extra e conserva identificador do produto');
$d=$db->get('contrato_descontos',(int)$grant['iddesconto']);$putBefore=count(schPuts());$discounts->edit((int)$grant['iddesconto'],['versao'=>$d['versao'],'descricao'=>'Atualização apenas de texto','aplicar_a_partir'=>3],sk());$integration->process(1,10);$textOnly=json_decode(end($GLOBALS['sch_requests'])[1]['body'],true);sc(count(schPuts())-$putBefore===1&&$textOnly['items'][0]['fixedDiscountCents']===15000&&str_contains($textOnly['reason'],'ATUALIZAÇÃO APENAS DE TEXTO'),'Editar apenas descrição sincroniza a parcela afetada mantendo o valor');

$d=$db->get('contrato_descontos',(int)$grant2['iddesconto']);$discounts->remove((int)$grant2['iddesconto'],['versao'=>$d['versao']],sk());$integration->process(1,10);sc($GLOBALS['sch_remote']['invoice'][$jobs[2]['idremoto']]['items'][0]['fixedDiscountCents']===10000&&$GLOBALS['sch_remote']['invoice'][$jobs[3]['idremoto']]['items'][0]['fixedDiscountCents']===0,'Excluir desconto sincroniza redução e zero explícito nas faturas futuras');
$d=$db->get('contrato_descontos',(int)$grant['iddesconto']);$discounts->remove((int)$grant['iddesconto'],['versao'=>$d['versao']],sk());$integration->process(1,10);sc($GLOBALS['sch_remote']['invoice'][$jobs[1]['idremoto']]['items'][0]['fixedDiscountCents']===0&&$GLOBALS['sch_remote']['invoice'][$jobs[2]['idremoto']]['items'][0]['fixedDiscountCents']===0,'Excluir a última bolsa restaura parcelas futuras sem desconto incondicional');
$before=count($GLOBALS['sch_requests']);$integration->retry((int)$jobs[1]['idintegracao']);$integration->process(1,10);sc(count($GLOBALS['sch_requests'])===$before,'Reprocessar atualização já confirmada não repete PUT');
$updated=EducbankPayload::invoiceUpdate($payload,$firstRemote);sc($updated['items'][0]['ebpayPlan']==='ZeroDefault'&&$payload['items'][0]['ebpayPlan']==='Gateway','Montagem do PUT preserva cópias e usa o plano real da fatura');
$without=$firstRemote;unset($without['ebpayPlan']);sc(EducbankPayload::invoiceUpdate($payload,$without)['items'][0]['ebpayPlan']==='ZeroDefault','Pode confirmar o plano exclusivamente pelo item');$without=$firstRemote;unset($without['items'][0]['ebpayPlan']);sc(EducbankPayload::invoiceUpdate($payload,$without)['items'][0]['ebpayPlan']==='ZeroDefault','Pode confirmar o plano exclusivamente pela fatura');
$bad=$firstRemote;unset($bad['ebpayPlan'],$bad['items'][0]['ebpayPlan']);sr(fn()=>EducbankPayload::invoiceUpdate($payload,$bad),'Plano ausente não usa configuração ou default inventado');$bad=$firstRemote;$bad['items'][0]['ebpayPlan']='Gateway';sr(fn()=>EducbankPayload::invoiceUpdate($payload,$bad),'Planos divergentes entre fatura e item exigem conferência');$bad=$firstRemote;$bad['ebpayPlan']='Desconhecido';sr(fn()=>EducbankPayload::invoiceUpdate($payload,$bad),'Plano desconhecido não é substituído silenciosamente');
$grant3=$discounts->add($contract,['nome'=>'Nova bolsa','valor'=>'10.00','parcela_inicio'=>2,'parcela_fim'=>2],sk());$without=$GLOBALS['sch_remote']['invoice'][$jobs[1]['idremoto']];unset($GLOBALS['sch_remote']['invoice'][$jobs[1]['idremoto']]['ebpayPlan'],$GLOBALS['sch_remote']['invoice'][$jobs[1]['idremoto']]['items'][0]['ebpayPlan']);$putBefore=count(schPuts());$integration->process(1,10);$failed=$db->get('educbank_fila',(int)$jobs[1]['idintegracao']);sc($failed['status']==='erro'&&str_contains($failed['erro'],'plano único')&&count(schPuts())===$putBefore,'Falta de confirmação do plano mantém fila com erro e não envia PUT');$GLOBALS['sch_remote']['invoice'][$jobs[1]['idremoto']]=$without;$integration->retry((int)$jobs[1]['idintegracao']);$integration->process(1,10);sc($db->get('educbank_fila',(int)$jobs[1]['idintegracao'])['status']==='sincronizado'&&$GLOBALS['sch_remote']['invoice'][$jobs[1]['idremoto']]['items'][0]['fixedDiscountCents']===1000,'Depois da conferência, reprocessamento retoma o desconto pendente');
$paidAfter=schPaid($GLOBALS['sch_remote']['invoice'][$jobs[1]['idremoto']],5000);$GLOBALS['sch_remote']['invoice'][$jobs[1]['idremoto']]=$paidAfter;$returns->consume($jobs[1],$paidAfter);$receipt=(new PaymentReceipt($db,new Access($db)))->details((int)$jobs[1]['idlancamento']);sc($receipt['valor_pago']==='940.00'&&$receipt['desconto_incondicional']==='10.00'&&$receipt['desconto_condicional']==='50.00','Retorno e recibo após bolsa usam valor pago, bolsa e pontualidade separados');
sc(count($GLOBALS['sch_remote']['invoice'])===4,'Nenhuma correção substituiu ou duplicou faturas');
// New catalogue grants use the base + punctuality policy, while the preceding assertions retain legacy coverage.
update_option('ederp_pontualidade','103.00');$db->update('planos_pagamento',$plan,['valor_anuidade'=>'5412.00']);$catalogB=new EducacionalERP\Application\ScholarshipCatalog($db);$catalogB->seed(1);$catalogRows=$catalogB->listing()['items'];$halfB=array_values(array_filter($catalogRows,fn($r)=>$r['codigo_padrao']==='cinquenta'))[0];$fullB=array_values(array_filter($catalogRows,fn($r)=>$r['codigo_padrao']==='integral'))[0];$extraB=$catalogB->save(['nome'=>'COMPLEMENTAR 10%','forma_calculo'=>'percentual','valor'=>'10.00'],sk());$tenB=$catalogB->get((int)$extraB['idbolsa']);$scholarshipsB=new EducacionalERP\Application\Scholarships($db);
$newPerson=sa('pessoas',['nome'=>'ALUNO NOVA BOLSA','data_nascimento'=>'2015-01-01','email'=>'nova-bolsa@example.test']);$newStudent=sa('alunos',['codpessoa'=>$newPerson,'ra'=>'NOVA-BOLSA']);$cat->link($newStudent,['codpessoa_responsavel'=>$rf,'parentesco'=>'mae','responsavel_financeiro'=>1],sk());$newM=$flow->batch(['codperiodo'=>$period,'idturma'=>$class,'alunos'=>[$newStudent],'quantidade_parcelas'=>4,'primeiro_vencimento'=>'2028-01-10'],sk())['items'][0];signS((int)$newM['idcontrato']);$integration->process(1,20);$newContract=(int)$newM['idcontrato'];$newJobs=array_values(array_filter(schJobs(),fn($j)=>(int)$j['idmatricula']===(int)$newM['idmatricula']));$remote=$GLOBALS['sch_remote']['invoice'][$newJobs[1]['idremoto']];sc($remote['items'][0]['valueCents']===135300&&$remote['earlyPaymentDiscounts']===[['days'=>0,'valueCents'=>10300]],'Nova cobrança Educbank recebe face 1353 já com pontualidade incluída');
$selectB=fn($row,$first,$last)=>['idbolsa'=>$row['idbolsa'],'bolsa_versao'=>$row['versao'],'parcela_inicio'=>$first,'parcela_fim'=>$last];$oldRequests=count($GLOBALS['sch_requests']);$putsB=count(schPuts());$halfGrantB=$scholarshipsB->add($newContract,$selectB($halfB,2,3),sk());sc(count($GLOBALS['sch_requests'])===$oldRequests,'Conceder bolsa de catálogo somente enfileira, sem transporte durante a transação');$integration->process(1,20);$remote=$GLOBALS['sch_remote']['invoice'][$newJobs[1]['idremoto']];sc($remote['items'][0]['valueCents']===135300&&$remote['items'][0]['fixedDiscountCents']===57350&&$remote['earlyPaymentDiscounts']===[['days'=>0,'valueCents'=>10300]]&&count(schPuts())-$putsB===2,'Bolsa de 50% atualiza duas faturas para 779,50, com 676,50 em dia');sc(count($GLOBALS['sch_remote']['invoice'])===8&&str_contains(json_decode(schPuts()[count(schPuts())-1][1]['body'],true)['reason'],'BOLSA 50%'),'Atualização mantém as faturas e detalha a bolsa concedida');
$scholarshipsB->add($newContract,$selectB($tenB,3,3),sk());$integration->process(1,20);$remote=$GLOBALS['sch_remote']['invoice'][$newJobs[2]['idremoto']];sc($remote['items'][0]['fixedDiscountCents']===70880&&$remote['earlyPaymentDiscounts'][0]['valueCents']===10300,'50% e 10% chegam ao Educbank como 708,80 incondicionais e 103 condicionais');
$paidSixty=schPaid($remote,10300);$GLOBALS['sch_remote']['invoice'][$newJobs[2]['idremoto']]=$paidSixty;$returns->consume($newJobs[2],$paidSixty);$receivedSixty=$db->get('lancamentos',(int)$newJobs[2]['idlancamento']);sc($receivedSixty['valor_baixa']==='541.20'&&$receivedSixty['desconto_incondicional']==='708.80'&&$receivedSixty['desconto_condicional_aplicado']==='103.00'&&$receivedSixty['saldo_aberto']==='0.00','Retorno Educbank de bolsa 60% registra 541,20 recebidos e 103 de pontualidade sem reaplicar a bolsa');
$scholarshipsB->add($newContract,$selectB($fullB,4,4),sk());$integration->process(1,20);$zero=$db->get('lancamentos',(int)$newJobs[3]['idlancamento']);sc($GLOBALS['sch_remote']['invoice'][$newJobs[3]['idremoto']]['state']==='Canceled'&&$zero['valor_liquido']==='0.00'&&!$db->row('SELECT idbaixa FROM '.$db->table('baixas').' WHERE idlancamento=%d',[(int)$zero['idlancamento']]),'Integral zera a parcela e cancela sua fatura externa, sem inventar pagamento');$cancels=array_filter($GLOBALS['sch_requests'],fn($r)=>str_ends_with($r[0],'/cancel'));sc(count($cancels)===1&&count($GLOBALS['sch_remote']['invoice'])===8,'Zeramento não duplica nem recria a cobrança Educbank');
$titleB=$db->get('lancamentos',(int)$newJobs[1]['idlancamento']);(new EducacionalERP\Application\FinanceService($db,$ops))->pay((int)$titleB['idlancamento'],['valor_pago'=>'100.00','forma_pagamento'=>'pix'],sk());$partialB=$db->get('lancamentos',(int)$titleB['idlancamento']);$keptB=$scholarshipsB->add($newContract,$selectB($tenB,2,2),sk());sc($keptB['parcelas_preservadas']===1&&$db->get('lancamentos',(int)$titleB['idlancamento'])===$partialB,'Benefício novo preserva a parcela integrada com pagamento parcial local');
$firstIdB=$newJobs[0]['idremoto'];$GLOBALS['sch_remote']['invoice'][$firstIdB]=schPaid($GLOBALS['sch_remote']['invoice'][$firstIdB],10300);$putsB=count(schPuts());$scholarshipsB->add($newContract,$selectB($fullB,1,1),sk());$integration->process(1,20);$blockedB=$db->get('educbank_fila',(int)$newJobs[0]['idintegracao']);sc($blockedB['status']==='erro'&&str_contains($blockedB['erro'],'paga')&&count(schPuts())===$putsB&&$GLOBALS['sch_remote']['invoice'][$firstIdB]['state']==='Paid','Cobrança já paga no Educbank bloqueia cancelamento e solicita conciliação');
$fixedCatalogB=$catalogB->save(['nome'=>'BOLSA FIXA 350','forma_calculo'=>'valor','valor'=>'350.00'],sk());$fixedDefinitionB=$catalogB->get((int)$fixedCatalogB['idbolsa']);$fixedPersonB=sa('pessoas',['nome'=>'ALUNO BOLSA FIXA','data_nascimento'=>'2015-01-01','email'=>'fixture-fixed-350@example.test']);$fixedStudentB=sa('alunos',['codpessoa'=>$fixedPersonB,'ra'=>'FIXA-350']);$cat->link($fixedStudentB,['codpessoa_responsavel'=>$rf,'parentesco'=>'mae','responsavel_financeiro'=>1],sk());$fixedMB=$flow->batch(['codperiodo'=>$period,'idturma'=>$class,'alunos'=>[$fixedStudentB],'quantidade_parcelas'=>4,'primeiro_vencimento'=>'2028-01-10','bolsas'=>[$selectB($fixedDefinitionB,1,4)]],sk())['items'][0];signS((int)$fixedMB['idcontrato']);$integration->process(1,20);$fixedJobsB=array_values(array_filter(schJobs(),fn($j)=>(int)$j['idmatricula']===(int)$fixedMB['idmatricula']));$fixedRemoteB=$GLOBALS['sch_remote']['invoice'][$fixedJobsB[0]['idremoto']];sc($fixedRemoteB['items'][0]['valueCents']===135300&&$fixedRemoteB['items'][0]['fixedDiscountCents']===35000&&$fixedRemoteB['earlyPaymentDiscounts']===[['days'=>0,'valueCents'=>10300]],'Educbank recebe parcela 1353 com bolsa fixa 350 e pontualidade 103 separadas');$fixedRemoteB=schPaid($fixedRemoteB,10300);$GLOBALS['sch_remote']['invoice'][$fixedJobsB[0]['idremoto']]=$fixedRemoteB;$returns->consume($fixedJobsB[0],$fixedRemoteB);$fixedPaidB=$db->get('lancamentos',(int)$fixedJobsB[0]['idlancamento']);sc($fixedPaidB['valor_liquido']==='1003.00'&&$fixedPaidB['valor_baixa']==='900.00'&&$fixedPaidB['desconto_condicional_aplicado']==='103.00'&&$fixedPaidB['saldo_aberto']==='0.00','Retorno Educbank confirma 900 recebidos na parcela de 1003 com bolsa fixa de 350');
function schNewStudent(string $ra): int
{
    global $cat, $rf;
    $person=sa('pessoas',['nome'=>'ALUNO '.$ra,'data_nascimento'=>'2015-01-01','email'=>strtolower($ra).'@example.test']);
    $student=sa('alunos',['codpessoa'=>$person,'ra'=>$ra]);
    $cat->link($student,['codpessoa_responsavel'=>$rf,'parentesco'=>'mae','responsavel_financeiro'=>1],sk());
    return $student;
}

function schEnrollmentJobs(int $enrollment): array
{
    global $db;
    return $db->rows('SELECT * FROM '.$db->table('educbank_fila').' WHERE idmatricula=%d ORDER BY idintegracao',[$enrollment]);
}

$personalStudent=schNewStudent('INTEGRAL-ALUNO');
$personalScholarships=new EducacionalERP\Application\StudentScholarships($db);
$personalScholarships->save($personalStudent,null,['titulo'=>'Bolsa 60%','descricao'=>'Bolsa teste','percentual'=>'60.00','ativo'=>true],sk());
$remainingGrant=(int)$personalScholarships->save($personalStudent,null,['titulo'=>'Bolsa 40%','descricao'=>'Bolsa teste','percentual'=>'40.00','ativo'=>true],sk())['idbolsa_aluno'];
$personalEnrollment=$flow->batch(['codperiodo'=>$period,'idturma'=>$class,'alunos'=>[$personalStudent],'quantidade_parcelas'=>2,'primeiro_vencimento'=>'2028-01-10'],sk())['items'][0];
$personalEnrollmentId=(int)$personalEnrollment['idmatricula'];
$integration->process(1,20);
$before=count($GLOBALS['sch_requests']);
signS((int)$personalEnrollment['idcontrato']);
$personalJobs=schEnrollmentJobs($personalEnrollmentId);
sc(count($personalJobs)===3&&!array_filter($personalJobs,fn($job)=>$job['status']!=='ignorado'||!str_contains($job['erro'],'Bolsa integral')),'Bolsas do aluno que somam 100% excluem matrícula e faturas do envio após a assinatura');
foreach($personalJobs as $job)$integration->retry((int)$job['idintegracao']);
$integration->process(1,20);
sc(count($GLOBALS['sch_requests'])===$before,'Reprocessamento de matrícula e faturas integrais não chama o Educbank');

$personalScholarships->save($personalStudent,$remainingGrant,[
    'titulo'=>'Bolsa 30%','descricao'=>'Bolsa teste','percentual'=>'30.00','ativo'=>true,
    'versao'=>$db->get('aluno_bolsas',$remainingGrant)['versao'],
],sk());
$integration->process(1,20);
$integration->process(1,20);
sc(!array_filter(schEnrollmentJobs($personalEnrollmentId),fn($job)=>$job['status']!=='sincronizado'||!$job['idremoto']),'Bolsa reduzida para 90% libera novamente a matrícula e as faturas');

$deferredStudent=schNewStudent('INTEGRAL-REMATRICULA');
$deferred=$db->atomic(function()use($academic,$deferredStudent,$period,$class,$selectB,$fullB):array{
    $placement=$academic->placeInside($deferredStudent,$period,$class,sk());
    return $placement+$academic->createContractInside((int)$placement['idmatricula'],[
        'quantidade_parcelas'=>2,'primeiro_vencimento'=>'2028-01-10','bolsas'=>[$selectB($fullB,1,2)],
    ],sk(),true);
});
$before=count($GLOBALS['sch_requests']);
signS((int)$deferred['idcontrato']);
$integration->process(1,20);
$integration->process(1,20);
$deferredJobs=schEnrollmentJobs((int)$deferred['idmatricula']);
$deferredInvoices=array_filter($deferredJobs,fn($job)=>$job['tipo']==='fatura');
sc(count($deferredInvoices)===2&&(int)$db->get('contratos',(int)$deferred['idcontrato'])['parcelas_geradas']===1
    &&!array_filter($deferredInvoices,fn($job)=>$db->get('lancamentos',(int)$job['idlancamento'])['valor_liquido']!=='0.00'),'Rematrícula com bolsa integral no contrato gera parcelas locais zeradas');
sc(count($deferredJobs)===3&&!array_filter($deferredJobs,fn($job)=>$job['status']!=='ignorado')
    &&count($GLOBALS['sch_requests'])===$before,'Contrato integral de rematrícula fica fora do Educbank');

echo 'EDUCBANK_SCHOLARSHIPS_OK: '.$checks." verificações\n";
