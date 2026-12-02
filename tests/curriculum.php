<?php
require __DIR__.'/import-links-enrollments.php';
use EducacionalERP\Application\Curriculum;
$c=new Curriculum($db);$type=(new EducacionalERP\Application\PreviousHistory($db))->typeSave(['nome'=>'Base comum'],k());$disc=$c->save('disciplinas',['codigo'=>'MAT','nome'=>'Matemática','idtipo_disciplina'=>$type['idtipo_disciplina']],k());$grade=$c->save('grades_curriculares',['codigo'=>'G1','nome'=>'Grade Regular','idcurso'=>$course],k());$g2=$c->save('grades_curriculares',['codigo'=>'G2','nome'=>'Grade alternativa','idcurso'=>$course],k());$item=$c->save('grade_disciplinas',['idgrade'=>$grade['idgrade'],'iddisciplina'=>$disc['iddisciplina'],'carga_horaria'=>'100.00'],k());$tg=$c->save('turma_grades',['idturma'=>$class,'idgrade'=>$grade['idgrade']],k());
$teacher=$c->save('professores',['codpessoa'=>$p2['id']],k());$td=$c->save('professor_disciplinas',['idprofessor'=>$teacher['idprofessor'],'iddisciplina'=>$disc['iddisciplina'],'codperiodo'=>$period],k());$assigned=$c->save('professor_turmas',['idprofessor'=>$teacher['idprofessor'],'iddisciplina'=>$disc['iddisciplina'],'idturma'=>$class,'codperiodo'=>$period],k());$hour=$c->save('professor_valores_hora',['idprofessor'=>$teacher['idprofessor'],'iddisciplina'=>$disc['iddisciplina'],'codperiodo'=>$period,'valor_hora'=>'50.00'],k());ok((float)$hour['valor_hora']===50.0,'hour value stored per teacher, discipline and period');
$teacher2=$c->save('professores',['codpessoa'=>$r['id']],k());$c->save('professor_disciplinas',['idprofessor'=>$teacher2['idprofessor'],'iddisciplina'=>$disc['iddisciplina'],'codperiodo'=>$period],k());$c->save('professor_turmas',['idprofessor'=>$teacher2['idprofessor'],'iddisciplina'=>$disc['iddisciplina'],'idturma'=>$class,'codperiodo'=>$period],k());ok(count($c->listing()['professor_turmas'])===2,'multiple teachers can share class discipline');
no(fn()=>$c->save('turma_grades',array_merge($tg,['idgrade'=>$g2['idgrade']]),k()),'new grade cannot remove assigned discipline');no(fn()=>$c->remove('grade_disciplinas',(int)$item['iditem'],['versao'=>$item['versao']],k()),'cannot remove discipline with assigned teachers');no(fn()=>$c->remove('professor_disciplinas',(int)$td['idvinculo'],['versao'=>$td['versao']],k()),'cannot remove qualification with assignments/rates');
$period2=$cat->create('periodos_letivos',['codigo'=>'2027','descricao'=>'Próximo','data_inicio'=>'2027-01-01','data_fim'=>'2027-12-31'],k())['id'];$c->save('professor_disciplinas',['idprofessor'=>$teacher['idprofessor'],'iddisciplina'=>$disc['iddisciplina'],'codperiodo'=>$period2],k());$h2=$c->save('professor_valores_hora',['idprofessor'=>$teacher['idprofessor'],'iddisciplina'=>$disc['iddisciplina'],'codperiodo'=>$period2,'valor_hora'=>'60.00'],k());ok((float)$db->get('professor_valores_hora',(int)$hour['idvalor'])['valor_hora']===50.0,'new period rate preserves original');no(fn()=>$c->save('professor_turmas',['idprofessor'=>$teacher['idprofessor'],'iddisciplina'=>$disc['iddisciplina'],'idturma'=>$class,'codperiodo'=>$period2],k()),'class period mismatch blocked');
$u=$db->row('SELECT wp_user_id FROM '.$db->table('pessoa_usuarios').' WHERE codpessoa=%d',[(int)$p2['id']]);ok(in_array('erp_professor',get_userdata((int)$u['wp_user_id'])->roles,true),'teacher role assigned to existing WP user');wp_set_current_user((int)$u['wp_user_id']);no(fn()=>$c->save('disciplinas',['codigo'=>'BAD'],k()),'teacher cannot change academic registrations');wp_set_current_user(1);$class2=$cat->create('turmas',['codperiodo'=>$period,'idcurso'=>$course,'idturno'=>$shift,'codigo'=>'1B','nome'=>'Outra turma','capacidade'=>10],k())['id'];$c->save('turma_grades',['idturma'=>$class2,'idgrade'=>$g2['idgrade']],k());ok(count($c->listing()['turma_grades'])===2,'same course and period supports distinct class grades');$course2=$cat->create('cursos',['codigo'=>'EF2','nome'=>'Outro curso'],k())['id'];$other=$c->save('grades_curriculares',['codigo'=>'OUTRA','nome'=>'Outro curso','idcurso'=>$course2],k());no(fn()=>$c->save('turma_grades',array_merge($tg,['idgrade'=>$other['idgrade']]),k()),'cross-course class grade blocked');
no(fn()=>$c->save('professor_valores_hora',['idprofessor'=>$teacher2['idprofessor'],'iddisciplina'=>$disc['iddisciplina'],'codperiodo'=>$period2,'valor_hora'=>'80'],k()),'qualification in another period cannot authorize rate');
$free=$c->save('professor_disciplinas',['idprofessor'=>$teacher2['idprofessor'],'iddisciplina'=>$disc['iddisciplina'],'codperiodo'=>$period2],k());$c->remove('professor_disciplinas',(int)$free['idvinculo'],['versao'=>$free['versao']],k());ok((bool)$db->get('professor_disciplinas',(int)$td['idvinculo']),'removing unused qualification in another period preserves original period');
$subjectView=$c->withSubjects([$enrolled]);
ok($subjectView[0]['disciplinas']===[$disc['nome']],'aluno matriculado antes da grade recebe a disciplina automaticamente');
$blocked=$c->withSubjects(array_map(fn($status)=>array_replace($enrolled,['status'=>$status]),['reservado','ativa','cancelada']));
ok(array_column($blocked,'disciplinas')===[]&&array_column($blocked,'horario')===[],'disciplinas e horário exigem status cursando');
$class3=$cat->create('turmas',['codperiodo'=>$period,'idcurso'=>$course,'idturno'=>$shift,'codigo'=>'1C','nome'=>'Turma C','capacidade'=>10],k())['id'];
$row2=$db->row('SELECT * FROM '.$db->table('turma_grades').' WHERE idturma=%d',[(int)$class2]);
$batch=['idgrade'=>$grade['idgrade'],'turmas'=>[
    ['idturma'=>$class2,'idvinculo'=>$row2['idvinculo'],'versao'=>$row2['versao']],['idturma'=>$class3]
]];
$batchKey=k();
$result=$c->applyClassGrade($batch,$batchKey);
ok($result===['incluidas'=>1,'atualizadas'=>1,'mantidas'=>0]&&$c->applyClassGrade($batch,$batchKey)===$result,'lote vincula e troca a grade com repetição idempotente');
no(fn()=>$c->applyClassGrade($batch,k()),'lote desatualizado é recusado');
$schedule=new EducacionalERP\Application\ClassSchedule($db);
$old=$schedule->read((int)$class);
$db->insert('turma_horarios',['idvinculo'=>$old['idvinculo'],'dia_semana'=>1,'inicio'=>'07:30','fim'=>'08:20','iddisciplina'=>$disc['iddisciplina']]);
$legacy=$schedule->read((int)$class);
ok($legacy['faixas']===[['numero'=>1,'inicio'=>'07:30','fim'=>'08:20']]&&$legacy['aulas'][0]['numero']===1,'horário anterior permanece numerado antes de definir o curso');
$courseSetup=$schedule->readCoursePeriods((int)$course,(int)$shift);
ok($courseSetup['faixas']===$legacy['faixas'],'editor sugere a faixa legada comum');
$legacyLink=$schedule->read((int)$class2)['idvinculo'];
$db->update('turma_grades',(int)$legacyLink,['faixas_json'=>wp_json_encode([['numero'=>1,'inicio'=>'07:40','fim'=>'08:30']])]);
$legacyChoices=$schedule->readCoursePeriods((int)$course,(int)$shift);
ok($legacyChoices['faixas']===[]&&count($legacyChoices['referencias'])===2,'faixas antigas divergentes são oferecidas como referências explícitas');
$slot=['dia_semana'=>1,'numero'=>1,'iddisciplina'=>$disc['iddisciplina']];
$periods=[['numero'=>1,'inicio'=>'08:00','fim'=>'08:50'],['numero'=>2,'inicio'=>'08:30','fim'=>'09:20']];
$courseUpdate=$schedule->saveCoursePeriods((int)$course,(int)$shift,['versao'=>$courseSetup['versao'],'faixas'=>$periods],k());
$scheduleData=$schedule->read((int)$class3);
ok($scheduleData['faixas']===$periods&&$schedule->read((int)$class2)['faixas']===$periods,'as turmas do curso e turno herdam o mesmo cadastro');
ok($schedule->read((int)$class)['aulas'][0]['inicio']==='08:00'&&$schedule->read((int)$class2)['aulas']===[],
    'a adoção das faixas comuns mantém as atribuições individuais das turmas');
ok($schedule->readCoursePeriods((int)$course2,(int)$shift)['faixas']===[],'o cadastro preserva outros cursos');
$newClass=$cat->create('turmas',['codperiodo'=>$period2,'idcurso'=>$course,'idturno'=>$shift,'codigo'=>'1D','nome'=>'Nova turma','capacidade'=>10],k())['id'];
$c->save('turma_grades',['idturma'=>$newClass,'idgrade'=>$grade['idgrade']],k());
ok($schedule->read((int)$newClass)['faixas']===$periods,'turma criada em outro período utiliza as mesmas faixas do curso');
$payload=array_replace($scheduleData,['aulas'=>[$slot,array_replace($slot,['dia_semana'=>2])]]);
$scheduleKey=k();
$saved=$schedule->save((int)$class3,$payload,$scheduleKey);
ok(count($schedule->read((int)$class3)['aulas'])===2&&$schedule->save((int)$class3,$payload,$scheduleKey)===$saved,'horário persiste e aceita o mesmo horário em dias diferentes');
$versioned=['idvinculo'=>$scheduleData['idvinculo'],'versao'=>$saved['versao']];
no(fn()=>$schedule->save((int)$class3,$versioned+['aulas'=>[$slot,array_replace($slot,['numero'=>2])]],k()),'aulas sobrepostas no mesmo dia são recusadas');
$stray=$c->save('disciplinas',['codigo'=>'HIS','nome'=>'História','idtipo_disciplina'=>$type['idtipo_disciplina']],k());
no(fn()=>$schedule->save((int)$class3,$versioned+['aulas'=>[array_replace($slot,['iddisciplina'=>$stray['iddisciplina']])]],k()),'horário rejeita disciplina fora da grade');
$beforeRollback=$db->row('SELECT * FROM '.$db->table('turma_grades').' WHERE idturma=%d',[(int)$class2]);
no(fn()=>$c->applyClassGrade(['idgrade'=>$g2['idgrade'],'turmas'=>[
    ['idturma'=>$class2,'idvinculo'=>$beforeRollback['idvinculo'],'versao'=>$beforeRollback['versao']],['idturma'=>$class3]+$versioned
]],k()),'lote não remove disciplina em uso no horário');
ok($db->get('turma_grades',(int)$beforeRollback['idvinculo'])===$beforeRollback,'falha em uma turma desfaz as alterações das anteriores');
no(fn()=>$c->remove('turma_grades',(int)$scheduleData['idvinculo'],$versioned,k()),'vínculo da turma com aulas não pode ser excluído');
$view=$c->withSubjects([array_replace($enrolled,['idturma_atual'=>$class3]),array_replace($enrolled,['idturma_atual'=>$class3,'status'=>'reservado'])]);
ok($view[0]['horario'][0]['numero']===1&&!isset($view[1]['horario'],$view[1]['disciplinas']),'portal consulta aula numerada apenas para cursando');
$courseVersion=['versao'=>$courseUpdate['versao']];
no(fn()=>$schedule->saveCoursePeriods((int)$course,(int)$shift,$courseVersion+['faixas'=>[$periods[1]]],k()),'faixa atribuída precisa ser retirada do horário antes de excluir');
$periods[0]['inicio']='07:30';
$schedule->saveCoursePeriods((int)$course,(int)$shift,$courseVersion+['faixas'=>$periods],k());
$updated=$schedule->read((int)$class3);
ok($updated['aulas'][0]['inicio']==='07:30'&&$schedule->read((int)$class)['aulas'][0]['inicio']==='07:30','edição da faixa atualiza todas as turmas que já usam a aula');
no(fn()=>$schedule->save((int)$class3,$versioned+['aulas'=>[]],k()),'mudança no curso invalida edição antiga da turma');
$schedule->save((int)$class3,array_replace($updated,['aulas'=>[]]),k());
ok($schedule->read((int)$class3)['aulas']===[],'é possível limpar o horário');
ok($schedule->read((int)$class3)['faixas']===$periods&&count($schedule->read((int)$class)['aulas'])===1,
    'limpar o horário de uma turma mantém as faixas comuns e as atribuições de outra turma');
$afternoon=$cat->create('turnos',['codigo'=>'T','nome'=>'Tarde'],k())['id'];
$evening=$cat->create('turnos',['codigo'=>'N','nome'=>'Noite'],k())['id'];
$lateClass=$cat->create('turmas',['codperiodo'=>$period,'idcurso'=>$course,'idturno'=>$afternoon,'codigo'=>'1T','nome'=>'Turma T','capacidade'=>10],k())['id'];
$c->save('turma_grades',['idturma'=>$lateClass,'idgrade'=>$grade['idgrade']],k());
ok($schedule->read((int)$lateClass)['faixas']===[],'mesmo curso com outro turno não herda as faixas');
$cat->create('turmas',['codperiodo'=>$period,'idcurso'=>$course2,'idturno'=>$evening,'codigo'=>'2N','nome'=>'Turma de outro curso','capacidade'=>10],k())['id'];
$oldRanges=[['numero'=>1,'inicio'=>'11:00','fim'=>'11:50']];
$db->update('cursos',(int)$course,['faixas_json'=>wp_json_encode($periods)]);
$db->update('cursos',(int)$course2,['faixas_json'=>wp_json_encode($oldRanges)]);
$schedule->migrateCoursePeriods();
$schedule->migrateCoursePeriods();
$migrated=$schedule->readCoursePeriods((int)$course,(int)$afternoon);
ok($migrated['faixas']===$periods&&$schedule->readCoursePeriods((int)$course2,(int)$evening)['faixas']===$oldRanges&&
    $schedule->readCoursePeriods((int)$course,(int)$evening)['versao']==='0','migração inclui só combinações já vinculadas, sem duplicar registros');
$lateRanges=[['numero'=>1,'inicio'=>'13:00','fim'=>'13:50']];
$schedule->saveCoursePeriods((int)$course,(int)$afternoon,['versao'=>$migrated['versao'],'faixas'=>$lateRanges],k());
$lateData=$schedule->read((int)$lateClass);
ok($lateData['faixas']===$lateRanges&&$schedule->read((int)$class)['faixas']===$periods,'alterar uma faixa preserva outros turnos do curso');
$schedule->save((int)$lateClass,array_replace($lateData,['aulas'=>[$slot]]),k());
$previousClass=$schedule->read((int)$class);
no(fn()=>$cat->edit('turmas',(int)$class,['idturno'=>$evening],k()),'turma com aulas precisa de faixas no turno de destino');
$cat->edit('turmas',(int)$class,['idturno'=>$afternoon],k());
$view=$c->withSubjects([$enrolled]);
ok($db->get('matriculas',(int)$enrolled['idmatricula'])===$enrolled&&$view[0]['horario'][0]['inicio']==='13:00'&&
    $schedule->read((int)$class)['turno']==='TARDE','troca de turno preserva a matrícula e ajusta seu horário no portal');
no(fn()=>$schedule->save((int)$class,array_replace($previousClass,['aulas'=>[]]),k()),'troca de turno invalida horário aberto antes da mudança');
ok($schedule->read((int)$class2)['faixas']===$periods&&$schedule->read((int)$lateClass)['aulas'][0]['inicio']==='13:00',
    'troca de turno não altera as aulas de outras turmas');
echo "CURRICULUM_OK\n";
