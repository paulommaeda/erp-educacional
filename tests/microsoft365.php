<?php
declare(strict_types=1);
require __DIR__.'/sqlite-bootstrap.php';
require dirname(__DIR__).'/autoload.php';
require __DIR__.'/fixtures/scholarships.php';

use EducacionalERP\Application\{AcademicService,EnrollmentLifecycle,Microsoft365Accounts,Microsoft365Welcome,Operations};
use EducacionalERP\Domain\{Input,RuleViolation};
use EducacionalERP\Infrastructure\Database\{Database,Installer};
use EducacionalERP\Infrastructure\Microsoft365\Settings;
use EducacionalERP\Infrastructure\WordPress\Access;

const TENANT='11111111-1111-1111-1111-111111111111';
const CLIENT='22222222-2222-2222-2222-222222222222';
const LICENSE='314c4481-f395-4525-be8b-2ec4bb1e9d91';
const EXCHANGE='33333333-3333-3333-3333-333333333333';
define('EDERP_M365_SITE_URL','https://school.example.test');
define('EDERP_M365_CLIENT_SECRET','fixture-secret');
$GLOBALS['m365_home']=EDERP_M365_SITE_URL;
$GLOBALS['m365_users']=$GLOBALS['m365_deleted']=$GLOBALS['m365_calls']=[];
$GLOBALS['m365_available']=624;
$GLOBALS['m365_mail']=[];

function home_url(string $path=''):string{return $GLOBALS['m365_home'].$path;}
function wp_salt(string $scheme):string{return 'fixture-m365-secret-salt';}
function add_query_arg(string $key,mixed $value,string $url):string{return $url.(str_contains($url,'?')?'&':'?').http_build_query([$key=>$value]);}
function esc_html(string $text):string{return htmlspecialchars($text,ENT_QUOTES);}
function esc_url(string $url):string{return esc_html($url);}
function wp_unslash(string $text):string{return $text;}
function wp_verify_nonce(string $nonce,string $action):bool{return $nonce===$action;}
function wp_nonce_field(string $action,string $name,bool $referrer):void{echo '<input name="'.esc_html($name).'" value="'.esc_html($action).'">';}
function render365():string{global $db;ob_start();\EducacionalERP\Presentation\Portal\Microsoft365Access::render($db);return ob_get_clean();}
function wp_mail(string $to,string $subject,string $body):bool{
    $GLOBALS['m365_mail'][]=[$to,$subject,$body];
    return $to!==($GLOBALS['m365_mail_fail']??'');
}
function wp_remote_retrieve_response_code($r){return $r['code'];}
function wp_remote_retrieve_body($r){return $r['body'];}
function response365(int $code,mixed $body=null):array{return ['code'=>$code,'body'=>wp_json_encode($body)];}
function wp_remote_post($url,$args){
    check365($url==='https://login.microsoftonline.com/'.TENANT.'/oauth2/v2.0/token'&&$args['redirection']===0,'autenticação usa tenant confirmado');
    return response365(200,['access_token'=>'test-token']);
}
function wp_remote_request($url,$args){
    global $wpdb;
    if($wpdb->pdo->inTransaction())throw new RuntimeException('HTTP dentro da transação acadêmica');
    if(parse_url($url,PHP_URL_HOST)!=='graph.microsoft.com'||$args['headers']['Authorization']!=='Bearer test-token')throw new RuntimeException('Destino inválido');
    $path=substr(parse_url($url,PHP_URL_PATH),5);$method=$args['method'];$pairs=&$GLOBALS['m365_users'];$recycle=&$GLOBALS['m365_deleted'];
    $GLOBALS['m365_calls'][]=[$method,$path];
    if($path==='/subscribedSkus')return response365(200,['value'=>[['skuId'=>LICENSE,'skuPartNumber'=>Settings::SKU,
        'capabilityStatus'=>'Enabled','prepaidUnits'=>['enabled'=>$GLOBALS['m365_available']], 'consumedUnits'=>0,
        'servicePlans'=>[['servicePlanId'=>EXCHANGE,'servicePlanName'=>'EXCHANGE_S_STANDARD','provisioningStatus'=>'Success']]]]]);
    if($path==='/users'&&$method==='POST'){
        $body=json_decode($args['body'],true);$id=sprintf('00000000-0000-0000-0000-%012d',count($pairs)+count($recycle)+1);
        if(strlen($body['employeeId'])!==16||$body['usageLocation']!=='BR'||!$body['passwordProfile']['forceChangePasswordNextSignIn'])throw new RuntimeException('Criação inválida');
        $pairs[$id]=array_diff_key($body,['passwordProfile'=>true])+['id'=>$id,'userType'=>'Member','assignedLicenses'=>[],'assignedPlans'=>[],'mail'=>null];
        $GLOBALS['m365_passwords'][$id]=$body['passwordProfile']['password'];
        if(!empty($GLOBALS['m365_timeout'])){unset($GLOBALS['m365_timeout']);return new WP_Error('timeout','Resposta perdida');}
        return response365(201,['id'=>$id]);
    }
    if(preg_match('~^/directory/deletedItems/([^/]+)/restore$~',$path,$match)){
        $id=$match[1];if(!isset($recycle[$id]))return response365(404);
        $pairs[$id]=$recycle[$id];unset($recycle[$id]);return response365(200,$pairs[$id]);
    }
    if(!preg_match('~^/users/([^/]+)(?:/(assignLicense))?$~',$path,$match))throw new RuntimeException('Rota inesperada '.$path);
    $id=rawurldecode($match[1]);
    if(isset($match[2])){
        $pairs[$id]['assignedLicenses']=[['skuId'=>LICENSE]];
        $pairs[$id]['assignedPlans']=[['servicePlanId'=>EXCHANGE,'capabilityStatus'=>'Enabled']];
        $pairs[$id]['mail']=$pairs[$id]['userPrincipalName'];
        return response365(200,$pairs[$id]);
    }
    if($method==='DELETE'){
        if(!isset($pairs[$id]))return response365(404);
        $recycle[$id]=$pairs[$id];unset($pairs[$id]);return response365(204);
    }
    foreach($pairs as $item)if($item['id']===$id||$item['userPrincipalName']===$id)return response365(200,$item);
    return response365(404);
}

function check365(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function key365():string{return bin2hex(random_bytes(16));}
function job365(int $person):array {global $db;return $db->row('SELECT * FROM '.$db->table('microsoft365_contas').' WHERE codpessoa=%d',[$person]);}
function tick365():void {global $db,$service;$db->query('UPDATE '.$db->table('microsoft365_contas').' SET tentar_apos=NULL');$service->process();}
function transfer365(int $id):void {
    global $db,$lifecycle;
    $lifecycle->external($id,['versao'=>$db->get('matriculas',$id)['versao'],'data_solicitacao'=>Input::today(),
        'solicitante_tipo'=>'outro','solicitante_nome'=>'Responsável','colegio_destino'=>'Colégio de destino'],key365());
}

Access::install();update_option('ederp_schema_version',Installer::VERSION);
$db=new Database($wpdb);$operations=new Operations($db);$service=new Microsoft365Accounts($db);
$lifecycle=new EnrollmentLifecycle($db,$operations);$academic=new AcademicService($db,$operations);
$fixture=seedScholarships($db);$db->update('periodos_letivos',$fixture['period'],['data_inicio'=>Input::today(),'data_fim'=>'2099-12-31']);
$configuration=['ativo'=>true,'tenant'=>TENANT,'client'=>CLIENT,'sku'=>Settings::SKU,'dominio'=>'aluno.example.test','versao'=>0];
$saved=Settings::save($db,$configuration);
$GLOBALS['test_cached_options'][Settings::OPTION]=array_replace($saved,['ativo'=>false,'sku'=>'OUTRA_LICENCA','versao'=>0]);
check365(Settings::read()['ativo']&&Settings::read()['sku']===Settings::SKU&&$service->dashboard(1)['configuracao']['versao']===1,'recarregar usa a configuração gravada mesmo com cache desatualizado');
$GLOBALS['test_drop_option_write'][Settings::OPTION]=true;
try{
    Settings::save($db,array_replace($configuration,['ativo'=>false,'versao'=>1]));
    throw new RuntimeException('Gravação descartada foi confirmada');
}catch(RuleViolation $e){check365(str_contains($e->getMessage(),'O banco não confirmou')&&Settings::read()['ativo'],'gravação descartada informa erro e preserva a configuração anterior');}
unset($GLOBALS['test_drop_option_write'][Settings::OPTION],$GLOBALS['test_cached_options'][Settings::OPTION]);
check365($service->test()['disponiveis']===624,'consulta de licenças');
$calls=count($GLOBALS['m365_calls']);
$enrollment=createScholarshipContract($db,$fixture,'000010');$student=(int)$enrollment['idaluno'];$person=(int)$enrollment['codpessoa'];$mid=(int)$enrollment['idmatricula'];
$guardian=wp_insert_user(['user_login'=>'responsavel','role'=>'subscriber']);
$db->insert('pessoa_usuarios',['codpessoa'=>$fixture['responsible'],'wp_user_id'=>$guardian]);
$academicGuardian=$db->insert('pessoas',['nome'=>'SEGUNDO RESPONSÁVEL','email'=>'segundo@example.test']);
$db->insert('aluno_responsaveis',['idaluno'=>$student,'codpessoa_responsavel'=>$academicGuardian,'parentesco'=>'pai','responsavel_academico'=>1,'inicio_vigencia'=>'2000-01-01 00:00:00']);
check365(job365($person)['situacao']==='pendente'&&count($GLOBALS['m365_calls'])===$calls,'matrícula confirma e enfileira sem rede');
$GLOBALS['m365_home']='https://cloned.example.test';
check365($service->process()['processados']===0&&count($GLOBALS['m365_calls'])===$calls,'cópia em outro domínio fica isolada');
$GLOBALS['m365_home']=EDERP_M365_SITE_URL;
$GLOBALS['m365_timeout']=true;tick365();
check365(count($GLOBALS['m365_users'])===1&&job365($person)['idremoto']===null,'resposta perdida mantém intenção de criação');
tick365();check365(job365($person)['situacao']==='caixa_pendente','reprocessa a mesma conta e atribui a licença');
tick365();$ready=job365($person);$remoteId=$ready['idremoto'];
check365($ready['situacao']==='ativa'&&count($GLOBALS['m365_users'])===1,'caixa confirmada, sem conta duplicada');
check365($db->get('pessoas',$person)['email']===null,'e-mail de contato do ERP é preservado');
check365($GLOBALS['m365_mail']===[]&&$ready['aviso_status']==='pendente','avisos aguardam ativação explícita');
$password=$GLOBALS['m365_passwords'][$remoteId];$account=(int)$ready['idconta'];
check365($ready['senha_inicial']&&$ready['senha_inicial']!==$password&&!str_contains(wp_json_encode($service->dashboard(1)),$password),'senha fica cifrada e fora da API administrativa');
$m365Config=Settings::read();$m365Config['avisar_responsaveis']=true;Settings::save($db,$m365Config);
$GLOBALS['m365_mail_fail']='segundo@example.test';tick365();
check365(count($GLOBALS['m365_mail'])===2&&job365($person)['aviso_status']==='pendente','avisa responsáveis acadêmico e financeiro e mantém a falha em espera');
foreach($GLOBALS['m365_mail'] as $mail)check365(str_contains($mail[2],$ready['upn'])&&str_contains($mail[2],'m365_acesso='.$account)&&!str_contains($mail[2],$password),'aviso tem usuário e link autenticado com senha ausente');
unset($GLOBALS['m365_mail_fail']);$db->update('microsoft365_contas',$account,['aviso_apos'=>'2000-01-01 00:00:00']);tick365();tick365();
check365(count($GLOBALS['m365_mail'])===3&&$GLOBALS['m365_mail'][2][0]==='segundo@example.test'&&job365($person)['aviso_status']==='enviado','retentativa só reenvia ao responsável com falha');
$welcome=new Microsoft365Welcome($db);
wp_set_current_user(wp_insert_user(['user_login'=>'sem-vinculo','role'=>'subscriber']));
try{$welcome->view($account,true);throw new RuntimeException('Pessoa sem vínculo pôde revelar a senha');}
catch(RuleViolation){check365(true,'apenas responsável vinculado ou administrador pode revelar');}
wp_set_current_user($guardian);
check365(!isset($welcome->view($account)['senha'])&&$welcome->view($account)['disponivel'],'consulta autenticada não consome nem revela a senha');
$_GET['m365_acesso']=(string)$account;
check365(str_contains(render365(),'Exibir senha temporária')&&$welcome->view($account)['disponivel'],'abrir o link não consome a senha');
$_SERVER['REQUEST_METHOD']='POST';$_POST=['m365_revelar'=>'1','_wpnonce'=>'invalido'];
check365(str_contains(render365(),'sessão do formulário expirou')&&$welcome->view($account)['disponivel'],'nonce inválido impede o consumo da senha');
$_POST['_wpnonce']='ederp_m365_reveal_'.$account;
check365(str_contains(render365(),$password)&&!$welcome->view($account)['disponivel']&&job365($person)['senha_inicial']===null,'senha real do primeiro acesso é exibida uma única vez');
unset($_GET['m365_acesso'],$_SERVER['REQUEST_METHOD']);$_POST=[];
wp_set_current_user(1);
Settings::save($db,array_replace(Settings::read(),['avisar_responsaveis'=>false]));

$otherPeriod=$db->insert('periodos_letivos',['codigo'=>'M365-2','descricao'=>'Segundo período','data_inicio'=>Input::today(),'data_fim'=>'2099-12-31']);
$otherPlan=$db->insert('planos_pagamento',['codperiodo'=>$otherPeriod,'codigo'=>'M365-2','nome'=>'Plano dois','valor_anuidade'=>'6000.00']);
$otherClass=$db->insert('turmas',['codperiodo'=>$otherPeriod,'idcurso'=>$fixture['course'],'idturno'=>$fixture['shift'],'idplano'=>$otherPlan,'codigo'=>'M365-2','nome'=>'Segunda turma','capacidade'=>30]);
$remat=$db->atomic(fn()=>$academic->placeInside($student,$otherPeriod,$otherClass,key365()));
check365(job365($person)['geracao']===$ready['geracao'],'nova matrícula reaproveita a conta');
transfer365($mid);tick365();tick365();
check365(isset($GLOBALS['m365_users'][$remoteId])&&job365($person)['situacao']==='ativa','outra matrícula vigente impede a exclusão');

$GLOBALS['m365_users'][$remoteId]['employeeId']='CONTA DIFERENTE';
transfer365((int)$remat['idmatricula']);tick365();
check365(isset($GLOBALS['m365_users'][$remoteId])&&job365($person)['situacao']==='conferir','vínculo remoto divergente bloqueia a exclusão');
$GLOBALS['m365_users'][$remoteId]['employeeId']=$ready['marca'];
$service->retry((int)$ready['idconta']);tick365();
check365(isset($GLOBALS['m365_deleted'][$remoteId])&&job365($person)['situacao']==='excluida','transferência externa exclui somente a conta vinculada');
check365($db->get('matriculas',(int)$remat['idmatricula'])['status']==='transferencia_externa','histórico acadêmico é preservado');

$next=$db->insert('periodos_letivos',['codigo'=>'M365-3','descricao'=>'Terceiro período','data_inicio'=>Input::today(),'data_fim'=>'2099-12-31']);
$last=$db->insert('turmas',['codperiodo'=>$next,'idcurso'=>$fixture['course'],'idturno'=>$fixture['shift'],'codigo'=>'M365-3','nome'=>'Terceira turma','capacidade'=>30]);
$returnEnrollment=$db->atomic(fn()=>$academic->placeInside($student,$next,$last,key365()));tick365();tick365();
check365(isset($GLOBALS['m365_users'][$remoteId])&&job365($person)['situacao']==='ativa','nova matrícula restaura a mesma conta recuperável');

$existing=createScholarshipContract($db,$fixture,'000020');$externalPerson=(int)$existing['codpessoa'];
$duplicate='55555555-5555-4555-8555-555555555555';
$GLOBALS['m365_users'][$duplicate]=['id'=>$duplicate,'userPrincipalName'=>'existente@aluno.example.test','userType'=>'Member'];
$db->update('pessoas',$externalPerson,['email'=>'existente@aluno.example.test']);
tick365();check365(job365($externalPerson)['situacao']==='conferir'&&job365($externalPerson)['idremoto']===null,'conta institucional preexistente não é apropriada');
transfer365((int)$existing['idmatricula']);tick365();check365(count($GLOBALS['m365_users'])===2&&count($GLOBALS['m365_deleted'])===0,'transferência de aluno sem conta gerenciada não produz exclusão remota');
$unlicensed=createScholarshipContract($db,$fixture,'000030');$GLOBALS['m365_available']=0;tick365();
check365(job365((int)$unlicensed['codpessoa'])['situacao']==='conferir'&&count($GLOBALS['m365_users'])===2,'falta de licença preserva a matrícula sem criar caixa órfã');

$automatic=createScholarshipContract($db,$fixture,'000035');
update_option(Settings::OPTION,array_replace(Settings::read(),['ativo'=>false]));
transfer365((int)$returnEnrollment['idmatricula']);
$bulkFixture=array_replace($fixture,['period'=>$otherPeriod,'class'=>$otherClass]);
$legacy=createScholarshipContract($db,$bulkFixture,'000040');$legacyPerson=(int)$legacy['codpessoa'];
$withEmail=createScholarshipContract($db,$bulkFixture,'000050');
$db->update('pessoas',(int)$withEmail['codpessoa'],['email'=>'aluno.antigo@aluno.example.test']);
$match=createScholarshipContract($db,$bulkFixture,'000060');$matchPerson=(int)$match['codpessoa'];
$unmanaged='44444444-4444-4444-4444-444444444444';
$GLOBALS['m365_users'][$unmanaged]=['id'=>$unmanaged,'userPrincipalName'=>'aluno.000060@aluno.example.test','userType'=>'Member'];
for($i=0;$i<50;$i++){
    $oldPerson=$db->insert('pessoas',['nome'=>'OUTRO ALUNO '.$i]);
    $oldStudent=$db->insert('alunos',['codpessoa'=>$oldPerson,'ra'=>'LOTE-'.$i]);
    $db->insert('matriculas',['idaluno'=>$oldStudent,'codperiodo'=>$otherPeriod,'idcurso'=>$fixture['course'],
        'idturma_atual'=>$otherClass,'data_matricula'=>Input::today(),'origem'=>'secretaria']);
}
$GLOBALS['m365_available']=624;
$before=count($GLOBALS['m365_calls']);
check365(count($service->dashboard(1)['periodos'])>=2&&$service->previewExisting($otherPeriod)['disponiveis']===53,'períodos e prévia ficam disponíveis com a integração desativada');
$GLOBALS['m365_home']='https://cloned.example.test';
try{
    $service->enqueueExisting(['codperiodo'=>$otherPeriod],key365());
    throw new RuntimeException('Cópia em outro domínio enfileirou alunos');
}catch(RuleViolation $e){check365(str_contains($e->getMessage(),'credencial deste site'),'enfileiramento exige a credencial do site autorizado');}
$GLOBALS['m365_home']=EDERP_M365_SITE_URL;
check365($service->previewExisting($otherPeriod)===['total'=>53,'na_fila'=>0,'com_email'=>1,'disponiveis'=>53,'limite'=>50],'prévia considera apenas matrículas abertas do período e identifica endereços institucionais');
$input=['codperiodo'=>$otherPeriod];$key=key365();$batch=$service->enqueueExisting($input,$key);
check365($batch['enfileirados']===50&&$batch['disponiveis']===3,'primeira solicitação manual inclui até 50 alunos com a automação desativada');
check365($service->enqueueExisting($input,$key)===$batch,'repetir a requisição retorna o mesmo lote');
check365($service->enqueueExisting($input,key365())['enfileirados']===3&&$service->enqueueExisting($input,key365())['enfileirados']===0,'lotes seguintes completam a fila sem duplicar');
check365(count($GLOBALS['m365_calls'])===$before&&job365($legacyPerson)['acao']==='incluir','lote cadastra somente intenções locais');
tick365();
check365(job365($legacyPerson)['situacao']==='caixa_pendente','worker processa o lote manual com a automação desativada');
check365(job365((int)$automatic['codpessoa'])['situacao']==='pendente'&&job365((int)$automatic['codpessoa'])['idremoto']===null,'criação automática pendente continua pausada');
check365(job365($person)['acao']==='excluir'&&job365($person)['situacao']==='pendente'&&isset($GLOBALS['m365_users'][$remoteId]),'transferência pendente mantém a conta com a automação desativada');
check365(job365((int)$withEmail['codpessoa'])['upn']==='aluno.antigo@aluno.example.test','endereço institucional já informado é mantido quando a conta ainda não existe');
check365(job365($matchPerson)['situacao']==='conferir'&&isset($GLOBALS['m365_users'][$unmanaged]),'endereço encontrado no Microsoft de aluno antigo exige conferência');
try{
    \EducacionalERP\Application\Coligadas::within(999,fn()=>$service->previewExisting($otherPeriod));
    throw new RuntimeException('Período de outra coligada permitido');
}catch(RuleViolation $e){check365(str_contains($e->getMessage(),'coligada'),'prévia rejeita período fora da coligada');}
update_option(Settings::OPTION,array_replace(Settings::read(),['ativo'=>true]));
$corrected=createScholarshipContract($db,$fixture,'000075');$correctedPerson=(int)$corrected['codpessoa'];
$job=job365($correctedPerson);
$db->query('UPDATE '.$db->table('microsoft365_contas')." SET tentar_apos='2099-01-01 00:00:00' WHERE idconta<>%d",[(int)$job['idconta']]);
$db->update('pessoas',$correctedPerson,['email'=>'existente@aluno.example.test']);
$service->process();
$job=job365($correctedPerson);
check365($job['acao']==='criar'&&$job['situacao']==='conferir'&&$job['upn']===null&&$job['idremoto']===null,
    'criação da matrícula bloqueia endereço realmente existente sem reservar a conta de outra pessoa');
$row=array_column($service->dashboard(1)['items'],null,'idconta')[$job['idconta']];
check365((int)$row['idaluno']===(int)$corrected['idaluno'],'a fila identifica a ficha do aluno e continua exibindo o conflito');
$db->update('pessoas',$correctedPerson,['email'=>'corrigido@aluno.example.test']);
$service->retry((int)$job['idconta']);$service->process();
check365(job365($correctedPerson)['upn']==='corrigido@aluno.example.test'&&job365($correctedPerson)['idremoto']&&
    isset($GLOBALS['m365_users'][$duplicate]),'reprocessamento usa o endereço corrigido na ficha e preserva a conta preexistente');
echo "MICROSOFT365_OK\n";
