<?php
declare(strict_types=1);
namespace EducacionalERP\Application;
use EducacionalERP\Domain\{Store,Input,RuleViolation,PersonFields,CadastroText};
use EducacionalERP\Infrastructure\WordPress\{FamilyAccess,Accounts,AdmissionPhoto};
final class FamilyStudents
{
    public const FIELDS=['email','telefone','rua','numero','complemento','bairro','cep','cidade','estado','pais'];
    public const PHOTO_LIMIT=5*1024*1024;
    public function __construct(private Store $db){}
    public function detail(int $student):array
    {
        $a=(new FamilyAccess($this->db))->student($student);$p=$this->db->get('pessoas',(int)$a['codpessoa']);
        return ['idaluno'=>$student,'nome'=>$p['nome'],'ra'=>$a['ra'],'versao'=>$p['versao'],
            'foto_url'=>empty($p['foto_attachment_id'])?null:(wp_get_attachment_image_url((int)$p['foto_attachment_id'],'thumbnail')?:null),
            'contato'=>array_intersect_key($p,array_flip(self::FIELDS))];
    }

    public function savePhoto(int $student,string $bytes,mixed $version,string $key):array
    {
        $access=new FamilyAccess($this->db);
        $a=$access->student($student);
        $version=Input::id($version);
        if($bytes===''||strlen($bytes)>self::PHOTO_LIMIT)throw new RuleViolation('Envie uma foto de até 5 MB.');
        $image=@getimagesizefromstring($bytes);
        if(!$image||$image[0]<1||$image[1]<1||$image[0]>4096||$image[1]>4096||!in_array($image['mime'],['image/jpeg','image/png','image/webp'],true))
            throw new RuleViolation('Envie uma imagem JPG, PNG ou WebP de até 4096 × 4096 pixels.');
        $request=['idaluno'=>$student,'versao'=>$version,'sha256'=>hash('sha256',$bytes)];
        return Coligadas::within((int)$a['codcoligada'],fn()=>$this->db->atomic(function()use($access,$student,$request,$version,$key,$bytes,$image){
            $a=$access->student($student,true);
            return (new Operations($this->db))->run($key,'familia_foto_aluno',$request,function()use($a,$student,$version,$key,$bytes,$image){
                $person=(int)$a['codpessoa'];$before=$this->db->get('pessoas',$person,true);
                if($version!==(int)$before['versao'])throw new RuleViolation('Os dados do aluno foram atualizados. Reabra o cadastro antes de salvar a foto.');
                $photo=AdmissionPhoto::create($this->db,$bytes,$image['mime']);
                $url=wp_get_attachment_image_url($photo,'thumbnail');
                if(!$url)throw new RuleViolation('Não foi possível preparar a foto do aluno.');
                $this->db->update('pessoas',$person,['foto_attachment_id'=>$photo]);
                $this->db->audit('pessoas',$person,'foto_aluno_pelo_responsavel',['foto_attachment_id'=>$before['foto_attachment_id']],
                    ['idaluno'=>$student,'foto_attachment_id'=>$photo],$key);
                return ['foto_url'=>$url,'versao'=>(string)($version+1)];
            });
        }));
    }
    public function update(int $student,array $data,string $key):array
    {
        if(array_diff(array_keys($data),[...self::FIELDS,'versao']))throw new RuleViolation('Envie apenas os dados de contato permitidos.');
        foreach($data as $value)if($value!==null&&!is_scalar($value))throw new RuleViolation('Contato inválido.');
        $a=(new FamilyAccess($this->db))->student($student);
        return Coligadas::within((int)$a['codcoligada'],fn()=>$this->db->atomic(fn()=>(new Operations($this->db))->run($key,'familia_contato_aluno',['idaluno'=>$student]+$data,function()use($student,$data,$key){
            $a=(new FamilyAccess($this->db))->student($student,true);$id=(int)$a['codpessoa'];$before=$this->db->get('pessoas',$id,true);
            if(!isset($data['versao'])||(string)$data['versao']!==$before['versao'])throw new RuleViolation('Os dados do aluno foram atualizados. Reabra o cadastro antes de salvar.');
            $merged=array_merge($before,$data);$address=PersonFields::validate(array_merge($merged,['foto_attachment_id'=>null]));
            $email=trim((string)($merged['email']??''));if($email===''||strlen($email)>191||!is_email($email))throw new RuleViolation('Informe um e-mail válido. O e-mail é obrigatório.');
            $valid=array_intersect_key($address,array_flip(self::FIELDS));$valid['email']=$email===''?null:sanitize_email($email);$valid['telefone']=empty($merged['telefone'])?null:Input::text($merged['telefone'],30);$valid=CadastroText::normalize($valid);
            $this->db->update('pessoas',$id,$valid);(new Accounts($this->db))->sync($id);
            (new \EducacionalERP\Infrastructure\WordPress\AccountInvitations($this->db))->contactChanged($id,(string)$before['email']!==$valid['email']);
            $this->db->audit('pessoas',$id,'contato_aluno_pelo_responsavel',array_intersect_key($before,array_flip(self::FIELDS)),$valid+['idaluno'=>$student],$key);
            return ['salvo'=>true,'versao'=>(string)((int)$before['versao']+1)];
        })));
    }
}
