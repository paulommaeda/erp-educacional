<?php
declare(strict_types=1);
namespace EducacionalERP\Application;

use EducacionalERP\Domain\{Input,RuleViolation,Store};
use EducacionalERP\Infrastructure\WordPress\Access;

final class ClassSchedule
{
    public function __construct(private Store $db) {}

    private function gradeLink(int $class,bool $lock=false):array
    {
        $turma=$this->db->get('turmas',$class,$lock);
        if((int)$turma['codcoligada']!==Coligadas::current())throw new RuleViolation('Turma de outra coligada.');
        $link=$this->db->row('SELECT idvinculo,idgrade,versao FROM '.$this->db->table('turma_grades')
            .' WHERE codcoligada=%d AND idturma=%d'.($lock?' FOR UPDATE':''),[Coligadas::current(),$class]);
        if(!$link)throw new RuleViolation('Vincule a grade da turma antes de cadastrar o horário.');
        return $link+['turma'=>$turma['nome']];
    }

    private function subjects(int $grade,bool $lock=false):array
    {
        $items=$this->db->table('grade_disciplinas');$disciplines=$this->db->table('disciplinas');
        return $this->db->rows("SELECT d.iddisciplina,d.nome FROM $items i JOIN $disciplines d
            ON d.iddisciplina=i.iddisciplina AND d.codcoligada=i.codcoligada
            WHERE i.codcoligada=%d AND i.idgrade=%d AND d.ativo=1 ORDER BY i.ordem,d.nome".($lock?' FOR UPDATE':''),
            [Coligadas::current(),$grade]);
    }

    private function lessons(int $link):array
    {
        $rows=$this->db->rows('SELECT dia_semana,inicio,fim,iddisciplina FROM '.$this->db->table('turma_horarios')
            .' WHERE codcoligada=%d AND idvinculo=%d ORDER BY dia_semana,inicio',[Coligadas::current(),$link]);
        return array_map(static fn($row)=>['dia_semana'=>(int)$row['dia_semana'],'inicio'=>substr($row['inicio'],0,5),
            'fim'=>substr($row['fim'],0,5),'iddisciplina'=>(int)$row['iddisciplina']],$rows);
    }

    public function read(int $class):array
    {
        $grade=$this->gradeLink($class);
        return $grade+['disciplinas'=>$this->subjects((int)$grade['idgrade']),'aulas'=>$this->lessons((int)$grade['idvinculo'])];
    }

    public function save(int $class,array $data,string $key):array
    {
        Access::requireAdmin();
        $link=Input::id($data['idvinculo']??null);
        $version=Input::id($data['versao']??null);
        $lessons=$this->normalize($data['aulas']??null);
        return $this->db->atomic(fn()=>(new Operations($this->db))->run($key,'horario_turma',
            ['idturma'=>$class,'idvinculo'=>$link,'versao'=>$version,'aulas'=>$lessons],function()use($class,$link,$version,$lessons,$key){
                $grade=$this->gradeLink($class,true);
                if($link!==(int)$grade['idvinculo']||$version!==(int)$grade['versao'])
                    throw new RuleViolation('A grade ou o horário mudou. Reabra a turma para conferir.');
                $allowed=array_flip(array_column($this->subjects((int)$grade['idgrade'],true),'iddisciplina'));
                foreach($lessons as $lesson)if(!isset($allowed[$lesson['iddisciplina']]))
                    throw new RuleViolation('Selecione apenas disciplinas ativas da grade da turma.');
                $before=$this->lessons($link);
                if($before===$lessons)return ['versao'=>(string)$version,'aulas'=>$lessons];
                $this->db->query('DELETE FROM '.$this->db->table('turma_horarios').' WHERE codcoligada=%d AND idvinculo=%d',[Coligadas::current(),$link]);
                foreach($lessons as $lesson)$this->db->insert('turma_horarios',['idvinculo'=>$link]+$lesson);
                $this->db->update('turma_grades',$link,['idgrade'=>$grade['idgrade']]);
                $this->db->audit('turma_grades',$link,'editar_horario',['aulas'=>$before],['idturma'=>$class,'aulas'=>$lessons],$key);
                return ['versao'=>(string)($version+1),'aulas'=>$lessons];
            }));
    }

    private function normalize(mixed $data):array
    {
        if(!is_array($data)||!array_is_list($data)||count($data)>140)throw new RuleViolation('Informe até 140 aulas por semana.');
        $lessons=[];
        foreach($data as $row){
            if(!is_array($row))throw new RuleViolation('Aula inválida.');
            $day=Input::id($row['dia_semana']??null);
            $start=$row['inicio']??null;$end=$row['fim']??null;
            if($day>7||!is_string($start)||!is_string($end)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$start)
                ||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$end)||$start>=$end)
                throw new RuleViolation('Confira o dia e os horários de início e fim de cada aula.');
            $lessons[]=['dia_semana'=>$day,'inicio'=>$start,'fim'=>$end,'iddisciplina'=>Input::id($row['iddisciplina']??null)];
        }
        usort($lessons,static fn($a,$b)=>[$a['dia_semana'],$a['inicio']]<=>[$b['dia_semana'],$b['inicio']]);
        $ends=[];
        foreach($lessons as $lesson){
            $day=$lesson['dia_semana'];
            if(isset($ends[$day])&&$ends[$day]>$lesson['inicio'])throw new RuleViolation('Há aulas com horários sobrepostos no mesmo dia.');
            $ends[$day]=$lesson['fim'];
        }
        return $lessons;
    }
}
