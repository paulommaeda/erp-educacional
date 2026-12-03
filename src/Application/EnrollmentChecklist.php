<?php
declare(strict_types=1);
namespace EducacionalERP\Application;

use EducacionalERP\Domain\{EnrollmentStatus,Input,RuleViolation,Store};
use EducacionalERP\Infrastructure\WordPress\{AccountInvitations,MenuPolicy};
use EducacionalERP\Infrastructure\Educbank\Settings as EducbankSettings;
use EducacionalERP\Infrastructure\Microsoft365\Settings as MailSettings;

final class EnrollmentChecklist
{
    private const COMPLETED=['reservado','cursando','ativa','aprovado','reprovado'];
    public const PAGE_SIZE=20;

    public function __construct(private Store $db) {}

    public function listing(array $query):array
    {
        if(!MenuPolicy::can('matriculas'))throw new RuleViolation('Seu perfil não pode consultar o checklist de matrículas.');
        $company=Coligadas::current();
        $period=SchoolSettings::resolve($query['codperiodo']??null);
        $periods=$this->db->table('periodos_letivos');
        if(!$period||!$this->db->row("SELECT codperiodo FROM $periods WHERE codperiodo=%d AND codcoligada=%d",[$period,$company])){
            throw new RuleViolation('Selecione um período letivo desta coligada.');
        }
        $classes=$this->db->table('turmas');
        $class=($query['idturma']??'')===''?null:Input::id($query['idturma']);
        if($class!==null&&!$this->db->row("SELECT idturma FROM $classes WHERE idturma=%d AND codperiodo=%d AND codcoligada=%d",[$class,$period,$company])){
            throw new RuleViolation('Selecione uma turma do período letivo consultado.');
        }
        $search=$query['search']??'';
        if(!is_string($search)||strlen($search)>191)throw new RuleViolation('Informe um nome ou RA válido.');
        $page=max(1,min(100000,(int)($query['page']??1)));
        $students=$this->db->table('alunos');
        $people=$this->db->table('pessoas');
        $enrollments=$this->db->table('matriculas');
        $links=$this->db->table('aluno_periodos');
        $classFilter=$class===null?'':' AND e.idturma_atual=%d';
        $open=EnrollmentStatus::sql();
        $from=" FROM $students a JOIN $people p ON p.codpessoa=a.codpessoa
            LEFT JOIN $enrollments m ON m.idmatricula=(
                SELECT e.idmatricula FROM $enrollments e WHERE e.idaluno=a.idaluno
                  AND e.codcoligada=a.codcoligada AND e.codperiodo=%d AND e.excluido_em IS NULL$classFilter
                ORDER BY CASE WHEN e.status IN $open THEN 0 WHEN e.status IN ('aprovado','reprovado') THEN 1 ELSE 2 END,e.idmatricula DESC LIMIT 1)
            LEFT JOIN $classes t ON t.idturma=m.idturma_atual AND t.codcoligada=a.codcoligada
            WHERE a.codcoligada=%d AND a.ativo=1 AND p.ativo=1";
        $args=$class===null?[$period,$company]:[$period,$class,$company];
        if($class===null){
            $from.=" AND (m.idmatricula IS NOT NULL OR EXISTS(
                SELECT 1 FROM $links v WHERE v.idaluno=a.idaluno AND v.codcoligada=a.codcoligada
                  AND v.codperiodo=%d AND v.status='aguardando_turma' AND v.idmatricula IS NULL))";
            $args[]=$period;
        }else $from.=' AND m.idmatricula IS NOT NULL';
        if(trim($search)!==''){
            $term='%'.strtr(trim($search),['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $from.=" AND (p.nome LIKE %s ESCAPE '!' OR a.ra LIKE %s ESCAPE '!')";
            array_push($args,$term,$term);
        }
        $total=(int)$this->db->row('SELECT COUNT(*) AS n'.$from,$args)['n'];
        $educbank=EducbankSettings::read($company);
        $summary=['total'=>$total,'page'=>$page,'per_page'=>self::PAGE_SIZE,'microsoft365'=>MailSettings::bound()&&MailSettings::read()['tenant']!=='',
            'educbank_ambiente'=>$educbank['ambiente']];
        $rows=$this->db->rows('SELECT a.idaluno,a.codpessoa,a.ra,a.tipo_aluno,p.nome AS aluno,t.nome AS turma,m.idmatricula,m.status'.$from.
            ' ORDER BY p.nome,a.ra,a.idaluno LIMIT %d OFFSET %d',[...$args,self::PAGE_SIZE,($page-1)*self::PAGE_SIZE]);
        if(!$rows)return ['items'=>[]]+$summary;

        $ids=array_map('intval',array_column($rows,'idaluno'));
        $mail=(new Microsoft365Accounts($this->db))->statusFor(array_map('intval',array_column($rows,'codpessoa')));
        $guardians=$this->guardians($ids,$company);
        $peopleIds=array_map('intval',array_column($rows,'codpessoa'));
        foreach($guardians as $group)array_push($peopleIds,...array_map('intval',array_column($group,'codpessoa_responsavel')));
        $accounts=$this->accountStates(array_values(array_unique($peopleIds)));
        [$types,$uploads]=$this->documentData($ids,$company);
        $enrollmentIds=array_values(array_filter(array_column($rows,'idmatricula')));
        $signed=$this->signedContracts($enrollmentIds,$company);
        $sentEducbank=$this->sentToEducbank($enrollmentIds,$company,$educbank);
        $items=[];
        foreach($rows as $row){
            $student=(int)$row['idaluno'];
            $links=$guardians[$student]??[];
            $roles=['aluno'=>[(int)$row['codpessoa']],'academico'=>[],'financeiro'=>[]];
            foreach($links as $guardian){
                foreach(['academico','financeiro'] as $role){
                    if((int)$guardian['responsavel_'.$role]===1)$roles[$role][]=(int)$guardian['codpessoa_responsavel'];
                }
            }
            $sent=$password=[];
            foreach($roles as $role=>$persons){
                $sent[$role]=$password[$role]=$persons!==[];
                foreach($persons as $person){
                    $sent[$role]=$sent[$role]&&($accounts[$person]['enviado']??false);
                    $password[$role]=$password[$role]&&($accounts[$person]['ok']??false);
                }
            }
            $conditions=DocumentChecklist::conditionsFor($links,$row['tipo_aluno']);
            $documents=false;$missing=false;
            foreach($types as $type){
                if(!($conditions[$type['condicao']]??false))continue;
                $status=$uploads[$student][$type['idtipo_documento']]??null;
                $uploaded=in_array($status,['pendente','aprovado'],true);
                $documents=$documents||$uploaded;
                $missing=$missing||$status==='rejeitado'||((int)$type['obrigatorio']===1&&!$uploaded);
            }
            $enrolled=in_array($row['status'],self::COMPLETED,true);
            $items[]=['ra'=>$row['ra'],'aluno'=>$row['aluno'],'turma'=>$row['turma'],'situacao'=>$row['status']??'aguardando_turma',
                'matriculado'=>$enrolled,'documentos'=>$documents&&!$missing,'envio_usuario'=>!in_array(false,$sent,true),
                'senha_alterada'=>!in_array(false,$password,true),'contrato_assinado'=>$enrolled&&isset($signed[$row['idmatricula']]),
                'educbank_enviado'=>isset($sentEducbank[$row['idmatricula']]),
                'envio_por_papel'=>$sent,'senha_por_papel'=>$password,'email_institucional'=>$mail[$row['codpessoa']]??null];
        }
        return ['items'=>$items]+$summary;
    }

    private function guardians(array $ids,int $company):array
    {
        $links=$this->db->table('aluno_responsaveis');$people=$this->db->table('pessoas');
        $slots=self::slots($ids);
        $rows=$this->db->rows("SELECT v.idaluno,v.codpessoa_responsavel,v.parentesco,v.responsavel_academico,v.responsavel_financeiro
            FROM $links v JOIN $people p ON p.codpessoa=v.codpessoa_responsavel
            WHERE v.codcoligada=%d AND v.idaluno IN ($slots) AND v.fim_vigencia IS NULL
              AND v.inicio_vigencia<=UTC_TIMESTAMP() AND p.ativo=1",[$company,...$ids]);
        $groups=[];
        foreach($rows as $row)$groups[$row['idaluno']][]=$row;
        return $groups;
    }

    private function accountStates(array $ids):array
    {
        $accounts=$this->db->table('pessoa_usuarios');$slots=self::slots($ids);
        $rows=$this->db->rows("SELECT codpessoa,wp_user_id FROM $accounts WHERE codpessoa IN ($slots)",$ids);
        if($rows)update_meta_cache('user',array_map('intval',array_column($rows,'wp_user_id')));
        $states=[];
        foreach($rows as $row)$states[$row['codpessoa']]=AccountInvitations::summary((int)$row['wp_user_id']);
        return $states;
    }

    private function documentData(array $ids,int $company):array
    {
        $types=$this->db->table('tipos_documento_aluno');$docs=$this->db->table('aluno_documentos');$slots=self::slots($ids);
        $active=$this->db->rows("SELECT idtipo_documento,condicao,obrigatorio FROM $types WHERE codcoligada=%d AND ativo=1",[$company]);
        if(!$active)return [[],[]];
        $rows=$this->db->rows("SELECT d.idaluno,d.idtipo_documento,d.status FROM $docs d
            JOIN (SELECT MAX(iddocumento) AS ultimo FROM $docs
                  WHERE codcoligada=%d AND idaluno IN ($slots) GROUP BY idaluno,idtipo_documento) recent ON recent.ultimo=d.iddocumento",
            [$company,...$ids]);
        $uploads=[];
        foreach($rows as $row)$uploads[$row['idaluno']][$row['idtipo_documento']]=$row['status'];
        return [$active,$uploads];
    }

    private function signedContracts(array $ids,int $company):array
    {
        if(!$ids)return [];
        $contracts=$this->db->table('contratos');$slots=self::slots($ids);
        $rows=$this->db->rows("SELECT DISTINCT idmatricula FROM $contracts
            WHERE codcoligada=%d AND idmatricula IN ($slots) AND assinado_em IS NOT NULL AND excluido_em IS NULL AND status<>'cancelado'",[$company,...$ids]);
        return array_fill_keys(array_column($rows,'idmatricula'),true);
    }

    private static function slots(array $ids):string
    {
        return implode(',',array_fill(0,count($ids),'%d'));
    }

    private function sentToEducbank(array $ids,int $company,array $settings):array
    {
        $tenant=EducbankSettings::scope($settings)['tenant'];
        if(!$ids||$tenant==='')return [];
        $queue=$this->db->table('educbank_fila');$slots=self::slots($ids);
        // A later update can put a previously confirmed enrollment back on the queue.
        $rows=$this->db->rows("SELECT idlocal FROM $queue
            WHERE codcoligada=%d AND ambiente=%s AND tenant=%s AND tipo='matricula' AND idlocal IN ($slots)
              AND idremoto IS NOT NULL AND hash_sincronizado IS NOT NULL",[$company,$settings['ambiente'],$tenant,...$ids]);
        return array_fill_keys(array_column($rows,'idlocal'),true);
    }
}
