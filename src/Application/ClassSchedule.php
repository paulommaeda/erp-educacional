<?php
declare(strict_types=1);
namespace EducacionalERP\Application;

use EducacionalERP\Domain\{Input,RuleViolation,Store};
use EducacionalERP\Infrastructure\WordPress\Access;

final class ClassSchedule
{
    public function __construct(private Store $db) {}

    private function owned(string $table,int $id,bool $lock=false):array
    {
        $record=$this->db->get($table,$id,$lock);
        if((int)$record['codcoligada']!==Coligadas::current())throw new RuleViolation('Registro de outra coligada.');
        return $record;
    }

    private function configuration(int $course,int $shift,bool $lock=false):?array
    {
        return $this->db->row('SELECT idconfig,versao,faixas_json FROM '.$this->db->table('curso_turno_faixas')
            .' WHERE codcoligada=%d AND idcurso=%d AND idturno=%d'.($lock?' FOR UPDATE':''),
            [Coligadas::current(),$course,$shift]);
    }

    public function migrateCoursePeriods():void
    {
        $ranges=$this->db->table('curso_turno_faixas');
        $classes=$this->db->table('turmas');
        $courses=$this->db->table('cursos');
        $this->db->query("INSERT INTO $ranges (codcoligada,idcurso,idturno,faixas_json)
            SELECT c.codcoligada,c.idcurso,t.idturno,c.faixas_json FROM $courses c
            JOIN (SELECT DISTINCT codcoligada,idcurso,idturno FROM $classes) t
              ON t.codcoligada=c.codcoligada AND t.idcurso=c.idcurso
            LEFT JOIN $ranges f ON f.codcoligada=t.codcoligada AND f.idcurso=t.idcurso AND f.idturno=t.idturno
            WHERE c.faixas_json IS NOT NULL AND f.idconfig IS NULL");
    }

    private function gradeLink(int $class,bool $lock=false):array
    {
        $turma=$this->owned('turmas',$class);
        $course=(int)$turma['idcurso'];
        if($lock){
            $this->owned('cursos',$course,true);
            $turma=$this->owned('turmas',$class,true);
            if((int)$turma['idcurso']!==$course)throw new RuleViolation('O curso da turma mudou. Reabra o horário.');
        }
        $shift=(int)$turma['idturno'];
        $config=$this->configuration($course,$shift,$lock);
        $link=$this->db->row('SELECT idvinculo,idgrade,versao,faixas_json FROM '.$this->db->table('turma_grades')
            .' WHERE codcoligada=%d AND idturma=%d'.($lock?' FOR UPDATE':''),[Coligadas::current(),$class]);
        if(!$link)throw new RuleViolation('Vincule a grade da turma antes de cadastrar o horário.');
        return $link+['turma'=>$turma['nome'],'idcurso'=>$course,'idturno'=>$shift,
            'turno'=>$this->owned('turnos',$shift)['nome'],'faixas_compartilhadas'=>$config['faixas_json']??null];
    }

    private function subjects(int $grade,bool $lock=false):array
    {
        $items=$this->db->table('grade_disciplinas');$disciplines=$this->db->table('disciplinas');
        return $this->db->rows("SELECT d.iddisciplina,d.nome FROM $items i JOIN $disciplines d
            ON d.iddisciplina=i.iddisciplina AND d.codcoligada=i.codcoligada
            WHERE i.codcoligada=%d AND i.idgrade=%d AND d.ativo=1 ORDER BY i.ordem,d.nome".($lock?' FOR UPDATE':''),
            [Coligadas::current(),$grade]);
    }

    private function lessons(int $link,bool $lock=false):array
    {
        $rows=$this->db->rows('SELECT dia_semana,inicio,fim,iddisciplina FROM '.$this->db->table('turma_horarios')
            .' WHERE codcoligada=%d AND idvinculo=%d ORDER BY dia_semana,inicio'.($lock?' FOR UPDATE':''),[Coligadas::current(),$link]);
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
        $turmas=$this->db->table('turmas');$ranges=$this->db->table('curso_turno_faixas');
        $rows=$this->db->rows("SELECT g.idturma,COALESCE(f.faixas_json,g.faixas_json) AS faixas_json,h.dia_semana,h.inicio,h.fim,d.nome AS disciplina FROM $links g
            JOIN $turmas t ON t.idturma=g.idturma AND t.codcoligada=g.codcoligada
            LEFT JOIN $ranges f ON f.codcoligada=t.codcoligada AND f.idcurso=t.idcurso AND f.idturno=t.idturno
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
            $periods=$this->periods($grade['faixas_compartilhadas']??$grade['faixas_json'],$rows);
            unset($grade['faixas_json'],$grade['faixas_compartilhadas']);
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
                $before=$this->lessons($link,true);
                $periods=$this->periods($grade['faixas_compartilhadas']??$grade['faixas_json'],$before);$slots=array_column($periods,null,'numero');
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
                $this->db->update('turma_grades',$link,['faixas_json'=>$grade['faixas_compartilhadas']===null?wp_json_encode($periods):null]);
                $this->db->audit('turma_grades',$link,'editar_horario',['aulas'=>$before],['idturma'=>$class,'aulas'=>$next],$key);
                return ['versao'=>(string)($version+1),'aulas'=>$this->numbered($next,$periods)];
            }));
    }

    private function courseLinks(int $course,int $shift,bool $lock=false):array
    {
        $classes=$this->db->table('turmas');$links=$this->db->table('turma_grades');$periods=$this->db->table('periodos_letivos');
        return $this->db->rows("SELECT g.idvinculo,g.faixas_json,t.nome AS turma,p.codigo AS periodo FROM $classes t
            JOIN $links g ON g.idturma=t.idturma AND g.codcoligada=t.codcoligada
            JOIN $periods p ON p.codperiodo=t.codperiodo AND p.codcoligada=t.codcoligada
            WHERE t.codcoligada=%d AND t.idcurso=%d AND t.idturno=%d ORDER BY t.idturma".($lock?' FOR UPDATE':''),
            [Coligadas::current(),$course,$shift]);
    }

    public function readCoursePeriods(int $id,int $shift):array
    {
        return $this->db->atomic(function()use($id,$shift){
            $course=$this->owned('cursos',$id);
            $shiftRecord=$this->owned('turnos',$shift);
            $config=$this->configuration($id,$shift);
            $result=['idcurso'=>$id,'nome'=>$course['nome'],'idturno'=>$shift,'turno'=>$shiftRecord['nome'],
                'versao'=>(string)($config['versao']??0),'faixas'=>[],'referencias'=>[]];
            if($config){
                $result['faixas']=$this->periods($config['faixas_json'],[]);
                return $result;
            }
            $options=[];
            foreach($this->courseLinks($id,$shift) as $grade){
                $slots=$this->periods($grade['faixas_json'],$grade['faixas_json']===null?$this->lessons((int)$grade['idvinculo']):[]);
                if($slots)$options[wp_json_encode($slots)]??=['turma'=>$grade['turma'].' · '.$grade['periodo'],'faixas'=>$slots];
            }
            if(count($options)===1)$result['faixas']=reset($options)['faixas'];
            else $result['referencias']=array_values($options);
            if(!$options&&($previous=$this->periods($course['faixas_json'],[])))
                $result['referencias'][]=['turma'=>'Cadastro anterior do curso','faixas'=>$previous];
            return $result;
        });
    }

    public function saveCoursePeriods(int $course,int $shift,array $data,string $key):array
    {
        Access::requireAdmin();
        $rawVersion=$data['versao']??null;
        $version=in_array($rawVersion,[0,'0'],true)?0:Input::id($rawVersion);
        $rows=$data['faixas']??null;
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
        return $this->db->atomic(fn()=>(new Operations($this->db))->run($key,'faixas_de_aula_curso_turno',
            ['idcurso'=>$course,'idturno'=>$shift,'versao'=>$version,'faixas'=>$periods],function()use($course,$shift,$version,$periods,$key){
                $this->owned('cursos',$course,true);
                $this->owned('turnos',$shift);
                $record=$this->configuration($course,$shift,true);
                if($version!==(int)($record['versao']??0))throw new RuleViolation('As faixas mudaram. Reabra o cadastro para conferir.');
                $common=$record['faixas_json']??null;
                $values=array_values($periods);
                if($record&&$this->periods($common,[])===$values)return ['versao'=>(string)$version,'faixas'=>$values];
                foreach($this->courseLinks($course,$shift,true) as $grade){
                    $this->applyPeriods($grade,$common,$periods,$grade['turma'].' · '.$grade['periodo']);
                }
                $fields=['faixas_json'=>wp_json_encode($values)];
                if($record){
                    $config=(int)$record['idconfig'];
                    $this->db->update('curso_turno_faixas',$config,$fields);
                }else{
                    $config=$this->db->insert('curso_turno_faixas',$fields+['idcurso'=>$course,'idturno'=>$shift]);
                }
                $this->db->audit('curso_turno_faixas',$config,'editar_faixas_de_aula',
                    $record?['faixas'=>$this->periods($common,[])]:null,['idcurso'=>$course,'idturno'=>$shift,'faixas'=>$values],$key);
                return ['versao'=>(string)($version+1),'faixas'=>$values];
            }));
    }

    // The caller holds the course and class locks in this order.
    public function changeClassShift(array $class,int $shift):void
    {
        $target=$this->owned('turnos',$shift);
        if(!(int)$target['ativo'])throw new RuleViolation('Selecione um turno ativo.');
        $course=(int)$class['idcurso'];
        $before=$this->configuration($course,(int)$class['idturno'],true);
        $after=$this->configuration($course,$shift,true);
        $grade=$this->db->row('SELECT idvinculo,faixas_json FROM '.$this->db->table('turma_grades')
            .' WHERE codcoligada=%d AND idturma=%d FOR UPDATE',[Coligadas::current(),(int)$class['idturma']]);
        if(!$grade)return;
        $periods=array_column($this->periods($after['faixas_json']??null,[]),null,'numero');
        if(!$after&&$this->lessons((int)$grade['idvinculo'],true))
            throw new RuleViolation('Cadastre as faixas de aula do curso no turno de destino antes de alterar o turno desta turma.');
        $this->applyPeriods($grade,$before['faixas_json']??null,$periods,$class['nome']);
    }

    private function applyPeriods(array $grade,?string $shared,array $periods,string $label):void
    {
        $link=(int)$grade['idvinculo'];
        $lessons=$this->lessons($link,true);
        $before=$this->periods($shared??$grade['faixas_json'],$lessons);
        $next=[];
        foreach($this->numbered($lessons,$before) as $lesson){
            $period=$periods[$lesson['numero']]??null;
            if(!$period)throw new RuleViolation('Inclua a Aula '.str_pad((string)$lesson['numero'],2,'0',STR_PAD_LEFT)
                .' nas faixas ou retire sua atribuição em '.$label.'.');
            $next[]=['dia_semana'=>$lesson['dia_semana'],'inicio'=>$period['inicio'],'fim'=>$period['fim'],'iddisciplina'=>$lesson['iddisciplina']];
        }
        try{$next=$this->sortAndCheck($next);}catch(RuleViolation $e){
            throw new RuleViolation($label.'. '.$e->getMessage());
        }
        if($lessons!==$next)$this->writeLessons($link,$next);
        $this->db->update('turma_grades',$link,['faixas_json'=>null]);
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
