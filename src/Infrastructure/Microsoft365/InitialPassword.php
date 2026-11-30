<?php
declare(strict_types=1);
namespace EducacionalERP\Infrastructure\Microsoft365;

use EducacionalERP\Domain\RuleViolation;

final class InitialPassword
{
    public static function generate():string {return 'Aa9!'.bin2hex(random_bytes(16));}

    private static function key():string
    {
        if(!function_exists('openssl_encrypt'))throw new RuleViolation('O acesso inicial do Microsoft 365 exige a extensão OpenSSL.');
        return hash_hmac('sha256','ederp-m365-initial-password',wp_salt('auth'),true);
    }

    private static function context(array $row):string {return $row['tenant'].':'.$row['marca'].':'.$row['upn'];}

    public static function encrypt(string $password,array $row):string
    {
        $iv=random_bytes(12);$tag='';
        $encrypted=openssl_encrypt($password,'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,$iv,$tag,self::context($row));
        if($encrypted===false)throw new RuleViolation('Não foi possível proteger a senha inicial.');
        return base64_encode($iv.$tag.$encrypted);
    }

    public static function decrypt(string $stored,array $row):string
    {
        $bytes=base64_decode($stored,true);
        if($bytes===false||strlen($bytes)<29)throw new RuleViolation('Senha inicial indisponível. Solicite a redefinição ao colégio.');
        $plain=openssl_decrypt(substr($bytes,28),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,substr($bytes,0,12),substr($bytes,12,16),self::context($row));
        if($plain===false)throw new RuleViolation('Senha inicial indisponível. Solicite a redefinição ao colégio.');
        return $plain;
    }
}
