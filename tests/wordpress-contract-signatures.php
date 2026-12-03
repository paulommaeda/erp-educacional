<?php
/** End-to-end REST test with the released signing plugin. Only synthetic identities and local transports. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
register_shutdown_function(static function(){
    $error=error_get_last();
    if($error&&in_array($error['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR],true))fwrite(STDERR,$error['message'].PHP_EOL);
});
$bootstrap=getenv('EDERP_TEST_BOOTSTRAP');$sigPluginFile=getenv('EDERP_TEST_SIGN_PLUGIN');
if(!$bootstrap||!is_file($bootstrap)||!$sigPluginFile||!is_file($sigPluginFile))exit(2);
$_SERVER['HTTPS']='on';$_SERVER['HTTP_HOST']='erp-test.local';$_SERVER['REQUEST_URI']='/';$_SERVER['REMOTE_ADDR']='127.0.0.1';
if(!defined('REST_REQUEST'))define('REST_REQUEST',true);
require $bootstrap;
if(!defined('EDERP_TEST_DATABASE')||EDERP_TEST_DATABASE!==true)throw new RuntimeException('Use exclusivamente um banco WordPress de testes.');
require_once dirname(__DIR__).'/autoload.php';require __DIR__.'/wordpress-migration-fixtures.php';require __DIR__.'/fixtures/scholarships.php';
require_once ABSPATH.'wp-admin/includes/user.php';
if(!defined('EDERP_FILE'))define('EDERP_FILE',dirname(__DIR__).'/erp-educacional.php');
require $sigPluginFile;
use EducacionalERP\Application\{AcademicService,CatalogService,Coligadas,ContractSignatures,ExportService,FinanceService,Operations,RenewalService,StudentScholarships,StudentWorkflow};
use EducacionalERP\Infrastructure\Database\{Database,Installer};
use EducacionalERP\Infrastructure\Signature\Notifications;
use EducacionalERP\Infrastructure\WordPress\{Access,SchemaMigration,SchoolIdentity};
use EducacionalERP\Presentation\Rest\Controller;

function sigCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);$checks++;echo "PASS: $label\n";}
function sigReq(string $path,string $method='GET',?array $data=null,array $headers=[],?string $raw=null):WP_REST_Response{
    $uri=explode('?',$path,2);$req=new WP_REST_Request($method,'/'.$uri[0]);
    if(isset($uri[1])){parse_str($uri[1],$q);$req->set_query_params($q);}
    $req->set_header('Content-Type','application/json');$req->set_header('Idempotency-Key',bin2hex(random_bytes(16)));
    foreach($headers as $k=>$v)$req->set_header($k,$v);
    if($data!==null||$raw!==null)$req->set_body($raw??wp_json_encode($data));
    return rest_do_request($req);
}
function sigPass(WP_REST_Response $r,string $label,int $code=200){
    if($r->get_status()!==$code)throw new RuntimeException($label.' (HTTP '.$r->get_status().') '.($r->get_data()['message']??''));
    sigCheck(true,$label);return $r->get_data();
}

$checks=0;$admin=get_users(['role'=>'administrator','number'=>1])[0];wp_set_current_user($admin->ID);Access::install();
$prefix=$wpdb->prefix;$saved=[];$actor=0;$tag=bin2hex(random_bytes(4));
foreach(['ederp_schema_version','ederp_schema_error','ederp_schema_integrity','ederp_schema_attempt_release','ederp_assinatura','ederp_pontualidade',SchoolIdentity::option(),'edu_sign_schema','edu_sign_settings'] as $k)$saved[$k]=get_option($k,null);
$key=static fn()=>bin2hex(random_bytes(16));$secret=$key().$key();$base='https://signing.example.test/wp-json/edu-sign/v1';$callback='https://erp.example.test/wp-json/erp-educacional/v1/assinatura-eletronica/retorno';
$otp='';$delivered=[];$issuedBodies=[];$dropNext=false;$offlineIssue=false;$failDownload=false;$blocked=false;$deliverNow=true;
$nx='https://appapi.nxsystems.com.br/v2/api/external/11111111-2222-4333-8444-555555555555';$whatsApp=[];$nxResponse=202;$reminderMail=[];
add_filter('pre_wp_mail',static function($pre,$mail)use(&$otp,&$reminderMail){
    if(str_starts_with($mail['subject'],'Lembrete de assinatura do contrato'))$reminderMail[]=$mail;
    if(preg_match('/([0-9]{6})\./u',$mail['message'],$m))$otp=$m[1];
    return true;
},999,2);
try{
    $wpdb->prefix='es_'.$tag.'_';$db=new Database($wpdb);$previous=$db->schema();unset($previous['assinatura_envios']);$db=fixtureM($previous);
    $tables=array_intersect_key($previous,array_flip(['contratos','parcelas','lancamentos','baixas','aluno_bolsas','contrato_bolsas_aluno']));$before=snapshotM($db,$tables);
    update_option('ederp_schema_version','49');delete_option('ederp_schema_error');SchemaMigration::run($db);SchemaMigration::run($db);
    sigCheck(get_option('ederp_schema_version')===Installer::VERSION&&snapshotM($db,$tables)===$before,'migração repetida conserva o histórico financeiro e os termos');
    update_option(SchoolIdentity::option(),['nome'=>'Colégio de teste','logo_id'=>0]);update_option('ederp_pontualidade','103.00');
    EduSign\Activator::activate();$user='sig_'.$tag;$actor=wp_insert_user(['user_login'=>$user,'user_pass'=>wp_generate_password(42),'role'=>'edu_contract_manager']);
    $credential=WP_Application_Passwords::create_new_application_password($actor,['name'=>'ERP de testes'])[0];
    update_option('edu_sign_settings',['erp_webhook_url'=>$callback,'erp_webhook_secret'=>$secret]);
    $ops=new Operations($db);$access=new Access($db);$academic=new AcademicService($db,$ops);$cat=new CatalogService($db,$ops);
    rest_get_server();(new Controller($db,$access,$academic,$cat,new FinanceService($db,$ops),new ExportService($db),new RenewalService($db,$ops,$academic,$access),new StudentWorkflow($db,$ops,$cat,$academic)))->register();
    Notifications::routes($db);
    add_filter('pre_http_request',static function($unused,$args,$url)use($base,$callback,$user,$actor,&$delivered,&$issuedBodies,&$dropNext,&$offlineIssue,&$failDownload,&$blocked,&$deliverNow,$nx,&$whatsApp,&$nxResponse){
        $result=static fn($code,$body)=>['response'=>['code'=>$code,'message'=>'Teste'],'body'=>$body,'headers'=>[]];
        if($url===$nx.'/'){$whatsApp[]=$args;return $nxResponse===0?new WP_Error('test_timeout','timeout'):$result($nxResponse,'{}');}
        $prior=get_current_user_id();
        try{
            if($url===$callback){
                $delivered[]=[$args['body'],$args['headers']];if(!$deliverNow)return $result(503,'');
                wp_set_current_user(0);$r=sigReq('erp-educacional/v1/assinatura-eletronica/retorno','POST',null,$args['headers'],$args['body']);
                return $result($r->get_status(),'');
            }
            if(!str_starts_with($url,$base.'/')){$blocked=true;return new WP_Error('unexpected','Destino externo bloqueado.');}
            $authorization=$args['headers']['Authorization']??'';
            $parts=explode(':',(string)base64_decode(substr($authorization,6),true),2);
            if(count($parts)!==2||$parts[0]!==$user)return $result(401,'');
            wp_set_current_user(0);$manager=wp_authenticate_application_password(null,$parts[0],$parts[1]);
            if(!($manager instanceof WP_User)||(int)$manager->ID!==(int)$actor)return $result(401,'');
            wp_set_current_user($manager->ID);
            $path='edu-sign/v1'.substr($url,strlen($base));$isIssue=$path==='edu-sign/v1/contracts'&&$args['method']==='POST';
            if($isIssue&&$offlineIssue){$offlineIssue=false;return new WP_Error('offline','Emissão interrompida antes do envio.');}
            $signingHome=static fn($url)=>preg_replace('~^https?://[^/]+~','https://signing.example.test',$url);
            add_filter('home_url',$signingHome);
            try{$r=sigReq($path,$args['method'],null,[],$args['body']?:null);}
            finally{remove_filter('home_url',$signingHome);}
            if($isIssue){$issuedBodies[]=json_decode($args['body'],true);if($dropNext){$dropNext=false;return new WP_Error('timeout','Resposta perdida após aceite.');}}
            $data=$r->get_data();
            if($failDownload&&is_string($data))$data.='alterado';
            return $result($r->get_status(),is_string($data)?$data:wp_json_encode($data));
        }finally{wp_set_current_user(0);wp_set_current_user($prior);}
    },999,3);
    $root='erp-educacional/v1/';$config=$root.'assinatura-eletronica/configuracao';
    $listed=static fn(string $ra,string $state)=>sigReq($root.'contratos?codperiodo=todos&search='.$ra.'&assinatura='.$state)->get_data();
    $expectState=static function(string $ra,string $state)use($listed){
        $list=$listed($ra,$state);
        sigCheck($list['total']===1&&$list['items'][0]['ra']===$ra&&$list['items'][0]['assinatura_situacao']===$state,
            'filtro e rótulo de assinatura correspondem ao estado '.$state);
    };
    $out=sigPass(sigReq($config,'POST',['base'=>$base,'usuario'=>$user,'senha'=>$credential,'segredo'=>$secret]),'configuração aceita credenciais da coligada');
    sigCheck($out['tem_senha']&&$out['tem_segredo']&&!str_contains(wp_json_encode($out),$credential)&&!str_contains(wp_json_encode(get_option('ederp_assinatura')),$secret),'credenciais ficam protegidas e não são devolvidas ao navegador');
    $f=seedScholarships($db);$make=function(string $ra)use($db,$f,$key){
        $models=new EducacionalERP\Application\ContractTemplates($db,new Operations($db));
        $model=$models->save(null,['nome'=>'Modelo '.$ra,'texto'=>'Contrato [aluno_nome]. [bolsas_do_aluno]','versao_texto'=>'1','ativo'=>1,'padrao'=>0],$key());
        $r=createScholarshipContract($db,$f,$ra,[],true,['idmodelo'=>$model['idmodelo']]);
        $grant=new StudentScholarships($db);$grant->save((int)$r['idaluno'],null,['titulo'=>'Bolsa Família','descricao'=>'Programa de continuidade','percentual'=>'10.00'],$key());

        return $db->get('contratos',(int)$r['idcontrato']);
    };
    $c=$make('000123');$id=(int)$c['idcontrato'];$api=$root.'contratos/'.$id.'/assinatura';
    wp_set_current_user(0);sigCheck(sigReq($api)->get_status()===401,'somente usuários autorizados consultam envios');
    wp_set_current_user($admin->ID);$dropNext=true;$sendKey=$key();
    sigCheck(sigReq($api.'/enviar','POST',['versao'=>$c['versao']],['Idempotency-Key'=>$sendKey])->get_status()===422,'interrupção após o aceite mantém a emissão pronta para conciliação');
    $list=sigPass(sigReq($api.'/enviar','POST',['versao'=>$c['versao']],['Idempotency-Key'=>$sendKey]),'repetição recupera o mesmo protocolo pela referência');
    $row=$list['items'][0];$n=(int)$row['idenvio'];$uuid=$row['uuid'];$hash=$row['original_hash'];
    sigCheck(count($issuedBodies)===1&&$row['situacao']==='sent'&&$issuedBodies[0]['student_ref']==='000123'&&$issuedBodies[0]['guardian_birth_date']==='1980-01-01','um único convite e PDF para o responsável com RA e nascimento preservados');
    $original=base64_decode($issuedBodies[0]['document']['pdf_base64']);sigCheck(hash('sha256',$original)===$hash&&EduSign\Pdf::read(EduSign\Store::contract($uuid),'issued')===$original&&str_contains($c['termo_snapshot'],'Programa de continuidade'),'PDF recebido é idêntico aos bytes emitidos com o termo da bolsa');
    $foreign=$db->insert('coligadas',['nome'=>'Outra','razao_social'=>'Outra']);
    sigCheck(Coligadas::within($foreign,fn()=>sigReq($api)->get_status())===422,'envio só é acessível na coligada de origem');
    wp_set_current_user(0);$contract=EduSign\Store::contract($uuid);
    $session=sigPass(sigReq('edu-sign/v1/portal/'.$uuid.'/identify','POST',['invite'=>EduSign\Contracts::invite($contract),'cpf'=>$issuedBodies[0]['guardian_cpf'],'birth_date'=>$issuedBodies[0]['guardian_birth_date']]),'responsável da fixture confirma sua identidade')['session'];
    $portal='edu-sign/v1/portal/'.$uuid.'/';$headers=['X-Edu-Session'=>$session];
    $view=sigPass(sigReq($portal.'view','POST',[],$headers),'portal apresenta o PDF original');
    wp_set_current_user($admin->ID);
    $seen=sigPass(sigReq($api.'/'.$n.'/consultar','POST',[]),'consulta recupera a visualização');
    sigCheck($seen['items'][0]['situacao']==='viewed','contrato visualizado continua pendente de assinatura');
    $unsigned=sigPass(sigReq($root.'contratos?codperiodo=todos&assinatura=nao_assinado&search=000123'),'lista não assinados para ação em lote');
    sigCheck((int)$unsigned['items'][0]['envio_assinatura']['idenvio']===$n&&$unsigned['items'][0]['envio_assinatura']['situacao']==='viewed','listagem fornece a última revisão e o estado para conferência');
    $expectState('000123','viewed');
    sigCheck($listed('000123','sent')['total']===0,'um convite visualizado tem a situação correspondente no filtro');
    sigCheck(sigReq($root.'contratos?assinatura=outro')->get_status()===422,'lista recusa estado de assinatura inválido');
    wp_set_current_user(0);
    sigPass(sigReq($portal.'ack','POST',['clauses'=>array_keys($view['clauses']),'issued_sha256'=>$hash,'scroll_percent'=>100,'format'=>'pdf'],$headers),'ciência das cláusulas registrada');
    sigPass(sigReq($portal.'otp','POST',[],$headers),'código entregue ao transporte de teste');
    sigPass(sigReq($portal.'sign','POST',['confirm'=>true,'code'=>$otp,'issued_sha256'=>$hash],$headers),'responsável fictício conclui a assinatura');
    $remote=EduSign\Store::contract($uuid);
    sigCheck(EduSign\ErpWebhook::deliver($remote),'provedor entrega a confirmação autenticada ao ERP');
    [$body,$signedHeaders]=end($delivered);$hook=$root.'assinatura-eletronica/retorno';
    sigPass(sigReq($hook,'POST',null,$signedHeaders,$body),'reentrega idempotente reconhecida',204);
    $bad=$signedHeaders;$bad['X-Edu-Sign-Timestamp']=(string)(time()-301);
    sigCheck(sigReq($hook,'POST',null,$bad,$body)->get_status()===401&&sigReq($hook,'POST',null,$signedHeaders,$body.' ')->get_status()===401,'tempo e HMAC do corpo original são conferidos');
    $stored=$db->get('contratos',$id);$linked=$db->get('assinatura_envios',$n);
    sigCheck($stored['assinado_em']===$remote->signed_at&&$stored['assinado_por_nome']===$issuedBodies[0]['guardian_name']&&$stored['assinatura_texto_hash']===hash('sha256',$c['termo_snapshot'])&&$linked['evento']===$uuid.':signed'&&$linked['pedido_json']===null,'revisão e assinatura do ERP vinculadas à pessoa e ao documento correto');
    wp_set_current_user($admin->ID);$pdf=sigPass(sigReq($api.'/'.$n.'/pdf'),'gestor baixa o original com certificado');
    sigCheck(hash('sha256',base64_decode($pdf['conteudo']))===$remote->pdf_hash_sha256,'hash do PDF final confere');
    $failDownload=true;sigCheck(sigReq($api.'/'.$n.'/pdf')->get_status()===422,'divergência do PDF final impede a entrega');$failDownload=false;
    $signedList=sigPass(sigReq($root.'contratos?codperiodo=todos&assinatura=assinado&search=000123'),'lista assinados para ação em lote');
    sigCheck($signedList['total']===1&&$signedList['items'][0]['assinado_em']===$remote->signed_at&&sigReq($root.'contratos?codperiodo=todos&assinatura=nao_assinado&search=000123')->get_data()['total']===0,'filtros refletem a assinatura da redação atual');
    $other=$make('000124');$api2=$root.'contratos/'.$other['idcontrato'].'/assinatura';
    $initial=sigPass(sigReq($api2.'/enviar','POST',['versao'=>$other['versao']]),'segundo contrato recebe referência própria')['items'][0];
    $deliverNow=false;$cancel=sigPass(sigReq($api2.'/'.$initial['idenvio'].'/cancelar','POST',[]),'cancelamento confirmado por consulta autenticada');
    sigCheck($cancel['items'][0]['situacao']==='cancelled'&&!$db->get('contratos',(int)$other['idcontrato'])['assinado_em'],'cancelamento preserva o histórico e deixa o texto disponível para nova emissão');
    $revised=sigPass(sigReq($api2.'/enviar','POST',['versao'=>$other['versao']]),'contrato cancelado admite uma nova revisão')['items'][0];
    sigCheck($listed('000124','cancelled')['total']===0,'a resolução usa a revisão mais recente do contrato');
    sigCheck((int)$revised['revisao']===2&&$revised['referencia']!==$initial['referencia'],'número e referência distinguem as duas revisões');
    $db->update('contratos',(int)$other['idcontrato'],['termo_snapshot'=>'Redação posterior ao envio.']);
    $proof=['uuid'=>$revised['uuid'],'external_ref'=>$revised['referencia'],'issued_sha256'=>$revised['original_hash'],'event_id'=>$revised['uuid'].':signed','status'=>'signed','event'=>'contract.signed','is_signed'=>true,'signed_at'=>gmdate('Y-m-d H:i:s'),'pdf_sha256'=>hash('sha256','certificado de teste')];
    $json=wp_json_encode($proof);$now=(string)time();$hs=['X-Edu-Sign-Timestamp'=>$now,'X-Edu-Sign-Signature'=>'sha256='.hash_hmac('sha256',$now.'.'.$json,$secret)];
    sigPass(sigReq($hook,'POST',null,$hs,$json),'confirmação de revisão anterior fica no histórico',204);
    sigCheck(!$db->get('contratos',(int)$other['idcontrato'])['assinado_em']&&!(int)$db->get('assinatura_envios',(int)$revised['idenvio'])['vinculado'],'assinatura de uma redação anterior não marca o texto novo');
    $last=$make('000125');$api3=$root.'contratos/'.$last['idcontrato'].'/assinatura';
    $pending=sigPass(sigReq($api3.'/enviar','POST',['versao'=>$last['versao']]),'terceiro contrato aguarda retorno')['items'][0];
    $providerRow=EduSign\Store::contract($pending['uuid']);
    EduSign\Store::update('contracts',['expires_at'=>'2000-01-01 00:00:00'],['id'=>$providerRow->id]);
    $db->update('assinatura_envios',(int)$pending['idenvio'],['consultar_apos'=>'2000-01-01 00:00:00']);
    Notifications::register($db);
    do_action('init');
    sigCheck(wp_get_schedule(Notifications::HOOK)==='hourly','consulta automática é agendada a cada hora');
    wp_set_current_user(0);$totalInvites=count($issuedBodies);do_action(Notifications::HOOK);
    sigCheck(count($issuedBodies)===$totalInvites,'cron não emite contratos nem solicita convites');
    sigCheck($db->get('assinatura_envios',(int)$pending['idenvio'])['situacao']==='expired'&&!$db->get('contratos',(int)$last['idcontrato'])['assinado_em'],'consulta em segundo plano recupera um vencimento sem webhook');
    wp_set_current_user($admin->ID);$fresh=$make('000126');$api4=$root.'contratos/'.$fresh['idcontrato'].'/assinatura';$offlineIssue=true;
    sigCheck(sigReq($api4.'/enviar','POST',['versao'=>$fresh['versao']])->get_status()===422,'interrupção anterior à emissão mantém a referência recuperável');
    $draft=sigReq($api4)->get_data()['items'][0];
    $db->update('contratos',(int)$fresh['idcontrato'],['termo_snapshot'=>'Revisão nova antes da primeira entrega.']);
    $retired=sigPass(sigReq($api4.'/'.$draft['idenvio'].'/cancelar','POST',[]),'revisão preparada pode ser encerrada antes de uma nova emissão')['items'][0];
    sigCheck($retired['situacao']==='cancelled'&&end($issuedBodies)['mode']==='draft','reserva cancelada não solicita convite para o texto anterior');
    $docs=new \EducacionalERP\Application\StudentDocuments($db,new class implements \EducacionalERP\Domain\StudentFiles{
        public function put(array $file):array{
            return ['arquivo_token'=>bin2hex(random_bytes(32)),'arquivo_nome'=>'ficcao.pdf','arquivo_mime'=>'application/pdf','tamanho'=>4,'sha256'=>hash('sha256','test')];
        }
        public function read(string $token):string{return 'test';}
        public function delete(string $token):bool{return true;}
    });
    $required=(int)$docs->saveType(['nome'=>'Certidão fictícia','obrigatorio'=>1],$key())['idtipo_documento'];
    $mother=(int)$docs->saveType(['nome'=>'Documento da mãe','obrigatorio'=>1,'condicao'=>'mae'],$key())['idtipo_documento'];
    $docs->saveType(['nome'=>'Documento do pai','obrigatorio'=>1,'condicao'=>'pai'],$key());
    $optional=(int)$docs->saveType(['nome'=>'Documento opcional'],$key())['idtipo_documento'];
    $optionalRejected=(int)$docs->saveType(['nome'=>'Outro documento opcional'],$key())['idtipo_documento'];
    $auto=$make('000127');$autoId=(int)$auto['idcontrato'];
    $autoStudent=(int)$db->get('matriculas',(int)$auto['idmatricula'])['idaluno'];
    $approve=fn(int $doc)=>$docs->review($doc,['versao'=>1,'status'=>'aprovado'],$key());
    $upload=fn(int $type)=>(int)$docs->upload($autoStudent,$type,['name'=>'ficcao.pdf'],$key(),true)['iddocumento'];
    $runAuto=static function()use($admin){wp_set_current_user(0);do_action(Notifications::AUTO_HOOK);wp_set_current_user($admin->ID);};
    $autoInvites=count($issuedBodies);
    $approve($upload($required));$runAuto();
    sigCheck(count($issuedBodies)===$autoInvites&&!wp_next_scheduled(Notifications::AUTO_HOOK),'envio automático começa desativado');
    $enabled=sigPass(sigReq($config,'POST',['base'=>$base,'usuario'=>$user,'enviar_apos_documentos'=>true]),'administrador ativa automação preservando credenciais');
    sigCheck($enabled['enviar_apos_documentos']&&sigReq($config)->get_data()['enviar_apos_documentos'],'parâmetro persiste ao reabrir a tela');
    $runAuto();
    sigCheck(count($issuedBodies)===$autoInvites,'ativar a automação não envia contratos anteriores em lote');
    $optionalDoc=$upload($optional);$motherDoc=$upload($mother);
    $approve($optionalDoc);$runAuto();
    sigCheck(count($issuedBodies)===$autoInvites,'documento obrigatório em análise impede o envio');
    $docs->review($motherDoc,['versao'=>1,'status'=>'rejeitado','motivo'=>'Reenviar documento completo.'],$key());
    $runAuto();
    sigCheck(count($issuedBodies)===$autoInvites,'documento obrigatório rejeitado não envia contrato');
    $docs->review($upload($optionalRejected),['versao'=>1,'status'=>'rejeitado','motivo'=>'Reenviar se desejar.'],$key());
    $motherDoc=$upload($mother);$approve($motherDoc);
    sigCheck(wp_next_scheduled(Notifications::AUTO_HOOK)!==false&&count($issuedBodies)===$autoInvites,'última aprovação confirmada agenda o envio');
    $expectState('000127','automatico_pendente');
    $offlineIssue=true;$runAuto();
    $autoApi=$root.'contratos/'.$autoId.'/assinatura';$autoFailure=sigReq($autoApi)->get_data();
    sigCheck($autoFailure['automatico_pendente']&&$autoFailure['automatico_erro']&&$autoFailure['items'][0]['situacao']==='preparado'
        &&$db->get('aluno_documentos',$motherDoc)['status']==='aprovado','falha de envio preserva aprovação, referência e nova tentativa');
    $expectState('000127','automatico_erro');
    $db->query('UPDATE '.$db->table('contratos').' SET assinatura_auto_apos=UTC_TIMESTAMP() WHERE idcontrato=%d',[$autoId]);
    $runAuto();$runAuto();$autoSent=sigReq($autoApi)->get_data();
    sigCheck(count($issuedBodies)===$autoInvites+1&&!$autoSent['automatico_pendente']&&!$autoSent['automatico_erro']&&$autoSent['items'][0]['situacao']==='sent'
        &&$autoSent['items'][0]['referencia']===$autoFailure['items'][0]['referencia'],'cron envia uma vez, recupera o protocolo e ignora documentos opcionais e não aplicáveis');
    sigCheck(end($issuedBodies)['guardian_email']==='bolsa@example.test'&&end($issuedBodies)['mode']==='send','convite automático usa o responsável financeiro do contrato');
    $person=$db->insert('pessoas',['nome'=>'ALUNO DOCUMENTOS ANTES DA MATRÍCULA']);
    $beforeEnrollment=$db->insert('alunos',['ra'=>'000128','codpessoa'=>$person]);
    $db->insert('aluno_responsaveis',['idaluno'=>$beforeEnrollment,'codpessoa_responsavel'=>$f['responsible'],'parentesco'=>'mae',
        'responsavel_financeiro'=>1,'inicio_vigencia'=>'2000-01-01 00:00:00']);
    foreach([$required,$mother] as $type)$approve((int)$docs->upload($beforeEnrollment,$type,['name'=>'ficcao.pdf'],$key(),true)['iddocumento']);
    $runAuto();
    sigCheck(count($issuedBodies)===$autoInvites+1,'aprovação antes da matrícula aguarda o contrato');
    $lateContract=$academic->enroll(['idaluno'=>$beforeEnrollment,'idturma'=>$f['class'],'quantidade_parcelas'=>12,
        'primeiro_vencimento'=>\EducacionalERP\Domain\Input::today(),'termo'=>'CONTRATO FICTÍCIO'],$key());
    $runAuto();
    sigCheck(count($issuedBodies)===$autoInvites+2&&end($issuedBodies)['student_ref']==='000128'
        &&sigReq($root.'contratos/'.$lateContract['idcontrato'].'/assinatura')->get_data()['items'][0]['situacao']==='sent',
        'criação do contrato recupera documentos que já estavam aprovados');
    $approvedPath=$root.'assinatura-eletronica/documentos-aprovados';
    sigReq($config,'POST',['base'=>$base,'usuario'=>$user,'enviar_apos_documentos'=>false]);
    sigCheck(sigReq($approvedPath)->get_status()===422,'lote exige automação ativa nesta coligada');
    $retro=$make('000129');$incomplete=$make('000130');$reviewed=$make('000131');
    foreach([$retro,$incomplete,$reviewed] as $candidate){
        $candidateStudent=(int)$db->get('matriculas',(int)$candidate['idmatricula'])['idaluno'];
        $approve((int)$docs->upload($candidateStudent,$required,['name'=>'ficcao.pdf'],$key(),true)['iddocumento']);
        $document=(int)$docs->upload($candidateStudent,$mother,['name'=>'ficcao.pdf'],$key(),true)['iddocumento'];
        if($candidate!==$incomplete)$approve($document);
    }
    $beforeBatch=count($issuedBodies);
    sigReq($config,'POST',['base'=>$base,'usuario'=>$user,'enviar_apos_documentos'=>true]);
    $preview=sigPass(sigReq($approvedPath),'prévia identifica contratos anteriores');
    sigCheck(array_column($preview['items'],'ra')===['000129','000131']&&count($issuedBodies)===$beforeBatch,
        'consulta ignora casos incompletos e contratos já enviados sem solicitar convites');
    wp_set_current_user(0);
    sigCheck(sigReq($approvedPath)->get_status()===401,'prévia retroativa requer acesso administrativo');
    wp_set_current_user($admin->ID);
    $db->update('contratos',(int)$reviewed['idcontrato'],['status'=>'cancelado']);
    $batch=['contratos'=>[$retro['idcontrato'],$incomplete['idcontrato'],$reviewed['idcontrato']]];
    $result=sigPass(sigReq($approvedPath,'POST',$batch),'enfileiramento revalida os contratos');
    sigCheck($result===['enfileirados'=>1,'fora_da_fila'=>2]&&count($issuedBodies)===$beforeBatch,
        'apenas contrato ainda elegível entra na fila e o pedido não chama o provedor');
    sigCheck(sigReq($approvedPath,'POST',$batch)->get_data()===['enfileirados'=>0,'fora_da_fila'=>3],'novo pedido não duplica fila já existente');
    $runAuto();$runAuto();
    sigCheck(count($issuedBodies)===$beforeBatch+1&&end($issuedBodies)['student_ref']==='000129'
        &&sigReq($approvedPath)->get_data()['items']===[],'cron envia uma única vez ao responsável do contrato histórico');
    $db->update('pessoas',$f['responsible'],['telefone'=>'(41) 99999-1234']);
    $waConfig=['base'=>$base,'usuario'=>$user,'whatsapp_url'=>$nx,'whatsapp_ativo'=>true];
    sigCheck(sigReq($config,'POST',$waConfig)->get_status()===422,'WhatsApp exige o token antes de ativar');
    $wa=sigPass(sigReq($config,'POST',$waConfig+['whatsapp_token'=>'token-ficticio-convite']),'administrador ativa WhatsApp para convites');
    sigCheck($wa['whatsapp_ativo']&&$wa['whatsapp_token_configurado']&&!isset($wa['whatsapp_token'])
        &&!str_contains(wp_json_encode(get_option('ederp_assinatura')),'token-ficticio-convite'),'token é cifrado e não retorna à interface');
    $withWA=$make('000132');$pathWA=$root.'contratos/'.$withWA['idcontrato'].'/assinatura';
    $waJob=sigPass(sigReq($pathWA.'/enviar','POST',['versao'=>$withWA['versao']]),'contrato é enviado pelo fluxo de assinatura normal')['items'][0];
    sigCheck($waJob['situacao']==='sent'&&$waJob['whatsapp_situacao']==='pendente'&&$whatsApp===[],'convite WhatsApp entra em fila após confirmação do provedor');
    wp_set_current_user(0);
    sigCheck(sigReq('edu-sign/v1/contracts/'.$waJob['uuid'].'/invitation')->get_status()===401
        ||sigReq('edu-sign/v1/contracts/'.$waJob['uuid'].'/invitation')->get_status()===403,'link individual exige credencial do gestor');
    wp_set_current_user($admin->ID);
    sigReq($config,'POST',array_replace($waConfig,['whatsapp_ativo'=>false]));
    wp_set_current_user(0);do_action(Notifications::WHATSAPP_HOOK);wp_set_current_user($admin->ID);
    sigCheck($whatsApp===[]&&sigReq($pathWA)->get_data()['items'][0]['whatsapp_situacao']==='pendente','desativar WhatsApp pausa a fila');
    $emailOnly=$make('000133');
    $emailJob=sigReq($root.'contratos/'.$emailOnly['idcontrato'].'/assinatura/enviar','POST',['versao'=>$emailOnly['versao']])->get_data()['items'][0];
    sigCheck($emailJob['situacao']==='sent'&&$emailJob['whatsapp_situacao']===null,'desativar WhatsApp preserva envio de novos contratos por e-mail');
    sigReq($config,'POST',$waConfig);
    wp_set_current_user(0);do_action(Notifications::WHATSAPP_HOOK);do_action(Notifications::WHATSAPP_HOOK);wp_set_current_user($admin->ID);
    $sentWA=sigReq($pathWA)->get_data()['items'][0];$nxBody=json_decode($whatsApp[0]['body']??'{}',true);
    sigCheck(count($whatsApp)===1&&$sentWA['whatsapp_situacao']==='enviado'&&$nxBody['number']==='5541999991234'
        &&str_contains($nxBody['body'],'https://signing.example.test/?edu_sign='.$waJob['uuid'].'#')
        &&$whatsApp[0]['headers']['Authorization']==='Bearer token-ficticio-convite','WhatsApp envia o link individual uma vez para o responsável atual');
    sigCheck(!str_contains(wp_json_encode(sigReq($pathWA)->get_data()),'#'.EduSign\Contracts::invite(EduSign\Store::contract($waJob['uuid']))),
        'link individual não aparece na API de consulta do ERP');
    $retryWA=$make('000134');$retryPath=$root.'contratos/'.$retryWA['idcontrato'].'/assinatura';
    $retryJob=sigReq($retryPath.'/enviar','POST',['versao'=>$retryWA['versao']])->get_data()['items'][0];
    $nxResponse=429;do_action(Notifications::WHATSAPP_HOOK);
    sigCheck(sigReq($retryPath)->get_data()['items'][0]['whatsapp_situacao']==='pendente','limite temporário da NX Systems mantém a mensagem na fila');
    $db->query('UPDATE '.$db->table('assinatura_envios').' SET whatsapp_tentar_em=UTC_TIMESTAMP() WHERE idenvio=%d',[(int)$retryJob['idenvio']]);
    $nxResponse=0;do_action(Notifications::WHATSAPP_HOOK);do_action(Notifications::WHATSAPP_HOOK);
    sigCheck(count($whatsApp)===3&&sigReq($retryPath)->get_data()['items'][0]['whatsapp_situacao']==='incerto'
        &&json_decode($whatsApp[1]['body'],true)['externalKey']===json_decode($whatsApp[2]['body'],true)['externalKey'],
        'timeout ambíguo fica a confirmar e a fila mantém a referência da mensagem');
    $reminder=$pathWA.'/'.$waJob['idenvio'].'/lembrete';$nxResponse=202;
    $invitation=EduSign\Contracts::invite(EduSign\Store::contract($waJob['uuid']));
    $emailKey=['Idempotency-Key'=>$key()];$issueCount=count($issuedBodies);
    wp_set_current_user(0);
    sigCheck(sigReq($reminder,'POST',['canal'=>'email'])->get_status()===401,'lembrete manual exige autorização');
    wp_set_current_user($admin->ID);
    $emailReminder=sigPass(sigReq($reminder,'POST',['canal'=>'email'],$emailKey),'lembrete manual por e-mail');
    sigCheck(sigReq($reminder,'POST',['canal'=>'email'],$emailKey)->get_data()===$emailReminder&&count($reminderMail)===1
        &&$emailReminder['situacao']==='enviado'&&$reminderMail[0]['to']==='bolsa@example.test'
        &&str_contains($reminderMail[0]['message'],'#'.$invitation),'e-mail chega ao responsável com convite vigente e recarga não duplica envio');
    $waKey=['Idempotency-Key'=>$key()];
    $waReminder=sigPass(sigReq($reminder,'POST',['canal'=>'whatsapp'],$waKey),'lembrete manual por WhatsApp');
    $last=json_decode(end($whatsApp)['body'],true);
    sigCheck(sigReq($reminder,'POST',['canal'=>'whatsapp'],$waKey)->get_data()===$waReminder&&count($whatsApp)===4
        &&$waReminder['situacao']==='enviado'&&$last['number']==='5541999991234'&&str_contains($last['body'],'#'.$invitation)
        &&$nxBody['externalKey']!==$last['externalKey'],'WhatsApp reaproveita o convite com uma referência de entrega própria');
    $nxResponse=0;$uncertainKey=['Idempotency-Key'=>$key()];
    $uncertain=sigReq($reminder,'POST',['canal'=>'whatsapp'],$uncertainKey)->get_data();
    sigCheck($uncertain['situacao']==='incerto'&&sigReq($reminder,'POST',['canal'=>'whatsapp'],$uncertainKey)->get_data()===$uncertain
        &&count($whatsApp)===5,'timeout no lembrete fica registrado sem repetição do disparo');
    sigReq($config,'POST',array_replace($waConfig,['whatsapp_ativo'=>false]));
    sigCheck(sigReq($reminder,'POST',['canal'=>'whatsapp'])->get_data()['situacao']==='falha'&&count($whatsApp)===5
        &&sigReq($reminder,'POST',['canal'=>'email'])->get_data()['situacao']==='enviado','WhatsApp desligado preserva lembrete por e-mail');
    sigCheck(count($issuedBodies)===$issueCount&&EduSign\Contracts::invite(EduSign\Store::contract($waJob['uuid']))===$invitation
        &&!str_contains(wp_json_encode([$emailReminder,$waReminder]),$invitation),'lembretes preservam revisão e link sem devolver o convite ao navegador');
    sigReq($pathWA.'/'.$waJob['idenvio'].'/cancelar','POST',[]);
    sigCheck(sigReq($reminder,'POST',['canal'=>'email'])->get_status()===422&&count($reminderMail)===2,'convite cancelado não recebe lembrete');
    sigReq($config,'POST',['base'=>$base,'usuario'=>$user,'enviar_apos_documentos'=>false]);
    $make('000135');$manual=$make('000136');
    sigPass(sigReq($root.'contratos/'.$manual['idcontrato'].'/assinar','POST',['versao'=>$manual['versao'],'confirmado'=>true]),'assinatura manual disponível na ficha');
    foreach(['000123'=>'assinado_eletronico','000124'=>'revisao_assinada','000125'=>'expired','000132'=>'cancelled',
        '000134'=>'sent','000135'=>'nao_enviado','000136'=>'assinado_registrado'] as $ra=>$state)$expectState((string)$ra,$state);
    foreach(['preparado','draft','rejeitado'] as $i=>$state){
        $ra=sprintf('%06d',137+$i);$sample=$make($ra);
        $db->insert('assinatura_envios',['idcontrato'=>$sample['idcontrato'],'revisao'=>1,'api_base'=>$base,'referencia'=>'fixture-status-'.$ra,
            'situacao'=>$state,'original_hash'=>str_repeat('a',64),'revisao_hash'=>str_repeat('b',64),'responsavel_nome'=>'TESTE',
            'consultar_apos'=>gmdate('Y-m-d H:i:s')]);
        $expectState($ra,$state);
    }
    sigCheck(!$blocked,'todo o transporte ocorreu entre as rotas locais das duas extensões');
    echo "WORDPRESS_CONTRACT_SIGNATURES_OK: $checks verificações / WordPress $wp_version / MariaDB ".$wpdb->db_version()." / Assinatura ".EduSign\VERSION."\n";
}finally{
    wp_clear_scheduled_hook(Notifications::HOOK);
    wp_clear_scheduled_hook(Notifications::AUTO_HOOK);
    wp_clear_scheduled_hook(Notifications::WHATSAPP_HOOK);
    wp_set_current_user($admin->ID);if(is_int($actor)&&$actor)wp_delete_user($actor);$wpdb->prefix=$prefix;
    foreach($saved as $name=>$value){if($value===null)delete_option($name);else update_option($name,$value,false);}
}
