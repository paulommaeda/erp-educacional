<?php
declare(strict_types=1);
require __DIR__.'/sqlite-bootstrap.php';
require dirname(__DIR__).'/autoload.php';
require __DIR__.'/fixtures/scholarships.php';

use EducacionalERP\Application\{EnrollmentReports,StudentRoster};
use EducacionalERP\Domain\RuleViolation;
use EducacionalERP\Infrastructure\Database\Database;
use EducacionalERP\Infrastructure\Pdf\StudentRosterPdf;
use EducacionalERP\Infrastructure\WordPress\Access;

function rosterCheck(bool $ok,string $label):void
{
    if(!$ok)throw new RuntimeException($label);
    echo "PASS: $label\n";
}
Access::install();
$db=new Database($wpdb);
$fixture=seedScholarships($db);
$student=createScholarshipContract($db,$fixture,'00042');
$db->update('pessoas',(int)$student['codpessoa'],[
    'cpf'=>'00102003004','rg'=>'01234-X','sexo'=>'FEMININO','rua'=>'Rua do Aluno','numero'=>'0',
    'complemento'=>'Casa 2','bairro'=>'Centro','cep'=>'80010000','cidade'=>'CURITIBA','estado'=>'PR',
]);
foreach(['PAI A','PAI B','CONTATO OMITIDO'] as $index=>$name){
    $person=$db->insert('pessoas',[
        'nome'=>$name,'data_nascimento'=>'1980-01-01','email'=>'contato'.$index.'@example.test',
        'cpf'=>'0012345678'.$index,'rg'=>$index===1?null:'00'.$index.'-X',
        'rua'=>'Rua do Responsável '.$index,'numero'=>'20',
    ]);
    $db->insert('aluno_responsaveis',['idaluno'=>$student['idaluno'],'codpessoa_responsavel'=>$person,
        'parentesco'=>$index===2?'outro':'pai','inicio_vigencia'=>'2000-01-01 00:00:00']);
}
$report=new EnrollmentReports($db);
$fields=StudentRoster::fields(['3','0','1']);
$rows=$report->students($fixture['period'],$fixture['class'],[],$fields);
rosterCheck($fields===[0,1,3]&&$rows===[[['00042','ALUNO 00042','TURMA BOLSAS']]],'somente os dados selecionados aparecem e o RA mantém os zeros');
$preview=$report->students($fixture['period'],$fixture['class'],[],$fields,true);
rosterCheck((int)$preview[0]['idaluno']===(int)$student['idaluno']&&$preview[0]['lines']===$rows[0],
    'prévia recebe o identificador da ficha e preserva as colunas do relatório');
$fields=StudentRoster::fields(['0','5','6']);
$rows=$report->students($fixture['period'],$fixture['class'],[],$fields);
rosterCheck($rows===[[['00042','PAI A','contato0@example.test'],['','PAI B','contato1@example.test']]],
    'campos de responsáveis aparecem alinhados e grupos desmarcados não geram linhas');
$pdf=StudentRosterPdf::render($rows,['nome'=>'Escola de teste'],$fields);
preg_match_all('~\bstream\n(.*?)\nendstream\b~s',$pdf,$streams);
$content=implode('',array_map('gzuncompress',$streams[1]));
rosterCheck(str_starts_with($pdf,'%PDF-')&&str_contains($content,'Email Pai')&&str_contains($content,'PAI B')
    &&!str_contains($content,'CONTATO OMITIDO')&&!str_contains($content,'ALUNO 00042'),'PDF contém somente as colunas marcadas');
rosterCheck(count($report->students($fixture['period'],$fixture['class'],[])[0][0])===14,'relatório padrão conserva todos os campos');
$fields=StudentRoster::fields(['0','1','14','15','16','17','18','5','19','20','22','23','24','29','33']);
$rows=$report->students($fixture['period'],$fixture['class'],[],$fields);
rosterCheck($rows===[[[
    '00042','ALUNO 00042','00102003004','01234-X','Feminino','01/01/2015',
    'Rua do Aluno, 0, Casa 2, Centro, CURITIBA, PR, CEP 80010000',
    'PAI A','00123456780','000-X','01/01/1980','Rua do Responsável 0, 20',
    '52998224725','00123456782','Rua do Responsável 2, 20',
],[
    '','','','','','','','PAI B','00123456781','','01/01/1980','Rua do Responsável 1, 20','','','',
]]],'dados pessoais do aluno e de todos os responsáveis mantêm zeros, datas e vínculos');

$fields=StudentRoster::fields(array_keys(StudentRoster::fieldLabels()));
$rows=$report->students($fixture['period'],$fixture['class'],[],$fields);
$pdf=StudentRosterPdf::render($rows,['nome'=>'Escola de teste'],$fields);
preg_match_all('~\bstream\n(.*?)\nendstream\b~s',$pdf,$streams);
$content=implode('',array_map('gzuncompress',$streams[1]));
rosterCheck(substr_count($pdf,'/Type /Page'."\n")>1
    &&str_contains($content,'00102003004')&&str_contains($content,'00123456781')
    &&str_contains($content,'00123456782')&&substr_count($content,'00042')>1,
    'PDF com todos os campos distribui as colunas e repete a identificação selecionada');

foreach([[],['34'],[['0']]] as $invalid){
    try{
        StudentRoster::fields($invalid);
        throw new RuntimeException('Aceitou campos inválidos.');
    }catch(RuleViolation){
        rosterCheck(true,'seleção vazia ou inválida é rejeitada');
    }
}
