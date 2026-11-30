<?php
declare(strict_types=1);
namespace EducacionalERP\Infrastructure\Microsoft365;

use EducacionalERP\Domain\RuleViolation;

final class Client
{
    private string $token='';
    private const USER_FIELDS='id,userPrincipalName,employeeId,userType,mail,assignedLicenses,assignedPlans';

    public function __construct(private array $settings){}

    private function authenticate():string
    {
        if(!Settings::ready())throw new RuleViolation('Credencial Microsoft 365 indisponível neste site.');
        if($this->token!=='')return $this->token;
        $tenant=Settings::uuid($this->settings['tenant']);
        $r=wp_remote_post('https://login.microsoftonline.com/'.$tenant.'/oauth2/v2.0/token',[
            'timeout'=>12,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>65536,
            'body'=>['grant_type'=>'client_credentials','client_id'=>Settings::uuid($this->settings['client']),
                'client_secret'=>EDERP_M365_CLIENT_SECRET,'scope'=>'https://graph.microsoft.com/.default']]);
        if(is_wp_error($r))throw new RuleViolation('A Microsoft não confirmou a autenticação. Tente novamente.',503);
        $http=(int)wp_remote_retrieve_response_code($r);$result=json_decode(wp_remote_retrieve_body($r),true);
        if($http!==200||!is_string($result['access_token']??null)||$result['access_token']==='')throw new RuleViolation('Falha na autenticação Microsoft 365. Confira o aplicativo, o tenant e a validade da credencial.',($http===429||$http>=500)?503:0);
        return $this->token=$result['access_token'];
    }

    private function request(string $method,string $path,string $action,?array $body=null,bool $allowMissing=false):?array
    {
        $args=['method'=>$method,'timeout'=>12,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>1048576,
            'headers'=>['Authorization'=>'Bearer '.$this->authenticate(),'Accept'=>'application/json']];
        if($body!==null){$args['headers']['Content-Type']='application/json';$args['body']=wp_json_encode($body);}
        $r=wp_remote_request('https://graph.microsoft.com/v1.0'.$path,$args);
        if(is_wp_error($r))throw new RuleViolation('Sem confirmação da Microsoft ao '.$action.'.',503);
        $http=(int)wp_remote_retrieve_response_code($r);
        if($allowMissing&&$http===404)return null;
        if($http===204)return [];
        $result=json_decode(wp_remote_retrieve_body($r),true);
        if($http>=200&&$http<300&&is_array($result))return $result;
        $message=match($http){401,403=>'Confira as permissões e o consentimento do aplicativo.',429=>'A Microsoft limitou o envio. A fila tentará novamente.',default=>'Confira o cadastro e as licenças no Microsoft 365.'};
        throw new RuleViolation('Microsoft Graph ao '.$action.' (HTTP '.$http.'). '.$message,$http);
    }

    public function license():array
    {
        $response=$this->request('GET','/subscribedSkus','consultar licenças');
        foreach($response['value']??[] as $plan){
            if(($plan['skuPartNumber']??'')!==$this->settings['sku']||($plan['capabilityStatus']??'')!=='Enabled')continue;
            $exchange=[];
            foreach($plan['servicePlans']??[] as $service){
                if(str_starts_with($service['servicePlanName']??'','EXCHANGE_S_')&&($service['provisioningStatus']??'')==='Success')$exchange[]=Settings::uuid($service['servicePlanId']);
            }
            if($exchange)return ['id'=>Settings::uuid($plan['skuId']),'exchange'=>$exchange,
                'disponiveis'=>max(0,(int)($plan['prepaidUnits']['enabled']??0)-(int)($plan['consumedUnits']??0))];
        }
        throw new RuleViolation('A licença configurada não está ativa com Exchange Online no tenant.');
    }

    public function user(string $identifier):?array
    {
        return $this->request('GET','/users/'.rawurlencode($identifier).'?%24select='.self::USER_FIELDS,'consultar a conta',null,true);
    }

    public function create(string $name,string $upn,string $marker):array
    {
        return $this->request('POST','/users','criar a conta',[
            'accountEnabled'=>true,'displayName'=>$name,'mailNickname'=>strstr($upn,'@',true),'userPrincipalName'=>$upn,
            'employeeId'=>$marker,'usageLocation'=>'BR','passwordProfile'=>[
                'forceChangePasswordNextSignIn'=>true,'password'=>'Aa9!'.bin2hex(random_bytes(22))]]);
    }

    public function assign(string $id,string $sku):void
    {
        $this->request('POST','/users/'.Settings::uuid($id).'/assignLicense','atribuir a licença',['addLicenses'=>[['skuId'=>Settings::uuid($sku)]],'removeLicenses'=>[]]);
    }

    public function delete(string $id):void
    {
        $this->request('DELETE','/users/'.Settings::uuid($id),'excluir a conta',null,true);
    }

    public function restore(string $id):bool
    {
        return $this->request('POST','/directory/deletedItems/'.Settings::uuid($id).'/restore','restaurar a conta',null,true)!==null;
    }
}
