<?php
declare(strict_types=1);
namespace EducacionalERP\Application;
use EducacionalERP\Domain\{Store,Input,RuleViolation,Money,CadastroText};
use EducacionalERP\Infrastructure\WordPress\{Access,Accounts};
final class Curriculum
{
    public const TABLES=['subtipos_disciplina'=>'idsubtipo_disciplina','disciplinas'=>'iddisciplina','grades_curriculares'=>'idgrade','grade_disciplinas'=>'iditem','turma_grades'=>'idvinculo','professores'=>'idprofessor','professor_disciplinas'=>'idvinculo','professor_turmas'=>'idatribuicao','professor_valores_hora'=>'idvalor'];
    public function __construct(private Store $db){}
    private function owned(string $table,int $id,bool $lock=true):array{$r=$this->db->get($table,$id,$lock);if(isset($r['codcoligada'])&&(int)$r['codcoligada']!==Coligadas::current())throw new RuleViolation('Registro de outra coligada.');return $r;}
    public function listing():array
    {
        $out=[];foreach(array_keys(self::TABLES) as $t)$out[$t]=$this->db->rows('SELECT * FROM '.$this->db->table($t).' WHERE codcoligada=%d ORDER BY '.self::TABLES[$t],[Coligadas::current()]);
        foreach(['cursos','turnos','turmas','periodos_letivos','tipos_disciplina'] as $t)$out[$t]=$this->db->rows('SELECT * FROM '.$this->db->table($t).' WHERE codcoligada=%d',[Coligadas::current()]);
        foreach($out['professores'] as &$p){$person=$this->db->get('pessoas',(int)$p['codpessoa']);$p['nome']=$person['nome'];$p['email']=$person['email']??'';$p['data_nascimento']=$person['data_nascimento']??null;$p['usuario']=(new Accounts($this->db))->summary((int)$p['codpessoa'])['user_login']??'';$p['foto_url']=!empty($person['foto_attachment_id'])?wp_get_attachment_image_url((int)$person['foto_attachment_id'],'thumbnail'):null;}unset($p);return $out;
    }

    public function withSubjects(array $enrollments):array
    {
        $classes=[];
        foreach($enrollments as $row)if($row['status']==='cursando')$classes[(int)$row['idturma_atual']]=(int)$row['idturma_atual'];
        if(!$classes)return $enrollments;
        $links=$this->db->table('turma_grades');$items=$this->db->table('grade_disciplinas');$subjects=$this->db->table('disciplinas');
        $ids=implode(',',array_fill(0,count($classes),'%d'));
        $rows=$this->db->rows("SELECT g.idturma,d.nome FROM $links g
            JOIN $items i ON i.idgrade=g.idgrade AND i.codcoligada=g.codcoligada
            JOIN $subjects d ON d.iddisciplina=i.iddisciplina AND d.codcoligada=i.codcoligada AND d.ativo=1
            WHERE g.codcoligada=%d AND g.idturma IN ($ids) ORDER BY g.idturma,i.ordem,d.nome,d.iddisciplina",
            [Coligadas::current(),...array_values($classes)]);
        $byClass=[];
        foreach($rows as $row)$byClass[(int)$row['idturma']][]=$row['nome'];
        $hours=(new ClassSchedule($this->db))->forClasses(array_values($classes));
        foreach($enrollments as &$row)if($row['status']==='cursando'){
            $id=(int)$row['idturma_atual'];
            $row['disciplinas']=$byClass[$id]??[];
            $row['horario']=$hours[$id]??[];
        }
        unset($row);
        return $enrollments;
    }

    public function applyClassGrade(array $data,string $key):array
    {
        Access::requireAdmin();
        $gradeId=Input::id($data['idgrade']??null);
        $selected=$data['turmas']??null;
        if(!is_array($selected)||!array_is_list($selected)||!$selected||count($selected)>200)
            throw new RuleViolation('Selecione de 1 a 200 turmas para aplicar a grade.');
        $expected=[];
        foreach($selected as $row){
            if(!is_array($row))throw new RuleViolation('Seleção de turma inválida.');
            $classId=Input::id($row['idturma']??null);
            if(isset($expected[$classId]))throw new RuleViolation('A turma foi selecionada mais de uma vez.');
            $expected[$classId]=['idvinculo'=>isset($row['idvinculo'])?Input::id($row['idvinculo']):null,
                'versao'=>isset($row['versao'])?Input::id($row['versao']):null];
        }
        ksort($expected,SORT_NUMERIC);
        return $this->db->atomic(fn()=>(new Operations($this->db))->run($key,'aplicar_grade_turmas',
            ['idgrade'=>$gradeId,'turmas'=>$expected],function()use($gradeId,$expected,$key){
                $classes=[];
                foreach(array_keys($expected) as $id)$classes[$id]=$this->owned('turmas',$id);
                $grade=$this->owned('grades_curriculares',$gradeId);
                $created=0;$updated=0;$unchanged=0;
                foreach($classes as $id=>$class){
                    $before=$this->db->row('SELECT * FROM '.$this->db->table('turma_grades')
                        .' WHERE codcoligada=%d AND idturma=%d FOR UPDATE',[Coligadas::current(),$id]);
                    $current=['idvinculo'=>$before?(int)$before['idvinculo']:null,'versao'=>$before?(int)$before['versao']:null];
                    if($expected[$id]!==$current)throw new RuleViolation('A grade ou o horário da turma '.$class['nome'].' mudou. Reabra a seleção.');
                    $fields=$this->classGrade($class,$grade);
                    if($before&&(int)$before['idgrade']===$gradeId){$unchanged++;continue;}
                    if($before){$link=(int)$before['idvinculo'];$this->db->update('turma_grades',$link,$fields);$updated++;}
                    else{$link=$this->db->insert('turma_grades',$fields);$created++;}
                    $this->db->audit('turma_grades',$link,'aplicar_grade_lote',$before,$fields,$key);
                }
                return ['incluidas'=>$created,'atualizadas'=>$updated,'mantidas'=>$unchanged];
            }));
    }

    private function classGrade(array $class,array $grade):array
    {
        if(!(int)$grade['ativo']||(int)$grade['idcurso']!==(int)$class['idcurso'])
            throw new RuleViolation('A grade deve estar ativa e pertencer ao curso da turma.');
        $items=$this->db->table('grade_disciplinas');$teachers=$this->db->table('professor_turmas');
        $slots=$this->db->table('turma_horarios');$links=$this->db->table('turma_grades');
        $id=(int)$class['idturma'];$gradeId=(int)$grade['idgrade'];
        $allowed=array_flip(array_column($this->db->rows("SELECT iddisciplina FROM $items WHERE idgrade=%d FOR UPDATE",[$gradeId]),'iddisciplina'));
        foreach($this->db->rows("SELECT iddisciplina FROM $teachers WHERE idturma=%d FOR UPDATE",[$id]) as $assigned){
            if(!isset($allowed[$assigned['iddisciplina']]))
                throw new RuleViolation('A nova grade não contém uma disciplina com professor já atribuído na turma '.$class['nome'].'.');
        }
        foreach($this->db->rows("SELECT h.iddisciplina FROM $slots h JOIN $links g ON g.idvinculo=h.idvinculo AND g.codcoligada=h.codcoligada
            WHERE g.idturma=%d FOR UPDATE",[$id]) as $lesson){
            if(!isset($allowed[$lesson['iddisciplina']]))
                throw new RuleViolation('A nova grade não contém todas as disciplinas do horário da turma '.$class['nome'].'.');
        }
        return ['idturma'=>$class['idturma'],'idgrade'=>$grade['idgrade']];
    }
    private function amount(mixed $v):string {if(!is_scalar($v))throw new RuleViolation('Valor inválido.');$c=Money::cents((string)$v);if($c<0||$c>999999999999)throw new RuleViolation('Valor fora do limite.');return Money::format($c);}
    private function capable(int $prof,int $disc,int $period):void{$p=$this->owned('professores',$prof);$d=$this->owned('disciplinas',$disc);if(!(int)$p['ativo']||!(int)$d['ativo'])throw new RuleViolation('Professor ou disciplina inativo.');if(!$this->db->row('SELECT idvinculo FROM '.$this->db->table('professor_disciplinas').' WHERE idprofessor=%d AND iddisciplina=%d AND codperiodo=%d FOR UPDATE',[$prof,$disc,$period]))throw new RuleViolation('Vincule a disciplina ao professor no período letivo selecionado primeiro.');}
    public function save(string $table,array $d,string $key):array
    {
        Access::requireAdmin();if(!isset(self::TABLES[$table]))throw new RuleViolation('Cadastro inválido.');return $this->db->atomic(fn()=>(new Operations($this->db))->run($key,'curriculo_'.$table,$d,function()use($table,$d,$key){
            $class=$table==='turma_grades'?$this->owned('turmas',Input::id($d['idturma']??null)):null;
            $pk=self::TABLES[$table];$id=empty($d[$pk])?null:Input::id($d[$pk]);$before=$id?$this->owned($table,$id):null;if($before&&(string)($d['versao']??'')!==(string)$before['versao'])throw new RuleViolation('Cadastro alterado. Reabra o modal.');$r=[];
            switch($table){
                case 'subtipos_disciplina':$type=$this->owned('tipos_disciplina',Input::id($d['idtipo_disciplina']??null));if(!(int)$type['ativo'])throw new RuleViolation('Tipo inativo.');if($before&&(int)$before['idtipo_disciplina']!==(int)$type['idtipo_disciplina'])foreach(['disciplinas','historico_disciplinas'] as $t)if($this->db->row('SELECT * FROM '.$this->db->table($t).' WHERE idsubtipo_disciplina=%d',[$id]))throw new RuleViolation('Subtipo em uso não pode mudar de tipo.');$r=['nome'=>Input::text($d['nome']??null,120),'idtipo_disciplina'=>$type['idtipo_disciplina']];break;
                case 'disciplinas':$type=$this->owned('tipos_disciplina',Input::id($d['idtipo_disciplina']??null));if(!(int)$type['ativo'])throw new RuleViolation('Tipo de disciplina inativo.');$r=['codigo'=>CadastroText::upper(Input::text($d['codigo']??null,30)),'nome'=>CadastroText::upper(Input::text($d['nome']??null,120)),'idtipo_disciplina'=>$type['idtipo_disciplina'],'idsubtipo_disciplina'=>empty($d['idsubtipo_disciplina'])?null:Input::id($d['idsubtipo_disciplina'])];if($r['idsubtipo_disciplina']){$sub=$this->owned('subtipos_disciplina',(int)$r['idsubtipo_disciplina']);if(!(int)$sub['ativo']||(int)$sub['idtipo_disciplina']!==(int)$type['idtipo_disciplina'])throw new RuleViolation('Subtipo inativo ou pertencente a outro tipo.');}break;
                case 'grades_curriculares':$course=$this->owned('cursos',Input::id($d['idcurso']??null));if(!(int)$course['ativo'])throw new RuleViolation('Curso inativo.');if($before&&(int)$before['idcurso']!==(int)$course['idcurso']&&$this->db->row('SELECT idvinculo FROM '.$this->db->table('turma_grades').' WHERE idgrade=%d',[$id]))throw new RuleViolation('Grade em uso não pode mudar de curso.');$r=['codigo'=>CadastroText::upper(Input::text($d['codigo']??null,30)),'nome'=>CadastroText::upper(Input::text($d['nome']??null,120)),'idcurso'=>$course['idcurso']];break;
                case 'professores':$person=$this->db->get('pessoas',Input::id($d['codpessoa']??null),true);if(!(int)$person['ativo'])throw new RuleViolation('Pessoa inativa.');if($before&&(int)$before['codpessoa']!==(int)$person['codpessoa'])throw new RuleViolation('A pessoa do professor não pode ser substituída.');$r=['codpessoa'=>$person['codpessoa']];break;
                case 'grade_disciplinas':$grade=$this->owned('grades_curriculares',Input::id($d['idgrade']??null));$disc=$this->owned('disciplinas',Input::id($d['iddisciplina']??null));if(!(int)$grade['ativo']||!(int)$disc['ativo'])throw new RuleViolation('Grade ou disciplina inativa.');$r=['idgrade'=>$grade['idgrade'],'iddisciplina'=>$disc['iddisciplina'],'carga_horaria'=>$this->amount($d['carga_horaria']??'0'),'ordem'=>max(0,min(9999,(int)($d['ordem']??0)))];break;
                case 'turma_grades':$r=$this->classGrade($class,$this->owned('grades_curriculares',Input::id($d['idgrade']??null)));break;
                case 'professor_disciplinas':$prof=$this->owned('professores',Input::id($d['idprofessor']??null));$disc=$this->owned('disciplinas',Input::id($d['iddisciplina']??null));$period=$this->owned('periodos_letivos',Input::id($d['codperiodo']??null));$r=['idprofessor'=>$prof['idprofessor'],'iddisciplina'=>$disc['iddisciplina'],'codperiodo'=>$period['codperiodo']];break;
                case 'professor_valores_hora':case 'professor_turmas':$prof=Input::id($d['idprofessor']??null);$disc=Input::id($d['iddisciplina']??null);$period=$this->owned('periodos_letivos',Input::id($d['codperiodo']??null));$this->capable($prof,$disc,(int)$period['codperiodo']);$r=['idprofessor'=>$prof,'iddisciplina'=>$disc,'codperiodo'=>$period['codperiodo']];if($table==='professor_valores_hora')$r['valor_hora']=$this->amount($d['valor_hora']??null);else{$class=$this->owned('turmas',Input::id($d['idturma']??null));if((int)$class['codperiodo']!==(int)$period['codperiodo'])throw new RuleViolation('Turma de outro período.');$grade=$this->db->row('SELECT idgrade FROM '.$this->db->table('turma_grades').' WHERE idturma=%d FOR UPDATE',[(int)$class['idturma']]);if(!$grade||!$this->db->row('SELECT iditem FROM '.$this->db->table('grade_disciplinas').' WHERE idgrade=%d AND iddisciplina=%d FOR UPDATE',[(int)$grade['idgrade'],$disc]))throw new RuleViolation('Disciplina ausente na grade da turma.');$r['idturma']=$class['idturma'];}break;
            }
            if(in_array($table,['subtipos_disciplina','disciplinas','grades_curriculares','professores'],true)){if(isset($d['ativo'])&&!in_array($d['ativo'],[0,1,'0','1',false,true],true))throw new RuleViolation('Situação inválida.');$r['ativo']=(int)($d['ativo']??1);}
            if($table==='disciplinas'&&$before&&!$r['ativo']&&$this->db->row('SELECT idaula FROM '.$this->db->table('turma_horarios').' WHERE iddisciplina=%d LIMIT 1 FOR UPDATE',[$id]))
                throw new RuleViolation('Retire a disciplina dos horários das turmas antes de desativá-la.');
            // Reference identity remains immutable; remove unused links and create new ones.
            if($before&&!in_array($table,['subtipos_disciplina','disciplinas','grades_curriculares','professores','turma_grades'],true))foreach($r as $f=>$v)if(str_starts_with($f,'id')||$f==='codperiodo')if((string)$before[$f] !== (string)$v)throw new RuleViolation('Edite apenas os valores deste vínculo. Para mudar referências, exclua o vínculo sem dependências e crie outro.');
            if($before&&$table==='turma_grades'&&(int)$before['idturma']!==(int)$r['idturma'])throw new RuleViolation('A turma do vínculo não pode mudar.');
            if($id)$this->db->update($table,$id,$r);else $id=$this->db->insert($table,$r);if($table==='professores')(new Accounts($this->db))->sync((int)$r['codpessoa']);$after=$this->db->get($table,$id);$this->db->audit($table,$id,$before?'editar':'criar',$before,$after,$key);return $after;
        }));
    }
    public function remove(string $table,int $id,array $d,string $key):array
    {
        Access::requireAdmin();if(!isset(self::TABLES[$table]))throw new RuleViolation('Cadastro inválido.');return $this->db->atomic(function()use($table,$id,$d,$key){$before=$this->owned($table,$id);if((string)($d['versao']??'')!==(string)$before['versao'])throw new RuleViolation('Cadastro alterado.');$dependencies=['subtipos_disciplina'=>['disciplinas'=>'idsubtipo_disciplina','historico_disciplinas'=>'idsubtipo_disciplina'],'disciplinas'=>['grade_disciplinas'=>'iddisciplina','professor_disciplinas'=>'iddisciplina','professor_turmas'=>'iddisciplina','professor_valores_hora'=>'iddisciplina'],'grades_curriculares'=>['grade_disciplinas'=>'idgrade','turma_grades'=>'idgrade'],'professores'=>['professor_disciplinas'=>'idprofessor','professor_turmas'=>'idprofessor','professor_valores_hora'=>'idprofessor']];foreach($dependencies[$table]??[] as $t=>$f)if($this->db->row('SELECT * FROM '.$this->db->table($t)." WHERE $f=%d FOR UPDATE",[$id]))throw new RuleViolation('Existem vínculos dependentes. Remova-os antes de excluir.');
            if($table==='professor_disciplinas')foreach(['professor_turmas','professor_valores_hora'] as $t)if($this->db->row('SELECT * FROM '.$this->db->table($t).' WHERE idprofessor=%d AND iddisciplina=%d AND codperiodo=%d FOR UPDATE',[(int)$before['idprofessor'],(int)$before['iddisciplina'],(int)$before['codperiodo']]))throw new RuleViolation('Disciplina do professor possui turmas ou valores por período.');
            if($table==='turma_grades'&&$this->db->row('SELECT * FROM '.$this->db->table('professor_turmas').' WHERE idturma=%d FOR UPDATE',[(int)$before['idturma']]))throw new RuleViolation('A turma possui professores atribuídos.');
            if($table==='turma_grades'&&$this->db->row('SELECT idaula FROM '.$this->db->table('turma_horarios').' WHERE idvinculo=%d LIMIT 1 FOR UPDATE',[$id]))
                throw new RuleViolation('Limpe o horário da turma antes de remover sua grade.');
            if($table==='grade_disciplinas'&&$this->db->row('SELECT p.idatribuicao FROM '.$this->db->table('professor_turmas').' p JOIN '.$this->db->table('turma_grades').' g ON g.idturma=p.idturma WHERE g.idgrade=%d AND p.iddisciplina=%d FOR UPDATE',[(int)$before['idgrade'],(int)$before['iddisciplina']]))throw new RuleViolation('Disciplina possui professores nas turmas da grade.');
            if($table==='grade_disciplinas'&&$this->db->row('SELECT h.idaula FROM '.$this->db->table('turma_horarios').' h JOIN '.$this->db->table('turma_grades').' g ON g.idvinculo=h.idvinculo AND g.codcoligada=h.codcoligada WHERE g.idgrade=%d AND h.iddisciplina=%d LIMIT 1 FOR UPDATE',[(int)$before['idgrade'],(int)$before['iddisciplina']]))
                throw new RuleViolation('Retire a disciplina do horário das turmas antes de removê-la da grade.');
            $this->db->query('DELETE FROM '.$this->db->table($table).' WHERE '.self::TABLES[$table].'=%d',[$id]);if($table==='professores')(new Accounts($this->db))->sync((int)$before['codpessoa']);$this->db->audit($table,$id,'excluir',$before,[],$key);return ['excluido'=>true];});
    }
}
