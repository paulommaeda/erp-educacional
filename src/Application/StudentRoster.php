<?php
declare(strict_types=1);
namespace EducacionalERP\Application;

use EducacionalERP\Domain\{EnrollmentStatus,RuleViolation};

final class StudentRoster
{
    // The link and PDF nonce use these numeric identifiers. Retain the existing 0–13 values.
    public const GROUPS=[
        'aluno'=>['Aluno',[
            0=>['ra','RA',10],1=>['nome','Nome',25],2=>['email','Email',26,'E-mail do aluno'],
            3=>['turma','Turma',14],4=>['periodo','Período Letivo',16,'Período letivo'],
            14=>['cpf','CPF do aluno',27],15=>['rg','RG do aluno',24],16=>['sexo','Gênero do aluno',23],
            17=>['data_nascimento','Nascimento do aluno',26, 'Data de nascimento do aluno'],18=>['endereco','Endereço do aluno',58],
        ]],
        'pai'=>['Pai',[
            5=>['nome','Pai',22,'Nome do pai'],6=>['email','Email Pai',23,'E-mail do pai'],7=>['telefone','Telefone Pai',21,'Telefone do pai'],
            19=>['cpf','CPF do pai',27],20=>['rg','RG do pai',24],21=>['sexo','Gênero do pai',23],
            22=>['data_nascimento','Nascimento do pai',26,'Data de nascimento do pai'],23=>['endereco','Endereço do pai',58],
        ]],
        'mae'=>['Mãe',[
            8=>['nome','Mãe',22,'Nome da mãe'],9=>['email','Email Mãe',24,'E-mail da mãe'],10=>['telefone','Telefone Mãe',22,'Telefone da mãe'],
            24=>['cpf','CPF da mãe',27],25=>['rg','RG da mãe',24],26=>['sexo','Gênero da mãe',23],
            27=>['data_nascimento','Nascimento da mãe',26,'Data de nascimento da mãe'],28=>['endereco','Endereço da mãe',58],
        ]],
        'outro'=>['Outros responsáveis',[
            11=>['nome','Outro Res',20,'Nome de outro responsável'],12=>['telefone','Telefone Outro Res',18,'Telefone de outro responsável'],
            13=>['email','Email Outro Res',24,'E-mail de outro responsável'],29=>['cpf','CPF do responsável',27],
            30=>['rg','RG do responsável',24],31=>['sexo','Gênero do responsável',23],
            32=>['data_nascimento','Nascimento do responsável',26,'Data de nascimento do responsável'],33=>['endereco','Endereço do responsável',58],
        ]],
    ];
    private const ADDRESS=['rua','numero','complemento','bairro','cidade','estado','cep','pais'];
    public const STATUSES=EnrollmentStatus::LABELS+['ativa'=>'Ativa'];

    public static function statuses(mixed $value):array
    {
        if(!is_array($value)||count($value)>count(self::STATUSES))throw new RuleViolation('Situação de matrícula inválida.');
        foreach($value as $status){
            if(!is_string($status)||!isset(self::STATUSES[$status]))throw new RuleViolation('Situação de matrícula inválida.');
        }
        return array_values(array_intersect(array_keys(self::STATUSES),$value));
    }

    private static function catalog():array
    {
        return self::GROUPS['aluno'][1]+self::GROUPS['pai'][1]+self::GROUPS['mae'][1]+self::GROUPS['outro'][1];
    }

    public static function fields(mixed $value):array
    {
        if($value===null)return range(0,13);
        $catalog=self::catalog();
        if(!is_array($value)||!$value||count($value)>count($catalog))throw new RuleViolation('Selecione ao menos um campo do relatório.');
        $selected=[];
        foreach($value as $field){
            if((!is_int($field)&&!is_string($field))||!isset($catalog[$field]))
                throw new RuleViolation('Campo de relatório inválido.');
            $selected[(int)$field]=true;
        }
        return array_keys(array_intersect_key($catalog,$selected));
    }

    public static function presentation(array $fields):array
    {
        return array_intersect_key(self::catalog(),array_fill_keys($fields,true));
    }

    public static function isStudentField(int $id):bool
    {
        return isset(self::GROUPS['aluno'][1][$id]);
    }

    public static function contactGroups(array $fields):array
    {
        $groups=array_diff_key(self::GROUPS,['aluno'=>true]);
        $selected=array_fill_keys($fields,true);
        return array_keys(array_filter($groups,static fn(array $group)=>array_intersect_key($group[1],$selected)!==[]));
    }

    /** Database columns from the fixed field definitions. Names are projected separately for students. */
    public static function personColumns(array $fields,string ...$groups):array
    {
        $selected=array_fill_keys($fields,true);$columns=[];
        foreach($groups as $group){
            foreach(array_intersect_key(self::GROUPS[$group][1],$selected) as [$source]){
                if(in_array($source,['ra','turma','periodo'],true))continue;
                if($source==='endereco')array_push($columns,...self::ADDRESS);
                else $columns[]=$source;
            }
        }
        return array_values(array_unique($columns));
    }

    /** Keep fields beside the same contact, including when several people share a relationship. */
    public static function lines(array $student,array $contacts,?array $fields=null):array
    {
        $fields??=self::fields(null);
        $selected=array_fill_keys($fields,true);
        $groups=[];
        foreach(self::GROUPS as $key=>[$label,$definitions]){
            $columns=array_intersect_key($definitions,$selected);
            if($columns)$groups[$key]=$columns;
        }
        $people=['aluno'=>[$student]];
        foreach(self::contactGroups($fields) as $group)$people[$group]=array_values($contacts[$group]??[]);
        $count=max(array_map('count',$people));
        $lines=[];
        for($i=0;$i<$count;$i++){
            $line=[];
            foreach($groups as $group=>$columns){
                $person=$people[$group][$i]??[];
                foreach($columns as [$source])$line[]=self::value($person,$source);
            }
            if($i===0||implode('',$line)!=='')$lines[]=$line;
        }
        return $lines;
    }

    private static function value(array $person,string $field):string
    {
        if($field==='endereco'){
            $parts=[];
            foreach(self::ADDRESS as $column){
                $text=trim((string)($person[$column]??''));
                if($text===''||($column==='pais'&&!$parts))continue;
                $parts[]=$column==='cep'?'CEP '.$text:$text;
            }
            return implode(', ',$parts);
        }
        $value=(string)($person[$field]??'');
        if($field==='data_nascimento'&&preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$date)){
            return $value==='0000-00-00'?'':$date[3].'/'.$date[2].'/'.$date[1];
        }
        if($field==='sexo')return match(strtoupper($value)){
            'F','FEMININO'=>'Feminino','M','MASCULINO'=>'Masculino',default=>$value,
        };
        return $value;
    }
}
