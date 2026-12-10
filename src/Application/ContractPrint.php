<?php
declare(strict_types=1);
namespace EducacionalERP\Application;

use EducacionalERP\Domain\Store;
use EducacionalERP\Infrastructure\WordPress\SchoolIdentity;
use EducacionalERP\Infrastructure\Pdf\ContractPdf;

/** Authenticated, company-scoped printing. Contract PDFs are never saved to public uploads. */
final class ContractPrint
{
    public function __construct(private Store $db,private Contracts $contracts) {}
    public function download(int $id):array
    {
        return $this->render($this->contracts->detail($id));
    }

    /** Render a contract already read in the authorized company scope. */
    public function render(array $contract):array
    {
        $school=self::school($this->db,(int)$contract['codcoligada']);
        $number=$contract['assinatura_numero_snapshot']?:$contract['numero'];
        $safe=preg_replace('/[^\pL\pN._-]+/u','-',(string)$number)?:'contrato';
        return ['nome'=>(($contract['tipo_documento']??'')==='aditivo'?'aditivo-':'contrato-').$safe.'.pdf','mime'=>'application/pdf','conteudo'=>base64_encode(ContractPdf::render($contract,$school))];
    }

    public static function school(Store $db,int $companyId):array
    {
        $company=$db->get('coligadas',$companyId);
        return Coligadas::within($companyId,static function()use($company){
            $saved=get_option(SchoolIdentity::option(),false);$identity=SchoolIdentity::read();
            if($saved===false)$identity['nome']=$company['nome'];
            $identity['logo_padrao']=$saved===false&&(int)$company['codcoligada']===1;
            return $identity;
        });
    }
}
