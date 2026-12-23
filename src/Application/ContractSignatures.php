<?php
declare(strict_types=1);
namespace EducacionalERP\Application;

use EducacionalERP\Domain\{ContractText,Cpf,Input,RuleViolation,Store};
use EducacionalERP\Infrastructure\Educbank\Settings as EncryptedSettings;
use EducacionalERP\Infrastructure\Signature\{Client,Invitation,Settings,WhatsApp};
use EducacionalERP\Infrastructure\WordPress\Access;

final class ContractSignatures
{
    public const PLACEHOLDER='Contrato registrado pela secretaria.';
    private const OPEN=['preparado','draft','sent','viewed'];
    private const INVITED=['sent','viewed'];
    private const TERMINAL=['signed','expired','cancelled'];
    private const PUBLIC_FIELDS='idenvio,revisao,referencia,uuid,situacao,original_hash,final_hash,assinado_em,vinculado,criado_em,whatsapp_situacao';

    public function __construct(private Store $db) {}

    private function contract(int $id,bool $lock=false):array
    {
        $c=$this->db->get('contratos',$id,$lock);
        if((int)$c['codcoligada']!==Coligadas::current()||!empty($c['excluido_em']))throw new RuleViolation('Contrato indisponível nesta coligada.');
        return $c;
    }

    private static function fingerprint(array $c):string
    {
        $fields=['numero','termo_snapshot','formato_texto','versao_termo','idmodelo','modelo_nome_snapshot','modelo_versao_snapshot','codpessoa_rf_atual'];
        return hash('sha256',wp_json_encode(array_map(static fn($key)=>(string)($c[$key]??''),$fields)));
    }

    public static function matchesRevision(array $contract,array $attempt):bool
    {
        return hash_equals($attempt['revisao_hash'],self::fingerprint($contract));
    }

    public function hasCurrentInvitation(array $contract):bool
    {
        $attempt=$this->db->row('SELECT uuid,situacao,revisao_hash FROM '.$this->db->table('assinatura_envios').
            ' WHERE idcontrato=%d AND codcoligada=%d AND idaditivo IS NULL ORDER BY revisao DESC LIMIT 1',
            [(int)$contract['idcontrato'],(int)$contract['codcoligada']]);
        return !empty($attempt['uuid'])&&in_array($attempt['situacao'],self::INVITED,true)&&self::matchesRevision($contract,$attempt);
    }

    public function listing(int $id,?int $addendum=null):array
    {
        Access::requireManageContracts();
        $c=$this->contract($id);
        $s=Settings::read();
        if($addendum!==null)(new ContractAddenda($this->db))->get($id,$addendum);
        $criteria=$addendum===null?'idaditivo IS NULL':'idaditivo=%d';
        $args=$addendum===null?[$id,Coligadas::current()]:[$id,Coligadas::current(),$addendum];
        $rows=$this->db->rows('SELECT '.self::PUBLIC_FIELDS.' FROM '.$this->db->table('assinatura_envios').' WHERE idcontrato=%d AND codcoligada=%d AND '.$criteria.' ORDER BY revisao DESC',$args);
        $automatic=$addendum===null&&$s['enviar_apos_documentos']&&$c['status']==='ativo'&&!ContractText::signed($c)
            &&in_array($rows[0]['situacao']??null,[null,'preparado','rejeitado'],true);
        return ['configurado'=>$s['base']!==''&&$s['senha']!=='','items'=>$rows,
            'whatsapp_disponivel'=>Settings::whatsAppEnabled($s),
            'automatico_pendente'=>$automatic&&!empty($c['assinatura_auto_apos']),'automatico_erro'=>$automatic?$c['assinatura_auto_erro']:null];
    }

    private function attempt(int $id,int $attempt,?int $addendum=null):array
    {
        Access::requireManageContracts();
        $this->contract($id);
        $row=$this->db->get('assinatura_envios',$attempt);
        if((int)$row['idcontrato']!==$id||(int)$row['codcoligada']!==Coligadas::current()||(int)$row['idaditivo']!==(int)$addendum)throw new RuleViolation('Envio indisponível neste contrato.');
        return $row;
    }

    public function remind(int $id,int $attempt,array $data,string $key):array
    {
        Access::requireManageContracts();
        $channel=$data['canal']??null;
        if(!in_array($channel,['email','whatsapp'],true))throw new RuleViolation('Selecione e-mail ou WhatsApp.');
        $uncertain=['situacao'=>'incerto','mensagem'=>'O envio do lembrete ainda não foi confirmado. Confira o canal antes de solicitar outro.'];
        $prepare=false;
        // Commit a claim before contacting a provider. A retry with the same key must not send twice.
        $claimed=$this->db->atomic(function()use($key,$id,$attempt,$channel,$uncertain,&$prepare){
            return (new Operations($this->db))->run($key,'lembrete_assinatura',
                ['idcontrato'=>$id,'idenvio'=>$attempt,'canal'=>$channel],function()use($id,$attempt,$uncertain,&$prepare){
                    $this->reminderTarget($id,$attempt,true);
                    $prepare=true;
                    return $uncertain;
                });
        });
        if(!$prepare)return $claimed;

        $result=$uncertain;$sending=false;
        try{
            $result=$this->deliverReminder($id,$attempt,$channel,$key,$sending,$uncertain);
        }catch(RuleViolation $error){
            if(!$sending)$result=['situacao'=>'falha','mensagem'=>$error->getMessage()];
        }catch(\Throwable){
            if(!$sending)$result=['situacao'=>'falha','mensagem'=>'Não foi possível preparar o lembrete. Tente novamente.'];
        }
        $this->db->atomic(function()use($id,$attempt,$channel,$result,$key){
            $this->db->query('UPDATE '.$this->db->table('operacoes').' SET resposta_json=%s WHERE chave=%s AND codcoligada=%d',
                [wp_json_encode($result),$key,Coligadas::current()]);
            $this->db->audit('assinatura_envios',$attempt,'lembrete_assinatura',null,
                ['idcontrato'=>$id,'canal'=>$channel,'situacao'=>$result['situacao']],$key);
        });
        return $result;
    }

    private function reminderTarget(int $id,int $attempt,bool $lock=false):array
    {
        $contract=$this->contract($id,$lock);
        $row=$this->db->get('assinatura_envios',$attempt,$lock);
        if((int)$row['idcontrato']!==$id||(int)$row['codcoligada']!==Coligadas::current()||$row['idaditivo']!==null)throw new RuleViolation('Envio indisponível neste contrato.');
        if(ContractText::signed($contract)||!in_array($contract['status'],['ativo',ContractRescheduling::PENDING],true)||!in_array($row['situacao'],['sent','viewed'],true)||!$row['uuid']
            ||!self::matchesRevision($contract,$row))throw new RuleViolation('O lembrete exige um convite vigente e pendente de assinatura.');
        $table=$this->db->table('assinatura_envios');
        $latest=$this->db->row("SELECT idenvio FROM $table WHERE idcontrato=%d AND codcoligada=%d AND idaditivo IS NULL ORDER BY revisao DESC LIMIT 1".($lock?' FOR UPDATE':''),[$id,Coligadas::current()]);
        if((int)($latest['idenvio']??0)!==$attempt)throw new RuleViolation('Abra a revisão atual do contrato para enviar o lembrete.');
        return [$contract,$row];
    }

    private function deliverReminder(int $id,int $attempt,string $channel,string $key,bool &$sending,array $uncertain):array
    {
        [$contract,$row]=$this->reminderTarget($id,$attempt);
        $person=$this->db->get('pessoas',(int)$contract['codpessoa_rf_atual']);
        $email=(string)$person['email'];
        if(!(int)$person['ativo']||!is_email($email))throw new RuleViolation('Confira o e-mail do responsável financeiro na ficha da pessoa.');
        $settings=Settings::read();
        if($channel==='whatsapp'){
            if(!Settings::whatsAppEnabled($settings))throw new RuleViolation('Ative a integração com WhatsApp nesta coligada.');
            $number=WhatsApp::number((string)$person['telefone']);
            if($number===null)throw new RuleViolation('Confira o telefone do responsável financeiro na ficha da pessoa.');
            $token=EncryptedSettings::reveal($settings['whatsapp_token']);
        }
        $url=Invitation::link($row,$email);
        $school=$this->db->get('coligadas',Coligadas::current())['nome'];
        $message="Olá! O contrato {$contract['numero']} de $school aguarda sua assinatura. Acesse seu convite para continuar:\n$url";
        $sending=true;
        if($channel==='email'){
            return wp_mail($email,'Lembrete de assinatura do contrato · '.$school,$message)
                ?['situacao'=>'enviado','mensagem'=>'Lembrete encaminhado por e-mail.']
                :['situacao'=>'falha','mensagem'=>'O serviço de e-mail do WordPress informou falha no envio.'];
        }
        $response=WhatsApp::post($settings['whatsapp_url'],$token,$number,$message,hash('sha256',$row['referencia'].':lembrete:'.$key));
        $code=(int)wp_remote_retrieve_response_code($response);
        if(is_wp_error($response)||$code===0||$code>=500)return $uncertain;
        if($code<200||$code>=300)return ['situacao'=>'falha','mensagem'=>'A NX Systems recusou o lembrete (HTTP '.$code.'). Confira o número ou a integração.'];
        return ['situacao'=>'enviado','mensagem'=>'Lembrete aceito pela NX Systems para envio por WhatsApp.'];
    }

    public function send(int $id,array $data,string $key,?int $addendum=null):array
    {
        Access::requireManageContracts();
        $version=Input::id($data['versao']??null);
        $scope=['contrato'=>$id,'versao'=>$version];
        if($addendum!==null)$scope['idaditivo']=$addendum;
        $prepared=ContractTextLock::run($this->db,fn()=>$this->db->atomic(fn()=>(new Operations($this->db))->run(
            $key,'preparar_assinatura',$scope,function()use($id,$version,$key,$addendum){
                $parent=$this->contract($id,true);
                $service=new ContractAddenda($this->db);
                $draft=$addendum===null?null:$service->get($id,$addendum,true);
                $document=$draft?ContractAddenda::document($parent,$draft):$parent;
                $eligible=$parent['status']==='ativo'||($draft===null&&$parent['status']===ContractRescheduling::PENDING);
                if(ContractText::signed($document)||!$eligible)
                    throw new RuleViolation('Selecione um documento ativo que ainda aguarda assinatura.');
                if((int)$document['versao']!==$version)throw new RuleViolation('O documento mudou. Reabra a ficha e confira o texto.');
                $latest=$this->latestAttempt($id,$addendum);
                if($latest&&in_array($latest['situacao'],self::OPEN,true)){
                    if(!self::matchesRevision($document,$latest))
                        throw new RuleViolation('Há uma revisão anterior em andamento. Consulte ou cancele o envio antes de emitir o texto atualizado.');
                    return ['idenvio'=>(int)$latest['idenvio']];
                }
                if($draft)$service->checkForSend($parent,$draft);
                else (new ContractRescheduling($this->db,new Operations($this->db)))->validateForSend($parent);
                return ['idenvio'=>$this->prepareInside($parent,$this->nextRevision($id),$key,false,$draft)];
            }
        )));
        $this->transmit($this->attempt($id,(int)$prepared['idenvio'],$addendum));
        return $this->listing($id,$addendum);
    }

    /** Server-side worker entry point, restricted to queued contracts with approved requirements. */
    public function sendWhenDocumentsApproved(int $id):void
    {
        $attempt=ContractTextLock::run($this->db,fn()=>$this->db->atomic(function()use($id){
            $initial=$this->db->get('contratos',$id);
            $enrollment=$this->db->get('matriculas',(int)$initial['idmatricula']);
            $studentId=(int)$enrollment['idaluno'];
            $this->db->get('alunos',$studentId,true);
            $c=$this->db->get('contratos',$id,true);
            if((int)$c['codcoligada']!==Coligadas::current()||empty($c['assinatura_auto_apos'])||!Settings::read()['enviar_apos_documentos']
                ||$c['status']!=='ativo'||!empty($c['excluido_em'])||ContractText::signed($c))return null;
            if((new AutomaticSignatures($this->db))->currentContract($studentId)!==$id)return null;
            $latest=$this->latestAttempt($id);
            if($latest&&($latest['situacao']!=='preparado'||!(int)$latest['automatico']))return null;
            $checklist=new DocumentChecklist($this->db);
            $student=$checklist->activeStudent($studentId);
            if(!$student||(int)$student['codcoligada']!==Coligadas::current()||!$checklist->requiredApproved($student))return null;
            $this->automaticRecipient($c,$studentId);
            if(trim((string)$c['termo_snapshot'])===''||$c['termo_snapshot']===self::PLACEHOLDER)
                throw new RuleViolation('Preencha o texto do contrato ou vincule um modelo para enviar a assinatura.');
            if($latest){
                if($latest['revisao_hash']!==self::fingerprint($c))
                    throw new RuleViolation('O contrato mudou desde a preparação. Confira ou cancele o protocolo de assinatura antes de enviar.');
                return (int)$latest['idenvio'];
            }
            return $this->prepareInside($c,$this->nextRevision($id),hash('sha256','assinatura-documentos:'.Coligadas::current().':'.$id),true);
        }));
        if($attempt!==null)$this->transmit($this->db->get('assinatura_envios',$attempt),true);
    }

    public function automaticRecipient(array $contract,int $student):void
    {
        $links=$this->db->table('aluno_responsaveis');$people=$this->db->table('pessoas');
        $rows=$this->db->rows("SELECT v.codpessoa_responsavel FROM $links v JOIN $people p ON p.codpessoa=v.codpessoa_responsavel
            WHERE v.codcoligada=%d AND v.idaluno=%d AND v.responsavel_financeiro=1 AND p.ativo=1
            AND v.inicio_vigencia<=UTC_TIMESTAMP() AND v.fim_vigencia IS NULL LIMIT 2",
            [Coligadas::current(),$student]);
        if(count($rows)!==1||(int)$rows[0]['codpessoa_responsavel']!==(int)$contract['codpessoa_rf_atual'])
            throw new RuleViolation('Confira se o responsável financeiro do contrato corresponde ao vínculo vigente do aluno.');
        $this->recipient((int)$contract['codpessoa_rf_atual']);
    }

    private function recipient(int $id):array
    {
        $person=$this->db->get('pessoas',$id);
        $cpf=preg_replace('/\D/','',(string)$person['cpf']);
        if(!Cpf::valid($cpf)||!is_email($person['email']??'')||empty($person['data_nascimento']))throw new RuleViolation('Confira CPF, data de nascimento e e-mail do responsável financeiro na ficha da pessoa.');
        return ['guardian_name'=>$person['nome'],'guardian_email'=>$person['email'],'guardian_cpf'=>$cpf,'guardian_birth_date'=>Input::date($person['data_nascimento'])];
    }

    private function latestAttempt(int $id,?int $addendum=null):?array
    {
        $where=$addendum===null?'idaditivo IS NULL':'idaditivo=%d';
        $args=$addendum===null?[$id]:[$id,$addendum];
        return $this->db->row('SELECT idenvio,revisao,situacao,revisao_hash,automatico FROM '.$this->db->table('assinatura_envios').'
            WHERE idcontrato=%d AND '.$where.' ORDER BY revisao DESC LIMIT 1 FOR UPDATE',$args);
    }

    private function nextRevision(int $id):int
    {
        $row=$this->db->row('SELECT MAX(revisao) AS revisao FROM '.$this->db->table('assinatura_envios').' WHERE idcontrato=%d',[$id]);
        return (int)($row['revisao']??0)+1;
    }

    private function prepareInside(array $c,int $revision,string $key,bool $automatic,?array $addendum=null):int
    {
        $id=(int)$c['idcontrato'];$company=(int)$c['codcoligada'];
        $settings=Settings::read();
        if(!$settings['base']||!$settings['senha'])throw new RuleViolation('Configure a assinatura eletrônica desta coligada.');
        $contracts=new Contracts($this->db,new Operations($this->db));
        $detail=$contracts->detailForSignature($id);
        if((string)$detail['versao']!==(string)$c['versao'])throw new RuleViolation('O contrato mudou durante a emissão. Reabra a ficha e confira o texto.');
        $document=$addendum?ContractAddenda::document($detail,$addendum):$detail;
        $recipient=$this->recipient((int)$document['codpessoa_rf_atual']);
        $pdf=(new ContractPrint($this->db,$contracts))->render($document);
        $bytes=base64_decode($pdf['conteudo'],true);
        if($bytes===false||strlen($bytes)>8*1024*1024)throw new RuleViolation('O PDF original deve ter até 8 MiB.');
        $hash=hash('sha256',$bytes);
        $ref='erp-'.substr(hash('sha256',home_url('/')),0,16).'/coligada-'.$company.'/contrato-'.$id;
        if($addendum)$ref.='/aditivo-'.$addendum['idaditivo'];
        $ref.='/rev-'.$revision;
        $title=($addendum?'Termo aditivo ':'Contrato ').$document['numero'];
        $payload=['external_ref'=>$ref,'student_ref'=>(string)$detail['ra'],'student_name'=>$detail['aluno'],...$recipient,'mode'=>'send',
            'document'=>['title'=>$title,'institution'=>$this->db->get('coligadas',$company)['nome'],'pdf_base64'=>$pdf['conteudo'],'sha256'=>$hash]];
        $attempt=$this->db->insert('assinatura_envios',['idcontrato'=>$id,'idaditivo'=>$addendum['idaditivo']??null,
            'revisao'=>$revision,'api_base'=>$settings['base'],'referencia'=>$ref,'original_hash'=>$hash,
            'revisao_hash'=>self::fingerprint($document),'responsavel_nome'=>$recipient['guardian_name'],'pedido_json'=>wp_json_encode($payload),
            'automatico'=>(int)$automatic,'consultar_apos'=>gmdate('Y-m-d H:i:s',time()+300)]);
        $this->db->audit('assinatura_envios',$attempt,$automatic?'preparar_pdf_automatico':'preparar_pdf',null,['idcontrato'=>$id,'idaditivo'=>$addendum['idaditivo']??null,'referencia'=>$ref,'sha256'=>$hash],$key);
        return $attempt;
    }

    private function transmit(array $row,bool $automatic=false):void
    {
        if($row['situacao']!=='preparado')return;
        try{$summary=$this->lookup($row);}
        catch(RuleViolation $e){
            if($e->getCode()!==404)throw $e;
            if($automatic){
                $c=$this->contract((int)$row['idcontrato']);
                if(ContractText::signed($c)||$c['status']!=='ativo'||!Settings::read()['enviar_apos_documentos'])return;
                $person=$this->db->get('pessoas',(int)$c['codpessoa_rf_atual']);
                $payload=json_decode($row['pedido_json'],true,512,JSON_THROW_ON_ERROR);
                if($row['revisao_hash']!==self::fingerprint($c)||!(int)$person['ativo']
                    ||$payload['guardian_email']!==$person['email']||$payload['guardian_cpf']!==preg_replace('/\D/','',(string)$person['cpf'])
                    ||$payload['guardian_birth_date']!==$person['data_nascimento']||$payload['guardian_name']!==$person['nome'])
                    throw new RuleViolation('O contrato ou os dados do responsável mudaram. Confira ou cancele o protocolo antes de enviar.');
            }
            if($row['idaditivo']===null){
                $parent=$this->contract((int)$row['idcontrato']);
                (new ContractRescheduling($this->db,new Operations($this->db)))->validateForSend($parent);
                if($parent['status']===ContractRescheduling::PENDING&&!self::matchesRevision($parent,$row))
                    throw new RuleViolation('A proposta mudou. Cancele o envio anterior.');
            }
            if($row['idaditivo']!==null){
                $parent=$this->contract((int)$row['idcontrato']);
                $service=new ContractAddenda($this->db);
                $draft=$service->get((int)$row['idcontrato'],(int)$row['idaditivo']);
                $service->checkForSend($parent,$draft);
                $recipient=$this->recipient((int)$draft['codpessoa_rf_atual']);
                $payload=json_decode($row['pedido_json'],true,512,JSON_THROW_ON_ERROR);
                if($parent['status']!=='ativo'||$draft['assinado_em']||!self::matchesRevision(ContractAddenda::document($parent,$draft),$row)
                    ||array_intersect_key($payload,$recipient)!==$recipient)
                    throw new RuleViolation('O aditivo ou o responsável mudou. Cancele o protocolo antes de enviar novamente.');
            }
            try{$summary=Client::request($row['api_base'],'/contracts','POST',$row['pedido_json']);}
            catch(RuleViolation $creation){
                if(in_array($creation->getCode(),[400,413,422],true))$this->reject($row);
                throw $creation;
            }
        }
        $this->apply($row,$summary);
    }

    private function reject(array $row):void
    {
        $this->db->atomic(function()use($row){
            $id=(int)$row['idenvio'];$now=$this->db->get('assinatura_envios',$id,true);
            if($now['situacao']==='preparado')$this->db->update('assinatura_envios',$id,['situacao'=>'rejeitado','pedido_json'=>null]);
        });
    }

    private function lookup(array $row):array
    {
        $path=$row['uuid']?'/contracts/'.$row['uuid']:'/contracts?external_ref='.rawurlencode($row['referencia']);
        return Client::request($row['api_base'],$path);
    }

    public function action(int $id,int $attempt,string $action,?int $addendum=null):array
    {
        $row=$this->attempt($id,$attempt,$addendum);
        try{$summary=$this->lookup($row);}
        catch(RuleViolation $failure){
            if($action!=='cancelar'||$row['situacao']!=='preparado'||$failure->getCode()!==404)throw $failure;
            // Reserve the same reference without inviting the family. A late send cannot reuse it.
            $draft=json_decode($row['pedido_json'],true,512,JSON_THROW_ON_ERROR);
            $draft['mode']='draft';
            try{$summary=Client::request($row['api_base'],'/contracts','POST',wp_json_encode($draft));}
            catch(RuleViolation $creation){
                if(in_array($creation->getCode(),[400,413,422],true)){$this->reject($row);return $this->listing($id,$addendum);}
                if($creation->getCode()!==409)throw $creation;
                $summary=$this->lookup($row);
            }
        }
        $this->apply($row,$summary);
        if($action==='cancelar'&&in_array($summary['status'],['draft','sent','viewed'],true)){
            $summary=Client::request($row['api_base'],'/contracts/'.$summary['uuid'].'/cancel','POST');
            $this->apply($row,$summary);
        }
        return $this->listing($id,$addendum);
    }

    private function apply(array $known,array $result,?string $event=null):void
    {
        $uuid=$result['uuid']??null;$status=$result['status']??null;
        if(!is_string($uuid)||!preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D',$uuid)
            ||($result['external_ref']??null)!==$known['referencia']||($result['issued_sha256']??null)!==$known['original_hash']
            ||($event===null&&($result['source']??null)!=='erp_pdf')||!in_array($status,['draft','sent','viewed',...self::TERMINAL],true)
            ||($result['is_signed']??null)!==($status==='signed'))throw new RuleViolation('A referência, o estado ou o PDF informado pelo serviço diverge deste envio.');
        $signed=$result['signed_at']??null;$final=$result['pdf_sha256']??null;
        if($status==='signed'){
            $date=is_string($signed)?\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$signed,new \DateTimeZone('UTC')):false;
            if(!$date||$date->format('Y-m-d H:i:s')!==$signed||!is_string($final)||!preg_match('/^[a-f0-9]{64}$/D',$final))throw new RuleViolation('Confirmação de assinatura sem data UTC ou hash final válido.');
        }elseif($signed!==null||$final!==null)throw new RuleViolation('A situação recebida não corresponde aos dados de assinatura.');
        ContractTextLock::run($this->db,fn()=>$this->db->atomic(function()use($known,$uuid,$status,$event,$signed,$final){
            $id=(int)$known['idenvio'];$cid=(int)$known['idcontrato'];$c=$this->db->get('contratos',$cid,true);$row=$this->db->get('assinatura_envios',$id,true);
            if((int)$row['codcoligada']!==Coligadas::current()||($row['uuid']!==null&&$row['uuid']!==$uuid)||($event!==null&&$row['uuid']===null))
                throw new RuleViolation('O protocolo ainda não foi conciliado com esta revisão.');
            if(in_array($row['situacao'],self::TERMINAL,true)){
                if(!in_array($status,self::TERMINAL,true))return;
                if($row['situacao']!==$status||$row['assinado_em']!==$signed||$row['final_hash']!==$final)throw new RuleViolation('A situação final diverge do histórico desta revisão.');
                if($event!==null&&$row['evento']===null)$this->db->update('assinatura_envios',$id,['evento'=>$event]);
                return;
            }
            $order=['preparado'=>0,'draft'=>1,'sent'=>2,'viewed'=>3];
            if(isset($order[$status])&&$order[$status]<($order[$row['situacao']]??0))return;
            $values=['uuid'=>$uuid,'situacao'=>$status,'assinado_em'=>$signed,'final_hash'=>$final,'pedido_json'=>null,'consultar_apos'=>gmdate('Y-m-d H:i:s',time()+3600)];
            if(in_array($status,self::INVITED,true)&&in_array($row['situacao'],['preparado','draft'],true)
                &&$row['whatsapp_situacao']===null&&Settings::whatsAppEnabled(Settings::read())){
                $values['whatsapp_situacao']='pendente';
                $values['whatsapp_tentar_em']=gmdate('Y-m-d H:i:s');
                $this->db->onCompletion(static function(bool $committed):void{
                    if($committed)\EducacionalERP\Infrastructure\Signature\Notifications::wakeWhatsApp();
                });
            }
            if($event!==null)$values['evento']=$event;
            $addendum=$row['idaditivo']!==null?(new ContractAddenda($this->db))->get($cid,(int)$row['idaditivo'],true):null;
            $document=$addendum?ContractAddenda::document($c,$addendum):$c;
            $eligible=$c['status']==='ativo'||(!$addendum&&$c['status']===ContractRescheduling::PENDING);
            if($status==='signed'&&!ContractText::signed($document)&&empty($c['excluido_em'])&&$eligible&&self::matchesRevision($document,$row)){
                $mark=['assinado_em'=>$signed,'assinado_por_nome'=>$row['responsavel_nome'],'assinatura_texto_hash'=>hash('sha256',$document['termo_snapshot'])];
                $table=$addendum?'contrato_aditivos':'contratos';$target=$addendum?(int)$addendum['idaditivo']:$cid;
                if(!$addendum)$mark+=['assinado_por_wp_user_id'=>null,'assinatura_numero_snapshot'=>$c['numero']];
                $this->db->update($table,$target,$mark);
                $values['vinculado']=1;
                $this->db->audit($table,$target,'assinatura_eletronica',null,['idenvio'=>$id,'original_hash'=>$known['original_hash'],'final_hash'=>$final],hash('sha256',$row['referencia'].':'.$status));
            }
            $this->db->update('assinatura_envios',$id,$values);
            if(!$addendum&&$c['status']==='ativo'&&!$c['excluido_em']&&!ContractText::signed($c)&&$status!=='signed'
                &&in_array($status,self::INVITED,true)!==in_array($row['situacao'],self::INVITED,true)){
                EducbankOutbox::changed($this->db,'contratos',$cid);
            }
            if($row['situacao']!==$status)$this->db->audit('assinatura_envios',$id,'situacao_assinatura',['situacao'=>$row['situacao']],['situacao'=>$status,'uuid'=>$uuid],hash('sha256',$row['referencia'].':'.$status));
        }));
        if($status==='signed'&&$known['idaditivo']===null){
            $contract=$this->db->get('contratos',(int)$known['idcontrato']);
            if($contract['status']===ContractRescheduling::PENDING&&ContractText::signed($contract))
                (new ContractRescheduling($this->db,new Operations($this->db)))->activateSigned((int)$known['idcontrato']);
        }
    }

    public function receive(array $known,array $message):void
    {
        $status=$message['status']??null;
        if(!in_array($status,self::TERMINAL,true)||($message['event']??null)!=='contract.'.$status
            ||!is_string($message['uuid']??null)||($message['event_id']??null)!==$message['uuid'].':'.$status)
            throw new RuleViolation('Evento de assinatura inválido.');
        $this->apply($known,$message,$message['event_id']);
    }

    public function pdf(int $id,int $attempt,?int $addendum=null):array
    {
        $row=$this->attempt($id,$attempt,$addendum);
        if($row['situacao']!=='signed'||!$row['final_hash'])throw new RuleViolation('O PDF assinado ainda não está disponível.');
        $result=Client::request($row['api_base'],'/contracts/'.$row['uuid'].'/document/signed','GET',null,true);
        if(!hash_equals($row['final_hash'],hash('sha256',$result['bytes'])))throw new RuleViolation('O PDF recebido diverge do hash final registrado.');
        return ['nome'=>($addendum?'aditivo-'.$addendum:'contrato-'.$id).'-rev-'.$row['revisao'].'-assinado.pdf','mime'=>'application/pdf','conteudo'=>base64_encode($result['bytes'])];
    }

    public function reconcile():void
    {
        $now=gmdate('Y-m-d H:i:s');$stop=time()+25;
        $rows=$this->db->rows('SELECT idenvio,codcoligada FROM '.$this->db->table('assinatura_envios')." WHERE situacao IN ('preparado','draft','sent','viewed') AND consultar_apos<=%s ORDER BY consultar_apos,idenvio LIMIT 12",[$now]);
        foreach($rows as $item){
            if(time()>=$stop)break;
            Coligadas::within((int)$item['codcoligada'],function()use($item,$now){
                $id=(int)$item['idenvio'];
                $lease=$this->db->query('UPDATE '.$this->db->table('assinatura_envios').' SET consultar_apos=%s WHERE idenvio=%d AND consultar_apos<=%s',[gmdate('Y-m-d H:i:s',time()+3600),$id,$now]);
                if(!$lease)return;
                $row=$this->db->get('assinatura_envios',$id);
                if(!in_array($row['situacao'],self::OPEN,true))return;
                try{$this->apply($row,$this->lookup($row));}catch(RuleViolation $ignored){/* A later query retries the same revision. */}
            });
        }
    }
}
