<?php
declare(strict_types=1);
namespace EducacionalERP\Application;

use EducacionalERP\Domain\{EnrollmentStatus,RuleViolation,Store};
use EducacionalERP\Infrastructure\Signature\{Notifications,Settings};

/** Schedule signature dispatch in the same transaction as document approval or contract creation. */
final class AutomaticSignatures
{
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
    }

    private function saveError(int $id,string $lease,string $error,bool $retry):void
    {
        $table=$this->db->table('contratos');
        $next=$retry?'assinatura_auto_apos':'NULL';
        $this->db->query("UPDATE $table SET assinatura_auto_erro=%s,assinatura_auto_apos=$next
            WHERE idcontrato=%d AND assinatura_auto_apos=%s",[$error,$id,$lease]);
    }
}
