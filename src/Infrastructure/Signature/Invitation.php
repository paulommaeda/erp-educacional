<?php
declare(strict_types=1);
namespace EducacionalERP\Infrastructure\Signature;

use EducacionalERP\Domain\RuleViolation;

final class Invitation
{
    public static function link(array $row,string $email):string
    {
        $uuid=$row['uuid'];$base=$row['api_base'];
        $invitation=Client::request($base,'/contracts/'.$uuid.'/invitation','GET',null,false,8);
        if(($invitation['uuid']??null)!==$uuid||($invitation['external_ref']??null)!==$row['referencia']
            ||($invitation['issued_sha256']??null)!==$row['original_hash']
            ||strcasecmp((string)($invitation['guardian_email']??''),$email)!==0)
            throw new RuleViolation('Convite incompatível com o responsável atual.',409);
        $url=$invitation['url']??null;
        if(!is_string($url)||!self::validUrl($url,$base,$uuid))throw new RuleViolation('Link de assinatura inválido.',409);
        return $url;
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
}
