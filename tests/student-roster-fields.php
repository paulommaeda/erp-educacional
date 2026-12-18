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
use EducacionalERP\Presentation\Portal\Reports;

function rosterCheck(bool $ok,string $label):void
{
    if(!$ok)throw new RuntimeException($label);
    echo "PASS: $label\n";
}
Access::install();
$db=new Database($wpdb);
$fixture=seedScholarships($db);
$student=createScholarshipContract($db,$fixture,'00042');
foreach(['PAI A','PAI B','CONTATO OMITIDO'] as $index=>$name){
    $person=$db->insert('pessoas',['nome'=>$name,'data_nascimento'=>'1980-01-01','email'=>'contato'.$index.'@example.test']);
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
$db->update('pessoas',(int)$student['codpessoa'],['cpf'=>'00123987654','rg'=>'00077-X','sexo'=>'FEMININO',
    'data_nascimento'=>'2014-05-09','rua'=>'Rua das Flores','numero'=>'10','complemento'=>'Apto 2','bairro'=>'Centro',
    'cidade'=>'Curitiba','estado'=>'PR','cep'=>'08001000']);
$father=$db->row('SELECT codpessoa FROM '.$db->table('pessoas').' WHERE nome=%s',['PAI B']);
$db->update('pessoas',(int)$father['codpessoa'],['cpf'=>'00011222333','rg'=>'RG-PAI','sexo'=>'MASCULINO','rua'=>'Rua do Pai']);
$extra=$db->row('SELECT codpessoa FROM '.$db->table('pessoas').' WHERE nome=%s',['CONTATO OMITIDO']);
$db->update('pessoas',(int)$extra['codpessoa'],['cpf'=>'01234098765','rg'=>'RG-OUTRO','sexo'=>'FEMININO','rua'=>'Rua de apoio']);
$mother=$db->insert('pessoas',['nome'=>'MÃE DE TESTE','cpf'=>'00045678912','rg'=>'RG-MAE',
    'data_nascimento'=>'1980-11-23','sexo'=>'FEMININO','rua'=>'Rua da Mãe']);
$db->insert('aluno_responsaveis',['idaluno'=>$student['idaluno'],'codpessoa_responsavel'=>$mother,'parentesco'=>'mae','inicio_vigencia'=>'2000-01-01 00:00:00']);
$fields=StudentRoster::fields([23,17,14,22,0,16,19,18,15]);
$preview=$report->students($fixture['period'],$fixture['class'],[],$fields,true);
rosterCheck($fields===[0,14,15,16,17,18,19,22,23]&&$preview[0]['lines']===[
    ['00042','00123987654','00077-X','Feminino','09/05/2014','Rua das Flores, 10, Apto 2, Centro, Curitiba, PR, CEP 08001000, BR','','01/01/1980',''],
    ['','','','','','','00011222333','01/01/1980','Rua do Pai, BR'],
], 'dados pessoais são opcionais, preservam zeros e ficam vinculados à pessoa correspondente');

function esc_html(string $value):string {return htmlspecialchars($value,ENT_QUOTES,'UTF-8');}
ob_start();
(new ReflectionMethod(Reports::class,'studentPreview'))->invoke(null,$preview,'',$fields);
$html=ob_get_clean();
rosterCheck(str_contains($html,'<td rowspan="2">00123987654</td>')&&str_contains($html,'<td>00011222333</td>')
    &&!str_contains($html,'RG-OUTRO'),'tela mantém os dados do aluno nas linhas dos responsáveis sem trazer campos desmarcados');

$all=StudentRoster::fields(range(0,33));
$rows=$report->students($fixture['period'],$fixture['class'],[],$all);
$pdf=StudentRosterPdf::render($rows,['nome'=>'Escola de teste'],$all);
preg_match_all('~\bstream\n(.*?)\nendstream\b~s',$pdf,$streams);
$content=implode('',array_map('gzuncompress',$streams[1]));
rosterCheck(count($rows[0][0])===34&&preg_match('/Parte 1 de [2-9]/',$content)===1
    &&str_contains($content,'00123987654')&&str_contains($content,'00045678912')&&str_contains($content,'01234098765')
    &&str_contains($content,'00011222333'),'PDF de seleção ampla divide colunas em partes e inclui aluno, pai, mãe e outros responsáveis');
foreach([[],['34'],[['0']]] as $invalid){
    try{
        StudentRoster::fields($invalid);
        throw new RuntimeException('Aceitou campos inválidos.');
    }catch(RuleViolation){
        rosterCheck(true,'seleção vazia ou inválida é rejeitada');
    }
}
