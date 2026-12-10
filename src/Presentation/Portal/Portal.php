<?php
declare(strict_types=1);
namespace EducacionalERP\Presentation\Portal;
use EducacionalERP\Infrastructure\WordPress\{Access,MenuPolicy};
use EducacionalERP\Infrastructure\Database\Database;
use EducacionalERP\Presentation\Admin\Pages;
final class Portal
{
    public static function url(string $view='inicio'):string
    {
        $id=(int)get_option('ederp_portal_page',0);$url=$id?get_permalink($id):home_url('/portal-journey/');
        $url=add_query_arg('erp_tela',$view,$url?:home_url('/portal-journey/'));$period=$_GET['erp_periodo']??null;
        return is_string($period)&&($period==='todos'||preg_match('/^[1-9][0-9]{0,17}$/D',$period))?add_query_arg('erp_periodo',$period,$url):$url;
    }
    public static function setup():void
    {
        if(!Access::isAdmin())return;
        $existing=(int)get_option('ederp_portal_page',0);if($existing&&get_post_type($existing)==='page'&&get_post_status($existing)!=='trash'){if(get_post_status($existing)!=='publish')wp_update_post(['ID'=>$existing,'post_status'=>'publish']);return;}
        $id=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'Portal escolar','post_name'=>'portal-journey','post_content'=>'[erp_app]'],true);
        if(!is_wp_error($id))update_option('ederp_portal_page',(int)$id,false);
    }
    private static function loginAssets():void
    {
        wp_enqueue_style('ederp-login',plugins_url('assets/login.css',EDERP_FILE),['journey-ui'],EDERP_VERSION);
        wp_enqueue_script('ederp-login',plugins_url('assets/login.js',EDERP_FILE),[],EDERP_VERSION,true);
    }
    public function register():void
    {
        Authentication::register();
        add_action('wp_enqueue_scripts',static function(){
            global $post;
            if(!$post instanceof \WP_Post||!str_contains($post->post_content,'[erp_')||str_contains($post->post_content,'[erp_requerimento'))return;
            Pages::assets();
            wp_enqueue_style('journey-ui',plugins_url('assets/journey.css',EDERP_FILE),['ederp'],EDERP_VERSION);
            if(!is_user_logged_in()||in_array($_GET['erp_tela']??'',['recuperar_senha','redefinir_senha'],true))self::loginAssets();
            if(MenuPolicy::can('ajuda')&&(($_GET['erp_tela']??null)==='ajuda'||has_shortcode($post->post_content,'erp_ajuda'))){
                HelpWiki::assets();
            }
            $view=$_GET['erp_tela']??null;
            if((MenuPolicy::can('relatorios')&&($view==='relatorios'||has_shortcode($post->post_content,'erp_relatorios')))
                ||(MenuPolicy::can('meu_financeiro')&&($view==='meu_financeiro'||has_shortcode($post->post_content,'erp_financeiro')||has_shortcode($post->post_content,'erp_meu_financeiro')))){
                Reports::assets();
            }
        });
        add_action('admin_init',[self::class,'setup'],20);
        add_action('admin_init',static function(){if(is_user_logged_in()&&!Access::isAdmin()&&!wp_doing_ajax()){wp_safe_redirect(self::url());exit;}},1);
        add_filter('show_admin_bar',static fn($show)=>Access::isAdmin()?$show:false);
        add_filter('login_redirect',static function($to,$requested,$user){if($user instanceof \WP_User&&!in_array('administrator',$user->roles,true))return self::url();return $to;},10,3);
        add_filter('template_include',static function($file){if(is_page((int)get_option('ederp_portal_page',0))&&get_option('ederp_portal_page'))return dirname(__DIR__,3).'/templates/portal.php';return $file;});
        add_action('template_redirect',static function(){global $post;if($post instanceof \WP_Post&&str_contains($post->post_content,'[erp_')){if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);nocache_headers();}});
        add_action('template_redirect',[Reports::class,'download'],8);
        add_shortcode('erp_app',fn()=>$this->render('inicio'));
        add_shortcode('erp_portal',fn()=>$this->render('inicio'));
        foreach(MenuPolicy::MENUS as $key=>$label)add_shortcode('erp_'.$key,fn()=>$this->render($key));
        add_shortcode('erp_dados_academicos',fn()=>$this->render('meus_estudos'));
        add_shortcode('erp_financeiro',fn()=>$this->render('meu_financeiro'));
        add_shortcode('erp_gestao_financeira',fn()=>$this->render('gestao_financeira'));
        add_shortcode('erp_operacoes_financeiras',fn()=>$this->render('financeiro'));
        add_shortcode('erp_rematricula',fn()=>$this->render('renovacao'));
        add_shortcode('erp_menu',function(){Pages::assets();wp_enqueue_style('journey-ui',plugins_url('assets/journey.css',EDERP_FILE),['ederp'],EDERP_VERSION);return $this->nav();});
    }
    private function nav():string
    {
        if(!is_user_logged_in())return '';
        $html='<nav class="journey-menu" aria-label="Navegação do ERP">';
        foreach(MenuPolicy::available() as $key=>$label)$html.='<a href="'.esc_url(self::url($key)).'">'.esc_html($label).'</a>';
        return $html.'</nav>';
    }
    public function render(string $fallback):string
    {
        $view=isset($_GET['erp_tela'])?sanitize_key(wp_unslash($_GET['erp_tela'])):$fallback;
        Pages::assets();wp_enqueue_style('journey-ui',plugins_url('assets/journey.css',EDERP_FILE),['ederp'],EDERP_VERSION);
        wp_enqueue_script('journey-portal',plugins_url('assets/portal.js',EDERP_FILE),['ederp','ederp-family','ederp-person-fields'],EDERP_VERSION,true);
        wp_localize_script('journey-portal','JOURNEY',['view'=>$view,'menus'=>MenuPolicy::available(),'url'=>self::url(),'logout'=>Authentication::logoutUrl(),'school'=>\EducacionalERP\Infrastructure\WordPress\SchoolIdentity::read()['nome'],'logo'=>\EducacionalERP\Infrastructure\WordPress\SchoolIdentity::logo(),'name'=>wp_get_current_user()->display_name??'','admin'=>Access::isAdmin()]);
        $identity=\EducacionalERP\Infrastructure\WordPress\SchoolIdentity::read();$schoolName=esc_html($identity['nome']);$logoUrl=\EducacionalERP\Infrastructure\WordPress\SchoolIdentity::logo();
        $logo=$logoUrl?'<img src="'.esc_url($logoUrl).'" alt="'.$schoolName.'" width="245" height="56">':'<span class="erp-school-name">'.$schoolName.'</span>';
        if(!is_user_logged_in()||in_array($view,['recuperar_senha','redefinir_senha'],true)){self::loginAssets();return Authentication::render($logo,$view);}
        $firstName=(preg_split('/\s+/u',trim((string)wp_get_current_user()->display_name))[0]??'')?:'Minha conta';
        $account='<details class="journey-account-menu"><summary class="journey-account" aria-controls="journey-account-submenu" aria-expanded="false">'.get_avatar(get_current_user_id(),40).'<span class="journey-account-name">'.esc_html($firstName).'</span></summary><nav id="journey-account-submenu" class="journey-account-submenu" aria-label="Minha conta"><a href="'.esc_url(self::url('perfil')).'">Meu perfil</a><a class="journey-account-logout" href="'.esc_url(Authentication::logoutUrl()).'">Sair</a></nav></details>';
        ob_start();echo '<div class="journey-app ederp"><a class="journey-skip" href="#journey-content">Ir para o conteúdo</a><aside class="journey-sidebar"><a class="journey-brand" href="'.esc_url(self::url()).'">'.$logo.'</a>'.$this->nav().'<p class="journey-sidebar-note">Gestão escolar<br>'.$schoolName.'</p></aside><div class="journey-body"><header class="journey-header"><a href="'.esc_url(self::url()).'">'.$logo.'</a><span>Portal educacional</span>'.$account.'</header><main id="journey-content" class="journey-content" data-journey-screen="'.esc_attr($view).'" tabindex="-1">';
        if(!MenuPolicy::can($view))echo '<section class="ederp-card"><h1>Acesso indisponível</h1><p>Seu perfil não tem acesso a esta área.</p><a href="'.esc_url(self::url()).'">Voltar ao início</a></section>';
        elseif($view==='inicio'&&isset($_GET['m365_acesso']))Microsoft365Access::render(new Database($GLOBALS['wpdb']));
        elseif($view==='ajuda'){HelpWiki::assets();HelpWiki::render();}
        elseif($view==='relatorios'){Reports::render(new Database($GLOBALS['wpdb']));}
        elseif($view==='requerimentos_bolsa'){ScholarshipRequestPage::review();}
        elseif($view==='atendimentos')echo '<section class="erp-workflow" data-erp-screen="atendimentos"><p role="status">Carregando atendimentos...</p></section>';
        elseif($view==='documentos')echo '<section data-erp-documents><p role="status">Carregando documentos...</p></section>';
        elseif($view==='chat')echo '<section data-erp-chat><p role="status">Carregando conversas...</p></section>';
        elseif(in_array($view,['pessoas','alunos','professores','academico','matriculas','financeiro','gestao_financeira','contratos','bolsas','rematriculas','exportacao','importacao','requerimentos','configuracoes'],true)){
            $caps=['pessoas'=>'erp_gerenciar_pessoas','alunos'=>'erp_gerenciar_pessoas','professores'=>'erp_gerenciar_academico','academico'=>'erp_gerenciar_academico','matriculas'=>'erp_gerenciar_academico','financeiro'=>'erp_consultar_financeiro','gestao_financeira'=>'erp_consultar_gestao_financeira','contratos'=>'erp_gerenciar_contratos','bolsas'=>'erp_gerenciar_bolsas_descontos','rematriculas'=>'erp_gerenciar_academico','exportacao'=>'manage_options','requerimentos'=>'erp_gerenciar_pessoas','importacao'=>'manage_options','configuracoes'=>'manage_options'];
            (new Pages())->screen($view,MenuPolicy::MENUS[$view],$caps[$view]);
        }elseif($view==='meu_financeiro'){
            echo '<section data-ederp-portal="finance"><p role="status">Carregando...</p></section>';
            Reports::personalClearance(new Database($GLOBALS['wpdb']));
        }elseif(in_array($view,['meus_estudos','renovacao'],true))echo '<section data-ederp-portal="'.esc_attr(['meus_estudos'=>'academic','renovacao'=>'renew'][$view]).'"><p role="status">Carregando...</p></section>';
        else echo '<section data-journey-view="'.esc_attr($view).'"><p role="status">Carregando...</p></section>';
        echo '</main><footer class="journey-footer"><a href="https://paulomaeda.com" target="_blank" rel="noopener noreferrer">Desenvolvido por Paulo Maeda</a> · Versão '.esc_html(EDERP_VERSION).'</footer></div><nav class="journey-bottom" aria-label="Navegação rápida"></nav><dialog class="journey-drawer"><div class="journey-drawer-head"><h2>Seu portal</h2><button type="button" data-close-menu aria-label="Fechar menu">Fechar</button></div>'.$this->nav().'<a class="journey-logout" href="'.esc_url(Authentication::logoutUrl()).'">Sair da conta</a></dialog></div>';
        return ob_get_clean();
    }
}
