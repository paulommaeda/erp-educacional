<?php
require __DIR__.'/additional-fields.php';
use EducacionalERP\Infrastructure\WordPress\{MenuPolicy,StudentRecordPolicy};
$medical=$s->save(['nome'=>'Ficha médica','chave'=>'ficha_clinica_existente','tipo'=>'texto_longo','exibir_pessoa'=>1,'exibir_aluno'=>1],kk());
$cat->updatePerson($p,['campos_adicionais'=>['ficha_clinica_existente'=>'Dados médicos anteriores']],kk());
$s->ensureStudentSections();$s->ensureStudentSections();
foreach(array_diff_key(StudentRecordPolicy::SECTIONS,['dados_pessoais'=>true]) as $section=>$label)check(count(array_filter($s->all(),fn($d)=>$d['secao_protegida']===$section))===1,'semente idempotente da área '.$section);
check($db->get('campos_adicionais',(int)$medical['idcampo'])['chave']==='ficha_clinica_existente','campo existente mantém chave e mapeamento');
$cat->updatePerson($p,['campos_adicionais'=>['dificuldades_aprendizagem'=>'Dificuldade de leitura','laudos'=>'Laudo existente']],kk());
$person=$db->get('pessoas',$p);$uid=(int)$db->row('SELECT wp_user_id FROM '.$db->table('pessoa_usuarios').' WHERE codpessoa=%d',[$p])['wp_user_id'];get_userdata($uid)->add_role('erp_secretaria');
wp_set_current_user($uid);
check(!StudentRecordPolicy::available(),'nenhuma área protegida é liberada automaticamente');
check(!array_filter($s->all(),fn($d)=>$d['secao_protegida']),'definições protegidas não são enviadas sem permissão');
check(!$s->decorate($person)['campos_adicionais'],'valores protegidos e grupos sem permissão são retirados do payload');
reject(fn()=>$db->atomic(fn()=>$s->write($p,['laudos'=>'tentativa'],kk())),'escrita direta sem acesso à área é bloqueada');
wp_set_current_user(1);MenuPolicy::save(['role'=>'erp_secretaria','menus'=>['alunos','pessoas'],'student_sections'=>['ficha_medica']]);
wp_set_current_user($uid);$v=$s->decorate($person)['campos_adicionais'];
check(isset($v['ficha_clinica_existente'])&&!isset($v['laudos'])&&!isset($v['dificuldades_aprendizagem']),'liberação de ficha médica não libera laudos ou aprendizagem');
get_userdata($uid)->add_role('erp_coordenacao');
wp_set_current_user(1);MenuPolicy::save(['role'=>'erp_coordenacao','menus'=>['alunos'],'student_sections'=>['laudos']]);
wp_set_current_user($uid);check(count(StudentRecordPolicy::available())===2,'usuário com dois perfis recebe a soma das áreas permitidas');
wp_set_current_user(1);MenuPolicy::save(['role'=>'erp_secretaria','menus'=>['alunos'],'student_sections'=>[]]);
wp_set_current_user($uid);check(!isset($s->decorate($person)['campos_adicionais']['ficha_clinica_existente']),'revogação retira o dado da API imediatamente');
wp_set_current_user(1);
check(count(StudentRecordPolicy::available())===4,'administrador acessa todas as áreas');
reject(fn()=>MenuPolicy::save(['role'=>'erp_secretaria','menus'=>['alunos'],'student_sections'=>['qualquer']]),'área de permissão desconhecida é rejeitada');
$extra=$s->save(['nome'=>'Alergias','chave'=>'alergias','tipo'=>'texto','area_aluno'=>'ficha_medica','idgrupo'=>$group],kk());
$cat->updatePerson($p,['campos_adicionais'=>['alergias'=>'amendoim']],kk());
MenuPolicy::save(['role'=>'erp_secretaria','menus'=>['alunos'],'student_sections'=>['ficha_medica'],'field_groups'=>[]]);
wp_set_current_user($uid);check(!isset($s->decorate($person)['campos_adicionais']['alergias']),'permissão de área não ignora restrição existente do grupo');
wp_set_current_user(1);MenuPolicy::save(['role'=>'erp_secretaria','menus'=>['alunos'],'student_sections'=>['ficha_medica'],'field_groups'=>[(string)$group]]);
wp_set_current_user($uid);check($s->decorate($person)['campos_adicionais']['alergias']==='AMENDOIM','área e grupo autorizados exibem o valor');
echo "STUDENT_RECORD_POLICY_OK\n";

wp_set_current_user(1);
$student=$db->insert('alunos',['codpessoa'=>$p,'ra'=>'123456']);
$guardian=$db->insert('pessoas',['nome'=>'RESPONSÁVEL TESTE','data_nascimento'=>'1980-01-01','email'=>'familia@example.test','telefone'=>'41999990000']);
$db->insert('aluno_responsaveis',['idaluno'=>$student,'codpessoa_responsavel'=>$guardian,'parentesco'=>'mae','responsavel_academico'=>1,'inicio_vigencia'=>'2020-01-01 00:00:00']);
$class=new ReflectionClass(EducacionalERP\Presentation\Rest\Controller::class);$controller=$class->newInstanceWithoutConstructor();$class->getProperty('db')->setValue($controller,$db);
$family=$controller->guardianView($student);check($family[0]['email']==='familia@example.test'&&$family[0]['telefone']==='41999990000','consulta dos vínculos inclui e-mail e telefone');
MenuPolicy::save(['role'=>'erp_secretaria','menus'=>['alunos'],'student_sections'=>[],'field_groups'=>[]]);
get_userdata($uid)->remove_role('erp_coordenacao');wp_set_current_user($uid);
$sheet=$controller->studentSheet($student);check(!isset($sheet['pessoa']['campos_adicionais']['laudos'])&&!isset($sheet['pessoa']['campos_adicionais']['ficha_clinica_existente']),'endpoint da ficha remove campos protegidos sem permissão');
echo "STUDENT_RECORD_CONTROLLER_OK\n";

wp_set_current_user(1);
$medicalGroup=$s->saveGroup(['nome'=>'Ficha médica'],kk());$groupField=$s->save(['nome'=>'Alergia detalhada','chave'=>'alergia_detalhada','tipo'=>'texto','idgrupo'=>$medicalGroup['idgrupo']],kk());
$cat->updatePerson($p,['campos_adicionais'=>['alergia_detalhada'=>'valor de grupo médico']],kk());
$definition=array_values(array_filter($s->all(),fn($d)=>$d['chave']==='alergia_detalhada'))[0];
check($definition['secao_protegida']==='ficha_medica','campos de grupo Ficha médica também pertencem à área protegida');
MenuPolicy::save(['role'=>'erp_secretaria','menus'=>['alunos'],'student_sections'=>[],'field_groups'=>[(string)$medicalGroup['idgrupo']]]);
wp_set_current_user($uid);check(!isset($controller->studentSheet($student)['pessoa']['campos_adicionais']['alergia_detalhada']),'permissão antiga de grupo não libera área médica sem autorização explícita');

wp_set_current_user(1);$db->update('pessoas',$p,['email'=>'aluno@example.test','cpf'=>'12345678900','local_nascimento'=>'LONDRINA','uf_nascimento'=>'PR','raca_etnia'=>'PARDA','nacionalidade'=>'BRASILEIRA','grau_instrucao'=>'ENSINO BÁSICO','profissao'=>'ESTUDANTE']);
wp_set_current_user($uid);$record=$controller->studentSheet($student);
check($record['dados_pessoais_permitidos']===false&&!isset($record['pessoa']['email'])&&!isset($record['pessoa']['cpf'])&&!isset($record['pessoa']['data_nascimento'])&&$record['conta']===null,'documentos, contato, nascimento e conta não saem da ficha sem permissão');
foreach(['local_nascimento','uf_nascimento','raca_etnia','nacionalidade','grau_instrucao','profissao'] as $key)check(!array_key_exists($key,$record['pessoa']),'Ficha sem permissão omite '.$key);
check($record['pessoa']['nome']!==''&&isset($record['aluno']['ra']),'identificação básica de nome e RA preservada para as demais áreas');
wp_set_current_user(1);MenuPolicy::save(['role'=>'erp_secretaria','menus'=>['alunos'],'student_sections'=>['dados_pessoais']]);
wp_set_current_user($uid);$record=$controller->studentSheet($student);
check($record['dados_pessoais_permitidos']===true&&$record['pessoa']['email']==='aluno@example.test'&&!isset($record['pessoa']['campos_adicionais']['ficha_clinica_existente']),'permissão de dados pessoais restaura contato sem liberar a ficha médica');

check($record['pessoa']['local_nascimento']==='LONDRINA'&&$record['pessoa']['uf_nascimento']==='PR'&&$record['pessoa']['raca_etnia']==='PARDA'&&$record['pessoa']['nacionalidade']==='BRASILEIRA'&&$record['pessoa']['grau_instrucao']==='ENSINO BÁSICO','Permissão de dados pessoais libera os novos campos na ficha');

class WP_REST_Request
{
    public function get_param($key){return null;}
}
function sanitize_text_field($value){return trim(strip_tags($value));}

reject(fn()=>$cat->edit('alunos',$student,['tipo_aluno'=>'AEE'],kk()),'secretaria sem permissão de administrador não altera o tipo pelo cadastro');
wp_set_current_user(1);
$version=$db->get('alunos',$student)['versao'];
$cat->edit('alunos',$student,['tipo_aluno'=>'AEE','versao'=>$version],kk());
check($controller->studentSheet($student)['aluno']['tipo_aluno']==='AEE','ficha usa o tipo gravado pelo formulário de edição');
$request=new WP_REST_Request();
$directory=$controller->studentDirectory($request,includeType:true)['items'];
check($directory[0]['tipo_aluno']==='AEE','listagem do cadastro recebe o tipo atualizado');
check(!isset($controller->studentDirectory($request)['items'][0]['tipo_aluno']),'consultas gerais do financeiro não recebem o tipo');
reject(fn()=>$cat->edit('alunos',$student,['tipo_aluno'=>'REGULAR','versao'=>$version],kk()),'versão antiga não sobrescreve o tipo AEE');
$cat->edit('alunos',$student,['tipo_aluno'=>'Regular','versao'=>$db->get('alunos',$student)['versao']],kk());
check($controller->studentDirectory($request,includeType:true)['items'][0]['tipo_aluno']==='REGULAR','edição de volta a Regular atualiza a listagem');
