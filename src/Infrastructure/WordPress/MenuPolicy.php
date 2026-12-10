<?php
declare(strict_types=1);
namespace EducacionalERP\Infrastructure\WordPress;
use EducacionalERP\Domain\RuleViolation;
use EducacionalERP\Application\StudentMeetings;
final class MenuPolicy
{
    private const SCHOLARSHIP_CHECK='erp_conferir_requerimentos_bolsa';
    private const SCHOLARSHIP_DECISION='erp_decidir_requerimentos_bolsa';
    public const MENUS=['inicio'=>'Início','chat'=>'Conversas','usuarios'=>'Usuários','documentos'=>'Documentos dos alunos','pessoas'=>'Pessoas','alunos'=>'Alunos','atendimentos'=>'Atendimentos','professores'=>'Professores','academico'=>'Estrutura acadêmica','matriculas'=>'Matrículas','relatorios'=>'Relatórios','financeiro'=>'Financeiro','gestao_financeira'=>'Gestão financeira','contratos'=>'Contratos','bolsas'=>'Bolsas e descontos dos contratos','rematriculas'=>'Ofertas de rematrícula','meus_estudos'=>'Vida acadêmica','meu_financeiro'=>'Meu financeiro','renovacao'=>'Rematrícula','perfil'=>'Meu perfil','exportacao'=>'Exportação','requerimentos'=>'Requerimentos','requerimentos_bolsa'=>'Requerimentos de bolsa','importacao'=>'Importação','perfis'=>'Perfis e acessos','configuracoes'=>'Configurações','ajuda'=>'Ajuda'];
    private const ADMIN=['exportacao','importacao','perfis','configuracoes'];
    private const CAPS=['documentos'=>'erp_gerenciar_pessoas','requerimentos'=>'erp_gerenciar_pessoas','pessoas'=>'erp_gerenciar_pessoas','alunos'=>'erp_gerenciar_pessoas','professores'=>'erp_gerenciar_academico','academico'=>'erp_gerenciar_academico','matriculas'=>'erp_gerenciar_academico','rematriculas'=>'erp_gerenciar_academico','financeiro'=>'erp_consultar_financeiro','gestao_financeira'=>'erp_consultar_gestao_financeira','contratos'=>'erp_gerenciar_contratos','bolsas'=>'erp_gerenciar_bolsas_descontos'];
    public static function defaults(string $role):array
    {
        return match($role){
            'erp_financeiro'=>['financeiro'],
            'erp_supervisao','erp_coordenacao','erp_orientacao'=>['chat'],
            'erp_secretaria'=>['documentos','requerimentos','chat','usuarios','pessoas','alunos','professores','academico','matriculas','financeiro','rematriculas'],
            'erp_aluno'=>['meus_estudos'],
            'erp_responsavel_academico'=>['chat','meus_estudos','renovacao'],
            'erp_responsavel_financeiro'=>['chat','meu_financeiro','renovacao'],
            'erp_responsavel'=>['chat','meus_estudos','meu_financeiro','renovacao'],default=>[]};
    }
    public static function can(string $menu):bool
    {
        if(!isset(self::MENUS[$menu])||!is_user_logged_in())return false;
        if(Access::isAdmin())return true;
        if($menu==='atendimentos')return StudentMeetings::allowed();
        if(in_array($menu,['inicio','perfil'],true))return true;
        if($menu==='ajuda')return self::any(['requerimentos','pessoas','alunos','matriculas','documentos','usuarios']);
        if($menu==='relatorios')return ReportPolicy::available()!==[];
        if(in_array($menu,self::ADMIN,true))return false;
        return self::profileHasMenu(wp_get_current_user(),$menu)
            &&(!isset(self::CAPS[$menu])||current_user_can(self::CAPS[$menu]));
    }

    private static function profileHasMenu(\WP_User $user,string $menu):bool
    {
        $settings=get_option('ederp_menu_policy',[]);
        foreach($user->roles as $role){
            if(in_array($menu,$settings[$role]??self::defaults($role),true))return true;
        }
        return false;
    }
    public static function any(array $menus):bool {foreach($menus as $menu)if(self::can($menu))return true;return false;}
    public static function available():array {return array_filter(self::MENUS,fn($label,$key)=>self::can($key),ARRAY_FILTER_USE_BOTH);}
    /** Enforced in REST regardless of page/Referer; existing capability and student checks still apply. */
    public static function route(string $path,string $method):bool
    {
        if(Access::isAdmin())return true;
        if(str_starts_with($path,'/atendimentos/'))return str_ends_with($path,'/excluir')?StudentMeetings::canDelete():self::can('atendimentos');
        if(str_starts_with($path,'/modelos-aditivo')||preg_match('~^/contratos/[^/]+/aditivos(?:/|$)~',$path))return Access::canManageContracts();
        if(str_starts_with($path,'/requerimentos-bolsa'))return self::can('requerimentos_bolsa');
        if(str_starts_with($path,'/requerimentos-publicos'))return self::can('requerimentos');
        if(str_starts_with($path,'/retiradas-alunos'))return self::can('alunos');
        if(str_starts_with($path,'/api-pessoas'))return Access::isAdmin()||self::can('requerimentos');
        if(str_starts_with($path,'/documentos-alunos'))return self::can('documentos');
        if($path==='/matriculas/checklist')return $method==='GET'&&self::can('matriculas');
        if(str_starts_with($path,'/gestao-financeira'))return Access::canViewFinancialDashboard();
        if(str_starts_with($path,'/usuarios'))return self::can('usuarios');
        if(str_starts_with($path,'/exclusoes')||($path==='/configuracoes'&&$method!=='GET'))return false;
        if(str_starts_with($path,'/perfis')||str_starts_with($path,'/importacao')||str_starts_with($path,'/contas'))return false;
        $path=preg_replace('~^/integracao/(?=contratos/|descontos/|bolsas$)~','/',$path);
        if(in_array($path,['/assinatura-eletronica/configuracao','/assinatura-eletronica/documentos-aprovados'],true))return Access::isAdmin();
        if(preg_match('~^/contratos/[^/]+/assinatura(?:/|$)~',$path))return Access::canManageContracts();
        if($path==='/contratos'||preg_match('~^/alunos/[^/]+/contratos$~',$path))return Access::canReadContracts();
        if($method==='GET'&&preg_match('~^/contratos/[^/]+/resumo$~',$path))return Access::canReadContracts();
        if(preg_match('~^/contratos/[^/]+(?:/(?:excluir|assinar|pdf|regerar))?$~',$path))return Access::canManageContracts();
        if(str_starts_with($path,'/modelos-contrato'))return Access::canManageContracts()||($method==='GET'&&self::any(['matriculas','alunos','academico']));
        if($path==='/bolsas-alunos'||str_starts_with($path,'/bolsas-alunos/'))return Access::canManageDiscounts();
        if($path==='/bolsas')return $method==='GET'&&Access::canManageDiscounts();
        if(str_starts_with($path,'/bolsas-concedidas/')||str_starts_with($path,'/descontos/')||preg_match('~^/contratos/[^/]+/(?:bolsas|descontos|indicados|recalcular-indicacoes)$~',$path))return Access::canManageDiscounts();
        if(str_starts_with($path,'/contratos/')||str_starts_with($path,'/financeiro/pendentes'))return self::can('financeiro');
        if(str_starts_with($path,'/turmas/')&&str_ends_with($path,'/plano'))return self::any(['matriculas','alunos','academico']);
        if(str_starts_with($path,'/cadastros/'))return self::can(str_contains($path,'/pessoas')?'pessoas':(str_contains($path,'/alunos')?'alunos':'academico'));
        if(str_starts_with($path,'/curriculo'))return self::any(['academico','professores','configuracoes']);
        if(str_starts_with($path,'/opcoes/pessoas'))return self::any(['pessoas','alunos','professores','matriculas','financeiro']);
        if(str_starts_with($path,'/opcoes/'))return self::any(['academico','matriculas','alunos','rematriculas']);
        if(str_starts_with($path,'/secretaria/alunos'))return self::any(['alunos','matriculas']);
        if(str_starts_with($path,'/financeiro/alunos'))return self::can('financeiro');
        if(str_starts_with($path,'/pessoas/'))return self::can('pessoas');
        if(str_contains($path,'/ofertas-rematricula'))return self::can(str_starts_with($path,'/alunos/')?'renovacao':'rematriculas');
        if($path==='/rematriculas')return self::can('renovacao');
        if(str_ends_with($path,'/financeiro'))return self::any(['financeiro','meu_financeiro','alunos']);
        if($method==='GET'&&str_starts_with($path,'/lancamentos/')&&str_ends_with($path,'/recibo'))return self::any(['financeiro','meu_financeiro','alunos']);
        if(str_contains($path,'/responsaveis'))return self::can('alunos');
        if(str_contains($path,'/periodos')||str_starts_with($path,'/matriculas'))return self::any(['matriculas','alunos']);
        if(str_ends_with($path,'/matriculas'))return self::any(['alunos','matriculas','meus_estudos']);
        if(str_contains($path,'/lancamentos')||str_contains($path,'/baixas')||str_contains($path,'trocas-responsavel'))return self::can('financeiro');
        return true;
    }
    public static function canDecideScholarshipRequests(?\WP_User $user=null):bool
    {
        $user??=wp_get_current_user();
        if(!$user->exists())return false;
        $admin=in_array('administrator',$user->roles,true)&&user_can($user,'manage_options');
        if(!$admin&&!self::profileHasMenu($user,'requerimentos_bolsa'))return false;
        return (bool)array_intersect($user->roles,self::scholarshipDecisionRoles());
    }

    public static function canCheckScholarshipRequests(): bool
    {
        return self::can('requerimentos_bolsa')&&user_can(wp_get_current_user(),self::SCHOLARSHIP_CHECK);
    }

    public static function scholarshipDecisionRoles(): array
    {
        return array_keys(array_filter(wp_roles()->roles,static fn($role)=>!empty($role['capabilities'][self::SCHOLARSHIP_DECISION])));
    }

    public static function describe():array
    {
        Access::requireAdmin();$data=get_option('ederp_menu_policy',[]);$reportSettings=ReportPolicy::settings();$meetingSettings=(array)get_option(StudentMeetings::ROLE_OPTION,[]);$rows=[];
        foreach(wp_roles()->roles as $slug=>$r)$rows[]=StudentMeetings::rolePermissions($slug,$meetingSettings)+['slug'=>$slug,'nome'=>$r['name'],'menus'=>$data[$slug]??self::defaults($slug),'student_sections'=>get_option(StudentRecordPolicy::OPTION,[])[$slug]??[],'field_groups'=>get_option('ederp_field_group_policy',[])[$slug]??[],'user_permissions'=>UserPermissions::forRole($slug),'reports'=>$slug==='administrator'?array_keys(ReportPolicy::REPORTS):($reportSettings[$slug]??[]),'decidir_requerimentos_bolsa'=>!empty($r['capabilities'][self::SCHOLARSHIP_DECISION]),'conferir_requerimentos_bolsa'=>!empty($r['capabilities'][self::SCHOLARSHIP_CHECK]),'custom'=>str_starts_with($slug,'erp_custom_')];
        return ['student_sections'=>StudentRecordPolicy::SECTIONS,'field_groups'=>(new \EducacionalERP\Application\AdditionalFields(new \EducacionalERP\Infrastructure\Database\Database($GLOBALS['wpdb'])))->groups(),'user_actions'=>UserPermissions::ACTIONS,'reports'=>ReportPolicy::REPORTS,'roles'=>$rows,'menus'=>array_diff_key(self::MENUS,array_flip(['inicio','perfil','exportacao','importacao','perfis','configuracoes','ajuda','relatorios','atendimentos']))];
    }
    public static function save(array $data):array
    {
        Access::requireAdmin();$role=(string)($data['role']??'');$r=get_role($role);
        if(!$r||$role==='administrator')throw new RuleViolation('Perfil inválido ou reservado.');
        $menus=$data['menus']??[];
        if(!is_array($menus)||count($menus)>count(self::MENUS))throw new RuleViolation('Menus inválidos.');
        foreach($menus as $menu)if(!is_string($menu)||!isset(self::MENUS[$menu])||in_array($menu,self::ADMIN,true)||in_array($menu,['ajuda','relatorios','atendimentos'],true))throw new RuleViolation('Menu reservado ou inválido.');
        $meetingFields=array_intersect_key($data,array_flip(['acessar_atendimentos','excluir_atendimentos']));
        if($meetingFields){
            foreach($meetingFields as $value)if(!is_bool($value))throw new RuleViolation('Permissão de atendimento inválida.');
            $meetings=(array)get_option(StudentMeetings::ROLE_OPTION,[]);
            $meetings[$role]=$meetingFields+StudentMeetings::rolePermissions($role,$meetings);
            if(!$meetings[$role]['acessar_atendimentos'])$meetings[$role]['excluir_atendimentos']=false;
        }
        $scholarshipPermissions=['conferir_requerimentos_bolsa'=>self::SCHOLARSHIP_CHECK,'decidir_requerimentos_bolsa'=>self::SCHOLARSHIP_DECISION];
        foreach($scholarshipPermissions as $field=>$cap){
            if(array_key_exists($field,$data)&&!is_bool($data[$field]))throw new RuleViolation('Permissão de requerimento de bolsa inválida.');
        }
        $reportSettings=ReportPolicy::settings();
        if(array_key_exists('reports',$data))$reports=ReportPolicy::validate($data['reports']);
        if(isset($data['student_sections']))$sections=StudentRecordPolicy::validate($data['student_sections']);
        if(isset($data['field_groups'])){
            $ids=$data['field_groups'];if(!is_array($ids)||count($ids)>500)throw new RuleViolation('Grupos inválidos.');
            $known=array_column((new \EducacionalERP\Application\AdditionalFields(new \EducacionalERP\Infrastructure\Database\Database($GLOBALS['wpdb'])))->groups(),null,'idgrupo');
            $valid=[];foreach($ids as $id){$id=\EducacionalERP\Domain\Input::id($id);if(!isset($known[$id]))throw new RuleViolation('Grupo não encontrado.');$valid[]=(string)$id;}
            $groups=get_option('ederp_field_group_policy',[]);$groups[$role]=array_values(array_unique($valid));
        }
        if(isset($data['user_permissions'])){if(!is_array($data['user_permissions']))throw new RuleViolation('Permissões inválidas.');UserPermissions::save($role,$data['user_permissions']);}
        $menus=array_values(array_unique($menus));$all=get_option('ederp_menu_policy',[]);$all[$role]=$menus;
        foreach(array_unique(array_values(self::CAPS)) as $cap){$grant=false;foreach(self::CAPS as $menu=>$c)if($cap===$c&&in_array($menu,$menus,true))$grant=true;if($grant)$r->add_cap($cap);else $r->remove_cap($cap);}
        if(in_array('matriculas',$menus,true))$r->add_cap('erp_gerenciar_pessoas');
        if(isset($sections)){$policy=get_option(StudentRecordPolicy::OPTION,[]);$policy[$role]=$sections;update_option(StudentRecordPolicy::OPTION,$policy,false);}
        if(isset($groups))update_option('ederp_field_group_policy',$groups,false);
        if(isset($reports)){$reportSettings[$role]=$reports;update_option(ReportPolicy::OPTION,$reportSettings,false);}
        foreach($scholarshipPermissions as $field=>$cap){
            if(array_key_exists($field,$data)){
                if($data[$field])$r->add_cap($cap);
                else $r->remove_cap($cap);
            }
        }
        if(isset($meetings))update_option(StudentMeetings::ROLE_OPTION,$meetings,false);
        update_option('ederp_menu_policy',$all,false);return ['salvo'=>true];
    }
    public static function create(array $data):array
    {
        Access::requireAdmin();$name=\EducacionalERP\Domain\Input::text($data['nome']??null,60);$slug='erp_custom_'.sanitize_title($name);
        if(strlen($slug)>60||get_role($slug))throw new RuleViolation('Já existe um perfil com este nome, ou o nome é muito longo.');
        if(!add_role($slug,$name,['read'=>true]))throw new RuleViolation('Não foi possível criar o perfil.');
        return ['slug'=>$slug,'nome'=>$name];
    }
}
