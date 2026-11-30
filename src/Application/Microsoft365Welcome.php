<?php
declare(strict_types=1);
namespace EducacionalERP\Application;

use EducacionalERP\Domain\{EnrollmentStatus,Input,RuleViolation,Store};
use EducacionalERP\Infrastructure\Microsoft365\{InitialPassword,Settings};
use EducacionalERP\Infrastructure\WordPress\Access;
use EducacionalERP\Presentation\Portal\Portal;

final class Microsoft365Welcome
{
    private const TABLE='microsoft365_contas';
    public const OUTLOOK='https://outlook.office.com/mail/';

    public function __construct(private Store $db){}

    public static function url(int $id):string {return add_query_arg('m365_acesso',$id,Portal::url());}

    private function recipients(int $studentPerson):array
    {
        $students=$this->db->table('alunos');$enrollments=$this->db->table('matriculas');$periods=$this->db->table('periodos_letivos');
        $links=$this->db->table('aluno_responsaveis');$people=$this->db->table('pessoas');$companies=$this->db->table('coligadas');
        return $this->db->rows("SELECT DISTINCT g.codpessoa,g.email,c.nome AS escola FROM $students a
            JOIN $companies c ON c.codcoligada=a.codcoligada AND c.ativo=1
            JOIN $people p ON p.codpessoa=a.codpessoa AND p.ativo=1
            JOIN $links r ON r.idaluno=a.idaluno AND r.codcoligada=a.codcoligada
            JOIN $people g ON g.codpessoa=r.codpessoa_responsavel AND g.ativo=1
            WHERE a.codpessoa=%d AND a.ativo=1 AND g.codpessoa<>a.codpessoa AND r.fim_vigencia IS NULL
            AND r.inicio_vigencia<=UTC_TIMESTAMP() AND (r.responsavel_academico=1 OR r.responsavel_financeiro=1)
            AND EXISTS (SELECT 1 FROM $enrollments m JOIN $periods pl ON pl.codperiodo=m.codperiodo
                WHERE m.idaluno=a.idaluno AND m.codcoligada=a.codcoligada AND m.excluido_em IS NULL
                AND pl.data_fim>=%s AND m.status IN ".EnrollmentStatus::sql().') ORDER BY g.codpessoa,c.nome',[$studentPerson,Input::today()]);
    }

    public function view(int $id,bool $reveal=false):array
    {
        if(!is_user_logged_in()||!Microsoft365Accounts::available()||!Settings::ready())throw new RuleViolation('Acesso inicial indisponível. Procure o colégio.');
        $tenant=Settings::read()['tenant'];
        $work=function()use($id,$tenant,$reveal){
            $table=$this->db->table(self::TABLE);
            $row=$this->db->row("SELECT * FROM $table WHERE idconta=%d AND tenant=%s".($reveal?' FOR UPDATE':''),[$id,$tenant]);
            $person=(new Access($this->db))->person();
            if(!$row||$row['situacao']!=='ativa'||(!Access::isAdmin()&&(!$person||!in_array($person,array_map('intval',array_column($this->recipients((int)$row['codpessoa']),'codpessoa')),true))))throw new RuleViolation('Acesso inicial indisponível para esta conta.');
            $p=$this->db->get('pessoas',(int)$row['codpessoa']);
            $available=!empty($row['senha_inicial'])&&$row['acesso_expira_em']>gmdate('Y-m-d H:i:s');
            $result=['aluno'=>$p['nome'],'email'=>$row['upn'],'disponivel'=>$available];
            if(!$reveal)return $result;
            if(!$available)throw new RuleViolation('A senha inicial expirou ou já foi exibida. Solicite a redefinição ao colégio.');
            $password=InitialPassword::decrypt($row['senha_inicial'],$row);
            $this->db->update(self::TABLE,$id,['senha_inicial'=>null]);
            return $result+['senha'=>$password];
        };
        return $reveal?$this->db->atomic($work):$work();
    }

    /** Runs after provisioning, under the Microsoft 365 worker lock. */
    public function process(array $settings,int $limit=3):void
    {
        $table=$this->db->table(self::TABLE);$now=gmdate('Y-m-d H:i:s');
        $old=gmdate('Y-m-d H:i:s',time()-14*86400);
        $expired=$this->db->rows("SELECT idconta FROM $table WHERE tenant=%s AND senha_inicial IS NOT NULL AND
            (acesso_expira_em<=%s OR (acesso_expira_em IS NULL AND tentativa_criacao_em<=%s)) LIMIT 30",[$settings['tenant'],$now,$old]);
        foreach($expired as $row)$this->db->update(self::TABLE,(int)$row['idconta'],['senha_inicial'=>null]);
        $this->db->query("UPDATE $table SET aviso_status='expirado' WHERE tenant=%s AND aviso_status='pendente' AND acesso_expira_em<=%s",[$settings['tenant'],$now]);
        if(!$settings['avisar_responsaveis'])return;
        $rows=$this->db->rows("SELECT * FROM $table WHERE tenant=%s AND situacao='ativa' AND aviso_status='pendente'
            AND aviso_apos<=%s AND acesso_expira_em>%s ORDER BY aviso_apos,idconta LIMIT %d",[$settings['tenant'],$now,$now,$limit]);
        foreach($rows as $row)$this->notify($row);
    }

    private function notify(array $row):void
    {
        $id=(int)$row['idconta'];$person=(int)$row['codpessoa'];$sent=(array)json_decode($row['aviso_entregas']??'[]',true);
        $targets=[];
        foreach($this->recipients($person) as $guardian){
            $email=strtolower(trim((string)$guardian['email']));
            if(is_email($email)&&!preg_match('/[\r\n]/',$email))$targets[$email]=$guardian['escola'];
        }
        $tries=(int)$row['aviso_tentativas']+1;
        if(!$targets){
            $this->db->update(self::TABLE,$id,['aviso_status'=>$tries>=5?'sem_contato':'pendente','aviso_tentativas'=>$tries,'aviso_apos'=>gmdate('Y-m-d H:i:s',time()+3600)]);
            return;
        }
        $name=$this->db->get('pessoas',$person)['nome'];$url=self::url($id);$failed=false;
        foreach($targets as $email=>$school){
            $recipient=hash('sha256',$email);
            if(isset($sent[$recipient]))continue;
            $current=$this->db->get(self::TABLE,$id);
            if($current['situacao']!=='ativa'||(int)$current['geracao']!==(int)$row['geracao'])return;
            $body="$school\n\nOlá! A caixa de e-mail institucional de $name está disponível.\n\nUsuário: {$row['upn']}\nOutlook: ".self::OUTLOOK."\n\nPara consultar a senha temporária, entre no Portal Escolar com sua conta de responsável:\n$url\n\nA senha pode ser exibida uma única vez por até 7 dias após a criação da caixa. A Microsoft pedirá que o aluno altere a senha no primeiro acesso. Se ela já foi exibida ou expirou, fale com a secretaria.\n";
            try{$ok=wp_mail($email,'E-mail institucional do aluno disponível',$body)===true;}catch(\Throwable){$ok=false;}
            if($ok){$sent[$recipient]=true;$this->db->update(self::TABLE,$id,['aviso_entregas'=>wp_json_encode($sent)]);}else $failed=true;
        }
        $this->db->update(self::TABLE,$id,['aviso_status'=>$failed?($tries>=5?'falha':'pendente'):'enviado',
            'aviso_tentativas'=>$tries,'aviso_apos'=>$failed?gmdate('Y-m-d H:i:s',time()+min(3600,300*2**$tries)):null]);
    }
}
