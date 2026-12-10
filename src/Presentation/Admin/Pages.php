<?php
declare(strict_types=1);
namespace EducacionalERP\Presentation\Admin;
use EducacionalERP\Infrastructure\WordPress\Access;
final class Pages
{
    public function register(): void
    {
        add_menu_page('ERP Educacional','ERP Educacional','erp_acessar_admin','ederp',[$this,'home'],'dashicons-welcome-learn-more',26);
        foreach(['alunos'=>['Alunos','erp_gerenciar_pessoas'],'atendimentos'=>['Atendimentos','manage_options'],'professores'=>['Professores','erp_gerenciar_academico'],'pessoas'=>['Pessoas','erp_gerenciar_pessoas'],'academico'=>['Estrutura acadêmica','erp_gerenciar_academico'],'matriculas'=>['Matrículas','erp_gerenciar_academico'],
            'documentos'=>['Documentos dos alunos','erp_gerenciar_pessoas'],'financeiro'=>['Financeiro','erp_consultar_financeiro'],'gestao_financeira'=>['Gestão financeira','erp_consultar_gestao_financeira'],'contratos'=>['Contratos','erp_gerenciar_contratos'],'bolsas'=>['Bolsas e descontos dos contratos','erp_gerenciar_bolsas_descontos'],'rematriculas'=>['Rematrículas','erp_gerenciar_academico'],'exportacao'=>['Exportação','manage_options'],'requerimentos'=>['Requerimentos','erp_gerenciar_pessoas'],'importacao'=>['Importação','manage_options'],'usuarios'=>['Usuários e acessos','manage_options'],'perfis'=>['Perfis e acessos','manage_options'],'config'=>['Configurações','erp_configurar']] as $slug=>[$title,$cap]) {
            if(Access::isAdmin()&&in_array($slug,['contratos','bolsas','gestao_financeira'],true))$cap='manage_options';
            add_submenu_page('ederp',$title,$title,$cap,'ederp-'.$slug,fn()=>$this->screen($slug,$title,$cap));
        }
        if(Access::isAdmin())add_submenu_page('ederp','Excluir dados','Excluir dados','manage_options','ederp-excluir-dados',fn()=>$this->screen('excluir-dados','Excluir dados','manage_options'));
        add_action('admin_enqueue_scripts',function($hook){ if(str_contains((string)$hook,'ederp')) { self::assets(); } });
    }
    public static function assets(): void
    {
        global $post;
        $view=isset($_GET['erp_tela'])?sanitize_key((string)$_GET['erp_tela']):'';
        $adminPage=isset($_GET['page'])?sanitize_key((string)$_GET['page']):'';
        $meetingPage=in_array($view,['atendimentos','alunos'],true)||in_array($adminPage,['ederp-atendimentos','ederp-alunos'],true)
            ||($post instanceof \WP_Post&&preg_match('/\[erp_(alunos|atendimentos)\b/',$post->post_content));
        if($meetingPage&&\EducacionalERP\Application\StudentMeetings::allowed())wp_enqueue_editor();
        $photoPage=in_array(sanitize_key((string)($_GET['erp_tela']??'')),['pessoas','alunos','configuracoes'],true)||($post instanceof \WP_Post && preg_match('/\[erp_(pessoas|alunos|configuracoes)\b/',$post->post_content));
        if(current_user_can('upload_files') && (is_admin()||$photoPage)) { wp_enqueue_media(); }
        if(Access::isAdmin()){wp_enqueue_script('ederp-permanent-deletion',plugins_url('assets/permanent-deletion.js',EDERP_FILE),['ederp'],EDERP_VERSION,true);wp_enqueue_style('ederp-permanent-deletion',plugins_url('assets/permanent-deletion.css',EDERP_FILE),['ederp'],EDERP_VERSION);}
        wp_enqueue_script('ederp-financial-dashboard',plugins_url('assets/financial-dashboard.js',EDERP_FILE),['ederp'],EDERP_VERSION,true);
        wp_enqueue_style('ederp-financial-dashboard',plugins_url('assets/financial-dashboard.css',EDERP_FILE),['ederp'],EDERP_VERSION);
        wp_enqueue_script('ederp-contract-document',plugins_url('assets/contract-document.js',EDERP_FILE),['ederp'],EDERP_VERSION,true);
        wp_enqueue_script('ederp-contracts',plugins_url('assets/contracts.js',EDERP_FILE),['ederp','ederp-workflow','ederp-contract-document','ederp-action-menu'],EDERP_VERSION,true);
        wp_enqueue_style('ederp-contracts',plugins_url('assets/contracts.css',EDERP_FILE),['ederp'],EDERP_VERSION);
        wp_enqueue_script('ederp-document-notifications',plugins_url('assets/document-notifications.js',EDERP_FILE),['ederp'],EDERP_VERSION,true);
        wp_enqueue_script('ederp-family',plugins_url('assets/family-students.js',EDERP_FILE),['ederp','ederp-document-notifications'],EDERP_VERSION,true);
        wp_enqueue_style('ederp-family',plugins_url('assets/family-students.css',EDERP_FILE),['ederp'],EDERP_VERSION);
        wp_enqueue_script('ederp-person-fields',plugins_url('assets/person-fields.js',EDERP_FILE),[],EDERP_VERSION,true);
        wp_enqueue_script('ederp-chat',plugins_url('assets/chat.js',EDERP_FILE),['ederp'],EDERP_VERSION,true);
        wp_enqueue_style('ederp-chat',plugins_url('assets/chat.css',EDERP_FILE),['ederp'],EDERP_VERSION);
        wp_enqueue_script('ederp-history',plugins_url('assets/history.js',EDERP_FILE),['ederp'],EDERP_VERSION,true);
        wp_enqueue_script('ederp-export',plugins_url('assets/export.js',EDERP_FILE),['ederp'],EDERP_VERSION,true);
        wp_enqueue_script('ederp-educbank',plugins_url('assets/educbank.js',EDERP_FILE),['ederp'],EDERP_VERSION,true);
        wp_enqueue_script('ederp-admission-form',plugins_url('assets/admission-form.js',EDERP_FILE),[],EDERP_VERSION,true);
        wp_enqueue_style('ederp-admissions',plugins_url('assets/admissions.css',EDERP_FILE),['ederp'],EDERP_VERSION);
        wp_enqueue_script('ederp-admissions-management',plugins_url('assets/admissions-management.js',EDERP_FILE),['ederp','ederp-admission-form'],EDERP_VERSION,true);
        wp_enqueue_script('ederp-external-api',plugins_url('assets/external-api.js',EDERP_FILE),['ederp','ederp-person-fields','ederp-admissions-management'],EDERP_VERSION,true);
        wp_enqueue_script('ederp-scholarships',plugins_url('assets/scholarships.js',EDERP_FILE),['ederp'],EDERP_VERSION,true);
        wp_enqueue_script('ederp-responsive-tabs',plugins_url('assets/responsive-tabs.js',EDERP_FILE),[],EDERP_VERSION,true);
        wp_enqueue_script('ederp-curriculum',plugins_url('assets/curriculum.js',EDERP_FILE),['ederp'],EDERP_VERSION,true);
        wp_enqueue_script('ederp-import',plugins_url('assets/import.js',EDERP_FILE),['ederp'],EDERP_VERSION,true);
        wp_enqueue_style('ederp-fonts','https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap',[],'1');
        wp_enqueue_style('ederp',plugins_url('assets/app.css',EDERP_FILE),['ederp-fonts'],EDERP_VERSION);
        wp_enqueue_style('ederp-record-details',plugins_url('assets/record-details.css',EDERP_FILE),[],EDERP_VERSION);
        wp_add_inline_style('ederp',\EducacionalERP\Infrastructure\WordPress\SchoolIdentity::css());
        wp_enqueue_script('ederp-action-menu',plugins_url('assets/action-menu.js',EDERP_FILE),[],EDERP_VERSION,true);
        wp_enqueue_script('ederp-modals',plugins_url('assets/modals.js',EDERP_FILE),[],EDERP_VERSION,true);
        wp_enqueue_script('ederp',plugins_url('assets/app.js',EDERP_FILE),['ederp-modals','ederp-action-menu'],EDERP_VERSION,true);
        wp_localize_script('ederp','EDERP',['root'=>esc_url_raw(rest_url('erp-educacional/v1/')),'nonce'=>wp_create_nonce('wp_rest'),'assets'=>plugins_url('assets/',EDERP_FILE),'parentescos'=>\EducacionalERP\Domain\Relationships::LABELS,
            'studentSections'=>\EducacionalERP\Infrastructure\WordPress\StudentRecordPolicy::available(),
            'fieldGroups'=>get_option('ederp_schema_version')===\EducacionalERP\Infrastructure\Database\Installer::VERSION?(new \EducacionalERP\Application\AdditionalFields(new \EducacionalERP\Infrastructure\Database\Database($GLOBALS['wpdb'])))->groups():[],
            'additionalFields'=>get_option('ederp_schema_version')===\EducacionalERP\Infrastructure\Database\Installer::VERSION?(new \EducacionalERP\Application\AdditionalFields(new \EducacionalERP\Infrastructure\Database\Database($GLOBALS['wpdb'])))->all():[],
            'today'=>\EducacionalERP\Domain\Input::today(),'coligada'=>\EducacionalERP\Application\Coligadas::current(),'currentPeriod'=>\EducacionalERP\Application\SchoolSettings::current(),'period'=>sanitize_text_field((string)($_GET['erp_periodo']??(\EducacionalERP\Application\SchoolSettings::current()?:'todos'))),'front'=>!is_admin(),'portal'=>\EducacionalERP\Presentation\Portal\Portal::url(),'allowed'=>array_keys(\EducacionalERP\Infrastructure\WordPress\MenuPolicy::available()),'admin'=>admin_url('admin.php'),'caps'=>['deleteMeetings'=>\EducacionalERP\Application\StudentMeetings::canDelete(),'meetings'=>\EducacionalERP\Application\StudentMeetings::allowed(),'financialDashboard'=>Access::canViewFinancialDashboard(),'contracts'=>Access::canManageContracts(),'discounts'=>Access::canManageDiscounts(),'pickups'=>\EducacionalERP\Application\StudentPickup::permitted(),'documents'=>\EducacionalERP\Application\StudentDocuments::canReview(),'chat'=>\EducacionalERP\Infrastructure\WordPress\MenuPolicy::can('chat')&&(\EducacionalERP\Application\ChatService::all()||\EducacionalERP\Application\ChatService::eligible(wp_get_current_user())),'sendGuardianEmail'=>\EducacionalERP\Infrastructure\WordPress\MenuPolicy::any(['alunos','matriculas'])&&current_user_can('erp_gerenciar_pessoas'),'deleteFinance'=>Access::canDeleteFinancial(),'editFinance'=>current_user_can('erp_ajustar_lancamentos'),'generate'=>\EducacionalERP\Infrastructure\WordPress\Access::canGenerate(),'periods'=>\EducacionalERP\Application\SchoolSettings::canChoose()||\EducacionalERP\Application\SchoolSettings::canChoose('finance'),'people'=>current_user_can('erp_gerenciar_pessoas'),'academic'=>current_user_can('erp_gerenciar_academico'),'finance'=>current_user_can('erp_consultar_financeiro'),'settle'=>current_user_can('erp_baixar_lancamentos'),'adjust'=>current_user_can('erp_ajustar_lancamentos'),'reverse'=>current_user_can('erp_estornar_baixas'),'changeGuardian'=>current_user_can('erp_trocar_responsavel_financeiro'),'admin'=>\EducacionalERP\Infrastructure\WordPress\Access::isAdmin()]]);
        { wp_enqueue_script('ederp-workflow',plugins_url('assets/workflow.js',EDERP_FILE),['ederp','ederp-family','ederp-person-fields','ederp-history','ederp-educbank','ederp-external-api','ederp-scholarships','ederp-curriculum','ederp-responsive-tabs','ederp-contract-document'],EDERP_VERSION,true); }
    }
    public function home(): void
    {
        if(!current_user_can('erp_acessar_admin')) { return; }
        echo '<div class="wrap ederp"><h1>Secretaria escolar</h1><p>Cadastre a família, organize os responsáveis e acompanhe a matrícula pela ficha do aluno.</p><div class="erp-home-grid">';
        foreach(['pessoas'=>['1','Cadastre as pessoas','Cada pessoa recebe uma conta WordPress e pode assumir vários papéis.'],'alunos'=>['2','Abra a ficha do aluno','Selecione uma pessoa cadastrada como aluno e vincule os familiares.'],'matriculas'=>['3','Defina período e turma','Vincule ao período letivo e escolha uma turma disponível.']] as $slug=>$card) {
            echo '<a class="ederp-card erp-home-card" href="'.esc_url(admin_url('admin.php?page=ederp-'.$slug)).'"><span class="erp-step-number">'.esc_html($card[0]).'</span><h2>'.esc_html($card[1]).'</h2><p>'.esc_html($card[2]).'</p></a>';
        }
        echo '</div><p>Os dados, responsáveis e matrículas anteriores ficam reunidos na ficha de cada aluno.</p></div>';
    }
    public function screen(string $slug,string $title,string $cap): void
    {
        if($slug==='importacao' && !\EducacionalERP\Infrastructure\WordPress\Access::isAdmin()) { wp_die('Somente administradores.'); }
        if(!current_user_can($cap)&&!Access::isAdmin()) { wp_die('Sem permissão.');return; }
        if(in_array($slug,['config','configuracoes'],true)&&\EducacionalERP\Infrastructure\WordPress\SchemaMigration::pending()){
            $this->migration();return;
        }
        if(in_array($slug,['config','configuracoes'],true))(new ChatRecovery(new \EducacionalERP\Infrastructure\Database\Database($GLOBALS['wpdb'])))->notice();
        if(in_array($slug,['config','configuracoes'],true))(new BackupRecovery(new \EducacionalERP\Infrastructure\Database\Database($GLOBALS['wpdb'])))->notice();
        if($slug==='excluir-dados'){if(!Access::isAdmin()){wp_die('Somente administradores.');return;}echo '<div class="wrap ederp" data-erp-permanent-delete><p role="status">Carregando exclusão de dados...</p></div>';return;}
        if(in_array($slug,['contratos','bolsas'],true)){if(!($slug==='contratos'?Access::canManageContracts():Access::canManageDiscounts())){wp_die('Sem permissão.');return;}echo '<div class="wrap ederp" data-erp-contracts="'.($slug==='bolsas'?'discounts':'contracts').'"><p role="status">Carregando contratos...</p></div>';return;}
        if($slug==='gestao_financeira'){if(!Access::canViewFinancialDashboard()){wp_die('Sem permissão.');return;}echo '<div class="wrap ederp" data-erp-financial-dashboard><p role="status">Carregando Gestão financeira...</p></div>';return;}
        if($slug==='documentos'){echo '<div class="wrap ederp" data-erp-documents></div>';return;}
        if(in_array($slug,['alunos','atendimentos','professores','pessoas','matriculas','academico','exportacao','importacao','requerimentos','rematriculas','configuracoes'],true)) {
            echo '<div class="wrap ederp erp-workflow" data-erp-screen="'.esc_attr($slug).'"><p role="status">Carregando...</p></div>';
            return;
        }
        if($slug==='config'){echo '<div class="wrap ederp" data-erp-screen="configuracoes"></div>';}
        if(in_array($slug,['perfis','usuarios'],true)) { echo (new \EducacionalERP\Presentation\Portal\Portal())->render($slug);return; }
        echo '<div class="wrap ederp"><h1>'.esc_html($title).'</h1>';
        if($slug==='financeiro') {
            echo '<div class="erp-finance-shortcuts" role="group" aria-label="Gestão de contratos">';
            if(Access::canManageContracts())echo '<a class="erp-link-button" href="'.esc_url(is_admin()?admin_url('admin.php?page=ederp-contratos'):\EducacionalERP\Presentation\Portal\Portal::url('contratos')).'">Gerenciar contratos e modelos</a>';
            if(Access::canManageDiscounts())echo '<a class="erp-link-button" href="'.esc_url(is_admin()?admin_url('admin.php?page=ederp-bolsas'):\EducacionalERP\Presentation\Portal\Portal::url('bolsas')).'">Bolsas e descontos dos contratos</a>';
            echo '</div>';
            echo '<section class="erp-finance-workspace"><nav class="erp-tabs erp-finance-tabs" aria-label="Consultas financeiras"><button type="button" data-finance-tab="titles" aria-pressed="true" class="active">Lançamentos</button>';
            if(\EducacionalERP\Infrastructure\WordPress\Access::canGenerate())echo '<button type="button" data-finance-tab="pending" aria-pressed="false">Contratos aguardando parcelas</button>';
            echo '</nav>';
            if(\EducacionalERP\Infrastructure\WordPress\Access::canGenerate())echo '<section class="erp-finance-panel" data-ederp-pending data-finance-panel="pending" hidden><h2>Contratos aguardando parcelas</h2></section>';
            echo '<section class="erp-finance-panel" data-finance-panel="titles" data-ederp-finance-search></section><section class="erp-finance-operations"><h2>Operações financeiras</h2><p>Use as ações de cada lançamento ou abra uma operação abaixo.</p><div class="erp-finance-action-grid">';
            if(current_user_can('erp_baixar_lancamentos')) { $this->form('Registrar baixa','lancamentos/{id}/baixas',['id:number'=>'Lançamento','valor_pago'=>'Valor pago (ex.: 100.00)','data_pagamento:date'=>'Data do pagamento','forma_pagamento'=>'Forma de pagamento','referencia_externa?'=>'Referência externa']); }
            if(current_user_can('erp_trocar_responsavel_financeiro')) { $this->form('Trocar responsável financeiro','alunos/{id}/trocas-responsavel-financeiro',['id:number'=>'Aluno','codpessoa_nova:number'=>'Novo responsável financeiro','motivo'=>'Motivo']); }
            if(current_user_can('erp_ajustar_lancamentos')) { $this->form('Ajuste financeiro auditado','lancamentos/{id}/ajustes',['id:number'=>'Lançamento','componente'=>'Componente do ajuste','valor_delta'=>'Variação decimal (ex.: 10.00 ou -10.00)','motivo'=>'Motivo']); }
            if(current_user_can('erp_estornar_baixas')) { $this->form('Estornar baixa integral','baixas/{id}/estornos',['id:number'=>'Baixa','motivo'=>'Motivo']); }
            echo '</div></section></section>';
        } elseif($slug==='rematriculas') {
            $this->form('Publicar oferta de rematrícula','ofertas-rematricula',['codperiodo_destino:number'=>'Código do próximo período','idcurso_origem:number'=>'ID do curso de origem','idcurso_destino:number'=>'ID do curso de destino',
                'data_abertura:date'=>'Data de abertura','data_encerramento:date'=>'Data de encerramento','valor_total'=>'Valor total (ex.: 12000.00)','numero_parcelas:number'=>'Número de parcelas','primeiro_vencimento:date'=>'Primeiro vencimento','turmas'=>'IDs das turmas separados por vírgula','versao_termo'=>'Versão do termo','texto_termo:textarea'=>'Texto integral do termo']);
            echo '<p>O responsável verá as ofertas elegíveis no Portal e confirmará a renovação com aceite do termo.</p>';
        } elseif($slug==='config') {
            echo '<p><a href="'.esc_url(\EducacionalERP\Presentation\Portal\Portal::url()).'">Abrir portal escolar</a></p>';
            echo '<h2>Contas WordPress automáticas</h2><p>Cadastre as pessoas em Pessoas. A conta é criada automaticamente; envie o convite de senha pela tela Usuários e acessos quando desejar.</p>';
            echo '<h2>Banco de dados</h2><p>Versão instalada: '.esc_html((string)get_option('ederp_schema_version','não instalada')).'</p>';
            if(get_option('ederp_schema_error')) { echo '<p>'.esc_html((string)get_option('ederp_schema_error')).'</p>'; }
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ederp_migrate">';
            wp_nonce_field('ederp_migrate'); submit_button('Verificar/aplicar migrações'); echo '</form>';
        }
        echo '</div>';
    }
    private function migration():void
    {
        $installed=(string)get_option('ederp_schema_version','não instalada');
        $error=(string)get_option('ederp_schema_error','');
        echo '<section class="wrap ederp erp-migration"><h1>Atualização do banco de dados</h1><p>O ERP precisa concluir a atualização do banco para abrir as configurações.</p>';
        echo '<p>Versão instalada: <strong>'.esc_html($installed).'</strong> · Versão necessária: <strong>'.esc_html(\EducacionalERP\Infrastructure\Database\Installer::VERSION).'</strong></p>';
        if($error!=='')echo '<div class="notice notice-error" role="alert"><p><strong>Diagnóstico da última tentativa</strong></p><p style="overflow-wrap:anywhere">'.esc_html($error).'</p></div>';
        BackupRecovery::integrityReport();
        (new BackupRecovery(new \EducacionalERP\Infrastructure\Database\Database($GLOBALS['wpdb'])))->notice();
        echo '<p>A verificação pode ser repetida. Se houver um impedimento, a tela mostrará a tabela e a etapa que precisam de atenção.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ederp_migrate">';
        wp_nonce_field('ederp_migrate');
        echo '<p class="submit"><button type="submit" class="button button-primary">Verificar/aplicar migrações</button></p></form></section>';
    }
    private function form(string $title,string $route,array $fields): void
    {
        echo '<section class="erp-finance-action"><h3 hidden>'.esc_html($title).'</h3><form data-ederp-form="'.esc_attr($route).'" class="ederp-form">';
        foreach($fields as $spec=>$label) {
            [$key,$type]=array_pad(explode(':',$spec,2),2,'text'); $optional=str_ends_with($key,'?'); $key=rtrim($key,'?');
            echo '<label>'.esc_html($label);
            if($type==='textarea') { echo '<textarea name="'.esc_attr($key).'" rows="5"'.($optional?'':' required').'></textarea>'; }
            else { echo '<input name="'.esc_attr($key).'" type="'.esc_attr($type).'"'.($type==='number'?' min="1" step="1"':'').($optional?'':' required').'>'; }
            echo '</label>';
        }
        echo '<button class="button button-primary" type="submit">Confirmar</button><p role="status" class="ederp-status"></p></form></section>';
    }
}
