<?php
declare(strict_types=1);
namespace EducacionalERP\Application;
use EducacionalERP\Domain\{Store,Input,Money,RuleViolation};
use EducacionalERP\Infrastructure\Educbank\{Settings,Client,ResponseError};
use EducacionalERP\Infrastructure\WordPress\Access;
final class EducbankIntegration
{
    private const WAITING_ENROLLMENT='Aguardando a matrícula ser sincronizada no Educbank.';
    public function __construct(private Store $db){}
    public function settings():array{return ['configuracao'=>Settings::publicData(Coligadas::current()),'programas'=>Settings::PROGRAMS,'planos'=>Settings::PLANS,'retorno'=>\EducacionalERP\Infrastructure\Educbank\ReturnSettings::publicData(Coligadas::current(),Settings::read(Coligadas::current()))];}
    public function save(array $d):array{$result=Settings::save($this->db,$d);EducbankOutbox::refresh($this->db,Coligadas::current());return $result;}
    public function mappings(int $period):array
    {
        Access::requireAdmin();$company=Coligadas::current();$periods=$this->db->rows('SELECT codperiodo,codigo,descricao,data_inicio FROM '.$this->db->table('periodos_letivos').' WHERE codcoligada=%d ORDER BY data_inicio DESC',[$company]);
        if($period&&(int)$this->db->get('periodos_letivos',$period)['codcoligada']!==$company)throw new RuleViolation('Período de outra coligada.');
        return ['periodos'=>$periods,'turmas'=>$period?$this->db->rows('SELECT t.idturma,t.nome,t.codperiodo,c.nome AS curso FROM '.$this->db->table('turmas').' t JOIN '.$this->db->table('cursos').' c ON c.idcurso=t.idcurso WHERE t.codcoligada=%d AND t.codperiodo=%d ORDER BY c.nome,t.nome',[$company,$period]):[]];
    }
    private function scope(array $s,int $company):array{return [$company,$s['ambiente'],Settings::scope($s)['tenant']];}
    private function queueLock(array $scope):string
    {
        return 'ederp_educbank_'.substr(hash('sha256',implode('|',$scope)),0,35);
    }

    private const QUEUE_ORDER="CASE WHEN q.tipo='matricula' THEN 0 ELSE 1 END,q.prioridade DESC,q.idintegracao";

    public function listing(int $page=1,string $status='',string $search=''):array
    {
        Access::requireAdmin();$company=Coligadas::current();$scope=$this->scope(Settings::read($company),$company);$args=$scope;
        $where='q.codcoligada=%d AND q.ambiente=%s AND q.tenant=%s';
        if($status==='pausado')$where.=' AND q.pausado=1';
        elseif($status!==''){
            if(!in_array($status,['pendente','sincronizado','erro','revisao','ignorado',EducbankOutbox::WAITING_SIGNATURE],true))throw new RuleViolation('Filtro inválido.');
            $where.=' AND q.status=%s';$args[]=$status;
        }
        if(trim($search)!==''){
            $term='%'.strtr(Input::text($search,80),['!'=>'!!','_'=>'!_','%'=>'!%']).'%';
            $where.=" AND (p.nome LIKE %s ESCAPE '!' OR a.ra=%s OR q.external_id=%s)";
            array_push($args,$term,trim($search),trim($search));
        }
        $page=max(1,min(100000,$page));$q=$this->db->table('educbank_fila');
        $from="$q q JOIN ".$this->db->table('matriculas').' m ON m.idmatricula=q.idmatricula JOIN '.$this->db->table('alunos').' a ON a.idaluno=m.idaluno JOIN '.$this->db->table('pessoas').' p ON p.codpessoa=a.codpessoa';
        $total=(int)$this->db->row("SELECT COUNT(*) AS n FROM $from WHERE $where",$args)['n'];$args[]=($page-1)*20;
        $order="CASE WHEN q.pausado=0 AND q.status IN ('pendente','erro') THEN 0 ELSE 1 END,".self::QUEUE_ORDER;
        $rows=$this->db->rows("SELECT q.*,a.idaluno,a.ra,p.nome AS aluno,l.status AS situacao_lancamento FROM $from LEFT JOIN ".$this->db->table('lancamentos')." l ON l.idlancamento=q.idlancamento WHERE $where ORDER BY $order LIMIT 20 OFFSET %d",$args);
        return ['items'=>$rows,'total'=>$total,'page'=>$page,'pausada'=>(bool)get_option($this->queueLock($scope).'_pausada',false)];
    }

    private function scopedJob(int $id,array $scope,bool $forUpdate=false):array
    {
        $job=$this->db->get('educbank_fila',$id,$forUpdate);
        if($scope!==[(int)$job['codcoligada'],$job['ambiente'],$job['tenant']])throw new RuleViolation('Registro de outra coligada ou ambiente.');
        return $job;
    }

    private function controlScope(callable $work):array
    {
        Access::requireAdmin();$company=Coligadas::current();$scope=$this->scope(Settings::read($company),$company);
        $lock=$this->queueLock($scope);
        if((int)($this->db->row('SELECT GET_LOCK(%s,0) AS acquired',[$lock])['acquired']??0)!==1)
            throw new RuleViolation('A fila está processando um lote. Tente novamente ao concluir.');
        try{return $work($scope,$lock);}
        finally{$this->db->row('SELECT RELEASE_LOCK(%s) AS released',[$lock]);}
    }

    public function controlQueue(array $data):array
    {
        $pause=match($data['acao']??null){'pausar'=>true,'retomar'=>false,default=>throw new RuleViolation('Ação inválida.')};
        return $this->controlScope(function(array $scope,string $lock)use($pause){
            $option=$lock.'_pausada';
            if((bool)get_option($option,false)!==$pause){
                update_option($option,$pause?1:0,false);
                if((bool)get_option($option,false)!==$pause)throw new RuleViolation('Não foi possível alterar a pausa da fila.');
            }
            return ['pausada'=>$pause];
        });
    }

    public function control(int $id,array $data):array
    {
        $action=$data['acao']??'';
        $change=match($action){
            'pausar'=>['pausado'=>1],'retomar'=>['pausado'=>0],
            'priorizar'=>['prioridade'=>1],'prioridade_normal'=>['prioridade'=>0],
            default=>throw new RuleViolation('Ação inválida.'),
        };
        return $this->controlScope(fn(array $scope)=>$this->db->atomic(function()use($id,$scope,$change,$action){
            $job=$this->scopedJob($id,$scope,true);
            $field=array_key_first($change);
            if((int)$job[$field]!==$change[$field]){
                $this->db->update('educbank_fila',$id,$change);
                $this->log($job,$action,$change);
            }
            return $change;
        }));
    }

    public function history(int $id,int $page=1):array
    {
        Access::requireAdmin();$company=Coligadas::current();
        $this->scopedJob($id,$this->scope(Settings::read($company),$company));
        $table=$this->db->table('auditoria');
        $where="entidade='educbank_fila' AND entidade_id=%d AND codcoligada=%d";
        $page=max(1,min(100000,$page));
        $total=(int)$this->db->row("SELECT COUNT(*) AS n FROM $table WHERE $where",[$id,$company])['n'];
        $items=$this->db->rows("SELECT acao,ocorrido_em,ator_wp_user_id,depois_json FROM $table WHERE $where ORDER BY ocorrido_em DESC,idauditoria DESC LIMIT 20 OFFSET %d",[$id,$company,($page-1)*20]);
        foreach($items as &$entry){
            $entry['dados']=json_decode($entry['depois_json'],true);
            $actor=(int)$entry['ator_wp_user_id'];
            $entry['autor']=$actor?(get_userdata($actor)->display_name??'Usuário #'.$actor):'Sistema';
            unset($entry['depois_json'],$entry['ator_wp_user_id']);
        }
        unset($entry);
        return ['items'=>$items,'total'=>$total,'page'=>$page];
    }

    private function log(array $job,string $action,array $detail):void
    {
        $this->db->audit('educbank_fila',(int)$job['idintegracao'],$action,null,$detail,'');
    }
    public function test():array
    {
        Access::requireAdmin();$s=Settings::read(Coligadas::current());$client=new Client($s);
        foreach(['/enrollment'=>'showCanceledEnrollments','/invoice'=>'showCanceledInvoices'] as $path=>$flag){$result=$client->request('GET',$path,null,['maxResultCount'=>1,$flag=>true]);if(!array_key_exists('items',$result)||(!is_array($result['items'])&&$result['items']!==null)||!isset($result['totalCount']))throw new RuleViolation('Educbank não confirmou uma lista válida ao consultar '.($path==='/invoice'?'faturas':'matrículas').'.');}
        return ['conectado'=>true,'ambiente'=>$s['ambiente'],'consultas'=>['matriculas'=>true,'faturas'=>true]];
    }
    public function backlog(array $d,string $key):array
    {
        Access::requireAdmin();$period=Input::id($d['codperiodo']??null);$cursor=max(0,(int)($d['cursor']??0));$company=Coligadas::current();
        if((int)$this->db->get('periodos_letivos',$period)['codcoligada']!==$company)throw new RuleViolation('Período de outra coligada.');if(!Settings::read($company)['ativo'])throw new RuleViolation('Ative a integração desta coligada antes de enfileirar.');
        return $this->db->atomic(fn()=>(new Operations($this->db))->run($key,'educbank_enfileirar',$d,function()use($period,$cursor,$company){
            $rows=$this->db->rows('SELECT idmatricula FROM '.$this->db->table('matriculas').' WHERE codcoligada=%d AND codperiodo=%d AND excluido_em IS NULL AND idmatricula>%d ORDER BY idmatricula LIMIT 21',[$company,$period,$cursor]);$more=count($rows)>20;$rows=array_slice($rows,0,20);$outbox=new EducbankOutbox($this->db);foreach($rows as $r)$outbox->enrollment((int)$r['idmatricula'],true);return ['enfileiradas'=>count($rows),'proximo_cursor'=>$more?(int)end($rows)['idmatricula']:null];
        }));
    }
    public function retry(int $id):array
    {
        return $this->controlScope(fn(array $scope)=>$this->db->atomic(function()use($id,$scope){
            $job=$this->scopedJob($id,$scope,true);
            if(EnrollmentDeletion::excludedJob($this->db,$job)){EnrollmentDeletion::ignoreJob($this->db,$job);return ['ignorado'=>true,'motivo'=>'matricula_excluida'];}
            if(FinancialDeletion::excludedJob($this->db,$job)){FinancialDeletion::ignoreJob($this->db,$job);return ['ignorado'=>true,'motivo'=>'lancamento_excluido'];}
            $this->db->update('educbank_fila',$id,['status'=>'pendente','proxima_tentativa'=>null,'erro'=>null,'tentativas'=>0,'geracao'=>(int)$job['geracao']+1]);
            $this->log($job,'reprocessar',['status'=>'pendente']);
            return ['enfileirado'=>true,'pausado'=>(bool)$job['pausado']];
        }));
    }
    /** May be called by WP-Cron; authenticated admin checks live at the REST boundary. */
    public function process(int $company,int $limit=3):array
    {
        $s=Settings::read($company);if(!$s['ativo']||!(int)$this->db->get('coligadas',$company)['ativo'])return ['processados'=>0,'desativado'=>true];$scope=$this->scope($s,$company);$lock=$this->queueLock($scope);
        if((int)($this->db->row('SELECT GET_LOCK(%s,0) AS acquired',[$lock])['acquired']??0)!==1)return ['processados'=>0,'ocupado'=>true];
        $count=0;$start=microtime(true);try{
            if(get_option($lock.'_pausada',false))return ['processados'=>0,'pausada'=>true];
            $invitationUpgrade=$lock.'_liberar_envios_confirmados';
            if(!get_option($invitationUpgrade,false)){
                (new EducbankOutbox($this->db))->requeuePreviouslySent($scope);
                update_option($invitationUpgrade,true,false);
            }
            $q=$this->db->table('educbank_fila');$args=$scope;$args[]=gmdate('Y-m-d H:i:s');$args[]=max(1,min(10,$limit));
            $rows=$this->db->rows("SELECT q.idintegracao FROM $q q WHERE q.codcoligada=%d AND q.ambiente=%s AND q.tenant=%s AND q.pausado=0
                AND q.status IN ('pendente','erro') AND (q.proxima_tentativa IS NULL OR q.proxima_tentativa<=%s) ORDER BY ".self::QUEUE_ORDER.' LIMIT %d',$args);
            foreach($rows as $row){
                if($count&&microtime(true)-$start>20)break;
                $job=$this->db->get('educbank_fila',(int)$row['idintegracao']);
                if((int)$job['pausado']||!in_array($job['status'],['pendente','erro'],true))continue;
                Coligadas::within($company,fn()=>$this->attempt($job,$s));
                $count++;
            }
        }finally{$this->db->row('SELECT RELEASE_LOCK(%s) AS released',[$lock]);}return ['processados'=>$count];
    }
    private function attempt(array $job,array $settings):void
    {
        $id=(int)$job['idintegracao'];$attempt=(int)$job['tentativas']+1;
        $this->db->update('educbank_fila',$id,['tentativas'=>$attempt]);
        $this->log($job,'tentar',['tentativa'=>$attempt,'status'=>$job['status']]);
        $error=null;
        try{$this->work($job,$settings);}
        catch(RuleViolation $e){
            $error=ResponseError::clip($e->getMessage());
            $this->db->update('educbank_fila',$id,['status'=>$attempt>=8?'revisao':'erro','erro'=>$error,
                'proxima_tentativa'=>$attempt>=8?null:gmdate('Y-m-d H:i:s',time()+min(3600,60*(2**min(6,$attempt-1))))]);
            $this->preserveNewer($job);
        }
        catch(\Throwable $e){
            $error='Falha interna na integração. Consulte o diagnóstico do ERP e reprocesse.';
            $this->db->update('educbank_fila',$id,['status'=>'revisao','erro'=>$error,'proxima_tentativa'=>null]);
            $this->preserveNewer($job);
        }
        $done=$this->db->get('educbank_fila',$id);
        $this->log($job,'resultado',['tentativa'=>$attempt,'status'=>$done['status'],'status_remoto'=>$done['status_remoto'],
            'detalhe'=>$error??$done['erro']]);
    }

    private function ignored(array $job):bool
    {
        if(EnrollmentDeletion::excludedJob($this->db,$job)){EnrollmentDeletion::ignoreJob($this->db,$job);return true;}
        if(FinancialDeletion::excludedJob($this->db,$job)){FinancialDeletion::ignoreJob($this->db,$job);return true;}
        return false;
    }
    private function preserveNewer(array $job):void
    {
        if($this->ignored($job))return;
        $this->db->query('UPDATE '.$this->db->table('educbank_fila')." SET status='pendente',proxima_tentativa=NULL WHERE idintegracao=%d AND geracao>%d",[(int)$job['idintegracao'],(int)$job['geracao']]);
    }
    private function finish(array $job,string $status,array $extra=[]):void
    {
        if($this->ignored($job))return;
        $id=(int)$job['idintegracao'];$this->db->update('educbank_fila',$id,$extra+['erro'=>null,'proxima_tentativa'=>null,'sincronizado_em'=>gmdate('Y-m-d H:i:s')]);
        // A concurrent edit must remain pending, even when an older HTTP request succeeds.
        $this->db->query('UPDATE '.$this->db->table('educbank_fila')." SET status=CASE WHEN geracao=%d THEN %s ELSE 'pendente' END WHERE idintegracao=%d",[(int)$job['geracao'],$status,$id]);
        if($status==='sincronizado'&&$job['tipo']==='matricula'&&$this->db->get('educbank_fila',$id)['status']==='sincronizado'){
            // Dependency waits are not invoice failures. Resume only those exact waits.
            $this->db->query('UPDATE '.$this->db->table('educbank_fila')." SET status='pendente',proxima_tentativa=NULL,erro=NULL,tentativas=0,geracao=geracao+1,versao=versao+1 WHERE codcoligada=%d AND ambiente=%s AND tenant=%s AND idmatricula=%d AND tipo='fatura' AND status IN ('erro','revisao') AND erro=%s",[$job['codcoligada'],$job['ambiente'],$job['tenant'],$job['idmatricula'],self::WAITING_ENROLLMENT]);
        }
    }
    private function remember(array &$job,string $id):void{$job['idremoto']=Client::uuid($id);$this->db->update('educbank_fila',(int)$job['idintegracao'],['idremoto'=>$job['idremoto']]);}
    private function path(array $job):string{return $job['tipo']==='matricula'?'/enrollment':'/invoice';}
    /** A postal lookup failure concerns the payer, not the student's address or API token. */
    private function send(Client $client,string $method,string $path,array $payload,array $payer,string $environment):array
    {
        try{return $client->request($method,$path,$payload);}
        catch(RuleViolation $e){
            if(!preg_match('/\bCEP\b|\bzipCode\b/iu',$e->getMessage()))throw $e;
            $code=ResponseError::clip(trim(strip_tags((string)($payer['codigo_pessoa']??''))),80);
            $person=$code!==''?'código '.$code:'ID pessoa '.(int)$payer['codpessoa'];
            $hint='Responsável financeiro: '.$person.'. Campo CEP em Pessoas > Endereço. Confira nos Correios; se correto, peça ao Educbank a revisão da base de CEPs em '.($environment==='sandbox'?'sandbox':'produção').'.';
            $message=$e->getMessage();$limit=480-strlen($hint)-3;
            if(strlen($message)>$limit)$message=ResponseError::clip($message,$limit-3).'...';
            throw new RuleViolation($message.' | '.$hint,0,$e);
        }
    }
    private function find(array &$job,Client $client,?array $payload):?array
    {
        if($job['idremoto']){
            $r=$client->request('GET',$this->path($job).'/'.Client::uuid($job['idremoto']));if((string)($r['externalId']??'')!==$job['external_id'])throw new RuleViolation('Identificador externo divergente no Educbank. Confira o vínculo antes de continuar.');return $r;
        }
        $params=['externalId'=>$job['external_id'],'maxResultCount'=>100,$job['tipo']==='matricula'?'showCanceledEnrollments':'showCanceledInvoices'=>true];
        $list=$client->request('GET',$this->path($job),null,$params);if(array_key_exists('items',$list)&&$list['items']===null&&(int)($list['totalCount']??-1)===0)$list['items']=[];
        if(!array_key_exists('items',$list)||!is_array($list['items'])||!isset($list['totalCount'])||(int)$list['totalCount']>100)throw new RuleViolation('Consulta Educbank incompleta. Não foi criada outra cobrança.');
        $matches=array_values(array_filter($list['items'],fn($r)=>(string)($r['externalId']??'')===$job['external_id']));
        if(!$matches)return null;if(count($matches)!==1)throw new RuleViolation('Mais de um registro Educbank usa este identificador externo. Confira os vínculos.');$found=$matches[0];
        $expected=$job['identidade_hash']?:($payload?EducbankPayload::identity($job['tipo'],$payload):'');$ra='';
        if($job['tipo']==='fatura'){$m=$this->db->get('matriculas',(int)$job['idmatricula']);$ra=(string)$this->db->get('alunos',(int)$m['idaluno'])['ra'];}
        if($expected===''||!EducbankPayload::matchesIdentity($job['tipo'],$expected,$found,$ra,(string)$job['idmatricula']))throw new RuleViolation('Identificador externo já pertence a dados diferentes no Educbank. Vínculo não foi reaproveitado.');
        $this->remember($job,$found['id']??'');return $found;
    }
    private function work(array $job,array $s):void
    {
        if($this->ignored($job))return;
        $m=$this->db->get('matriculas',(int)$job['idmatricula']);
        $outbox=new EducbankOutbox($this->db);
        if($job['tipo']==='matricula'&&in_array($m['status'],['cancelada','transferencia_externa'],true)){$this->finish($job,($job['idremoto']||$job['identidade_hash'])?'revisao':'ignorado',['erro'=>($job['idremoto']||$job['identidade_hash'])?'Matrícula encerrada no ERP. Confira a situação acadêmica no Educbank; cancelamentos de faturas são enviados separadamente.':null]);return;}
        if($job['tipo']==='matricula'){
            $contracts=$outbox->eligibleContracts((int)$m['idmatricula']);
            if(\EducacionalERP\Domain\EnrollmentStatus::open($m['status'])){
                foreach($contracts as $contract){
                    if((int)$contract['parcelas_geradas'])continue;
                    (new AcademicService($this->db,new Operations($this->db)))->generateEducbankInstallments((int)$contract['idcontrato']);
                }
            }
            if($this->skipScholarship($outbox,$job,$m))return;
            if(!$job['idremoto']&&!$contracts){$this->finish($job,EducbankOutbox::WAITING_SIGNATURE);return;}
        }
        $client=new Client($s);$builder=new EducbankPayload($this->db);
        if($job['tipo']==='fatura'){
            $title=$this->db->get('lancamentos',(int)$job['idlancamento']);$cancel=$title['status']==='cancelado'||Money::cents($title['valor_liquido'])===0;
            // An existing remote invoice may still need the normal cancellation for a zeroed installment.
            if((!$cancel||(!$job['idremoto']&&!$job['identidade_hash']))&&$this->skipScholarship($outbox,$job,$m))return;
            if($cancel){
                $this->cancelInvoice($job,$client,$title,$m);
                return;
            }
            $part=$this->db->get('parcelas',(int)$title['idparcela']);
            $contract=$this->db->get('contratos',(int)$part['idcontrato']);
            if(!$job['idremoto']&&!$outbox->canSendContract($contract)){$this->finish($job,EducbankOutbox::WAITING_SIGNATURE);return;}
            if(Money::cents($title['valor_baixa'])>0&&!$job['idremoto']&&!$job['identidade_hash']){$this->finish($job,$title['status']==='quitado'?'ignorado':'revisao',['erro'=>'Lançamento com baixa local. Não foi criada nova cobrança.']);return;}
            if(in_array($m['status'],['cancelada','transferencia_externa'],true)&&!$job['idremoto']&&!$job['identidade_hash']){$this->finish($job,'revisao',['erro'=>'Matrícula encerrada: confira os débitos anteriores antes de enviar novas faturas.']);return;}
            if(!empty($contract['idcontrato_substituido'])&&ContractRescheduling::previousInvoicesOpen($this->db,(int)$contract['idcontrato_substituido'],$job)){
                $this->finish($job,'pendente',['erro'=>'Aguardando o Educbank confirmar o cancelamento das faturas do contrato anterior.',
                    'proxima_tentativa'=>gmdate('Y-m-d H:i:s',time()+300)]);
                return;
            }
            $enrollment=$this->db->row('SELECT * FROM '.$this->db->table('educbank_fila')." WHERE codcoligada=%d AND ambiente=%s AND tenant=%s AND tipo='matricula' AND idlocal=%d",[$job['codcoligada'],$job['ambiente'],$job['tenant'],$job['idmatricula']]);
            if(!$enrollment||!$enrollment['idremoto']||$enrollment['status']!=='sincronizado')throw new RuleViolation(self::WAITING_ENROLLMENT);
        }
        if($job['tipo']==='fatura'&&$job['idremoto']&&Money::cents($title['valor_baixa'])>0&&\EducacionalERP\Infrastructure\Educbank\ReturnSettings::read((int)$job['codcoligada'],$job['ambiente'])['ativo']){
            $known=$this->find($job,$client,null);if(($known['state']??'')==='Paid'){(new EducbankReturns($this->db))->consume($job,$known,'envio');$this->finish($job,'sincronizado',['status_remoto'=>'Paid']);return;}
        }
        $context=$builder->context((int)$job['idmatricula'],$s);$payload=$job['tipo']==='matricula'?$builder->enrollment($context):$builder->invoice($context,$title,$enrollment['idremoto'],$s);$hash=EducbankPayload::syncHash($job['tipo'],$payload);
        // Accept previous hashes too, promoting them without another request for unchanged content.
        if($job['idremoto']&&in_array($job['hash_sincronizado'],[$hash,hash('sha256',wp_json_encode($payload))],true)){$this->finish($job,'sincronizado',['hash_sincronizado'=>$hash]);return;}
        $remote=$this->find($job,$client,$payload);
        if($remote){
            $document=preg_replace('/\D/','',(string)($remote[$job['tipo']==='matricula'?'companyDocument':'companyCnpj']??''));
            if($document!==$context['cnpj'])throw new RuleViolation('CNPJ do vínculo Educbank difere da coligada. É necessária conferência antes de alterar.');
            if($job['tipo']==='matricula'&&((int)($remote['academicYear']??0)!==(int)$context['year']['ano']||(int)($remote['term']??1)!==(int)($context['year']['semestre']??1)))throw new RuleViolation('Ano/semestre diverge da matrícula já criada no Educbank. Confira o mapeamento; não foi criada outra matrícula.');
            if($job['tipo']==='fatura'&&($remote['state']??'')==='Paid'&&\EducacionalERP\Infrastructure\Educbank\ReturnSettings::read((int)$job['codcoligada'],$job['ambiente'])['ativo']){(new EducbankReturns($this->db))->consume($job,$remote,'envio');$this->finish($job,'sincronizado',['status_remoto'=>'Paid']);return;}
            if($job['tipo']==='fatura'&&in_array($remote['state']??'',['Paid','Canceled'],true))throw new RuleViolation('Fatura paga ou cancelada no Educbank. Concilie antes de alterar.');
            if($job['tipo']==='matricula'&&in_array($remote['enrollmentStatus']??'',['Canceled','Evaded'],true))throw new RuleViolation('Matrícula cancelada/evadida no Educbank. Confira antes de alterar.');
            $update=$payload;if($job['tipo']==='matricula')$update=array_intersect_key($payload,array_flip(['student','academicClassName','academicProgram','guardians']));
            else $update=EducbankPayload::invoiceUpdate($payload,$remote);
            if($this->ignored($job)||$this->skipScholarship($outbox,$job,$m)||($job['tipo']==='fatura'&&!$this->currentGeneration($job)))return;
            $remote=$this->send($client,'PUT',$this->path($job).'/'.$job['idremoto'],$update,$context['rf'],$s['ambiente']);
        }else{
            // Recheck eligibility before creating anything, in case the invitation expired or was cancelled during lookup.
            $eligible=$job['tipo']==='matricula'
                ?$outbox->eligibleContracts((int)$m['idmatricula'])!==[]
                :$outbox->canSendContract($this->db->get('contratos',(int)$contract['idcontrato']));
            if(!$eligible){$this->finish($job,EducbankOutbox::WAITING_SIGNATURE);return;}
            // Persist before HTTP: a timeout or crash is recovered by GET externalId, never a blind POST.
            if($this->skipScholarship($outbox,$job,$m))return;
            $identity=EducbankPayload::identity($job['tipo'],$payload);
            if($job['tipo']==='fatura'){
                $this->db->query('UPDATE '.$this->db->table('educbank_fila').' SET identidade_hash=%s WHERE idintegracao=%d AND geracao=%d',[$identity,(int)$job['idintegracao'],(int)$job['geracao']]);
            }else $this->db->update('educbank_fila',(int)$job['idintegracao'],['identidade_hash'=>$identity]);
            if($this->ignored($job)||($job['tipo']==='fatura'&&!$this->currentGeneration($job)))return;
            $remote=$this->send($client,'POST',$this->path($job),$payload,$context['rf'],$s['ambiente']);$this->remember($job,$remote['id']??'');
        }
        if(!empty($remote['errors']))throw new RuleViolation('Educbank criou o registro com pendências. Confira o produto e os dados na plataforma.');
        $url=$remote['url']??null;if(!is_string($url)||!preg_match('~^https://[^\s<>]+$~D',$url))$url=null;
        $this->finish($job,'sincronizado',['hash_sincronizado'=>$hash,'status_remoto'=>$remote['state']??$remote['enrollmentStatus']??null,'url_fatura'=>$url]);
    }

    private function currentGeneration(array $job):bool
    {
        return (int)$this->db->get('educbank_fila',(int)$job['idintegracao'])['geracao']===(int)$job['geracao'];
    }

    private function cancelInvoice(array $job,Client $client,array $title,array $enrollment):void
    {
        if(!$job['idremoto']&&!$job['identidade_hash']){
            $this->finish($job,'ignorado');
            return;
        }
        $remote=$this->find($job,$client,null);
        if(!$remote)throw new RuleViolation('Criação anterior sem confirmação. Aguardando localizar a fatura no Educbank para cancelar.');
        $cnpj=preg_replace('/\\D/','',(string)$this->db->get('coligadas',(int)$job['codcoligada'])['cnpj']);
        if(strlen($cnpj)!==14||preg_replace('/\\D/','',(string)($remote['companyCnpj']??''))!==$cnpj)
            throw new RuleViolation('CNPJ da fatura difere da coligada. Confira o vínculo antes de cancelar.');
        if(($remote['state']??'')==='Paid'){
            if($title['status']!=='cancelado')throw new RuleViolation('A fatura foi paga no Educbank. Concilie o pagamento antes de cancelar.');
            $this->finish($job,'revisao',['status_remoto'=>'Paid','erro'=>'Fatura paga no Educbank. Confira a conciliação do pagamento.']);
            return;
        }
        if($this->ignored($job)||!$this->currentGeneration($job))return;
        if(($remote['state']??'')!=='Canceled'){
            $closed=in_array($enrollment['status'],['cancelada','transferencia_externa'],true);
            $remote=$client->request('POST','/invoice/'.$job['idremoto'].'/cancel',[
                'reasonCancellation'=>$title['status']==='cancelado'&&$closed?'EnrollmentCanceled':'Other',
                'comment'=>'Cancelamento de lançamento solicitado pelo ERP.',
            ]);
            if(($remote['state']??'')!=='Canceled')$remote=$this->find($job,$client,null);
            if(($remote['state']??'')!=='Canceled')throw new RuleViolation('O Educbank ainda não confirmou o cancelamento da fatura.');
        }
        $this->finish($job,'sincronizado',['status_remoto'=>'Canceled','url_fatura'=>null]);
    }

    private function skipScholarship(EducbankOutbox $outbox,array $job,array $enrollment):bool
    {
        $title=$job['tipo']==='fatura'?(int)$job['idlancamento']:null;
        if(!$outbox->excludedByScholarship($enrollment,$title))return false;
        $this->db->query('UPDATE '.$this->db->table('educbank_fila')." SET status='ignorado',erro=%s,proxima_tentativa=NULL,versao=versao+1
            WHERE idintegracao=%d AND geracao=%d",[EducbankOutbox::FULL_SCHOLARSHIP,(int)$job['idintegracao'],(int)$job['geracao']]);
        return true;
    }
}
