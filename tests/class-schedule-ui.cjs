const {JSDOM,VirtualConsole}=require('jsdom');
const assert=require('node:assert/strict');
const {readFileSync}=require('node:fs');
const {join}=require('node:path');

const wait=()=>new Promise(resolve=>setTimeout(resolve,30));
const source=name=>readFileSync(join(__dirname,'../assets',name),'utf8');
const click=(root,text)=>{
  const button=[...root.querySelectorAll('button')].find(node=>node.textContent===text);
  assert.ok(button,text);button.click();
};

(async()=>{
  const vc=new VirtualConsole();
  vc.on('jsdomError',error=>{throw error;});
  const dom=new JSDOM('<main id="root"></main><section data-ederp-portal="academic"></section>',
    {url:'https://school.test/portal',runScripts:'dangerously',virtualConsole:vc});
  const w=dom.window,d=w.document,calls=[];
  w.EDERP={root:'https://school.test/api/',nonce:'test',period:1,currentPeriod:1,caps:{admin:true}};
  w.HTMLDialogElement.prototype.showModal=function(){this.open=true;};
  w.HTMLDialogElement.prototype.close=function(){this.dispatchEvent(new w.Event('close'));};
  const data={
    grades_curriculares:[{idgrade:'1',idcurso:'1',nome:'Grade EF',ativo:1}],
    turma_grades:[{idvinculo:'15',idgrade:'1',idturma:'1',versao:'2'}],
    periodos_letivos:[{codperiodo:'1',codigo:'2027',descricao:'Atual'}],
    turmas:[{idturma:'1',codigo:'A',idcurso:'1',codperiodo:'1'},{idturma:'2',codigo:'B',idcurso:'1',codperiodo:'1'},
      {idturma:'3',codigo:'Outros',idcurso:'2',codperiodo:'1'}],
    turnos:[{idturno:'1',nome:'Manhã'},{idturno:'2',nome:'Tarde'}],
    cursos:[{idcurso:'1',nome:'Fundamental'},{idcurso:'2',nome:'Médio'}]
  };
  w.fetch=async(raw,options={})=>{
    const path=new URL(raw).pathname.slice(5),payload=options.body?JSON.parse(options.body):null;
    calls.push({path,payload});
    let result;
    if(path==='curriculo')result=data;
    else if(path==='curriculo/turma_grades/lote')result={incluidas:1,atualizadas:0,mantidas:1};
    else if(path==='curriculo/turmas/1/horario')result=payload?{versao:'3'}:{
      idvinculo:'15',idcurso:'1',versao:'2',turma:'Turma A',idturno:'1',turno:'Manhã',disciplinas:[{iddisciplina:'4',nome:'Matemática'}],
      faixas:[{numero:1,inicio:'08:00',fim:'08:50'}],
      aulas:[{dia_semana:1,numero:1,inicio:'08:00',fim:'08:50',iddisciplina:'4'}]
    };
    else if(path==='curriculo/cursos/1/turnos/2/faixas-aula')result=payload?{versao:'3'}:{
      idcurso:1,nome:'Fundamental',turno:'Tarde',versao:'2',faixas:[{numero:1,inicio:'08:00',fim:'08:50'}],referencias:[]
    };
    else if(path==='me/alunos')result=[{idaluno:'12',ra:'012',nome:'Estudante'}];
    else if(path==='alunos/12/matriculas')result=[
      {status:'cursando',turma:'Turma A',periodo:'2027',disciplinas:['Matemática','História'],
        horario:[{dia_semana:1,numero:1,inicio:'08:00',fim:'08:50',disciplina:'Matemática'}]},
      {status:'reservado',turma:'Turma futura',periodo:'2027',disciplinas:['Oculta']}
    ];
    else throw Error(path);
    return {ok:true,json:async()=>result};
  };
  w.eval(source('app.js'));
  w.eval(source('curriculum.js'));
  const root=d.querySelector('#root');
  await w.EDERPCurriculum.view(root,'grades_curriculares');
  click(root,'Grades das turmas');click(root,'Aplicar grade em lote');
  let dialog=d.querySelector('dialog');
  const grade=dialog.querySelector('[name=idgrade]');
  grade.value='1';grade.dispatchEvent(new w.Event('change'));
  assert.equal(dialog.querySelectorAll('[name=turmas]').length,2);
  dialog.querySelectorAll('[name=turmas]').forEach(input=>input.click());
  click(dialog,'Aplicar grade');await wait();
  assert.deepEqual(calls.find(call=>call.path.endsWith('/lote')).payload.turmas,[
    {idturma:'1',idvinculo:'15',versao:'2'},{idturma:'2',idvinculo:null,versao:null}
  ]);
  click(root,'Faixas de aula por curso e turno');
  dialog=d.querySelector('dialog');
  dialog.querySelector('[name=idcurso]').value='1';
  assert.equal(dialog.querySelector('[name=idturno]').required,true);
  dialog.querySelector('[name=idturno]').value='2';
  click(dialog,'Abrir faixas');await wait();
  dialog=d.querySelector('dialog');
  assert.match(dialog.querySelector('.erp-curriculum-editor h3').textContent,/Fundamental · Tarde/);
  click(dialog,'Adicionar faixa');
  const newSlot=dialog.querySelector('.erp-lesson-period-row:last-child');
  newSlot.querySelector('[name=inicio]').value='08:50';newSlot.querySelector('[name=fim]').value='09:40';
  click(dialog,'Salvar faixas');await wait();
  assert.deepEqual(calls.find(call=>call.path==='curriculo/cursos/1/turnos/2/faixas-aula'&&call.payload).payload,{
    versao:'2',faixas:[{numero:'1',inicio:'08:00',fim:'08:50'},{numero:'2',inicio:'08:50',fim:'09:40'}]
  });
  dialog.close();
  click(root,'Horário da turma');await wait();
  dialog=d.querySelector('dialog');
  assert.ok([...dialog.querySelectorAll('th')].some(th=>th.textContent==='Sexta-feira'));
  assert.equal(dialog.querySelector('[data-day="1"]').value,'4');
  dialog.querySelector('[data-day="2"]').value='4';
  click(dialog,'Salvar horário');await wait();
  assert.deepEqual(calls.find(call=>call.path.endsWith('/horario')&&call.payload).payload.aulas[1],{dia_semana:'2',numero:'1',iddisciplina:'4'});
  assert.match(dialog.textContent,/Horário salvo/);
  assert.deepEqual([...d.querySelectorAll('.erp-study-subjects li')].map(li=>li.textContent),['Matemática','História']);
  assert.match(d.querySelector('.erp-family-schedule tbody').textContent,/Aula 01.*08:00.*Matemática/);
  dom.window.close();
  console.log('CLASS_SCHEDULE_UI_OK');
})().catch(error=>{console.error(error);process.exit(1);});
