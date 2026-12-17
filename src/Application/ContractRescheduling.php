<?php
declare(strict_types=1);

namespace EducacionalERP\Application;

use EducacionalERP\Domain\{ContractMarkup,ContractText,EnrollmentDueDate,EnrollmentStatus,Input,Money,RuleViolation,Store};
use EducacionalERP\Infrastructure\WordPress\Access;

/** A replacement preserves the issued document. Only a confirmed replacement may suspend its charges. */
final class ContractRescheduling
{
    public const PENDING='replanejamento';

    public function __construct(private Store $db,private Operations $ops) {}

    public function options(int $id):array
    {
        $this->authorize();
        [$contract,$enrollment]=$this->source($id);
        $this->inspect($contract);
        $plans=$this->db->table('planos_pagamento');
        return ['contrato'=>$contract['numero'],'assinado'=>ContractText::signed($contract),
            'quantidade_parcelas'=>(int)$contract['quantidade_parcelas'],'primeiro_vencimento'=>$contract['primeiro_vencimento'],
            'planos'=>$this->db->rows("SELECT idplano,nome,valor_anuidade FROM $plans WHERE codcoligada=%d AND codperiodo=%d AND ativo=1 ORDER BY nome,idplano",
                [Coligadas::current(),$enrollment['codperiodo']])];
    }

    public function preview(int $id,array $data):array
    {
        $this->authorize();
        return $this->db->atomic(function()use($id,$data){
            [$contract,$enrollment]=$this->source($id,true);
            $snapshot=$this->inspect($contract,true);
            return $this->quote($contract,$enrollment,$snapshot,$data)['public'];
        });
    }

    public function create(int $id,array $data,string $key):array
    {
        $this->authorize();
        if(($data['confirmado']??false)!==true)throw new RuleViolation('Confirme o novo parcelamento.');
        $reason=Input::text($data['motivo']??null,2000);
        return ContractTextLock::run($this->db,fn()=>$this->db->atomic(fn()=>$this->ops->run(
            $key,'replanejar_contrato',['idcontrato'=>$id]+$data,function()use($id,$data,$reason,$key){
                [$contract,$enrollment]=$this->source($id,true);
                $snapshot=$this->inspect($contract,true);
                $quote=$this->quote($contract,$enrollment,$snapshot,$data);
                if(!hash_equals($quote['public']['previa'],(string)($data['previa']??'')))
                    throw new RuleViolation('As condições mudaram. Confira uma nova prévia.');
                $number=ContractNumbers::forEnrollment($this->db,(int)$enrollment['idmatricula']);
                $person=$this->db->get('pessoas',(int)$contract['codpessoa_rf_atual']);
                $student=$this->db->get('alunos',(int)$enrollment['idaluno']);
                $name=$this->db->get('pessoas',(int)$student['codpessoa'])['nome'];
                $document=$this->document($contract,$quote['public'],$number,$name,$student['ra'],$person['nome']);
                $new=EducbankOutbox::without(fn()=>$this->db->insert('contratos',$quote['fields']+[
                    'idmatricula'=>$enrollment['idmatricula'],'codcoligada'=>$contract['codcoligada'],'numero'=>$number,
                    'codpessoa_rf_original'=>$contract['codpessoa_rf_atual'],'codpessoa_rf_atual'=>$contract['codpessoa_rf_atual'],
                    'data_contrato'=>Input::today(),'moeda'=>$contract['moeda'],'termo_snapshot'=>$document,'formato_texto'=>'html',
                    'versao_termo'=>'replanejamento-1','status'=>self::PENDING,'parcelas_geradas'=>0,
                    'idcontrato_substituido'=>$id,'replanejamento_hash'=>$snapshot['hash'],'replanejamento_motivo'=>$reason,
                ]));
                $this->db->audit('contratos',$new,'propor_replanejamento',null,
                    ['idcontrato_substituido'=>$id,'motivo'=>$reason,'parcelas'=>$quote['public']['parcelas']],$key);
                $signed=ContractText::signed($contract);
                if(!$signed)$this->activateInside($contract,$this->db->get('contratos',$new,true),$snapshot,$key);
                return ['idcontrato'=>$new,'numero'=>$number,'aguarda_assinatura'=>$signed];
            }
        )));
    }

    /** Called after the signed PDF and webhook state were committed. */
    public function activateSigned(int $id):array
    {
        $key=hash('sha256','replanejamento_assinado:'.$id);
        try{
            return ContractTextLock::run($this->db,fn()=>$this->db->atomic(function()use($id,$key){
                $proposal=$this->owned($id);
                if($proposal['status']!==self::PENDING||!ContractText::signed($proposal))return ['aplicado'=>false];
                [$contract]=$this->source((int)$proposal['idcontrato_substituido'],true);
                $proposal=$this->owned($id,true);
                if($proposal['status']!==self::PENDING||!ContractText::signed($proposal))return ['aplicado'=>false];
                $snapshot=$this->validateProposal($contract,$proposal,true);
                $this->activateInside($contract,$proposal,$snapshot,$key);
                return ['aplicado'=>true];
            }));
        }catch(RuleViolation $e){
            $message=$e->getMessage();
        }catch(\Throwable){
            $message='Falha ao aplicar a proposta assinada. Reabra o contrato e tente aplicar novamente.';
        }
        $this->db->query('UPDATE '.$this->db->table('contratos').
            ' SET replanejamento_erro=%s WHERE idcontrato=%d AND codcoligada=%d AND status=%s',
            [$message,$id,Coligadas::current(),self::PENDING]);
        return ['aplicado'=>false,'erro'=>$message];
    }

    public function apply(int $id):array
    {
        $this->authorize();
        return $this->activateSigned($id);
    }

    public function validateForSend(array $proposal):void
    {
        if($proposal['status']!==self::PENDING)return;
        [$contract]=$this->source((int)$proposal['idcontrato_substituido']);
        $this->validateProposal($contract,$proposal);
    }

    public function discard(int $id,array $data,string $key):array
    {
        $this->authorize();
        $reason=Input::text($data['motivo']??null,2000);
        $version=Input::id($data['versao']??null);
        return ContractTextLock::run($this->db,fn()=>$this->db->atomic(fn()=>$this->ops->run($key,'encerrar_replanejamento',
            ['idcontrato'=>$id]+$data,function()use($id,$reason,$version,$key){
                $proposal=$this->owned($id,true);
                if($proposal['status']!==self::PENDING||(int)$proposal['versao']!==$version)
                    throw new RuleViolation('A proposta foi alterada. Reabra o contrato.');
                $this->assertNoOpenSignature($id);
                $this->db->update('contratos',$id,['status'=>'cancelado','replanejamento_erro'=>null]);
                $this->db->audit('contratos',$id,'encerrar_replanejamento',null,['motivo'=>$reason],$key);
                return ['encerrado'=>true];
            }
        )));
    }

    private function validateProposal(array $contract,array $proposal,bool $lock=false):array
    {
        $snapshot=$this->inspect($contract,$lock,(int)$proposal['idcontrato']);
        if(!hash_equals($proposal['replanejamento_hash']??'',$snapshot['hash'])||
            (int)$proposal['codpessoa_rf_atual']!==(int)$contract['codpessoa_rf_atual'])
            throw new RuleViolation('O contrato anterior mudou. Encerre esta proposta e prepare uma nova.');
        EnrollmentDueDate::validate($proposal['primeiro_vencimento']);
        return $snapshot;
    }

    private function activateInside(array $contract,array $proposal,array $snapshot,string $key):void
    {
        $old=(int)$contract['idcontrato'];$new=(int)$proposal['idcontrato'];
        foreach($snapshot['titles'] as $title){
            FinanceService::cancelBalance($this->db,$title,'Parcelamento substituído por '.$proposal['numero'],'cancelar_replanejamento',$key);
        }
        EducbankOutbox::without(function()use($old,$new){
            $this->db->update('contratos',$old,['status'=>'cancelado','assinatura_auto_apos'=>null,'assinatura_auto_erro'=>null]);
            $this->db->update('contratos',$new,['status'=>'ativo','replanejamento_erro'=>null]);
        });
        $this->db->audit('contratos',$old,'substituir_parcelamento',$contract,
            ['idcontrato_novo'=>$new,'motivo'=>$proposal['replanejamento_motivo']],$key);
        $this->db->audit('contratos',$new,'ativar_replanejamento',null,['idcontrato_substituido'=>$old],$key);
        $academic=new AcademicService($this->db,$this->ops);
        if($contract['parcelas_geradas']||ContractText::signed($proposal))
            $academic->generateInside($new,$key);
        if(!ContractText::signed($proposal))(new AutomaticSignatures($this->db))->enqueue($new);
        if(get_option('ederp_schema_version')===\EducacionalERP\Infrastructure\Database\Installer::VERSION)
            (new EducbankOutbox($this->db))->enrollment((int)$proposal['idmatricula'],true);
    }

    public static function allowed():bool
    {
        return Access::canManageContracts()&&(Access::isAdmin()||current_user_can('erp_ajustar_lancamentos'));
    }

    private function authorize():void
    {
        if(!self::allowed())throw new RuleViolation('Seu perfil não pode replanejar lançamentos.');
    }

    private function owned(int $id,bool $lock=false):array
    {
        $c=$this->db->get('contratos',$id,$lock);
        if((int)$c['codcoligada']!==Coligadas::current()||$c['excluido_em'])throw new RuleViolation('Contrato indisponível nesta coligada.');
        return $c;
    }

    private function source(int $id,bool $lock=false):array
    {
        $c=$this->owned($id);
        $m=$this->db->get('matriculas',(int)$c['idmatricula']);
        if($lock){
            $this->db->get('alunos',(int)$m['idaluno'],true);
            $m=$this->db->get('matriculas',(int)$m['idmatricula'],true);
            $c=$this->owned($id,true);
        }
        if($c['status']!=='ativo'||$m['excluido_em']||!EnrollmentStatus::open($m['status']))
            throw new RuleViolation('Selecione um contrato e uma matrícula ativos.');
        return [$c,$m];
    }

    private function assertNoOpenSignature(int $id):void
    {
        $attempts=$this->db->table('assinatura_envios');
        if($this->db->row("SELECT idenvio FROM $attempts WHERE idcontrato=%d AND situacao IN ('preparado','draft','sent','viewed') LIMIT 1",[$id]))
            throw new RuleViolation('Cancele ou conclua o envio que aguarda assinatura antes de continuar.');
    }

    private function inspect(array $c,bool $lock=false,int $ownProposal=0):array
    {
        $id=(int)$c['idcontrato'];$suffix=$lock?' FOR UPDATE':'';
        if(!empty($c['idcontrato_substituido'])&&self::previousInvoicesOpen($this->db,(int)$c['idcontrato_substituido']))
            throw new RuleViolation('Aguarde a confirmação das faturas canceladas do replanejamento anterior no Educbank.');
        $table=$this->db->table('contratos');$parts=$this->db->table('parcelas');$titles=$this->db->table('lancamentos');
        if($this->db->row("SELECT idcontrato FROM $table WHERE idcontrato_substituido=%d AND status=%s AND excluido_em IS NULL AND idcontrato<>%d LIMIT 1".$suffix,[$id,self::PENDING,$ownProposal]))
            throw new RuleViolation('Já existe uma proposta para este contrato. Consulte o replanejamento na listagem.');
        $this->assertNoOpenSignature($id);
        $rows=$this->db->rows("SELECT l.*,p.idparcela AS parcela,p.numero FROM $parts p LEFT JOIN $titles l ON l.idparcela=p.idparcela
            WHERE p.idcontrato=%d ORDER BY p.numero".$suffix,[$id]);
        if(count($rows)!==($c['parcelas_geradas']?(int)$c['quantidade_parcelas']:0))
            throw new RuleViolation('As parcelas do contrato precisam de conferência antes do replanejamento.');
        if($rows){
            foreach($rows as $row){
                if(!$row['idlancamento']||$row['excluido_em']||$row['status']!=='aberto'||Money::cents($row['valor_baixa'])!==0
                    ||Money::cents($row['saldo_aberto'])<=0||$row['saldo_aberto']!==$row['valor_liquido']
                    ||Money::cents($row['juros_aplicados'])+Money::cents($row['multa_aplicada'])+Money::cents($row['desconto_condicional_aplicado'])!==0)
                    throw new RuleViolation('O replanejamento integral exige parcelas em aberto, sem baixas, cancelamentos ou encargos aplicados.');
            }
            $ids=array_map('intval',array_column($rows,'idlancamento'));
            $slots=implode(',',array_fill(0,count($ids),'%d'));
            $payments=$this->db->table('baixas');$jobs=$this->db->table('educbank_fila');
            if($this->db->row("SELECT idbaixa FROM $payments WHERE idlancamento IN ($slots) LIMIT 1".$suffix,$ids)
                ||$this->db->row("SELECT idintegracao FROM $jobs WHERE idlancamento IN ($slots) AND status_remoto='Paid' LIMIT 1".$suffix,$ids))
                throw new RuleViolation('Há histórico de pagamento. Confira as baixas antes de replanejar.');
        }
        $installments=$rows?: (new Scholarships($this->db))->plannedInstallments($c,$lock);
        $sums=['valor_original'=>0,'desconto_incondicional'=>0,'valor_liquido'=>0];
        foreach($installments as $part)foreach($sums as $field=>$_)$sums[$field]+=Money::cents($part[$field]);
        if($sums['valor_liquido']<=0)throw new RuleViolation('O contrato precisa ter valor em aberto para replanejar.');
        return $sums+['titles'=>$rows,'hash'=>hash('sha256',wp_json_encode([$c['versao'],$installments]))];
    }

    public static function previousInvoicesOpen(Store $db,int $old,?array $job=null):bool
    {
        $queue=$db->table('educbank_fila');$titles=$db->table('lancamentos');$parts=$db->table('parcelas');
        $scope=$job?' AND q.codcoligada=%d AND q.ambiente=%s AND q.tenant=%s':'';
        $args=$job?[$old,$job['codcoligada'],$job['ambiente'],$job['tenant']]:[$old];
        return (bool)$db->row("SELECT q.idintegracao FROM $queue q JOIN $titles l ON l.idlancamento=q.idlancamento
            JOIN $parts p ON p.idparcela=l.idparcela WHERE p.idcontrato=%d AND q.tipo='fatura'
            AND (q.idremoto IS NOT NULL OR q.identidade_hash IS NOT NULL)
            AND (q.status_remoto IS NULL OR q.status_remoto<>'Canceled')$scope LIMIT 1",$args);
    }

    private function quote(array $contract,array $enrollment,array $snapshot,array $data):array
    {
        $count=Input::id($data['quantidade_parcelas']??null);
        $first=EnrollmentDueDate::validate($data['primeiro_vencimento']??null);
        $plan=null;
        if(!empty($data['idplano'])){
            $plan=$this->db->get('planos_pagamento',Input::id($data['idplano']),true);
            if(!(int)$plan['ativo']||(int)$plan['codcoligada']!==Coligadas::current()||(int)$plan['codperiodo']!==(int)$enrollment['codperiodo'])
                throw new RuleViolation('Selecione um plano ativo do mesmo período letivo e da mesma coligada.');
        }
        $gross=$plan?Money::positive($plan['valor_anuidade']):$snapshot['valor_original'];
        $discount=$snapshot['desconto_incondicional'];
        $punctuality=ContractDiscounts::punctuality($contract);
        $faces=Money::split($gross,$count);
        $base=$gross-$count*$punctuality;
        if($punctuality<0||$discount<0||$base<=$discount)throw new RuleViolation('O novo valor deve comportar os descontos e a pontualidade.');
        $discounts=array_pad($discount?Money::split($discount,min($count,$discount)):[],$count,0);
        $rows=[];
        foreach(EnrollmentDueDate::schedule($first,$count) as $i=>$due){
            $net=$faces[$i]-$discounts[$i];
            if($net<=$punctuality)throw new RuleViolation('O valor a pagar em dia deve ser positivo em todas as parcelas.');
            $rows[]=['numero'=>$i+1,'vencimento'=>$due,'valor'=>Money::format($net),'em_dia'=>Money::format($net-$punctuality)];
        }
        $fields=['idplano'=>$plan['idplano']??$contract['idplano'],'plano_nome_snapshot'=>$plan['nome']??$contract['plano_nome_snapshot'],
            'plano_versao_snapshot'=>$plan['versao']??$contract['plano_versao_snapshot'],'quantidade_parcelas'=>$count,
            'primeiro_vencimento'=>$first,'competencia_inicial'=>substr($first,0,7).'-01','valor_original_total'=>Money::format($gross),
            'mensalidade_base_total'=>Money::format($base),'pontualidade_snapshot'=>Money::format($punctuality),
            'desconto_base_total'=>Money::format($discount),'desconto_incondicional_total'=>Money::format($discount),
            'valor_liquido_total'=>Money::format($gross-$discount)];
        return ['fields'=>$fields,'public'=>['previa'=>hash('sha256',wp_json_encode([$snapshot['hash'],$fields,$rows])),
            'assinado'=>ContractText::signed($contract),'parcelas'=>$rows,'valor_anterior'=>Money::format($snapshot['valor_liquido']),
            'valor_novo'=>$fields['valor_liquido_total'],'descontos'=>$fields['desconto_incondicional_total'],
            'plano'=>$fields['plano_nome_snapshot']]];
    }

    private function document(array $original,array $quote,string $number,string $student,string $ra,string $guardian):string
    {
        $escape=[ContractMarkup::class,'escape'];
        $lines='';
        $br=static fn(string $value):string=>'R$ '.str_replace('.',',',$value);
        foreach($quote['parcelas'] as $row){
            $day=implode('/',array_reverse(explode('-',$row['vencimento'])));
            $lines.='<tr><td>'.$row['numero'].'</td><td>'.$day.'</td><td>'.$br($row['valor']).'</td><td>'.$br($row['em_dia']).'</td></tr>';
        }
        $text='<h1>Replanejamento do contrato '.$escape($number).'</h1><p>Contrato de origem '.$escape($original['numero']).
            ' · Aluno '.$escape($student).' · RA '.$escape($ra).' · Responsável financeiro '.$escape($guardian).'</p>'.
            '<p>Este parcelamento substitui o calendário e as condições de pagamento do contrato de origem. As demais cláusulas permanecem em vigor.</p>'.
            ($quote['plano']?'<p>Plano de pagamento '.$escape($quote['plano']).'</p>':'').
            '<p>Descontos incondicionais incorporados: '.$br($quote['descontos']).'. Total das parcelas sem pontualidade: '.$br($quote['valor_novo']).'.</p>'.
            '<table><thead><tr><th>Parcela</th><th>Vencimento</th><th>Valor</th><th>Valor em dia</th></tr></thead><tbody>'.$lines.'</tbody></table>';
        if(!ContractText::signed($original)){
            $originalText=$original['formato_texto']==='html'?ContractMarkup::html($original['termo_snapshot']):
                '<p>'.nl2br($escape($original['termo_snapshot'])).'</p>';
            $text.='<h2>Demais cláusulas do contrato de origem</h2>'.$originalText;
        }
        return ContractMarkup::prepare($text,'html')['texto'];
    }
}
