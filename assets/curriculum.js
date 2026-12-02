(()=>{'use strict';
const h=(t,v,c)=>{const e=document.createElement(t);if(v!==undefined)e.textContent=v;if(c)e.className=c;return e;},btn=(s,fn)=>{const b=h('button',s);b.type='button';b.onclick=fn;return b;};
const models={subtipos_disciplina:{title:'Subtipos de disciplina',pk:'idsubtipo_disciplina',fields:{idtipo_disciplina:'Tipo de disciplina',nome:'Nome do subtipo',ativo:'Situação'}},disciplinas:{title:'Disciplinas',pk:'iddisciplina',fields:{codigo:'Código',nome:'Nome',idtipo_disciplina:'Tipo de disciplina',idsubtipo_disciplina:'Subtipo (opcional)',ativo:'Situação'}},grades_curriculares:{title:'Grades curriculares',pk:'idgrade',fields:{codigo:'Código',nome:'Nome',idcurso:'Curso',ativo:'Situação'}},grade_disciplinas:{title:'Disciplinas da grade',pk:'iditem',fields:{idgrade:'Grade',iddisciplina:'Disciplina',carga_horaria:'Carga horária',ordem:'Ordem'}},turma_grades:{title:'Grades das turmas',pk:'idvinculo',fields:{idturma:'Turma',idgrade:'Grade'}},professores:{title:'Professores',pk:'idprofessor',fields:{codpessoa:'Pessoa',ativo:'Situação'}},professor_disciplinas:{title:'Disciplinas do professor',pk:'idvinculo',fields:{codperiodo:'Período letivo',idprofessor:'Professor',iddisciplina:'Disciplina'}},professor_turmas:{title:'Professores nas turmas',pk:'idatribuicao',fields:{codperiodo:'Período letivo',idturma:'Turma',iddisciplina:'Disciplina',idprofessor:'Professor'}},professor_valores_hora:{title:'Valor da hora por período e disciplina',pk:'idvalor',fields:{codperiodo:'Período letivo',idprofessor:'Professor',iddisciplina:'Disciplina',valor_hora:'Valor da hora (R$)'}}};
const sources={idsubtipo_disciplina:['subtipos_disciplina','idsubtipo_disciplina'],idtipo_disciplina:['tipos_disciplina','idtipo_disciplina'],idcurso:['cursos','idcurso'],idgrade:['grades_curriculares','idgrade'],iddisciplina:['disciplinas','iddisciplina'],idprofessor:['professores','idprofessor'],idturma:['turmas','idturma'],codperiodo:['periodos_letivos','codperiodo']};
async function api(path,d,key){const r=await fetch(EDERP.root+'curriculo'+path,{method:d?'POST':'GET',credentials:'same-origin',headers:{'X-WP-Nonce':EDERP.nonce,...(d?{'Content-Type':'application/json','Idempotency-Key':key||crypto.randomUUID()}:{})},...(d?{body:JSON.stringify(d)}:{})});const x=await r.json();if(!r.ok)throw Error(x.message||'Operação não concluída.');return x;}
async function view(root,initial='disciplinas'){let data=await api(''),current=initial,teacher=null,selectedPeriod=String(Number(EDERP.period)>0?EDERP.period:EDERP.currentPeriod||''),teacherMode=initial==='professores';root.replaceChildren();const nav=h('nav',undefined,'erp-tabs'),body=h('section'),recordHeader=h('header',undefined,'erp-student-header');recordHeader.hidden=true;root.append(recordHeader,nav,body);const back=btn('←',()=>{teacher=null;buildNav(['professores']);paint('professores');});back.className='erp-back-arrow';back.setAttribute('aria-label','Voltar aos professores');back.title='Voltar aos professores';back.hidden=true;if(teacherMode){root.prepend(back);window.EDERPBack?.place(back);}root.ederpPeriodAbort?.abort();if(teacherMode){const controller=new AbortController();root.ederpPeriodAbort=controller;window.addEventListener('ederp:period-changed',e=>{if(!root.isConnected){controller.abort();return;}selectedPeriod=String(e.detail.period||'');paint(current);},{signal:controller.signal});}const sections=initial==='subtipos_disciplina'?['subtipos_disciplina']:initial==='disciplinas'?['disciplinas','subtipos_disciplina']:initial==='grades_curriculares'?['grades_curriculares','grade_disciplinas','turma_grades']:['professores'];
const optionLabel=(key,row)=>{
 if(key==='codperiodo')return row.codigo+' — '+row.descricao;
 if(key!=='idturma')return row.nome||row.codigo;
 const period=data.periodos_letivos.find(p=>String(p.codperiodo)===String(row.codperiodo));
 const course=data.cursos.find(c=>String(c.idcurso)===String(row.idcurso));
 const shift=data.turnos?.find(t=>String(t.idturno)===String(row.idturno));
 return [row.codigo,period?.codigo,course?.nome,shift?.nome].filter(Boolean).join(' · ');
};
const valueLabel=(k,v,row)=>k==='ativo'?(Number(v)?'Ativo':'Inativo'):k==='codpessoa'?(row.nome||'—'):sources[k]?optionLabel(k,(data[sources[k][0]]||[]).find(x=>String(x[sources[k][1]])===String(v))||{nome:'—',codigo:'—',descricao:''}):String(v??'—');
function detailGrid(fields){
 const grid=h('dl',undefined,'erp-record-grid erp-record-panel');
 for(const [label,value]of fields){const item=h('div');item.append(h('dt',label),h('dd',value));grid.append(item);}
 return grid;
}
async function reload(){data=await api('');if(teacher){teacher=data.professores.find(p=>String(p.idprofessor)===String(teacher.idprofessor))||null;if(!teacher){current='professores';buildNav(['professores']);}}paint(current);}
function modal(type,row={}){row={...(teacher&&type.startsWith('professor_')?{idprofessor:teacher.idprofessor,codperiodo:selectedPeriod}:{}),...row};const m=models[type],dialog=h('dialog',undefined,'ederp erp-form-dialog erp-external-dialog'),head=h('header',undefined,'erp-modal-header'),f=h('form',undefined,'ederp-form'),msg=h('p',undefined,'erp-feedback');head.append(h('h2',(row[m.pk]?'Editar: ':'Cadastrar: ')+m.title),btn('Fechar',()=>{if(f.dataset.saving!=='1')dialog.close();}));dialog.append(head,f,msg);document.body.append(dialog);dialog.addEventListener('close',()=>dialog.remove());dialog.showModal();const inputs={};
for(const [key,label]of Object.entries(m.fields)){const l=h('label',label);let input;if(sources[key]||key==='ativo'||key==='codpessoa'){input=h('select');input.append(new Option(key==='ativo'?'Ativo':'Selecione...',key==='ativo'?'1':''));if(key==='ativo')input.append(new Option('Inativo','0'));else if(sources[key]){const [table,pk]=sources[key];for(const x of data[table]||[])input.append(new Option(optionLabel(key,x),x[pk]));}}else{input=h('input');input.type=['valor_hora','carga_horaria','ordem'].includes(key)?'number':'text';if(input.type==='number'){input.min='0';input.step=key==='ordem'?'1':'0.01';}}input.name=key;input.required=key!=='idsubtipo_disciplina';input.value=row[key]??(key==='ativo'?'1':['valor_hora','carga_horaria','ordem'].includes(key)?'0':key==='codperiodo'&&Number(EDERP.period)>0?EDERP.period:'');l.append(input);f.append(l);inputs[key]=input;if(teacher&&type.startsWith('professor_')&&['idprofessor','codperiodo'].includes(key)){input.disabled=true;l.remove();}}
if(teacher&&type.startsWith('professor_'))f.prepend(h('p',teacher.nome+' · Período '+(data.periodos_letivos.find(p=>String(p.codperiodo)===String(row.codperiodo))?.codigo||'—')));
if(inputs.codpessoa){const search=h('input');search.type='search';search.placeholder='Nome da pessoa';const tools=h('div',undefined,'ederp-tools');let page=1;async function people(){try{const r=await fetch(EDERP.root+'opcoes/pessoas?'+new URLSearchParams({search:search.value,page}),{credentials:'same-origin',headers:{'X-WP-Nonce':EDERP.nonce}});const d=await r.json();if(!r.ok)throw Error(d.message);inputs.codpessoa.replaceChildren(new Option('Selecione...',''));for(const x of d.items)inputs.codpessoa.append(new Option(x.label,x.id));if(row.codpessoa){inputs.codpessoa.append(new Option(row.nome||'Pessoa vinculada',row.codpessoa));inputs.codpessoa.value=row.codpessoa;}prev.disabled=page===1;next.disabled=!d.more;}catch(e){msg.textContent=e.message;}}const prev=btn('Anterior',()=>{if(page>1){page--;people();}}),next=btn('Próxima',()=>{page++;people();});tools.append(search,btn('Buscar pessoa',()=>{page=1;people();}),prev,next);f.prepend(tools);people();if(row.codpessoa)inputs.codpessoa.disabled=true;}
function constrain(){if(inputs.idsubtipo_disciplina)for(const o of inputs.idsubtipo_disciplina.options){const sub=data.subtipos_disciplina.find(x=>String(x.idsubtipo_disciplina)===o.value);o.hidden=!!sub&&(String(sub.idtipo_disciplina)!==inputs.idtipo_disciplina.value||!Number(sub.ativo));}if(inputs.idturma&&inputs.codperiodo)for(const o of inputs.idturma.options){const c=data.turmas.find(x=>String(x.idturma)===o.value);o.hidden=!!c&&String(c.codperiodo)!==inputs.codperiodo.value;}if(type==='turma_grades'&&inputs.idgrade&&inputs.idturma){const c=data.turmas.find(x=>String(x.idturma)===inputs.idturma.value);for(const o of inputs.idgrade.options){const g=data.grades_curriculares.find(x=>String(x.idgrade)===o.value);o.hidden=!!g&&!!c&&String(g.idcurso)!==String(c.idcurso);}}if(['professor_turmas','professor_valores_hora'].includes(type)&&inputs.idprofessor&&inputs.iddisciplina)for(const o of inputs.iddisciplina.options){const qualified=data.professor_disciplinas.some(x=>String(x.idprofessor)===inputs.idprofessor.value&&String(x.iddisciplina)===o.value&&String(x.codperiodo)===inputs.codperiodo.value);const grade=data.turma_grades.find(x=>String(x.idturma)===inputs.idturma?.value);const offered=type!=='professor_turmas'||!!grade&&data.grade_disciplinas.some(x=>String(x.idgrade)===String(grade.idgrade)&&String(x.iddisciplina)===o.value);o.hidden=!!o.value&&(!qualified||!offered);}}
for(const key of ['codperiodo','idturma','idprofessor','idtipo_disciplina'])if(inputs[key])inputs[key].addEventListener('change',()=>{if(key==='idtipo_disciplina'&&inputs.idsubtipo_disciplina)inputs.idsubtipo_disciplina.value='';if(key==='codperiodo'){if(inputs.idturma)inputs.idturma.value='';if(inputs.iddisciplina&&type.startsWith('professor_'))inputs.iddisciplina.value='';}if(key==='idprofessor'&&inputs.iddisciplina)inputs.iddisciplina.value='';constrain();});constrain();
const save=h('button','Salvar');save.type='submit';f.append(save);f.onsubmit=async e=>{e.preventDefault();if(!f.reportValidity()||f.dataset.saving==='1')return;f.dataset.saving='1';save.disabled=true;try{const payload=Object.fromEntries(Object.entries(inputs).map(([k,i])=>[k,i.value]));if(row[m.pk]){payload[m.pk]=row[m.pk];payload.versao=row.versao;}await api('/'+type,payload);dialog.close();await reload();}catch(e){msg.textContent=e.message;}finally{f.dataset.saving='0';save.disabled=false;}};}
function paint(type){current=type;back.hidden=!teacher;nav.querySelectorAll('button[data-type]').forEach(b=>b.classList.toggle('active',b.dataset.type===type));const m=models[type];body.replaceChildren();if(teacherMode){recordHeader.replaceChildren();recordHeader.hidden=!teacher;if(teacher){const name=teacher.nome||'Professor',avatar=h('div',name.split(' ').filter(Boolean).map(x=>x[0]).slice(0,2).join(''),'erp-avatar'),title=h('div');if(teacher.foto_url){const img=h('img');img.src=teacher.foto_url;img.alt=name;img.width=64;img.height=64;avatar.replaceChildren(img);}title.append(h('h1',name),h('p','Professor · '+(Number(teacher.ativo)?'Ativo':'Inativo')));recordHeader.append(avatar,title);}else body.append(h('h1','Professores'));}if(!(teacherMode&&!teacher&&type==='professores'))body.append(h('h2',teacherMode&&type==='professores'?'Dados do professor':m.title));if(teacher&&type==='professores'){const card=h('section',undefined,'ederp-card');card.append(detailGrid([['E-mail',teacher.email||'Não informado'],['Data de nascimento',teacher.data_nascimento?String(teacher.data_nascimento).slice(0,10).split('-').reverse().join('/'):'Não informado'],['Usuário',teacher.usuario||'Conta pendente']]));if(EDERP.caps.admin)card.append(btn('Excluir',async()=>{if(!confirm('Excluir este professor? Vínculos dependentes impedem a exclusão.'))return;try{await api('/professores/'+teacher.idprofessor+'/excluir',{versao:teacher.versao});await reload();}catch(e){card.append(h('p',e.message,'erp-feedback error'));}}));body.append(card);return;}if(type==='professor_valores_hora')body.append(h('p','O valor pertence ao professor, disciplina e período selecionados. Alterações não mudam os valores de outros períodos. Cálculos de centro de custo serão desenvolvidos futuramente.'));if(EDERP.caps.admin){const create=btn(teacher&&type==='professores'?'Editar cadastro':'Cadastrar',()=>modal(type,teacher&&type==='professores'?teacher:{}));create.disabled=!!teacher&&type.startsWith('professor_')&&!selectedPeriod;const tools=h('div',undefined,'ederp-tools');tools.append(create);if(type==='turma_grades')tools.append(btn('Aplicar grade em lote',bulkGrade),btn('Faixas de aula por curso e turno',chooseCoursePeriods));body.append(tools);}const list=h('div',undefined,'erp-curriculum-list');let rows=(data[type]||[]).filter(r=>!teacher||String(r.idprofessor)===String(teacher.idprofessor));if(teacher){body.append(list);renderRows(type==='professores'?'':selectedPeriod||'none');}else if(['turma_grades','professor_turmas','professor_valores_hora'].includes(type)){const l=h('label','Período letivo'),s=h('select');s.append(new Option('Todos os períodos',''));for(const p of data.periodos_letivos)s.append(new Option(p.codigo+' — '+p.descricao,p.codperiodo));s.value=Number(EDERP.period)>0?String(EDERP.period):'';l.append(s);body.append(l);s.onchange=()=>renderRows(s.value);body.append(list);renderRows(s.value);}else{body.append(list);renderRows('');}
function renderRows(period){list.replaceChildren();const filtered=rows.filter(r=>!period||(type==='turma_grades'?String(data.turmas.find(t=>String(t.idturma)===String(r.idturma))?.codperiodo):String(r.codperiodo))===period);if(teacherMode&&!teacher&&type==='professores'){
 if(!filtered.length){list.append(h('p','Nenhum professor cadastrado.'));return;}
 const table=h('table',undefined,'erp-teachers-table'),thead=h('thead'),hr=h('tr'),tbody=h('tbody');for(const label of ['Pessoa','Situação','Ações'])hr.append(h('th',label));thead.append(hr);table.append(thead,tbody);
 for(const r of filtered){const tr=h('tr'),person=h('td',r.nome||'—'),status=h('td',Number(r.ativo)?'Ativo':'Inativo'),actions=h('td'),tools=h('div',undefined,'ederp-tools erp-teacher-actions');person.dataset.label='Pessoa';status.dataset.label='Situação';actions.dataset.label='Ações';tools.append(btn('Abrir ficha',()=>{teacher=r;buildNav(['professores','professor_disciplinas','professor_turmas','professor_valores_hora']);paint('professores');}));if(EDERP.caps.admin)tools.append(btn('Editar',()=>modal(type,r)),btn('Excluir',async()=>{if(!confirm('Excluir este professor? Vínculos dependentes impedem a exclusão.'))return;try{await api('/'+type+'/'+r.idprofessor+'/excluir',{versao:r.versao});await reload();}catch(e){actions.append(h('p',e.message,'erp-feedback error'));}}));actions.append(tools);tr.append(person,status,actions);tbody.append(tr);}list.append(table);return;
}for(const r of filtered){const c=h('section',undefined,'ederp-card');c.append(detailGrid(Object.entries(m.fields).map(([key,label])=>[label,valueLabel(key,r[key],r)])));if(teacherMode&&!teacher&&type==='professores')c.append(btn('Abrir ficha',()=>{teacher=r;buildNav(['professores','professor_disciplinas','professor_turmas','professor_valores_hora']);paint('professores');}));if(EDERP.caps.admin){const tools=h('div',undefined,'ederp-tools');tools.append(btn('Editar',()=>modal(type,r)),btn('Excluir',async()=>{if(!confirm('Excluir este cadastro? Vínculos dependentes impedem a exclusão.'))return;try{await api('/'+type+'/'+r[m.pk]+'/excluir',{versao:r.versao});await reload();}catch(e){c.append(h('p',e.message,'erp-feedback error'));}}));c.append(tools);}if(type==='turma_grades'){const viewSchedule=btn('Horário da turma',()=>schedule(r));viewSchedule.className='erp-secondary';const tools=c.querySelector('.ederp-tools')||c.appendChild(h('div',undefined,'ederp-tools'));tools.append(viewSchedule);}list.append(c);}if(!filtered.length)list.append(h('p','Nenhum cadastro neste filtro.'));}}
function editor(title,wide=false){
 const dialog=h('dialog',undefined,'ederp erp-form-dialog erp-external-dialog erp-curriculum-dialog'+(wide?' erp-schedule-dialog':'')),header=h('header',undefined,'erp-modal-header');
 const heading=h('h2',title),form=h('form',undefined,'erp-curriculum-editor'),status=h('p','','erp-feedback'),opener=document.activeElement;
 heading.id='erp-curriculum-'+crypto.randomUUID();dialog.setAttribute('aria-labelledby',heading.id);
 status.setAttribute('role','status');
 const close=btn('Fechar',()=>{if(form.dataset.saving!=='1')dialog.close();});close.className='erp-secondary';
 header.append(heading,close);dialog.append(header,form,status);document.body.append(dialog);
 dialog.addEventListener('cancel',event=>{if(form.dataset.saving==='1')event.preventDefault();});
 dialog.addEventListener('close',()=>{dialog.remove();if(opener?.isConnected)opener.focus();},{once:true});
 dialog.showModal();return {dialog,form,status,close};
}
function submitEditor(editor,path,payload,done){
 let prior=null,key=null;
 editor.form.onsubmit=async event=>{
  event.preventDefault();
  if(editor.form.dataset.saving==='1'||!editor.form.reportValidity())return;
  const fields=[...editor.form.querySelectorAll('input,select,button')],allowed=fields.filter(field=>!field.disabled);
  try{
   const body=payload(),mark=JSON.stringify(body);
   if(mark!==prior){prior=mark;key=crypto.randomUUID();}
   editor.form.dataset.saving='1';
   allowed.forEach(field=>field.disabled=true);editor.close.disabled=true;
   editor.status.className='erp-feedback';editor.status.textContent='Salvando…';
   await done(await api(path,body,key));
  }catch(error){editor.status.className='erp-feedback error';editor.status.textContent=error.message;}
  finally{
   editor.form.dataset.saving='0';allowed.forEach(field=>field.disabled=false);editor.close.disabled=false;
  }
 };
}
function bulkGrade(){
 const m=editor('Aplicar grade em lote'),grade=h('select'),period=h('select'),choices=h('fieldset',undefined,'erp-class-picker'),options=h('div');
 const labelGrade=h('label','Grade curricular'),labelPeriod=h('label','Período letivo'),filters=h('div',undefined,'erp-curriculum-filters');
 grade.name='idgrade';grade.required=true;grade.append(new Option('Selecione a grade',''));
 for(const row of data.grades_curriculares.filter(row=>Number(row.ativo??1)))grade.append(new Option(row.nome,row.idgrade));
 period.name='codperiodo';period.append(new Option('Todos os períodos',''),...data.periodos_letivos.map(row=>new Option(row.codigo+' · '+row.descricao,row.codperiodo)));
 period.value=Number(EDERP.period)>0?String(EDERP.period):String(EDERP.currentPeriod||'');
 labelGrade.append(grade);labelPeriod.append(period);filters.append(labelGrade,labelPeriod);
 const selectAll=h('input');selectAll.type='checkbox';
 const allLabel=h('label',undefined,'ederp-check');allLabel.append(selectAll,h('span','Selecionar turmas exibidas'));
 const apply=h('button','Aplicar grade');apply.type='submit';
 choices.append(h('legend','Turmas'),allLabel,options);
 m.form.append(filters,choices,h('p','Confirme as turmas marcadas. Se uma delas já tiver outra grade, ela será substituída.'),apply);
 const links=new Map(data.turma_grades.map(row=>[String(row.idturma),row]));
 function sync(){
  const list=[...options.querySelectorAll('input')],selected=list.filter(input=>input.checked);
  apply.disabled=!selected.length;selectAll.disabled=!list.length;
  selectAll.checked=!!list.length&&list.length===selected.length;
  selectAll.indeterminate=selected.length>0&&selected.length<list.length;
 }
 function paint(){
  options.replaceChildren();
  const chosen=data.grades_curriculares.find(row=>String(row.idgrade)===grade.value);
  const list=chosen?data.turmas.filter(row=>String(row.idcurso)===String(chosen.idcurso)&&(!period.value||String(row.codperiodo)===period.value))
   .sort((a,b)=>optionLabel('idturma',a).localeCompare(optionLabel('idturma',b),'pt-BR',{numeric:true})):[];
  for(const turma of list){
   const label=h('label',undefined,'ederp-check'),input=h('input'),name=h('span',optionLabel('idturma',turma));
   input.type='checkbox';input.value=turma.idturma;input.name='turmas';
   const linked=links.get(String(turma.idturma));
   if(linked)name.append(h('small','Grade atual · '+valueLabel('idgrade',linked.idgrade,linked)));
   label.append(input,name);options.append(label);
  }
  if(!list.length)options.append(h('p',chosen?'Nenhuma turma deste curso no período selecionado.':'Selecione uma grade para listar as turmas do curso.'));
  sync();
 }
 selectAll.onchange=()=>{for(const input of options.querySelectorAll('input'))input.checked=selectAll.checked;sync();};
 options.onchange=sync;grade.onchange=period.onchange=paint;paint();
 submitEditor(m,'/turma_grades/lote',()=>({
  idgrade:grade.value,turmas:[...options.querySelectorAll('input:checked')].map(input=>{
   const link=links.get(input.value);
   return {idturma:input.value,idvinculo:link?.idvinculo??null,versao:link?.versao??null};
  })
 }),async result=>{
  m.dialog.close();await reload();
  const message=h('p',result.incluidas+' vinculada(s) · '+result.atualizadas+' atualizada(s) · '+result.mantidas+' mantida(s).','erp-feedback');
  message.setAttribute('role','status');body.prepend(message);
 });
}
async function schedule(classLink){
 const m=editor('Horário da turma',true),id=classLink.idturma,path='/turmas/'+id+'/horario',canEdit=!!EDERP.caps.admin;
 m.status.textContent='Carregando horário…';
 try{
  const current=await api(path);
  if(!m.dialog.isConnected)return;
  m.status.textContent='';
  m.form.append(h('h3',current.turma+' · '+current.turno));
  if(!current.faixas.length){
   m.form.append(h('p','Cadastre as faixas de aula deste curso e turno para distribuir as disciplinas na semana.'));
   if(canEdit)m.form.append(btn('Faixas de aula por curso e turno',()=>{m.dialog.close();editPeriods(current.idcurso,current.idturno);}));
   return;
  }
  const days=['Segunda-feira','Terça-feira','Quarta-feira','Quinta-feira','Sexta-feira','Sábado','Domingo'];
  const scroll=h('div',undefined,'erp-schedule-scroll'),table=h('table',undefined,'erp-schedule-table');
  scroll.tabIndex=0;scroll.setAttribute('role','region');scroll.setAttribute('aria-label','Horário semanal da turma');
  const head=h('thead'),titles=h('tr'),rows=h('tbody');
  for(const title of ['Aula e horário',...days]){
   const th=h('th',title);th.scope='col';titles.append(th);
  }
  head.append(titles);table.append(head,rows);scroll.append(table);m.form.append(scroll);
  const entries=new Map(current.aulas.map(lesson=>[lesson.numero+'-'+lesson.dia_semana,String(lesson.iddisciplina)]));
  for(const slot of current.faixas){
   const tr=h('tr'),times=h('th'),label='Aula '+String(slot.numero).padStart(2,'0');
   tr.dataset.number=slot.numero;times.scope='row';
   times.append(h('strong',label),h('small',slot.inicio+' – '+slot.fim));
   tr.append(times);
   days.forEach((day,index)=>{
    const cell=h('td'),selected=entries.get(slot.numero+'-'+(index+1));
    if(canEdit){
     const input=h('select');
     input.dataset.day=index+1;input.setAttribute('aria-label',day+' · '+label);
     input.append(new Option('Sem aula',''),...current.disciplinas.map(subject=>new Option(subject.nome,subject.iddisciplina)));
     input.value=selected||'';cell.append(input);
    }else cell.textContent=current.disciplinas.find(subject=>String(subject.iddisciplina)===selected)?.nome||'—';
    tr.append(cell);
   });
   rows.append(tr);
  }
  if(!canEdit)return;
  const save=h('button','Salvar horário');save.type='submit';m.form.append(save);
  submitEditor(m,path,()=>{
   const aulas=[];
   for(const row of rows.rows){
    for(const cell of row.querySelectorAll('select[data-day]')){
     if(cell.value)aulas.push({dia_semana:cell.dataset.day,numero:row.dataset.number,iddisciplina:cell.value});
    }
   }
   return {idvinculo:current.idvinculo,versao:current.versao,aulas};
  },result=>{
   current.versao=result.versao;
   const linked=data.turma_grades.find(row=>String(row.idvinculo)===String(current.idvinculo));
   if(linked)linked.versao=result.versao;
   m.status.textContent='Horário salvo.';
  });
 }catch(error){m.status.textContent=error.message;m.status.className='erp-feedback error';}
}
function chooseCoursePeriods(){
 const m=editor('Faixas de aula por curso e turno'),fields=h('div',undefined,'erp-period-filters');
 const courseLabel=h('label','Curso'),course=h('select'),shiftLabel=h('label','Turno'),shift=h('select');
 const open=h('button','Abrir faixas');
 course.name='idcurso';shift.name='idturno';course.required=shift.required=true;open.type='submit';
 const byName=(a,b)=>a.nome.localeCompare(b.nome,'pt-BR');
 course.append(new Option('Selecione o curso',''),...[...data.cursos].sort(byName).map(row=>new Option(row.nome,row.idcurso)));
 shift.append(new Option('Selecione o turno',''),...[...(data.turnos||[])].sort(byName).map(row=>new Option(
  row.nome+(Number(row.ativo??1)?'':' (inativo)'),row.idturno)));
 courseLabel.append(course);shiftLabel.append(shift);fields.append(courseLabel,shiftLabel);m.form.append(fields,open);
 m.form.onsubmit=event=>{
  event.preventDefault();
  if(!m.form.reportValidity())return;
  m.dialog.close();editPeriods(course.value,shift.value);
 };
}
async function editPeriods(course,shift){
 const m=editor('Faixas de aula por curso e turno'),path='/cursos/'+course+'/turnos/'+shift+'/faixas-aula';
 m.status.textContent='Carregando faixas…';
 try{
  const current=await api(path);
  if(!m.dialog.isConnected)return;
  m.status.textContent='';m.form.append(h('h3',current.nome+' · '+current.turno),h('p','As faixas valem para as turmas deste curso e turno em todos os períodos letivos.'));
  const rows=h('div',undefined,'erp-lesson-periods');
  function addRow(slot={}){
   const row=h('div',undefined,'erp-lesson-period-row');
   for(const [key,label,type] of [['numero','Nº da aula','number'],['inicio','Início','time'],['fim','Fim','time']]){
    const field=h('label',label),input=h('input');
    input.name=key;input.type=type;input.required=true;input.value=slot[key]??'';
    if(type==='number'){input.min=1;input.max=999;input.step=1;}
    field.append(input);row.append(field);
   }
   const remove=btn('Remover faixa',()=>row.remove());remove.className='erp-secondary';
   row.append(remove);rows.append(row);
  }
  if(current.referencias?.length){
   const label=h('label','Copiar faixas existentes'),from=h('select');
   from.append(new Option('Selecione uma referência',''),...current.referencias.map((row,index)=>new Option(row.turma,String(index))));
   label.append(from);m.form.append(h('p','Use um cadastro anterior como referência ou preencha as faixas deste turno.'),label);
   from.onchange=()=>{
    if(from.value==='')return;
    rows.replaceChildren();
    current.referencias[Number(from.value)].faixas.forEach(addRow);
   };
  }
  current.faixas.forEach(addRow);
  const tools=h('div',undefined,'ederp-tools'),save=h('button','Salvar faixas');
  const plus=btn('Adicionar faixa',()=>{
   const values=[...rows.querySelectorAll('[name=numero]')].map(input=>Number(input.value));
   addRow({numero:Math.max(0,...values)+1});
  });
  plus.className='erp-secondary';save.type='submit';tools.append(plus,save);m.form.append(rows,tools);
  if(!rows.childElementCount)plus.click();
  submitEditor(m,path,()=>({
   versao:current.versao,faixas:[...rows.children].map(row=>
    Object.fromEntries([...row.querySelectorAll('input')].map(input=>[input.name,input.value])))
  }),async result=>{
   current.versao=result.versao;
   await reload();
   m.status.textContent='Faixas salvas para as turmas deste curso e turno.';
  });
 }catch(error){m.status.textContent=error.message;m.status.className='erp-feedback error';}
}
function buildNav(types){nav.ederpTabs?.destroy();nav.replaceChildren();nav.hidden=teacherMode&&!teacher;nav.style.display=nav.hidden?'none':'';if(nav.hidden)return;for(const type of types){const b=btn(type==='professores'&&teacher?'Dados do professor':models[type].title,()=>paint(type));b.dataset.type=type;b.dataset.tab=type;b.className='erp-secondary';nav.append(b);}if(teacherMode&&teacher)nav.ederpTabs=window.EDERPResponsiveTabs?.mount(nav);}buildNav(sections);paint(initial);}
window.EDERPCurriculum={view};})();
