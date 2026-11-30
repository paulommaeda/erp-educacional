<?php
declare(strict_types=1);

if(PHP_SAPI!=='cli'||!class_exists(ZipArchive::class))exit(2);
require dirname(__DIR__).'/autoload.php';

use EducacionalERP\Infrastructure\Backup\SiteBackup;

$root=sys_get_temp_dir().'/ederp-transfer-'.bin2hex(random_bytes(8));
define('ABSPATH',$root.'/public');
define('WP_CONTENT_DIR',ABSPATH.'/content');
define('EDERP_BACKUP_DIR',$root.'/origin');
mkdir(WP_CONTENT_DIR,0700,true);
$GLOBALS['test_auth_key']='test-only-origin-key';
function is_multisite():bool{return false;}
function wp_salt(string $scheme):string{return $GLOBALS['test_auth_key'];}
function checkTransfer(bool $ok,string $label):void{
    if(!$ok)throw new RuntimeException($label);
    echo "PASS $label\n";
}
function rejectTransfer(callable $operation,string $part):void{
    try{$operation();}catch(RuntimeException $e){checkTransfer(str_contains($e->getMessage(),$part),$part);return;}
    throw new RuntimeException('Esperava recusa: '.$part);
}
function writeTransferZip(string $path,array $entries,string $password,?string $plain=null):void{
    $zip=new ZipArchive();
    if($zip->open($path,ZipArchive::CREATE|ZipArchive::EXCL)!==true)throw new RuntimeException('ZIP indisponível');
    foreach($entries as $name=>$data){
        if(!$zip->addFromString($name,$data)||($name!==$plain&&!$zip->setEncryptionName($name,ZipArchive::EM_AES_256,$password)))throw new RuntimeException('Falha ao gravar ZIP');
    }
    if(!$zip->close())throw new RuntimeException('Falha ao fechar ZIP');
}

try{
    $origin=new SiteBackup();
    $destination=new SiteBackup();
    $storage=new ReflectionProperty(SiteBackup::class,'storage');
    mkdir($root.'/destination',0700);
    $storage->setValue($destination,$root.'/destination');
    $password='senha-de-teste-com-\\-e-á';
    $id=bin2hex(random_bytes(16));
    $payload="fixture original\n";
    $manifest=json_encode(['backup'=>['formato'=>1,'tipo'=>'banco','id'=>$id,'data_utc'=>'2026-11-30T12:00:00Z'],
        'banco'=>['prefixo'=>'wp_'],'diretorios'=>[],'arquivos'=>['db/1.ndjson'=>[strlen($payload),hash('sha256',$payload)]]],JSON_THROW_ON_ERROR);
    $signature=hash_hmac('sha256',"ERP-BACKUP-1\n".$manifest,wp_salt('auth'));
    $entries=['manifesto.json'=>$manifest,'manifesto.hmac'=>$signature,'db/1.ndjson'=>$payload];
    $original=$root.'/original.zip';writeTransferZip($original,$entries,$password);
    $origin->import($original,$password);
    $code=$origin->verificationCode($id,$password);
    checkTransfer(strlen($code)===64&&$code!==$signature,'ZIP legado gera código independente da chave de autenticação');
    rejectTransfer(fn()=>$origin->verificationCode($id,'outra-senha-longa'),'Senha incorreta');

    $GLOBALS['test_auth_key']='test-only-destination-key';
    rejectTransfer(fn()=>$destination->import($original,$password),'assinatura não corresponde a esta instalação');
    rejectTransfer(fn()=>$destination->import($original,'outra-senha-longa',$code),'Senha incorreta');
    rejectTransfer(fn()=>$destination->import($original,$password,'ERRADO'),'64 caracteres');
    rejectTransfer(fn()=>$destination->import($original,$password,str_repeat('0',64)),'não corresponde a este ZIP');
    checkTransfer($destination->history()===[],'tentativas rejeitadas não alteram o catálogo');
    checkTransfer($destination->import($original,$password,strtoupper($code))['id']===$id,'importa ZIP intacto na instalação com outra chave');
    checkTransfer($destination->import($original,$password,$code)['id']===$id&&count($destination->history())===1,'repetição da importação é idempotente');
    rejectTransfer(fn()=>$destination->verificationCode($id,$password),'assinatura não corresponde a esta instalação');

    $tampered=$root.'/manifesto-alterado.zip';
    writeTransferZip($tampered,array_replace($entries,['manifesto.json'=>str_replace('wp_','outra_',$manifest)]),$password);
    rejectTransfer(fn()=>$destination->import($tampered,$password,$code),'não corresponde a este ZIP');
    $tampered=$root.'/assinatura-alterada.zip';
    writeTransferZip($tampered,array_replace($entries,['manifesto.hmac'=>str_repeat('e',64)]),$password);
    rejectTransfer(fn()=>$destination->import($tampered,$password,$code),'não corresponde a este ZIP');
    $tampered=$root.'/dados-alterados.zip';
    writeTransferZip($tampered,array_replace($entries,['db/1.ndjson'=>strtoupper($payload)]),$password);
    rejectTransfer(fn()=>$destination->import($tampered,$password,$code),'Conteúdo divergente');
    $unsealed=$root.'/manifesto-aberto.zip';writeTransferZip($unsealed,$entries,$password,'manifesto.json');
    rejectTransfer(fn()=>$destination->import($unsealed,$password,$code),'arquivos de verificação criptografados');

    define('DB_NAME','wordpress_teste');
    rejectTransfer(fn()=>$destination->restore($id,$password,'wordpress_teste','','',$code),'banco vazio diferente');
    rejectTransfer(fn()=>$destination->restore($id,$password,'banco_vazio','',''),'assinatura não corresponde a esta instalação');
    rejectTransfer(fn()=>$destination->restore($id,$password,'banco_vazio','','',str_repeat('0',64)),'não corresponde a este ZIP');
    checkTransfer(count($destination->history())===1&&glob($root.'/destination/recuperacao-*')===[],'a restauração recusada limpa os arquivos temporários');
    echo "BACKUP_TRANSFER_OK\n";
}finally{
    $files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($files as $file){if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}
    rmdir($root);
}
