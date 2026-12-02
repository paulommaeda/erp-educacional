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
        $link=$this->db->row('SELECT idvinculo,idgrade,versao,faixas_json FROM '.$this->db->table('turma_grades')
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

    private static function timeKey(array $row):string {return $row['inicio'].'/'.$row['fim'];}

    private function periods(?string $stored,array $lessons):array
    {
        if($stored!==null)return json_decode($stored,true,512,JSON_THROW_ON_ERROR);
        // Schedules from before numbered periods keep their time slots and assignments.
        $ranges=[];
        foreach($lessons as $row)$ranges[self::timeKey($row)]=['inicio'=>$row['inicio'],'fim'=>$row['fim']];
        ksort($ranges);
        $result=[];
        foreach($ranges as $range)$result[]=['numero'=>count($result)+1]+$range;
        return $result;
    }

    private function numbered(array $lessons,array $periods):array
    {
        $numbers=[];
        foreach($periods as $period)$numbers[self::timeKey($period)]=(int)$period['numero'];
        return array_map(static fn($lesson)=>$lesson+['numero'=>$numbers[self::timeKey($lesson)]],$lessons);
    }

    public function forClasses(array $classes):array
    {
        if(!$classes)return [];
        $links=$this->db->table('turma_grades');$hours=$this->db->table('turma_horarios');$subjects=$this->db->table('disciplinas');
        $placeholders=implode(',',array_fill(0,count($classes),'%d'));
        $args=[Coligadas::current(),...$classes];
        $rows=$this->db->rows("SELECT g.idturma,g.faixas_json,h.dia_semana,h.inicio,h.fim,d.nome AS disciplina FROM $links g
            JOIN $hours h ON h.idvinculo=g.idvinculo AND h.codcoligada=g.codcoligada
            JOIN $subjects d ON d.iddisciplina=h.iddisciplina AND d.codcoligada=h.codcoligada AND d.ativo=1
            WHERE g.codcoligada=%d AND g.idturma IN ($placeholders) ORDER BY h.dia_semana,h.inicio",$args);
        $grouped=[];$stored=[];
        foreach($rows as $row){
            $id=(int)$row['idturma'];$stored[$id]=$row['faixas_json'];
            $grouped[$id][]=['dia_semana'=>(int)$row['dia_semana'],'inicio'=>substr($row['inicio'],0,5),
                'fim'=>substr($row['fim'],0,5),'disciplina'=>$row['disciplina']];
        }
        $result=[];
        foreach($grouped as $class=>$lessons)$result[$class]=$this->numbered($lessons,$this->periods($stored[$class],$lessons));
        return $result;
    }

    public function read(int $class):array
    {
        return $this->db->atomic(function()use($class){
            $grade=$this->gradeLink($class);
            $rows=$this->lessons((int)$grade['idvinculo']);
            $periods=$this->periods($grade['faixas_json'],$rows);
            unset($grade['faixas_json']);
            return $grade+['disciplinas'=>$this->subjects((int)$grade['idgrade']),'faixas'=>$periods,'aulas'=>$this->numbered($rows,$periods)];
        });
    }

    public function save(int $class,array $data,string $key):array
    {
        Access::requireAdmin();
        $link=Input::id($data['idvinculo']??null);
        $version=Input::id($data['versao']??null);
        $lessons=$data['aulas']??null;
        if(!is_array($lessons)||!array_is_list($lessons)||count($lessons)>140)throw new RuleViolation('Informe até 140 aulas por semana.');
        return $this->db->atomic(fn()=>(new Operations($this->db))->run($key,'horario_turma',
            ['idturma'=>$class,'idvinculo'=>$link,'versao'=>$version,'aulas'=>$lessons],function()use($class,$link,$version,$lessons,$key){
                $grade=$this->gradeLink($class,true);
                if($link!==(int)$grade['idvinculo']||$version!==(int)$grade['versao'])
                    throw new RuleViolation('A grade ou o horário mudou. Reabra a turma para conferir.');
                $allowed=array_flip(array_column($this->subjects((int)$grade['idgrade'],true),'iddisciplina'));
                $before=$this->lessons($link);
                $periods=$this->periods($grade['faixas_json'],$before);$slots=array_column($periods,null,'numero');
                $next=[];
                foreach($lessons as $lesson){
                    if(!is_array($lesson))throw new RuleViolation('Aula inválida.');
                    $day=Input::id($lesson['dia_semana']??null);$subject=Input::id($lesson['iddisciplina']??null);
                    $slot=$slots[Input::id($lesson['numero']??null)]??null;
                    if($day>7||!$slot)throw new RuleViolation('Selecione um dia e uma faixa de aula da turma.');
                    if(!isset($allowed[$subject]))throw new RuleViolation('Selecione apenas disciplinas ativas da grade da turma.');
                    $next[]=['dia_semana'=>$day,'inicio'=>$slot['inicio'],'fim'=>$slot['fim'],'iddisciplina'=>$subject];
                }
                $next=$this->sortAndCheck($next);
                if($before===$next)return ['versao'=>(string)$version,'aulas'=>$this->numbered($next,$periods)];
                $this->writeLessons($link,$next);
                $this->db->update('turma_grades',$link,['faixas_json'=>wp_json_encode($periods)]);
                $this->db->audit('turma_grades',$link,'editar_horario',['aulas'=>$before],['idturma'=>$class,'aulas'=>$next],$key);
                return ['versao'=>(string)($version+1),'aulas'=>$this->numbered($next,$periods)];
            }));
    }

    public function savePeriods(int $class,array $data,string $key):array
    {
        Access::requireAdmin();
        $link=Input::id($data['idvinculo']??null);$version=Input::id($data['versao']??null);$rows=$data['faixas']??null;
        if(!is_array($rows)||!array_is_list($rows)||count($rows)>140)throw new RuleViolation('Informe até 140 faixas de aula.');
        $periods=[];$ranges=[];
        foreach($rows as $row){
            if(!is_array($row))throw new RuleViolation('Faixa inválida.');
            $number=Input::id($row['numero']??null);
            $start=$row['inicio']??null;$end=$row['fim']??null;
            if($number>999||!is_string($start)||!is_string($end)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$start)
                ||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$end)||$start>=$end)
                throw new RuleViolation('Confira a numeração e os horários de início e fim de cada faixa.');
            $time=$start.'/'.$end;
            if(isset($periods[$number])||isset($ranges[$time]))throw new RuleViolation('Cada faixa precisa de número e intervalo próprios.');
            $periods[$number]=['numero'=>$number,'inicio'=>$start,'fim'=>$end];$ranges[$time]=true;
        }
        ksort($periods,SORT_NUMERIC);
        return $this->db->atomic(fn()=>(new Operations($this->db))->run($key,'faixas_de_aula',
            ['idturma'=>$class,'idvinculo'=>$link,'versao'=>$version,'faixas'=>$periods],function()use($class,$link,$version,$periods,$key){
                $grade=$this->gradeLink($class,true);
                if($link!==(int)$grade['idvinculo']||$version!==(int)$grade['versao'])
                    throw new RuleViolation('A grade ou o horário mudou. Reabra a turma para conferir.');
                $lessons=$this->lessons($link);
                $before=$this->periods($grade['faixas_json'],$lessons);
                $next=[];
                foreach($this->numbered($lessons,$before) as $lesson){
                    $period=$periods[$lesson['numero']]??null;
                    if(!$period)throw new RuleViolation('Retire a Aula '.str_pad((string)$lesson['numero'],2,'0',STR_PAD_LEFT).' do horário antes de excluir sua faixa.');
                    $next[]=['dia_semana'=>$lesson['dia_semana'],'inicio'=>$period['inicio'],'fim'=>$period['fim'],'iddisciplina'=>$lesson['iddisciplina']];
                }
                $next=$this->sortAndCheck($next);
                if($lessons!==$next)$this->writeLessons($link,$next);
                $this->db->update('turma_grades',$link,['faixas_json'=>wp_json_encode(array_values($periods))]);
                $this->db->audit('turma_grades',$link,'editar_faixas_de_aula',['faixas'=>$before],['idturma'=>$class,'faixas'=>array_values($periods)],$key);
                return ['versao'=>(string)($version+1),'faixas'=>array_values($periods)];
            }));
    }

    private function writeLessons(int $link,array $lessons):void
    {
        $this->db->query('DELETE FROM '.$this->db->table('turma_horarios').' WHERE codcoligada=%d AND idvinculo=%d',[Coligadas::current(),$link]);
        foreach($lessons as $lesson)$this->db->insert('turma_horarios',['idvinculo'=>$link]+$lesson);
    }

    private function sortAndCheck(array $lessons):array
    {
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
