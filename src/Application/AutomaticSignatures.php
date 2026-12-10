<?php
declare(strict_types=1);
namespace EducacionalERP\Application;

use EducacionalERP\Domain\{EnrollmentStatus,Input,RuleViolation,Store};
use EducacionalERP\Infrastructure\Signature\{Notifications,Settings};
use EducacionalERP\Infrastructure\WordPress\Access;

/** Schedule signature dispatch in the same transaction as document approval or contract creation. */
final class AutomaticSignatures
{
    private const PAGE_SIZE=50;
    private const SCAN_SIZE=200;

    public function __construct(private Store $db) {}

    public function currentContract(int $student):?int
    {
        $enrollments=$this->db->table('matriculas');
        $periods=$this->db->table('periodos_letivos');
        $contracts=$this->db->table('contratos');
        $row=$this->db->row("SELECT c.idcontrato FROM $contracts c WHERE c.idmatricula=(
            SELECT m.idmatricula FROM $enrollments m JOIN $periods p ON p.codperiodo=m.codperiodo AND p.codcoligada=m.codcoligada
            WHERE m.idaluno=%d AND m.codcoligada=%d AND m.status IN ".EnrollmentStatus::sql()."
            ORDER BY p.data_inicio DESC,m.data_matricula DESC,m.idmatricula DESC LIMIT 1)
            AND c.codcoligada=%d AND c.status='ativo' AND c.excluido_em IS NULL
            ORDER BY c.idcontrato DESC LIMIT 1",[$student,Coligadas::current(),Coligadas::current()]);
        return $row?(int)$row['idcontrato']:null;
    }

    public function enqueueCurrent(int $student):void
    {
        if(!Settings::read()['enviar_apos_documentos'])return;
        $id=$this->currentContract($student);
        if($id!==null)$this->enqueue($id);
    }

    public function enqueue(int $id):void
    {
        if(!Settings::read()['enviar_apos_documentos'])return;
        $table=$this->db->table('contratos');
        $this->db->query("UPDATE $table SET assinatura_auto_apos=UTC_TIMESTAMP(),assinatura_auto_erro=NULL
            WHERE idcontrato=%d AND codcoligada=%d AND status='ativo' AND assinado_em IS NULL AND excluido_em IS NULL",[$id,Coligadas::current()]);
        $this->db->onCompletion(static function(bool $committed):void{
            if($committed)Notifications::wakeAutomatic();
        });
    }

    public function approvedContracts(mixed $cursor):array
    {
        Access::requireAdmin();
        $this->requireEnabled();
        $after=$cursor===null?0:Input::id($cursor);
        $candidates=$this->candidates('c.idcontrato>%d',[$after],self::SCAN_SIZE+1);
        $items=[];$scanned=0;
        foreach($candidates as $row){
            if($scanned===self::SCAN_SIZE||count($items)===self::PAGE_SIZE)break;
            $scanned++;$after=(int)$row['idcontrato'];
            if($this->ready($row)){
                $items[]=array_intersect_key($row,array_flip(['idcontrato','idaluno','numero','ra','aluno','periodo','turma']));
            }
        }
        return ['items'=>$items,'proximo'=>$scanned<count($candidates)?(string)$after:null];
    }

    public function enqueueApproved(array $data,string $key):array
    {
        Access::requireAdmin();
        $this->requireEnabled();
        $ids=$data['contratos']??null;
        if(!is_array($ids)||!array_is_list($ids)||!$ids||count($ids)>self::PAGE_SIZE)
            throw new RuleViolation('Selecione de 1 a '.self::PAGE_SIZE.' contratos da prévia.');
        $ids=array_values(array_unique(array_map([Input::class,'id'],$ids)));sort($ids);
        return $this->db->atomic(fn()=>(new Operations($this->db))->run($key,'enfileirar_contratos_aprovados',['contratos'=>$ids],function()use($ids,$key){
            $queued=0;
            $placeholders=implode(',',array_fill(0,count($ids),'%d'));
            $table=$this->db->table('contratos');$attempts=$this->db->table('assinatura_envios');
            foreach($this->candidates("c.idcontrato IN ($placeholders)",$ids,count($ids)) as $row){
                $id=(int)$row['idcontrato'];
                if(!$this->ready($row))continue;
                $changed=$this->db->query("UPDATE $table c SET assinatura_auto_apos=UTC_TIMESTAMP(),assinatura_auto_erro=NULL
                    WHERE c.idcontrato=%d AND c.codcoligada=%d AND c.status='ativo' AND c.assinado_em IS NULL
                    AND c.excluido_em IS NULL AND c.assinatura_auto_apos IS NULL
                    AND NOT EXISTS (SELECT 1 FROM $attempts e WHERE e.idcontrato=c.idcontrato AND e.idaditivo IS NULL)",[$id,Coligadas::current()]);
                if(!$changed)continue;
                $queued++;
                $this->db->audit('contratos',$id,'enfileirar_assinatura_documentos',null,['idmatricula'=>$row['idmatricula']],$key);
            }
            if($queued)$this->db->onCompletion(static function(bool $committed):void{
                if($committed)Notifications::wakeAutomatic();
            });
            return ['enfileirados'=>$queued,'fora_da_fila'=>count($ids)-$queued];
        }));
    }

    private function requireEnabled():void
    {
        $settings=Settings::read();
        if(!$settings['enviar_apos_documentos']||$settings['base']===''||$settings['senha']==='')
            throw new RuleViolation('Ative e salve o envio automático em Configurar assinatura eletrônica nesta coligada.');
    }

    private function candidates(string $filter,array $args,int $limit):array
    {
        $c=$this->db->table('contratos');$m=$this->db->table('matriculas');
        $a=$this->db->table('alunos');$p=$this->db->table('pessoas');
        $period=$this->db->table('periodos_letivos');$classes=$this->db->table('turmas');
        $docs=$this->db->table('aluno_documentos');$attempts=$this->db->table('assinatura_envios');
        $companies=$this->db->table('coligadas');
        return $this->db->rows("SELECT c.idcontrato,c.idmatricula,c.numero,c.codpessoa_rf_atual,a.idaluno,a.ra,p.nome AS aluno,
            a.codcoligada,a.tipo_aluno,pl.codigo AS periodo,t.nome AS turma
            FROM $c c JOIN $m m ON m.idmatricula=c.idmatricula
            JOIN $a a ON a.idaluno=m.idaluno JOIN $p p ON p.codpessoa=a.codpessoa
            JOIN $period pl ON pl.codperiodo=m.codperiodo JOIN $classes t ON t.idturma=m.idturma_atual
            JOIN $companies school ON school.codcoligada=c.codcoligada AND school.ativo=1
            WHERE c.codcoligada=%d AND a.codcoligada=c.codcoligada AND a.ativo=1 AND p.ativo=1
            AND m.status IN ".EnrollmentStatus::sql()." AND c.status='ativo' AND c.assinado_em IS NULL AND c.excluido_em IS NULL
            AND c.assinatura_auto_apos IS NULL AND TRIM(c.termo_snapshot)<>'' AND c.termo_snapshot<>%s
            AND EXISTS (SELECT 1 FROM $docs d WHERE d.idaluno=a.idaluno AND d.ativo_unico=1 AND d.status='aprovado')
            AND NOT EXISTS (SELECT 1 FROM $attempts e WHERE e.idcontrato=c.idcontrato AND e.idaditivo IS NULL)
            AND $filter ORDER BY c.idcontrato LIMIT %d",[Coligadas::current(),ContractSignatures::PLACEHOLDER,...$args,$limit]);
    }

    private function ready(array $row):bool
    {
        $student=(int)$row['idaluno'];
        if($this->currentContract($student)!==(int)$row['idcontrato']||!(new DocumentChecklist($this->db))->requiredApproved($row))return false;
        try{(new ContractSignatures($this->db))->automaticRecipient($row,$student);}
        catch(RuleViolation){return false;}
        return true;
    }

    public function process(int $seconds=25):void
    {
        $table=$this->db->table('contratos');
        $rows=$this->db->rows("SELECT idcontrato,codcoligada FROM $table WHERE assinatura_auto_apos<=UTC_TIMESTAMP()
            ORDER BY assinatura_auto_apos,idcontrato LIMIT 12");
        $deadline=time()+$seconds;
        foreach($rows as $row){
            if(time()>=$deadline)break;
            $id=(int)$row['idcontrato'];
            $lease=gmdate('Y-m-d H:i:s',time()+900);
            if(!$this->db->query("UPDATE $table SET assinatura_auto_apos=%s WHERE idcontrato=%d AND assinatura_auto_apos<=UTC_TIMESTAMP()",[$lease,$id]))continue;
            try{
                Coligadas::within((int)$row['codcoligada'],fn()=>(new ContractSignatures($this->db))->sendWhenDocumentsApproved($id));
                $this->db->query("UPDATE $table SET assinatura_auto_apos=NULL,assinatura_auto_erro=NULL WHERE idcontrato=%d AND assinatura_auto_apos=%s",[$id,$lease]);
            }catch(RuleViolation $error){
                $retry=!in_array($error->getCode(),[400,413,422],true);
                $this->saveError($id,$lease,$error->getMessage(),$retry);
            }catch(\Throwable $error){
                $this->saveError($id,$lease,'Falha ao preparar o envio automático. O ERP tentará novamente.',true);
            }
        }
        if($rows&&$this->db->row("SELECT idcontrato FROM $table WHERE assinatura_auto_apos<=UTC_TIMESTAMP() LIMIT 1"))
            Notifications::wakeAutomatic();
    }

    private function saveError(int $id,string $lease,string $error,bool $retry):void
    {
        $table=$this->db->table('contratos');
        $next=$retry?'assinatura_auto_apos':'NULL';
        $this->db->query("UPDATE $table SET assinatura_auto_erro=%s,assinatura_auto_apos=$next
            WHERE idcontrato=%d AND assinatura_auto_apos=%s",[$error,$id,$lease]);
    }
}
