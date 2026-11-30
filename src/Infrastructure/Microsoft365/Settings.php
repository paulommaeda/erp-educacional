<?php
declare(strict_types=1);
namespace EducacionalERP\Infrastructure\Microsoft365;

use EducacionalERP\Domain\{RuleViolation,Store};
use EducacionalERP\Infrastructure\WordPress\Access;

final class Settings
{
    public const OPTION='ederp_microsoft365';
    public const HOOK='ederp_microsoft365_process';
    public const SKU='STANDARDWOFFPACK_STUDENT';

    public static function read():array
    {
        global $wpdb;
        // The screen and worker must see the stored revision even with a stale options cache.
        $raw=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",self::OPTION));
        if($wpdb->last_error)throw new RuleViolation('Não foi possível ler a configuração do Microsoft 365 no banco.');
        return array_replace(['ativo'=>false,'avisar_responsaveis'=>false,'tenant'=>'','client'=>'','dominio'=>'','sku'=>self::SKU,'versao'=>0],(array)maybe_unserialize($raw));
    }

    public static function uuid(mixed $value):string
    {
        if(!is_string($value)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD',$value))throw new RuleViolation('Identificador Microsoft inválido.');
        return strtolower($value);
    }

    public static function bound():bool
    {
        if(!defined('EDERP_M365_SITE_URL')||!is_string(EDERP_M365_SITE_URL)||EDERP_M365_SITE_URL===''
            ||!hash_equals(rtrim(EDERP_M365_SITE_URL,'/'),rtrim(home_url(),'/')))return false;
        $site=parse_url(EDERP_M365_SITE_URL);
        if(!$site||empty($site['host']))return false;
        if(!isset($_SERVER['HTTP_HOST']))return PHP_SAPI==='cli';
        $host=strtolower($site['host']);$port=$site['port']??(($site['scheme']??'')==='https'?443:80);
        $actual=strtolower((string)$_SERVER['HTTP_HOST']);
        return $actual===$host.':'.$port||(!isset($site['port'])&&$actual===$host);
    }

    public static function ready():bool
    {
        return self::bound()&&defined('EDERP_M365_CLIENT_SECRET')&&is_string(EDERP_M365_CLIENT_SECRET)&&EDERP_M365_CLIENT_SECRET!=='';
    }

    public static function lock(Store $db,callable $work):mixed
    {
        $name='ederp_m365_'.substr(hash('sha256',$db->table('microsoft365_contas')),0,40);
        if((int)($db->row('SELECT GET_LOCK(%s,0) AS acquired',[$name])['acquired']??0)!==1)throw new RuleViolation('Uma operação do Microsoft 365 já está em andamento.');
        try{return $work();}
        finally{$db->row('SELECT RELEASE_LOCK(%s) AS released',[$name]);}
    }

    public static function show():array
    {
        return self::read()+['credencial_pronta'=>self::ready()];
    }

    public static function save(Store $db,array $data):array
    {
        Access::requireAdmin();
        return self::lock($db,function()use($db,$data){
            $old=self::read();
            if((string)($data['versao']??'')!==(string)$old['versao'])throw new RuleViolation('Configuração alterada. Recarregue a tela.');
            $enabled=$data['ativo']??false;
            $notify=$data['avisar_responsaveis']??$old['avisar_responsaveis'];
            if(!is_bool($enabled)||!is_bool($notify))throw new RuleViolation('Situação da integração inválida.');
            $tenant=self::uuid($data['tenant']??null);$client=self::uuid($data['client']??null);
            $domain=strtolower(trim((string)($data['dominio']??'')));$sku=strtoupper(trim((string)($data['sku']??'')));
            if(!preg_match('/^(?=.{1,125}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D',$domain))throw new RuleViolation('Informe o domínio verificado para os e-mails dos alunos.');
            if(!preg_match('/^[A-Z0-9_]{1,100}$/D',$sku))throw new RuleViolation('Informe o código da licença de estudante.');
            if($enabled&&!self::ready())throw new RuleViolation('Configure a credencial do aplicativo e a URL deste ERP no wp-config.php.');
            if($old['tenant']!==''&&$tenant!==$old['tenant']&&$db->row('SELECT idconta FROM '.$db->table('microsoft365_contas').' WHERE tenant=%s LIMIT 1',[$old['tenant']]))throw new RuleViolation('Há contas vinculadas ao tenant atual. A troca de diretório exige migração dos vínculos.');
            if(function_exists('wp_cache_delete')){
                foreach([self::OPTION,'alloptions','notoptions'] as $bucket)wp_cache_delete($bucket,'options');
            }
            $next=['ativo'=>$enabled,'avisar_responsaveis'=>$notify,'tenant'=>$tenant,'client'=>$client,'dominio'=>$domain,'sku'=>$sku,'versao'=>(int)$old['versao']+1];
            update_option(self::OPTION,$next,false);
            $saved=self::show();
            if(array_intersect_key($saved,$next)!==$next)throw new RuleViolation('O banco não confirmou a gravação da configuração do Microsoft 365.');
            return $saved;
        });
    }
}
