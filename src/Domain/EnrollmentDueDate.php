<?php
declare(strict_types=1);
namespace EducacionalERP\Domain;
final class EnrollmentDueDate
{
    public static function validate(mixed $value):string
    {
        $date=Input::date($value);$today=Input::today();
        if($date<$today)throw new RuleViolation('O vencimento da primeira parcela não pode ser anterior a hoje ('.implode('/',array_reverse(explode('-',$today))).'). Selecione hoje ou uma data futura.');
        return $date;
    }

    /** Monthly due dates retain the selected day, clamped to the end of shorter months. */
    public static function schedule(string $first,int $count):array
    {
        $start=new \DateTimeImmutable(Input::date($first));
        $day=(int)$start->format('d');
        $month=$start->modify('first day of this month');
        $dates=[];
        for($i=0;$i<$count;$i++){
            $current=$month->modify("+$i months");
            $dates[]=Input::date($current->setDate((int)$current->format('Y'),(int)$current->format('m'),min($day,(int)$current->format('t')))->format('Y-m-d'));
        }
        return $dates;
    }
}
