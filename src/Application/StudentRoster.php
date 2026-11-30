<?php
declare(strict_types=1);
namespace EducacionalERP\Application;

use EducacionalERP\Domain\{EnrollmentStatus,RuleViolation};

final class StudentRoster
{
    public const COLUMNS=['RA','Nome','Email','Turma','Período Letivo','Pai','Email Pai','Telefone Pai','Mãe','Email Mãe','Telefone Mãe','Outro Res','Telefone Outro Res','Email Outro Res'];
    public const FIELD_LABELS=['RA','Nome','E-mail do aluno','Turma','Período letivo','Nome do pai','E-mail do pai','Telefone do pai','Nome da mãe','E-mail da mãe','Telefone da mãe','Nome de outro responsável','Telefone de outro responsável','E-mail de outro responsável'];
    private const CONTACT_COLUMNS=['pai'=>[5,6,7],'mae'=>[8,9,10],'outro'=>[11,12,13]];
    public const STATUSES=EnrollmentStatus::LABELS+['ativa'=>'Ativa'];

    public static function statuses(mixed $value):array
    {
        if(!is_array($value)||count($value)>count(self::STATUSES))throw new RuleViolation('Situação de matrícula inválida.');
        foreach($value as $status){
            if(!is_string($status)||!isset(self::STATUSES[$status]))throw new RuleViolation('Situação de matrícula inválida.');
        }
        return array_values(array_intersect(array_keys(self::STATUSES),$value));
    }

    public static function fields(mixed $value):array
    {
        if($value===null)return array_keys(self::COLUMNS);
        if(!is_array($value)||!$value||count($value)>count(self::COLUMNS))throw new RuleViolation('Selecione ao menos um campo do relatório.');
        $selected=[];
        foreach($value as $field){
            if((!is_int($field)&&!is_string($field))||!isset(self::COLUMNS[$field])){
                throw new RuleViolation('Campo de relatório inválido.');
            }
            $selected[(int)$field]=true;
        }
        return array_keys(array_intersect_key(self::COLUMNS,$selected));
    }

    public static function contactGroups(array $fields):array
    {
        return array_keys(array_filter(self::CONTACT_COLUMNS,static fn(array $group)=>array_intersect($group,$fields)!==[]));
    }

    /** Keep each contact's name, email and phone aligned, even when there are several of the same type. */
    public static function lines(array $student,array $contacts,?array $fields=null):array
    {
        $fields??=self::fields(null);
        $contacts=array_intersect_key($contacts,array_fill_keys(self::contactGroups($fields),true));
        $selectedFields=array_fill_keys($fields,true);
        $fathers=array_values($contacts['pai']??[]);
        $mothers=array_values($contacts['mae']??[]);
        $others=array_values($contacts['outro']??[]);
        $lines=[];
        $count=max(1,count($fathers),count($mothers),count($others));
        for($i=0;$i<$count;$i++){
            $father=$fathers[$i]??[];
            $mother=$mothers[$i]??[];
            $other=$others[$i]??[];
            $line=[
                ...($i===0?[$student['ra'],$student['nome'],$student['email']??'',$student['turma'],$student['periodo']]:['','','','','']),
                $father['nome']??'',$father['email']??'',$father['telefone']??'',
                $mother['nome']??'',$mother['email']??'',$mother['telefone']??'',
                $other['nome']??'',$other['telefone']??'',$other['email']??'',
            ];
            $selected=array_values(array_intersect_key($line,$selectedFields));
            if($i===0||count(array_filter($selected,static fn($cell)=>$cell!==''))>0)$lines[]=$selected;
        }
        return $lines;
    }
}
