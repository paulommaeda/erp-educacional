<?php
declare(strict_types=1);
namespace EducacionalERP\Infrastructure\Signature;

use EducacionalERP\Application\Coligadas;
use EducacionalERP\Domain\RuleViolation;
use EducacionalERP\Infrastructure\Educbank\Settings as EncryptedSettings;
use EducacionalERP\Infrastructure\WordPress\Access;

final class Settings
{
    public static function read():array
    {
        return array_replace(['base'=>'','usuario'=>'','senha'=>'','segredo'=>'','enviar_apos_documentos'=>false,
            'whatsapp_url'=>'','whatsapp_token'=>'','whatsapp_ativo'=>false,'whatsapp_site'=>''],(array)get_option(Coligadas::option('ederp_assinatura'),[]));
    }

    public static function publicData():array
    {
        Access::requireAdmin();
        $s=self::read();
        return ['base'=>$s['base'],'usuario'=>$s['usuario'],'tem_senha'=>$s['senha']!=='','tem_segredo'=>$s['segredo']!=='',
            'enviar_apos_documentos'=>(bool)$s['enviar_apos_documentos'],
            'whatsapp_url'=>$s['whatsapp_url'],'whatsapp_token_configurado'=>$s['whatsapp_token']!=='',
            'whatsapp_ativo'=>self::whatsAppEnabled($s),
            'retorno'=>rest_url('erp-educacional/v1/assinatura-eletronica/retorno')];
    }

    public static function save(array $data):array
    {
        Access::requireAdmin();
        $s=self::read();
        $base=rtrim(trim((string)($data['base']??'')),'/');
        $url=wp_parse_url($base);
        if(!$url||($url['scheme']??'')!=='https'||empty($url['host'])||isset($url['user'])||isset($url['pass'])||isset($url['query'])||isset($url['fragment'])
            ||strlen($base)>512||!str_ends_with($url['path']??'','/wp-json/edu-sign/v1')||!filter_var($base,FILTER_VALIDATE_URL))
            throw new RuleViolation('Informe a URL HTTPS da API terminada em /wp-json/edu-sign/v1.');
        $user=trim((string)($data['usuario']??''));
        if($user===''||strlen($user)>128||preg_match('/[:\x00-\x1f]/',$user))throw new RuleViolation('Informe o login do usuário de integração.');
        $password=trim((string)($data['senha']??''));
        $secret=trim((string)($data['segredo']??''));
        if(strlen($password)>512||strlen($secret)>512||preg_match('/[\r\n]/',$password.$secret))throw new RuleViolation('Confira as credenciais.');
        if(($s['base']!==$base||$s['usuario']!==$user)&&$password==='')throw new RuleViolation('Informe a senha de aplicativo para o site e o usuário selecionados.');
        if($s['base']!==''&&$s['base']!==$base)$s['segredo']='';
        if($password!=='')$s['senha']=EncryptedSettings::encrypt($password);
        if($secret!==''){
            if(!preg_match('/^[!-~]{32,256}$/D',$secret))throw new RuleViolation('Use de 32 a 256 caracteres ASCII sem espaços no segredo de retorno.');
            $s['segredo']=EncryptedSettings::encrypt($secret);
        }
        $s['base']=$base;$s['usuario']=$user;
        if(array_key_exists('enviar_apos_documentos',$data))$s['enviar_apos_documentos']=$data['enviar_apos_documentos']===true;
        if($s['enviar_apos_documentos']&&$s['senha']==='')throw new RuleViolation('Configure a senha de aplicativo para ativar o envio automático.');
        if(array_key_exists('whatsapp_ativo',$data)){
            $nx=rtrim(trim((string)($data['whatsapp_url']??'')),'/');
            if($nx!==''&&!preg_match('~^https://appapi\.nxsystems\.com\.br/v2/api/external/[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$~iD',$nx))
                throw new RuleViolation('Informe a URL da API externa NX Systems com o ApiID.');
            $token=trim((string)($data['whatsapp_token']??''));
            if($token!==''&&!preg_match('/^[!-~]{1,1024}$/D',$token))throw new RuleViolation('Informe um token Bearer válido.');
            if(($nx!==$s['whatsapp_url']||($s['whatsapp_site']!==''&&$s['whatsapp_site']!==home_url('/')))&&$token==='')$s['whatsapp_token']='';
            if($token!=='')$s['whatsapp_token']=EncryptedSettings::encrypt($token);
            $s['whatsapp_url']=$nx;
            $s['whatsapp_ativo']=$data['whatsapp_ativo']===true;
            if($s['whatsapp_ativo']&&($nx===''||$s['whatsapp_token']===''||$s['senha']===''))
                throw new RuleViolation('Preencha a URL e o token da API do WhatsApp e confira a credencial da assinatura.');
            $s['whatsapp_site']=home_url('/');
        }
        update_option(Coligadas::option('ederp_assinatura'),$s,false);
        if(array_key_exists('whatsapp_ativo',$data)&&self::whatsAppEnabled($s))Notifications::wakeWhatsApp();
        return self::publicData();
    }

    public static function whatsAppEnabled(array $s):bool
    {
        return $s['whatsapp_ativo']&&$s['whatsapp_site']===home_url('/')&&$s['whatsapp_url']!==''&&$s['whatsapp_token']!=='';
    }

    public static function reveal(string $value):string
    {
        if($value==='')throw new RuleViolation('Configure a credencial da assinatura eletrônica nesta coligada.');
        try{return EncryptedSettings::reveal($value);}
        catch(RuleViolation $e){throw new RuleViolation('Cadastre novamente a credencial da assinatura eletrônica.');}
    }
}
