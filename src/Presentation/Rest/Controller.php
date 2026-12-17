<?php
declare(strict_types=1);
namespace EducacionalERP\Presentation\Rest;
use EducacionalERP\Infrastructure\Database\{Database,Installer};
use EducacionalERP\Infrastructure\WordPress\{Access,Accounts,MenuPolicy};
use EducacionalERP\Application\{AcademicService,CatalogService,FinanceService,ExportService,RenewalService,StudentWorkflow,SchoolSettings,EnrollmentDirectory,DeletionService,Operations};
use EducacionalERP\Domain\{Input,RuleViolation,UsernameRequired};
final class Controller
{
    public const NS='erp-educacional/v1';
    public function __construct(private Database $db,private Access $access,private AcademicService $academic,private CatalogService $catalog,private FinanceService $finance,private ExportService $export,private RenewalService $renewal,private StudentWorkflow $workflow,private ?\EducacionalERP\Domain\StudentFiles $documentFiles=null) {}
    private function route(string $path,string $method,callable $permission,callable $handler): void
    {
        register_rest_route(self::NS,$path,['methods'=>$method,'permission_callback'=>function($r)use($permission,$path,$method){
            if(get_option('ederp_schema_version')!==Installer::VERSION || get_option('ederp_schema_error')) { return new \WP_Error('erp_schema','Banco do ERP requer migração.',['status'=>503]); }
            if(!is_user_logged_in()) { return new \WP_Error('erp_login','Autenticação necessária.',['status'=>401]); }
            return (MenuPolicy::route($path,$method) && $permission($r))?true:new \WP_Error('erp_forbidden','Sem permissão para este recurso.',['status'=>403]);
        },'callback'=>function($r)use($handler,$path){
            $before=$this->db->wp->suppress_errors(true);
            try {
                $company=\EducacionalERP\Application\Coligadas::current();
                if(!\EducacionalERP\Application\Coligadas::management()&&str_starts_with($path,'/alunos/')&&isset($r['id']))$company=(int)$this->db->get('alunos',(int)$r['id'])['codcoligada'];
                if(Access::isAdmin()&&str_starts_with($path,'/integracao/')&&$r->get_param('codcoligada')){$company=Input::id($r->get_param('codcoligada'));$this->db->get('coligadas',$company);}
                $result=\EducacionalERP\Application\Coligadas::within($company,fn()=>$handler($r));
                $response=new \WP_REST_Response($result,200);
                $response->header('Cache-Control','private, no-store, max-age=0');
                return $response;
            } catch(UsernameRequired $e) { return new \WP_Error('erp_username_required',$e->getMessage(),['status'=>409,'field'=>'user_login']); }
            catch(RuleViolation $e) { return new \WP_Error('erp_regra',$e->getMessage(),['status'=>422]); }
            catch(\Throwable $e) { return new \WP_Error('erp_operacao','Operação não concluída. Verifique dados, duplicidades e diagnóstico do banco.',['status'=>500]); }
            finally { $this->db->wp->suppress_errors($before); }
        }]);
    }
    private function payload(\WP_REST_Request $r): array
    {
        $d=$r->get_json_params();
        if(!is_array($d) || array_is_list($d)) { throw new RuleViolation('Envie um objeto JSON.'); }
        if(strlen($r->get_body())>100000) { throw new RuleViolation('Requisição acima do limite.'); }
        return $d;
    }
    private function key(\WP_REST_Request $r): string { return Input::key($r->get_header('Idempotency-Key')); }
    public function register(): void
    {
        $id='(?P<id>[1-9][0-9]{0,17})';
        $dashboard=new \EducacionalERP\Application\FinancialDashboard($this->db);
        $this->route('/gestao-financeira','GET',fn()=>Access::canViewFinancialDashboard(),fn($r)=>$dashboard->read($r->get_query_params()));
        $this->route('/gestao-financeira/filtros','GET',fn()=>Access::canViewFinancialDashboard(),fn($r)=>$dashboard->options($r->get_query_params()));
        $contracts=new \EducacionalERP\Application\Contracts($this->db,new Operations($this->db));
        $models=new \EducacionalERP\Application\ContractTemplates($this->db,new Operations($this->db));
        $signatures=new \EducacionalERP\Application\ContractSignatures($this->db);
        $sigPath='/contratos/'.$id.'/assinatura';
        $manageSignatures=fn()=>Access::canManageContracts();
        $this->route('/assinatura-eletronica/configuracao','GET',fn()=>Access::isAdmin(),fn()=>\EducacionalERP\Infrastructure\Signature\Settings::publicData());
        $this->route('/assinatura-eletronica/configuracao','POST',fn()=>Access::isAdmin(),fn($r)=>\EducacionalERP\Infrastructure\Signature\Settings::save($this->payload($r)));
        $auto=new \EducacionalERP\Application\AutomaticSignatures($this->db);
        $this->route('/assinatura-eletronica/documentos-aprovados','GET',fn()=>Access::isAdmin(),fn($r)=>$auto->approvedContracts($r->get_param('apos')));
        $this->route('/assinatura-eletronica/documentos-aprovados','POST',fn()=>Access::isAdmin(),fn($r)=>$auto->enqueueApproved($this->payload($r),$this->key($r)));
        $this->route($sigPath,'GET',$manageSignatures,fn($r)=>$signatures->listing((int)$r['id']));
        $this->route($sigPath.'/enviar','POST',$manageSignatures,fn($r)=>$signatures->send((int)$r['id'],$this->payload($r),$this->key($r)));
        $envio=$sigPath.'/(?P<envio>[1-9][0-9]{0,17})';
        foreach(['consultar','cancelar'] as $action)$this->route($envio.'/'.$action,'POST',$manageSignatures,fn($r)=>$signatures->action((int)$r['id'],(int)$r['envio'],$action));
        $this->route($envio.'/lembrete','POST',$manageSignatures,fn($r)=>$signatures->remind((int)$r['id'],(int)$r['envio'],$this->payload($r),$this->key($r)));
        $this->route($envio.'/pdf','GET',$manageSignatures,fn($r)=>$signatures->pdf((int)$r['id'],(int)$r['envio']));
        $addenda=new \EducacionalERP\Application\ContractAddenda($this->db);
        $aditivo='/contratos/'.$id.'/aditivos';
        $this->route($aditivo,'GET',$manageSignatures,fn($r)=>$addenda->listing((int)$r['id'],(int)($r->get_param('page')?:1)));
        $this->route($aditivo,'POST',$manageSignatures,fn($r)=>$addenda->save((int)$r['id'],null,$this->payload($r),$this->key($r)));
        $aditivo.='/(?P<aditivo>[1-9][0-9]{0,17})';
        $this->route($aditivo,'GET',$manageSignatures,fn($r)=>$addenda->detail((int)$r['id'],(int)$r['aditivo']));
        $this->route($aditivo,'POST',$manageSignatures,fn($r)=>$addenda->save((int)$r['id'],(int)$r['aditivo'],$this->payload($r),$this->key($r)));
        $this->route($aditivo.'/pdf','GET',$manageSignatures,fn($r)=>$addenda->pdf((int)$r['id'],(int)$r['aditivo']));
        $sig=$aditivo.'/assinatura';
        $this->route($sig,'GET',$manageSignatures,fn($r)=>$signatures->listing((int)$r['id'],(int)$r['aditivo']));
        $this->route($sig.'/enviar','POST',$manageSignatures,fn($r)=>$signatures->send((int)$r['id'],$this->payload($r),$this->key($r),(int)$r['aditivo']));
        $request=$sig.'/(?P<envio>[1-9][0-9]{0,17})';
        foreach(['consultar','cancelar'] as $action)$this->route($request.'/'.$action,'POST',$manageSignatures,
            fn($r)=>$signatures->action((int)$r['id'],(int)$r['envio'],$action,(int)$r['aditivo']));
        $this->route($request.'/pdf','GET',$manageSignatures,fn($r)=>$signatures->pdf((int)$r['id'],(int)$r['envio'],(int)$r['aditivo']));
        $this->route('/modelos-aditivo','GET',$manageSignatures,fn()=>$addenda->models());
        $this->route('/modelos-aditivo','POST',$manageSignatures,fn($r)=>$addenda->saveModel(null,$this->payload($r),$this->key($r)));
        $this->route('/modelos-aditivo/'.$id,'POST',$manageSignatures,fn($r)=>$addenda->saveModel((int)$r['id'],$this->payload($r),$this->key($r)));
        $meetings=new \EducacionalERP\Application\StudentMeetings($this->db);
        $meetingAccess=fn()=>\EducacionalERP\Application\StudentMeetings::allowed();
        $this->route('/atendimentos/profissionais','GET',$meetingAccess,fn()=>$meetings->professionals());
        $this->route('/atendimentos/alunos','GET',$meetingAccess,fn($r)=>$meetings->students((string)$r->get_param('search'),(int)($r->get_param('page')?:1)));
        $meeting='/atendimentos/alunos/'.$id;
        $this->route($meeting,'GET',$meetingAccess,fn($r)=>$meetings->listing((int)$r['id'],(int)($r->get_param('page')?:1)));
        $this->route($meeting,'POST',$meetingAccess,fn($r)=>$meetings->save((int)$r['id'],null,$this->payload($r),$this->key($r)));
        $meeting.='/(?P<atendimento>[1-9][0-9]{0,17})';
        $this->route($meeting,'GET',$meetingAccess,fn($r)=>$meetings->detail((int)$r['id'],(int)$r['atendimento']));
        $this->route($meeting,'POST',$meetingAccess,fn($r)=>$meetings->save((int)$r['id'],(int)$r['atendimento'],$this->payload($r),$this->key($r)));
        $this->route($meeting.'/pdf','GET',$meetingAccess,fn($r)=>$meetings->pdf((int)$r['id'],(int)$r['atendimento']));
        $this->route($meeting.'/excluir','POST',fn()=>\EducacionalERP\Application\StudentMeetings::canDelete(),
            fn($r)=>$meetings->delete((int)$r['id'],(int)$r['atendimento'],$this->payload($r),$this->key($r)));
        $this->route('/contratos','GET',fn()=>Access::canReadContracts(),fn($r)=>$contracts->listing($r->get_query_params()));
        $this->route('/contratos/'.$id.'/resumo','GET',fn()=>Access::canReadContracts(),fn($r)=>$contracts->financialSummary((int)$r['id']));
        $repricing=new \EducacionalERP\Application\ContractRepricing($this->db,new Operations($this->db));
        $this->route('/contratos/'.$id.'/regerar','GET',fn()=>Access::canManageContracts(),fn($r)=>$repricing->options((int)$r['id']));
        $this->route('/contratos/'.$id.'/regerar','POST',fn()=>Access::canManageContracts(),fn($r)=>$repricing->run((int)$r['id'],$this->payload($r),$this->key($r)));
        $rescheduling=new \EducacionalERP\Application\ContractRescheduling($this->db,new Operations($this->db));
        $reschedule='/contratos/'.$id.'/replanejamento';
        $canReschedule=fn()=>\EducacionalERP\Application\ContractRescheduling::allowed();
        $this->route($reschedule,'GET',$canReschedule,fn($r)=>$rescheduling->options((int)$r['id']));
        $this->route($reschedule.'/previa','POST',$canReschedule,fn($r)=>$rescheduling->preview((int)$r['id'],$this->payload($r)));
        $this->route($reschedule,'POST',$canReschedule,fn($r)=>$rescheduling->create((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route($reschedule.'/aplicar','POST',$canReschedule,fn($r)=>$rescheduling->apply((int)$r['id']));
        $this->route($reschedule.'/encerrar','POST',$canReschedule,fn($r)=>$rescheduling->discard((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/contratos/'.$id.'/competencia','GET',fn()=>Access::canManageContracts(),fn($r)=>$repricing->competenceOptions((int)$r['id']));
        $this->route('/contratos/'.$id.'/competencia','POST',fn()=>Access::canManageContracts(),fn($r)=>$repricing->updateCompetence((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/contratos/'.$id,'GET',fn()=>Access::canManageContracts(),fn($r)=>$contracts->detail((int)$r['id']));
        $this->route('/contratos/'.$id.'/pdf','GET',fn()=>Access::canManageContracts(),fn($r)=>(new \EducacionalERP\Application\ContractPrint($this->db,$contracts))->download((int)$r['id']));
        $this->route('/contratos/'.$id,'POST',fn()=>Access::canManageContracts(),fn($r)=>$contracts->update((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/contratos/'.$id.'/assinar','POST',fn()=>Access::canManageContracts(),fn($r)=>$contracts->sign((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/contratos/'.$id.'/excluir','POST',fn()=>Access::canManageContracts(),fn($r)=>$contracts->remove((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/modelos-contrato','GET',fn()=>Access::canManageContracts()||current_user_can('erp_gerenciar_academico'),fn($r)=>$models->listing($r->get_param('todos')==='1'));
        $this->route('/modelos-contrato','POST',fn()=>Access::canManageContracts(),fn($r)=>$models->save(null,$this->payload($r),$this->key($r)));
        $this->route('/modelos-contrato/previa','POST',fn()=>Access::canManageContracts(),fn($r)=>$models->preview($this->payload($r)));
        $this->route('/modelos-contrato/shortcodes-externos','POST',fn()=>Access::isAdmin(),fn($r)=>$models->saveExternalShortcodes($this->payload($r)));
        $this->route('/modelos-contrato/'.$id,'POST',fn()=>Access::canManageContracts(),fn($r)=>$models->save((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/modelos-contrato/'.$id.'/excluir','POST',fn()=>Access::canManageContracts(),fn($r)=>$models->remove((int)$r['id'],$this->payload($r),$this->key($r)));
        $admissions=new \EducacionalERP\Application\PublicAdmissions($this->db,$this->catalog);$pickup=new \EducacionalERP\Application\StudentPickup($this->db);
        $admissionReview=fn()=>\EducacionalERP\Application\PublicAdmissions::canReview();
        $scholarship=new \EducacionalERP\Application\ScholarshipRequests($this->db);
        $scholarshipReview=fn()=>MenuPolicy::can('requerimentos_bolsa');
        $scholarshipPath='/requerimentos-bolsa';
        $this->route($scholarshipPath.'/configuracoes','GET',fn()=>Access::isAdmin(),fn()=>$scholarship::settings());
        $this->route($scholarshipPath.'/configuracoes','POST',fn()=>Access::isAdmin(),fn($r)=>$scholarship::saveSettings($this->payload($r)));
        $this->route($scholarshipPath,'GET',$scholarshipReview,fn($r)=>$scholarship->listing($r->get_param('status')??'pendente',$r->get_param('page')??1)
            +['etapas'=>\EducacionalERP\Domain\ScholarshipRequestForm::steps()]);
        $this->route($scholarshipPath.'/'.$id,'GET',$scholarshipReview,fn($r)=>$scholarship->detail((int)$r['id'])
            +['pdf_url'=>\EducacionalERP\Presentation\Portal\ScholarshipRequestPage::pdfUrl((int)$r['id'])]);
        $this->route($scholarshipPath.'/'.$id.'/alunos','GET',$scholarshipReview,fn($r)=>$scholarship->candidates((int)$r['id'],$r->get_param('busca')));
        $this->route($scholarshipPath.'/'.$id.'/vincular','POST',$scholarshipReview,fn($r)=>$scholarship->link((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route($scholarshipPath.'/'.$id.'/conferir','POST',fn()=>MenuPolicy::canCheckScholarshipRequests(),
            fn($r)=>$scholarship->checkAndSend((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route($scholarshipPath.'/'.$id.'/decidir','POST',fn()=>MenuPolicy::canDecideScholarshipRequests(),fn($r)=>$scholarship->decide((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/configuracoes/requerimento-publico','GET',fn()=>Access::isAdmin(),fn()=>\EducacionalERP\Application\AdmissionSettings::settings());
        $this->route('/configuracoes/requerimento-publico','POST',fn()=>Access::isAdmin(),fn($r)=>\EducacionalERP\Application\AdmissionSettings::save($this->payload($r)));
        $this->route('/requerimentos-publicos/'.$id.'/reenviar-confirmacao','POST',fn()=>Access::isAdmin(),fn($r)=>(new \EducacionalERP\Infrastructure\WordPress\AdmissionNotifications($this->db))->retry((int)$r['id']));
        $this->route('/requerimentos-publicos','GET',$admissionReview,fn($r)=>$admissions->listing((string)($r->get_param('status')?:'pendente'),(int)($r->get_param('page')?:1),(string)$r->get_param('search')));
        $this->route('/requerimentos-publicos/formulario','GET',$admissionReview,fn()=>['campos'=>\EducacionalERP\Domain\AdmissionForm::fields($this->db),'estados_civis'=>$this->db->rows('SELECT idestado_civil,nome FROM '.$this->db->table('estados_civis').' ORDER BY nome'),'configuracao'=>\EducacionalERP\Application\AdmissionSettings::publicData()]);
        $this->route('/requerimentos-publicos/'.$id,'GET',$admissionReview,fn($r)=>$admissions->detail((int)$r['id']));
        $this->route('/requerimentos-publicos/'.$id.'/aprovar','POST',$admissionReview,fn($r)=>$admissions->approve((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/requerimentos-publicos/'.$id.'/rejeitar','POST',$admissionReview,fn($r)=>$admissions->reject((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/requerimentos-publicos/arquivos/'.$id,'GET',$admissionReview,fn($r)=>$admissions->file((int)$r['id']));
        $this->route('/requerimentos-publicos/'.$id.'/pdf','GET',$admissionReview,fn($r)=>$admissions->pdf((int)$r['id']));
        $this->route('/retiradas-alunos/'.$id,'GET',fn()=>\EducacionalERP\Application\StudentPickup::permitted(),fn($r)=>$pickup->listing((int)$r['id']));
        $this->route('/retiradas-alunos/'.$id,'POST',fn()=>\EducacionalERP\Application\StudentPickup::permitted(),fn($r)=>$pickup->save((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/retiradas-alunos/'.$id.'/requerimentos','GET',fn()=>\EducacionalERP\Application\PublicAdmissions::canReview(),fn($r)=>$admissions->studentRequests((int)$r['id']));
        $receipts=new \EducacionalERP\Application\PaymentReceipt($this->db,$this->access);
        $this->route('/lancamentos/'.$id.'/recibo','GET',fn()=>MenuPolicy::any(['financeiro','meu_financeiro','alunos']),fn($r)=>$receipts->download((int)$r['id']));
        $family=new \EducacionalERP\Application\FamilyStudents($this->db);$documents=new \EducacionalERP\Application\StudentDocuments($this->db,$this->documentFiles);
        $this->route('/familia/alunos/'.$id.'/contato','GET',fn()=>true,fn($r)=>$family->detail((int)$r['id']));
        $this->route('/familia/alunos/'.$id.'/contato','POST',fn()=>true,fn($r)=>$family->update((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/familia/alunos/'.$id.'/foto','POST',fn()=>true,fn($r)=>$family->savePhoto((int)$r['id'],$this->familyPhotoBytes($r),$r->get_body_params()['versao']??null,$this->key($r)));
        $this->route('/familia/alunos/'.$id.'/documentos','GET',fn()=>true,fn($r)=>$documents->listing((int)$r['id']));
        $this->route('/familia/documentos/avisos','GET',fn()=>true,fn()=>(new \EducacionalERP\Application\DocumentChecklist($this->db))->homeAlerts());
        $this->route('/familia/alunos/'.$id.'/documentos/(?P<tipo>[1-9][0-9]{0,17})','POST',fn()=>true,fn($r)=>$documents->upload((int)$r['id'],(int)$r['tipo'],$r->get_file_params()['documento']??[],$this->key($r)));
        $this->route('/familia/documentos/'.$id.'/arquivo','GET',fn()=>true,fn($r)=>$documents->download((int)$r['id']));
        $this->route('/configuracoes/documentos-alunos','GET',fn()=>Access::isAdmin(),fn()=>$documents->types());
        $this->route('/configuracoes/documentos-alunos','POST',fn()=>Access::isAdmin(),fn($r)=>$documents->saveType($this->payload($r),$this->key($r)));
        $this->route('/configuracoes/documentos-alunos/'.$id.'/excluir','POST',fn()=>Access::isAdmin(),fn($r)=>$documents->removeType((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/configuracoes/documentos-emails','GET',fn()=>Access::isAdmin(),fn()=>\EducacionalERP\Application\DocumentMailSettings::payload());
        $this->route('/configuracoes/documentos-emails','POST',fn()=>Access::isAdmin(),fn($r)=>\EducacionalERP\Application\DocumentMailSettings::save($this->payload($r)));
        $documentMail=new \EducacionalERP\Infrastructure\WordPress\DocumentNotifications($this->db);
        $this->route('/configuracoes/documentos-emails/historico','GET',fn()=>Access::isAdmin(),fn($r)=>$documentMail->listing((int)($r->get_param('page')?:1)));
        $this->route('/configuracoes/documentos-emails/'.$id.'/tentar','POST',fn()=>Access::isAdmin(),fn($r)=>$documentMail->retry((int)$r['id']));
        $this->route('/documentos-alunos','GET',fn()=>\EducacionalERP\Application\StudentDocuments::canReview(),fn($r)=>$documents->queue((string)($r->get_param('status')?:'pendente'),(string)$r->get_param('search'),(int)($r->get_param('page')?:1),(int)$r->get_param('idtipo_documento')));
        $this->route('/documentos-alunos/alunos/'.$id,'GET',fn()=>\EducacionalERP\Application\StudentDocuments::canReview(),fn($r)=>$documents->listing((int)$r['id'],true));
        $this->route('/documentos-alunos/buscar-alunos','GET',fn()=>\EducacionalERP\Application\StudentDocuments::canReview(),fn($r)=>$documents->searchStudents((string)($r->get_param('search')??''),(int)($r->get_param('page')?:1)));
        $this->route('/documentos-alunos/alunos/'.$id.'/(?P<tipo>[1-9][0-9]{0,17})','POST',fn()=>\EducacionalERP\Application\StudentDocuments::canReview(),fn($r)=>$documents->upload((int)$r['id'],(int)$r['tipo'],$r->get_file_params()['documento']??[],$this->key($r),true));
        $this->route('/documentos-alunos/'.$id.'/arquivo','GET',fn()=>\EducacionalERP\Application\StudentDocuments::canReview(),fn($r)=>$documents->download((int)$r['id'],true));
        $this->route('/documentos-alunos/'.$id.'/conferir','POST',fn()=>\EducacionalERP\Application\StudentDocuments::canReview(),fn($r)=>$documents->review((int)$r['id'],$this->payload($r),$this->key($r)));
        $returns=new \EducacionalERP\Application\EducbankReturns($this->db);
        $this->route('/educbank/retorno/configuracao','POST',fn()=>Access::isAdmin(),fn($r)=>$returns->configure($this->payload($r)));
        $this->route('/educbank/retorno/historico','GET',fn()=>Access::isAdmin(),fn($r)=>$returns->listing((int)($r->get_param('page')?:1),(string)($r->get_param('status')??'')));
        $this->route('/educbank/retorno/processar','POST',fn()=>Access::isAdmin(),fn()=>$returns->process(\EducacionalERP\Application\Coligadas::current(),3));
        $this->route('/educbank/retorno/consultar','POST',fn()=>Access::isAdmin(),fn()=>$returns->reconcile(\EducacionalERP\Application\Coligadas::current()));
        $this->route('/educbank/retorno/'.$id.'/reprocessar','POST',fn()=>Access::isAdmin(),fn($r)=>$returns->retry((int)$r['id']));
        $educbank=new \EducacionalERP\Application\EducbankIntegration($this->db);
        $this->route('/educbank/configuracao','GET',fn()=>Access::isAdmin(),fn()=>$educbank->settings());
        $this->route('/educbank/configuracao','POST',fn()=>Access::isAdmin(),fn($r)=>$educbank->save($this->payload($r)));
        $this->route('/educbank/mapeamentos','GET',fn()=>Access::isAdmin(),fn($r)=>$educbank->mappings((int)($r->get_param('codperiodo')??0)));
        $this->route('/educbank/fila','GET',fn()=>Access::isAdmin(),fn($r)=>$educbank->listing((int)($r->get_param('page')?:1),(string)($r->get_param('status')??''),(string)($r->get_param('search')??'')));
        $this->route('/educbank/testar','POST',fn()=>Access::isAdmin(),fn()=>$educbank->test());
        $this->route('/educbank/enfileirar','POST',fn()=>Access::isAdmin(),fn($r)=>$educbank->backlog($this->payload($r),$this->key($r)));
        $this->route('/educbank/processar','POST',fn()=>Access::isAdmin(),fn()=>$educbank->process(\EducacionalERP\Application\Coligadas::current(),3));
        $this->route('/educbank/fila/'.$id.'/reprocessar','POST',fn()=>Access::isAdmin(),fn($r)=>$educbank->retry((int)$r['id']));
        $this->route('/educbank/fila/'.$id.'/controle','POST',fn()=>Access::isAdmin(),fn($r)=>$educbank->control((int)$r['id'],$this->payload($r)));
        $this->route('/educbank/fila/'.$id.'/historico','GET',fn()=>Access::isAdmin(),fn($r)=>$educbank->history((int)$r['id'],(int)($r->get_param('page')?:1)));
        $this->route('/educbank/fila/controle','POST',fn()=>Access::isAdmin(),fn($r)=>$educbank->controlQueue($this->payload($r)));
        $microsoft=new \EducacionalERP\Application\Microsoft365Accounts($this->db);
        $admin=fn()=>Access::isAdmin();
        $this->route('/microsoft365/configuracao','GET',$admin,fn($r)=>$microsoft->dashboard((int)($r->get_param('page')?:1)));
        $this->route('/microsoft365/configuracao','POST',$admin,fn($r)=>\EducacionalERP\Infrastructure\Microsoft365\Settings::save($this->db,$this->payload($r)));
        $this->route('/microsoft365/testar','POST',$admin,fn()=>$microsoft->test());
        $this->route('/microsoft365/alunos-existentes','GET',$admin,fn($r)=>$microsoft->previewExisting(Input::id($r->get_param('codperiodo'))));
        $this->route('/microsoft365/alunos-existentes','POST',$admin,fn($r)=>$microsoft->enqueueExisting($this->payload($r),$this->key($r)));
        $this->route('/microsoft365/processar','POST',$admin,fn()=>$microsoft->process());
        $this->route('/microsoft365/'.$id.'/reprocessar','POST',$admin,fn($r)=>$microsoft->retry((int)$r['id']));
        $external=new \EducacionalERP\Application\ExternalPeopleApi($this->db,$this->catalog);
        $materials=new \EducacionalERP\Application\MaterialsSync($this->db);
        $this->route('/materiais/configuracao','GET',fn()=>Access::isAdmin(),fn()=>\EducacionalERP\Infrastructure\Materials\Settings::publicData($this->db));
        $this->route('/materiais/configuracao','POST',fn()=>Access::isAdmin(),fn($r)=>\EducacionalERP\Infrastructure\Materials\Settings::save($this->db,$this->payload($r)));
        $this->route('/materiais/conferencia','GET',fn()=>Access::isAdmin(),fn()=>$materials->preview());
        $this->route('/materiais/enviar','POST',fn()=>Access::isAdmin(),fn($r)=>$materials->send($this->payload($r),$this->key($r)));
        $this->route('/api-pessoas/configuracao','GET',fn()=>Access::isAdmin(),fn()=>$external->settings());
        $this->route('/api-pessoas/configuracao','POST',fn()=>Access::isAdmin(),fn($r)=>$external->save($this->payload($r),$this->key($r)));
        $this->route('/api-pessoas/modelo-requerimento','POST',fn()=>Access::isAdmin(),fn($r)=>$external->applyAdmissionTemplate((string)($this->payload($r)['idconexao']??'principal'),$this->key($r)));
        $this->route('/api-pessoas/testar','POST',fn()=>Access::isAdmin(),fn($r)=>$external->forConnection((string)($this->payload($r)['idconexao']??'principal'))->test());
        $this->route('/api-pessoas/buscar','POST',fn()=>Access::isAdmin(),fn($r)=>$external->forConnection((string)($this->payload($r)['idconexao']??'principal'))->sync((int)($this->payload($r)['pagina']??1),$this->key($r)));
        $review=fn()=>Access::isAdmin()||(MenuPolicy::can('requerimentos')&&current_user_can('erp_gerenciar_pessoas'));
        $this->route('/api-pessoas/importacoes','GET',$review,fn($r)=>$external->importLog((int)($r->get_param('page')??1)));
        $this->route('/api-pessoas/importacoes/'.$id,'GET',$review,fn($r)=>$external->importLogDetail((int)$r['id']));
        $this->route('/api-pessoas/requerimentos','GET',$review,fn($r)=>$external->listing((int)($r->get_param('page')??1),(string)($r->get_param('status')??'pendente')));
        $this->route('/api-pessoas/requerimentos/'.$id,'GET',$review,fn($r)=>$external->detail((int)$r['id']));
        $this->route('/api-pessoas/requerimentos/'.$id.'/visibilidade','POST',$review,fn($r)=>$external->visibility((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/api-pessoas/requerimentos/'.$id.'/confirmar','POST',$review,fn($r)=>$external->confirm((int)$r['id'],$this->payload($r),$this->key($r)));
        $curriculum=new \EducacionalERP\Application\Curriculum($this->db);
        $this->route('/curriculo','GET',fn()=>Access::isAdmin()||current_user_can('erp_gerenciar_academico'),fn()=>$curriculum->listing());
        $this->route('/curriculo/turma_grades/lote','POST',fn()=>Access::isAdmin(),fn($r)=>$curriculum->applyClassGrade($this->payload($r),$this->key($r)));
        $schedule=new \EducacionalERP\Application\ClassSchedule($this->db);
        $this->route('/curriculo/turmas/'.$id.'/horario','GET',fn()=>Access::isAdmin()||current_user_can('erp_gerenciar_academico'),fn($r)=>$schedule->read((int)$r['id']));
        $this->route('/curriculo/turmas/'.$id.'/horario','POST',fn()=>Access::isAdmin(),fn($r)=>$schedule->save((int)$r['id'],$this->payload($r),$this->key($r)));
        $periodRoute='/curriculo/cursos/'.$id.'/turnos/(?P<turno>[1-9][0-9]{0,17})/faixas-aula';
        $this->route($periodRoute,'GET',fn()=>Access::isAdmin(),fn($r)=>$schedule->readCoursePeriods((int)$r['id'],(int)$r['turno']));
        $this->route($periodRoute,'POST',fn()=>Access::isAdmin(),fn($r)=>$schedule->saveCoursePeriods((int)$r['id'],(int)$r['turno'],$this->payload($r),$this->key($r)));
        $this->route('/curriculo/(?P<tipo>subtipos_disciplina|disciplinas|grades_curriculares|grade_disciplinas|turma_grades|professores|professor_disciplinas|professor_turmas|professor_valores_hora)','POST',fn()=>Access::isAdmin(),fn($r)=>$curriculum->save($r['tipo'],$this->payload($r),$this->key($r)));
        $this->route('/curriculo/(?P<tipo>subtipos_disciplina|disciplinas|grades_curriculares|grade_disciplinas|turma_grades|professores|professor_disciplinas|professor_turmas|professor_valores_hora)/'.$id.'/excluir','POST',fn()=>Access::isAdmin(),fn($r)=>$curriculum->remove($r['tipo'],(int)$r['id'],$this->payload($r),$this->key($r)));
        $extra=new \EducacionalERP\Application\AdditionalFields($this->db);
        $this->route('/grupos-campos/'.$id.'/excluir','POST',fn()=>Access::isAdmin(),fn($r)=>$extra->remove('grupos_campos',(int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/campos-adicionais/'.$id.'/excluir','POST',fn()=>Access::isAdmin(),fn($r)=>$extra->remove('campos_adicionais',(int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/grupos-campos','GET',fn()=>Access::isAdmin()||current_user_can('erp_gerenciar_pessoas')||current_user_can('erp_gerenciar_academico'),fn()=>$extra->groups());
        $this->route('/grupos-campos','POST',fn()=>Access::isAdmin(),fn($r)=>$extra->saveGroup($this->payload($r),$this->key($r)));
        $this->route('/campos-adicionais','GET',fn()=>Access::isAdmin()||current_user_can('erp_gerenciar_pessoas')||current_user_can('erp_gerenciar_academico'),fn()=>$extra->all());
        $this->route('/campos-adicionais','POST',fn()=>Access::isAdmin(),fn($r)=>$extra->save($this->payload($r),$this->key($r)));
        $cap=static fn(string $c)=>static fn()=>current_user_can($c);
        $companies=new \EducacionalERP\Application\Coligadas($this->db);
        $this->route('/coligadas','GET',fn()=>\EducacionalERP\Application\Coligadas::management(),fn()=>$companies->listing());
        $this->route('/coligadas','POST',fn()=>Access::isAdmin(),fn($r)=>$companies->save($this->payload($r),$this->key($r)));
        $this->route('/coligadas/destino-periodo','GET',fn()=>current_user_can('erp_gerenciar_academico'),fn($r)=>$companies->nextPeriod(Input::id($r->get_param('codperiodo')),Input::id($r->get_param('codcoligada'))));
        $this->route('/coligadas/selecionar','POST',fn()=>\EducacionalERP\Application\Coligadas::management(),fn($r)=>$companies->choose($this->payload($r)));

        $dataExport=new \EducacionalERP\Application\DataExport($this->db);
        $this->route('/exportacao/catalogo','GET',fn()=>Access::isAdmin(),fn()=>$dataExport->catalog());
        $this->route('/exportacao/dados','POST',fn()=>Access::isAdmin(),fn($r)=>$dataExport->page($this->payload($r)));
        $this->route('/exportacao/configuracoes','POST',fn()=>Access::isAdmin(),fn($r)=>$dataExport->settings($this->payload($r)));
        $previous=new \EducacionalERP\Application\PreviousHistory($this->db);
        $this->route('/tipos-disciplina','GET',fn()=>Access::isAdmin()||current_user_can('erp_gerenciar_pessoas')||current_user_can('erp_gerenciar_academico'),fn($r)=>$previous->types($r->get_param('idaluno')?(int)$this->db->get('alunos',Input::id($r->get_param('idaluno')))['codcoligada']:null));
        $this->route('/tipos-disciplina','POST',fn()=>Access::isAdmin(),fn($r)=>$previous->typeSave($this->payload($r),$this->key($r)));
        $this->route('/secretaria/alunos/'.$id.'/historicos-anteriores','GET',$cap('erp_gerenciar_pessoas'),fn($r)=>$previous->listing((int)$r['id']));
        $this->route('/secretaria/alunos/'.$id.'/historicos-anteriores','POST',fn()=>Access::isAdmin(),fn($r)=>$previous->save((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/secretaria/alunos/'.$id.'/historicos-anteriores/(?P<historico>[1-9][0-9]{0,17})/excluir','POST',fn()=>Access::isAdmin(),fn($r)=>$previous->remove((int)$r['id'],(int)$r['historico'],$this->payload($r),$this->key($r)));
        $this->integrationRoutes();
        $discounts=new \EducacionalERP\Application\ContractDiscounts($this->db,new Operations($this->db));
        $this->route('/configuracoes/pontualidade','GET',fn()=>Access::isAdmin(),fn()=>$discounts->settings());
        $this->route('/configuracoes/pontualidade','POST',fn()=>Access::isAdmin(),fn($r)=>$discounts->saveSettings($this->payload($r),$this->key($r)));
        $scholarships=new \EducacionalERP\Application\Scholarships($this->db);$scholarshipCatalog=new \EducacionalERP\Application\ScholarshipCatalog($this->db);
        $studentGrants=new \EducacionalERP\Application\StudentScholarships($this->db);
        $this->route('/bolsas-alunos','GET',fn()=>Access::canManageDiscounts(),fn($r)=>$this->studentDirectory($r,true));
        $this->route('/bolsas-alunos/'.$id,'GET',fn()=>Access::canManageDiscounts(),fn($r)=>$studentGrants->listing((int)$r['id']));
        $this->route('/bolsas-alunos/'.$id,'POST',fn()=>Access::canManageDiscounts(),fn($r)=>$studentGrants->save((int)$r['id'],null,$this->payload($r),$this->key($r)));
        $this->route('/bolsas-alunos/'.$id.'/(?P<bolsa>[1-9][0-9]{0,17})','POST',fn()=>Access::canManageDiscounts(),fn($r)=>$studentGrants->save((int)$r['id'],(int)$r['bolsa'],$this->payload($r),$this->key($r)));
        $this->route('/bolsas','GET',fn()=>Access::canManageDiscounts(),fn()=>$scholarshipCatalog->listing());
        $this->route('/bolsas','POST',fn()=>Access::isAdmin(),fn($r)=>$scholarshipCatalog->save($this->payload($r),$this->key($r)));
        $this->route('/integracao/bolsas','GET',fn()=>Access::canManageDiscounts(),fn()=>$scholarshipCatalog->listing());
        $this->route('/contratos/'.$id.'/bolsas','GET',fn()=>Access::canManageDiscounts(),fn($r)=>$scholarships->listing((int)$r['id']));
        $this->route('/contratos/'.$id.'/bolsas','POST',fn()=>Access::canManageDiscounts(),fn($r)=>$scholarships->add((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/bolsas-concedidas/'.$id.'/editar','POST',fn()=>Access::canManageDiscounts(),fn($r)=>$scholarships->change((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/bolsas-concedidas/'.$id.'/retirar','POST',fn()=>Access::canManageDiscounts(),fn($r)=>$scholarships->change((int)$r['id'],$this->payload($r),$this->key($r),true));
        $this->route('/alunos/'.$id.'/contratos','GET',fn()=>Access::canReadContracts(),fn($r)=>$discounts->contracts((int)$r['id']));
        $this->route('/contratos/'.$id.'/descontos','GET',fn()=>Access::canManageDiscounts(),fn($r)=>$discounts->list((int)$r['id']));
        $this->route('/contratos/'.$id.'/descontos','POST',fn()=>Access::canManageDiscounts(),fn($r)=>$discounts->add((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/integracao/contratos/'.$id.'/descontos','GET',fn()=>Access::canManageDiscounts(),fn($r)=>$discounts->list((int)$r['id']));
        $this->route('/integracao/contratos/'.$id.'/descontos','POST',fn()=>Access::canManageDiscounts(),fn($r)=>$discounts->add((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/contratos/'.$id.'/indicados','GET',fn()=>Access::canManageDiscounts(),fn($r)=>$discounts->candidates((int)$r['id'],(string)($r->get_param('search')??''),(int)($r->get_param('page')?:1)));
        $this->route('/descontos/'.$id.'/editar','POST',fn()=>Access::canManageDiscounts(),fn($r)=>$discounts->edit((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/integracao/descontos/'.$id.'/editar','POST',fn()=>Access::canManageDiscounts(),fn($r)=>$discounts->edit((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/contratos/'.$id.'/recalcular-indicacoes','POST',fn()=>Access::canManageDiscounts(),fn($r)=>(new \EducacionalERP\Application\ReferralDiscounts($this->db))->retry((int)$r['id']));
        $this->route('/integracao/descontos/'.$id.'/excluir','POST',fn()=>Access::canManageDiscounts(),fn($r)=>$discounts->remove((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/descontos/'.$id.'/excluir','POST',fn()=>Access::canManageDiscounts(),fn($r)=>$discounts->remove((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/turmas/'.$id.'/rematricula','POST',fn()=>Access::isAdmin(),fn($r)=>$this->catalog->classRenewal((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/turmas/'.$id.'/plano','GET',$cap('erp_gerenciar_academico'),function($r)use($studentGrants){
            $plan=$this->academic->planForClass((int)$r['id']);
            if($r->get_param('idaluno'))$plan['percentual_bolsa_aluno']=$studentGrants->activePercentage(Input::id($r->get_param('idaluno')));
            return $plan;
        });
        $this->route('/financeiro/pendentes','GET',fn()=>Access::canGenerate(),fn($r)=>$this->pendingContracts($r));
        $this->route('/contratos/'.$id.'/parcelas','POST',fn()=>Access::canGenerate(),fn($r)=>$this->academic->generateInstallments((int)$r['id'],$this->key($r)));
        $this->route('/estados-civis','GET',fn()=>true,fn()=>(new \EducacionalERP\Application\CivilStatus($this->db))->all());
        $this->route('/estados-civis','POST',fn()=>Access::isAdmin(),fn($r)=>(new \EducacionalERP\Application\CivilStatus($this->db))->save($this->payload($r),$this->key($r)));
        $this->route('/configuracoes','GET',fn()=>true,fn()=>(new SchoolSettings($this->db))->read());
        $this->route('/configuracoes','POST',fn()=>Access::isAdmin(),fn($r)=>(new SchoolSettings($this->db))->save($this->payload($r),$this->key($r)));
        foreach(DeletionService::TYPES as $type)$this->route('/exclusoes/'.$type.'/'.$id,'POST',fn()=>Access::isAdmin(),fn($r)=>(new DeletionService($this->db,new Operations($this->db)))->remove($type,(int)$r['id'],$this->payload($r),$this->key($r)));
        $purge=new \EducacionalERP\Application\PermanentDeletion($this->db);$purgeCatalog=new \EducacionalERP\Application\PermanentDeletionCatalog($this->db);
        $this->route('/exclusao-definitiva/tipos','GET',fn()=>Access::isAdmin(),fn()=>$purgeCatalog->types());
        $this->route('/exclusao-definitiva/registros','GET',fn()=>Access::isAdmin(),fn($r)=>$purgeCatalog->listing($r->get_params()));
        $this->route('/exclusao-definitiva/previa','POST',fn()=>Access::isAdmin(),fn($r)=>$purge->preview($this->payload($r)));
        $this->route('/exclusao-definitiva/excluir','POST',fn()=>Access::isAdmin(),fn($r)=>$purge->remove($this->payload($r),$this->key($r)));
        $this->route('/matriculas','GET',$cap('erp_gerenciar_academico'),fn($r)=>(new EnrollmentDirectory($this->db))->search($r->get_params()));
        $this->route('/matriculas/checklist','GET',fn()=>MenuPolicy::can('matriculas'),
            fn($r)=>(new \EducacionalERP\Application\EnrollmentChecklist($this->db))->listing($r->get_params()));
        $this->route('/matriculas/lote','POST',$cap('erp_gerenciar_academico'),fn($r)=>$this->workflow->batch($this->payload($r),$this->key($r)));
        $this->route('/matriculas/filtros','GET',$cap('erp_gerenciar_academico'),fn()=>[
            'turmas'=>$this->db->rows('SELECT idturma,codperiodo,idcurso,idturno,nome FROM '.$this->db->table('turmas').' WHERE codcoligada=%d ORDER BY nome',[\EducacionalERP\Application\Coligadas::current()]),
            'cursos'=>$this->db->rows('SELECT idcurso,nome FROM '.$this->db->table('cursos').' WHERE codcoligada=%d ORDER BY nome',[\EducacionalERP\Application\Coligadas::current()]),
            'turnos'=>$this->db->rows('SELECT idturno,nome FROM '.$this->db->table('turnos').' WHERE codcoligada=%d ORDER BY nome',[\EducacionalERP\Application\Coligadas::current()])]);
        $this->route('/importacao/(?P<tipo>pessoas|alunos|turmas|vinculos|matriculas)','POST',fn()=>Access::isAdmin(),fn($r)=>(new \EducacionalERP\Application\ImportService($this->db,$this->catalog))->row($r['tipo'],$this->payload($r),$this->key($r)));
        $this->route('/me/perfil','GET',fn()=>true,fn()=>$this->ownProfile());
        $this->route('/me/perfil','POST',fn()=>true,fn($r)=>$this->catalog->updateOwn($this->payload($r),$this->key($r))+['avatar_url'=>get_avatar_url(get_current_user_id(),['size'=>80])]);
        $this->route('/me/foto','POST',fn()=>$this->access->person()!==null,fn($r)=>$this->uploadPhoto($r));
        $this->route('/financeiro/alunos','GET',fn()=>current_user_can('erp_consultar_financeiro') && MenuPolicy::can('financeiro'),fn($r)=>$this->studentDirectory($r));
        $this->route('/financeiro/alunos/(?P<id>\\d+)/opcoes','GET',fn()=>current_user_can('erp_consultar_financeiro') && MenuPolicy::can('financeiro'),fn($r)=>$this->financialOptions((int)$r['id']));
        $this->route('/painel','GET',fn()=>true,fn($r)=>$this->dashboard(\EducacionalERP\Application\Coligadas::management()?SchoolSettings::forViewer($r->get_param('codperiodo')):0));
        $this->route('/perfis','GET',fn()=>Access::isAdmin(),fn()=>MenuPolicy::describe());
        $this->route('/perfis','POST',fn()=>Access::isAdmin(),fn($r)=>$this->policyChange('criar',$this->payload($r),$this->key($r)));
        $this->route('/perfis/menus','POST',fn()=>Access::isAdmin(),fn($r)=>$this->policyChange('menus',$this->payload($r),$this->key($r)));
        $this->route('/perfis/pessoa/'.$id,'GET',fn()=>Access::isAdmin(),fn($r)=>(new Accounts($this->db))->summary((int)$r['id']));
        $this->route('/perfis/atribuicao','POST',fn()=>Access::isAdmin(),fn($r)=>$this->assignRole($this->payload($r),$this->key($r)));
        $this->route('/contas/sincronizar','POST',fn()=>Access::isAdmin(),fn($r)=>(new Accounts($this->db))->migrate(max(0,(int)($this->payload($r)['cursor']??0))));
        $this->route('/me','GET',static fn()=>true,fn()=>['wp_user_id'=>(string)get_current_user_id(),'codpessoa'=>$this->access->person(),'alunos'=>$this->access->students()]);
        $this->route('/me/alunos','GET',static fn()=>true,fn()=>$this->access->students());
        foreach(CatalogService::TABLES as $table) {
            $permission=$cap(in_array($table,['pessoas','alunos'],true)?'erp_gerenciar_pessoas':'erp_gerenciar_academico');
            $this->route('/cadastros/'.$table,'POST',$permission,fn($r)=>$this->catalog->create($table,$this->payload($r),$this->key($r)));
            if($table==='periodos_letivos')$this->route('/cadastros/periodos_letivos/'.$id,'GET',$permission,fn($r)=>$this->db->get('periodos_letivos',(int)$r['id']));
            $this->route('/cadastros/'.$table,'GET',$permission,fn($r)=>$this->listCatalog($table,$r));
            $this->route('/cadastros/'.$table.'/'.$id,'POST',fn()=>Access::isAdmin(),fn($r)=>$this->catalog->edit($table,(int)$r['id'],$this->payload($r),$this->key($r)));
        }
        $this->route('/periodos/copiar','POST',fn()=>Access::isAdmin(),fn($r)=>(new \EducacionalERP\Application\PeriodCopyService($this->db,$this->catalog,new Operations($this->db)))->copy($this->payload($r),$this->key($r)));
        $this->route('/colegio','GET',fn()=>Access::isAdmin(),fn()=>\EducacionalERP\Infrastructure\WordPress\SchoolIdentity::payload());
        $this->route('/colegio','POST',fn()=>Access::isAdmin(),fn($r)=>\EducacionalERP\Infrastructure\WordPress\SchoolIdentity::save($this->payload($r)));
        $this->route('/numeracao-pessoas','GET',fn()=>Access::isAdmin(),fn()=>(new \EducacionalERP\Application\PersonNumbering($this->db))->read());
        $this->route('/numeracao-pessoas','POST',fn()=>Access::isAdmin(),fn($r)=>(new \EducacionalERP\Application\PersonNumbering($this->db))->save($this->payload($r),$this->key($r)));
        $this->route('/usuarios','GET',fn()=>MenuPolicy::can('usuarios'),fn($r)=>(new \EducacionalERP\Application\UserService($this->db))->listing(['page'=>$r->get_param('page'),'search'=>$r->get_param('search')]));
        $this->route('/usuarios/convites','POST',fn()=>MenuPolicy::can('usuarios')&&\EducacionalERP\Infrastructure\WordPress\UserPermissions::can('password'),fn($r)=>(new \EducacionalERP\Application\UserService($this->db))->sendInvitations($this->payload($r),$this->key($r)));
        $this->route('/usuarios/'.$id.'/acessos','GET',fn()=>MenuPolicy::can('usuarios')&&\EducacionalERP\Infrastructure\WordPress\UserPermissions::can('access_log'),fn($r)=>(new \EducacionalERP\Application\UserService($this->db))->accessLog((int)$r['id'],(int)($r->get_param('page')?:1)));
        $this->route('/usuarios/'.$id,'POST',fn()=>MenuPolicy::can('usuarios'),fn($r)=>(new \EducacionalERP\Application\UserService($this->db))->update((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/usuarios/'.$id.'/convite','POST',fn()=>MenuPolicy::can('usuarios')&&\EducacionalERP\Infrastructure\WordPress\UserPermissions::can('password'),fn($r)=>(new \EducacionalERP\Application\UserService($this->db))->resendInvitation((int)$r['id'],$this->key($r)));
        $this->route('/secretaria/alunos','GET',$cap('erp_gerenciar_pessoas'),fn($r)=>$this->studentDirectory($r,includeType:true));
        $this->route('/secretaria/alunos','POST',$cap('erp_gerenciar_pessoas'),fn($r)=>$this->workflow->createStudent($this->payload($r),$this->key($r)));
        $this->route('/secretaria/alunos/'.$id,'GET',$cap('erp_gerenciar_pessoas'),fn($r)=>$this->studentSheet((int)$r['id']));
        $mail=new \EducacionalERP\Application\GuardianMail($this->db);
        $this->route('/secretaria/alunos/'.$id.'/responsaveis/(?P<vinculo>[1-9][0-9]{0,17})/email','GET',$cap('erp_gerenciar_pessoas'),fn($r)=>$mail->context((int)$r['id'],(int)$r['vinculo']));
        $this->route('/secretaria/alunos/'.$id.'/responsaveis/(?P<vinculo>[1-9][0-9]{0,17})/email','POST',$cap('erp_gerenciar_pessoas'),fn($r)=>$mail->send((int)$r['id'],(int)$r['vinculo'],$this->payload($r),$this->key($r)));

        $this->route('/pessoas/'.$id,'POST',fn()=>Access::isAdmin(),fn($r)=>$this->catalog->updatePerson((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/alunos/'.$id.'/periodos','POST',$cap('erp_gerenciar_academico'),fn($r)=>$this->workflow->period((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/alunos/'.$id.'/periodos/(?P<link>[1-9][0-9]{0,17})/turma','POST',$cap('erp_gerenciar_academico'),fn($r)=>$this->workflow->assign((int)$r['id'],(int)$r['link'],$this->payload($r),$this->key($r)));
        $this->route('/matriculas/'.$id.'/contrato','POST',$cap('erp_gerenciar_academico'),fn($r)=>$this->academic->createContract((int)$r['id'],$this->payload($r),$this->key($r)));
        foreach(['pessoas','periodos_letivos','cursos','turnos','turmas','planos_pagamento'] as $type) {
            $this->route('/opcoes/'.$type,'GET',$cap($type==='pessoas'?'erp_gerenciar_pessoas':'erp_gerenciar_academico'),fn($r)=>$this->options($type,$r));
        }
        $this->route('/pessoa-usuarios','POST',fn()=>Access::isAdmin(),fn($r)=>$this->catalog->bindUser($this->payload($r),$this->key($r)));
        $this->route('/alunos/'.$id.'/responsaveis','GET',$cap('erp_gerenciar_pessoas'),fn($r)=>$this->guardianView((int)$r['id']));
        $this->route('/alunos/'.$id.'/responsaveis','POST',$cap('erp_gerenciar_pessoas'),fn($r)=>$this->catalog->link((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/matriculas','POST',$cap('erp_gerenciar_academico'),fn($r)=>$this->academic->enroll($this->payload($r),$this->key($r)));
        $this->route('/matriculas/'.$id.'/historico','GET',$cap('erp_gerenciar_academico'),fn($r)=>(new \EducacionalERP\Application\EnrollmentLifecycle($this->db,new Operations($this->db)))->history((int)$r['id']));
        $this->route('/matriculas/'.$id.'/transferencia-externa','POST',fn()=>Access::isAdmin(),fn($r)=>(new \EducacionalERP\Application\EnrollmentLifecycle($this->db,new Operations($this->db)))->external((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/matriculas/'.$id.'/resultado','POST',fn()=>Access::isAdmin(),fn($r)=>(new \EducacionalERP\Application\EnrollmentLifecycle($this->db,new Operations($this->db)))->outcome((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/matriculas/'.$id.'/cancelar-rematricula','POST',fn()=>Access::isAdmin(),fn($r)=>(new \EducacionalERP\Application\EnrollmentLifecycle($this->db,new Operations($this->db)))->cancel((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/documentos-transferencia','POST',fn()=>Access::isAdmin(),fn($r)=>(new \EducacionalERP\Infrastructure\WordPress\PrivateDocuments())->upload($r->get_file_params()['documento']??[]));
        $this->route('/matriculas/'.$id.'/documentos/(?P<token>[a-f0-9]{64})','GET',fn()=>Access::isAdmin(),function($r){
            if(!$this->db->row('SELECT idmovimentacao FROM '.$this->db->table('matricula_movimentacoes').' WHERE idmatricula=%d AND documento_token=%s',[(int)$r['id'],(string)$r['token']]))throw new RuleViolation('Documento não vinculado à matrícula.');$d=(new \EducacionalERP\Infrastructure\WordPress\PrivateDocuments())->read((string)$r['token']);return ['nome'=>$d['name'],'mime'=>$d['mime'],'data'=>$d['data']];
        });
        $this->route('/matriculas/'.$id.'/transferencias','POST',fn()=>Access::isAdmin(),fn($r)=>$this->academic->transfer((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/alunos/'.$id.'/trocas-responsavel-financeiro','POST',$cap('erp_trocar_responsavel_financeiro'),fn($r)=>$this->finance->changeGuardian((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/lancamentos/'.$id.'/baixas','POST',$cap('erp_baixar_lancamentos'),fn($r)=>$this->finance->pay((int)$r['id'],$this->payload($r),$this->key($r)));
        $financialDeletion=new \EducacionalERP\Application\FinancialDeletion($this->db,new Operations($this->db));
        $this->route('/lancamentos/'.$id.'/cancelar','POST',fn()=>Access::canDeleteFinancial(),fn($r)=>$this->finance->cancel((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/lancamentos/'.$id.'/excluir','POST',fn()=>Access::canDeleteFinancial(),fn($r)=>$financialDeletion->remove((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/lancamentos/excluir-lote','POST',fn()=>Access::canDeleteFinancial(),fn($r)=>$financialDeletion->removeBatch($this->payload($r),$this->key($r)));
        $this->route('/lancamentos/'.$id.'/editar','POST',$cap('erp_ajustar_lancamentos'),fn($r)=>$this->finance->edit((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/lancamentos/editar-lote','POST',$cap('erp_ajustar_lancamentos'),fn($r)=>$this->finance->editBatch($this->payload($r),$this->key($r)));
        $this->route('/lancamentos/'.$id.'/ajustes','POST',$cap('erp_ajustar_lancamentos'),fn($r)=>$this->finance->adjust((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/baixas/'.$id.'/estornos','POST',$cap('erp_estornar_baixas'),fn($r)=>$this->finance->reverse((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/ofertas-rematricula','GET',$cap('erp_gerenciar_academico'),fn($r)=>$this->renewal->listOffers($r->get_params()));
        $this->route('/ofertas-rematricula/'.$id,'POST',fn()=>Access::isAdmin(),fn($r)=>$this->renewal->changeOffer((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/ofertas-rematricula/'.$id.'/excluir','POST',fn()=>Access::isAdmin(),fn($r)=>$this->renewal->changeOffer((int)$r['id'],$this->payload($r),$this->key($r),true));
        $this->route('/ofertas-rematricula','POST',$cap('erp_gerenciar_academico'),fn($r)=>$this->renewal->createOffer($this->payload($r),$this->key($r)));
        $this->route('/alunos/'.$id.'/ofertas-rematricula','GET',fn($r)=>(bool)$this->access->accessibleIds((int)$r['id'],'renew'),fn($r)=>$this->portalData((int)$r['id'],'renew',$r->get_param('codperiodo')));
        $this->route('/rematriculas','POST',fn()=>$this->access->person()!==null,fn($r)=>$this->renewal->renew($this->payload($r),$this->key($r)));
        $this->route('/alunos/'.$id.'/matriculas','GET',fn($r)=>(bool)$this->access->accessibleIds((int)$r['id'],'academic'),fn($r)=>$this->portalData((int)$r['id'],'academic',$r->get_param('codperiodo')));
        $this->route('/alunos/'.$id.'/financeiro','GET',fn($r)=>(bool)$this->access->accessibleIds((int)$r['id'],'finance'),fn($r)=>$this->portalData((int)$r['id'],'finance',$r->get_param('codperiodo')));
        $this->route('/exportacao/alunos/'.$id,'GET',$cap('erp_exportar_dados'),fn($r)=>$this->export->student((int)$r['id'],Input::id($r->get_param('codperiodo')?:SchoolSettings::current())));
        $this->route('/exportacao/alunos','GET',$cap('erp_exportar_dados'),fn($r)=>$this->export->collection(Input::id($r->get_param('codperiodo')?:SchoolSettings::current()),max(0,(int)$r->get_param('cursor')),max(1,min(20,(int)($r->get_param('limit')?:10)))));
    }
    private function pendingContracts(\WP_REST_Request $r):array
    {
        $ct=$this->db->table('contratos');$m=$this->db->table('matriculas');$a=$this->db->table('alunos');$p=$this->db->table('pessoas');$t=$this->db->table('turmas');$pl=$this->db->table('periodos_letivos');
        $join=" FROM $ct c JOIN $m m ON m.idmatricula=c.idmatricula JOIN $a a ON a.idaluno=m.idaluno JOIN $p p ON p.codpessoa=a.codpessoa JOIN $t t ON t.idturma=m.idturma_atual JOIN $pl pl ON pl.codperiodo=m.codperiodo WHERE c.parcelas_geradas=0 AND c.status='ativo' AND m.status IN ('reservado','cursando','ativa') AND m.codcoligada=%d";$args=[\EducacionalERP\Application\Coligadas::current()];
        $period=SchoolSettings::resolve($r->get_param('codperiodo'));if($period){$join.=' AND m.codperiodo=%d';$args[]=$period;}
        $search=trim((string)$r->get_param('search'));if($search!==''){$join.=' AND (p.nome LIKE %s OR a.ra LIKE %s)';$term='%'.$this->db->wp->esc_like($search).'%';$args[]=$term;$args[]=$term;}
        $page=max(1,(int)$r->get_param('page'));$total=(int)$this->db->row('SELECT COUNT(*) AS n'.$join,$args)['n'];
        return ['items'=>$this->db->rows('SELECT c.idcontrato,c.numero,a.idaluno,a.ra,p.nome AS aluno,t.nome AS turma,pl.codigo AS periodo,c.plano_nome_snapshot AS plano,c.valor_original_total,c.valor_liquido_total,c.quantidade_parcelas,c.primeiro_vencimento'.$join.' ORDER BY c.idcontrato LIMIT 20 OFFSET %d',[...$args,($page-1)*20]),'total'=>$total,'page'=>$page];
    }
    public function financialOptions(int $student): array
    {
        $a=$this->db->get('alunos',$student);
        if((int)$a['codcoligada']!==\EducacionalERP\Application\Coligadas::current())throw new RuleViolation('Aluno não pertence à coligada de trabalho.');
        $c=$this->db->table('contratos');$m=$this->db->table('matriculas');$b=$this->db->table('baixas');$e=$this->db->table('baixa_estornos');$l=$this->db->table('lancamentos');$p=$this->db->table('parcelas');
        $contracts=$this->db->rows("SELECT c.idcontrato,c.numero FROM $c c JOIN $m m ON m.idmatricula=c.idmatricula WHERE m.idaluno=%d AND c.excluido_em IS NULL ORDER BY c.idcontrato DESC",[$student]);
        $payments=$this->db->rows("SELECT b.idbaixa,b.idlancamento,b.data_pagamento,b.valor_pago FROM $b b JOIN $l l ON l.idlancamento=b.idlancamento JOIN $p p ON p.idparcela=l.idparcela JOIN $c c ON c.idcontrato=p.idcontrato JOIN $m m ON m.idmatricula=c.idmatricula WHERE m.idaluno=%d AND l.excluido_em IS NULL AND NOT EXISTS (SELECT 1 FROM $e e WHERE e.idbaixa=b.idbaixa) ORDER BY b.idbaixa DESC",[$student]);
        return ['contratos'=>$contracts,'lancamentos'=>$this->financeView($student),'baixas'=>$payments,'responsaveis'=>$this->guardianView($student)];
    }
    public function studentDirectory(\WP_REST_Request $r,bool $benefitsOnly=false,bool $includeType=false): array
    {
        $a=$this->db->table('alunos'); $p=$this->db->table('pessoas');
        $page=max(1,min(100000,(int)($r->get_param('page')?:1))); $where=''; $args=[];
        $q=sanitize_text_field((string)$r->get_param('search'));
        if($q!=='') { $where=' WHERE (p.nome LIKE %s OR a.ra LIKE %s)'; $term='%'.$this->db->wp->esc_like($q).'%'; $args=[$term,$term]; }
        $where.=($where?' AND ':' WHERE ').'a.codcoligada=%d';$args[]=\EducacionalERP\Application\Coligadas::current();
        $count=$this->db->row("SELECT COUNT(*) AS n FROM $a a JOIN $p p ON p.codpessoa=a.codpessoa$where",$args);
        $fields=$benefitsOnly?'a.idaluno,a.ra,p.nome':'a.idaluno,a.codcoligada,a.ra,a.ativo,a.versao,p.nome,p.data_nascimento';
        if($includeType)$fields.=',a.tipo_aluno';
        if(!$benefitsOnly&&$r->get_param('bolsas_aluno')==='1'&&current_user_can('erp_gerenciar_academico')&&MenuPolicy::can('matriculas')){
            $grants=$this->db->table('aluno_bolsas');
            $fields.=", (SELECT COALESCE(SUM(b.percentual),0) FROM $grants b WHERE b.idaluno=a.idaluno AND b.ativo=1) AS percentual_bolsa_aluno";
        }
        return ['items'=>$this->db->rows("SELECT $fields FROM $a a JOIN $p p ON p.codpessoa=a.codpessoa$where ORDER BY p.nome,a.idaluno LIMIT 20 OFFSET %d",array_merge($args,[($page-1)*20])),'page'=>$page,'total'=>(int)$count['n']];
    }
    private function ownProfile():array
    {
        $person=$this->access->person();if(!$person)throw new RuleViolation('Sua conta não está vinculada a uma pessoa. Procure a secretaria.');
        $p=(new \EducacionalERP\Application\CivilStatus($this->db))->decorate($this->db->get('pessoas',$person));unset($p['codpessoa_origem'],$p['ativo']);
        $p['foto_url']=!empty($p['foto_attachment_id'])?wp_get_attachment_image_url((int)$p['foto_attachment_id'],'thumbnail'):null;
        return ['pessoa'=>$p,'conta'=>(new Accounts($this->db))->summary($person),'redefinir_senha'=>\EducacionalERP\Presentation\Portal\Portal::url('recuperar_senha')];
    }
    private function dashboard(int $period=0):array
    {
        $cards=[];
        foreach(['pessoas'=>['pessoas','Pessoas cadastradas'],'alunos'=>['alunos','Alunos cadastrados'],'academico'=>['turmas','Turmas cadastradas'],'matriculas'=>['matriculas','Matrículas registradas']] as $menu=>[$table,$title])if(MenuPolicy::can($menu)){
            $where=[];$args=[];if($table!=='pessoas'){$where[]='codcoligada=%d';$args[]=\EducacionalERP\Application\Coligadas::current();}if($table==='matriculas')$where[]='excluido_em IS NULL';if($period&&in_array($table,['turmas','matriculas'],true)){$where[]='codperiodo=%d';$args[]=$period;}
            $cards[]=['menu'=>$menu,'titulo'=>$title,'total'=>(int)$this->db->row('SELECT COUNT(*) AS n FROM '.$this->db->table($table).($where?' WHERE '.implode(' AND ',$where):''),$args)['n']];
        }
        $students=(new \EducacionalERP\Application\FamilyOverview($this->db))->decorate($this->access->students());
        return ['cards'=>$cards,'alunos'=>$students,'avisos_documentos'=>(new \EducacionalERP\Application\DocumentChecklist($this->db))->homeAlerts(),'documentos_em_analise'=>\EducacionalERP\Application\StudentDocuments::canReview()?(int)$this->db->row('SELECT COUNT(*) AS n FROM '.$this->db->table('aluno_documentos')." WHERE codcoligada=%d AND status='pendente'",[\EducacionalERP\Application\Coligadas::current()])['n']:0];
    }
    private function familyPhotoBytes(\WP_REST_Request $r):string
    {
        $file=$r->get_file_params()['foto']??[];
        $path=$file['tmp_name']??null;
        $limit=\EducacionalERP\Application\FamilyStudents::PHOTO_LIMIT;
        if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_string($path)||!is_uploaded_file($path)||(int)($file['size']??0)>$limit)
            throw new RuleViolation('Envie uma imagem JPG, PNG ou WebP de até 5 MB.');
        $bytes=file_get_contents($path,false,null,0,$limit+1);
        if($bytes===false)throw new RuleViolation('Não foi possível ler a foto enviada.');
        return $bytes;
    }
    private function uploadPhoto(\WP_REST_Request $r):array
    {
        $files=$r->get_file_params();$f=$files['foto']??null;
        if(!$f||!empty($f['error'])||(int)$f['size']>5*1024*1024)throw new RuleViolation('Envie uma imagem JPG, PNG ou WebP de até 5 MB.');
        require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/image.php';require_once ABSPATH.'wp-admin/includes/media.php';
        $info=wp_getimagesize($f['tmp_name']);
        if(!$info||$info[0]>4096||$info[1]>4096||!in_array($info['mime'],['image/jpeg','image/png','image/webp'],true))throw new RuleViolation('Imagem inválida ou maior que 4096 × 4096 pixels.');
        $id=media_handle_upload('foto',0,['post_author'=>get_current_user_id(),'post_title'=>'Foto do perfil'],['test_form'=>false,'mimes'=>['jpg|jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp']]);
        if(is_wp_error($id))throw new RuleViolation('Não foi possível enviar a foto: '.$id->get_error_message());
        return ['id'=>(string)$id,'url'=>wp_get_attachment_image_url($id,'thumbnail')];
    }
    private function policyChange(string $action,array $data,string $key):array
    {
        Access::requireAdmin();$result=$action==='criar'?MenuPolicy::create($data):MenuPolicy::save($data);
        $this->db->audit('perfis_acesso',get_current_user_id(),$action,null,$data,$key);return $result;
    }
    private function assignRole(array $d,string $key):array
    {
        Access::requireAdmin();$role=(string)($d['role']??'');
        if((!in_array($role,['erp_secretaria','erp_financeiro','erp_coordenacao','erp_orientacao','erp_supervisao'],true)&&!str_starts_with($role,'erp_custom_'))||!get_role($role))throw new RuleViolation('Selecione um perfil de equipe ou um perfil personalizado. Os perfis Aluno e Responsável são definidos pelos vínculos.');
        $person=Input::id($d['codpessoa']??null);$link=$this->db->row('SELECT wp_user_id FROM '.$this->db->table('pessoa_usuarios').' WHERE codpessoa=%d',[$person]);
        $u=$link?get_userdata((int)$link['wp_user_id']):false;if(!$u)throw new RuleViolation('A pessoa não possui conta WordPress.');
        if(($d['acao']??'')==='adicionar')$u->add_role($role);elseif(($d['acao']??'')==='remover')$u->remove_role($role);else throw new RuleViolation('Ação inválida.');
        $this->db->audit('pessoa_usuarios',$person,'perfil_operacional',null,$d,$key);
        return ['salvo'=>true];
    }
    public function studentSheet(int $id): array
    {
        $a=$this->db->get('alunos',$id); $p=(new \EducacionalERP\Application\CivilStatus($this->db))->decorate($this->db->get('pessoas',(int)$a['codpessoa']));
        $p['foto_url']=!empty($p['foto_attachment_id'])?wp_get_attachment_image_url((int)$p['foto_attachment_id'],'thumbnail'):null;
        $result=['aluno'=>$a,'pessoa'=>$p,'conta'=>(new Accounts($this->db))->summary((int)$a['codpessoa']),'responsaveis'=>$this->guardianView($id),'matriculas'=>[],'periodos_pendentes'=>[]];
        if(current_user_can('erp_gerenciar_academico')) {
            $result['matriculas']=$this->academicView($id);
            $v=$this->db->table('aluno_periodos'); $periods=$this->db->table('periodos_letivos');
            $result['periodos_pendentes']=$this->db->rows("SELECT v.idvinculoperiodo,v.codperiodo,v.status,v.versao,p.codigo,p.descricao FROM $v v JOIN $periods p ON p.codperiodo=v.codperiodo WHERE v.idaluno=%d AND v.status='aguardando_turma' ORDER BY p.data_inicio DESC",[$id]);
        }
        $result['dados_pessoais_permitidos']=\EducacionalERP\Infrastructure\WordPress\StudentRecordPolicy::can('dados_pessoais');
        if(!$result['dados_pessoais_permitidos']){
            $visible=[];foreach((new \EducacionalERP\Application\AdditionalFields($this->db))->all() as $field)if($field['secao_protegida']||!empty($field['idgrupo'])||($field['area_aluno']??'dados')!=='dados')$visible[$field['chave']]=true;
            $result['pessoa']=array_intersect_key($p,array_flip(['codpessoa','nome','foto_url','versao']));
            $result['pessoa']['campos_adicionais']=array_intersect_key($p['campos_adicionais']??[],$visible);$result['conta']=null;
        }
        return $result;
    }
    public function options(string $type,\WP_REST_Request $r): array
    {
        $t=$this->db->table($type); $pk=$this->db->schema()[$type]['pk'][0]; $page=max(1,min(100000,(int)($r->get_param('page')?:1)));
        $where=[]; $args=[];if($type!=='pessoas'){$where[]='codcoligada=%d';$args[]=Input::id($r->get_param('codcoligada')?:\EducacionalERP\Application\Coligadas::current());} $q=sanitize_text_field((string)$r->get_param('search'));
        $name=$type==='periodos_letivos'?'descricao':'nome';
        $where[]=in_array($type,['pessoas','cursos','turnos','planos_pagamento'],true)?'ativo=1':($type==='turmas'?"status='ativa'":"status<>'encerrado'");
        if($q!=='') { $where[]="$name LIKE %s"; $args[]='%'.$this->db->wp->esc_like($q).'%'; }
        if($type==='planos_pagamento'){$where[]='codperiodo=%d';$args[]=Input::id($r->get_param('codperiodo')?:SchoolSettings::current());}
        if($type==='turmas') {
            $where[]='codperiodo=%d'; $args[]=Input::id($r->get_param('codperiodo')?:SchoolSettings::current());
            if($r->get_param('idturno')) { $where[]='idturno=%d'; $args[]=Input::id($r->get_param('idturno')); }
            if($r->get_param('idcurso')) { $where[]='idcurso=%d'; $args[]=Input::id($r->get_param('idcurso')); }
        }
        $filter=' WHERE '.implode(' AND ',$where);
        $count=$this->db->row("SELECT COUNT(*) AS n FROM $t$filter",$args);
        $rows=$this->db->rows("SELECT * FROM $t$filter ORDER BY $name,$pk LIMIT 20 OFFSET %d",array_merge($args,[($page-1)*20])); $items=[];
        foreach($rows as $row) {
            $label=$row[$name];
            if($type==='pessoas') {
                $hints=[];
                if($row['cpf']) { $hints[]='CPF final '.substr($row['cpf'],-4); }
                if($row['data_nascimento']) { $hints[]='nasc. '.implode('/',array_reverse(explode('-',$row['data_nascimento']))); }
                if($row['email']) { $hints[]=$row['email']; }
                if($hints) { $label.=' · '.implode(' · ',$hints); }
            } elseif($type==='periodos_letivos') { $label=$row['codigo'].' — '.$row['descricao']; }
            elseif($type==='turmas') {
                $course=$this->db->get('cursos',(int)$row['idcurso']); $shift=$this->db->get('turnos',(int)$row['idturno']);
                if(!(int)$course['ativo'] || !(int)$shift['ativo']) { continue; }
                $label.=' · '.$course['nome'].' · '.$shift['nome'];
            }
            $items[]=['id'=>(string)$row[$pk],'label'=>$label]+($type==='periodos_letivos'?['codperiodo_proximo'=>$row['codperiodo_proximo']??null]:[]);
        }
        return ['items'=>$items,'page'=>$page,'more'=>$page*20<(int)$count['n']];
    }
    private function listCatalog(string $name,\WP_REST_Request $r): array
    {
        $t=$this->db->table($name); $pk=$this->db->schema()[$name]['pk'][0];
        $page=max(1,min(100000,(int)($r->get_param('page')?:1))); $where=''; $args=[];
        $q=sanitize_text_field((string)$r->get_param('search'));
        $col=in_array($name,['pessoas','cursos','turnos','turmas','planos_pagamento'],true)?'nome':($name==='alunos'?'ra':'descricao');
        if($q!=='') { $where=" WHERE $col LIKE %s"; $args[]='%'.$this->db->wp->esc_like($q).'%'; }
        if($name==='pessoas' && ($code=trim(sanitize_text_field((string)$r->get_param('codigo'))))!==''){
            $where.=($where?' AND ':' WHERE ').'codigo_pessoa=%s';$args[]=\EducacionalERP\Domain\CadastroText::upper($code);
        }
        if($name==='pessoas'&&$r->get_param('codpessoa')!==null){
            $where.=($where?' AND ':' WHERE ').'codpessoa=%d';$args[]=Input::id($r->get_param('codpessoa'));
        }
        if(in_array($name,['turmas','planos_pagamento'],true) && ($period=SchoolSettings::forViewer($r->get_param('codperiodo')))){$where.=($where?' AND ':' WHERE ').'codperiodo=%d';$args[]=$period;}
        if($name==='turmas' && $r->get_param('idcurso')){$where.=($where?' AND ':' WHERE ').'idcurso=%d';$args[]=Input::id($r->get_param('idcurso'));}
        if($name!=='pessoas'){$where.=($where?' AND ':' WHERE ').'codcoligada=%d';$args[]=\EducacionalERP\Application\Coligadas::current();}
        $order=$name==='turmas'?'nome ASC, codigo ASC, idturma ASC':"$pk DESC";
        $count=$this->db->row("SELECT COUNT(*) AS n FROM $t$where",$args);
        $from=$t;$fields='*';
        if($name==='turmas'){
            $from.=' t';
            $enrollments=$this->db->table('matriculas');
            $shifts=$this->db->table('turnos');
            $occupying=\EducacionalERP\Domain\EnrollmentStatus::sql();
            $fields="t.*, (SELECT u.nome FROM $shifts u WHERE u.codcoligada=t.codcoligada AND u.idturno=t.idturno) AS turno_nome,
                (SELECT COUNT(*) FROM $enrollments m WHERE m.codcoligada=t.codcoligada AND m.codperiodo=t.codperiodo
                    AND m.idturma_atual=t.idturma AND m.excluido_em IS NULL AND m.status IN $occupying) AS vagas_preenchidas";
        }
        $rows=$this->db->rows("SELECT $fields FROM $from$where ORDER BY $order LIMIT 20 OFFSET %d",array_merge($args,[($page-1)*20]));
        if($name==='periodos_letivos')foreach($rows as &$row){$row['proximo_periodo_nome']=empty($row['codperiodo_proximo'])?'Não definido':$this->db->get('periodos_letivos',(int)$row['codperiodo_proximo'])['descricao'];}unset($row);
        if($name==='planos_pagamento')foreach($rows as &$row){$row['periodo_nome']=empty($row['codperiodo'])?'Não definido — editar':$this->db->get('periodos_letivos',(int)$row['codperiodo'])['descricao'];}unset($row);
        if($name==='turmas')foreach($rows as &$row){if(!empty($row['idturma_proxima'])){$row['proxima_turma']=$this->db->get('turmas',(int)$row['idturma_proxima']);}}unset($row);
        if($name==='pessoas') {
            $accounts=new Accounts($this->db);$a=$this->db->table('alunos');
            foreach($rows as &$row) {
                $row=(new \EducacionalERP\Application\CivilStatus($this->db))->decorate($row);
                $row['conta']=$accounts->summary((int)$row['codpessoa']);
                $student=$this->db->row("SELECT idaluno FROM $a WHERE codpessoa=%d AND codcoligada=%d",[(int)$row['codpessoa'],\EducacionalERP\Application\Coligadas::current()]);
                $row['idaluno']=$student['idaluno']??null;
            }
        }
        return ['items'=>$rows,'page'=>$page,'total'=>(int)$count['n']];
    }
    public function guardianView(int $student): array
    {
        $v=$this->db->table('aluno_responsaveis'); $p=$this->db->table('pessoas');
        return $this->db->rows("SELECT v.versao,v.idvinculo,v.codpessoa_responsavel,p.nome,p.email,p.telefone,v.parentesco,v.responsavel_academico,v.responsavel_financeiro,v.pode_rematricular,v.inicio_vigencia,v.fim_vigencia FROM $v v JOIN $p p ON p.codpessoa=v.codpessoa_responsavel WHERE v.idaluno=%d ORDER BY v.idvinculo DESC",[$student]);
    }
    public function portalData(int $student,string $scope,mixed $requested=null):array
    {
        $management=\EducacionalERP\Application\Coligadas::management();if($management&&!$this->access->canStudent($student,$scope))throw new RuleViolation('Sem autorização para consultar este aluno.');$ids=$management?[$student]:$this->access->accessibleIds($student,$scope);$out=[];$configured=false;
        foreach($ids as $id){$local=$this->db->get('alunos',$id);$rows=\EducacionalERP\Application\Coligadas::within((int)$local['codcoligada'],function()use($id,$scope,$requested,$management,&$configured){
            if(!$management&&!SchoolSettings::current())return [];$configured=true;
            $period=SchoolSettings::forViewer($management?$requested:null,$scope==='finance'?'finance':'academic');
            return match($scope){'finance'=>$this->financeView($id,$period),'renew'=>$this->renewal->offers($id,$period),
                default=>(new \EducacionalERP\Application\Curriculum($this->db))->withSubjects($this->academicView($id,$period))};
        });$out=array_merge($out,$rows);}
        if(!$management&&!$configured&&$ids)throw new RuleViolation('A escola ainda não configurou o período letivo vigente.');
        if($scope==='finance')usort($out,static fn($a,$b)=>strcmp($a['vencimento'],$b['vencimento'])?:((int)$a['idlancamento']<=>(int)$b['idlancamento']));
        return $out;
    }
    public function academicView(int $student,int $period=0): array
    {
        $m=$this->db->table('matriculas'); $t=$this->db->table('turmas'); $c=$this->db->table('cursos'); $p=$this->db->table('periodos_letivos'); $u=$this->db->table('turnos'); $ct=$this->db->table('contratos');
        return $this->db->rows("SELECT m.versao,m.idmatricula,m.idmatricula_origem,m.codperiodo,m.idcurso,m.idturma_atual,m.status,m.data_matricula,(SELECT COUNT(*) FROM $ct ct WHERE ct.idmatricula=m.idmatricula AND ct.excluido_em IS NULL) AS contratos,p.codigo AS periodo,c.nome AS curso,t.nome AS turma,u.nome AS turno FROM $m m JOIN $t t ON t.idturma=m.idturma_atual JOIN $c c ON c.idcurso=m.idcurso JOIN $p p ON p.codperiodo=m.codperiodo JOIN $u u ON u.idturno=t.idturno WHERE m.idaluno=%d AND m.excluido_em IS NULL".($period?' AND m.codperiodo=%d':'')." ORDER BY p.data_inicio DESC",$period?[$student,$period]:[$student]);
    }
    private function integrationRoutes():void
    {
        $service=new \EducacionalERP\Application\IntegrationService($this->db,new Operations($this->db),$this->catalog);
        $admin=static fn()=>Access::isAdmin();$id='(?P<id>[1-9][0-9]{0,17})';
        $companies=new \EducacionalERP\Application\Coligadas($this->db);
        $this->route('/coligadas','GET',fn()=>\EducacionalERP\Application\Coligadas::management(),fn()=>$companies->listing());
        $this->route('/coligadas','POST',fn()=>Access::isAdmin(),fn($r)=>$companies->save($this->payload($r),$this->key($r)));
        $this->route('/coligadas/selecionar','POST',fn()=>\EducacionalERP\Application\Coligadas::management(),fn($r)=>$companies->choose($this->payload($r)));

        foreach(['alunos','matriculas','financeiro'] as $resource){
            $this->route('/integracao/'.$resource,'GET',$admin,fn($r)=>$service->collection($resource,$r->get_params()));
            $this->route('/integracao/'.$resource.'/'.$id,'GET',$admin,fn($r)=>$service->detail($resource,(int)$r['id']));
        }
        $this->route('/integracao/alunos','POST',$admin,fn($r)=>$service->createStudent($this->payload($r),$this->key($r)));
        $this->route('/integracao/alunos/'.$id,'PATCH',$admin,fn($r)=>$this->catalog->edit('alunos',(int)$r['id'],$this->versioned($r),$this->key($r)));
        $this->route('/integracao/pessoas','POST',$admin,fn($r)=>$this->catalog->create('pessoas',$this->payload($r),$this->key($r)));
        $this->route('/integracao/pessoas/'.$id,'PATCH',$admin,fn($r)=>$this->catalog->edit('pessoas',(int)$r['id'],$this->versioned($r),$this->key($r)));
        $this->route('/integracao/alunos/'.$id.'/vinculos','POST',$admin,fn($r)=>$this->catalog->link((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/integracao/alunos/'.$id.'/responsavel-financeiro','POST',$admin,fn($r)=>$this->finance->changeGuardian((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/integracao/matriculas','POST',$admin,fn($r)=>$this->academic->enroll($this->payload($r),$this->key($r)));
        $life=new \EducacionalERP\Application\EnrollmentLifecycle($this->db,new Operations($this->db));
        $this->route('/integracao/matriculas/'.$id.'/transferencia','POST',$admin,fn($r)=>$this->academic->transfer((int)$r['id'],$this->versioned($r),$this->key($r)));
        $this->route('/integracao/matriculas/'.$id.'/cancelamento','POST',$admin,fn($r)=>$life->cancel((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/integracao/matriculas/'.$id.'/resultado','POST',$admin,fn($r)=>$life->outcome((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/integracao/financeiro','POST',$admin,fn($r)=>$this->academic->generateInstallments(Input::id($this->payload($r)['idcontrato']??null),$this->key($r)));
        $this->route('/integracao/financeiro/'.$id,'PATCH',$admin,fn($r)=>$this->finance->edit((int)$r['id'],$this->versioned($r),$this->key($r)));
        $this->route('/integracao/financeiro/editar-lote','POST',$admin,fn($r)=>$this->finance->editBatch($this->payload($r),$this->key($r)));
        $this->route('/integracao/financeiro/'.$id.'/baixas','POST',$admin,fn($r)=>$this->finance->pay((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/integracao/baixas/'.$id.'/estorno','POST',$admin,fn($r)=>$this->finance->reverse((int)$r['id'],$this->payload($r),$this->key($r)));
        $this->route('/integracao/contratos/'.$id.'/parcelas','POST',$admin,fn($r)=>$this->academic->generateInstallments((int)$r['id'],$this->key($r)));
    }
    private function versioned(\WP_REST_Request $r):array
    {
        $data=$this->payload($r);Input::id($data['versao']??null);return $data;
    }
    public function financeView(int $student,int $period=0): array
    {
        $l=$this->db->table('lancamentos'); $p=$this->db->table('parcelas'); $c=$this->db->table('contratos'); $m=$this->db->table('matriculas');
        $where=$period?' AND m.codperiodo=%d':''; $args=$period?[$student,$period]:[$student];
        if(!current_user_can('erp_consultar_financeiro')) { $where.=' AND l.codpessoa_rf_atual=%d'; $args[]=$this->access->person()??0; }
        $rows=array_map([\EducacionalERP\Domain\FinancialStatus::class,'present'], $this->db->rows("SELECT l.versao,l.codcoligada,l.pontualidade_snapshot,l.bolsa_aplicada,l.bolsas_json,l.valor_cancelado,l.cancelado_em,l.idlancamento,c.numero AS contrato,p.numero AS parcela,l.vencimento,l.valor_original,l.desconto_incondicional,l.valor_liquido,l.desconto_condicional_aplicado,l.juros_aplicados,l.multa_aplicada,l.valor_baixa,l.saldo_aberto,l.status FROM $l l JOIN $p p ON p.idparcela=l.idparcela JOIN $c c ON c.idcontrato=p.idcontrato JOIN $m m ON m.idmatricula=c.idmatricula WHERE m.idaluno=%d AND l.excluido_em IS NULL$where ORDER BY l.vencimento,l.idlancamento",$args));
        $rows=(new \EducacionalERP\Application\ContractDiscounts($this->db,new Operations($this->db)))->decorate($rows);
        return (new \EducacionalERP\Application\EducbankInvoiceStatus($this->db))->decorate($rows,current_user_can('erp_consultar_financeiro'));
    }
}
