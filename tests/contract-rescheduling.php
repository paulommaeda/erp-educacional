<?php
declare(strict_types=1);

use EducacionalERP\Application\{AcademicService,ContractDiscounts,ContractPrint,ContractRescheduling,ContractSignatures,Contracts,FinanceService,Operations};
use EducacionalERP\Domain\{ContractText,RuleViolation};
use EducacionalERP\Infrastructure\Database\{Database,Installer};
use EducacionalERP\Infrastructure\WordPress\{Access,SchoolIdentity};

if($bootstrap=getenv('EDERP_TEST_BOOTSTRAP')){
    require $bootstrap;
    if(!defined('EDERP_TEST_DATABASE')||!EDERP_TEST_DATABASE)throw new RuntimeException('Exige WordPress de teste.');
}else require __DIR__.'/sqlite-bootstrap.php';
require_once dirname(__DIR__).'/autoload.php';
require __DIR__.'/fixtures/scholarships.php';

function checkSchedule(bool $ok,string $label):void
{
    if(!$ok)throw new RuntimeException($label);
    echo "PASS: $label\n";
}
function rejectSchedule(callable $work,string $message):void
{
    try{$work();}catch(RuleViolation $e){checkSchedule(str_contains($e->getMessage(),$message),$e->getMessage());return;}
    throw new RuntimeException('A operação deveria ser recusada.');
}
function scheduleKey():string {return bin2hex(random_bytes(16));}

$db=new Database($wpdb);
if($bootstrap)(new Installer($db))->install();
else update_option('ederp_schema_version',Installer::VERSION);
Access::install();
update_option('ederp_pontualidade','103.00');
update_option(SchoolIdentity::option(),['nome'=>'Colégio de testes']);
$fixture=seedScholarships($db);$ops=new Operations($db);
$service=new ContractRescheduling($db,$ops);
$contracts=new Contracts($db,$ops);
$finance=new FinanceService($db,$ops);
$titles=$db->table('lancamentos');$parts=$db->table('parcelas');
$charges=fn(int $id)=>$db->rows("SELECT l.*,p.numero,p.competencia FROM $titles l JOIN $parts p ON p.idparcela=l.idparcela WHERE p.idcontrato=%d ORDER BY p.numero",[$id]);
$year=(int)substr(\EducacionalERP\Domain\Input::today(),0,4)+1;
$form=['quantidade_parcelas'=>11,'primeiro_vencimento'=>$year.'-02-10'];
$plan=fn(array $quote)=>$form+['previa'=>$quote['previa'],'motivo'=>'Ajuste do calendário escolar','confirmado'=>true];

$old=(int)createScholarshipContract($db,$fixture,'CALENDARIO',[scholarshipSelection($fixture['half'],1,1)])['idcontrato'];
(new ContractDiscounts($db,$ops))->add($old,['nome'=>'Desconto acordado','valor'=>'55.00','parcela_inicio'=>2,'parcela_fim'=>2],scheduleKey());
$quote=$service->preview($old,$form);
checkSchedule(count($quote['parcelas'])===11&&$quote['parcelas'][0]['vencimento']===$year.'-02-10'
    &&$quote['parcelas'][10]['vencimento']===$year.'-12-10'
    &&\EducacionalERP\Domain\Money::cents($quote['descontos'])===array_sum(array_map([\EducacionalERP\Domain\Money::class,'cents'],array_column($charges($old),'desconto_incondicional')))
    &&\EducacionalERP\Domain\Money::cents($quote['descontos'])>5500,'Prévia de fevereiro a dezembro mantém o total de descontos');
checkSchedule($quote['valor_novo']===$quote['valor_anterior']&&count($charges($old))===12,'Prévia não altera as parcelas nem a anuidade');
$alternate=$db->insert('planos_pagamento',['codperiodo'=>$fixture['period'],'codigo'=>'TESTE-11','nome'=>'Plano de teste','valor_anuidade'=>'15500.00']);
$otherPlan=$service->preview($old,array_replace($form,['idplano'=>$alternate,'primeiro_vencimento'=>$year.'-01-31']));
checkSchedule($otherPlan['valor_novo']!==$quote['valor_novo']&&$otherPlan['descontos']===$quote['descontos']
    &&substr($otherPlan['parcelas'][1]['vencimento'],0,7)===$year.'-02'&&$otherPlan['parcelas'][2]['vencimento']===$year.'-03-31',
    'Plano selecionado mantém o desconto acordado e usa o último dia nos meses mais curtos');
rejectSchedule(fn()=>$service->create($old,array_replace($plan($quote),['primeiro_vencimento'=>$year.'-02-15']),scheduleKey()),'Confira uma nova prévia');
$key=scheduleKey();$change=$service->create($old,$plan($quote),$key);$new=(int)$change['idcontrato'];
checkSchedule($service->create($old,$plan($quote),$key)===$change&&$db->get('contratos',$old)['status']==='cancelado','Confirmação idempotente arquiva a cobrança anterior');
checkSchedule(array_unique(array_column($charges($old),'status'))===['cancelado']&&count($charges($new))===11
    &&array_column($charges($new),'valor_liquido')===array_column($quote['parcelas'],'valor'),'Lançamentos substituídos conservam o histórico e refletem exatamente a prévia');
checkSchedule($charges($new)[0]['competencia']===$year.'-02-01'&&$db->get('contratos',$new)['idmatricula']===$db->get('contratos',$old)['idmatricula'],'Competência e vencimento novos na mesma matrícula');

function signedProposal(Database $db,ContractRescheduling $service,Contracts $contracts,array $fixture,array $form,string $ra):array
{
    $id=(int)createScholarshipContract($db,$fixture,$ra)['idcontrato'];
    $contracts->sign($id,['versao'=>$db->get('contratos',$id)['versao'],'confirmado'=>true],scheduleKey());
    $proposal=$service->create($id,$form+['previa'=>$service->preview($id,$form)['previa'],'motivo'=>'Calendário assinado','confirmado'=>true],scheduleKey());
    return [$id,(int)$proposal['idcontrato']];
}
function observeSignature(Database $db,int $id):void
{
    $signatures=new ContractSignatures($db);
    $contract=$db->get('contratos',$id);
    $hash=hash('sha256','PDF original '.$id);
    $fingerprint=new ReflectionMethod($signatures,'fingerprint');
    $reference='fixture/replanejamento/'.$id;
    $uuid=sprintf('00000000-0000-0000-0000-%012d',$id);
    $attempt=$db->insert('assinatura_envios',['idcontrato'=>$id,'revisao'=>1,'referencia'=>$reference,'api_base'=>'https://signature.example.test',
        'uuid'=>$uuid,'situacao'=>'sent','responsavel_nome'=>'RESPONSÁVEL','original_hash'=>$hash,'revisao_hash'=>$fingerprint->invoke($signatures,$contract),
        'consultar_apos'=>gmdate('Y-m-d H:i:s')]);
    $message=['status'=>'signed','uuid'=>$uuid,'external_ref'=>$reference,'issued_sha256'=>$hash,'is_signed'=>true,
        'event'=>'contract.signed','event_id'=>$uuid.':signed','signed_at'=>'2026-12-17 12:00:00','pdf_sha256'=>hash('sha256','PDF assinado '.$id)];
    $signatures->receive($db->get('assinatura_envios',$attempt),$message);
    $signatures->receive($db->get('assinatura_envios',$attempt),$message);
}

[$signed,$proposal]=signedProposal($db,$service,$contracts,$fixture,$form,'CALENDARIO-ASSINADO');
$before=$db->get('contratos',$signed);$frozen=array_flip(ContractText::FROZEN);
checkSchedule($db->get('contratos',$proposal)['status']===ContractRescheduling::PENDING&&$charges($proposal)===[]&&$charges($signed)[0]['status']==='aberto','Proposta assinável mantém a cobrança anterior até a confirmação');
rejectSchedule(fn()=>$service->options($signed),'Já existe uma proposta');
$service->validateForSend($db->get('contratos',$proposal));
$pdf=(new ContractPrint($db,$contracts))->download($proposal);
checkSchedule($pdf['mime']==='application/pdf'&&str_starts_with(base64_decode($pdf['conteudo'],true),'%PDF-'),
    'A proposta para assinatura pode ser emitida como PDF do ERP');
observeSignature($db,$proposal);
$after=$db->get('contratos',$signed);
checkSchedule($after['status']==='cancelado'&&array_intersect_key($after,$frozen)===array_intersect_key($before,$frozen),'Assinatura substitui as parcelas sem modificar o documento original');
checkSchedule(count($charges($proposal))===11&&ContractText::signed($db->get('contratos',$proposal)),'Evento repetido gera apenas um conjunto de 11 cobranças');

[$payable,$blocked]=signedProposal($db,$service,$contracts,$fixture,$form,'CALENDARIO-PAGO');
$title=$charges($payable)[0];
$finance->pay((int)$title['idlancamento'],['valor_pago'=>'30.00','forma_pagamento'=>'pix'],scheduleKey());
observeSignature($db,$blocked);
$problem=$db->get('contratos',$blocked);
checkSchedule(ContractText::signed($problem)&&$problem['status']===ContractRescheduling::PENDING&&$problem['replanejamento_erro']
    &&$charges($blocked)===[]&&$charges($payable)[0]['status']==='parcial','Pagamento durante a assinatura impede a troca e preserva as baixas');
$service->discard($blocked,['versao'=>$problem['versao'],'motivo'=>'Pagamento recebido'],scheduleKey());
rejectSchedule(fn()=>$service->options($payable),'sem baixas');

[$fresh,$discarded]=signedProposal($db,$service,$contracts,$fixture,$form,'CALENDARIO-ENCERRAR');
$service->discard($discarded,['versao'=>$db->get('contratos',$discarded)['versao'],'motivo'=>'Mudança de solicitação'],scheduleKey());
checkSchedule($db->get('contratos',$fresh)['status']==='ativo'&&$db->get('contratos',$discarded)['status']==='cancelado'
   &&count($charges($fresh))===12&&$charges($discarded)===[],'Encerrar proposta mantém o contrato de origem vigente');

$pending=(int)createScholarshipContract($db,$fixture,'CALENDARIO-PENDENTE',[],true)['idcontrato'];
$result=$service->create($pending,$plan($service->preview($pending,$form)),scheduleKey());
checkSchedule($charges($result['idcontrato'])===[],'Replanejamento de contrato ainda sem lançamentos mantém a geração pendente');
(new AcademicService($db,$ops))->generateInstallments($result['idcontrato'],scheduleKey());
checkSchedule(count($charges($result['idcontrato']))===11,'Geração posterior usa o calendário novo');
echo "CONTRACT_RESCHEDULING_OK\n";
