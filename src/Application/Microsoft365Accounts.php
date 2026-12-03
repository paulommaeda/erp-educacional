<?php
declare(strict_types=1);
namespace EducacionalERP\Application;

use EducacionalERP\Domain\{EnrollmentStatus,Input,RuleViolation,Store};
use EducacionalERP\Infrastructure\Database\Installer;
use EducacionalERP\Infrastructure\Microsoft365\{Client,InitialPassword,Settings};
use EducacionalERP\Infrastructure\WordPress\Access;

final class Microsoft365Accounts
{
    private const TABLE='microsoft365_contas';
    public const BACKFILL_SIZE=50;
    private const STATUS=['pendente'=>'Pendente','caixa_pendente'=>'Aguardando caixa de e-mail','ativa'=>'Criada',
        'excluida'=>'Excluída','conferir'=>'Conferir','dispensada'=>'Sem conta criada'];

    public function __construct(private Store $db){}

    public static function available():bool
    {
        return get_option('ederp_schema_version')===Installer::VERSION&&!get_option('ederp_schema_error');
    }

    public static function register(Store $db):void
    {
        add_action('init',static function(){
            if(self::available()&&Settings::ready()&&!wp_next_scheduled(Settings::HOOK))wp_schedule_event(time()+60,'ederp_m365_five_minutes',Settings::HOOK);
        });
        add_filter('cron_schedules',static function($schedules){$schedules['ederp_m365_five_minutes']=['interval'=>300,'display'=>'ERP: Microsoft 365 a cada cinco minutos'];return $schedules;});
        add_action(Settings::HOOK,static function()use($db){try{(new self($db))->process();}catch(RuleViolation){}});
    }

    public function enqueue(int $student,bool $transfer=false):void
    {
        if(!self::available()||!Settings::bound())return;
        $s=Settings::read();
        if($s['tenant']===''||(!$transfer&&!$s['ativo']))return;
        $studentRow=$this->db->get('alunos',$student);
        $this->enqueuePerson((int)$studentRow['codpessoa'],$s['tenant'],$transfer);
    }

    private function enqueuePerson(int $person,string $tenant,bool $transfer=false,bool $existing=false):bool
    {
        // Enrollment changes and this intent commit together. A shared person serializes two coligadas.
        $this->db->get('pessoas',$person,true);
        $table=$this->db->table(self::TABLE);
        $row=$this->db->row("SELECT * FROM $table WHERE tenant=%s AND codpessoa=%d FOR UPDATE",[$tenant,$person]);
        if(!$row){
            if($transfer)return false;
            $this->db->insert(self::TABLE,['tenant'=>$tenant,'codpessoa'=>$person,'marca'=>'ER'.bin2hex(random_bytes(7)),'acao'=>$existing?'incluir':'criar']);
            return true;
        }
        if($existing||(!$transfer&&($row['acao']==='incluir'||($row['acao']==='criar'&&$row['situacao']==='ativa'))))return false;
        $this->db->update(self::TABLE,(int)$row['idconta'],['acao'=>$transfer?'excluir':'criar','situacao'=>'pendente',
            'tentativas'=>0,'tentar_apos'=>null,'erro'=>null,'geracao'=>(int)$row['geracao']+1]);
        return true;
    }

    public function previewExisting(int $period):array
    {
        Access::requireAdmin();
        [$from,$scope,$institutional,$email]=$this->existingScope($period,Settings::read());
        $row=$this->db->row("SELECT COUNT(DISTINCT a.codpessoa) AS total,
            COUNT(DISTINCT CASE WHEN j.idconta IS NOT NULL THEN a.codpessoa END) AS na_fila,
            COUNT(DISTINCT CASE WHEN j.idconta IS NULL AND ($institutional) THEN a.codpessoa END) AS com_email".$from,[...$email,...$scope]);
        $counts=array_map('intval',$row);
        return $counts+['disponiveis'=>$counts['total']-$counts['na_fila'],'limite'=>self::BACKFILL_SIZE];
    }

    public function enqueueExisting(array $data,string $key):array
    {
        Access::requireAdmin();$period=Input::id($data['codperiodo']??null);
        return Settings::lock($this->db,fn()=>$this->db->atomic(fn()=>(new Operations($this->db))->run($key,'microsoft365_incluir_alunos',
            ['codperiodo'=>$period,'codcoligada'=>Coligadas::current()],function()use($period){
                $s=Settings::read();
                if(!Settings::ready())throw new RuleViolation('Configure a credencial deste site para enfileirar alunos.');
                [$from,$scope]=$this->existingScope($period,$s);
                $people=$this->db->rows('SELECT DISTINCT a.codpessoa'.$from.' AND j.idconta IS NULL ORDER BY a.codpessoa LIMIT %d',[...$scope,self::BACKFILL_SIZE]);
                $count=0;
                foreach($people as $person)if($this->enqueuePerson((int)$person['codpessoa'],$s['tenant'],false,true))$count++;
                return ['enfileirados'=>$count]+$this->previewExisting($period);
            })));
    }

    private function existingScope(int $period,array $settings):array
    {
        if(!self::available())throw new RuleViolation('Conclua a atualização do banco do ERP para consultar os alunos.');
        if($settings['tenant']==='')throw new RuleViolation('Salve a configuração do Microsoft 365 para consultar os alunos.');
        $company=Coligadas::current();
        $periods=$this->db->table('periodos_letivos');
        if(!$this->db->row("SELECT codperiodo FROM $periods WHERE codperiodo=%d AND codcoligada=%d AND data_fim >= %s",[$period,$company,Input::today()]))throw new RuleViolation('Selecione um período vigente da coligada.');
        $accounts=$this->db->table(self::TABLE);$people=$this->db->table('pessoas');$students=$this->db->table('alunos');$enrollments=$this->db->table('matriculas');
        $institutional="LOWER(COALESCE(p.email,'')) LIKE %s OR LOWER(COALESCE(p.email,'')) LIKE %s";
        $from=" FROM $students a JOIN $people p ON p.codpessoa=a.codpessoa
            LEFT JOIN $accounts j ON j.tenant=%s AND j.codpessoa=a.codpessoa
            WHERE a.codcoligada=%d AND a.ativo=1 AND p.ativo=1 AND EXISTS (SELECT 1 FROM $enrollments m WHERE m.idaluno=a.idaluno
            AND m.codcoligada=a.codcoligada AND m.codperiodo=%d AND m.excluido_em IS NULL AND m.status IN ".EnrollmentStatus::sql().')';
        $domain=$settings['dominio'];
        return [$from,[$settings['tenant'],$company,$period],$institutional,['%@'.$domain,'%@%.'.$domain]];
    }

    private function activeEnrollment(int $person):bool
    {
        $matriculas=$this->db->table('matriculas');$alunos=$this->db->table('alunos');$periodos=$this->db->table('periodos_letivos');
        return (bool)$this->db->row("SELECT m.idmatricula FROM $matriculas m JOIN $alunos a ON a.idaluno=m.idaluno
            JOIN $periodos p ON p.codperiodo=m.codperiodo WHERE a.codpessoa=%d AND a.ativo=1
            AND m.excluido_em IS NULL AND p.data_fim>=%s AND m.status IN ".EnrollmentStatus::sql().' LIMIT 1',[$person,Input::today()]);
    }

    public function statusFor(array $people):array
    {
        if(!$people||!self::available()||!Settings::bound())return [];
        $s=Settings::read();
        if($s['tenant']==='')return [];
        $slots=implode(',',array_fill(0,count($people),'%d'));
        $rows=$this->db->rows('SELECT codpessoa,upn,situacao FROM '.$this->db->table(self::TABLE)." WHERE tenant=%s AND codpessoa IN ($slots)",[$s['tenant'],...$people]);
        $result=[];
        foreach($rows as $row)$result[$row['codpessoa']]=['email'=>$row['upn'],'situacao'=>$row['situacao'],'rotulo'=>self::STATUS[$row['situacao']]??'Conferir'];
        return $result;
    }

    public function dashboard(int $page):array
    {
        Access::requireAdmin();$s=Settings::show();$table=$this->db->table(self::TABLE);$people=$this->db->table('pessoas');$students=$this->db->table('alunos');
        $page=max(1,min(100000,$page));
        $data=['configuracao'=>$s,'items'=>[],'total'=>0,'page'=>$page,'periodos'=>[],'periodo_atual'=>SchoolSettings::current()];
        if(!self::available())return $data;
        $data['periodos']=$this->db->rows('SELECT codperiodo,codigo,descricao FROM '.$this->db->table('periodos_letivos').
            ' WHERE codcoligada=%d AND data_fim >= %s ORDER BY data_inicio DESC,codperiodo DESC',[Coligadas::current(),Input::today()]);
        if(!Settings::bound()||$s['tenant']==='')return $data;
        $data['items']=$this->db->rows("SELECT j.idconta,p.nome,j.upn,j.situacao,j.acao,j.erro,j.aviso_status,
            (SELECT a.idaluno FROM $students a WHERE a.codpessoa=j.codpessoa
             ORDER BY CASE WHEN a.codcoligada=%d THEN 0 ELSE 1 END,a.ativo DESC,a.idaluno LIMIT 1) AS idaluno
            FROM $table j JOIN $people p ON p.codpessoa=j.codpessoa
            WHERE j.tenant=%s ORDER BY j.atualizado_em DESC,j.idconta DESC LIMIT 20 OFFSET %d",[Coligadas::current(),$s['tenant'],($page-1)*20]);
        $data['total']=(int)$this->db->row("SELECT COUNT(*) AS n FROM $table WHERE tenant=%s",[$s['tenant']])['n'];
        foreach($data['items'] as &$item)if($item['situacao']==='ativa')$item['url_acesso']=Microsoft365Welcome::url((int)$item['idconta']);
        unset($item);
        $data['situacoes']=self::STATUS;
        return $data;
    }

    public function test():array
    {
        Access::requireAdmin();$result=(new Client(Settings::read()))->license();
        return ['disponiveis'=>$result['disponiveis']];
    }

    public function retry(int $id):array
    {
        Access::requireAdmin();
        return Settings::lock($this->db,function()use($id){
            $row=$this->db->get(self::TABLE,$id);
            if(!Settings::bound()||$row['tenant']!==Settings::read()['tenant']||$row['situacao']!=='conferir')throw new RuleViolation('Conta indisponível para reprocessamento.');
            $this->db->update(self::TABLE,$id,['situacao'=>'pendente','tentativas'=>0,'tentar_apos'=>null,'erro'=>null]);
            return ['reenfileirada'=>true];
        });
    }

    public function process():array
    {
        if(!self::available()||!Settings::ready())return ['processados'=>0];
        return Settings::lock($this->db,function(){
            $s=Settings::read();
            if($s['tenant']==='')return ['processados'=>0];
            $table=$this->db->table(self::TABLE);$client=new Client($s);$count=0;$deadline=microtime(true)+20;
            $manualOnly=$s['ativo']?'':" AND acao='incluir'";
            $rows=$this->db->rows("SELECT * FROM $table WHERE tenant=%s AND situacao IN ('pendente','caixa_pendente')$manualOnly
                AND (tentar_apos IS NULL OR tentar_apos<=%s) ORDER BY tentar_apos,idconta LIMIT 3",[$s['tenant'],gmdate('Y-m-d H:i:s')]);
            foreach($rows as $row){
                if(microtime(true)>$deadline)break;
                try{
                    if($row['acao']==='excluir')$this->deprovision($row,$client);
                    else $this->provision($row,$s,$client);
                }catch(RuleViolation $e){
                    $tries=(int)$row['tentativas']+1;$retry=$tries<8&&in_array($e->getCode(),[408,409,429,500,502,503,504],true);
                    $this->finish($row,$retry?'pendente':'conferir',$e->getMessage(),$retry?min(3600,60*2**$tries):null,$tries);
                }
                $count++;
            }
            if(microtime(true)<$deadline)(new Microsoft365Welcome($this->db))->process($s);
            return ['processados'=>$count];
        });
    }

    private function provision(array $row,array $settings,Client $client):void
    {
        $person=(int)$row['codpessoa'];
        if(!$this->current($row)||!$this->activeEnrollment($person)){
            $this->finish($row,'dispensada');return;
        }
        $p=$this->db->get('pessoas',$person);
        if(!$row['upn']){
            $domain=$settings['dominio'];$email=strtolower(trim((string)$p['email']));
            $row['upn']=$this->address($row,$p['nome'],$email,$domain,$client);
            $this->db->update(self::TABLE,(int)$row['idconta'],['upn'=>$row['upn']]);
        }
        $remote=$client->user($row['idremoto']?:$row['upn']);
        if(!$remote&&$row['idremoto']){
            if($row['tentativa_criacao_em']&&$row['tentativa_criacao_em']>gmdate('Y-m-d H:i:s',time()-600))throw new RuleViolation('A Microsoft ainda está publicando a conta criada.',503);
            if(!$row['excluido_em'])throw new RuleViolation('A conta vinculada deixou de aparecer no Microsoft 365. Confira o diretório.');
            if(!$this->current($row)||!$this->activeEnrollment($person))return;
            $restoring=$row['excluido_em']>gmdate('Y-m-d H:i:s',time()-30*86400);
            if($restoring)$this->db->update(self::TABLE,(int)$row['idconta'],['tentativa_criacao_em'=>gmdate('Y-m-d H:i:s')]);
            if($client->restore($row['idremoto'])){
                $this->finish($row,'pendente',null,120);return;
            }
            if($restoring)throw new RuleViolation('A Microsoft ainda não confirmou a recuperação da conta.',503);
            $row['idremoto']=null;
            $this->db->update(self::TABLE,(int)$row['idconta'],['idremoto'=>null]);
            $remote=$client->user($row['upn']);
        }
        if($remote)$this->verifyOwner($row,$remote);
        $license=$client->license();
        if(!$remote){
            if($row['tentativa_criacao_em']&&$row['tentativa_criacao_em']>gmdate('Y-m-d H:i:s',time()-600))throw new RuleViolation('Aguardando confirmação da tentativa anterior de criação.',503);
            if(!$license['disponiveis'])throw new RuleViolation('Sem licenças de estudante disponíveis.');
            if(!$this->current($row)||!$this->activeEnrollment($person))return;
            $password=$row['senha_inicial']?InitialPassword::decrypt($row['senha_inicial'],$row):InitialPassword::generate();
            $row['senha_inicial']??=InitialPassword::encrypt($password,$row);
            $this->db->update(self::TABLE,(int)$row['idconta'],['tentativa_criacao_em'=>gmdate('Y-m-d H:i:s'),
                'senha_inicial'=>$row['senha_inicial'],'acesso_expira_em'=>null,'aviso_status'=>null,'aviso_tentativas'=>0,'aviso_apos'=>null,'aviso_entregas'=>null]);
            $created=$client->create($p['nome'],$row['upn'],$row['marca'],$password);
            $row['idremoto']=Settings::uuid($created['id']??null);
            $this->db->update(self::TABLE,(int)$row['idconta'],['idremoto'=>$row['idremoto']]);
            $remote=$client->user($row['idremoto']);
            if(!$remote)throw new RuleViolation('A Microsoft ainda está publicando a conta criada.',503);
            $this->verifyOwner($row,$remote);
        }
        $id=Settings::uuid($remote['id']);
        $this->db->update(self::TABLE,(int)$row['idconta'],['idremoto'=>$id,'excluido_em'=>null,'tentativa_criacao_em'=>null]);
        if(!$this->current($row)||!$this->activeEnrollment($person))return;
        if(!in_array($license['id'],array_column($remote['assignedLicenses']??[],'skuId'),true)){
            if(!$license['disponiveis'])throw new RuleViolation('Conta criada. Aguardando licença de estudante disponível.');
            $client->assign($id,$license['id']);
        }
        $exchange=false;
        foreach($remote['assignedPlans']??[] as $plan){
            if(($plan['capabilityStatus']??'')==='Enabled'&&in_array($plan['servicePlanId']??'', $license['exchange'],true))$exchange=true;
        }
        if(!$exchange||strcasecmp((string)($remote['mail']??''),$row['upn'])!==0){
            $tries=(int)$row['tentativas']+1;
            $this->finish($row,$tries<30?'caixa_pendente':'conferir',$tries<30?null:'A Microsoft ainda não confirmou a caixa de e-mail.', $tries<30?300:null,$tries);return;
        }
        if(!empty($row['senha_inicial'])&&!$row['acesso_expira_em'])$this->db->update(self::TABLE,(int)$row['idconta'],[
            'acesso_expira_em'=>gmdate('Y-m-d H:i:s',time()+7*86400),'aviso_status'=>'pendente','aviso_apos'=>gmdate('Y-m-d H:i:s')]);
        $this->finish($row,'ativa');
    }

    private function address(array $row,string $name,string $email,string $domain,Client $client):string
    {
        $existing=$row['acao']==='incluir';
        $registered=str_ends_with($email,'@'.$domain);
        if($existing&&!$registered&&filter_var($email,FILTER_VALIDATE_EMAIL)&&$client->user($email))throw new RuleViolation('O e-mail cadastrado já tem uma conta no Microsoft 365. Confira essa conta antes de criar outro endereço.');
        if($registered){
            if(!filter_var($email,FILTER_VALIDATE_EMAIL)||!preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/D',strstr($email,'@',true)))throw new RuleViolation('O e-mail institucional cadastrado precisa de conferência.');
            $alias=strstr($email,'@',true);
        }else{
            $name=trim(preg_replace('/[^a-z0-9 ]/','',strtolower(remove_accents($name))));
            $parts=preg_split('/ +/',$name,-1,PREG_SPLIT_NO_EMPTY);
            if(!$parts)throw new RuleViolation('Informe o nome do aluno para gerar o e-mail.');
            $alias=count($parts)>1?substr($parts[0],0,28).'.'.substr(end($parts),0,28):substr($parts[0],0,57);
        }
        $upn=$alias.'@'.$domain;
        $known=$this->db->row('SELECT idconta FROM '.$this->db->table(self::TABLE).' WHERE tenant=%s AND upn=%s',[$row['tenant'],$upn]);
        $remote=$client->user($upn);
        if(($registered&&($remote||$known))||($existing&&$remote&&!$known))throw new RuleViolation('Já existe uma conta com este e-mail no Microsoft 365. Confira o cadastro antes de criar outro endereço.');
        if(!$remote&&!$known)return $upn;
        return substr($alias,0,48).'.'.strtolower(substr($row['marca'],2)).'@'.$domain;
    }

    private function deprovision(array $row,Client $client):void
    {
        $person=(int)$row['codpessoa'];
        if($this->activeEnrollment($person)){
            $this->changeToProvision($row);return;
        }
        if(!$row['upn']){$this->finish($row,'dispensada');return;}
        $remote=$client->user($row['idremoto']?:$row['upn']);
        if($remote){
            if(!$row['idremoto']&&($remote['employeeId']??'')!==$row['marca']){$this->finish($row,'dispensada');return;}
            $this->verifyOwner($row,$remote);
            $row['idremoto']=Settings::uuid($remote['id']);
            $this->db->update(self::TABLE,(int)$row['idconta'],['idremoto'=>$row['idremoto']]);
            if(!$this->current($row))return;
            if($this->activeEnrollment($person)){$this->changeToProvision($row);return;}
            $client->delete($row['idremoto']);
        }
        elseif($row['tentativa_criacao_em']&&$row['tentativa_criacao_em']>gmdate('Y-m-d H:i:s',time()-600))throw new RuleViolation('Aguardando confirmação da tentativa recente de criação antes de concluir a exclusão.',503);
        if($row['idremoto'])$this->db->update(self::TABLE,(int)$row['idconta'],['excluido_em'=>$remote?gmdate('Y-m-d H:i:s'):($row['excluido_em']?:gmdate('Y-m-d H:i:s')),'tentativa_criacao_em'=>null,'senha_inicial'=>null,'acesso_expira_em'=>null,'aviso_status'=>null]);
        $this->finish($row,$row['idremoto']?'excluida':'dispensada');
    }

    private function verifyOwner(array $row,array $remote):void
    {
        if(($remote['employeeId']??'')!==$row['marca']||($remote['userType']??'')!=='Member'
            ||strcasecmp((string)($remote['userPrincipalName']??''),$row['upn'])!==0
            ||($row['idremoto']&&Settings::uuid($remote['id']??null)!==$row['idremoto']))throw new RuleViolation('A conta encontrada não corresponde ao vínculo do ERP. Confira no Microsoft 365.');
    }

    private function changeToProvision(array $row):void
    {
        $this->db->query('UPDATE '.$this->db->table(self::TABLE)." SET acao='criar',situacao='pendente',tentar_apos=NULL,tentativas=0,erro=NULL WHERE idconta=%d AND geracao=%d",[(int)$row['idconta'],(int)$row['geracao']]);
    }

    private function current(array $row):bool
    {
        return (int)$this->db->get(self::TABLE,(int)$row['idconta'])['geracao']===(int)$row['geracao'];
    }

    private function finish(array $row,string $status,?string $error=null,?int $delay=null,int $tries=0):void
    {
        $next=$delay===null?'NULL':'%s';$args=[$status,$tries];if($delay!==null)$args[]=gmdate('Y-m-d H:i:s',time()+$delay);
        $this->db->query('UPDATE '.$this->db->table(self::TABLE)." SET situacao=%s,tentativas=%d,tentar_apos=$next,erro=NULLIF(%s,''),atualizado_em=UTC_TIMESTAMP(),versao=versao+1 WHERE idconta=%d AND geracao=%d",
            [...$args,$error??'',(int)$row['idconta'],(int)$row['geracao']]);
    }
}
