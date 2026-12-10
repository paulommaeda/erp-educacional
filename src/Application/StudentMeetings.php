<?php
declare(strict_types=1);

namespace EducacionalERP\Application;

use EducacionalERP\Domain\{ContractMarkup,EnrollmentStatus,Input,RuleViolation,Store};
use EducacionalERP\Infrastructure\WordPress\Access;

final class StudentMeetings
{
    public function __construct(private Store $db) {}

    public static function allowed():bool
    {
        if(!is_user_logged_in())return false;
        return Access::isAdmin()||(bool)array_intersect(wp_get_current_user()->roles,['erp_coordenacao','erp_orientacao']);
    }

    private function requireAccess():void
    {
        if(!self::allowed())throw new RuleViolation('Seu perfil não tem acesso aos atendimentos.');
    }

    private function student(int $id,bool $lock=false):array
    {
        $student=$this->db->get('alunos',$id,$lock);
        if((int)$student['codcoligada']!==Coligadas::current())throw new RuleViolation('Aluno indisponível nesta coligada.');
        $person=$this->db->get('pessoas',(int)$student['codpessoa']);
        return ['idaluno'=>$id,'ra'=>$student['ra'],'nome'=>$person['nome']];
    }

    public function students(string $search,int $page):array
    {
        $this->requireAccess();
        $args=[Coligadas::current()];$where='a.codcoligada=%d';
        $search=trim($search);
        if(strlen($search)>191)throw new RuleViolation('Busca muito longa.');
        if($search!==''){
            $term='%'.strtr($search,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $where.=" AND (a.ra LIKE %s ESCAPE '!' OR p.nome LIKE %s ESCAPE '!')";
            array_push($args,$term,$term);
        }
        $students=$this->db->table('alunos');$people=$this->db->table('pessoas');
        $page=max(1,min(100000,$page));$args[]=($page-1)*20;
        $rows=$this->db->rows("SELECT a.idaluno,a.ra,p.nome FROM $students a JOIN $people p ON p.codpessoa=a.codpessoa
            WHERE $where ORDER BY p.nome,a.idaluno LIMIT 21 OFFSET %d",$args);
        return ['items'=>array_slice($rows,0,20),'page'=>$page,'more'=>count($rows)>20];
    }

    public function listing(int $id,int $page):array
    {
        $this->requireAccess();
        $student=$this->student($id);
        $page=max(1,min(100000,$page));$table=$this->db->table('aluno_atendimentos');
        $rows=$this->db->rows("SELECT idatendimento,titulo,data_atendimento,periodo_snapshot,turma_snapshot FROM $table
            WHERE codcoligada=%d AND idaluno=%d ORDER BY data_atendimento DESC,idatendimento DESC LIMIT 21 OFFSET %d",
            [Coligadas::current(),$id,($page-1)*20]);
        return ['aluno'=>$student,'items'=>array_slice($rows,0,20),'page'=>$page,'more'=>count($rows)>20,'hoje'=>Input::today()];
    }

    private function record(int $student,int $id,bool $lock=false):array
    {
        $record=$this->db->get('aluno_atendimentos',$id,$lock);
        if((int)$record['idaluno']!==$student||(int)$record['codcoligada']!==Coligadas::current())
            throw new RuleViolation('Atendimento indisponível nesta ficha.');
        return $record;
    }

    public function detail(int $student,int $id):array
    {
        $this->requireAccess();
        $this->student($student);
        return $this->record($student,$id);
    }

    public function save(int $student,?int $id,array $data,string $key):array
    {
        $this->requireAccess();
        if(array_diff(array_keys($data),['data_atendimento','texto','versao']))throw new RuleViolation('Preencha somente a data e o corpo do atendimento.');
        $date=Input::date($data['data_atendimento']??null);
        $source=$data['texto']??null;
        if(!is_string($source)||trim($source)===''||strlen($source)>40000||!preg_match('//u',$source))
            throw new RuleViolation('Preencha o corpo do atendimento com até 40.000 bytes de texto formatado.');
        $body=ContractMarkup::html($source);
        if(trim(html_entity_decode(strip_tags($body),ENT_QUOTES|ENT_HTML5,'UTF-8'))==='')
            throw new RuleViolation('Preencha o corpo do atendimento.');
        return $this->db->atomic(fn()=>(new Operations($this->db))->run($key,'salvar_atendimento',
            ['idaluno'=>$student,'idatendimento'=>$id]+$data,function()use($student,$id,$data,$date,$body,$key){
                $pupil=$this->student($student,true);
                $before=$id?$this->record($student,$id,true):null;
                if($before&&(int)$before['versao']!==Input::id($data['versao']??null))
                    throw new RuleViolation('O atendimento mudou. Reabra a versão recente antes de editar.');
                $actor=get_current_user_id();
                $fields=['texto'=>$body,'data_atendimento'=>$date,'editor_wp_user_id'=>$actor];
                if(!$before||$before['data_atendimento']!==$date)$fields+=$this->identity($pupil,$date,$before);
                if($id)$this->db->update('aluno_atendimentos',$id,$fields);
                else $id=$this->db->insert('aluno_atendimentos',$fields+['idaluno'=>$student,'autor_wp_user_id'=>$actor]);
                // The written notes are kept in the document, outside the general audit trail.
                $this->db->audit('aluno_atendimentos',$id,$before?'editar':'criar',null,['idaluno'=>$student,'data_atendimento'=>$date],$key);
                return ['idatendimento'=>$id];
            }
        ));
    }

    private function identity(array $student,string $date,?array $previous):array
    {
        $periods=$this->db->table('periodos_letivos');$enrollments=$this->db->table('matriculas');
        $company=Coligadas::current();
        $enrollment=$this->db->row("SELECT m.idmatricula,m.idturma_atual,p.codigo FROM $enrollments m JOIN $periods p ON p.codperiodo=m.codperiodo
            WHERE m.codcoligada=%d AND m.idaluno=%d AND m.excluido_em IS NULL
            AND m.status<>'cancelada' AND m.data_matricula<=%s AND p.data_inicio<=%s AND p.data_fim>=%s
            ORDER BY CASE WHEN m.status IN ".EnrollmentStatus::sql()." THEN 0 ELSE 1 END,m.data_matricula DESC,m.idmatricula DESC LIMIT 1",
            [$company,$student['idaluno'],$date,$date,$date]);
        $period=$enrollment['codigo']??$this->db->row("SELECT codigo FROM $periods WHERE codcoligada=%d AND data_inicio<=%s AND data_fim>=%s
            ORDER BY CASE WHEN codperiodo=%d THEN 0 ELSE 1 END,data_inicio DESC,codperiodo DESC LIMIT 1",[$company,$date,$date,SchoolSettings::current()])['codigo']??'SEM PERÍODO';
        $class=$enrollment?$this->classAt($enrollment,$date):'SEM TURMA';
        $ra=$previous['ra_snapshot']??$student['ra'];$name=$previous['nome_snapshot']??$student['nome'];
        $day=(new \DateTimeImmutable($date))->format('dmy');
        $title=implode('-',[$ra,$name,$day,$period,$class]);
        $title=preg_replace('~[\\\\/:"*?<>|\x00-\x1f]+~u','-', $title);
        return ['ra_snapshot'=>$ra,'nome_snapshot'=>$name,'periodo_snapshot'=>$period,'turma_snapshot'=>$class,'titulo'=>$title];
    }

    private function classAt(array $enrollment,string $date):string
    {
        $history=$this->db->table('matricula_movimentacoes');$id=(int)$enrollment['idmatricula'];$boundary=$date.' 23:59:59';
        $last=$this->db->row("SELECT idturma_destino FROM $history WHERE idmatricula=%d AND idturma_destino IS NOT NULL AND efetivado_em<=%s
            ORDER BY efetivado_em DESC,idmovimentacao DESC LIMIT 1",[$id,$boundary]);
        $future=$last?null:$this->db->row("SELECT idturma_origem FROM $history WHERE idmatricula=%d AND idturma_origem IS NOT NULL AND efetivado_em>%s
            ORDER BY efetivado_em,idmovimentacao LIMIT 1",[$id,$boundary]);
        $class=(int)($last['idturma_destino']??$future['idturma_origem']??$enrollment['idturma_atual']);
        return $this->db->get('turmas',$class)['nome'];
    }
}
