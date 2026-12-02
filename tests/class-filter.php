<?php
require __DIR__.'/sqlite-bootstrap.php';require dirname(__DIR__).'/autoload.php';
use EducacionalERP\Infrastructure\Database\Database;
use EducacionalERP\Presentation\Rest\Controller;
use EducacionalERP\Infrastructure\WordPress\Access;
function sanitize_text_field($v){return trim(strip_tags($v));}
class WP_REST_Request{public function __construct(private array $data){}public function get_param($k){return $this->data[$k]??null;}}
Access::install();$db=new Database($wpdb);
$p=$db->insert('periodos_letivos',['codigo'=>'2026','descricao'=>'Atual','data_inicio'=>'2026-01-01','data_fim'=>'2026-12-31']);$other=$db->insert('periodos_letivos',['codigo'=>'2027','descricao'=>'Futuro','data_inicio'=>'2027-01-01','data_fim'=>'2027-12-31']);update_option('ederp_current_period',$p);
$c=$db->insert('cursos',['codigo'=>'A','nome'=>'Curso A']);$c2=$db->insert('cursos',['codigo'=>'B','nome'=>'Curso B']);$t=$db->insert('turnos',['codigo'=>'M','nome'=>'Manhã']);
for($i=25;$i>=1;$i--)$db->insert('turmas',['codperiodo'=>$p,'codigo'=>(string)$i,'nome'=>sprintf('TURMA %02d',$i),'idcurso'=>$c,'idturno'=>$t,'capacidade'=>30]);
$nextClass=$db->insert('turmas',['codperiodo'=>$other,'codigo'=>'1','nome'=>'OUTRO PERIODO','idcurso'=>$c,'idturno'=>$t,'capacidade'=>30]);$db->insert('turmas',['codperiodo'=>$p,'codigo'=>'B','nome'=>'OUTRO CURSO','idcurso'=>$c2,'idturno'=>$t,'capacidade'=>30]);
$controller=(new ReflectionClass(Controller::class))->newInstanceWithoutConstructor();(new ReflectionProperty(Controller::class,'db'))->setValue($controller,$db);$method=new ReflectionMethod(Controller::class,'listCatalog');
$read=fn($filters)=>$method->invoke($controller,'turmas',new WP_REST_Request($filters));
$first=$db->row('SELECT idturma FROM '.$db->table('turmas').' WHERE codperiodo=%d AND codigo=%s',[$p,'1'])['idturma'];
$enroll=static function(string $status,int $class,int $period,?string $deleted=null)use($db,$c):int{
    static $number=0;
    $code=(string)++$number;
    $person=$db->insert('pessoas',['nome'=>'Aluno '.$code,'codigo_pessoa'=>$code]);
    $student=$db->insert('alunos',['codpessoa'=>$person,'ra'=>$code]);
    return $db->insert('matriculas',['idaluno'=>$student,'idturma_atual'=>$class,'codperiodo'=>$period,'idcurso'=>$c,
        'data_matricula'=>'2026-01-01','origem'=>'manual','status'=>$status,'excluido_em'=>$deleted]);
};
$enroll('cursando',(int)$first,$p);
$enroll('reservado',(int)$first,$p);
$enroll('transferencia_externa',(int)$first,$p);
$enroll('cancelada',(int)$first,$p,'2026-02-01 00:00:00');
$enroll('cursando',$nextClass,$other);
$a=$read(['codperiodo'=>$p,'idcurso'=>$c]);$b=$read(['codperiodo'=>$p,'idcurso'=>$c,'page'=>2]);
if((int)$a['total']!==25||count($a['items'])!==20||$a['items'][0]['nome']!=='TURMA 01'||$b['items'][0]['nome']!=='TURMA 21')throw new RuntimeException('Ordenação ou paginação incorreta');
if((int)$read(['codperiodo'=>$p,'idcurso'=>$c,'search'=>'25'])['total']!==1)throw new RuntimeException('Busca não combinada');
if((int)$read(['codperiodo'=>$p])['total']!==26)throw new RuntimeException('Todos os cursos incorreto');
if((int)$a['items'][0]['vagas_preenchidas']!==2||(int)$a['items'][0]['capacidade']!==30||$a['items'][0]['turno_nome']!=='Manhã'||
   (int)$a['items'][1]['vagas_preenchidas']!==0||(int)$read(['codperiodo'=>$other])['items'][0]['vagas_preenchidas']!==1)
    throw new RuntimeException('Ocupação ou turno incorreto na lista de turmas');
echo "PASS: curso e período combinados, busca, ordenação, turno e ocupação por turma\n";
