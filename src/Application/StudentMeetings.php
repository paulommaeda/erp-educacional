<?php
declare(strict_types=1);

namespace EducacionalERP\Application;

use EducacionalERP\Domain\{ContractMarkup,EnrollmentStatus,Input,RuleViolation,Store};
use EducacionalERP\Infrastructure\WordPress\Access;
use EducacionalERP\Infrastructure\Pdf\ContractPdf;

final class StudentMeetings
{
    public function __construct(private Store $db) {}

    public const ROLE_OPTION='ederp_meeting_permissions';
    private const PROFESSIONAL_ROLES=['erp_coordenacao','erp_orientacao'];

    public static function rolePermissions(string $role,array $configured):array
    {
        return (is_array($configured[$role]??null)?$configured[$role]:[])+[
            'acessar_atendimentos'=>$role==='administrator'||in_array($role,self::PROFESSIONAL_ROLES,true),
            'excluir_atendimentos'=>$role==='administrator'
        ];
    }

    private static function permitted(string $action):bool
    {
        if(!is_user_logged_in())return false;
        if(Access::isAdmin())return true;
        $configured=(array)get_option(self::ROLE_OPTION,[]);
        foreach(wp_get_current_user()->roles as $role){
            $permissions=self::rolePermissions($role,$configured);
            if($permissions['acessar_atendimentos']===true&&$permissions[$action]===true)return true;
        }
        return false;
    }

    public static function allowed():bool {return self::permitted('acessar_atendimentos');}
    public static function canDelete():bool {return self::permitted('excluir_atendimentos');}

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
        $rows=$this->db->rows("SELECT idatendimento,titulo,data_atendimento,ra_snapshot,nome_snapshot,periodo_snapshot,turma_snapshot FROM $table
            WHERE codcoligada=%d AND idaluno=%d ORDER BY data_atendimento DESC,idatendimento DESC LIMIT 21 OFFSET %d",
            [Coligadas::current(),$id,($page-1)*20]);
        $items=[];
        foreach(array_slice($rows,0,20) as $row){
            $row=$this->withClass($student,$row);
            unset($row['ra_snapshot'],$row['nome_snapshot']);
            $items[]=$row;
        }
        return ['aluno'=>$student,'items'=>$items,'page'=>$page,'more'=>count($rows)>20,'hoje'=>Input::today()];
    }

    public function professionals():array
    {
        $this->requireAccess();
        $users=get_users(['role__in'=>self::PROFESSIONAL_ROLES,'fields'=>['ID','display_name','user_login'],'orderby'=>'display_name']);
        return ['items'=>array_map(fn($user)=>['id'=>(int)$user->ID,'nome'=>self::userName($user)],$users),
            'atual'=>get_current_user_id()];
    }

    private static function userName(object $user):string
    {
        return trim((string)$user->display_name)!==''?(string)$user->display_name:(string)$user->user_login;
    }

    private function professional(array $data,?array $before,int $actor):array
    {
        if($before&&!array_key_exists('realizado_por_wp_user_id',$data))return [];
        $id=Input::id($data['realizado_por_wp_user_id']??$actor);
        if($before&&(int)$before['realizado_por_wp_user_id']===$id)return [];
        $user=get_userdata($id);
        if(!$user||!array_intersect($user->roles,self::PROFESSIONAL_ROLES))
            throw new RuleViolation('Selecione quem realizou o atendimento entre Coordenação e Orientação.');
        return ['realizado_por_wp_user_id'=>$id,'realizado_por_nome'=>mb_substr(self::userName($user),0,191)];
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
        $record=$this->withClass($this->student($student),$this->record($student,$id));
        if(!$record['realizado_por_nome']){
            $author=get_userdata((int)$record['autor_wp_user_id']);
            $record['realizado_por_nome']=$author?self::userName($author):'Usuário '.$record['autor_wp_user_id'];
        }
        return $record;
    }

    public function pdf(int $student,int $id):array
    {
        $record=$this->detail($student,$id);
        $school=ContractPrint::school($this->db,(int)$record['codcoligada']);
        $document=['numero'=>$record['titulo'],'assinatura_numero_snapshot'=>null,'tipo_documento'=>'atendimento',
            'formato_texto'=>'html','termo_snapshot'=>$record['texto'],'atendimento'=>$record];
        return ['nome'=>$record['titulo'].'.pdf','mime'=>'application/pdf','conteudo'=>base64_encode(ContractPdf::render($document,$school))];
    }

    public function save(int $student,?int $id,array $data,string $key):array
    {
        $this->requireAccess();
        if(array_diff(array_keys($data),['data_atendimento','texto','realizado_por_wp_user_id','versao']))throw new RuleViolation('Dados do atendimento inválidos.');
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
                $fields=['texto'=>$body,'data_atendimento'=>$date,'editor_wp_user_id'=>$actor]+$this->professional($data,$before,$actor);
                if(!$before||$before['turma_snapshot']==='SEM TURMA'||$before['data_atendimento']!==$date)$fields+=$this->identity($pupil,$date,$before);
                if($id)$this->db->update('aluno_atendimentos',$id,$fields);
                else $id=$this->db->insert('aluno_atendimentos',$fields+['idaluno'=>$student,'autor_wp_user_id'=>$actor]);
                // The written notes are kept in the document, outside the general audit trail.
                $this->db->audit('aluno_atendimentos',$id,$before?'editar':'criar',null,['idaluno'=>$student,'data_atendimento'=>$date,'realizado_por_wp_user_id'=>$fields['realizado_por_wp_user_id']??$before['realizado_por_wp_user_id']??null],$key);
                return ['idatendimento'=>$id];
            }
        ));
    }

    public function delete(int $student,int $id,array $data,string $key):array
    {
        if(!self::canDelete())throw new RuleViolation('Seu perfil não pode excluir atendimentos.');
        if(array_keys($data)!==['versao'])throw new RuleViolation('Informe a versão do atendimento.');
        $version=Input::id($data['versao']);
        return $this->db->atomic(fn()=>(new Operations($this->db))->run($key,'excluir_atendimento',
            ['idaluno'=>$student,'idatendimento'=>$id,'versao'=>$version],function()use($student,$id,$version,$key){
                $this->student($student,true);
                $row=$this->record($student,$id,true);
                if((int)$row['versao']!==$version)throw new RuleViolation('O atendimento mudou. Reabra antes de excluir.');
                $table=$this->db->table('aluno_atendimentos');
                $this->db->audit('aluno_atendimentos',$id,'excluir',null,['idaluno'=>$student,'data_atendimento'=>$row['data_atendimento']],$key);
                $this->db->query("DELETE FROM $table WHERE idatendimento=%d AND codcoligada=%d",[$id,Coligadas::current()]);
                return ['excluido'=>true];
            }
        ));
    }

    private function withClass(array $student,array $record):array
    {
        if($record['turma_snapshot']!=='SEM TURMA')return $record;
        $identity=$this->identity($student,$record['data_atendimento'],$record);
        return $identity['turma_snapshot']==='SEM TURMA'?$record:$identity+$record;
    }

    private function identity(array $student,string $date,?array $previous):array
    {
        $periods=$this->db->table('periodos_letivos');$enrollments=$this->db->table('matriculas');
        $company=Coligadas::current();
        $open=EnrollmentStatus::sql();$current=SchoolSettings::current();$today=Input::today();
        $enrollment=$this->db->row("SELECT m.idmatricula,m.idturma_atual,m.status,p.codigo FROM $enrollments m
            JOIN $periods p ON p.codperiodo=m.codperiodo AND p.codcoligada=m.codcoligada
            WHERE m.codcoligada=%d AND m.idaluno=%d AND m.excluido_em IS NULL
            AND (m.status IN $open OR (m.status IN ('aprovado','reprovado') AND (p.codperiodo=%d OR (m.data_matricula<=%s AND p.data_inicio<=%s AND p.data_fim>=%s))))
            ORDER BY CASE
                WHEN m.status IN ('cursando','ativa') AND p.codperiodo=%d THEN 0
                WHEN m.status IN ('cursando','ativa') AND p.data_inicio<=%s AND p.data_fim>=%s THEN 1
                WHEN m.status='reservado' AND p.codperiodo=%d THEN 2
                WHEN m.status IN ('cursando','ativa') THEN 3
                WHEN m.status IN ('aprovado','reprovado') AND p.codperiodo=%d THEN 4
                WHEN m.status='reservado' THEN 5 ELSE 6 END,
                p.data_inicio DESC,m.data_matricula DESC,m.idmatricula DESC LIMIT 1",
            [$company,$student['idaluno'],$current,$date,$date,$date,$current,$today,$today,$current,$current]);
        $period=$enrollment['codigo']??$this->db->row("SELECT codigo FROM $periods WHERE codcoligada=%d AND data_inicio<=%s AND data_fim>=%s
            ORDER BY CASE WHEN codperiodo=%d THEN 0 ELSE 1 END,data_inicio DESC,codperiodo DESC LIMIT 1",[$company,$date,$date,$current])['codigo']??'SEM PERÍODO';
        $class='SEM TURMA';
        if($enrollment){
            $class=EnrollmentStatus::open($enrollment['status'])
                ?$this->db->get('turmas',(int)$enrollment['idturma_atual'])['nome']
                :$this->classAt($enrollment,$date);
        }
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
