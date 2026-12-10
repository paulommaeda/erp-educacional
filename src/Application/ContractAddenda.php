<?php
declare(strict_types=1);

namespace EducacionalERP\Application;

use EducacionalERP\Domain\{ContractMarkup,Input,RuleViolation,Store};
use EducacionalERP\Infrastructure\WordPress\Access;

final class ContractAddenda
{
    public const DEFAULT_TEXT = "TERMO ADITIVO AO CONTRATO [contrato_numero]\n\nAluno: [aluno_nome] · RA [aluno_ra]\nResponsável financeiro: [responsavel_nome]\nPeríodo letivo: [periodo_codigo] · Turma: [turma_nome]\n\nValor original do contrato: [contrato_valor_original]\nParcelamento original: [contrato_parcelamento_original]\nBolsas: [aditivo_bolsas]\nOutros descontos incondicionais: [aditivo_descontos]\nTotal de bolsas e descontos: [contrato_desconto]\nValor líquido sem pontualidade: [aditivo_valor_liquido_sem_pontualidade]\n\n[aditivo_parcelas]\n\nAs demais cláusulas do contrato permanecem em vigor.";

    public function __construct(private Store $db) {}

    public function contract(int $id,bool $lock=false):array
    {
        $row=$this->db->get('contratos',$id,$lock);
        if((int)$row['codcoligada']!==Coligadas::current()||$row['excluido_em'])throw new RuleViolation('Contrato indisponível nesta coligada.');
        return $row;
    }

    public function get(int $contract,int $id,bool $lock=false):array
    {
        $row=$this->db->get('contrato_aditivos',$id,$lock);
        if((int)$row['idcontrato']!==$contract||(int)$row['codcoligada']!==Coligadas::current())
            throw new RuleViolation('Aditivo indisponível neste contrato.');
        return $row;
    }

    public function models():array
    {
        Access::requireManageContracts();
        $models=$this->db->table('modelos_aditivo');
        return ['items'=>$this->db->rows("SELECT * FROM $models WHERE codcoligada=%d ORDER BY ativo DESC,nome,idmodelo_aditivo",[Coligadas::current()]),
            'shortcodes'=>ContractTemplates::ADDENDUM_TOKENS+ContractTemplates::TOKENS,'texto_padrao'=>self::DEFAULT_TEXT];
    }

    private function model(int $id,bool $lock=false):array
    {
        $row=$this->db->get('modelos_aditivo',$id,$lock);
        if((int)$row['codcoligada']!==Coligadas::current())throw new RuleViolation('Modelo de aditivo indisponível.');
        return $row;
    }

    public function saveModel(?int $id,array $data,string $key):array
    {
        Access::requireManageContracts();
        if(array_diff(array_keys($data),['nome','texto','formato_texto','ativo','versao']))throw new RuleViolation('Campo de modelo inválido.');
        if(!in_array($data['ativo']??null,[0,1,'0','1'],true))throw new RuleViolation('Situação inválida.');
        $fields=ContractMarkup::prepare($data['texto']??null,$data['formato_texto']??'auto')+[
            'nome'=>Input::text($data['nome']??null,191),'ativo'=>(int)$data['ativo']];
        return $this->db->atomic(fn()=>(new Operations($this->db))->run($key,'salvar_modelo_aditivo',['id'=>$id]+$data,function()use($id,$data,$fields,$key){
            $before=$id?$this->model($id,true):null;
            if($before&&(int)$before['versao']!==Input::id($data['versao']??null))throw new RuleViolation('O modelo foi alterado. Reabra a edição.');
            if($id)$this->db->update('modelos_aditivo',$id,$fields);
            else $id=$this->db->insert('modelos_aditivo',$fields);
            $this->db->audit('modelos_aditivo',$id,$before?'editar':'criar',null,['nome'=>$fields['nome']],$key);
            return $this->model($id);
        }));
    }

    public function listing(int $contract,int $page):array
    {
        Access::requireManageContracts();
        $parent=$this->contract($contract);
        $page=max(1,min(100000,$page));
        $table=$this->db->table('contrato_aditivos');$attempts=$this->db->table('assinatura_envios');
        $rows=$this->db->rows("SELECT a.idaditivo,a.assinado_em,a.criado_em,
            (SELECT e.situacao FROM $attempts e WHERE e.codcoligada=a.codcoligada AND e.idaditivo=a.idaditivo ORDER BY e.revisao DESC LIMIT 1) AS situacao
            FROM $table a WHERE a.codcoligada=%d AND a.idcontrato=%d ORDER BY a.idaditivo DESC LIMIT 21 OFFSET %d",[Coligadas::current(),$contract,($page-1)*20]);
        return ['items'=>array_slice($rows,0,20),'page'=>$page,'more'=>count($rows)>20,'ativo'=>$parent['status']==='ativo'];
    }

    public function detail(int $contract,int $id):array
    {
        Access::requireManageContracts();
        $this->contract($contract);
        return $this->get($contract,$id);
    }

    public function save(int $contract,?int $id,array $data,string $key):array
    {
        Access::requireManageContracts();
        if(array_diff(array_keys($data),['idmodelo_aditivo','modelo_versao','texto','formato_texto','versao']))throw new RuleViolation('Campo de aditivo inválido.');
        return ContractTextLock::run($this->db,fn()=>$this->db->atomic(fn()=>(new Operations($this->db))->run(
            $key,'salvar_aditivo',['idcontrato'=>$contract,'idaditivo'=>$id]+$data,function()use($contract,$id,$data,$key){
                $parent=$this->contract($contract,true);
                if($parent['status']!=='ativo')throw new RuleViolation('O contrato deve estar ativo.');
                $old=$id?$this->get($contract,$id,true):null;
                if($old&&(int)$old['versao']!==Input::id($data['versao']??null))throw new RuleViolation('O aditivo mudou. Reabra a edição.');
                if($old&&$old['assinado_em'])throw new RuleViolation('O texto de um aditivo assinado está bloqueado.');
                if($old&&$this->db->row('SELECT idenvio FROM '.$this->db->table('assinatura_envios').
                    " WHERE idcontrato=%d AND idaditivo=%d AND situacao IN ('preparado','draft','sent','viewed','signed') LIMIT 1",[$contract,$id]))
                    throw new RuleViolation('Encerre a solicitação de assinatura antes de alterar o aditivo.');
                $model=null;
                if(!empty($data['idmodelo_aditivo'])){
                    $model=$this->model(Input::id($data['idmodelo_aditivo']),true);
                    if(!(int)$model['ativo']||(int)$model['versao']!==Input::id($data['modelo_versao']??null))
                        throw new RuleViolation('Modelo alterado ou inativo. Selecione novamente.');
                }
                $markup=ContractMarkup::prepare($data['texto']??$model['texto']??null,$data['formato_texto']??$model['formato_texto']??'auto');
                $templates=new ContractTemplates($this->db,new Operations($this->db));
                $tokens=$templates->addendumValues($parent);
                $rendered=$templates->renderAddendum($markup,$parent,$tokens);
                $fields=$markup+['idmodelo_aditivo'=>$model['idmodelo_aditivo']??null,
                    'codpessoa_rf_atual'=>$parent['codpessoa_rf_atual'],'contrato_numero_snapshot'=>$parent['numero'],'termo_snapshot'=>$rendered,
                    'financeiro_hash'=>self::valuesHash($parent,$tokens)];
                if($id)$this->db->update('contrato_aditivos',$id,$fields);
                else $id=$this->db->insert('contrato_aditivos',$fields+['idcontrato'=>$contract,'autor_wp_user_id'=>get_current_user_id()]);
                $this->db->audit('contrato_aditivos',$id,$old?'editar':'criar',null,['idcontrato'=>$contract,'termo_hash'=>hash('sha256',$rendered)],$key);
                return $this->get($contract,$id);
            }
        )));
    }

    public function checkForSend(array $parent,array $addendum):void
    {
        $tokens=(new ContractTemplates($this->db,new Operations($this->db)))->addendumValues($parent);
        if(!hash_equals($addendum['financeiro_hash'],self::valuesHash($parent,$tokens)))
            throw new RuleViolation('Os valores, o número do contrato ou o responsável mudaram. Reabra o aditivo, salve e confira a nova prévia.');
    }

    private static function valuesHash(array $contract,array $tokens):string
    {
        return hash('sha256',wp_json_encode([$contract['numero'],$contract['codpessoa_rf_atual'],$tokens]));
    }

    public static function document(array $parent,array $addendum):array
    {
        return [
            'numero'=>$addendum['contrato_numero_snapshot'].'-A'.$addendum['idaditivo'],
            'assinatura_numero_snapshot'=>null,'termo_snapshot'=>$addendum['termo_snapshot'],
            'formato_texto'=>$addendum['formato_texto'],'versao_termo'=>'1','versao'=>$addendum['versao'],
            'idmodelo'=>$addendum['idmodelo_aditivo'],'modelo_nome_snapshot'=>null,'modelo_versao_snapshot'=>null,
            'codpessoa_rf_atual'=>$addendum['codpessoa_rf_atual'],'assinado_em'=>$addendum['assinado_em'],
            'assinatura_texto_hash'=>$addendum['assinatura_texto_hash'],'tipo_documento'=>'aditivo'
        ]+$parent;
    }

    public function pdf(int $contract,int $id):array
    {
        $addendum=$this->detail($contract,$id);
        $contracts=new Contracts($this->db,new Operations($this->db));
        return (new ContractPrint($this->db,$contracts))->render(self::document($contracts->detail($contract),$addendum));
    }
}
