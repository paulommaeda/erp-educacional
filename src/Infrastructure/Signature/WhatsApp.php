<?php
declare(strict_types=1);
namespace EducacionalERP\Infrastructure\Signature;

use EducacionalERP\Application\{Coligadas,ContractSignatures};
use EducacionalERP\Domain\{RuleViolation,Store};
use EducacionalERP\Infrastructure\Educbank\Settings as EncryptedSettings;

/** Contract invitations use the existing signature revision as their persistent queue. */
final class WhatsApp
{
    public function __construct(private Store $db) {}

    public function process():void
    {
        $companies=$this->db->rows('SELECT codcoligada FROM '.$this->db->table('coligadas').' WHERE ativo=1');
        $enabled=[];
        foreach($companies as $company){
            $id=(int)$company['codcoligada'];
            if(Coligadas::within($id,fn()=>Settings::whatsAppEnabled(Settings::read())))$enabled[]=$id;
        }
        if(!$enabled)return;
        $table=$this->db->table('assinatura_envios');
        $scope='codcoligada IN ('.implode(',',array_fill(0,count($enabled),'%d')).')';
        $this->db->query("UPDATE $table SET whatsapp_situacao='incerto',whatsapp_tentar_em=NULL
            WHERE $scope AND whatsapp_situacao='enviando' AND whatsapp_tentar_em<=UTC_TIMESTAMP()",$enabled);
        $rows=$this->db->rows("SELECT idenvio,codcoligada FROM $table WHERE $scope
            AND whatsapp_situacao IN ('pendente','preparando') AND whatsapp_tentar_em<=UTC_TIMESTAMP()
            ORDER BY whatsapp_tentar_em,idenvio LIMIT 10",$enabled);
        $stop=time()+25;
        foreach($rows as $row){
            if(time()>=$stop)break;
            Coligadas::within((int)$row['codcoligada'],fn()=>$this->deliver((int)$row['idenvio']));
        }
        if($rows&&$this->db->row("SELECT idenvio FROM $table WHERE $scope
            AND whatsapp_situacao IN ('pendente','preparando') AND whatsapp_tentar_em<=UTC_TIMESTAMP() LIMIT 1",$enabled))
            Notifications::wakeWhatsApp();
    }

    private function deliver(int $id):void
    {
        $settings=Settings::read();
        if(!Settings::whatsAppEnabled($settings))return;
        $table=$this->db->table('assinatura_envios');
        $lease=gmdate('Y-m-d H:i:s',time()+180);
        if(!$this->db->query("UPDATE $table SET whatsapp_situacao='preparando',whatsapp_tentar_em=%s,whatsapp_tentativas=whatsapp_tentativas+1
            WHERE idenvio=%d AND codcoligada=%d AND whatsapp_situacao IN ('pendente','preparando') AND whatsapp_tentar_em<=UTC_TIMESTAMP()",
            [$lease,$id,Coligadas::current()]))return;
        $sending=false;$retry=false;$state='falha';$attempts=1;
        try{
            $row=$this->db->get('assinatura_envios',$id);
            $attempts=(int)$row['whatsapp_tentativas'];
            $context=$this->context($row);
            if($context===null){$state='cancelado';return;}
            $settings=Settings::read();
            if(!Settings::whatsAppEnabled($settings)){$state='pendente';return;}
            try{$token=EncryptedSettings::reveal($settings['whatsapp_token']);}catch(RuleViolation){return;}
            [$number,$url,$school]=$context;
            $message="Olá! $school disponibilizou um contrato para sua assinatura. Abra o link individual e confirme seus dados no portal de assinatura:\n$url";
            $body=wp_json_encode(['body'=>$message,'number'=>$number,'externalKey'=>hash('sha256',$row['referencia'].':whatsapp'),'isClosed'=>false]);
            $sending=(bool)$this->db->query("UPDATE $table SET whatsapp_situacao='enviando'
                WHERE idenvio=%d AND whatsapp_situacao='preparando' AND whatsapp_tentar_em=%s",[$id,$lease]);
            if(!$sending)return;
            $response=wp_safe_remote_post($settings['whatsapp_url'].'/',['timeout'=>8,'redirection'=>0,'limit_response_size'=>8192,
                'headers'=>['Authorization'=>'Bearer '.$token,'Content-Type'=>'application/json','Accept'=>'application/json'],'body'=>$body]);
            if(is_wp_error($response)){$state='incerto';return;}
            $code=(int)wp_remote_retrieve_response_code($response);
            if($code>=200&&$code<300){$state='enviado';return;}
            $retry=in_array($code,[424,429],true)||($code===400&&str_contains(wp_remote_retrieve_body($response),'ERR_CHANNEL_DISCONNECTED'));
            if($code===0||$code>=500)$state='incerto';
        }catch(RuleViolation $error){
            $retry=!$sending&&$error->getCode()!==409;
            if($error->getCode()===409)$state='cancelado';
            if($sending)$state='incerto';
        }catch(\Throwable){
            $retry=!$sending;
            if($sending)$state='incerto';
        }finally{
            if($retry&&$attempts<5)$state='pendente';
            $expected=$sending?'enviando':'preparando';
            if($state==='pendente'){
                $next=gmdate('Y-m-d H:i:s',time()+60*2**min(5,$attempts));
                $this->db->query("UPDATE $table SET whatsapp_situacao='pendente',whatsapp_tentar_em=%s
                    WHERE idenvio=%d AND whatsapp_situacao=%s AND whatsapp_tentar_em=%s",[$next,$id,$expected,$lease]);
            }else{
                $this->db->query("UPDATE $table SET whatsapp_situacao=%s,whatsapp_tentar_em=NULL
                    WHERE idenvio=%d AND whatsapp_situacao=%s AND whatsapp_tentar_em=%s",[$state,$id,$expected,$lease]);
            }
        }
    }

    private function context(array $row):?array
    {
        if(!in_array($row['situacao'],['sent','viewed'],true)||!$row['uuid'])return null;
        $contract=$this->db->get('contratos',(int)$row['idcontrato']);
        if($contract['status']!=='ativo'||$contract['assinado_em']||$contract['excluido_em']||!ContractSignatures::matchesRevision($contract,$row))return null;
        $person=$this->db->get('pessoas',(int)$contract['codpessoa_rf_atual']);
        if(!(int)$person['ativo'])return null;
        $number=self::number((string)$person['telefone']);
        if($number===null)throw new RuleViolation('Confira o telefone do responsável financeiro.');
        $invitation=Client::request($row['api_base'],'/contracts/'.$row['uuid'].'/invitation','GET',null,false,8);
        if(($invitation['uuid']??null)!==$row['uuid']||($invitation['external_ref']??null)!==$row['referencia']
            ||($invitation['issued_sha256']??null)!==$row['original_hash']
            ||strcasecmp((string)($invitation['guardian_email']??''),(string)$person['email'])!==0)
            throw new RuleViolation('Convite incompatível com o responsável atual.',409);
        $url=$invitation['url']??null;
        if(!is_string($url)||!self::validUrl($url,$row['api_base'],$row['uuid']))
            throw new RuleViolation('Link de assinatura inválido.',409);
        $school=$this->db->get('coligadas',Coligadas::current())['nome'];
        return [$number,$url,$school];
    }

    private static function validUrl(string $url,string $base,string $uuid):bool
    {
        if(!filter_var($url,FILTER_VALIDATE_URL)||strlen($url)>1024)return false;
        $link=wp_parse_url($url);$site=wp_parse_url($base);
        if(($link['scheme']??'')!=='https'||isset($link['user'])||isset($link['pass'])
            ||strcasecmp($link['host']??'',$site['host']??'')!==0||($link['port']??443)!==($site['port']??443)
            ||!preg_match('/^[a-f0-9]{64}$/D',$link['fragment']??''))return false;
        parse_str($link['query']??'',$query);
        return ($query['edu_sign']??null)===$uuid;
    }

    private static function number(string $phone):?string
    {
        $phone=trim($phone);
        if(!preg_match('/^\+?[0-9().\s-]+$/D',$phone))return null;
        $number=preg_replace('/\D/','',$phone);
        if($phone[0]!=='+'&&in_array(strlen($number),[10,11],true))$number='55'.$number;
        return preg_match('/^[1-9][0-9]{9,14}$/D',$number)?$number:null;
    }
}
