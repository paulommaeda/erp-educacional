<?php
declare(strict_types=1);

require __DIR__.'/sqlite-bootstrap.php';
require dirname(__DIR__).'/autoload.php';
require __DIR__.'/fixtures/scholarships.php';

use EducacionalERP\Application\{Coligadas,ContractAddenda,ContractDiscounts,Contracts,ContractSignatures,Operations,StudentMeetings};
use EducacionalERP\Domain\RuleViolation;
use EducacionalERP\Infrastructure\Database\{Database,Installer};
use EducacionalERP\Infrastructure\Educbank\Settings as Encryption;
use EducacionalERP\Infrastructure\WordPress\{Access,MenuPolicy,SchoolIdentity};

function checkFeature(bool $ok,string $description):void
{
    if(!$ok)throw new RuntimeException($description);
    echo "PASS: $description\n";
}
function deniedFeature(callable $action,string $description):void
{
    try{$action();}catch(RuleViolation){checkFeature(true,$description);return;}
    throw new RuntimeException($description);
}
function featureKey():string {return bin2hex(random_bytes(16));}
function get_attached_file(int $id):string {return dirname(__DIR__).'/assets/brand/journey.png';}
function home_url(string $path='/'):string {return 'https://erp.example.test'.$path;}
function wp_salt($scheme):string {return 'fixture-'.$scheme;}
function wp_remote_retrieve_response_code($value):int {return $value['code'];}
function wp_remote_retrieve_body($value):string {return $value['body'];}
function wp_safe_remote_request(string $url,array $options):array
{
    global $remote,$posts,$signedBytes;
    $path=parse_url($url,PHP_URL_PATH);
    if(str_ends_with($path,'/document/signed'))return ['code'=>200,'body'=>$signedBytes];
    if(str_ends_with($path,'/cancel')){
        $uuid=basename(dirname($path));
        foreach($remote as &$row)if($row['uuid']===$uuid){$row['status']='cancelled';return ['code'=>200,'body'=>wp_json_encode($row)];}
    }
    if($options['method']==='POST'){
        $data=json_decode($options['body'],true,512,JSON_THROW_ON_ERROR);$posts[]=$data;
        $reference=$data['external_ref'];
        $uuid=sprintf('00000000-0000-0000-0000-%012d',count($posts));
        $remote[$reference]=['uuid'=>$uuid,'status'=>$data['mode']==='draft'?'draft':'sent','external_ref'=>$reference,'issued_sha256'=>$data['document']['sha256'],
            'source'=>'erp_pdf','is_signed'=>false,'signed_at'=>null,'pdf_sha256'=>null];
        return ['code'=>201,'body'=>wp_json_encode($remote[$reference])];
    }
    parse_str((string)parse_url($url,PHP_URL_QUERY),$query);
    $matched=$remote[$query['external_ref']??'']??null;
    if(!$matched)foreach($remote as $row)if($row['uuid']===basename($path)){$matched=$row;break;}
    return $matched?['code'=>200,'body'=>wp_json_encode($matched)]:['code'=>404,'body'=>'{}'];
}

Access::install();
update_option('ederp_schema_version',Installer::VERSION);
update_option('ederp_pontualidade','103.00');
update_option(SchoolIdentity::option(),['nome'=>'Colégio Teste','logo_id'=>0]);
update_option('ederp_assinatura',['base'=>'https://signing.example.test/wp-json/edu-sign/v1','usuario'=>'teste','senha'=>Encryption::encrypt('senha-ficticia')]);
$GLOBALS['ederp_fixture_time']=strtotime('2027-01-10 UTC');
$remote=$posts=[];$signedBytes="%PDF-1.7\nPDF de teste assinado";
$db=new Database($wpdb);$fixture=seedScholarships($db);$ops=new Operations($db);
$created=createScholarshipContract($db,$fixture,'000009',[scholarshipSelection($fixture['half'],1,1)]);
$contract=(int)$created['idcontrato'];$student=(int)$created['idaluno'];
$addenda=new ContractAddenda($db);$signatures=new ContractSignatures($db);$contracts=new Contracts($db,$ops);
$discounts=new ContractDiscounts($db,$ops);
$discounts->add($contract,['nome'=>'DESCONTO TESTE','valor'=>'50.00','parcela_inicio'=>2,'parcela_fim'=>2,'tipo'=>'comum','habilitado'=>1],featureKey());
$model=$addenda->saveModel(null,['nome'=>'Aditivo de bolsas','texto'=>ContractAddenda::DEFAULT_TEXT,'ativo'=>1],featureKey());
$input=['idmodelo_aditivo'=>$model['idmodelo_aditivo'],'modelo_versao'=>$model['versao']];
$key=featureKey();$row=$addenda->save($contract,null,$input,$key);$id=(int)$row['idaditivo'];
checkFeature($addenda->save($contract,null,$input,$key)===$row,'mesma operação de criação devolve o mesmo aditivo');
$text=$row['termo_snapshot'];
checkFeature(str_contains($text,'R$ 16.236,00')&&str_contains($text,'R$ 1.353,00')&&str_contains($text,'DESCONTO TESTE')
    &&str_contains($text,$fixture['half']['nome'])&&!str_contains($text,'[aditivo_'),'modelo preenche originais, descontos e bolsas');
$contractDetail=$contracts->detail($contract);
$money='R$ '.number_format((float)$contractDetail['valor_liquido_total'],2,',','.');
checkFeature(str_contains($text,'Valor líquido sem pontualidade: '.$money),'líquido do termo não abate o desconto condicional de pontualidade');
$discounts->add($contract,['nome'=>'AJUSTE','valor'=>'15.00','parcela_inicio'=>3,'parcela_fim'=>3,'tipo'=>'comum','habilitado'=>1],featureKey());
deniedFeature(fn()=>$signatures->send($contract,['versao'=>$row['versao']],featureKey(),$id),'valores atualizados exigem nova conferência antes de enviar o aditivo');
$row=$addenda->save($contract,$id,$input+['versao'=>$row['versao']],featureKey());
$sent=$signatures->send($contract,['versao'=>$row['versao']],featureKey(),$id)['items'][0];
checkFeature($sent['situacao']==='sent'&&count($posts)===1&&str_contains($posts[0]['external_ref'],'/aditivo-'.$id.'/')
    &&str_starts_with($posts[0]['document']['title'],'Termo aditivo ')&&str_starts_with(base64_decode($posts[0]['document']['pdf_base64']),'%PDF-'),'assinatura recebe um PDF próprio e uma referência exclusiva');
checkFeature($signatures->listing($contract)['items']===[]&&$contracts->listing(['assinatura'=>'nao_enviado'])['total']===1,'envio do aditivo não marca envio do contrato principal');
deniedFeature(fn()=>$signatures->action($contract,(int)$sent['idenvio'],'consultar'),'rota da assinatura principal não abre o envio do aditivo');
deniedFeature(fn()=>$addenda->save($contract,$id,$input+['versao'=>$row['versao']],featureKey()),'texto fica bloqueado enquanto há uma solicitação aberta');

$ref=$sent['referencia'];$signed=array_replace($remote[$ref],['status'=>'signed','is_signed'=>true,
    'signed_at'=>'2027-01-25 14:00:00','pdf_sha256'=>hash('sha256',$signedBytes)]);
$remote[$ref]=$signed;
$event=$signed+['event'=>'contract.signed','event_id'=>$signed['uuid'].':signed'];
$attempt=$db->get('assinatura_envios',(int)$sent['idenvio']);
$parentBefore=$contracts->detail($contract);
$signatures->receive($attempt,$event);$signatures->receive($attempt,$event);
$saved=$addenda->detail($contract,$id);
checkFeature($saved['assinado_em']==='2027-01-25 14:00:00'&&$saved['assinatura_texto_hash']===hash('sha256',$saved['termo_snapshot'])
    &&$contracts->detail($contract)===$parentBefore,'retorno é idempotente e assina somente o aditivo');
checkFeature($signatures->pdf($contract,(int)$sent['idenvio'],$id)['conteudo']===base64_encode($signedBytes),'baixa PDF assinado pela revisão e confere hash');
deniedFeature(fn()=>$db->update('contrato_aditivos',$id,['termo_snapshot'=>'troca']),'persistência protege cópia assinada');
$main=$signatures->send($contract,['versao'=>$parentBefore['versao']],featureKey());
checkFeature(count($main['items'])===1&&(int)$main['items'][0]['revisao']>(int)$sent['revisao'],'cada documento tem seu histórico de envio');
$company=$db->insert('coligadas',['nome'=>'Outra escola','razao_social'=>'Outra escola']);
deniedFeature(fn()=>Coligadas::within($company,fn()=>$addenda->detail($contract,$id)),'aditivo é restrito à coligada');

$meeting=new StudentMeetings($db);
$coordinator=wp_insert_user(['user_login'=>'coordenacao1','role'=>'erp_coordenacao']);
$counselor=wp_insert_user(['user_login'=>'orientacao1','role'=>'erp_orientacao']);
$guardian=wp_insert_user(['user_login'=>'familia1','role'=>'erp_responsavel_academico']);
wp_set_current_user($coordinator);
checkFeature(MenuPolicy::can('atendimentos')&&!MenuPolicy::can('alunos')&&$meeting->students('000009',1)['items'][0]['ra']==='000009','coordenação busca a ficha restrita sem acesso ao cadastro geral');
$meetingInput=['data_atendimento'=>'2027-02-03','texto'=>'<p><strong>Pauta</strong> com família.</p><script>ocultar</script>'];
$meetingKey=featureKey();
$note=(int)$meeting->save($student,null,$meetingInput,$meetingKey)['idatendimento'];
$entry=$meeting->detail($student,$note);
checkFeature($entry['titulo']==='000009-ALUNO 000009-030227-BOLSA-2027-TURMA BOLSAS'
    &&$entry['texto']==='<p><strong>Pauta</strong> com família.</p>','gera título com data, identificação, período e turma e preserva formatação segura');
checkFeature($meeting->save($student,null,$meetingInput,$meetingKey)['idatendimento']===$note
    &&count($meeting->listing($student,1)['items'])===1,'repetir o salvamento não duplica atendimento');
wp_set_current_user($counselor);
$meeting->save($student,$note,['data_atendimento'=>'2027-02-05','texto'=>'<p>Transcrição</p>','versao'=>$entry['versao']],featureKey());
checkFeature(str_contains($meeting->detail($student,$note)['titulo'],'050227'),'orientação edita a data e atualiza o título');
deniedFeature(fn()=>$meeting->save($student,$note,['data_atendimento'=>'2027-02-02','texto'=>'Versão antiga','versao'=>$entry['versao']],featureKey()),'versão antiga não sobrescreve o registro');
deniedFeature(fn()=>Coligadas::within($company,fn()=>$meeting->detail($student,$note)),'atendimento não atravessa coligadas');
wp_set_current_user($guardian);
checkFeature(!MenuPolicy::route('/atendimentos/alunos/1','GET'),'rota de atendimentos é vedada à família');
deniedFeature(fn()=>$meeting->detail($student,$note),'responsável não lê documentos de atendimento');
wp_set_current_user($coordinator);
$oldDate='2026-12-10';
$prior=(int)$meeting->save($student,null,['data_atendimento'=>$oldDate,'texto'=>'<p>Registro reservado</p>'],featureKey())['idatendimento'];
checkFeature(str_contains($meeting->detail($student,$prior)['titulo'],'101226-BOLSA-2027-TURMA BOLSAS'),'matrícula atual informa turma mesmo antes do início do período letivo');
$db->update('aluno_atendimentos',$prior,['turma_snapshot'=>'SEM TURMA','titulo'=>'000009-SEM TURMA']);
$repaired=$meeting->detail($student,$prior);
$listings=$meeting->listing($student,1)['items'];
checkFeature($repaired['turma_snapshot']==='TURMA BOLSAS'&&$listings[1]['titulo']===$repaired['titulo']
    &&!array_key_exists('texto',$listings[1]),'registros antigos ganham turma e a listagem omite o texto');
deniedFeature(fn()=>$meeting->delete($student,$prior,['versao'=>$repaired['versao']],featureKey()),'coordenação acessa mas exclusão vem desmarcada');

wp_set_current_user(1);
MenuPolicy::save(['role'=>'erp_coordenacao','menus'=>['chat'],'acessar_atendimentos'=>true,'excluir_atendimentos'=>true]);
wp_set_current_user($coordinator);
checkFeature(MenuPolicy::route('/atendimentos/alunos/1/1/excluir','POST'),'exclusão habilitada no perfil libera rota e ação');
deniedFeature(fn()=>$meeting->delete($student,$prior,['versao'=>1],featureKey()),'exclusão protege versão alterada');
$deletionKey=featureKey();
$deletion=['versao'=>$repaired['versao']];
checkFeature($meeting->delete($student,$prior,$deletion,$deletionKey)['excluido']
    &&$meeting->delete($student,$prior,$deletion,$deletionKey)['excluido']
    &&count($meeting->listing($student,1)['items'])===1,'exclusão remove apenas o atendimento selecionado e a repetição é idempotente');
wp_set_current_user(1);
MenuPolicy::save(['role'=>'erp_coordenacao','menus'=>['chat'],'acessar_atendimentos'=>false,'excluir_atendimentos'=>true]);
wp_set_current_user($coordinator);
checkFeature(!MenuPolicy::can('atendimentos')&&!StudentMeetings::canDelete(),'revogação da área também desativa exclusão');
wp_set_current_user(1);
$internRole=MenuPolicy::create(['nome'=>'Estágio de teste']);
MenuPolicy::save(['role'=>$internRole['slug'],'menus'=>[],'acessar_atendimentos'=>true]);
$intern=wp_insert_user(['user_login'=>'estagio1','display_name'=>'Estagiário Teste','role'=>$internRole['slug']]);
wp_insert_user(['ID'=>$counselor,'user_login'=>'orientacao1','display_name'=>'Orientadora Teste']);
update_option(SchoolIdentity::option(),['nome'=>'Colégio Teste','logo_id'=>77,'rua'=>'Rua de Teste','numero'=>'25','email'=>'secretaria@example.test']);
wp_set_current_user($intern);
$staff=$meeting->professionals();
checkFeature(count($staff['items'])===2&&in_array($counselor,array_column($staff['items'],'id'),true)
    &&!in_array($intern,array_column($staff['items'],'id'),true),'seletor só oferece coordenação e orientação');
$input=['data_atendimento'=>'2027-02-10','texto'=>'<h2>Pauta de acompanhamento</h2><p>Texto do atendimento.</p>'];
deniedFeature(fn()=>$meeting->save($student,null,$input+['realizado_por_wp_user_id'=>$intern],featureKey()),'quem digita não pode se atribuir se não estiver na equipe elegível');
$delegated=(int)$meeting->save($student,null,$input+['realizado_por_wp_user_id'=>$counselor],featureKey())['idatendimento'];
$delegatedRecord=$meeting->detail($student,$delegated);
checkFeature((int)$delegatedRecord['autor_wp_user_id']===$intern&&(int)$delegatedRecord['realizado_por_wp_user_id']===$counselor
    &&$delegatedRecord['realizado_por_nome']==='Orientadora Teste','registra quem digitou e quem realizou separadamente');
wp_insert_user(['ID'=>$counselor,'user_login'=>'orientacao1','display_name'=>'Outro Nome']);
checkFeature($meeting->detail($student,$delegated)['realizado_por_nome']==='Orientadora Teste','nome do profissional permanece como registrado');
$pdf=$meeting->pdf($student,$delegated);
$bytes=base64_decode($pdf['conteudo'],true);
checkFeature($pdf['mime']==='application/pdf'&&$pdf['nome']===$delegatedRecord['titulo'].'.pdf'
    &&str_starts_with($bytes,'%PDF-'),'download retorna PDF nomeado pelo atendimento');
if(isset($argv[1]))file_put_contents($argv[1],$bytes);
wp_set_current_user($guardian);
deniedFeature(fn()=>$meeting->pdf($student,$delegated),'download respeita o mesmo acesso da ficha do atendimento');
echo "CONTRACT_ADDENDA_MEETINGS_OK\n";
