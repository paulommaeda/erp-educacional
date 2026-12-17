<?php
declare(strict_types=1);
namespace EducacionalERP\Application;

use EducacionalERP\Domain\{Store,Input,Money,RuleViolation};
use EducacionalERP\Infrastructure\Signature\Settings as SignatureSettings;
use EducacionalERP\Infrastructure\WordPress\{Access,ReportPolicy};

final class Contracts
{
    public function __construct(private Store $db,private Operations $ops) {}
    public static function summary(array $contract):array {return array_intersect_key($contract,array_flip(['idcontrato','numero','codcoligada','status','quantidade_parcelas','primeiro_vencimento','valor_liquido_total','parcelas_geradas','versao','assinado_em']));}
    private const LIST_COLUMNS='c.idcontrato,c.numero,c.versao,c.status,c.assinado_em,c.parcelas_geradas,c.valor_liquido_total,c.quantidade_parcelas,c.primeiro_vencimento,c.idcontrato_substituido,c.replanejamento_erro,a.idaluno,a.ra,p.nome AS aluno,t.nome AS turma,pl.codigo AS periodo';
    private const SUMMARY_COLUMNS=',c.valor_original_total,c.desconto_incondicional_total,c.pontualidade_snapshot,c.codcoligada';
    private const SIGNATURE_STATES=['nao_enviado','automatico_pendente','automatico_erro','preparado','draft','sent','viewed','assinado_eletronico',
        'assinado_registrado','revisao_assinada','rejeitado','expired','cancelled'];

    private static function signatureState():string
    {
        $automatic='';
        if(SignatureSettings::read()['enviar_apos_documentos']){
            $eligible="c.status='ativo' AND (s.situacao IS NULL OR s.situacao IN ('preparado','rejeitado'))";
            $automatic="WHEN $eligible AND c.assinatura_auto_erro<>'' THEN 'automatico_erro'
                        WHEN $eligible AND c.assinatura_auto_apos IS NOT NULL THEN 'automatico_pendente'";
        }
        return "CASE
            WHEN c.assinado_em IS NOT NULL AND s.situacao='signed' AND s.vinculado=1 THEN 'assinado_eletronico'
            WHEN c.assinado_em IS NOT NULL THEN 'assinado_registrado'
            WHEN s.situacao='signed' THEN 'revisao_assinada'
            $automatic
            ELSE COALESCE(s.situacao,'nao_enviado') END";
    }

    public function listing(array $query):array
    {
        Access::requireReadContracts();
        $page=max(1,min(100000,(int)($query['page']??1)));
        $period=SchoolSettings::resolve($query['codperiodo']??null);
        $financial=($query['visao']??null)==='bolsas';
        $signatureState=!$financial&&Access::canManageContracts()?self::signatureState():null;
        [$from,$args]=$this->filters($query,$period,$signatureState);
        $total=(int)$this->db->row('SELECT COUNT(*) AS n'.$from,$args)['n'];
        $columns=self::LIST_COLUMNS.($financial?self::SUMMARY_COLUMNS:'');
        if($signatureState!==null)$columns.=', '.$signatureState.' AS assinatura_situacao,s.idenvio,s.situacao AS envio_situacao,s.vinculado';
        $items=$this->db->rows('SELECT '.$columns.$from.' ORDER BY c.idcontrato DESC LIMIT 20 OFFSET %d',[...$args,($page-1)*20]);
        if($financial)return ['items'=>(new ContractFinancialSummary($this->db))->listing($items),'total'=>$total,'page'=>$page];
        if($signatureState!==null){
            foreach($items as &$item){
                $item['envio_assinatura']=$item['idenvio']===null?null:['idcontrato'=>$item['idcontrato'],
                    'idenvio'=>$item['idenvio'],'situacao'=>$item['envio_situacao'],'vinculado'=>$item['vinculado']];
                unset($item['idenvio'],$item['envio_situacao'],$item['vinculado']);
            }
            unset($item);
        }
        return ['items'=>$items,'total'=>$total,'page'=>$page];
    }

    public function report(array $query):array
    {
        if(!isset(ReportPolicy::available()['contratos']))throw new RuleViolation('Sem acesso ao relatório de contratos.');
        [$from,$args]=$this->filters($query,SchoolSettings::resolve($query['codperiodo']??'todos'));
        $items=$this->db->rows('SELECT '.self::LIST_COLUMNS.self::SUMMARY_COLUMNS.$from.' ORDER BY c.idcontrato DESC',$args);
        return (new ContractFinancialSummary($this->db))->listing($items);
    }

    private function filters(array $query,int $period,?string $signatureState=null):array
    {
        $from=' FROM '.$this->db->table('contratos').' c JOIN '.$this->db->table('matriculas').' m ON m.idmatricula=c.idmatricula JOIN '.$this->db->table('alunos').' a ON a.idaluno=m.idaluno JOIN '.$this->db->table('pessoas').' p ON p.codpessoa=a.codpessoa JOIN '.$this->db->table('turmas').' t ON t.idturma=m.idturma_atual JOIN '.$this->db->table('periodos_letivos').' pl ON pl.codperiodo=m.codperiodo';
        if($signatureState!==null){
            $s=$this->db->table('assinatura_envios');
            $from.=" LEFT JOIN $s s ON s.idenvio=(SELECT latest.idenvio FROM $s latest
                WHERE latest.idcontrato=c.idcontrato AND latest.codcoligada=c.codcoligada AND latest.idaditivo IS NULL ORDER BY latest.revisao DESC LIMIT 1)";
        }
        $from.=' WHERE c.codcoligada=%d AND c.excluido_em IS NULL';$args=[Coligadas::current()];
        if($period){$from.=' AND m.codperiodo=%d';$args[]=$period;}
        if(!empty($query['idturma'])){$from.=' AND m.idturma_atual=%d';$args[]=Input::id($query['idturma']);}
        $search=trim((string)($query['search']??''));if(strlen($search)>191)throw new RuleViolation('Busca muito longa.');
        if($search!==''){$from.=' AND (c.numero LIKE %s OR p.nome LIKE %s OR a.ra LIKE %s)';$term='%'.addcslashes($search,'_%\\').'%';array_push($args,$term,$term,$term);}
        if(!empty($query['idaluno'])){$from.=' AND m.idaluno=%d';$args[]=Input::id($query['idaluno']);}
        $status=(string)($query['status']??'');if($status!==''&&!in_array($status,['ativo','cancelado','pendente',ContractRescheduling::PENDING],true))throw new RuleViolation('Situação de contrato inválida.');
        if($status==='pendente')$from.=" AND c.status='ativo' AND c.parcelas_geradas=0";elseif($status!==''){$from.=' AND c.status=%s';$args[]=$status;}
        $signature=$query['assinatura']??'';
        if($signatureState!==null&&in_array($signature,self::SIGNATURE_STATES,true)){
            $from.=' AND ('.$signatureState.')=%s';$args[]=$signature;
        }else{
            $from.=match($signature){
                ''=>'',
                'assinado'=>' AND c.assinado_em IS NOT NULL',
                'nao_assinado'=>' AND c.assinado_em IS NULL',
                default=>throw new RuleViolation('Filtro de assinatura inválido.')
            };
        }
        return [$from,$args];
    }

    public function financialSummary(int $id):array
    {
        Access::requireReadContracts();
        return $this->db->atomic(function()use($id){
            $contract=$this->contract($id);
            [$from,$args]=$this->filters([],0);
            $row=$this->db->row('SELECT '.self::LIST_COLUMNS.self::SUMMARY_COLUMNS.$from.' AND c.idcontrato=%d',[...$args,$id]);
            if(!$row)throw new RuleViolation('Resumo do contrato indisponível.');
            $row['responsavel']=$this->db->get('pessoas',(int)$contract['codpessoa_rf_atual'])['nome'];
            $row['data_contrato']=$contract['data_contrato'];
            return (new ContractFinancialSummary($this->db))->detail($row);
        });
    }

    private function contract(int $id,bool $lock=false):array
    {
        $c=$this->db->get('contratos',$id);
        if((int)$c['codcoligada']!==Coligadas::current()||!empty($c['excluido_em']))throw new RuleViolation('Contrato indisponível nesta coligada.');
        if($lock){$m=$this->db->get('matriculas',(int)$c['idmatricula']);$this->db->get('alunos',(int)$m['idaluno'],true);$this->db->get('matriculas',(int)$m['idmatricula'],true);$c=$this->db->get('contratos',$id,true);if(!empty($c['excluido_em']))throw new RuleViolation('Contrato já excluído.');}return $c;
    }
    public function detail(int $id):array
    {
        Access::requireManageContracts();
        return $this->detailForSignature($id);
    }

    /** Internal company-scoped read for the signature worker. REST reads use detail(). */
    public function detailForSignature(int $id):array
    {
        $c=$this->contract($id);$m=$this->db->get('matriculas',(int)$c['idmatricula']);$a=$this->db->get('alunos',(int)$m['idaluno']);$p=$this->db->get('pessoas',(int)$a['codpessoa']);$rf=$this->db->get('pessoas',(int)$c['codpessoa_rf_atual']);
        $c['aluno']=$p['nome'];$c['ra']=$a['ra'];$c['idaluno']=$a['idaluno'];$c['responsavel']=$rf['nome'];$c['responsavel_email']=$rf['email']??'';$c['periodo']=$this->db->get('periodos_letivos',(int)$m['codperiodo'])['codigo'];$c['turma']=$this->db->get('turmas',(int)$m['idturma_atual'])['nome'];
        $c['bolsas_aluno']=(new StudentScholarships($this->db))->forContract($id);
        $c['total_parcelas']=(int)$this->db->row('SELECT COUNT(*) AS n FROM '.$this->db->table('parcelas').' WHERE idcontrato=%d',[$id])['n'];
        $c['lancamentos_ativos']=(int)$this->db->row('SELECT COUNT(*) AS n FROM '.$this->db->table('lancamentos').' l JOIN '.$this->db->table('parcelas').' p ON p.idparcela=l.idparcela WHERE p.idcontrato=%d AND l.excluido_em IS NULL',[$id])['n'];return $c;
    }
    public function update(int $id,array $data,string $key):array
    {
        Access::requireManageContracts();
        if(array_diff(array_keys($data),['versao','motivo','numero','data_contrato','termo','formato_texto','versao_termo','idmodelo','modelo_versao','valor_original_total','desconto_incondicional_total','mensalidade_base_total','desconto_base_total','quantidade_parcelas','primeiro_vencimento']))throw new RuleViolation('Campo de contrato inválido.');
        $reason=Input::text($data['motivo']??null,2000);$version=Input::id($data['versao']??null);
        return ContractTextLock::run($this->db,fn()=>$this->db->atomic(function()use($id,$data,$version,$reason,$key){
            $current=$this->contract($id,true);if(\EducacionalERP\Domain\ContractText::signed($current)&&array_intersect(array_keys($data),['termo','formato_texto','versao_termo','idmodelo','modelo_versao']))\EducacionalERP\Domain\ContractText::requireEditable($current);
            return $this->ops->run($key,'editar_contrato',['idcontrato'=>$id]+$data,function()use($id,$data,$version,$reason,$key){
            $c=$this->contract($id,true);if((int)$c['versao']!==$version)throw new RuleViolation('Contrato alterado. Reabra a edição.');
            if($c['status']!=='ativo')throw new RuleViolation('Somente contratos ativos podem ser editados.');$fields=[];
            foreach(['numero'=>100,'versao_termo'=>40] as $field=>$max)if(isset($data[$field]))$fields[$field]=Input::text($data[$field],$max);
            if(isset($data['data_contrato']))$fields['data_contrato']=Input::date($data['data_contrato']);
            if(isset($fields['numero'])&&$this->db->row('SELECT idcontrato FROM '.$this->db->table('contratos').' WHERE codcoligada=%d AND numero=%s AND idcontrato<>%d',[$c['codcoligada'],$fields['numero'],$id]))throw new RuleViolation('Número de contrato já utilizado.');
            $newPricing=$c['mensalidade_base_total']!==null;
            if($newPricing){foreach(['valor_original_total','desconto_incondicional_total'] as $derived)if(isset($data[$derived])&&Money::cents($data[$derived])!==Money::cents($c[$derived]))throw new RuleViolation('Edite a anuidade-base e o desconto manual. Os totais com bolsas são calculados pelo sistema.');}
            elseif(isset($data['mensalidade_base_total'])||isset($data['desconto_base_total']))throw new RuleViolation('Este contrato mantém a regra de valores anterior.');
            $financial=[...($newPricing?['mensalidade_base_total','desconto_base_total']:['valor_original_total','desconto_incondicional_total']),'quantidade_parcelas','primeiro_vencimento'];$changed=false;
            foreach($financial as $field)if(isset($data[$field])&&(string)$data[$field]!== (string)$c[$field])$changed=true;
            if($changed){
                if(isset($data['primeiro_vencimento'])&&$data['primeiro_vencimento']!==$c['primeiro_vencimento'])\EducacionalERP\Domain\EnrollmentDueDate::validate($data['primeiro_vencimento']);
                if((int)$c['parcelas_geradas']||$this->db->row('SELECT idparcela FROM '.$this->db->table('parcelas').' WHERE idcontrato=%d LIMIT 1 FOR UPDATE',[$id]))throw new RuleViolation('As parcelas já foram geradas. Ajuste os lançamentos na Gestão financeira.');
                $baseField=$newPricing?'mensalidade_base_total':'valor_original_total';$manualField=$newPricing?'desconto_base_total':'desconto_incondicional_total';$original=Money::positive($data[$baseField]??$c[$baseField]);$discount=Money::cents($data[$manualField]??$c[$manualField]);$count=Input::id($data['quantidade_parcelas']??$c['quantidade_parcelas']);
                if($discount<0||$discount>=$original)throw new RuleViolation('Bolsa deve ser menor que o valor original e não pode ser negativa.');Money::split($original-$discount,$count);
                $fields+=['valor_original_total'=>Money::format($original),'desconto_incondicional_total'=>Money::format($discount),'valor_liquido_total'=>Money::format($original-$discount),'quantidade_parcelas'=>$count,'primeiro_vencimento'=>Input::date($data['primeiro_vencimento']??$c['primeiro_vencimento'])];
                if($newPricing){
                    foreach($this->db->rows('SELECT regras_json FROM '.$this->db->table('contrato_bolsas').' WHERE idcontrato=%d AND ativo=1',[$id]) as $grant)foreach(json_decode($grant['regras_json'],true,64,JSON_THROW_ON_ERROR) as $version)if(!empty($version['regra']['habilitado'])&&(int)$version['regra']['parcela_fim']>$count)throw new RuleViolation('A quantidade de parcelas é menor que a faixa de uma bolsa. Confira as concessões antes de alterar.');
                    $fields+=['mensalidade_base_total'=>Money::format($original),'desconto_base_total'=>Money::format($discount)];
                }
            }
            $textChanged=(isset($data['termo'])&&$data['termo']!==$c['termo_snapshot'])||(isset($data['formato_texto'])&&$data['formato_texto']!==($c['formato_texto']??'texto'));
            if(isset($data['formato_texto'])&&!in_array($data['formato_texto'],['texto','html'],true))throw new RuleViolation('Formato do contrato inválido.');
            if($textChanged&&($fields['versao_termo']??$c['versao_termo'])===$c['versao_termo']&&empty($data['idmodelo']))throw new RuleViolation('Informe uma nova versão do termo ao alterar o texto.');
            if(!$fields&&!$textChanged&&empty($data['idmodelo']))throw new RuleViolation('Informe os campos que deseja editar.');
            if($fields)$this->db->update('contratos',$id,$fields);
            if($changed&&$newPricing)(new Scholarships($this->db))->totalsInside($id);
            if($textChanged||!empty($data['idmodelo'])){
                $reuseSnapshot=empty($data['idmodelo'])&&($data['termo']??$c['termo_snapshot'])===$c['termo_snapshot'];
                (new ContractTemplates($this->db,$this->ops))->applyInside($id,$data,$reuseSnapshot);
            }
            elseif($changed)(new ContractTemplates($this->db,$this->ops))->refreshInside($id);
            $after=$this->db->get('contratos',$id);$this->db->audit('contratos',$id,'editar',$c,['dados'=>$after,'motivo'=>$reason],$key);return $after;
        });}));
    }
    public function sign(int $id,array $data,string $key):array
    {
        Access::requireManageContracts();
        if(array_diff(array_keys($data),['versao','confirmado'])||($data['confirmado']??false)!==true)throw new RuleViolation('Confirme que este contrato foi assinado. O bloqueio do texto será permanente.');
        $version=Input::id($data['versao']??null);
        return ContractTextLock::run($this->db,fn()=>$this->db->atomic(function()use($id,$data,$version,$key){$this->contract($id,true);return $this->ops->run($key,'assinar_texto_contrato',['idcontrato'=>$id]+$data,function()use($id,$version,$key){
            $c=$this->contract($id,true);
            if(\EducacionalERP\Domain\ContractText::signed($c))return ['idcontrato'=>(string)$id,'assinado_em'=>$c['assinado_em'],'ja_assinado'=>true];
            if((int)$c['versao']!==$version)throw new RuleViolation('O contrato mudou. Reabra e confira o texto antes de registrar a assinatura.');
            if($c['status']!=='ativo')throw new RuleViolation('Somente o texto de um contrato ativo pode ser marcado como assinado.');
            $name=trim(strip_tags((string)(wp_get_current_user()->display_name??'')));
            $name=$name!==''&&preg_match('/^.{1,191}/us',$name,$parts)?$parts[0]:'Usuário '.get_current_user_id();
            $fields=['assinado_em'=>gmdate('Y-m-d H:i:s'),'assinado_por_wp_user_id'=>get_current_user_id(),'assinado_por_nome'=>$name,'assinatura_texto_hash'=>hash('sha256',$c['termo_snapshot']),'assinatura_numero_snapshot'=>$c['numero']];
            $this->db->update('contratos',$id,$fields);$this->db->audit('contratos',$id,'registrar_assinatura_texto',['versao'=>$c['versao'],'idmodelo'=>$c['idmodelo'],'modelo_versao'=>$c['modelo_versao_snapshot']],$fields,$key);
            return ['idcontrato'=>(string)$id]+$fields+['ja_assinado'=>false];
        });}));
    }
    public function remove(int $id,array $data,string $key):array
    {
        Access::requireManageContracts();if(array_diff(array_keys($data),['versao','motivo','confirmado']))throw new RuleViolation('Dados de exclusão inválidos.');
        if(($data['confirmado']??false)!==true)throw new RuleViolation('Confirme a exclusão do contrato.');$reason=Input::text($data['motivo']??null,2000);$version=Input::id($data['versao']??null);
        return $this->db->atomic(fn()=>$this->ops->run($key,'excluir_contrato',['idcontrato'=>$id]+$data,function()use($id,$reason,$version,$key){
            $c=$this->contract($id,true);if((int)$c['versao']!==$version)throw new RuleViolation('Contrato alterado. Atualize a tela.');
            if($c['status']===ContractRescheduling::PENDING)throw new RuleViolation('Use Encerrar proposta para preservar o histórico do replanejamento.');
            if($this->db->row('SELECT idcontrato FROM '.$this->db->table('contratos').' WHERE idcontrato_substituido=%d AND excluido_em IS NULL LIMIT 1',[$id]))
                throw new RuleViolation('O contrato de origem é preservado no histórico do replanejamento.');
            if($this->db->row('SELECT l.idlancamento FROM '.$this->db->table('lancamentos').' l JOIN '.$this->db->table('parcelas').' p ON p.idparcela=l.idparcela WHERE p.idcontrato=%d AND l.excluido_em IS NULL LIMIT 1 FOR UPDATE',[$id]))throw new RuleViolation('Exclua primeiro os lançamentos deste contrato na Gestão financeira. Há lançamentos vinculados ainda disponíveis.');
            $signatures=$this->db->table('assinatura_envios');$addenda=$this->db->table('contrato_aditivos');
            if($this->db->row("SELECT idaditivo FROM $addenda WHERE idcontrato=%d AND assinado_em IS NOT NULL LIMIT 1",[$id])
                ||$this->db->row("SELECT idenvio FROM $signatures WHERE idcontrato=%d AND idaditivo IS NOT NULL
                    AND situacao IN ('preparado','draft','sent','viewed','signed') LIMIT 1",[$id]))
                throw new RuleViolation('Este contrato tem aditivo assinado ou com assinatura em aberto. Confira os termos aditivos antes de excluir.');
            $this->db->update('contratos',$id,['status'=>'cancelado','excluido_em'=>gmdate('Y-m-d H:i:s'),'excluido_por_wp_user_id'=>get_current_user_id(),'motivo_exclusao'=>$reason]);
            $this->db->audit('contratos',$id,'excluir',$c,$this->db->get('contratos',$id),$key);return ['excluido'=>true,'idcontrato'=>(string)$id];
        }));
    }
}
