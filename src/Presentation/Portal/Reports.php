<?php
declare(strict_types=1);
namespace EducacionalERP\Presentation\Portal;

use EducacionalERP\Application\{AnnualClearance,Coligadas,ContractFinancialSummary,Contracts,EnrollmentReports,InstallmentReport,Operations,SchoolSettings,StudentRoster};
use EducacionalERP\Domain\{Input,RuleViolation,Store};
use EducacionalERP\Infrastructure\Database\Database;
use EducacionalERP\Infrastructure\Pdf\{AnnualClearancePdf,ContractsReportPdf,DetailedInstallmentReportPdf,EnrollmentSignaturesPdf,InstallmentReportPdf,StudentRosterPdf};
use EducacionalERP\Infrastructure\WordPress\{Access,MenuPolicy,ReportPolicy,SchemaMigration,SchoolIdentity};

final class Reports
{
    private const ALL_CLASSES='todas';

    private static function studentLink(string $name,mixed $id):string
    {
        if(!(int)$id||!MenuPolicy::can('alunos')||(!Access::isAdmin()&&!current_user_can('erp_gerenciar_pessoas')))return esc_html($name);
        return '<a class="erp-record-link" href="'.esc_url(add_query_arg('aluno',(string)$id,Portal::url('alunos'))).'">'.esc_html($name).'</a>';
    }

    public static function assets():void
    {
        wp_enqueue_style('ederp-reports',plugins_url('assets/reports.css',EDERP_FILE),['journey-ui'],EDERP_VERSION);
        wp_enqueue_script('ederp-report-excel',plugins_url('assets/report-excel.js',EDERP_FILE),[],EDERP_VERSION,true);
        wp_enqueue_script('ederp-reports',plugins_url('assets/reports.js',EDERP_FILE),['ederp-report-excel'],EDERP_VERSION,true);
    }

    public static function render(Store $db):void
    {
        $available=ReportPolicy::available();
        $report=$_GET['relatorio']??array_key_first($available);
        $url=Portal::url('relatorios');
        echo '<section class="erp-reports"><h1>Relatórios</h1><nav class="erp-report-menu" aria-label="Relatórios disponíveis">';
        foreach($available as $key=>$title){
            echo '<a href="'.esc_url(add_query_arg('relatorio',$key,$url)).'"'.($report===$key?' aria-current="page"':'').'>'.esc_html($title).'</a>';
        }
        echo '</nav>';
        if(!is_string($report)||!isset($available[$report])){
            echo '<p role="alert">Seu perfil não tem acesso a este relatório.</p></section>';
            return;
        }
        echo '<section class="ederp-card"><h2>'.esc_html($available[$report]).'</h2>';
        if(SchemaMigration::pending()){
            echo '<p role="status">Atualize o banco do ERP para gerar este relatório.</p></section></section>';
            return;
        }
        if($report==='parcelas'){
            self::installments(new InstallmentReport($db),add_query_arg('relatorio',$report,$url));
            echo '</section>';
            return;
        }
        if($report==='parcelas_detalhadas'){
            self::detailedInstallments(new InstallmentReport($db),add_query_arg('relatorio',$report,$url));
            echo '</section>';
            return;
        }
        if($report==='contratos'){
            self::contracts($db,add_query_arg('relatorio',$report,$url));
            echo '</section>';
            return;
        }
        if($report==='quitacao_anual'){
            self::annualClearance($db,add_query_arg('relatorio',$report,$url));
            echo '</section>';
            return;
        }

        $service=new EnrollmentReports($db);
        $periods=$service->periods();
        if(!$periods){
            echo '<p>Nenhum período letivo cadastrado nesta coligada.</p></section></section>';
            return;
        }
        $current=SchoolSettings::current();
        $period=isset($periods[$current])?$current:(int)array_key_first($periods);
        $classValue='';
        $statuses=[];
        $fields=StudentRoster::fields(null);
        $preview=null;
        $error='';
        $classes=$service->classes($period);
        try{
            $requestedPeriod=$_GET['relatorio_periodo']??$_GET['erp_periodo']??null;
            if($requestedPeriod!==null&&$requestedPeriod!=='todos'){
                $period=self::period($periods,$requestedPeriod);
                $classes=$service->classes($period);
            }
            if($report==='alunos'){
                $statuses=StudentRoster::statuses($_GET['relatorio_situacao']??[]);
                $fields=self::studentFields();
            }
            $requestedClass=$_GET['relatorio_turma']??'';
            if($requestedClass!==''){
                $class=self::classId($classes,$requestedClass);
                $classValue=$class===null?self::ALL_CLASSES:(string)$class;
                $preview=self::rows($service,$report,$periods[$period],$classes,$class,$statuses,$fields,true);
            }
        }catch(RuleViolation $e){
            $error=$e->getMessage();
        }

        self::filters(add_query_arg('relatorio',$report,$url),$report,$periods,$classes,$period,$classValue,$statuses,$fields,$preview!==null);
        if($error)echo '<p class="erp-feedback error" role="alert">'.esc_html($error).'</p>';
        if(!$classes)echo '<p>Nenhuma turma neste período letivo.</p>';
        echo '</section>';
        if($preview!==null){
            $logo=self::logo();
            if($report==='alunos'){
                self::studentPreview($preview,$logo,$fields);
            }else{
                foreach($preview as $sheet)self::signaturePreview($sheet,$logo);
            }
        }
        echo '</section>';
    }

    private static function filters(string $url,string $report,array $periods,array $classes,int $period,string $class,array $statuses,array $fields,bool $ready):void
    {
        self::openFilters($url);
        echo '<label>Período Letivo <select name="relatorio_periodo">';
        foreach($periods as $id=>$item){
            $label=$item['codigo']===$item['descricao']?$item['codigo']:$item['codigo'].' · '.$item['descricao'];
            echo '<option value="'.esc_attr((string)$id).'"'.selected($period,(int)$id,false).'>'.esc_html($label).'</option>';
        }
        echo '</select></label><label>Turma <select name="relatorio_turma"><option value="">Selecione a turma</option>';
        echo '<option value="'.self::ALL_CLASSES.'"'.selected($class,self::ALL_CLASSES,false).'>Todas</option>';
        foreach($classes as $id=>$item){
            $label=$item['codigo']===$item['nome']?$item['nome']:$item['nome'].' · '.$item['codigo'];
            echo '<option value="'.esc_attr((string)$id).'"'.selected($class,(string)$id,false).'>'.esc_html($label).'</option>';
        }
        echo '</select></label>';
        if($report==='alunos'){
            self::statusFilter($statuses);
            self::fieldFilter($fields);
        }

        $params=[
            'relatorio_periodo'=>$period,'relatorio_turma'=>$class,
            'relatorio_pdf'=>$ready?wp_create_nonce(self::nonce($report,$period,$class,$statuses,$fields)):null,
        ];
        if($statuses)$params['relatorio_situacao']=$statuses;
        if($report==='alunos')$params['relatorio_campos']=$fields;
        self::closeFilters($ready?add_query_arg($params,$url):null);
    }

    private static function openFilters(string $url):void
    {
        wp_parse_str((string)wp_parse_url($url,PHP_URL_QUERY),$query);
        echo '<form method="get" action="'.esc_url(explode('?',$url,2)[0]).'" class="erp-report-filters" data-erp-report-filters>';
        foreach($query as $key=>$value){
            if(is_scalar($value))echo '<input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr($value).'">';
        }
    }

    private static function closeFilters(?string $download):void
    {
        echo '<div class="erp-report-actions"><button type="submit">Ver na tela</button>';
        if($download!==null){
            echo '<a class="erp-link-button" data-erp-report-download href="'.esc_url($download).'">Salvar em PDF</a>';
            echo '<button type="button" class="erp-secondary" data-erp-report-download data-erp-report-excel hidden>Exportar para Excel</button>';
            echo '<span role="status" data-erp-excel-status></span>';
        }
        echo '</div></form>';
    }

    private static function installments(InstallmentReport $service,string $url):void
    {
        $student=null;
        $month=null;
        $sheets=null;
        $error='';
        if(isset($_GET['relatorio_aluno'],$_GET['relatorio_mes'])){
            try{
                [$student,$month]=InstallmentReport::filters($_GET['relatorio_aluno'],$_GET['relatorio_mes']);
                $sheets=$service->sheets($student,$month);
            }catch(RuleViolation $e){
                $error=$e->getMessage();
            }
        }
        $studentValue=$student===null?'todos':(string)$student;
        $monthValue=$month??'todos';
        self::openFilters($url);
        echo '<label>Aluno <select name="relatorio_aluno"><option value="todos">Todos</option>';
        foreach($service->students() as $item){
            $id=(string)$item['idaluno'];
            echo '<option value="'.esc_attr($id).'"'.selected($studentValue,$id,false).'>'.esc_html($item['nome'].' · RA '.$item['ra']).'</option>';
        }
        echo '</select></label><label>Mês de vencimento <select name="relatorio_mes"><option value="todos">Todos</option>';
        $months=$service->months();
        if($month!==null&&!in_array($month,$months,true))$months[]=$month;
        foreach($months as $key){
            echo '<option value="'.esc_attr($key).'"'.selected($monthValue,$key,false).'>'.esc_html(InstallmentReport::monthLabel($key)).'</option>';
        }
        echo '</select></label>';
        self::closeFilters($sheets===null?null:add_query_arg([
            'relatorio_aluno'=>$studentValue,'relatorio_mes'=>$monthValue,
            'relatorio_pdf'=>wp_create_nonce(self::installmentNonce($student,$month)),
        ],$url));
        if($error)echo '<p class="erp-feedback error" role="alert">'.esc_html($error).'</p>';
        echo '</section>';
        if($sheets===null)return;
        $logo=self::logo();
        foreach($sheets as $sheet){
            $label=esc_html($sheet['month']);
            echo '<article class="erp-signature-sheet erp-roster-sheet" aria-label="Parcelas de '.esc_attr($sheet['month']).'">'.$logo;
            echo '<h3 class="erp-installment-report-month">'.$label.'</h3>';
            echo '<div class="erp-roster-scroll" role="region" aria-label="Tabela de parcelas" tabindex="0"><table class="erp-roster-table erp-installment-report-table" data-erp-excel-sheet="'.esc_attr($sheet['month']).'"><thead><tr>';
            foreach(InstallmentReport::COLUMNS as $column)echo '<th scope="col">'.esc_html($column).'</th>';
            echo '</tr></thead><tbody>';
            foreach($sheet['rows'] as $index=>$row){
                echo '<tr>';
                foreach($row as $column=>$value)echo '<td>'.($column===1?self::studentLink($value,$sheet['student_ids'][$index]??null):esc_html($value)).'</td>';
                echo '</tr>';
            }
            if(!$sheet['rows'])echo '<tr><td colspan="6">Nenhuma parcela encontrada para os filtros selecionados.</td></tr>';
            echo '</tbody><tfoot>';
            foreach($sheet['totals'] as $total){
                echo '<tr><th scope="row" colspan="2">'.esc_html($total['label']).'</th><td>'.esc_html($total['original']).'</td>'
                    .'<td colspan="2"></td><td>'.esc_html($total['net']).'</td></tr>';
            }
            echo '</tfoot></table></div></article>';
        }
    }

    private static function detailedInstallmentFilters(array $input):array
    {
        $filters=[];
        foreach(InstallmentReport::DETAIL_FILTERS as $key){
            if(array_key_exists('parc_'.$key,$input))$filters[$key]=$input['parc_'.$key];
        }
        return InstallmentReport::detailFilters($filters);
    }

    private static function detailedInstallments(InstallmentReport $service,string $url):void
    {
        $rows=null;$error='';
        try{
            $filters=self::detailedInstallmentFilters($_GET);
            if(isset($_GET['parc_status']))$rows=$service->details($filters);
        }catch(RuleViolation $e){
            $error=$e->getMessage();
            $filters??=InstallmentReport::detailFilters([]);
        }
        self::openFilters($url);
        $classes=[];$students=[];
        foreach($service->detailClasses() as $item)$classes[$item['idturma']]=$item['nome'].' · '.$item['periodo'];
        foreach($service->students() as $item)$students[$item['idaluno']]=$item['nome'].' · RA '.$item['ra'];
        foreach([
            'turma'=>['Turma',[''=>'Todas']+$classes],
            'aluno'=>['Aluno',[''=>'Todos']+$students],
            'status'=>['Status',[''=>'Todos']+InstallmentReport::DETAIL_STATUSES],
        ] as $key=>[$label,$options]){
            echo '<label>'.esc_html($label).'<select name="parc_'.esc_attr($key).'">';
            foreach($options as $value=>$name)echo '<option value="'.esc_attr((string)$value).'"'.selected($filters[$key],$value,false).'>'.esc_html($name).'</option>';
            echo '</select></label>';
        }
        foreach(['competencia'=>['Competência','month'],'vencimento_inicio'=>['Vencimento de','date'],'vencimento_fim'=>['Vencimento até','date']] as $key=>[$label,$type]){
            echo '<label>'.esc_html($label).'<input name="parc_'.esc_attr($key).'" type="'.esc_attr($type).'" value="'.esc_attr($filters[$key]).'"></label>';
        }
        $download=['relatorio_pdf'=>wp_create_nonce(self::detailedInstallmentNonce($filters))];
        foreach($filters as $key=>$value)$download['parc_'.$key]=$value;
        self::closeFilters($rows===null?null:add_query_arg($download,$url));
        if($error)echo '<p class="erp-feedback error" role="alert">'.esc_html($error).'</p>';
        echo '</section>';
        if($rows===null)return;
        echo '<article class="erp-signature-sheet erp-roster-sheet" aria-label="Parcelas detalhadas">'.self::logo().'<h3>Parcelas detalhadas</h3>'
            .'<div class="erp-roster-scroll" role="region" aria-label="Tabela de parcelas detalhadas" tabindex="0"><table class="erp-roster-table erp-detailed-installment-table" data-erp-excel-sheet="Parcelas detalhadas"><thead><tr>';
        foreach(InstallmentReport::DETAIL_COLUMNS as $column)echo '<th scope="col">'.esc_html($column).'</th>';
        echo '</tr></thead><tbody>';
        foreach($rows as $row){
            echo '<tr>';
            foreach($row['columns'] as $column=>$value){
                echo $column===8
                    ?'<td><span class="erp-report-payment-status '.esc_attr($row['status']).'">'.esc_html($value).'</span></td>'
                    :'<td>'.($column===1?self::studentLink($value,$row['idaluno']??null):esc_html($value)).'</td>';
            }
            echo '</tr>';
        }
        if(!$rows)echo '<tr><td colspan="'.count(InstallmentReport::DETAIL_COLUMNS).'">Nenhuma parcela encontrada para os filtros selecionados.</td></tr>';
        echo '</tbody></table></div></article>';
    }

    private static function detailedInstallmentNonce(array $filters):string
    {
        return 'ederp_relatorio_parcelas_detalhadas_'.Coligadas::current().'_'.hash('sha256',serialize($filters));
    }

    private static function contractFilters(Store $db,array $input):array
    {
        $current=SchoolSettings::current();
        $period=$input['contratos_periodo']??($current?(string)$current:'todos');
        $class=$input['contratos_turma']??self::ALL_CLASSES;
        $signature=$input['contratos_assinatura']??'';
        $status=$input['contratos_situacao']??'';
        $search=$input['contratos_busca']??'';
        if(!is_string($search)||!is_string($signature)||!is_string($status))throw new RuleViolation('Filtros de contrato inválidos.');
        $period=$period==='todos'?'todos':(string)Input::id($period);
        $class=$class===self::ALL_CLASSES?self::ALL_CLASSES:(string)Input::id($class);
        $enrollment=new EnrollmentReports($db);
        $periods=$enrollment->periods();
        if($period!=='todos'&&!isset($periods[$period]))throw new RuleViolation('Selecione um período letivo desta coligada.');
        $classes=$period==='todos'?[]:$enrollment->classes((int)$period);
        if($class!==self::ALL_CLASSES&&!isset($classes[$class]))throw new RuleViolation('Selecione uma turma deste período letivo.');
        $values=['contratos_periodo'=>$period,'contratos_turma'=>$class,'contratos_assinatura'=>$signature,'contratos_situacao'=>$status,'contratos_busca'=>trim(wp_unslash($search))];
        $query=['codperiodo'=>$period,'idturma'=>$class===self::ALL_CLASSES?null:$class,'assinatura'=>$signature,'status'=>$status,'search'=>$values['contratos_busca']];
        return [$values,$query,$periods,$classes];
    }

    private static function contracts(Store $db,string $url):void
    {
        $items=null;
        $error='';
        try{
            [$values,$query,$periods,$classes]=self::contractFilters($db,$_GET);
            if(isset($_GET['contratos_periodo']))$items=(new Contracts($db,new Operations($db)))->report($query);
        }catch(RuleViolation $e){
            $error=$e->getMessage();
            if(!isset($values))[$values,,$periods,$classes]=self::contractFilters($db,['contratos_periodo'=>'todos']);
        }
        self::openFilters($url);
        $selects=[
            'contratos_periodo'=>['Período letivo',['todos'=>'Todos']+array_column($periods,'codigo','codperiodo')],
            'contratos_turma'=>['Turma',[self::ALL_CLASSES=>'Todas']+array_column($classes,'nome','idturma')],
            'contratos_assinatura'=>['Assinatura',[''=>'Todos','assinado'=>'Assinados','nao_assinado'=>'Não assinados']],
            'contratos_situacao'=>['Situação',[''=>'Todas','ativo'=>'Ativos','pendente'=>'Aguardando parcelas','cancelado'=>'Cancelados']],
        ];
        foreach($selects as $key=>[$label,$options]){
            echo '<label>'.esc_html($label).'<select name="'.esc_attr($key).'">';
            foreach($options as $option=>$name)echo '<option value="'.esc_attr((string)$option).'"'.selected($values[$key],$option,false).'>'.esc_html($name).'</option>';
            echo '</select></label>';
        }
        echo '<label>Buscar por aluno, RA ou contrato <input type="search" name="contratos_busca" maxlength="191" value="'.esc_attr($values['contratos_busca']).'"></label>';
        $download=array_replace($values,['contratos_busca'=>rawurlencode($values['contratos_busca'])]);
        self::closeFilters($items===null?null:add_query_arg($download+['relatorio_pdf'=>wp_create_nonce(self::contractsNonce($values))],$url));
        if($error)echo '<p class="erp-feedback error" role="alert">'.esc_html($error).'</p>';
        echo '</section>';
        if($items===null)return;
        echo '<article class="erp-signature-sheet erp-roster-sheet" aria-label="Contratos">'.self::logo().'<h3>Contratos</h3>'
            .'<div class="erp-roster-scroll" role="region" aria-label="Tabela de contratos" tabindex="0"><table class="erp-roster-table erp-contracts-report-table" data-erp-excel-sheet="Contratos"><thead><tr>';
        foreach(ContractFinancialSummary::COLUMNS as $column)echo '<th scope="col">'.esc_html($column).'</th>';
        echo '</tr></thead><tbody>';
        foreach($items as $item){
            $fields=ContractFinancialSummary::reportRow($item);
            $signature=array_pop($fields)[0];
            echo '<tr>';
            foreach($fields as $column=>$lines){
                $cells=array_map('esc_html',$lines);
                if($column===0)$cells[1]=self::studentLink($lines[1],$item['idaluno']??null);
                echo '<td>'.implode('<br>',$cells).'</td>';
            }
            echo '<td><input type="checkbox" disabled aria-label="'.esc_attr($signature==='Sim'?'Assinado':'Não assinado').'"'.checked($signature,'Sim',false).'></td></tr>';
        }
        if(!$items)echo '<tr><td colspan="'.count(ContractFinancialSummary::COLUMNS).'">Nenhum contrato encontrado para os filtros selecionados.</td></tr>';
        echo '</tbody></table></div></article>';
    }

    private static function contractsNonce(array $values):string
    {
        return 'ederp_relatorio_contratos_'.Coligadas::current().'_'.hash('sha256',serialize($values));
    }

    private static function annualClearance(Store $db,string $url):void
    {
        $service=new AnnualClearance($db);
        $years=$service->years();
        if(!$years){
            echo '<p>Nenhum lançamento de ano encerrado nesta coligada.</p></section>';
            return;
        }
        $year=(int)$years[0];
        $student=$period=null;
        $responsible=null;
        $responsibles=[];
        $data=null;
        $error='';
        try{
            if(isset($_GET['relatorio_ano']))$year=AnnualClearance::year($_GET['relatorio_ano']);
            [$student,$period]=self::clearanceScope();
            $responsibles=array_column($service->responsibles($year,$student,$period),null,'codpessoa');
            if(($_GET['relatorio_responsavel']??'')!==''){
                $responsible=Input::id($_GET['relatorio_responsavel']);
            }elseif(isset($_GET['relatorio_ano'])&&count($responsibles)===1){
                $responsible=(int)array_key_first($responsibles);
            }
            if($responsible!==null)$data=$service->details($year,$responsible,self::reportSchool(),$student,$period);
        }catch(RuleViolation $e){
            $error=$e->getMessage();
        }
        if(!in_array((string)$year,array_map('strval',$years),true))$years[]=$year;
        self::openFilters($url);
        echo '<label>Ano dos vencimentos <select name="relatorio_ano">';
        foreach($years as $option){
            echo '<option value="'.esc_attr((string)$option).'"'.selected($year,$option,false).'>'.esc_html((string)$option).'</option>';
        }
        echo '</select></label><label>Aluno <select name="quitacao_aluno"><option value="todos">Todos</option>';
        foreach((new InstallmentReport($db))->students() as $item){
            $id=(string)$item['idaluno'];
            echo '<option value="'.esc_attr($id).'"'.selected($student,$id,false).'>'.esc_html($item['nome'].' · RA '.$item['ra']).'</option>';
        }
        echo '</select></label><label>Período letivo <select name="quitacao_periodo"><option value="todos">Todos</option>';
        foreach((new EnrollmentReports($db))->periods() as $item){
            $id=(string)$item['codperiodo'];
            echo '<option value="'.esc_attr($id).'"'.selected($period,$id,false).'>'.esc_html($item['codigo']).'</option>';
        }
        echo '</select></label><label>Responsável financeiro <select name="relatorio_responsavel"><option value="">Selecione</option>';
        foreach($responsibles as $person){
            $id=(string)$person['codpessoa'];
            echo '<option value="'.esc_attr($id).'"'.selected($responsible,$id,false).'>'.esc_html($person['nome'].' · Cód. '.$id).'</option>';
        }
        echo '</select></label>';
        self::closeFilters($data===null?null:add_query_arg([
            'relatorio_ano'=>$year,'relatorio_responsavel'=>$responsible,
            'quitacao_aluno'=>$student??'todos','quitacao_periodo'=>$period??'todos',
            'relatorio_pdf'=>wp_create_nonce(self::annualClearanceNonce($year,$responsible,$student,$period)),
        ],$url));
        if($error)echo '<p class="erp-feedback error" role="alert">'.esc_html($error).'</p>';
        elseif(!$responsibles)echo '<p role="status">Nenhum responsável financeiro encontrado para os filtros selecionados.</p>';
        echo '</section>';
        if($data!==null)self::clearancePreview($data);
    }

    public static function personalClearance(Database $db):void
    {
        if(SchemaMigration::pending())return;
        $responsible=self::personalResponsible($db);
        if($responsible===null)return;
        self::assets();
        $service=new AnnualClearance($db);
        $options=$service->personalOptions($responsible);
        echo '<section class="erp-reports erp-personal-clearance"><section class="ederp-card"><h2>'.esc_html(AnnualClearance::TITLE).'</h2>';
        if(!$options){
            echo '<p>Nenhum lançamento de ano encerrado encontrado para sua conta.</p></section></section>';
            return;
        }
        $selection=$_GET['quitacao_emissor']??'';
        $option=null;
        $data=null;
        $error='';
        if($selection!==''){
            try{
                $option=self::personalOption($options,$selection);
                $data=self::personalData($service,$responsible,$option);
            }catch(RuleViolation $e){
                $error=$e->getMessage();
            }
        }
        $url=add_query_arg('relatorio','quitacao_anual',Portal::url('meu_financeiro'));
        self::openFilters($url);
        echo '<label>Ano dos vencimentos e coligada <select name="quitacao_emissor" required><option value="">Selecione</option>';
        foreach($options as $key=>$item){
            echo '<option value="'.esc_attr($key).'"'.selected(is_string($selection)?$selection:'',$key,false).'>'.esc_html($item['label']).'</option>';
        }
        echo '</select></label>';
        self::closeFilters($data===null?null:add_query_arg([
            'quitacao_emissor'=>$selection,'relatorio_pdf'=>wp_create_nonce(self::personalClearanceNonce($responsible,$option)),
        ],$url));
        if($error)echo '<p class="erp-feedback error" role="alert">'.esc_html($error).'</p>';
        echo '</section>';
        if($data!==null)Coligadas::within($option['company'],static fn()=>self::clearancePreview($data));
        echo '</section>';
    }

    private static function clearancePreview(array $data):void
    {

        $school=$data['school'];
        $logo=(!empty($school['logo_id'])||!empty($school['logo_padrao']))?self::logo():
            '<div class="erp-signature-logo"><strong>'.esc_html($school['nome']).'</strong></div>';
        echo '<article class="erp-signature-sheet erp-clearance-sheet" aria-labelledby="erp-clearance-title">'.$logo
            .'<h3 id="erp-clearance-title">'.esc_html(AnnualClearance::TITLE).'</h3><p>'.esc_html($data['statement']).'</p>'
            .'<div class="erp-roster-scroll" role="region" aria-label="Títulos quitados" tabindex="0">'
            .'<table class="erp-roster-table erp-clearance-table" data-erp-excel-sheet="Quitação anual"><thead><tr>';
        foreach(AnnualClearance::COLUMNS as $column)echo '<th scope="col">'.esc_html($column).'</th>';
        echo '</tr></thead><tbody>';
        foreach($data['rows'] as $row){
            echo '<tr>';
            foreach($row as $value)echo '<td>'.esc_html($value).'</td>';
            echo '</tr>';
        }
        echo '</tbody><tfoot><tr><th scope="row" colspan="6">Valor total pago</th><td>'.esc_html($data['total']).'</td></tr></tfoot></table></div>'
            .'<p>'.esc_html(AnnualClearance::NOTICE).'</p><p>'.esc_html($data['issue_date']).'</p>'
            .'<p class="erp-clearance-signature">DEPARTAMENTO FINANCEIRO</p>';
        if($data['footer']){
            echo '<footer class="erp-clearance-footer">';
            foreach($data['footer'] as $line)echo '<div>'.esc_html($line).'</div>';
            echo '</footer>';
        }
        echo '</article>';
    }

    private static function statusFilter(array $statuses):void
    {
        echo '<details class="erp-report-status"><summary>Situação de matrícula <span data-erp-report-status-count>'.esc_html($statuses?(string)count($statuses).' selecionada(s)':'Todas').'</span></summary><fieldset aria-label="Situação de matrícula">';
        foreach(StudentRoster::STATUSES as $key=>$label){
            echo '<label class="ederp-check"><input type="checkbox" name="relatorio_situacao[]" value="'.esc_attr($key).'"'.checked(in_array($key,$statuses,true),true,false).'><span>'.esc_html($label).'</span></label>';
        }
        echo '</fieldset></details>';
    }

    private static function studentFields():array
    {
        if(array_key_exists('relatorio_campos',$_GET))return StudentRoster::fields($_GET['relatorio_campos']);
        return StudentRoster::fields(isset($_GET['relatorio_campos_enviados'])?[]:null);
    }

    private static function fieldFilter(array $fields):void
    {
        echo '<input type="hidden" name="relatorio_campos_enviados" value="1">';
        echo '<details class="erp-report-status erp-report-fields"><summary>Campos do relatório <span data-erp-report-field-count>'.count($fields).' selecionado(s)</span></summary>';
        echo '<fieldset aria-label="Campos do relatório"><div class="erp-report-field-actions" hidden><button type="button" class="erp-secondary" data-erp-roster-fields="all">Marcar todos</button>';
        echo '<button type="button" class="erp-secondary" data-erp-roster-fields="student">Somente dados do aluno</button></div>';
        echo '<div class="erp-report-field-groups">';
        foreach(StudentRoster::GROUPS as $group=>[$heading,$columns]){
            echo '<div class="erp-report-field-group" role="group" aria-label="'.esc_attr($heading).'"><strong>'.esc_html($heading).'</strong>';
            foreach($columns as $id=>$column){
                $student=$group==='aluno'?' data-erp-roster-student':'';
                echo '<label class="ederp-check"><input type="checkbox" name="relatorio_campos[]" value="'.$id.'"'.$student.checked(in_array($id,$fields,true),true,false).'><span>'.esc_html($column[3]??$column[1]).'</span></label>';
            }
            echo '</div>';
        }
        echo '</div></fieldset></details>';
    }

    private static function logo():string
    {
        $school=SchoolIdentity::read();
        $logo=SchoolIdentity::logo();
        $identity=$logo?'<img src="'.esc_url($logo).'" alt="'.esc_attr($school['nome']).'">':'<strong>'.esc_html($school['nome']).'</strong>';
        return '<div class="erp-signature-logo">'.$identity.'</div>';
    }

    private static function signaturePreview(array $report,string $logo):void
    {
        echo '<article class="erp-signature-sheet" aria-label="Prévia da lista de assinaturas">'.$logo;
        echo '<dl class="erp-signature-details"><div><dt>Período Letivo</dt><dd>'.esc_html($report['periodo']).'</dd></div>';
        echo '<div><dt>Turma</dt><dd>'.esc_html($report['turma']).'</dd></div><div><dt>Data</dt><dd>____ / ____ / ________</dd></div></dl>';
        echo '<table class="erp-signature-table" aria-label="Alunos da turma" data-erp-excel-sheet="'.esc_attr($report['turma']).'"><colgroup><col><col><col></colgroup>';
        echo '<thead><tr><th scope="col">RA</th><th scope="col">Nome</th><th scope="col" aria-label="Assinatura"></th></tr></thead><tbody>';
        foreach($report['alunos'] as $student){
            echo '<tr><td>'.esc_html($student['ra']).'</td><td>'.self::studentLink($student['nome'],$student['idaluno']??null).'</td><td><span class="erp-signature-line" aria-hidden="true"></span></td></tr>';
        }
        if(!$report['alunos'])echo '<tr><td colspan="3">Nenhum aluno nesta turma.</td></tr>';
        echo '</tbody></table></article>';
    }

    private static function studentPreview(array $students,string $logo,array $fields):void
    {
        echo '<article class="erp-signature-sheet erp-roster-sheet" aria-label="Prévia do relatório Alunos">'.$logo;
        $columns=StudentRoster::presentation($fields);
        $width=array_sum(array_column($columns,2))*5;
        echo '<div class="erp-roster-scroll" role="region" aria-label="Tabela de alunos" tabindex="0"><table class="erp-roster-table erp-selected-roster" style="--erp-roster-width:'.$width.'px" data-erp-excel-sheet="Alunos"><colgroup>';
        foreach($columns as $column)echo '<col style="width:'.($column[2]*5).'px">';
        echo '</colgroup><thead><tr>';
        foreach($columns as $column)echo '<th scope="col">'.esc_html($column[1]).'</th>';
        echo '</tr></thead>';
        foreach($students as $student){
            echo '<tbody>';
            $rows=count($student['lines']);
            foreach($student['lines'] as $index=>$line){
                echo '<tr>';
                foreach($line as $column=>$cell){
                    $studentField=StudentRoster::isStudentField($fields[$column]);
                    if(!$studentField||$index===0){
                        $span=$studentField&&$rows>1?' rowspan="'.$rows.'"':'';
                        echo '<td'.$span.'>'.($fields[$column]===1?self::studentLink($cell,$student['idaluno']):esc_html($cell)).'</td>';
                    }
                }
                echo '</tr>';
            }
            echo '</tbody>';
        }
        if(!$students)echo '<tbody><tr><td colspan="'.count($fields).'">Nenhum aluno encontrado para os filtros selecionados.</td></tr></tbody>';
        echo '</table></div></article>';
    }

    private static function period(array $periods,mixed $value):int
    {
        $period=Input::id($value);
        if(!isset($periods[$period]))throw new RuleViolation('Selecione um período letivo da coligada atual.');
        return $period;
    }

    private static function classId(array $classes,mixed $value):?int
    {
        if($value===self::ALL_CLASSES)return null;
        $class=Input::id($value);
        if(!isset($classes[$class]))throw new RuleViolation('Selecione uma turma do período letivo e da coligada atuais.');
        return $class;
    }

    private static function rows(EnrollmentReports $service,string $report,array $period,array $classes,?int $class,array $statuses,array $fields,bool $forPreview=false):array
    {
        return $report==='alunos'?$service->students((int)$period['codperiodo'],$class,$statuses,$fields,$forPreview):$service->signatures($period,$classes,$class);
    }

    private static function nonce(string $report,int $period,string $class,array $statuses,array $fields):string
    {
        return 'ederp_relatorio_'.Coligadas::current().'_'.$report.'_'.$period.'_'.$class.'_'.implode(',',$statuses)
            .($report==='alunos'?'_'.implode(',',$fields):'');
    }

    private static function installmentNonce(?int $student,?string $month):string
    {
        return 'ederp_relatorio_parcelas_'.Coligadas::current().'_'.($student??'todos').'_'.($month??'todos');
    }

    private static function verifyPdf(string $action):void
    {
        $nonce=$_GET['relatorio_pdf'];
        if(!is_string($nonce)||!wp_verify_nonce($nonce,$action)){
            wp_die('Abra novamente o relatório no portal para salvar em PDF.','',['response'=>403]);
        }
    }

    private static function clearanceScope():array
    {
        $student=$_GET['quitacao_aluno']??'todos';
        $period=$_GET['quitacao_periodo']??'todos';
        return [$student==='todos'?null:Input::id($student),$period==='todos'?null:Input::id($period)];
    }

    private static function annualClearanceNonce(int $year,int $responsible,?int $student,?int $period):string
    {
        return 'ederp_quitacao_anual_'.Coligadas::current().'_'.$year.'_'.$responsible.'_'.($student??0).'_'.($period??0);
    }

    private static function personalClearanceNonce(int $responsible,array $option):string
    {
        return 'ederp_minha_quitacao_'.$responsible.'_'.$option['company'].'_'.$option['year'];
    }

    private static function personalResponsible(Database $db):?int
    {
        return MenuPolicy::can('meu_financeiro')?(new Access($db))->person():null;
    }

    private static function personalOption(array $options,mixed $selection):array
    {
        if(!is_string($selection)||!isset($options[$selection]))throw new RuleViolation('Selecione um ano e uma coligada disponíveis para sua conta.');
        return $options[$selection];
    }

    private static function personalData(AnnualClearance $service,int $responsible,array $option):array
    {
        return Coligadas::within($option['company'],static fn()=>$service->details($option['year'],$responsible,self::reportSchool()));
    }

    private static function reportSchool():array
    {
        return SchoolIdentity::read()+['logo_padrao'=>get_option(SchoolIdentity::option(),false)===false];
    }

    public static function download():void
    {
        $portal=(int)get_option('ederp_portal_page',0);
        if(!$portal||!is_page($portal)||!isset($_GET['relatorio_pdf']))return;
        $view=$_GET['erp_tela']??null;
        $report=$_GET['relatorio']??'assinaturas';
        $personal=$view==='meu_financeiro'&&$report==='quitacao_anual';
        if($view!=='relatorios'&&!$personal)return;
        nocache_headers();
        if($personal){
            if(!MenuPolicy::can('meu_financeiro'))wp_die('Seu perfil não tem acesso a esta declaração.','',['response'=>403]);
        }elseif(!is_string($report)||!isset(ReportPolicy::available()[$report])){
            wp_die('Seu perfil não tem acesso a este relatório.','',['response'=>403]);
        }
        if(SchemaMigration::pending())wp_die('Atualize o banco do ERP para gerar este relatório.','',['response'=>503]);
        try{
            $school=self::reportSchool();
            $db=new Database($GLOBALS['wpdb']);
            if($personal){
                $responsible=self::personalResponsible($db);
                if($responsible===null)wp_die('Seu perfil não tem acesso a esta declaração.','',['response'=>403]);
                $service=new AnnualClearance($db);
                $option=self::personalOption($service->personalOptions($responsible),$_GET['quitacao_emissor']??null);
                self::verifyPdf(self::personalClearanceNonce($responsible,$option));
                $pdf=AnnualClearancePdf::render(self::personalData($service,$responsible,$option));
                $name='quitacao-anual-'.$option['year'].'.pdf';
            }elseif($report==='parcelas'){
                [$student,$month]=InstallmentReport::filters($_GET['relatorio_aluno']??null,$_GET['relatorio_mes']??null);
                self::verifyPdf(self::installmentNonce($student,$month));
                $pdf=InstallmentReportPdf::render((new InstallmentReport($db))->sheets($student,$month),$school);
                $name='parcelas-'.($month??'todos-os-meses').($student===null?'':'-aluno-'.$student).'.pdf';
            }elseif($report==='parcelas_detalhadas'){
                $filters=self::detailedInstallmentFilters($_GET);
                self::verifyPdf(self::detailedInstallmentNonce($filters));
                $pdf=DetailedInstallmentReportPdf::render((new InstallmentReport($db))->details($filters),$school);
                $name='parcelas-detalhadas.pdf';
            }elseif($report==='contratos'){
                [$values,$query]=self::contractFilters($db,$_GET);
                self::verifyPdf(self::contractsNonce($values));
                $pdf=ContractsReportPdf::render((new Contracts($db,new Operations($db)))->report($query),$school);
                $name='relatorio-contratos.pdf';
            }elseif($report==='quitacao_anual'){
                $year=AnnualClearance::year($_GET['relatorio_ano']??null);
                $responsible=Input::id($_GET['relatorio_responsavel']??null);
                [$student,$period]=self::clearanceScope();
                self::verifyPdf(self::annualClearanceNonce($year,$responsible,$student,$period));
                $pdf=AnnualClearancePdf::render((new AnnualClearance($db))->details($year,$responsible,$school,$student,$period));
                $name='quitacao-anual-'.$year.'.pdf';
            }else{
                [$pdf,$name]=self::enrollmentPdf($db,$report,$school);
            }
        }catch(RuleViolation $e){
            wp_die(esc_html($e->getMessage()),'',['response'=>422]);
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="'.$name.'"');
        header('X-Content-Type-Options: nosniff');
        echo $pdf;
        exit;
    }

    private static function enrollmentPdf(Store $db,string $report,array $school):array
    {
        $period=Input::id($_GET['relatorio_periodo']??null);
        $requestedClass=$_GET['relatorio_turma']??null;
        $classValue=$requestedClass===self::ALL_CLASSES?self::ALL_CLASSES:(string)Input::id($requestedClass);
        $statuses=$report==='alunos'?StudentRoster::statuses($_GET['relatorio_situacao']??[]):[];
        $fields=$report==='alunos'?self::studentFields():[];
        self::verifyPdf(self::nonce($report,$period,$classValue,$statuses,$fields));
        $service=new EnrollmentReports($db);
        $periods=$service->periods();
        self::period($periods,$period);
        $classes=$service->classes($period);
        $class=self::classId($classes,$classValue);
        $rows=self::rows($service,$report,$periods[$period],$classes,$class,$statuses,$fields);
        $pdf=$report==='alunos'?StudentRosterPdf::render($rows,$school,$fields):EnrollmentSignaturesPdf::render($rows,$school);
        $kind=$report==='alunos'?'alunos':'lista-assinaturas';
        $classCode=$class===null?self::ALL_CLASSES:$classes[$class]['codigo'];
        return [$pdf,$kind.'-'.sanitize_title($periods[$period]['codigo'].'-'.$classCode).'.pdf'];
    }
}
