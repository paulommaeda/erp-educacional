<?php
declare(strict_types=1);
namespace EducacionalERP\Application;
use EducacionalERP\Domain\{ContractText,EnrollmentStatus,Store};
use EducacionalERP\Infrastructure\Educbank\Settings;
/** Durable intent in the same transaction as the ERP mutation. Never performs HTTP. */
final class EducbankOutbox
{
    public const WAITING_SIGNATURE='espera_assinatura';
    public const FULL_SCHOLARSHIP='Bolsa integral: matrícula ou parcela sem envio ao Educbank.';
    private const ACTIVE_CONTRACT="c.status='ativo' AND c.excluido_em IS NULL";
    private const COVERED_TOTAL='CAST(c.valor_liquido_total AS DECIMAL(15,2))=0 AND CAST(c.desconto_incondicional_total AS DECIMAL(15,2))>0';
    private static int $suspended=0;
    public function __construct(private Store $db){}
    public static function without(callable $work):mixed {self::$suspended++;try{return $work();}finally{self::$suspended--;}}
    /** Referral recalculations after an incoming settlement are new outbound changes, not payment echoes. */
    public static function allow(callable $work):mixed {$before=self::$suspended;self::$suspended=0;try{return $work();}finally{self::$suspended=$before;}}
    public static function changed(Store $db,string $table,int $id):void
    {
        if(self::$suspended)return;
        if(!in_array($table,['matriculas','lancamentos','contratos','pessoas','aluno_responsaveis','turmas','periodos_letivos'],true))return;
        if(get_option('ederp_schema_version')!==\EducacionalERP\Infrastructure\Database\Installer::VERSION)return;
        $self=new self($db);
        if($table==='matriculas'){$self->enrollment($id,true);return;}
        if($table==='lancamentos'){$self->invoice($id);return;}
        $m=$db->table('matriculas');$args=[$id];
        $where=match($table){
            'contratos'=>'m.idmatricula IN (SELECT idmatricula FROM '.$db->table('contratos').' WHERE idcontrato=%d)',
            'turmas'=>'m.idturma_atual=%d','periodos_letivos'=>'m.codperiodo=%d',
            'aluno_responsaveis'=>'m.idaluno IN (SELECT idaluno FROM '.$db->table('aluno_responsaveis').' WHERE idvinculo=%d)',
            'pessoas'=>'(m.idaluno IN (SELECT idaluno FROM '.$db->table('alunos').' WHERE codpessoa=%d) OR m.idaluno IN (SELECT idaluno FROM '.$db->table('aluno_responsaveis').' WHERE codpessoa_responsavel=%d))',
        };
        if($table==='pessoas')$args[]=$id;
        foreach($db->rows("SELECT m.idmatricula FROM $m m WHERE $where",$args) as $r)$self->enrollment((int)$r['idmatricula'],true);
    }
    public function enrollment(int $id,bool $invoices=false):void
    {
        $m=$this->db->get('matriculas',$id);if(!empty($m['excluido_em']))return;$s=Settings::read((int)$m['codcoligada']);if(!$s['ativo'])return;
        $full=$this->studentHasFullScholarship((int)$m['idaluno']);
        $contracts=$this->putEnrollment($m,$s,$full);
        if($invoices)foreach($this->titles('c.idmatricula',$id) as $row){
            if($row['status']==='cancelado')continue;
            $title=(int)$row['idlancamento'];
            $this->put($m,$s,'fatura',$title,$title,isset($contracts[$row['idcontrato']]),$full||(bool)$row['integral']);
        }
    }
    public function invoice(int $id):void
    {
        $r=$this->titles('l.idlancamento',$id)[0]??null;if(!$r)return;
        if($r['status']==='cancelado'){
            $this->queueCancellation($id);
            return;
        }
        $m=$this->db->get('matriculas',(int)$r['idmatricula']);if(!empty($m['excluido_em']))return;$s=Settings::read((int)$m['codcoligada']);if(!$s['ativo'])return;
        // A fresh bill always depends on the enrollment, including deferred renewal installments.
        $full=$this->studentHasFullScholarship((int)$m['idaluno']);
        $contracts=$this->putEnrollment($m,$s,$full);
        $this->put($m,$s,'fatura',$id,$id,isset($contracts[$r['idcontrato']]),$full||(bool)$r['integral']);
    }
    /** Keep cancellation intents even while their original environment is disabled. */
    private function queueCancellation(int $title):void
    {
        $table=$this->db->table('educbank_fila');
        $jobs=$this->db->rows("SELECT * FROM $table WHERE tipo='fatura' AND idlancamento=%d ORDER BY idintegracao FOR UPDATE",[$title]);
        foreach($jobs as $job){
            if($job['status_remoto']==='Canceled')continue;
            $known=$job['idremoto']||$job['identidade_hash'];
            $id=(int)$job['idintegracao'];
            $this->db->update('educbank_fila',$id,['status'=>$known?'pendente':'ignorado','geracao'=>(int)$job['geracao']+1,
                'erro'=>null,'proxima_tentativa'=>null,'tentativas'=>0]);
            $this->db->audit('educbank_fila',$id,'solicitar_cancelamento',null,
                ['status'=>$known?'pendente':'ignorado','detalhe'=>$known?'Cancelamento solicitado pelo ERP.':'Lançamento cancelado antes do envio da fatura.'],'');
        }
    }

    private function putEnrollment(array $m,array $s,bool $full):array
    {
        $id=(int)$m['idmatricula'];
        $contracts=$this->eligibleContracts($id);
        // Renewals still need their local installments, including those covered by a full scholarship.
        $needsLocal=EnrollmentStatus::open($m['status'])&&in_array(0,array_map('intval',array_column($contracts,'parcelas_geradas')),true);
        $this->put($m,$s,'matricula',$id,null,$contracts!==[],!$needsLocal&&($full||$this->enrollmentContractsCovered($id)));
        return $contracts;
    }
    private function studentHasFullScholarship(int $student):bool
    {
        $table=$this->db->table('aluno_bolsas');
        return $this->db->row("SELECT 1 AS integral FROM $table WHERE idaluno=%d AND ativo=1 GROUP BY idaluno HAVING SUM(percentual)>=100",[$student])!==null;
    }
    private function enrollmentContractsCovered(int $enrollment):bool
    {
        $table=$this->db->table('contratos');
        return $this->db->row('SELECT 1 AS integral FROM '.$table.' c WHERE c.idmatricula=%d AND '.self::ACTIVE_CONTRACT.
            ' GROUP BY c.idmatricula HAVING SUM(CASE WHEN '.self::COVERED_TOTAL.' THEN 0 ELSE 1 END)=0',[$enrollment])!==null;
    }
    public function excludedByScholarship(array $m,?int $title=null):bool
    {
        if($this->studentHasFullScholarship((int)$m['idaluno']))return true;
        return $title===null?$this->enrollmentContractsCovered((int)$m['idmatricula']):(bool)($this->titles('l.idlancamento',$title)[0]['integral']??false);
    }
    public function eligibleContracts(int $enrollment):array
    {
        $contracts=$this->db->rows('SELECT c.* FROM '.$this->db->table('contratos').' c WHERE c.idmatricula=%d AND '.self::ACTIVE_CONTRACT.' ORDER BY c.idcontrato',[$enrollment]);
        return array_column(array_filter($contracts,$this->canSendContract(...)),null,'idcontrato');
    }

    public function canSendContract(array $contract):bool
    {
        return $contract['status']==='ativo'&&empty($contract['excluido_em'])
            &&(ContractText::signed($contract)||(new ContractSignatures($this->db))->hasCurrentInvitation($contract));
    }
    private function titles(string $column,int $id):array
    {
        return $this->db->rows('SELECT l.idlancamento,l.status,c.idmatricula,c.idcontrato,CASE WHEN '.self::ACTIVE_CONTRACT.' AND '.self::COVERED_TOTAL.' THEN 1 ELSE 0 END AS integral FROM '.$this->db->table('lancamentos').' l JOIN '.$this->db->table('parcelas').' p ON p.idparcela=l.idparcela JOIN '.$this->db->table('contratos').' c ON c.idcontrato=p.idcontrato WHERE '.$column.'=%d AND l.excluido_em IS NULL',[$id]);
    }
    private function put(array $m,array $s,string $type,int $local,?int $title,bool $eligible,bool $excluded):void
    {
        $q=$this->db->table('educbank_fila');$values=[$m['codcoligada'],$s['ambiente'],Settings::scope($s)['tenant'],$type,$local,$m['idmatricula']];
        $titleSql=$title===null?'NULL':'%d';if($title!==null)$values[]=$title;$values[]=(string)$local;
        $state=$excluded?'ignorado':($eligible?'pendente':self::WAITING_SIGNATURE);
        $reason=$excluded?self::FULL_SCHOLARSHIP:'';
        $known='idremoto IS NOT NULL OR identidade_hash IS NOT NULL';
        $this->db->query("INSERT INTO $q (codcoligada,ambiente,tenant,tipo,idlocal,idmatricula,idlancamento,external_id,status,erro) VALUES (%d,%s,%s,%s,%d,%d,$titleSql,%s,%s,NULLIF(%s,'')) ON DUPLICATE KEY UPDATE geracao=geracao+1,status=CASE WHEN $known THEN 'pendente' ELSE %s END,proxima_tentativa=NULL,erro=CASE WHEN $known THEN NULL ELSE NULLIF(%s,'') END,versao=versao+1",[...$values,$state,$reason,$state,$reason]);
    }
    /** Reconsider invitations confirmed by older versions. The worker validates the current revision before sending. */
    public function requeuePreviouslySent(array $scope):void
    {
        $queue=$this->db->table('educbank_fila');
        $contracts=$this->db->table('contratos');
        $attempts=$this->db->table('assinatura_envios');
        $this->db->query("UPDATE $queue SET status='pendente',proxima_tentativa=NULL,geracao=geracao+1,versao=versao+1
            WHERE codcoligada=%d AND ambiente=%s AND tenant=%s AND status=%s AND idmatricula IN (
                SELECT c.idmatricula FROM $contracts c JOIN $attempts a
                    ON a.idcontrato=c.idcontrato AND a.codcoligada=c.codcoligada
                WHERE c.codcoligada=%d AND ".self::ACTIVE_CONTRACT." AND a.idaditivo IS NULL
                    AND a.uuid IS NOT NULL AND a.situacao IN ('sent','viewed')
            )",[...$scope,self::WAITING_SIGNATURE,$scope[0]]);
    }

    public static function refresh(Store $db,int $company):void
    {
        $s=Settings::read($company);if(!$s['ativo'])return;$db->query("UPDATE ".$db->table('educbank_fila')." SET geracao=geracao+1,status='pendente',proxima_tentativa=NULL,erro=NULL,versao=versao+1 WHERE codcoligada=%d AND ambiente=%s AND tenant=%s AND idmatricula IN (SELECT idmatricula FROM ".$db->table('matriculas')." WHERE excluido_em IS NULL) AND (tipo<>'fatura' OR idlancamento IN (SELECT idlancamento FROM ".$db->table('lancamentos')." WHERE excluido_em IS NULL))",[$company,$s['ambiente'],Settings::scope($s)['tenant']]);
    }
}
