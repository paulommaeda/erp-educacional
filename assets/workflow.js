(() => {
  'use strict';
  let root=document.querySelector('[data-erp-screen], [data-erp-contracts]');if(!root)return;
  const screen=root.dataset.erpScreen,caps=EDERP.caps||{};if(['importacao','exportacao','requerimentos'].includes(screen))return;
  const h=(tag,text,cls)=>{const x=document.createElement(tag);if(text!==undefined)x.textContent=text;if(cls)x.className=cls;return x;};
  const key=()=>crypto.randomUUID?.()||Array.from(crypto.getRandomValues(new Uint8Array(24)),n=>n.toString(16).padStart(2,'0')).join('');
  const button=(text,fn,secondary=false)=>{const b=h('button',text,secondary?'erp-secondary':'');b.type='button';b.addEventListener('click',fn);return b;};
  const url=(page,params={})=>{const u=new URL(EDERP.front?EDERP.portal:EDERP.admin,location.href);u.searchParams.delete('aluno');u.searchParams.delete('aba');u.searchParams.set(EDERP.front?'erp_tela':'page',EDERP.front?page:'ederp-'+page);Object.entries(params).forEach(([k,v])=>u.searchParams.set(k,String(v)));return u.href;};
  const link=(text,page,params={})=>{const a=h('a',text,'erp-link-button');a.href=url(page,params);return a;};
  const studentName=(name,row)=>window.EDERPRecordLinks?.student(row.idaluno,name)??name;
  const isAee=row=>String(row.tipo_aluno??'').trim().toUpperCase()==='AEE';
  const studentTypes=[['REGULAR','Regular'],['AEE','AEE']];
  function backLink(label,page,params={}){const a=link('←',page,params);a.className='erp-back-arrow';a.setAttribute('aria-label',label);a.title=label;return a;}
  const params=new URLSearchParams(location.search),studentId=root.hasAttribute('data-erp-contracts')?null:params.get('aluno');
  const date=s=>s?s.slice(0,10).split('-').reverse().join('/'):'—';
  function enrollmentBadge(status){const tone=({reservado:'warning',aguardando_turma:'warning',cursando:'success',ativa:'success',aprovado:'success',cancelada:'danger',cancelado:'danger',reprovado:'attention',transferencia_externa:'info'})[status]||'neutral';const badge=h('span',statusLabel(status),'erp-enrollment-badge '+tone);return badge;}
  function enrollmentCode(code,row,name){const value=h('span',code||row[name]||'—','erp-enrollment-code');if(row[name]){value.title=row[name];value.setAttribute('aria-label',(code?code+' — ':'')+row[name]);}return value;}
  const statusLabel=s=>({aguardando_turma:'Aguardando turma',ativa:'Ativa (legado)',reservado:'Reservado',cursando:'Cursando',transferencia_externa:'Transferência externa',aprovado:'Aprovado',reprovado:'Reprovado',cancelada:'Cancelada',matriculado:'Matriculado',encerrado:'Encerrado',aberto:'Aberto'}[s]||s);
  async function api(path,data,idempotency){const res=await fetch(EDERP.root+path,{method:data?'POST':'GET',credentials:'same-origin',cache:'no-store',headers:{'X-WP-Nonce':EDERP.nonce,...(data?{'Content-Type':'application/json','Idempotency-Key':idempotency}:{})},...(data?{body:JSON.stringify(data)}:{})});let body;try{body=await res.json();}catch{throw Error('O servidor não respondeu como esperado. Tente novamente.');}if(!res.ok){const e=Error(body.message||'Não foi possível concluir.');e.code=body.code;throw e;}return body;}
  function message(text,error=false){const p=h('p',text,error?'erp-feedback error':'erp-feedback');p.setAttribute('role',error?'alert':'status');return p;}
  function card(title,subtitle){const c=h('section',undefined,'ederp-card');if(title)c.append(h('h2',title));if(subtitle)c.append(h('p',subtitle,'erp-muted'));return c;}
  function input(name,label,type='text',value='',required=true){const l=h('label',label),i=h(type==='textarea'?'textarea':'input');if(type!=='textarea')i.type=type;i.name=name;i.value=value??'';i.required=required;if(type==='number'){i.min='1';i.step='1';}l.append(i);return {node:l,input:i};}
  function select(name,label,options,value){const l=h('label',label),s=h('select');s.name=name;s.required=true;options.forEach(([v,t])=>{const o=h('option',t);o.value=v;s.append(o);});if(value!==undefined)s.value=value;l.append(s);return {node:l,input:s};}
  function checkbox(name,label,checked=false){const l=h('label',undefined,'ederp-check'),i=h('input');i.type='checkbox';i.name=name;i.checked=checked;l.append(i,h('span',label));return {node:l,input:i};}
  function dataOf(f){if(f.dataset.destinationLoading==='1')throw Error('Aguarde carregar o próximo período.');const target=f.querySelector('[name=idturma_proxima]:disabled, [name=codperiodo_proximo]:disabled');if(target?.disabled)throw Error('Aguarde carregar a próxima turma antes de salvar.');const d={};for(const [k,v] of new FormData(f)){if(k.startsWith('extra__')){d.campos_adicionais??={};d.campos_adicionais[k.slice(7)]=v;}else d[k]=v;}return d;}
  function money(raw){let s=String(raw||'').trim();if(s.includes(',')){s=s.replaceAll('.','').replace(',','.');}return s;}
  function bind(f,path,body,onSuccess,label='Salvar'){
    window.EDERPModal.defer(f);
    const feedback=message(''),submit=h('button',label);submit.type='submit';f.append(submit,feedback);let lastBody='',lastKey='';
    f.addEventListener('submit',async e=>{e.preventDefault();if(!f.reportValidity())return;submit.disabled=true;f.dataset.saving='1';feedback.className='erp-feedback';feedback.textContent='Salvando...';
      try{const data=body();const signature=JSON.stringify(data);if(signature!==lastBody){lastBody=signature;lastKey=key();}const result=await api(typeof path==='function'?path():path,data,lastKey);feedback.textContent='Salvo com sucesso.';window.EDERPModal.success(f);await onSuccess(result);}
      catch(e){feedback.className='erp-feedback error';feedback.textContent=e.message;if(e.code==='erp_username_required'){const i=f.querySelector('[name=user_login]');if(i){i.parentElement.hidden=false;i.required=true;i.focus();}}}finally{submit.disabled=false;f.dataset.saving='0';}});return {feedback,submit};
  }
  // Searchable, paginated native select: no IDs are presented or typed by users.
  function picker(name,label,type,filters={},chosen=null){
    const node=h('div',undefined,'erp-picker'),searchLabel=h('label','Buscar '+label.toLowerCase()),q=h('input');q.type='search';q.placeholder='Digite parte do nome';searchLabel.append(q);
    const l=h('label',label),s=h('select');s.name=name;s.required=true;l.append(s);const nav=h('div',undefined,'erp-picker-nav'),note=h('small',''),more=button('Mais resultados',()=>{page++;load(true);},true),prev=button('Voltar ao início',()=>{page=1;load(false);},true);
    nav.append(prev,more);if(type==='pessoas'||type==='alunos')node.append(searchLabel);node.append(l,note,nav);let page=1,timer,serial=0,current=chosen,loading=false;
    const initial=()=>{s.replaceChildren();const o=h('option','Selecione...');o.value='';s.append(o);if(current){const c=h('option',current.label);c.value=current.id;s.append(c);s.value=current.id;}};
    if(type==='periodos_letivos'&&name==='codperiodo'&&!current&&Number(EDERP.period)>0)current={id:String(EDERP.period),label:'Período configurado'};
    initial();
    async function load(append=false){const turn=++serial;loading=true;s.disabled=true;more.disabled=true;note.textContent='Buscando...';try{
      const extra=typeof filters==='function'?filters():filters;
      if(['turmas','planos_pagamento'].includes(type)&&!extra.codperiodo){s.replaceChildren(new Option('Selecione primeiro o período',''));note.textContent='Escolha o período para carregar as opções.';return;}
      const query=new URLSearchParams({...extra,search:q.value,page});const result=await api('opcoes/'+type+'?'+query);if(turn!==serial)return;
      if(!append)initial();const known=new Set([...s.options].map(o=>o.value));for(const item of result.items){const existing=[...s.options].find(o=>o.value===String(item.id));if(existing)existing.textContent=item.label;if(!known.has(String(item.id))){const o=h('option',item.label);o.value=item.id;s.append(o);}}
      note.textContent=result.items.length?'Selecione o cadastro correspondente.':(type==='pessoas'?'Nenhum resultado. Cadastre a pessoa ou ajuste a busca.':'Nenhuma opção disponível para esta seleção.');more.hidden=!result.more;prev.hidden=page===1;
    }catch(e){if(turn===serial)note.textContent=e.message;}finally{if(turn===serial){loading=false;s.disabled=false;more.disabled=false;}}}
    q.addEventListener('input',()=>{clearTimeout(timer);serial++;current=null;s.value='';s.dispatchEvent(new Event('change'));timer=setTimeout(()=>{page=1;load(false);},250);});
    s.addEventListener('change',()=>{current=s.value?{id:s.value,label:s.selectedOptions[0].textContent}:null;});
    load();return {node,input:s,value:()=>{if(loading||!s.value)throw Error('Selecione '+label.toLowerCase()+'.');return s.value;},label:()=>s.selectedOptions[0]?.textContent||'',set:(id,label)=>{current={id:String(id),label};initial();},refresh:()=>load(),reload:()=>{current=null;page=1;s.value='';s.dispatchEvent(new Event('change'));load();}};
  }
  function personFields(f,p={}){[['nome','Nome completo','text',true],['cpf','CPF (opcional)','text',false],['data_nascimento','Data de nascimento','date',true],['email','E-mail','email',true],['telefone','Telefone / WhatsApp','tel',false]].forEach(([k,l,t,req])=>f.append(input(k,l,t,p[k]||'',req).node));window.EDERPFields?.attach(f,p);}
  function personForm(container,done,person=null){const f=h('form',undefined,'ederp-form');personFields(f,person||{});const login=input('user_login','Escolha um nome de usuário disponível','text','',false);login.node.hidden=true;f.append(login.node);if(person){f.append(select('ativo','Situação',[['1','Ativa'],['0','Inativa']],String(person.ativo)).node);f.append(h('p','Editar o nascimento não altera a senha já criada.'));}else f.append(h('p','A conta será criada com login nome.sobrenome e senha aleatória. O convite só será enviado quando você selecionar a conta na tela Usuários e acessos.'));container.append(f);bind(f,person?'pessoas/'+person.codpessoa:'cadastros/pessoas',()=>({...dataOf(f),...(person?{versao:person.versao}:{})}),r=>done(r,dataOf(f)),person?'Salvar dados':'Cadastrar pessoa');}
  const roleLabel=r=>({erp_professor:'Professor',erp_pessoa:'Pessoa',erp_aluno:'Aluno',erp_responsavel_academico:'Responsável acadêmico',erp_responsavel_financeiro:'Responsável financeiro',administrator:'Administrador'}[r]||r);
  function steps(active){const ol=h('ol',undefined,'erp-steps');['Cadastro','Responsáveis','Período letivo','Turma'].forEach((t,i)=>{const li=h('li',`${i+1}. ${t}`,i===active?'current':i<active?'done':'');if(i===active)li.setAttribute('aria-current','step');ol.append(li);});return ol;}
  function table(rows,cols,actions,rowClass){
    const wrap=h('div',undefined,'ederp-table-wrap');
    if(!rows.length){wrap.append(h('p','Nenhum registro cadastrado.'));return wrap;}
    const t=h('table',undefined,'journey-cards'),thead=h('thead'),heading=h('tr'),body=h('tbody');
    cols.forEach(([,label])=>heading.append(h('th',label)));
    if(actions)heading.append(h('th','Ações'));
    thead.append(heading);t.append(thead,body);wrap.append(t);
    for(const row of rows){
      const tr=h('tr',undefined,rowClass?.(row));
      for(const [name,label,format] of cols){
        const value=format?format(row[name],row):row[name]??'—',cell=h('td');
        if(value instanceof Node)cell.append(value);else cell.textContent=value;
        cell.dataset.label=label;
        if(!(value instanceof Node)&&name==='status'&&window.EDERPFinancialStatus?.labels[row[name]]){
          const status=window.EDERPFinancialStatus;
          cell.replaceChildren(row.educbank&&status.indicators?status.indicators(row):status.badge(row[name]));
        }
        tr.append(cell);
      }
      if(actions){const td=h('td');td.dataset.label='Ações';td.append(...actions(row));tr.append(td);}
      body.append(tr);
    }
    return wrap;
  }
  function directory(container,endpoint,cols,actions,rowClass){let page=1;const tools=h('form',undefined,'ederp-tools'),q=input('search',endpoint.includes('alunos')?'Pesquisar por nome ou RA':'Pesquisar por nome ou descrição','search','',false),b=h('button','Pesquisar');b.type='submit';tools.append(q.node,b);const results=h('div'),nav=h('div',undefined,'ederp-tools'),info=h('span'),prev=button('Anterior',()=>{page--;load();},true),next=button('Próxima',()=>{page++;load();},true);nav.append(prev,info,next);container.append(tools,results,nav);
    let course=null,request=0;if(endpoint==='cadastros/turmas'){course=picker('filtro_curso','Filtrar por curso','cursos');course.input.required=false;tools.prepend(course.node);course.input.addEventListener('change',()=>{page=1;load();});tools.append(button('Todos os cursos',()=>{course.set('','Selecione...');page=1;load();},true));}
    const type=endpoint.startsWith('cadastros/')?endpoint.split('/')[1]:(endpoint==='secretaria/alunos'?'alunos':null);
    const canDelete=!!(caps.admin&&type);
    const rowActions=canDelete?row=>[...(actions?.(row)||[]),removeButton(type,row,load)]:actions;
    async function load(){const turn=++request;results.replaceChildren(message('Carregando...'));try{const d=await api(endpoint+'?page='+page+'&search='+encodeURIComponent(q.input.value)+'&codperiodo='+encodeURIComponent(EDERP.period||'todos')+(course?'&idcurso='+encodeURIComponent(course.input.value):''));if(turn!==request)return;results.replaceChildren(table(d.items,cols,rowActions,rowClass));info.textContent=`Página ${page} · ${d.total} registros`;prev.disabled=page===1;next.disabled=page*20>=d.total;}catch(e){if(turn===request)results.replaceChildren(message(e.message,true));}}
    tools.addEventListener('submit',e=>{e.preventDefault();page=1;load();});load();return load;
  }
  function personModal(person,done){
    const opener=document.activeElement,dialog=h('dialog',undefined,'erp-person-dialog'),header=h('div',undefined,'erp-person-header'),title=h('h2',person?'Editar pessoa':'Cadastrar nova pessoa');title.id='erp-person-title';dialog.setAttribute('aria-labelledby',title.id);
    const close=()=>{if(dialog.querySelector('button[type=submit]')?.disabled)return;dialog.close();};header.append(title,button('Fechar',close,true));const content=h('div');dialog.append(header,content);root.append(dialog);
    personForm(content,async(r,d)=>{dialog.close();await done(r,d);},person);
    const f=content.querySelector('form');f.noValidate=true;const panels=[],names=['Identificação','Informações pessoais','Endereço','Outros e foto'],progress=h('ol',undefined,'erp-person-steps');
    for(let i=0;i<4;i++){const p=h('section',undefined,'erp-person-step');p.setAttribute('aria-label',names[i]);panels.push(p);const item=h('li');if(person){const tab=button(names[i],()=>show(i,false),true);tab.id='erp-person-tab-'+i;tab.setAttribute('role','tab');tab.setAttribute('aria-controls','erp-person-panel-'+i);p.id='erp-person-panel-'+i;p.setAttribute('role','tabpanel');p.setAttribute('aria-labelledby',tab.id);tab.addEventListener('keydown',e=>{let next;if(e.key==='ArrowRight')next=(i+1)%4;else if(e.key==='ArrowLeft')next=(i+3)%4;else if(e.key==='Home')next=0;else if(e.key==='End')next=3;else return;e.preventDefault();show(next,false);progress.querySelectorAll('button')[next].focus();});item.setAttribute('role','presentation');item.append(tab);}else item.textContent=names[i];progress.append(item);}
    if(person){progress.setAttribute('role','tablist');progress.setAttribute('aria-label','Dados da pessoa');progress.classList.add('erp-person-tabs');}
    const fields=[...f.children];for(const el of fields){if(el.tagName==='LABEL'&&!el.querySelector('[name=user_login],[name=ativo]'))panels[0].append(el);else if(el.tagName==='FIELDSET'){const i=el.querySelector('[name=rg]')?1:el.querySelector('[name=rua]')?2:3;panels[i].append(el);}else if(el.querySelector?.('[name=ativo]')||(el.tagName==='P'&&!el.classList.contains('erp-feedback')))panels[3].append(el);}
    const submit=f.querySelector('button[type=submit]'),nav=h('div',undefined,'erp-person-nav');let step=0;
    function show(i,focus=true){step=i;panels.forEach((p,j)=>p.hidden=j!==i);[...progress.children].forEach((li,j)=>{li.classList.toggle('current',j===i);const tab=li.querySelector('[role=tab]');if(tab){tab.setAttribute('aria-selected',String(j===i));tab.tabIndex=j===i?0:-1;}if(j===i)li.setAttribute('aria-current','step');else li.removeAttribute('aria-current');});back.hidden=!!person||i===0;next.hidden=!!person||i===3;submit.hidden=!person&&i!==3;if(focus)panels[i].querySelector('input:not([type=hidden]):not(:disabled),select:not(:disabled)')?.focus();}
    function valid(i){for(const el of panels[i].querySelectorAll('input,select,textarea'))if(!el.checkValidity()){show(i);el.reportValidity();return false;}return true;}
    const back=button('Voltar',()=>show(step-1),true),next=button('Continuar',()=>{if(valid(step))show(step+1);});nav.append(back,next,submit);f.prepend(progress,...panels);f.append(nav);
    f.addEventListener('submit',e=>{if(!person&&step<3){e.preventDefault();e.stopImmediatePropagation();if(valid(step))show(step+1);return;}for(let i=0;i<4;i++)if(!valid(i)){e.preventDefault();e.stopImmediatePropagation();return;}},true);
    dialog.addEventListener('cancel',e=>{if(submit.disabled)e.preventDefault();});dialog.addEventListener('close',()=>{if(dialog.dataset.media==='open')return;dialog.remove();opener?.focus();});dialog.showModal();show(0);
  }
  async function people(){
    if(params.has('pessoa'))return personRecord(params.get('pessoa'));
    root.replaceChildren(h('h1','Pessoas'));const notice=h('div'),toolbar=h('div',undefined,'ederp-tools'),listing=card('Pessoas cadastradas');
    if(caps.admin||caps.people)toolbar.append(button('Cadastrar novo',()=>personModal(null,async r=>{notice.replaceChildren(message('Pessoa e conta cadastradas. Envie o convite quando desejar na tela Usuários e acessos. Usuário: '+r.user_login));await load();})));
    root.append(toolbar,notice,listing);const filters=h('form',undefined,'ederp-tools'),name=input('search','Nome','search','',false),code=input('codigo','Código','search','',false),search=h('button','Filtrar');search.type='submit';filters.append(name.node,code.node,search,button('Limpar',()=>{filters.reset();page=1;load();},true));
    const results=h('div'),nav=h('div',undefined,'ederp-tools'),info=h('span'),previous=button('Anterior',()=>{page--;load();},true),next=button('Próxima',()=>{page++;load();},true);nav.append(previous,info,next);listing.append(filters,results,nav);let page=1,serial=0;
    async function load(){const turn=++serial;previous.disabled=next.disabled=true;results.replaceChildren(message('Carregando...'));try{const d=await api('cadastros/pessoas?'+new URLSearchParams({page,search:name.input.value,codigo:code.input.value}));if(turn!==serial)return;results.replaceChildren(table(d.items,[['codigo_pessoa','Código'],['nome','Nome',(v,r)=>r.idaluno?studentName(v,r):window.EDERPRecordLinks?.person(r.codpessoa,v)??v],['data_nascimento','Nascimento',date],['conta','Usuário',v=>v?.user_login||'Conta pendente']],row=>{const actions=[row.idaluno?link('Abrir ficha','alunos',{aluno:row.idaluno}):link('Tornar aluno','alunos',{novo:1,pessoa:row.codpessoa,nome:row.nome})];if(caps.admin)actions.push(button('Editar',()=>personModal(row,async()=>{notice.replaceChildren(message('Cadastro atualizado.'));await load();}),true),removeButton('pessoas',row,load));return actions;}));info.textContent=`Página ${page} · ${d.total} registros`;previous.disabled=page===1;next.disabled=page*20>=d.total;}catch(e){if(turn===serial)results.replaceChildren(message(e.message,true));}}
    filters.addEventListener('submit',e=>{e.preventDefault();page=1;load();});await load();
  }
  async function personRecord(id){
    const {items}=await api('cadastros/pessoas?'+new URLSearchParams({codpessoa:id})),person=items[0];
    root.replaceChildren(backLink('Voltar às pessoas','pessoas'));
    if(!person){root.append(message('Pessoa não encontrada.',true));return;}
    const head=h('header',undefined,'erp-student-header');
    const title=h('div');title.append(h('h1',person.nome),h('p','Código '+person.codigo_pessoa));head.append(title);
    if(caps.admin)head.append(button('Editar cadastro',()=>personModal(person,()=>personRecord(id))));
    if(person.idaluno)head.append(link('Abrir ficha do aluno','alunos',{aluno:person.idaluno}));
    const personal=card('Dados pessoais'),address=card('Endereço');
    personal.append(recordGrid([['CPF',person.cpf],['RG',person.rg],['Nascimento',date(person.data_nascimento)],
      ['E-mail',person.email,'email'],['Telefone / WhatsApp',person.telefone,'tel'],['Situação',Number(person.ativo)?'Ativa':'Inativa']]));
    address.append(recordGrid([['Rua',person.rua],['Número',person.numero],['Complemento',person.complemento],
      ['Bairro',person.bairro],['CEP',person.cep],['Cidade',person.cidade],['Estado',person.estado],['País',person.pais]]));
    root.append(head,personal,address);
    window.EDERPBack?.place(root.firstChild);
  }
  async function newStudent(){root.querySelector('[data-new-student]')?.remove();const c=card('Selecionar pessoa','Selecione uma pessoa já cadastrada. O RA será o código dessa pessoa. O usuário receberá também o perfil Aluno.');c.dataset.newStudent='1';root.append(c);
    const f=h('form',undefined,'ederp-form'),reuse=picker('codpessoa','Pessoa','pessoas',{},params.get('pessoa')?{id:params.get('pessoa'),label:params.get('nome')||'Pessoa selecionada'}:null);f.append(reuse.node,select('tipo_aluno','Tipo de aluno',studentTypes,'REGULAR').node);c.append(f);
    f.dataset.modalAuto='1';f.dataset.modalTitle='Cadastrar aluno';bind(f,'secretaria/alunos',()=>({codpessoa:reuse.value(),tipo_aluno:f.querySelector('[name=tipo_aluno]').value}),r=>{location.href=url('alunos',{aluno:r.idaluno,aba:'responsaveis'});},'Salvar e abrir ficha');
  }
  async function students(){
    if(studentId)return sheet();
    const head=h('div',undefined,'erp-page-heading');
    head.append(h('h1','Alunos'),button('Cadastrar aluno',()=>newStudent()));
    root.replaceChildren(head);
    const name=(value,row)=>{
      const label=studentName(value,row);
      if(!isAee(row))return label;
      const marked=h('span',undefined,'erp-student-list-name');
      marked.append(label,h('span','AEE','erp-student-type-badge'));
      return marked;
    };
    directory(root,'secretaria/alunos',[['nome','Aluno',name],['ra','RA'],['data_nascimento','Nascimento',date]],
      undefined,row=>isAee(row)?'erp-student-aee':'');
    if(params.get('novo'))await newStudent();
  }
  function recordGrid(rows,standalone=true){
    const list=h('dl',undefined,standalone?'erp-record-grid erp-record-panel':'erp-record-grid');
    for(const [label,value,type,wide] of rows){
      const item=h('div',undefined,'erp-record-item'+(wide?' erp-record-wide':'')),detail=h('dd');
      item.append(h('dt',label),detail);const content=String(value??'').trim();
      if(content&&(type==='email'||type==='tel')){
        const contact=h('a',content);contact.href=type==='email'?'mailto:'+encodeURIComponent(content):'tel:'+content.replace(/[^+0-9]/g,'');detail.append(contact);
      }else if(content)detail.textContent=content;
      else detail.append(h('span','Não informado','erp-record-empty'));
      list.append(item);
    }
    return list;
  }
  function extraRecords(defs,values){
    return defs.filter(x=>window.EDERPFields.visible(x,values[x.chave]))
      .map(x=>[x.nome,values[x.chave],'',x.tipo==='texto_longo']);
  }
  function studentPersonal(out,d){
    const p=d.pessoa,personal=d.dados_pessoais_permitidos??(caps.admin||!!EDERP.studentSections?.dados_pessoais);
    if(personal){
      const c=card(),header=h('header',undefined,'erp-personal-record-header');
      c.classList.add('erp-personal-record');
      header.append(h('h2','Dados pessoais'));
      if(caps.admin)header.append(button('Editar pessoa',()=>personModal(p,()=>sheet()),true));
      c.append(header);
      const cpf=String(p.cpf??'').replace(/^(\d{3})(\d{3})(\d{3})(\d{2})$/,'$1.$2.$3-$4');
      const groups=[
        ['Identificação',[
          ['Nome completo',p.nome,'',true],['Data de nascimento',p.data_nascimento&&date(p.data_nascimento)],['CPF',cpf],['RG',p.rg],
          ['Local de Nascimento',p.local_nascimento],['UF Nascimento',p.uf_nascimento],['Nacionalidade',p.nacionalidade]
        ]],
        ['Contato',[
          ['E-mail',p.email,'email'],['Telefone',p.telefone,'tel']
        ]],
        ['Informações complementares',[
          ['Sexo',p.sexo],['Raça/Etnia',p.raca_etnia],['Estado civil',p.estado_civil],['Grau de Instrução',p.grau_instrucao],
          ['Profissão',p.profissao],['Religião',p.religiao],['Igreja',p.igreja]
        ]],
        ['Endereço',[
          ['Rua',p.rua,'',true],['Número',p.numero],['Complemento',p.complemento],['Bairro',p.bairro],
          ['Cidade',p.cidade],['Estado',p.estado],['CEP',p.cep],['País',p.pais==='BR'?'Brasil':p.pais]
        ]],
        ['Acesso ao portal',[
          ['Usuário',d.conta?.user_login||'Conta pendente'],['Perfis',(d.conta?.roles||[]).map(roleLabel).join(', ')]
        ]]
      ];
      for(const [label,rows] of groups){
        const section=h('section',undefined,'erp-personal-record-section erp-record-panel');
        section.append(h('h3',label),recordGrid(rows,false));
        c.append(section);
      }
      out.append(c);
    }
    const sections=EDERP.studentSections||(caps.admin?{ficha_medica:'Ficha médica',dificuldades_aprendizagem:'Dificuldades de aprendizagem',laudos:'Laudos'}:{});
    for(const [section,label]of Object.entries(sections)){
      if(section==='dados_pessoais')continue;
      const area=card(label),defs=(EDERP.additionalFields||[]).filter(x=>Number(x.ativo)&&Number(x.exibir_aluno??1)&&x.secao_protegida===section&&(!x.idgrupo||(EDERP.fieldGroups||[]).some(g=>Number(g.ativo)&&String(g.idgrupo)===String(x.idgrupo)))),values=p.campos_adicionais||{};
      const rows=defs.filter(x=>window.EDERPFields?.visible?.(x,values[x.chave])??true).map(x=>[x.nome,values[x.chave],'',true]);
      if(rows.length===1&&rows[0][0]===label){
        const note=h('div',undefined,'erp-record-grid erp-record-panel'),value=h('div');
        value.append(h('p',rows[0][1]||'Não informado','erp-record-note'));note.append(value);area.append(note);
      }else area.append(rows.length?recordGrid(rows):h('p','Nenhuma informação disponível para exibição.','erp-muted'));
      if(caps.admin&&defs.length){const f=h('form',undefined,'ederp-form erp-person-fields');window.EDERPFields.extras(f,p,true,null,null,section);f.dataset.modalTitle='Editar '+label;area.append(f);bind(f,'pessoas/'+p.codpessoa,()=>({...dataOf(f),versao:p.versao}),()=>sheet());}
      out.append(area);
    }
    if(!out.children.length)out.append(message('Seu perfil não tem acesso aos dados desta ficha.'));
  }
  async function sheet(){const d=await api('secretaria/alunos/'+studentId),p=d.pessoa,a=d.aluno;root.replaceChildren(backLink('Voltar aos alunos','alunos'));window.EDERPBack?.place(root.firstChild);
    const type=isAee(a)?'AEE':'REGULAR';
    const head=h('header',undefined,'erp-student-header'),avatar=h('div',p.nome.split(' ').map(x=>x[0]).slice(0,2).join(''),'erp-avatar'),title=h('div');
    head.classList.toggle('erp-student-aee',type==='AEE');
    const showBirth=p.data_nascimento&&(d.dados_pessoais_permitidos??(caps.admin||!!EDERP.studentSections?.dados_pessoais));
    title.append(h('h1',p.nome),h('p','RA '+a.ra+' · '+type+(showBirth?' · Nascimento '+date(p.data_nascimento):'')));
    if(p.foto_url){const img=h('img');img.src=p.foto_url;img.alt=p.nome;img.width=64;img.height=64;avatar.replaceChildren(img);}
    head.append(avatar,title);root.append(head);
    if(caps.admin||caps.academic){
      const actions=h('div',undefined,'erp-student-header-actions');head.append(actions);
      if(caps.academic)actions.append(link('Matrícula / período','matriculas',{aluno:a.idaluno}));
      if(caps.admin){
        const f=h('form',undefined,'ederp-form');
        f.append(input('ra','RA','text',a.ra).node,select('tipo_aluno','Tipo de aluno',studentTypes,type).node,
          select('ativo','Situação',[['1','Ativo'],['0','Inativo']],String(a.ativo)).node);
        f.dataset.modalTitle='Editar cadastro do aluno';f.dataset.modalLabel='Editar cadastro';
        actions.append(f);
        bind(f,'cadastros/alunos/'+a.idaluno,()=>({...dataOf(f),versao:a.versao}),()=>sheet(),'Salvar cadastro');
      }
    }
    const tabs=h('nav',undefined,'erp-tabs'),out=h('div');root.append(tabs,out);let active=new URLSearchParams(location.search).get('aba')||'dados';const items=[['dados','Dados do aluno'],['responsaveis','Pais e responsáveis']];if(caps.academic)items.push(['matriculas','Matrículas e turmas']);if(caps.meetings)items.push(['atendimentos','Atendimentos']);if(caps.finance)items.push(['financeiro','Financeiro']);if(caps.admin||caps.discounts)items.push(['bolsas_aluno','Bolsas do aluno']);items.push(['historico_anterior','Histórico escolar anterior']);if(caps.documents)items.push(['documentos','Documentos']);if(caps.pickups)items.push(['retiradas','Autorizações de retirada']);for(const group of EDERP.fieldGroups||[])if(Number(group.ativo)&&(EDERP.additionalFields||[]).some(x=>Number(x.ativo)&&!x.secao_protegida&&Number(x.exibir_aluno??1)&&String(x.idgrupo)===String(group.idgrupo)))items.push(['grupo_'+group.idgrupo,group.nome]);
    async function render(tab){disposeMeetingEditor();active=tab;tabs.querySelectorAll('button[data-tab]').forEach(b=>{b.classList.toggle('active',b.dataset.tab===tab);b.setAttribute('aria-pressed',String(b.dataset.tab===tab));});const u=new URL(location.href);u.searchParams.set('aba',tab);history.replaceState({},'',u);out.replaceChildren();
      if(tab==='dados')studentPersonal(out,d);
      else if(tab==='atendimentos'&&caps.meetings)await meetingRecords(out,a.idaluno);
      else if(tab.startsWith('grupo_')){const group=(EDERP.fieldGroups||[]).find(g=>'grupo_'+g.idgrupo===tab&&Number(g.ativo));if(!group)throw Error('Grupo indisponível.');const c=card(group.nome);out.append(c);const defs=(EDERP.additionalFields||[]).filter(x=>Number(x.ativo)&&!x.secao_protegida&&Number(x.exibir_aluno??1)&&String(x.idgrupo)===String(group.idgrupo));const rows=extraRecords(defs,p.campos_adicionais||{});if(rows.length)c.append(recordGrid(rows));if(caps.admin){const f=h('form',undefined,'ederp-form erp-person-fields');window.EDERPFields.extras(f,p,true,group.idgrupo);f.dataset.modalTitle='Editar '+group.nome;c.append(f);bind(f,'pessoas/'+p.codpessoa,()=>({...dataOf(f),versao:p.versao}),()=>sheet());}}
      else if(tab==='historico_anterior'){try{await window.EDERPHistory.student(out,a.idaluno,caps.admin);}catch(e){out.append(message(e.message,true));}}
      else if(tab==='retiradas')await window.EDERPAdmissions.pickups(out,a.idaluno);
      else if(tab==='bolsas_aluno'&&(caps.admin||caps.discounts)){
        const panel=h('section',undefined,'erp-scholarship-management');out.append(panel);
        try{await window.EDERPScholarships.studentPanel(panel,a.idaluno);}catch(e){panel.append(message(e.message,true));}
      }
      else if(tab==='documentos')await window.EDERPFamily.documents(out,a.idaluno,true);
      else if(tab==='responsaveis')family(out,d);
      else if(tab==='matriculas')enrollmentSummary(out,d);
      else if(tab==='financeiro'){try{
        const rows=await api('alunos/'+a.idaluno+'/financeiro?codperiodo='+encodeURIComponent(EDERP.period||'todos')),financial=window.EDERPFinancialStatus,money=value=>Number(value||0).toLocaleString('pt-BR',{style:'currency',currency:'BRL'});
        if(caps.admin||caps.contracts)out.append(link('Gerenciar contratos','contratos',{aluno:a.idaluno}));if(caps.admin||caps.discounts)out.append(button('Bolsas e descontos dos contratos',()=>discountContracts(a.idaluno),true));
        const ledger=table(rows,[['contrato','Contrato'],['parcela','Parcela',(_,row)=>financial?.summaryLink?.(row,{nome:p.nome,ra:a.ra})??row.parcela],['vencimento','Vencimento',date],['valor_original','Valor original',money],['desconto_condicional','Desconto condicional',(_,row)=>money(row.desconto_condicional_previsto??row.desconto_condicional)],['desconto_incondicional','Desconto incondicional',money],['valor_liquido','Valor líquido',money],['valor_baixa','Pago',money],['saldo_a_pagar','Saldo a pagar',(_,row)=>money(row.saldo_a_pagar??row.saldo_aberto)],['status','Situação',statusLabel]],row=>[financial?.actions?.(row)].filter(Boolean));
        ledger.querySelector('table')?.classList.add('erp-installments-table','erp-student-finance-table');ledger.querySelectorAll('tbody td:last-child').forEach(td=>td.classList.add('erp-installment-actions-cell'));out.append(ledger);
      }catch(e){out.append(message(e.message,true));}}
      const extraDefs=(EDERP.additionalFields||[]).filter(x=>Number(x.ativo)&&Number(x.exibir_aluno??1)&&((x.secao_protegida==='dados_pessoais'&&tab==='dados')||(!x.secao_protegida&&!x.idgrupo&&(x.area_aluno||'dados')===tab))&&(tab!=='dados'||(d.dados_pessoais_permitidos??(caps.admin||!!EDERP.studentSections?.dados_pessoais))));
      if(extraDefs.length){const c=card('Informações complementares'),rows=extraRecords(extraDefs,p.campos_adicionais||{});if(rows.length)c.append(recordGrid(rows));if(caps.admin){const f=h('form',undefined,'ederp-form erp-person-fields');window.EDERPFields.extras(f,p,true,null,tab);if(tab==='dados')window.EDERPFields.extras(f,p,true,null,null,'dados_pessoais');f.dataset.modalTitle='Editar informações complementares';c.append(f);bind(f,'pessoas/'+p.codpessoa,()=>({...dataOf(f),versao:p.versao}),()=>sheet());}if(c.children.length>1)out.append(c);}
    }
    items.forEach(([id,label])=>{const b=button(label,()=>render(id),true);b.dataset.tab=id;tabs.append(b);});window.EDERPResponsiveTabs?.mount(tabs);await render(items.some(x=>x[0]===active)?active:'dados');
  }
  function contactDialog(title){
    const dialog=h('dialog',undefined,'journey-confirm ederp erp-contact-dialog'),head=h('header',undefined,'erp-contact-header'),heading=h('h2',title),close=button('Fechar',()=>dialog.close(),true),body=h('div'),opener=document.activeElement;
    heading.id='erp-contact-'+key();dialog.setAttribute('aria-labelledby',heading.id);head.append(heading,close);dialog.append(head,body);root.append(dialog);
    dialog.addEventListener('close',()=>{dialog.remove();if(opener?.isConnected)opener.focus();});dialog.showModal();return {dialog,body,close};
  }
  async function guardianConversation(student,guardian){
    const {dialog,body,close}=contactDialog('Conversar com '+guardian.nome),note=message('Carregando canais de atendimento...');body.append(note);
    try{
      const context=await api('chat/contato?'+new URLSearchParams({idaluno:student.idaluno,codpessoa:guardian.codpessoa_responsavel}));if(!dialog.isConnected)return;
      const open=async id=>{close.disabled=true;note.textContent='Abrindo conversa...';try{const result=await api('chat/conversas',{idcanal:id,idaluno:student.idaluno,codpessoa:guardian.codpessoa_responsavel},key());const target=new URL(EDERP.portal,location.href);target.searchParams.set('erp_tela','chat');target.searchParams.set('conversa',result.idconversa);location.href=target.href;}catch(error){note.textContent=error.message;close.disabled=false;}};
      dialog.addEventListener('cancel',e=>{if(close.disabled)e.preventDefault();});
      if(context.items.length===1){await open(context.items[0].idcanal);return;}
      const f=h('form',undefined,'ederp-form'),channel=select('idcanal','Seu canal de atendimento',[['','Selecione...'],...context.items.map(c=>[c.idcanal,c.nome])]),submit=h('button','Abrir conversa');submit.type='submit';note.textContent='Escolha o canal em que você deseja atender este responsável.';f.append(channel.node,submit);body.prepend(f);
      f.onsubmit=async e=>{e.preventDefault();if(!f.reportValidity())return;submit.disabled=true;await open(channel.input.value);submit.disabled=false;};
    }catch(error){note.textContent=error.message;}
  }
  async function guardianEmail(student,guardian,contactCard){
    const {dialog,body,close}=contactDialog('Enviar e-mail ao responsável'),note=message('Carregando contato...');body.append(note);let busy=false;dialog.addEventListener('cancel',e=>{if(busy)e.preventDefault();});
    const path='secretaria/alunos/'+student.idaluno+'/responsaveis/'+guardian.idvinculo+'/email';
    try{
      const context=await api(path);if(!dialog.isConnected)return;
      const from=context.remetente,to=context.destinatario;body.prepend(recordGrid([['De',from.nome+' <'+from.email+'>','',true],['Para',to.nome+' <'+to.email+'>','',true],['Aluno',context.aluno.nome+' · RA '+context.aluno.ra,'',true]]));
      const f=h('form',undefined,'ederp-form erp-contact-email-form'),subject=input('assunto','Assunto'),text=input('corpo','Corpo do e-mail','textarea'),submit=h('button','Enviar e-mail');subject.input.maxLength=250;text.input.maxLength=20000;text.input.rows=8;submit.type='submit';f.append(subject.node,text.node,submit);body.insertBefore(f,note);note.textContent='';let requestKey=key(),previous='';
      f.onsubmit=async e=>{
        e.preventDefault();if(busy||!f.reportValidity())return;const data={assunto:subject.input.value,corpo:text.input.value,versao:context.versao},signature=JSON.stringify(data);if(signature!==previous){requestKey=key();previous=signature;}busy=true;submit.disabled=close.disabled=subject.input.disabled=text.input.disabled=true;note.className='erp-feedback';note.textContent='Enviando e-mail...';
        try{const result=await api(path,data,requestKey);note.textContent=result.mensagem;if(result.enviado){const target=contactCard?.isConnected?contactCard:root;target.querySelector('[data-email-feedback]')?.remove();const feedback=message(result.mensagem);feedback.dataset.emailFeedback='1';target.append(feedback);dialog.close();}else if(result.pode_tentar){requestKey=key();submit.disabled=subject.input.disabled=text.input.disabled=false;note.classList.add('error');}else{subject.input.disabled=text.input.disabled=true;submit.textContent='Envio solicitado';}}
        catch(error){note.className='erp-feedback error';note.textContent=error.message;submit.disabled=subject.input.disabled=text.input.disabled=false;}
        finally{busy=false;close.disabled=false;}
      };
    }catch(error){note.className='erp-feedback error';note.textContent=error.message;}
  }
  function family(out,d){out.append(steps(1));const current=d.responsaveis.filter(v=>!v.fim_vigencia),grid=h('div',undefined,'erp-family-grid'),editor=h('div');out.append(grid);
    current.forEach(v=>{
      const c=card(),name=h('h2'),roles=h('div',undefined,'erp-guardian-roles'),actions=h('div',undefined,'erp-guardian-actions');c.classList.add('erp-guardian-card');
      name.append(window.EDERPRecordLinks?.person(v.codpessoa_responsavel,v.nome)??v.nome);c.append(name);
      roles.append(h('span',EDERP.parentescos?.[v.parentesco]||v.parentesco,'erp-badge'));
      if(Number(v.responsavel_academico))roles.append(h('span','Responsável acadêmico','erp-badge'));
      if(Number(v.responsavel_financeiro))roles.append(h('span','Responsável financeiro','erp-badge'));
      if(Number(v.pode_rematricular))roles.append(h('span','Pode rematricular','erp-badge'));
      const contacts=recordGrid([['E-mail',v.email,'email'],['Telefone',v.telefone,'tel']]);const email=contacts.querySelector('a[href^="mailto:"]');if(email&&caps.sendGuardianEmail){email.href='#enviar-email';email.setAttribute('aria-haspopup','dialog');email.onclick=e=>{e.preventDefault();guardianEmail(d.aluno,v,c);};}c.append(roles,contacts);
      if(caps.chat&&(Number(v.responsavel_academico)||Number(v.responsavel_financeiro)||Number(v.pode_rematricular)))actions.append(button('Conversar',()=>guardianConversation(d.aluno,v),true));
      if(caps.admin)actions.append(button('Editar atribuições',()=>edit(v),true),removeButton('aluno_responsaveis',v,()=>sheet()));
      if(actions.children.length)c.append(actions);grid.append(c);
    });
    if(!current.length)grid.append(message('Nenhum responsável vinculado. Selecione o pai, a mãe ou outra pessoa abaixo.'));
    const actions=h('div',undefined,'ederp-tools erp-family-link-actions');actions.append(button('Vincular pai',()=>edit(null,'pai')),button('Vincular mãe',()=>edit(null,'mae')),button('Outro responsável',()=>edit(null,'outro'),true));out.append(actions,editor);
    function edit(v=null,role='pai'){editor.replaceChildren();const c=card(v?'Editar vínculo de '+v.nome:'Selecionar responsável'),f=h('form',undefined,'ederp-form');const person=picker('codpessoa_responsavel','Pessoa cadastrada','pessoas',{},v?{id:v.codpessoa_responsavel,label:v.nome}:null);
      if(v){person.input.disabled=true;person.node.hidden=true;f.append(h('p',v.nome));}else f.append(person.node);
      const parent=select('parentesco','Vínculo com o aluno',Object.entries(EDERP.parentescos||{pai:'Pai',mae:'Mãe',outro:'Outro'}),v?.parentesco||role);
      const ac=checkbox('responsavel_academico','Responsável acadêmico',v?Boolean(Number(v.responsavel_academico)):true),rf=checkbox('responsavel_financeiro','Responsável financeiro',Boolean(Number(v?.responsavel_financeiro||0))),renew=checkbox('pode_rematricular','Pode fazer rematrícula',Boolean(Number(v?.pode_rematricular||0)));
      f.dataset.modalAuto='1';f.dataset.modalTransient='1';f.append(parent.node,ac.node,rf.node,renew.node);c.append(f);editor.append(c);
      bind(f,'alunos/'+d.aluno.idaluno+'/responsaveis',()=>({codpessoa_responsavel:v?v.codpessoa_responsavel:person.value(),parentesco:parent.input.value,responsavel_academico:ac.input.checked,responsavel_financeiro:rf.input.checked,pode_rematricular:renew.input.checked}),()=>sheet(),'Salvar vínculo');
      if(!v)f.append(button('Cadastrar nova pessoa',()=>personModal(null,async(r,data)=>{person.set(r.id,data.nome);}),true));
    }

    if(caps.changeGuardian&&current.some(v=>Number(v.responsavel_financeiro))){const section=card('Trocar responsável financeiro','Use esta ação para transferir os saldos em aberto para outra pessoa já vinculada.');const f=h('form',undefined,'ederp-form'),choices=current.filter(v=>!Number(v.responsavel_financeiro)).map(v=>[v.codpessoa_responsavel,v.nome]);if(choices.length){const choice=select('codpessoa_nova','Novo responsável',[['','Selecione...'],...choices]),reason=input('motivo','Motivo da troca');f.append(choice.node,reason.node);section.append(f);bind(f,'alunos/'+d.aluno.idaluno+'/trocas-responsavel-financeiro',()=>dataOf(f),()=>sheet(),'Confirmar troca');out.append(section);}}
    const historic=d.responsaveis.filter(v=>v.fim_vigencia);if(historic.length){const details=h('details',undefined,'ederp-card');details.append(h('summary','Histórico dos vínculos'),table(historic,[['nome','Pessoa'],['parentesco','Vínculo'],['inicio_vigencia','Início',date],['fim_vigencia','Fim',date]]));out.append(details);}
    if(caps.academic)out.append(link('Continuar: vincular período letivo →','matriculas',{aluno:d.aluno.idaluno}));
  }
  function enrollmentActions(actions){return window.EDERPActionMenu.create(actions,root,'Ações da matrícula');}
  function enrollmentSummary(out,d){if(d.periodos_pendentes.length){out.append(h('h2','Períodos aguardando turma'));d.periodos_pendentes.filter(v=>!Number(EDERP.period)||String(v.codperiodo)===String(EDERP.period)).forEach(v=>{const c=card(v.codigo+' — '+v.descricao);c.append(h('span','Aguardando turma','erp-badge warning'),link('Selecionar turma','matriculas',{aluno:d.aluno.idaluno,vinculo:v.idvinculoperiodo}));if(caps.admin)c.append(removeButton('aluno_periodos',v,()=>sheet()));out.append(c);});}
    out.append(h('h2','Matrículas do período consultado'),h('p','Selecione Todos os períodos no filtro da página para consultar o histórico completo.'));const editor=h('div');out.append(table(d.matriculas.filter(m=>!Number(EDERP.period)||String(m.codperiodo)===String(EDERP.period)),[['periodo','Período'],['curso','Curso'],['turma','Turma'],['turno','Turno'],['status','Situação',statusLabel]],m=>{
      const actions=caps.admin?[removeButton('matriculas',m,()=>sheet())]:[];if(caps.admin&&['ativa','reservado','cursando'].includes(m.status)){actions.push(button('Trocar turma',()=>transfer(editor,m,d),true),button('Transferência externa',()=>externalTransfer(editor,m,d),true));actions.push(button(m.idmatricula_origem?'Cancelar rematrícula':'Cancelar matrícula',()=>cancelRenewal(editor,m),true));}if(caps.admin&&['ativa','reservado','cursando','aprovado','reprovado'].includes(m.status))actions.push(button('Resultado do período',()=>outcomeForm(editor,m),true));actions.push(button('Histórico',()=>enrollmentHistory(editor,m),true));if(['ativa','reservado','cursando'].includes(m.status)&&!Number(m.contratos))actions.push(button('Configurar contrato',()=>contract(editor,m,d),true));return [enrollmentActions(actions)];
    }),link('Vincular novo período','matriculas',{aluno:d.aluno.idaluno}),editor);
  }
  function transfer(editor,m,d){editor.replaceChildren();const c=card('Transferir turma · '+m.periodo,'A matrícula e o financeiro acompanham o aluno.');const f=h('form',undefined,'ederp-form'),choice=picker('idturma_destino','Turma de destino','turmas',{codperiodo:m.codperiodo,idcurso:m.idcurso}),reason=input('motivo','Motivo');f.append(choice.node,reason.node);c.append(f);editor.append(c);f.dataset.modalAuto='1';bind(f,'matriculas/'+m.idmatricula+'/transferencias',()=>({idturma_destino:choice.value(),motivo:reason.input.value,versao:m.versao}),()=>sheet(),'Confirmar transferência');}
  function externalTransfer(editor,m,d){editor.replaceChildren();const c=card('Transferência externa · '+m.periodo),f=h('form',undefined,'ederp-form');f.dataset.modalAuto='1';
    const type=select('solicitante_tipo','Solicitante',[['responsavel','Responsável vinculado'],['outro','Outra pessoa']]),guardians=select('solicitante_codpessoa','Responsável',[['','Selecione...'],...d.responsaveis.filter(v=>!v.fim_vigencia).map(v=>[v.codpessoa_responsavel,v.nome])]),name=input('solicitante_nome','Nome do solicitante'),day=input('data_solicitacao','Data da solicitação','date',new Date().toLocaleDateString('sv-SE')),school=input('colegio_destino','Colégio de destino'),upload=input('','Declaração de vaga (PDF ou imagem, até 5 MB)','file','',false),note=message('');upload.input.removeAttribute('name');upload.input.accept='.pdf,.jpg,.jpeg,.png,.webp';let token='',uploading=false;
    const paint=()=>{guardians.node.hidden=type.input.value!=='responsavel';guardians.input.required=type.input.value==='responsavel';name.node.hidden=type.input.value!=='outro';name.input.required=type.input.value==='outro';};type.input.onchange=paint;paint();f.append(type.node,guardians.node,name.node,day.node,school.node,upload.node,note,h('p','A transferência cancela lançamentos em aberto, sem pagamento, com vencimento após a data da solicitação. Faturas vinculadas seguem para cancelamento no Educbank.'));
    upload.input.onchange=async()=>{token='';const file=upload.input.files[0];if(!file)return;if(file.size>5*1024*1024){note.textContent='O arquivo deve ter até 5 MB.';return;}uploading=true;f.dataset.uploading='1';note.textContent='Enviando declaração...';try{const data=new FormData();data.append('documento',file);const response=await fetch(EDERP.root+'documentos-transferencia',{method:'POST',credentials:'same-origin',headers:{'X-WP-Nonce':EDERP.nonce},body:data}),result=await response.json();if(!response.ok)throw Error(result.message);token=result.token;note.textContent='Documento enviado: '+result.nome;}catch(e){note.textContent=e.message;}finally{uploading=false;f.dataset.uploading='0';}};
    c.append(f);editor.append(c);bind(f,'matriculas/'+m.idmatricula+'/transferencia-externa',()=>{if(uploading)throw Error('Aguarde o envio do documento.');if(upload.input.files.length&&!token)throw Error('Envie uma declaração válida ou retire o arquivo selecionado.');return {...dataOf(f),versao:m.versao,documento_token:token};},()=>sheet(),'Confirmar transferência externa');
  }
  function outcomeForm(editor,m){editor.replaceChildren();const c=card('Resultado do período · '+m.periodo),f=h('form',undefined,'ederp-form');f.dataset.modalAuto='1';f.append(select('status','Situação',[['aprovado','Aprovado'],['reprovado','Reprovado']],m.status==='reprovado'?'reprovado':'aprovado').node,h('p','Se houver rematrícula para o próximo período, a reprovação cancelará aquela matrícula e criará uma substituta na turma equivalente à atual. A turma equivalente precisa existir com o mesmo código, curso e turno. As condições financeiras e pagamentos existentes serão preservados.'));c.append(f);editor.append(c);bind(f,'matriculas/'+m.idmatricula+'/resultado',()=>({...dataOf(f),versao:m.versao}),()=>sheet(),'Salvar resultado');}
  function cancelRenewal(editor,m){editor.replaceChildren();const c=card(m.idmatricula_origem?'Cancelar rematrícula':'Cancelar matrícula'),f=h('form',undefined,'ederp-form');f.dataset.modalAuto='1';f.append(h('p','Confirma o cancelamento? O histórico será preservado. Contratos sem parcelas e saldos com vencimento hoje ou futuro serão cancelados. Débitos vencidos e pagamentos são preservados.'));c.append(f);editor.append(c);bind(f,'matriculas/'+m.idmatricula+'/cancelar-rematricula',()=>({versao:m.versao}),()=>sheet(),'Confirmar cancelamento');}
  async function enrollmentHistory(editor,m){editor.replaceChildren();const c=card('Histórico da matrícula · '+m.periodo),f=h('form',undefined,'ederp-form');f.dataset.modalAuto='1';c.append(f);editor.append(c);window.EDERPModal.defer(f);try{const rows=await api('matriculas/'+m.idmatricula+'/historico');f.append(table(rows,[['data_hora','Data e hora'],['autor','Alterado por'],['tipo','Alteração'],['status_anterior','De',statusLabel],['status_novo','Para',statusLabel],['motivo','Descrição'],['solicitante_nome','Solicitante'],['data_solicitacao','Solicitação',date],['colegio_destino','Colégio destino']],r=>r.documento_token?[button('Baixar declaração',async()=>{try{const doc=await api('matriculas/'+m.idmatricula+'/documentos/'+r.documento_token),bytes=Uint8Array.from(atob(doc.data),x=>x.charCodeAt(0)),href=URL.createObjectURL(new Blob([bytes],{type:doc.mime})),a=h('a');a.href=href;a.download=doc.nome;a.click();setTimeout(()=>URL.revokeObjectURL(href),1000);}catch(e){f.append(message(e.message,true));}},true)]:[]));}catch(e){f.append(message(e.message,true));}f.onsubmit=e=>e.preventDefault();}
  function contract(editor,m,d){editor.replaceChildren();const c=card('Contrato financeiro · '+m.periodo,'Valores definidos pelo plano vinculado à turma.'),f=h('form',undefined,'ederp-form');c.append(f);editor.append(c);const fixed={input:new EventTarget(),value:()=>String(m.idturma_atual)};const payment=paymentFields(f,fixed,d.aluno.idaluno);f.dataset.modalAuto='1';bind(f,'matriculas/'+m.idmatricula+'/contrato',()=>payment.data(),()=>sheet(),'Confirmar contrato');}
  async function enrollment(){if(!studentId){if(params.get('aba')==='checklist'){await enrollmentChecklist();return;}await enrollmentList();if(params.get('novo'))await batchEnrollment();return;}
    const d=await api('secretaria/alunos/'+studentId);root.replaceChildren(backLink('Voltar à ficha do aluno','alunos',{aluno:studentId,aba:'matriculas'}),h('h1','Matrícula · '+d.pessoa.nome),h('p','RA '+d.aluno.ra));window.EDERPBack?.place(root.firstChild);
    const requested=params.get('vinculo'),pending=d.periodos_pendentes.find(v=>String(v.idvinculoperiodo)===requested);
    if(requested&&!pending){root.append(message('Esse vínculo já foi concluído ou não está disponível.'),link('Ver matrículas','alunos',{aluno:studentId,aba:'matriculas'}));return;}
    if(pending){root.append(steps(3));const c=card('Escolher turma',pending.codigo+' — '+pending.descricao),f=h('form',undefined,'ederp-form'),course=picker('idcurso','Curso','cursos'),shift=picker('idturno','Turno','turnos'),choice=picker('idturma','Turma','turmas',()=>({codperiodo:pending.codperiodo,idcurso:course.input.value,idturno:shift.input.value}));f.append(course.node,shift.node,choice.node);for(const pick of [course,shift])pick.input.addEventListener('change',()=>choice.reload());const payment=paymentFields(f,choice,studentId);c.append(f);root.append(c);f.dataset.modalAuto='1';bind(f,'alunos/'+studentId+'/periodos/'+pending.idvinculoperiodo+'/turma',()=>({idturma:choice.value(),...payment.data()}),()=>{location.href=url('alunos',{aluno:studentId,aba:'matriculas'});},'Confirmar matrícula e contrato');root.append(h('p','A confirmação gera o contrato e as parcelas com base no plano vinculado à turma.','erp-muted'));}
    else {root.append(steps(2));if(d.periodos_pendentes.length){const pendingCard=card('Continuar vínculo já iniciado');d.periodos_pendentes.forEach(v=>pendingCard.append(link(v.codigo+' — selecionar turma','matriculas',{aluno:studentId,vinculo:v.idvinculoperiodo})));root.append(pendingCard);}
      const c=card('Vincular período letivo','Salve este vínculo agora. A turma poderá ser escolhida na próxima tela ou mais tarde.'),f=h('form',undefined,'ederp-form'),choice=picker('codperiodo','Período letivo','periodos_letivos');f.append(choice.node);c.append(f);root.append(c);f.dataset.modalAuto='1';bind(f,'alunos/'+studentId+'/periodos',()=>({codperiodo:choice.value()}),r=>{location.href=url('matriculas',{aluno:studentId,vinculo:r.idvinculoperiodo});},'Salvar período e escolher turma →');}
  }
  function classRenewalModal(row,reload){
    const dialog=h('dialog',undefined,'journey-confirm ederp erp-renewal-dialog'),f=h('form',undefined,'ederp-form'),source={input:{value:String(row.codperiodo),addEventListener:()=>{}}};
    dialog.append(h('h2','Rematrícula · '+row.nome),h('p','Altere o destino de rematrícula mesmo com alunos cadastrados. Matrículas e contratos atuais serão preservados.'),f);nextClassFields(f,row.proxima_turma,source);const close=button('Fechar',()=>dialog.close(),true);dialog.append(close);document.body.append(dialog);dialog.addEventListener('cancel',e=>{if(f.dataset.saving==='1')e.preventDefault();});close.onclick=()=>{if(f.dataset.saving!=='1')dialog.close();};dialog.onclose=()=>dialog.remove();bind(f,'turmas/'+row.idturma+'/rematricula',()=>{const data=dataOf(f);return {idturma_proxima:data.idturma_proxima||null,versao:row.versao};},()=>{dialog.close();reload();},'Salvar destino');dialog.showModal();
  }
  function nextClassFields(f,next=null,source){
    const box=card('Destino da rematrícula','Defina o próximo período no cadastro do período letivo. O responsável receberá a turma e o curso definidos pela escola.'),note=h('p','Carregando próximo período…');
    let destination=next?.codperiodo||'',serial=0;
    const company=select('destino_coligada','Coligada de destino',[[String(next?.codcoligada||EDERP.coligada||1),'Coligada atual']],String(next?.codcoligada||EDERP.coligada||1));
    const course=picker('destino_curso','Próximo curso','cursos',()=>({codcoligada:company.input.value}),next?{id:next.idcurso,label:'Curso '+next.idcurso}:null),target=picker('idturma_proxima','Próxima turma','turmas',()=>({codcoligada:company.input.value,codperiodo:destination,idcurso:course.input.value}),next?{id:next.idturma,label:next.nome}:null);
    for(const p of [course,target])p.input.required=false;
    async function sync(clear=false){const turn=++serial;f.dataset.destinationLoading='1';target.input.disabled=true;
      try{if(!source.input.value){destination='';note.textContent='Selecione o período letivo da turma.';target.reload();return;}
        const period=await api('cadastros/periodos_letivos/'+source.input.value);if(turn!==serial)return;
        const matched=company.input.value&&Number(company.input.value)!==Number(period.codcoligada||1)?await api('coligadas/destino-periodo?'+new URLSearchParams({codperiodo:source.input.value,codcoligada:company.input.value})):null;const id=matched?.codperiodo||period.codperiodo_proximo||'';if(clear||String(id)!==String(destination))target.set('','Selecione...');destination=id;
        note.textContent=id?'Próximo período definido no cadastro: '+id:'Configure o próximo período letivo antes de vincular a próxima turma.';
        if(id){const nextPeriod=await api('cadastros/periodos_letivos/'+id);if(turn!==serial)return;note.textContent='Próximo período: '+nextPeriod.codigo+' — '+nextPeriod.descricao;}
        target.refresh();
      }catch(e){if(turn===serial){destination='';target.set('','Selecione...');note.textContent=e.message;target.refresh();}}finally{if(turn===serial)f.dataset.destinationLoading='0';}
    }
    source.input.addEventListener('change',()=>sync(true));course.input.addEventListener('change',()=>target.reload());company.input.onchange=()=>{course.set('','Selecione...');course.reload();target.set('','Selecione...');sync(true);};api('coligadas').then(d=>{if(!d.items)return;const selected=next?.codcoligada||d.codcoligada;company.input.replaceChildren(...d.items.filter(c=>Number(c.ativo)).map(c=>new Option(c.nome+' · '+(c.cnpj||'CNPJ não informado'),c.codcoligada)));company.input.value=String(selected);sync();}).catch(e=>note.textContent=e.message);box.append(note,company.node,course.node,target.node,button('Remover destino',()=>target.set('','Selecione...'),true));f.append(box);sync();
  }
  function nextPeriodField(f,row={}){const p=picker('codperiodo_proximo','Próximo período letivo','periodos_letivos',{},row.codperiodo_proximo?{id:row.codperiodo_proximo,label:row.proximo_periodo_nome||'Período '+row.codperiodo_proximo}:null);p.input.required=false;f.append(p.node);}
  function copyPeriod(){
    root.querySelector('[data-copy-period]')?.remove();
    const c=card('Copiar estrutura para o próximo período'),f=h('form',undefined,'ederp-form');c.dataset.copyPeriod='1';c.append(f);root.append(c);
    f.dataset.modalTitle='Copiar período letivo';f.dataset.modalAuto='1';
    const origin=picker('codperiodo_origem','Período de origem','periodos_letivos',{},Number(EDERP.period)>0?{id:EDERP.period,label:'Período atual'}:null),mode=select('modo','Destino',[['novo','Criar novo período'],['existente','Usar período já cadastrado']]),target=picker('codperiodo_destino','Período de destino','periodos_letivos'),fresh=h('fieldset');fresh.append(h('legend','Novo período'));
    for(const [k,l,t] of [['codigo','Código (ex.: 2027)','text'],['descricao','Descrição','text'],['data_inicio','Início','date'],['data_fim','Fim','date']])fresh.append(input(k,l,t).node);
    function toggle(){const isNew=mode.input.value==='novo';fresh.hidden=!isNew;fresh.disabled=!isNew;target.node.hidden=isNew;target.input.required=!isNew;}
    mode.input.onchange=toggle;toggle();f.append(origin.node,mode.node,fresh,target.node,h('p','Serão copiadas todas as turmas ativas e todos os planos ativos da origem, com os mesmos valores, cursos, turnos e capacidades. Cada turma será ligada ao novo plano correspondente. O período atual de consulta não será alterado.'),h('p','O destino será vinculado como próximo período da origem. Matrículas, responsáveis, contratos e parcelas não serão copiados. Configure depois a progressão de turma para rematrícula.'),h('p','A cópia é integral: se houver duplicidade ou vínculo inválido, nada será gravado.'));
    bind(f,'periodos/copiar',()=>({codperiodo_origem:origin.value(),...(mode.input.value==='novo'?{novo_periodo:Object.fromEntries([...fresh.querySelectorAll('input')].map(i=>[i.name,i.value]))}:{codperiodo_destino:target.value()})}),async result=>{await academic();root.prepend(message('Período copiado: '+result.turmas+' turmas e '+result.planos+' planos de pagamento. Selecione o destino no filtro para conferir.'));},'Copiar turmas e planos');
  }
  async function academic(){root.replaceChildren(h('h1','Estrutura acadêmica'),h('p','Cadastre as opções que aparecerão na matrícula do aluno. Planos precisam de período letivo; configure a próxima turma antes de abrir a rematrícula.'));const nav=h('nav',undefined,'erp-tabs'),out=h('div');root.append(nav,out);if(caps.admin){const tools=h('div',undefined,'ederp-tools erp-academic-actions');tools.append(button('Copiar para próximo período',()=>copyPeriod()),link('Importar turmas','importacao'));nav.before(tools);}const types=[['periodos_letivos','Período letivo'],['cursos','Cursos'],['turnos','Turnos'],['turmas','Turmas']];
    function view(type,title){out.replaceChildren();nav.querySelectorAll('button').forEach(b=>b.classList.toggle('active',b.dataset.type===type));const c=card(),f=h('form',undefined,'ederp-form');c.className='erp-modal-toolbar';f.dataset.modalTitle='Cadastrar '+({periodos_letivos:'período letivo',cursos:'curso',turnos:'turno',planos_pagamento:'plano de pagamento',turmas:'turma'}[type]);c.append(f);out.append(c);if(type==='planos_pagamento'&&!caps.admin)c.hidden=true;let period,course,shift,plan;
      if(type==='turmas'){period=picker('codperiodo','Período letivo','periodos_letivos');course=picker('idcurso','Curso','cursos');shift=picker('idturno','Turno','turnos');plan=picker('idplano','Plano de pagamento','planos_pagamento',()=>({codperiodo:period.input.value}));period.input.addEventListener('change',()=>plan.reload());f.append(period.node,course.node,shift.node,plan.node);nextClassFields(f,null,period);}if(type==='planos_pagamento'){period=picker('codperiodo','Período letivo','periodos_letivos');f.append(period.node);}
      const fields=type==='periodos_letivos'?[['codigo','Identificação do período (ex.: 2027)'],['descricao','Descrição'],['data_inicio','Início','date'],['data_fim','Fim','date']]:[['codigo','Sigla / identificação'],['nome','Nome'],...(type==='planos_pagamento'?[['valor_anuidade','Anuidade sem desconto de pontualidade (R$)']]:[]),...(type==='turmas'?[['capacidade','Quantidade de vagas','number']]:[])];fields.forEach(([k,l,t])=>f.append(input(k,l,t||'text').node));if(type==='periodos_letivos')nextPeriodField(f);
      const listing=card(title);out.append(listing);const cols=type==='periodos_letivos'?[['codigo','Período'],['descricao','Descrição'],['data_inicio','Início',date],['data_fim','Fim',date],['proximo_periodo_nome','Próximo período']]:[['codigo','Identificação'],['nome','Nome'],...(type==='planos_pagamento'?[['periodo_nome','Período letivo'],['valor_anuidade','Anuidade']]:[]),...(type==='turmas'?[['turno_nome','Turno'],['vagas_preenchidas','Vagas',(filled,row)=>`${filled??0}/${row.capacidade}`]]:[])];const editor=h('div');out.append(editor);const reload=directory(listing,'cadastros/'+type,cols,caps.admin?row=>[...(type==='turmas'?[button('Rematrícula',()=>classRenewalModal(row,reload),true)]:[]),button('Editar',()=>{editor.replaceChildren();const section=card('Editar '+(row.nome||row.descricao)),ef=h('form',undefined,'ederp-form');fields.forEach(([k,l,t])=>ef.append(input(k,l,t||'text',row[k]).node));if(type==='periodos_letivos')nextPeriodField(ef,row);if(type==='periodos_letivos')ef.append(select('status','Situação',[['planejado','Planejado'],['aberto','Aberto'],['encerrado','Encerrado']],row.status).node);else if(type==='turmas')ef.append(select('status','Situação',[['ativa','Ativa'],['inativa','Inativa']],row.status).node);else ef.append(select('ativo','Situação',[['1','Ativo'],['0','Inativo']],String(row.ativo)).node);if(type==='cursos')ef.append(input('descricao','Descrição','textarea',row.descricao,false).node);if(type==='turnos'){ef.append(input('hora_inicio','Início','time',row.hora_inicio,false).node,input('hora_fim','Fim','time',row.hora_fim,false).node);}let ep,ec,et,eplan;if(type==='turmas'){ep=picker('codperiodo','Período letivo','periodos_letivos',{}, {id:row.codperiodo,label:'Período atual'});ec=picker('idcurso','Curso','cursos',{}, {id:row.idcurso,label:'Curso atual'});et=picker('idturno','Turno','turnos',{}, {id:row.idturno,label:row.turno_nome||'Turno atual'});eplan=picker('idplano','Plano de pagamento','planos_pagamento',()=>({codperiodo:ep.input.value}),row.idplano?{id:row.idplano,label:'Plano vinculado'}:null);ep.input.addEventListener('change',()=>eplan.reload());nextClassFields(ef,row.proxima_turma,ep);ef.append(ep.node,ec.node,et.node,eplan.node,h('p','O turno define quais faixas de aula a turma utiliza. Para mudar o período ou o curso de alunos já matriculados, use a transferência na ficha do aluno.'));}if(type==='planos_pagamento'){ep=picker('codperiodo','Período letivo','periodos_letivos',{},row.codperiodo?{id:row.codperiodo,label:'Período '+row.codperiodo}:null);ef.append(ep.node);}ef.dataset.modalAuto='1';ef.dataset.modalTransient='1';section.append(ef);editor.append(section);const pk={periodos_letivos:'codperiodo',cursos:'idcurso',turnos:'idturno',turmas:'idturma',planos_pagamento:'idplano'}[type];bind(ef,'cadastros/'+type+'/'+row[pk],()=>({...dataOf(ef),versao:row.versao,...(type==='planos_pagamento'?{codperiodo:ep.value(),valor_anuidade:money(ef.querySelector('[name=valor_anuidade]').value)}:{}),...(type==='turmas'?{codperiodo:ep.value(),idcurso:ec.value(),idturno:et.value(),idplano:eplan.value()}:{})}),()=>{reload();editor.replaceChildren(message('Cadastro atualizado.'));});},true)]:undefined);
      bind(f,'cadastros/'+type,()=>{const d=dataOf(f);if(type==='turmas'){d.codperiodo=period.value();d.idcurso=course.value();d.idturno=shift.value();d.idplano=plan.value();}if(type==='planos_pagamento'){d.codperiodo=period.value();d.valor_anuidade=money(d.valor_anuidade);}return d;},()=>{view(type,title);out.prepend(message('Cadastro salvo com sucesso.'));},'Salvar cadastro');
    }
    types.forEach(([type,title])=>{const b=button(title,()=>view(type,title),true);b.dataset.type=type;nav.append(b);});for(const [section,label] of [['grades_curriculares','Grades curriculares'],['disciplinas','Disciplinas']]){const b=button(label,()=>{nav.querySelectorAll('button').forEach(x=>x.classList.toggle('active',x===b));window.EDERPCurriculum.view(out,section).catch(e=>out.textContent=e.message);},true);nav.append(b);}const plans=button('Planos de pagamento',()=>view('planos_pagamento','Planos de pagamento'),true);plans.dataset.type='planos_pagamento';nav.append(plans);view(...types[0]);
  }
  async function offers(){
    root.replaceChildren(h('h1','Ofertas de rematrícula'));let page=1,serial=0;
    const toolbar=h('div',undefined,'ederp-tools'),notice=message(''),results=h('div'),nav=h('div',undefined,'ederp-tools'),info=h('span');
    const filter=picker('filtro_periodo_oferta','Período de destino','periodos_letivos');filter.input.required=false;
    toolbar.append(button('Nova oferta em lote',()=>editor()),filter.node,button('Todos os períodos',()=>{filter.set('','Selecione...');page=1;load();},true));
    nav.classList.add('erp-pagination');const prev=button('Anterior',()=>{page--;load();},true),next=button('Próxima',()=>{page++;load();},true);nav.append(prev,info,next);root.append(toolbar,notice,results,nav);
    filter.input.addEventListener('change',()=>{page=1;load();});
    async function load(){const turn=++serial;results.replaceChildren(message('Carregando...'));try{const d=await api('ofertas-rematricula?'+new URLSearchParams({page,codperiodo:filter.input.value}));if(turn!==serial)return;
      results.replaceChildren(table(d.items,[['idoferta','Oferta'],['periodo','Período de destino'],['curso_origem','Curso de referência'],['curso_destino','Curso de destino'],['turmas','Turmas',v=>v.map(t=>t.nome).join(', ')],['data_abertura','Abertura',date],['data_encerramento','Encerramento',date],['situacao','Situação'],['utilizacoes','Rematrículas']],row=>caps.admin?[button('Editar',()=>editor(row),true),button('Excluir',()=>remove(row),true)]:[]));info.textContent=`Página ${page} · ${d.total} ofertas`;prev.disabled=page===1;next.disabled=page*20>=d.total;
    }catch(e){if(turn===serial)results.replaceChildren(message(e.message,true));}}
    function remove(row){const c=card('Excluir oferta '+row.idoferta),f=h('form',undefined,'ederp-form');f.dataset.modalAuto='1';f.dataset.modalTransient='1';f.append(h('p','Confirme a exclusão desta oferta. Ofertas com rematrículas vinculadas não podem ser excluídas.'),input('motivo','Motivo da exclusão').node);c.append(f);root.append(c);bind(f,'ofertas-rematricula/'+row.idoferta+'/excluir',()=>({version:row.version,motivo:dataOf(f).motivo}),async()=>{c.remove();notice.textContent='Oferta excluída.';await load();},'Confirmar exclusão');}
    function editor(row=null){
      const c=card(row?'Editar oferta '+row.idoferta:'Nova oferta em lote'),f=h('form',undefined,'ederp-form');f.dataset.modalAuto='1';f.dataset.modalTransient='1';
      const chosen=(id,label)=>row?{id,label}:null,period=picker('codperiodo_destino','Período de destino','periodos_letivos',{},chosen(row?.codperiodo_destino,row?.periodo)),origin=picker('idcurso_origem','Curso de referência da oferta','cursos',{},chosen(row?.idcurso_origem,row?.curso_origem)),destination=picker('idcurso_destino','Curso de destino','cursos',{},chosen(row?.idcurso_destino,row?.curso_destino));
      const used=Number(row?.utilizacoes)>0;f.append(period.node,origin.node,destination.node,h('p','Marque as turmas de destino do mesmo curso e período. A elegibilidade segue a próxima turma cadastrada, inclusive na mudança de curso: 5º → 6º ano e 9º ano → 1ª série. O curso de referência não restringe os alunos.'));
      const box=h('fieldset'),legend=h('legend','Turmas de destino'),tools=h('div',undefined,'ederp-tools'),count=h('p'),choices=h('div',undefined,'erp-offer-classes'),feedback=message('');let selected=new Map((row?.turmas||[]).map(t=>[String(t.idturma),t.nome])),items=[],loading=false,request=0;
      function paint(){choices.replaceChildren();for(const item of items){const check=checkbox('turma_oferta',item.label,selected.has(String(item.id)));check.input.value=item.id;check.input.disabled=used;check.input.onchange=()=>{if(check.input.checked)selected.set(String(item.id),item.label);else selected.delete(String(item.id));count.textContent=selected.size+' turma(s) selecionada(s)';};choices.append(check.node);}count.textContent=selected.size+' turma(s) selecionada(s)';}
      tools.append(button('Selecionar todas',()=>{if(loading||used)return;items.forEach(t=>selected.set(String(t.id),t.label));paint();},true),button('Limpar seleção',()=>{if(used)return;selected.clear();paint();},true));box.append(legend,tools,count,choices,feedback);f.append(box);
      async function classes(reset=false){const turn=++request;if(reset)selected.clear();items=[];loading=false;paint();if(!period.input.value||!destination.input.value){feedback.textContent='Selecione o período e o curso de destino.';return;}loading=true;feedback.textContent='Carregando turmas...';try{let p=1,more=true,found=[];while(more){const data=await api('opcoes/turmas?'+new URLSearchParams({codperiodo:period.input.value,idcurso:destination.input.value,page:p++}));if(turn!==request)return;found.push(...data.items);more=data.more;if(p>100&&more)throw Error('Muitas turmas para carregar. Reduza a seleção.');}items=found;for(const [id,label]of selected)if(!items.some(t=>String(t.id)===id))items.push({id,label});paint();feedback.textContent=items.length?'Selecione até 100 turmas.':'Nenhuma turma encontrada.';}catch(e){if(turn===request)feedback.textContent=e.message;}finally{if(turn===request)loading=false;}}
      period.input.addEventListener('change',()=>classes(true));destination.input.addEventListener('change',()=>classes(true));
      for(const [k,l,t,v]of [['data_abertura','Início das renovações','date',''],['data_encerramento','Fim das renovações','date',''],['numero_parcelas','Quantidade de parcelas','number','12'],['primeiro_vencimento','Primeiro vencimento','date',''],['versao_termo','Versão do termo','text','1'],['texto_termo','Termo de rematrícula','textarea','']])f.append(input(k,l,t,row?.[k]??v).node);
      f.append(select('ativo','Situação',[['1','Ativa'],['0','Inativa']],String(row?.ativo??1)).node);if(used)f.append(h('p','Esta oferta já foi utilizada. Somente a janela de renovação e a situação podem ser alteradas. Os demais dados e as rematrículas existentes serão preservados.'));
      c.append(f);root.append(c);bind(f,row?'ofertas-rematricula/'+row.idoferta:'ofertas-rematricula',()=>{if(loading)throw Error('Aguarde carregar as turmas.');if(!selected.size||selected.size>100)throw Error('Selecione de 1 a 100 turmas.');const d=dataOf(f);delete d.turma_oferta;return {...d,codperiodo_destino:period.value(),idcurso_origem:origin.value(),idcurso_destino:destination.value(),turmas:[...selected.keys()],...(row?{version:row.version}:{})};},async()=>{c.remove();notice.textContent=row?'Oferta atualizada.':'Oferta publicada para as turmas selecionadas.';await load();},row?'Salvar alterações':'Publicar oferta em lote');
      if(used){for(const control of [period,origin,destination]){control.node.hidden=true;control.input.required=false;}box.hidden=true;f.append(h('p',row.curso_origem+' → '+row.curso_destino+' · '+row.periodo+' · '+row.turmas.map(t=>t.nome).join(', ')));for(const name of ['numero_parcelas','primeiro_vencimento','versao_termo','texto_termo'])f.querySelector('[name='+name+']').readOnly=true;}
      classes();
    }
    await load();
  }
  function paymentFields(f,classroom,individualId=null){const box=h('fieldset',undefined,'erp-payment');box.append(h('legend','Plano de pagamento e contrato'));const summary=h('p','Selecione a turma para consultar o plano.');summary.setAttribute('role','status');const count=input('quantidade_parcelas','Número de parcelas','number','12'),first=input('primeiro_vencimento','Primeiro vencimento','date',''),discount=input('desconto_incondicional_total','Desconto manual total (R$)','text','0,00'),term=input('termo','Texto do contrato','textarea','Contrato de prestação de serviços educacionais.');count.input.max='120';first.input.min=EDERP.today||new Date().toLocaleDateString('sv-SE');const preview=h('p');box.append(summary,count.node,first.node,discount.node,term.node,preview);f.append(box);let plan=null,serial=0,chosen='',models=[],modelsLoading=true,grants=null,students=[];
    const model=select('idmodelo','Modelo do contrato',[['','Texto personalizado']],'');model.input.required=false;box.insertBefore(model.node,term.node);const modelStatus=message('Carregando modelos de contrato...');box.append(modelStatus);
    model.input.onchange=()=>{const selected=models.find(m=>String(m.idmodelo)===model.input.value);term.node.hidden=!!selected;term.input.required=!selected;modelStatus.textContent=selected?'Modelo: '+selected.nome+' · Versão '+selected.versao_texto+'. Os dados serão preenchidos para cada aluno.':'';};
    api('modelos-contrato').then(d=>{models=d.items||[];models.forEach(m=>model.input.append(new Option(m.nome+' · '+m.versao_texto+(Number(m.padrao)?' (padrão)':''),m.idmodelo)));const standard=models.find(m=>Number(m.padrao));if(standard)model.input.value=String(standard.idmodelo);model.input.onchange();modelsLoading=false;}).catch(e=>{modelsLoading=false;modelStatus.textContent=e.message+' Você pode informar um texto personalizado.';});
    function expectedRates(){
      if(students.length)return Object.fromEntries(students.filter(s=>s.percentual_bolsa_aluno!=null).map(s=>[s.idaluno,String(s.percentual_bolsa_aluno)]));
      return individualId&&plan.percentual_bolsa_aluno!=null?{[individualId]:String(plan.percentual_bolsa_aluno)}:{};
    }
    function quotes(){
      const groups=new Map();
      for(const student of students){
        const rate=String(student.percentual_bolsa_aluno||'0');
        if(!groups.has(rate))groups.set(rate,[]);
        groups.get(rate).push(student.nome);
      }
      if(!groups.size)groups.set(String(plan.percentual_bolsa_aluno||'0'),[]);
      return Array.from(groups,([rate,names])=>{
        const rules=grants?.rules()||[];
        if(Number(rate)>0)rules.push({forma_calculo:'percentual',valor:rate,parcela_inicio:1,parcela_fim:Number(count.input.value)});
        const label=groups.size>1?names.join(', ')+'. ':'';
        return label+(Number(rate)>0?'Bolsa do aluno de '+rate.replace('.',',')+'%. ':'')+window.EDERPScholarships.summary(plan,count.input.value,money(discount.input.value),rules);
      });
    }
    function show(){if(!plan){preview.textContent='';return;}if(window.EDERPScholarships){try{preview.replaceChildren(...quotes().map(text=>h('span',text,'erp-scholarship-quote')));}catch(error){preview.textContent=error.message;}return;}try{const raw=money(discount.input.value);if(!/^\d+(\.\d{1,2})?$/.test(raw))throw Error();const toCents=x=>{const [a,b='']=String(x).split('.');return BigInt(a)*100n+BigInt(b.padEnd(2,'0'));},total=toCents(plan.valor_anuidade)-toCents(raw),n=BigInt(count.input.value||0);if(n<1n||n>120n||total<n)throw Error();const amount=x=>String(x/100n)+','+String(x%100n).padStart(2,'0');preview.textContent='Total líquido: R$ '+amount(total)+' · '+n+' parcelas de aproximadamente R$ '+amount(total/n)+'. Centavos restantes serão distribuídos nas primeiras parcelas.';}catch{preview.textContent='Confira a bolsa e o número de parcelas.';}}
    async function load(){const turn=++serial;plan=null;chosen='';let id;try{id=classroom.value();}catch{summary.textContent='Selecione a turma.';show();return;}summary.textContent='Consultando plano...';show();try{const data=await api('turmas/'+id+'/plano'+(individualId?'?idaluno='+encodeURIComponent(individualId):''));if(turn!==serial)return;plan=data;chosen=id;summary.textContent='Plano: '+data.nome+' · Anuidade sem desconto de pontualidade: R$ '+String(data.valor_anuidade).replace('.',',');show();}catch(e){if(turn===serial)summary.textContent=e.message;}}
    if((caps.admin||caps.discounts)&&window.EDERPScholarships)grants=window.EDERPScholarships.picker(box,count.input,show);
    classroom.input.addEventListener('change',load);for(const i of [count.input,discount.input])i.addEventListener('input',show);load();return {students:list=>{students=list;show();},data:()=>{if(!plan||classroom.value()!==chosen)throw Error('Selecione uma turma com plano de pagamento válido e aguarde a consulta.');if(modelsLoading)throw Error('Aguarde carregar os modelos de contrato.');if(first.input.value<(EDERP.today||new Date().toLocaleDateString('sv-SE')))throw Error('O primeiro vencimento deve ser hoje ou uma data futura.');if(window.EDERPScholarships)quotes();const rates=expectedRates();const selected=models.find(m=>String(m.idmodelo)===model.input.value);return {idplano:plan.idplano,plano_versao:plan.versao,pontualidade_valor:plan.pontualidade_valor||'0.00',pontualidade_inclusa:true,quantidade_parcelas:count.input.value,primeiro_vencimento:first.input.value,desconto_incondicional_total:money(discount.input.value),...(Object.keys(rates).length?{percentuais_bolsas_alunos:rates}:{}),...(grants?{bolsas:grants.data()}:{}),...(selected?{idmodelo:selected.idmodelo,modelo_versao:selected.versao}:{termo:term.input.value})};}};
  }
  function removeButton(type,row,done){const keys={estados_civis:'idestado_civil',planos_pagamento:'idplano',pessoas:'codpessoa',alunos:'idaluno',periodos_letivos:'codperiodo',cursos:'idcurso',turnos:'idturno',turmas:'idturma',matriculas:'idmatricula',aluno_periodos:'idvinculoperiodo',aluno_responsaveis:'idvinculo'};return button('Excluir',()=>{
    const dialog=h('dialog',undefined,'journey-confirm ederp'),title=h('h2','Excluir '+(row.nome||row.aluno||row.descricao||row.ra||'registro')),f=h('form',undefined,'ederp-form');dialog.append(title,h('p',type==='matriculas'?'A matrícula será retirada das consultas. O registro e seu histórico serão preservados.':'Esta ação é definitiva e só será permitida se não houver vínculos que impeçam a exclusão.'));
    if(type==='pessoas')dialog.append(h('p','A conta de usuário vinculada também será excluída. Os conteúdos WordPress serão transferidos ao administrador que confirmar a exclusão.'));
    if(type==='matriculas')dialog.append(h('p','Exclua primeiro os lançamentos e os contratos desta matrícula. Contratos já excluídos não impedem esta ação. Rematrículas e movimentações acadêmicas continuam protegidas. O vínculo ao período voltará a aguardar turma, liberando uma nova matrícula.'));
    const reason=input('motivo','Motivo da exclusão');f.append(reason.node);dialog.append(f);const cancel=button('Cancelar',()=>dialog.close(),true);dialog.append(cancel);dialog.addEventListener('close',()=>dialog.remove());document.body.append(dialog);dialog.showModal();
    bind(f,'exclusoes/'+type+'/'+row[keys[type]],()=>({versao:row.versao,motivo:reason.input.value}),async()=>{dialog.close();await done();},'Confirmar exclusão');
    if(caps.admin&&window.EDERPPermanentDeletion)dialog.append(button('Excluir definitivamente com os vínculos',()=>{dialog.close();window.EDERPPermanentDeletion.open(type,{[keys[type]]:String(row[keys[type]])},done);},true));
  },true);}
  async function schoolSettings(){
    const data=await api('colegio'),c=card('Colégio e identidade visual',data.data.nome),f=h('form',undefined,'ederp-form');f.dataset.modalTitle='Personalizar colégio';
    for(const [name,label] of Object.entries(data.fields)){const item=input(name,label,name==='email'?'email':name==='site'?'url':'text',data.data[name],name==='nome');if(name==='dominio_email_alunos'){item.node.append(h('small','Exemplo: colegio.com.br. Se vazio, usa o domínio do e-mail do colégio ou do site cadastrado. Gera o endereço do aluno após a conferência; não cria uma caixa postal.'));}f.append(item.node);}
    const logo=input('logo_id','Logo','hidden',data.data.logo_id,false),preview=h('img');preview.alt='Logo do colégio';preview.style.maxWidth='220px';preview.style.maxHeight='100px';preview.hidden=!data.logo_url;if(data.logo_url)preview.src=data.logo_url;
    f.append(logo.node,preview,button('Selecionar / enviar logo',()=>{
      if(!window.wp?.media){alert('A biblioteca de mídia não foi carregada. Recarregue a página.');return;}
      const dialog=f.closest('dialog'),frame=wp.media({title:'Logo do colégio',multiple:false,library:{type:'image'},button:{text:'Usar logo'}});frame.on('select',()=>{const a=frame.state().get('selection').first().toJSON();logo.input.value=a.id;preview.src=a.url;preview.hidden=false;paintLogin();});
      if(dialog?.open){dialog.dataset.media='open';dialog.close();frame.on('close',()=>{if(dialog.isConnected)dialog.showModal();delete dialog.dataset.media;});}frame.open();
    },true),button('Remover logo',()=>{logo.input.value='0';preview.hidden=true;},true));
    const palette=h('fieldset');palette.append(h('legend','Cores do portal'));for(const [name,label]of Object.entries(data.colors))palette.append(input(name,label,'color',data.data[name]).node);f.append(palette);
    const swatch=h('section',undefined,'ederp-card'),exampleButton=h('span','Botão de exemplo');
    const previewRow=h('div'),aeePreview=h('p','Aluno AEE','erp-student-aee-preview');previewRow.append(aeePreview);
    swatch.append(h('h3','Prévia das cores'),h('p','Identidade da sua escola'),exampleButton,previewRow);
    exampleButton.style.cssText='display:inline-block;padding:12px;border-radius:10px';
    const paint=()=>{
      const color=name=>f.querySelector('[name='+name+']')?.value||'';
      swatch.style.background=color('cor_superficie');swatch.style.color=color('cor_texto');swatch.style.borderColor=color('cor_destaque');
      exampleButton.style.background=color('cor_primaria');
      aeePreview.style.setProperty('--erp-aee-color',color('cor_aee'));aeePreview.style.setProperty('--j-surface',color('cor_superficie'));
    };
    palette.addEventListener('input',paint);paint();f.append(swatch);
    const loginSettings=h('fieldset');loginSettings.append(h('legend','Tela de login'),h('p','Apresentação do colégio e formulário de acesso. A logo é a mesma selecionada acima.'));
    const source=select('login_cores','Cores do login',[['colegio','Usar as cores do colégio'],['personalizadas','Personalizar somente o login']],data.data.login_cores||'colegio'),mode=select('login_tipo','Fundo da apresentação',[['solida','Cor sólida'],['degrade','Degradê'],['imagem','Imagem']],data.data.login_tipo);
    loginSettings.append(source.node,mode.node);
    const custom=h('div',undefined,'erp-login-custom-colors');for(const [name,label]of Object.entries(data.login_colors||{}))custom.append(input(name,label,'color',data.data[name]).node);loginSettings.append(custom);
    for(const [name,label,min,max]of [['login_angulo','Ângulo do degradê',0,360],['login_largura','Largura do formulário (px)',320,640],['login_raio','Arredondamento dos campos e botões (px)',0,48]]){const field=input(name,label,'number',data.data[name]);field.input.min=min;field.input.max=max;loginSettings.append(field.node);}
    const imageArea=h('div',undefined,'erp-login-image-settings'),bg=input('login_imagem_id','Imagem de fundo','hidden',data.data.login_imagem_id,false),bgPreview=h('img');bg.node.hidden=true;bgPreview.alt='Imagem de fundo do login';bgPreview.style.cssText='max-width:100%;max-height:160px;object-fit:contain';bgPreview.hidden=!data.login_image_url;if(data.login_image_url)bgPreview.src=data.login_image_url;imageArea.append(bg.node,bgPreview);
    imageArea.append(button('Selecionar / enviar imagem de fundo',()=>{
      if(!window.wp?.media){alert('Recarregue a página para carregar a biblioteca de mídia.');return;}
      const dialog=f.closest('dialog'),frame=wp.media({title:'Fundo do login',multiple:false,library:{type:'image'},button:{text:'Usar imagem'}});
      frame.on('select',()=>{const image=frame.state().get('selection').first().toJSON();bg.input.value=image.id;bgPreview.src=image.url;bgPreview.hidden=false;paintLogin();});
      if(dialog?.open){dialog.dataset.media='open';dialog.close();frame.on('close',()=>{if(dialog.isConnected)dialog.showModal();delete dialog.dataset.media;});}frame.open();
    },true),button('Remover imagem de fundo',()=>{bg.input.value='0';bgPreview.hidden=true;paintLogin();},true));loginSettings.append(imageArea);
    const texts=h('details',undefined,'erp-login-text-settings'),textGrid=h('div',undefined,'erp-login-text-grid');texts.append(h('summary','Textos da apresentação e do formulário'),h('p','Use {colegio} para inserir o nome do colégio automaticamente. No título da apresentação, uma quebra de linha define uma nova linha no painel.'),textGrid);
    for(const [name,label]of Object.entries(data.login_texts||{})){const multiline=['login_titulo_painel','login_descricao_painel','login_descricao_form'].includes(name),field=input(name,label,multiline?'textarea':'text',data.data[name],['login_titulo_form','login_botao_rotulo'].includes(name));field.input.dataset.preserveCase='1';field.input.maxLength=['login_descricao_painel','login_descricao_form'].includes(name)?1800:500;if(multiline)field.input.rows=3;textGrid.append(field.node);}loginSettings.append(texts);
    const loginPreview=h('section',undefined,'erp-login-preview'),previewStory=h('div',undefined,'erp-login-preview-story'),previewForm=h('div',undefined,'erp-login-preview-form'),previewLogo=h('img'),previewSchool=h('strong'),previewTag=h('small'),previewKicker=h('p'),previewHeadline=h('h3'),previewDescription=h('p'),previewMotto=h('small'),previewWelcome=h('small'),previewTitle=h('h3'),previewSubtitle=h('p'),previewInput=h('div','E-mail ou usuário'),previewPassword=h('div','Senha'),previewButton=h('span'),previewFooter=h('small');loginPreview.setAttribute('aria-label','Prévia da tela de login');previewLogo.alt='Logo do colégio';previewStory.append(previewLogo,previewSchool,previewTag,previewKicker,previewHeadline,previewDescription,previewMotto);previewForm.append(previewWelcome,previewTitle,previewSubtitle,previewInput,previewPassword,previewButton,previewFooter);loginPreview.append(previewStory,previewForm);loginSettings.append(h('p','Prévia da tela de login'),loginPreview);
    function paintLogin(){
      const value=name=>f.querySelector('[name='+name+']')?.value||'',copy=name=>value(name).replaceAll('{colegio}',value('nome'));
      const contrast=hex=>{const rgb=hex.match(/[a-f\d]{2}/gi).map(v=>parseInt(v,16)/255).map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4);return rgb[0]*.2126+rgb[1]*.7152+rgb[2]*.0722>.179?'#111111':'#ffffff';};
      const inherited=value('login_cores')==='colegio',colors=Object.fromEntries(Object.keys(data.login_colors||{}).map(k=>[k,value(k)]));
      if(inherited){Object.assign(colors,{login_fundo:value('cor_texto'),login_fundo_final:value('cor_primaria'),login_form_fundo:value('cor_superficie'),login_texto:value('cor_texto'),login_botao:value('cor_primaria'),login_botao_texto:contrast(value('cor_primaria')),login_campo_fundo:value('cor_superficie'),login_painel_texto:contrast(value('cor_texto'))});const ink=value('cor_texto').match(/[a-f\d]{2}/gi),surface=value('cor_superficie').match(/[a-f\d]{2}/gi);colors.login_campo_borda='#'+ink.map((n,i)=>Math.round(parseInt(n,16)*.24+parseInt(surface[i],16)*.76).toString(16).padStart(2,'0')).join('');}
      custom.hidden=inherited;
      previewStory.style.background=value('login_tipo')==='degrade'?'linear-gradient('+value('login_angulo')+'deg,'+colors.login_fundo+','+colors.login_fundo_final+')':colors.login_fundo;previewStory.style.color=colors.login_painel_texto;
      if(value('login_tipo')==='imagem'&&!bgPreview.hidden)previewStory.style.background='linear-gradient(180deg,'+colors.login_fundo+'e6,'+colors.login_fundo+'99),'+colors.login_fundo+' url('+JSON.stringify(bgPreview.src)+') center / cover no-repeat';
      previewForm.style.borderRadius=value('login_raio')+'px';previewForm.style.maxWidth=value('login_largura')+'px';previewForm.style.background=colors.login_form_fundo;previewForm.style.color=colors.login_texto;loginPreview.style.background=colors.login_form_fundo;
      previewLogo.hidden=preview.hidden;previewSchool.hidden=!preview.hidden;if(!preview.hidden)previewLogo.src=preview.src;previewSchool.textContent=value('nome');
      for(const [el,key]of [[previewTag,'login_etiqueta'],[previewKicker,'login_chamada_painel'],[previewHeadline,'login_titulo_painel'],[previewDescription,'login_descricao_painel'],[previewMotto,'login_rodape_painel'],[previewWelcome,'login_boas_vindas'],[previewTitle,'login_titulo_form'],[previewSubtitle,'login_descricao_form'],[previewButton,'login_botao_rotulo'],[previewFooter,'login_rodape']])el.textContent=copy(key);
      for(const el of [previewHeadline,previewDescription,previewTitle])el.style.color='inherit';previewWelcome.style.color=colors.login_botao;
      for(const el of [previewInput,previewPassword]){el.className='erp-login-preview-input';el.style.background=colors.login_campo_fundo;el.style.borderColor=colors.login_campo_borda;el.style.borderRadius=value('login_raio')+'px';}
      previewButton.className='erp-login-preview-button';previewButton.style.background=colors.login_botao;previewButton.style.color=colors.login_botao_texto;previewButton.style.borderRadius=value('login_raio')+'px';
      imageArea.hidden=value('login_tipo')!=='imagem';f.querySelector('[name=login_angulo]').parentElement.hidden=value('login_tipo')!=='degrade';const end=f.querySelector('[name=login_fundo_final]');if(end)end.parentElement.hidden=value('login_tipo')!=='degrade';
    }
    f.addEventListener('input',paintLogin);source.input.addEventListener('change',paintLogin);mode.input.addEventListener('change',paintLogin);f.addEventListener('click',()=>queueMicrotask(paintLogin));f.append(loginSettings);paintLogin();
    c.append(f);root.append(c);
    bind(f,'colegio',()=>({...dataOf(f),version:data.version}),()=>location.reload(),'Salvar identidade do colégio');
  }
  async function discountSettings(){const d=await api('configuracoes/pontualidade'),c=card('Desconto por pontualidade','Valor já incluído no plano e abatido no pagamento em dia. Bolsas percentuais e bolsas em reais compõem esse benefício conforme a prévia da matrícula. Contratos gerados mantêm a pontualidade registrada em cada parcela; pagamentos anteriores são preservados.'),f=h('form',undefined,'ederp-form'),summary=h('p',undefined,'erp-discount-current');const show=value=>summary.textContent='Desconto cadastrado: '+Number(value||0).toLocaleString('pt-BR',{style:'currency',currency:'BRL'})+' por parcela';show(d.valor);c.append(summary);f.dataset.modalTitle='Editar desconto por pontualidade';f.append(input('valor','Desconto condicional por parcela (R$)','text',d.valor).node);c.append(f);root.append(c);bind(f,'configuracoes/pontualidade',()=>({valor:money(dataOf(f).valor)}),r=>show(r.valor??money(dataOf(f).valor)),'Salvar desconto');}
  async function discountContracts(student,selectedContract=null,onChanged=()=>{}){
    const contracts=await api('alunos/'+student+'/contratos'),dialog=h('dialog',undefined,'ederp erp-discounts-dialog'),header=h('header',undefined,'erp-modal-header'),heading=h('h2','Bolsas e descontos por contrato'),body=h('div',undefined,'erp-modal-body'),close=button('Fechar',()=>dialog.close(),true),opener=document.activeElement;let serial=0;
    heading.id='erp-discounts-'+key();dialog.setAttribute('aria-labelledby',heading.id);header.append(heading,close);dialog.append(header,body);
    document.body.append(dialog);dialog.onclose=()=>{serial++;dialog.remove();if(opener?.isConnected)opener.focus();Promise.resolve(onChanged()).catch(()=>{});};dialog.showModal();if(!contracts.length){body.append(h('p','Nenhum contrato encontrado.'));return;}
    const choice=select('idcontrato','Contrato',contracts.map(c=>[String(c.idcontrato),c.numero+' · '+c.quantidade_parcelas+' parcelas']));if(selectedContract&&contracts.some(c=>String(c.idcontrato)===String(selectedContract)))choice.input.value=String(selectedContract);body.append(choice.node);const area=h('div',undefined,'erp-discount-list');body.append(area);
    async function load(){const turn=++serial,id=choice.input.value,d=await api('contratos/'+id+'/descontos');if(turn!==serial||!area.isConnected)return;
      area.replaceChildren(h('p','Descontos se acumulam por parcela. Pagamentos e histórico anterior à parcela informada são preservados.'));
      if(d.recalculo?.erro)area.append(message('Indicações: '+d.recalculo.erro,true));
      const tools=h('div',undefined,'erp-scholarship-actions');
      tools.append(button('Adicionar desconto',()=>edit(null,d)));
      if(window.EDERPScholarships)tools.append(button('Bolsas cadastradas',()=>window.EDERPScholarships.manage(d.contrato,async()=>{await load();if(studentId)await sheet();}).catch(e=>area.prepend(message(e.message,true))),true));
      if(d.descontos.some(x=>x.tipo==='indicacao')||d.recalculo){const recalc=button('Reprocessar indicações',async()=>{recalc.disabled=true;try{await api('contratos/'+id+'/recalcular-indicacoes',{},key());await load();}catch(e){area.prepend(message(e.message,true));}finally{recalc.disabled=false;}},true);tools.append(recalc);}
      area.append(tools);
      if(!d.descontos.length)area.append(h('p','Nenhum desconto cadastrado.'));
      for(const row of d.descontos){const item=h('article',undefined,'erp-discount-card'),head=h('div',undefined,'erp-discount-card-heading'),status=row.situacao||(Number(row.ativo)?'Ativo':'Excluído');head.append(h('h3',row.nome),h('span',status,'erp-badge'));item.append(head);if(row.descricao)item.append(h('p',row.descricao,'erp-discount-description'));
        const rows=[['Valor por parcela',Number(row.valor).toLocaleString('pt-BR',{style:'currency',currency:'BRL'})],
          ['Parcelas',row.parcela_inicio+' a '+row.parcela_fim],['Tipo',row.tipo==='indicacao'?'Indicação':'Comum']];
        if(row.indicado_ra)rows.push(['Aluno indicado',row.indicado_nome+' · RA '+row.indicado_ra]);
        if(Number(row.ultima_alteracao_parcela)>1)rows.push(['Última edição a partir da parcela',row.ultima_alteracao_parcela]);
        item.append(recordGrid(rows));
        const footer=h('div',undefined,'erp-discount-card-footer');
        if(Number(row.ativo)){const actions=h('div',undefined,'erp-scholarship-actions');actions.append(button('Editar',()=>edit(row,d),true),button('Excluir',()=>remove(row),true));footer.append(actions);}
        if(footer.children.length)item.append(footer);area.append(item);
      }
    }
    function remove(row){const f=h('form',undefined,'ederp-form'),box=card('Excluir '+row.nome);f.append(h('p','A exclusão retira este desconto de parcelas não vencidas sem pagamentos. Valores passados e baixas serão preservados.'));box.append(f);f.dataset.modalAuto='1';f.dataset.modalTransient='1';root.append(box);bind(f,'descontos/'+row.iddesconto+'/excluir',()=>({versao:row.versao}),async()=>{box.remove();await load();},'Confirmar exclusão');}
    function edit(row,data){const id=choice.input.value,box=card((row?'Editar desconto':'Novo desconto')+' · '+data.contrato.numero),f=h('form',undefined,'ederp-form');f.classList.add('erp-discount-form');
      const name=input('nome','Nome do desconto','text',row?.nome||''),description=input('descricao','Descrição (visível no detalhamento financeiro)','textarea',row?.descricao||'',false),type=select('tipo','Tipo de desconto',[['comum','Comum'],['indicacao','Indicação']],row?.tipo||'comum'),value=input('valor','Valor por parcela (R$)','text',row?.valor||''),first=input('parcela_inicio','Da parcela','number',row?.parcela_inicio||1),last=input('parcela_fim','Até a parcela','number',row?.parcela_fim||data.contrato.quantidade_parcelas),enabled=select('habilitado','Situação do benefício',[['1','Habilitado'],['0','Suspenso']],String(row?.habilitado??1));
      description.input.maxLength=2000;first.input.max=last.input.max=String(data.contrato.quantidade_parcelas);f.append(name.node,description.node,type.node,value.node,first.node,last.node,enabled.node);
      const indicated=h('div',undefined,'erp-discount-indicated'),query=input('busca_indicado','Buscar aluno indicado por RA ou nome','search','',false),refChoice=select('idaluno_indicado','Aluno indicado',[['','Selecione...']]),more=button('Mais resultados',()=>{page++;search(true);},true),note=h('small');indicated.append(query.node,refChoice.node,note,more,h('p','A indicação vale na mesma coligada e período do contrato. O desconto ativa apenas com matrícula Cursando; mudanças automáticas atingem parcelas não vencidas sem pagamento.'));f.append(indicated);let page=1,request=0,timer,loading=false,loaded=false;
      if(row?.idaluno_indicado)refChoice.input.append(new Option((row.indicado_ra||'')+' · '+(row.indicado_nome||'Aluno indicado'),row.idaluno_indicado));if(row?.idaluno_indicado)refChoice.input.value=String(row.idaluno_indicado);
      async function search(append=false){const turn=++request;loading=true;refChoice.input.disabled=true;more.disabled=true;note.textContent='Buscando...';try{const data=await api('contratos/'+id+'/indicados?search='+encodeURIComponent(query.input.value)+'&page='+page);if(turn!==request||!f.isConnected)return;const selected=refChoice.input.selectedOptions[0];if(!append){refChoice.input.replaceChildren(new Option('Selecione...',''));if(selected?.value)refChoice.input.append(new Option(selected.textContent,selected.value));refChoice.input.value=selected?.value||'';}for(const x of data.items)if(![...refChoice.input.options].some(o=>o.value===String(x.id)))refChoice.input.append(new Option(x.label,x.id));more.hidden=!data.more;note.textContent=data.items.length?'Selecione o aluno correspondente.':'Nenhum aluno encontrado.';loaded=true;}catch(e){note.textContent=e.message;}finally{if(turn===request){loading=false;refChoice.input.disabled=type.input.value!=='indicacao';more.disabled=false;}}}
      query.input.addEventListener('input',()=>{clearTimeout(timer);request++;refChoice.input.value='';timer=setTimeout(()=>{page=1;search();},250);});
      function toggle(){const on=type.input.value==='indicacao';indicated.hidden=!on;refChoice.input.required=on;refChoice.input.disabled=!on;if(on&&!loaded)search();}type.input.onchange=toggle;toggle();
      if(row){const from=input('aplicar_a_partir','Aplicar alterações a partir da parcela','number','1');from.input.max=String(data.contrato.quantidade_parcelas);f.append(from.node,h('p','Para perder o benefício a partir da parcela 7, selecione Suspenso e aplique a partir da parcela 7. Parcelas anteriores mantêm suas regras e valores; parcelas com baixa não serão alteradas.'));}
      box.append(f);f.dataset.modalAuto='1';f.dataset.modalTransient='1';root.append(box);
      bind(f,row?'descontos/'+row.iddesconto+'/editar':'contratos/'+id+'/descontos',()=>{if(type.input.value==='indicacao'&&(loading||!refChoice.input.value))throw Error('Selecione o aluno indicado e aguarde a consulta.');const data=dataOf(f);delete data.busca_indicado;if(type.input.value!=='indicacao')data.idaluno_indicado=null;return {...data,valor:money(data.valor),...(row?{versao:row.versao}:{})};},async()=>{box.remove();await load();},'Salvar desconto');
    }
    choice.input.onchange=()=>load().catch(e=>area.replaceChildren(message(e.message,true)));await load();
  }
  function removeExtraButton(type,row){return button('Excluir',()=>{
    const isField=type==='campos-adicionais',c=card('Excluir '+row.nome),f=h('form',undefined,'ederp-form');f.dataset.modalAuto='1';f.dataset.modalTransient='1';f.dataset.modalTitle='Confirmar exclusão';f.append(h('p',isField?'Esta ação exclui o campo e todos os valores dele cadastrados nas pessoas. Para preservar os valores, use Inativo.':'O grupo só pode ser excluído quando não possui campos vinculados.'));const check=checkbox('confirmar','Confirmo a exclusão');check.input.required=true;f.append(check.node);c.append(f);root.append(c);bind(f,type+'/'+(isField?row.idcampo:row.idgrupo)+'/excluir',()=>({versao:row.versao,confirmar_exclusao:check.input.checked}),()=>settings(),'Excluir definitivamente');
  },true);}
  async function groupSettings(){
    const groups=await api('grupos-campos');EDERP.fieldGroups=groups;const c=card('Grupos de campos','Cada grupo ativo com campos terá um botão com seu nome na ficha do aluno. Libere o acesso em Perfis e acessos; novos grupos são inicialmente exclusivos do administrador.');root.append(c);
    function edit(row={}){const f=h('form',undefined,'ederp-form');f.dataset.modalAuto='1';f.dataset.modalTransient='1';f.dataset.modalTitle=row.idgrupo?'Editar grupo':'Cadastrar grupo';f.append(input('nome','Nome do grupo','text',row.nome||'').node,input('ordem','Ordem','number',row.ordem||0,false).node,select('ativo','Situação',[['1','Ativo'],['0','Inativo']],String(row.ativo??1)).node);f.querySelector('[name=nome]').dataset.preserveCase='1';f.querySelector('[name=ordem]').min='0';c.append(f);bind(f,'grupos-campos',()=>({...dataOf(f),...(row.idgrupo?{idgrupo:row.idgrupo,versao:row.versao}:{})}),()=>settings());}
    c.append(button('Cadastrar grupo',()=>edit()),table(groups,[['nome','Grupo'],['ordem','Ordem'],['ativo','Situação',x=>Number(x)?'Ativo':'Inativo']],row=>[button('Editar',()=>edit(row),true),removeExtraButton('grupos-campos',row)]));
  }
  async function additionalSettings(){
    const defs=await api('campos-adicionais'),groups=await api('grupos-campos');EDERP.additionalFields=defs;EDERP.fieldGroups=groups;const c=card('Campos adicionais','Compartilhados entre coligadas. O grupo é opcional. Campos em Ficha médica, Dificuldades de aprendizagem e Laudos exigem liberação em Perfis e acessos, inclusive no cadastro de pessoas e na API.');root.append(c);
    function edit(row={}){const f=h('form',undefined,'ederp-form');f.dataset.modalAuto='1';f.dataset.modalTransient='1';f.dataset.modalTitle=row.idcampo?'Editar campo adicional':'Cadastrar campo adicional';
      f.append(select('idgrupo','Grupo (opcional)',[['','Sem grupo — usar uma área existente'],...groups.map(g=>[String(g.idgrupo),g.nome+(Number(g.ativo)?'':' (inativo)')])],String(row.idgrupo||'')).node,input('nome','Nome do campo','text',row.nome||'').node,input('chave','Chave da API (ex.: nacionalidade)','text',row.chave||'').node,select('tipo','Tipo',[['texto','Texto'],['texto_longo','Texto longo'],['numero','Número'],['data','Data'],['email','E-mail'],['selecao','Lista de opções']],row.tipo||'texto').node,select('exibir_pessoa','Exibir no cadastro de pessoas',[['1','Sim'],['0','Não']],String(row.exibir_pessoa??1)).node,select('secao','Seção do cadastro',[['identificacao','Identificação'],['pessoais','Informações pessoais'],['endereco','Endereço'],['outros','Outros']],row.secao||'outros').node,input('opcoes','Opções (uma por linha, para lista)','textarea',row.opcoes||'',false).node,input('ordem','Ordem','number',row.ordem||0,false).node,select('ativo','Situação',[['1','Ativo'],['0','Inativo — preservar valores']],String(row.ativo??1)).node);
      f.append(select('exibir_aluno','Exibir na ficha do aluno',[['1','Sim'],['0','Não']],String(row.exibir_aluno??1)).node,select('area_aluno','Área da ficha / área protegida',[['dados','Dados do aluno'],['responsaveis','Pais e responsáveis'],['matriculas','Matrículas e turmas'],['financeiro','Financeiro'],['historico_anterior','Histórico escolar anterior'],['dados_pessoais','Dados do aluno → Dados pessoais (protegidos)'],['ficha_medica','Dados do aluno → Ficha médica (protegida)'],['dificuldades_aprendizagem','Dados do aluno → Dificuldades de aprendizagem (protegida)'],['laudos','Dados do aluno → Laudos (protegida)']],row.secao_protegida||row.area_aluno||'dados').node);
      f.append(select('condicao_exibicao','Exibição na ficha do aluno',[['sempre','Sempre exibir'],['preenchido','Somente quando preenchido'],['vazio','Somente quando vazio / nulo'],['igual','Quando a resposta for igual a'],['diferente','Quando a resposta for diferente de']],row.condicao_exibicao||'sempre').node,input('resposta_exibicao','Resposta para comparação','text',row.resposta_exibicao||'',false).node,h('p','As condições controlam a ficha. O modal de edição mantém todos os campos disponíveis para corrigir os dados.'));const condition=f.querySelector('[name=condicao_exibicao]'),answer=f.querySelector('[name=resposta_exibicao]');answer.dataset.preserveCase='1';const conditional=()=>{const compare=['igual','diferente'].includes(condition.value);answer.parentElement.hidden=!compare;answer.required=compare;};condition.onchange=conditional;conditional();
      f.querySelector('[name=nome]').dataset.preserveCase='1';f.querySelector('[name=ordem]').min='0';if(row.idcampo){f.querySelector('[name=chave]').readOnly=true;f.querySelector('[name=tipo]').disabled=true;}
      const display=f.querySelector('[name=exibir_pessoa]'),section=f.querySelector('[name=secao]');const groupSelect=f.querySelector('[name=idgrupo]'),studentDisplay=f.querySelector('[name=exibir_aluno]'),area=f.querySelector('[name=area_aluno]');const toggle=()=>{section.parentElement.hidden=display.value==='0';area.parentElement.hidden=studentDisplay.value==='0';};display.onchange=groupSelect.onchange=studentDisplay.onchange=toggle;toggle();
      c.append(f);bind(f,'campos-adicionais',()=>({...dataOf(f),...(row.idcampo?{idcampo:row.idcampo,versao:row.versao,tipo:row.tipo}:{})}),()=>settings());
    }
    c.append(button('Cadastrar campo adicional',()=>edit()),table(defs,[['nome','Campo'],['idgrupo','Grupo',id=>groups.find(g=>String(g.idgrupo)===String(id))?.nome||'—'],['chave','Chave da API'],['tipo','Tipo'],['exibir_pessoa','No cadastro',x=>Number(x)?'Sim':'Não'],['secao','Seção da pessoa'],['exibir_aluno','Na ficha',x=>Number(x??1)?'Sim':'Não'],['area_aluno','Área da ficha'],['ativo','Situação',x=>Number(x)?'Ativo':'Inativo']],row=>[button('Editar',()=>edit(row),true),removeExtraButton('campos-adicionais',row)]));
  }
  let settingsTab=params.get('aba')==='educbank'?'educbank':'geral';
  async function settings(){
    const host=root;host.replaceChildren(h('h1','Configurações'),link('Exportar dados e personalizações','exportacao'));const nav=h('nav',undefined,'erp-settings-tabs'),area=h('div',undefined,'erp-settings-content');host.append(nav,area);const sections=[['geral','Período e rematrícula',generalSettings],['colegio','Colégio e cores',schoolSettings],['coligadas','Coligadas',companiesSettings],['desconto','Pontualidade',discountSettings],['bolsas','Bolsas',()=>window.EDERPScholarships.settings(root)],['numeracao','Numeração',numberingSettings],['civil','Estados civis',()=>civilSettings(root)],['disciplinas','Tipos de disciplina',()=>window.EDERPHistory.types(root)],['documentos','Documentos dos alunos',()=>window.EDERPFamily.settings(root)],['grupos','Grupos de campos',groupSettings],['campos','Campos adicionais',additionalSettings],['requerimento','Requerimento público',()=>window.EDERPAdmissions.settings(root)],['api','Integração API',()=>window.EDERPExternalApi.settings(root)],['educbank','Educbank',()=>window.EDERPEducbank.settings(root)]];const cache=new Map();let loading=false;
    async function show(id){if(loading)return;settingsTab=id;nav.querySelectorAll('button').forEach(b=>{b.classList.toggle('active',b.dataset.section===id);b.setAttribute('aria-pressed',String(b.dataset.section===id));});for(const [key,panel] of cache)panel.hidden=key!==id;if(cache.has(id))return;loading=true;nav.querySelectorAll('button').forEach(b=>b.disabled=true);const panel=h('section');cache.set(id,panel);area.append(panel);panel.append(message('Carregando seção...'));try{root=panel;panel.replaceChildren();await sections.find(x=>x[0]===id)[2]();}catch(e){panel.replaceChildren(message(e.message,true),button('Tentar novamente',()=>{cache.delete(id);panel.remove();show(id);}));}finally{root=host;loading=false;nav.querySelectorAll('button').forEach(b=>b.disabled=false);}}
    if(caps.admin){sections.push(['microsoft365','Microsoft 365',microsoftSettings]);const remove=h('a','Excluir dados','erp-link-button'),target=new URL(EDERP.admin,location.href);target.searchParams.set('page','ederp-excluir-dados');remove.href=target.href;host.insertBefore(remove,nav);}
    for(const [id,label] of sections){const b=button(label,()=>show(id),true);b.dataset.section=id;nav.append(b);}await show(settingsTab);
  }
  async function microsoftSettings(){
    const section=card('E-mail institucional dos alunos'),out=h('div'),notice=message(''),saveNotice=message('');
    const form=h('form',undefined,'ederp-form'),tools=h('div',undefined,'ederp-tools'),existing=h('section');
    root.append(section);section.append(form,saveNotice,tools,notice,existing,out);
    let page=1,s,total=0,periodSignature='';
    function config(){
      const active=checkbox('ativo','Criar na matrícula e excluir na transferência externa',s.ativo);
      const notify=checkbox('avisar_responsaveis','Avisar responsáveis quando a caixa estiver pronta',s.avisar_responsaveis);
      const state=h('p',s.ativo?'Automação ativa':'Automação desativada');state.setAttribute('role','status');
      active.input.addEventListener('change',()=>{state.textContent=active.input.checked!==s.ativo?'Alteração da automação ainda não salva.':s.ativo?'Automação ativa':'Automação desativada';});
      const automation=h('div');automation.append(active.node,state);
      form.replaceChildren(input('tenant','ID do diretório (tenant)','text',s.tenant).node,
        input('client','ID do aplicativo (cliente)','text',s.client).node,
        input('dominio','Domínio dos alunos','text',s.dominio).node,
        input('sku','Código da licença','text',s.sku).node,automation,notify.node);
      const save=h('button','Salvar configuração');save.type='submit';form.append(save);
      form.onsubmit=e=>{e.preventDefault();action(save,async()=>{
        s=await api('microsoft365/configuracao',{...dataOf(form),ativo:active.input.checked,avisar_responsaveis:notify.input.checked,versao:s.versao},key());
        saveNotice.textContent='Configuração salva.';config();
        try{await load();}catch(e){notice.textContent=e.message;}
      },saveNotice);};
      if(!s.credencial_pronta)form.prepend(h('p','Defina EDERP_M365_SITE_URL e EDERP_M365_CLIENT_SECRET no wp-config.php para ativar.'));
    }
    async function action(control,work,feedback=notice){
      control.disabled=true;
      try{await work();}catch(e){feedback.textContent=e.message;}finally{control.disabled=false;}
    }
    const test=button('Testar conexão',()=>action(test,async()=>{
      const result=await api('microsoft365/testar',{consulta:true},key());notice.textContent=result.disponiveis+' licenças disponíveis.';
    }),true);
    const process=button('Processar fila',()=>action(process,async()=>{
      const result=await api('microsoft365/processar',{confirmado:true},key());notice.textContent=result.processados+' registro(s) processado(s).';await load();
    }),true);
    const previous=button('Anterior',()=>move(page-1),true),next=button('Próxima',()=>move(page+1),true);
    tools.append(test,process);
    function existingStudents(periods,current,settings){
      const canConsult=Boolean(settings.tenant),canEnqueue=canConsult&&settings.credencial_pronta;
      const signature=JSON.stringify([periods,current,canConsult,canEnqueue]);
      if(signature===periodSignature)return;
      const selected=existing.querySelector('select')?.value||String(current||'');
      periodSignature=signature;existing.replaceChildren(h('h3','Alunos já matriculados'));
      if(!periods.length){existing.append(h('p','Nenhum período letivo vigente na coligada selecionada.'));return;}
      const choices=[['','Selecione o período'],...periods.map(p=>[p.codperiodo,p.codigo+' — '+p.descricao])];
      const period=select('codperiodo','Período letivo',choices,periods.some(p=>String(p.codperiodo)===selected)?selected:'');
      const controls=h('div',undefined,'ederp-tools'),status=h('p');status.setAttribute('role','status');
      let checked='',remaining=0;
      function summary(data){return data.disponiveis+' para incluir ('+data.com_email+' com endereço institucional informado) · '+data.na_fila+' já registrados na integração';}
      async function run(work){
        period.input.disabled=consult.disabled=enqueue.disabled=true;
        try{await work();}catch(e){checked='';status.textContent=e.message;}
        finally{period.input.disabled=false;consult.disabled=!canConsult;enqueue.disabled=!canEnqueue||checked!==period.input.value||!remaining;}
      }
      const consult=button('Consultar alunos',()=>run(async()=>{
        const id=period.input.value;if(!id)throw Error('Selecione o período letivo.');
        const data=await api('microsoft365/alunos-existentes?'+new URLSearchParams({codperiodo:id}));
        checked=id;remaining=data.disponiveis;status.textContent=summary(data);
      }),true);
      const enqueue=button('Enfileirar alunos',()=>run(async()=>{
        const id=checked;let count=0;
        while(remaining>0){
          const data=await api('microsoft365/alunos-existentes',{codperiodo:id},key());
          count+=data.enfileirados;remaining=data.disponiveis;
          status.textContent=count+' aluno(s) incluído(s) na fila. '+summary(data);
          if(!data.enfileirados)break;
        }
        page=1;await load();
      }));
      consult.disabled=!canConsult;enqueue.disabled=true;
      period.input.addEventListener('change',()=>{checked='';remaining=0;enqueue.disabled=true;status.textContent='';});
      controls.append(period.node,consult,enqueue);
      if(!canConsult)existing.append(h('p','Salve a configuração do Microsoft 365 para consultar os alunos.'));
      else if(!settings.credencial_pronta)existing.append(h('p','Configure a credencial deste site para enfileirar alunos.'));
      existing.append(controls,status);
    }
    async function move(target){
      previous.disabled=next.disabled=true;
      const before=page;page=target;
      try{await load();}catch(e){page=before;notice.textContent=e.message;previous.disabled=page<=1;next.disabled=page*20>=total;}
    }
    async function load(){
      const data=await api('microsoft365/configuracao?'+new URLSearchParams({page,consulta:key()}));
      total=data.total;
      if(!s||Number(data.configuracao.versao)>Number(s.versao)){s=data.configuracao;config();}
      existingStudents(data.periodos||[],data.periodo_atual,s);
      const actions=row=>{
        if(row.url_acesso){const a=h('a','Acesso inicial','erp-link-button');a.href=row.url_acesso;return [a];}
        if(row.situacao!=='conferir')return [];
        const b=button('Reprocessar',()=>action(b,async()=>{
          await api('microsoft365/'+row.idconta+'/reprocessar',{confirmado:true},key());
          notice.textContent='Aluno recolocado na fila do Microsoft 365.';await load();
        }),true);return [b];
      };
      const cols=[['nome','Aluno',studentName],['upn','Conta Microsoft'],['acao','Ação',v=>v==='excluir'?'Excluir':'Criar'],
        ['situacao','Situação',v=>data.situacoes?.[v]||v],['aviso_status','Aviso aos responsáveis',v=>({pendente:s.avisar_responsaveis?'Pendente':'Desativado',enviado:'Enviado',falha:'Falha',sem_contato:'Sem e-mail de responsável',expirado:'Prazo encerrado'}[v]||'—')],['erro','Detalhe']];
      previous.disabled=page<=1;next.disabled=page*20>=total;
      const pager=h('div',undefined,'ederp-tools erp-pagination');pager.append(previous,h('span','Página '+page),next);
      out.replaceChildren(h('h3','Fila do Microsoft 365'),table(data.items,cols,actions),pager);
    }
    await load();
  }
  async function generalSettings(){const d=await api('configuracoes'),c=card('Período letivo atual','Define o período inicial das consultas e dos formulários. É possível consultar outros períodos sem alterar esta configuração.'),f=h('form',undefined,'ederp-form');
    f.append(select('codperiodo','Período letivo atual',[['','Selecione...'],...d.periodos.map(p=>[String(p.codperiodo),p.codigo+' — '+p.descricao])],String(d.codperiodo||'')).node);f.append(input('texto_apresentacao_rematricula','Apresentação da rematrícula','textarea',d.texto_apresentacao_rematricula).node);f.append(input('texto_bloqueio_rematricula','Mensagem de rematrícula indisponível por parcelas vencidas','textarea',d.texto_bloqueio_rematricula).node);const manual=input('manual_aluno_id','Manual do Aluno','hidden',d.manual_aluno?.id||0,false),manualStatus=h('p',d.manual_aluno?'Manual PDF selecionado.':'Nenhum manual selecionado.');f.append(manual.node,manualStatus,button('Selecionar / enviar Manual do Aluno (PDF)',()=>{
      if(!window.wp?.media){alert('Recarregue a página para acessar a biblioteca de mídia.');return;}const dialog=f.closest('dialog'),frame=wp.media({title:'Manual do Aluno',multiple:false,library:{type:'application/pdf'},button:{text:'Usar PDF'}});frame.on('select',()=>{const a=frame.state().get('selection').first().toJSON();manual.input.value=a.id;manualStatus.textContent=a.filename||a.title;});if(dialog?.open){dialog.dataset.media='open';dialog.close();frame.on('close',()=>{if(dialog.isConnected)dialog.showModal();delete dialog.dataset.media;});}frame.open();
    },true),button('Remover manual',()=>{manual.input.value='0';manualStatus.textContent='Nenhum manual selecionado.';},true));c.append(f);root.append(c);if(!d.periodos.length)c.append(h('p','Cadastre um período em Estrutura acadêmica primeiro.'));bind(f,'configuracoes',()=>dataOf(f),r=>{EDERP.period=r.codperiodo;},'Salvar configuração');
  }
  async function companiesSettings(){const d=await api('coligadas'),c=card('Coligadas / CNPJs','Pessoas e usuários são compartilhados. Cursos, alunos, períodos, turmas e financeiro pertencem à coligada selecionada.'),list=h('div');c.append(button('Cadastrar coligada',()=>edit()),list);root.append(c);
    function edit(row){const box=card(row?'Editar coligada':'Cadastrar coligada'),f=h('form',undefined,'ederp-form');f.dataset.modalAuto='1';f.dataset.modalTransient='1';for(const [name,label]of [['nome','Nome da coligada'],['razao_social','Razão social'],['cnpj','CNPJ']])f.append(input(name,label,'text',row?.[name]||'').node);f.append(select('ativo','Situação',[['1','Ativa'],['0','Inativa']],String(row?.ativo??1)).node);box.append(f);c.append(box);bind(f,'coligadas',()=>({...dataOf(f),...(row?{codcoligada:row.codcoligada,versao:row.versao}:{})}),()=>location.reload(),'Salvar coligada');}
    list.append(table(d.items,[['codcoligada','Código'],['nome','Coligada'],['cnpj','CNPJ'],['ativo','Ativa',v=>Number(v)?'Sim':'Não']],row=>[button('Editar',()=>edit(row),true)]));
  }
  async function numberingSettings(){const d=await api('numeracao-pessoas'),c=card('Numeração de pessoas','Último código utilizado. Se informar 600, a próxima pessoa receberá 601. A sequência avança automaticamente e não pode retroceder.'),f=h('form',undefined,'ederp-form'),value=input('ultimo_codigo','Último código cadastrado','number',d.ultimo_codigo);value.input.min='0';value.input.max='999999999999';f.append(value.node);c.append(h('p','Último código: '+d.ultimo_codigo),f);root.append(c);bind(f,'numeracao-pessoas',()=>({...dataOf(f),versao:d.versao}),()=>numberingRefresh(),'Salvar numeração');function numberingRefresh(){settings();}}
  async function civilSettings(container){const section=card('Estados civis','Cadastre o mesmo código utilizado na sua lista de importação. O código não muda ao editar o nome.'),editor=h('div'),list=h('div');section.append(editor,list);container.append(section);
    function form(row=null){editor.replaceChildren();const f=h('form',undefined,'ederp-form'),id=input('idestado_civil','Código (ID)','number',row?.idestado_civil||''),name=input('nome','Nome do estado civil','text',row?.nome||'');id.input.readOnly=!!row;f.append(id.node,name.node);f.dataset.modalTitle=row?'Editar estado civil':'Cadastrar estado civil';f.dataset.modalAuto='1';f.dataset.modalTransient='1';editor.append(f);bind(f,'estados-civis',()=>({idestado_civil:id.input.value,nome:name.input.value,...(row?{versao:row.versao}:{})}),async()=>{editor.replaceChildren();await load();},'Salvar estado civil');}
    async function load(){try{const rows=await api('estados-civis');list.replaceChildren(table(rows,[['idestado_civil','Código'],['nome','Estado civil']],row=>[button('Editar',()=>form(row),true),removeButton('estados_civis',row,load)]));}catch(e){list.replaceChildren(message(e.message,true));}}section.prepend(button('Cadastrar estado civil',()=>form()));await load();
  }
  async function enrollmentChecklist(){
    root.replaceChildren(backLink('Voltar a matrículas','matriculas'),h('h1','Checklist de matrículas'),message('Carregando filtros...'));
    const [config,filters]=await Promise.all([api('configuracoes'),api('matriculas/filtros')]);
    root.lastChild.remove();
    const form=h('form',undefined,'erp-filter-grid'),period=select('codperiodo','Período letivo',
      [['','Selecione o período'],...config.periodos.map(p=>[p.codperiodo,p.codigo+' — '+p.descricao])]);
    const classroom=select('idturma','Turma',[['','Todas as turmas']]),search=input('search','Nome ou RA','search','',false);
    search.input.maxLength=191;classroom.input.required=false;
    const requested=String(EDERP.period||'');
    period.input.value=config.periodos.some(p=>String(p.codperiodo)===requested)?requested:String(config.codperiodo||'');
    if(period.input.selectedIndex<0)period.input.value='';
    const apply=h('button','Aplicar filtros');apply.type='submit';form.append(period.node,classroom.node,search.node,apply);
    const result=h('div',undefined,'erp-enrollment-checklist'),info=h('span');
    const previous=button('Anterior',()=>load(page-1),true),next=button('Próxima',()=>load(page+1),true);
    const pager=h('div',undefined,'ederp-tools erp-pagination');pager.append(previous,info,next);
    root.append(form,h('p','O envio de usuário e a troca de senha são conferidos para o aluno e os responsáveis acadêmico e financeiro.'),result,pager);
    const roleLabels={aluno:'Aluno',academico:'Responsável acadêmico',financeiro:'Responsável financeiro'};
    function check(done,detail=''){
      const icon=h('span',done?'✓':'—','erp-checklist-mark'+(done?' is-done':''));
      const state=done?'Concluído':'Pendente';
      icon.setAttribute('role','img');icon.setAttribute('aria-label',detail?state+'. '+detail:state);
      icon.title=detail||state;
      return icon;
    }
    const byRole=records=>Object.entries(roleLabels).map(([key,label])=>label+': '+(records[key]?'concluído':'pendente')).join(' · ');
    const columns=[
      ['ra','RA'],['aluno','Aluno',studentName],['turma','Turma'],
      ['matriculado','Matriculado',(done,row)=>check(done,statusLabel(row.situacao))],
      ['documentos','Envio de documentos',done=>check(done)],
      ['envio_usuario','Envio de usuário',(done,row)=>check(done,byRole(row.envio_por_papel))],
      ['senha_alterada','Senha alterada',(done,row)=>check(done,byRole(row.senha_por_papel))],
      ['contrato_assinado','Contrato assinado',done=>check(done)],
    ];
    let page=1,serial=0,applied;
    function classes(){
      const selected=classroom.input.value;
      classroom.input.replaceChildren(new Option('Todas as turmas',''),...filters.turmas
        .filter(t=>String(t.codperiodo)===period.input.value).map(t=>new Option(t.nome,t.idturma)));
      if([...classroom.input.options].some(o=>o.value===selected))classroom.input.value=selected;
    }
    async function load(target=1){
      const turn=++serial;
      previous.disabled=next.disabled=true;pager.hidden=true;
      if(!applied.codperiodo){result.replaceChildren(message('Selecione um período letivo.'));return;}
      result.replaceChildren(message('Carregando checklist...'));
      try{
        const data=await api('matriculas/checklist?'+new URLSearchParams({...applied,page:target}));
        if(turn!==serial)return;
        page=data.page;
        if(!data.items.length){
          result.replaceChildren(message('Nenhum aluno encontrado para estes filtros.'));
          return;
        }
        const mailColumn=['email_institucional','E-mail institucional',record=>check(record?.situacao==='ativa',record?.rotulo||'Aguardando criação')];
        const environment=data.educbank_ambiente==='sandbox'?'Sandbox':'Produção';
        const educbankColumn=['educbank_enviado','Educbank',done=>check(done,done?'Matrícula confirmada no Educbank · '+environment:'Envio da matrícula sem confirmação')];
        const visibleColumns=[...columns,educbankColumn];
        if(data.microsoft365)visibleColumns.push(mailColumn);
        const grid=table(data.items,visibleColumns);grid.querySelector('table').setAttribute('aria-label','Checklist de matrículas');
        result.replaceChildren(grid);
        info.textContent=data.total+' aluno(s) · Página '+page;
        previous.disabled=page<=1;next.disabled=page*data.per_page>=data.total;pager.hidden=previous.disabled&&next.disabled;
      }catch(e){if(turn===serial)result.replaceChildren(message(e.message,true));}
    }
    function refresh(){applied=dataOf(form);return load();}
    period.input.addEventListener('change',()=>{classes();refresh();});
    form.addEventListener('submit',e=>{e.preventDefault();refresh();});
    classes();await refresh();
  }
  async function enrollmentList(){
    const [config,filters]=await Promise.all([api('configuracoes'),api('matriculas/filtros')]);
    const heading=h('header',undefined,'erp-page-heading erp-enrollment-heading');
    const toolbar=h('div',undefined,'erp-enrollment-toolbar');
    toolbar.append(button('Matricular aluno',()=>batchEnrollment()),link('Checklist de matrículas','matriculas',{aba:'checklist'}));
    heading.append(h('h1','Matrículas'),toolbar);
    root.replaceChildren(heading);
    const f=h('form',undefined,'erp-filter-grid'),result=h('div',undefined,'erp-enrollment-directory'),nav=h('div',undefined,'ederp-tools');root.append(f,result,nav);let page=1,serial=0;
    const period=select('codperiodo','Período letivo',[['todos','Todos os períodos'],...config.periodos.map(p=>[String(p.codperiodo),p.codigo+' — '+p.descricao])],String(EDERP.period||config.codperiodo||'todos'));
    const course=select('idcurso','Curso',[['','Todos os cursos'],...filters.cursos.map(c=>[c.idcurso,c.nome])]),shift=select('idturno','Turno',[['','Todos os turnos'],...filters.turnos.map(t=>[t.idturno,t.nome])]),classroom=select('idturma','Turma',[['','Todas as turmas']]);
    function classes(){const previous=classroom.input.value;classroom.input.replaceChildren(new Option('Todas as turmas',''));filters.turmas.filter(t=>(period.input.value==='todos'||String(t.codperiodo)===period.input.value)&&(!course.input.value||String(t.idcurso)===course.input.value)&&(!shift.input.value||String(t.idturno)===shift.input.value)).forEach(t=>classroom.input.append(new Option(t.nome,t.idturma)));if([...classroom.input.options].some(o=>o.value===previous))classroom.input.value=previous;}
    for(const s of [period,course,shift])s.input.addEventListener('change',classes);classes();
    f.append(period.node,course.node,shift.node,classroom.node,input('search','Nome ou RA','search','',false).node,select('status','Situação',[['','Todas'],['reservado','Reservado'],['cursando','Cursando'],['transferencia_externa','Transferência externa'],['aprovado','Aprovado'],['reprovado','Reprovado'],['cancelada','Cancelada']],'').node,select('tipo_aluno','Tipo de aluno',[['','Todos'],['REGULAR','REGULAR'],['AEE','AEE']]).node,select('origem','Origem',[['','Todas'],['secretaria','Secretaria'],['portal','Portal'],['reprovacao','Reprovação']]).node,input('data_inicio','Matriculado a partir de','date','',false).node,input('data_fim','Matriculado até','date','',false).node);
    f.querySelectorAll('select').forEach(s=>s.required=false);const submit=h('button','Aplicar filtros');submit.type='submit';f.append(submit);const info=h('span'),prev=button('Anterior',()=>{page--;load();},true),next=button('Próxima',()=>{page++;load();},true);nav.append(prev,info,next);
    async function load(){const turn=++serial;result.replaceChildren(message('Carregando matrículas...'));try{const d=await api('matriculas?'+new URLSearchParams({...dataOf(f),page}));if(turn!==serial)return;result.replaceChildren(table(d.items,[['ra','RA'],['aluno','Aluno',studentName],['turma','Turma'],['turno_codigo','Turno',(v,r)=>enrollmentCode(v,r,'turno')],['curso_codigo','Curso',(v,r)=>enrollmentCode(v,r,'curso')],['periodo','Período'],['status','Situação',enrollmentBadge],['tipo_aluno','Tipo'],['data_matricula','Matrícula',date]],r=>[link('Abrir ficha','alunos',{aluno:r.idaluno,aba:'matriculas'}),...(caps.admin?[removeButton('matriculas',r,load)]:[])]));nav.classList.add('erp-pagination');info.textContent=`${d.total} matrículas · Página ${page}`;prev.disabled=page===1;next.disabled=page*20>=d.total;}catch(e){if(turn===serial)result.replaceChildren(message(e.message,true));}}
    f.addEventListener('submit',e=>{e.preventDefault();page=1;load();});await load();
  }
  async function batchEnrollment(){root.querySelector('[data-batch-enrollment]')?.remove();const container=card('Matricular aluno');container.dataset.batchEnrollment='1';root.append(container);
    const f=h('form',undefined,'ederp-form'),period=picker('codperiodo','Período letivo','periodos_letivos'),course=picker('idcurso','Curso','cursos'),shift=picker('idturno','Turno','turnos');course.input.required=true;shift.input.required=true;
    const classroom=picker('idturma','Turma','turmas',()=>({codperiodo:period.input.value,idcurso:course.input.value,idturno:shift.input.value}));f.append(period.node,course.node,shift.node,classroom.node);const payment=paymentFields(f,classroom);for(const p of [period,course,shift])p.input.addEventListener('change',()=>classroom.reload());f.dataset.modalAuto='1';container.append(f);f.prepend(h('p','Selecione até 100 alunos para a mesma turma. A confirmação gera contrato e parcelas de cada aluno.'));
    const search=h('div',undefined,'ederp-tools'),q=input('','Buscar aluno por nome ou RA','search','',false),list=h('div'),chosen=h('div',undefined,'erp-selected'),nav=h('div',undefined,'ederp-tools'),info=h('p');const selected=new Map();let page=1,rows=[],serial=0;
    const prev=button('Anterior',()=>{page--;load();},true),next=button('Próxima',()=>{page++;load();},true);nav.append(prev,next);search.append(q.node,button('Buscar alunos',()=>{page=1;load();},true));f.append(search,info,chosen,list,nav);
    function paint(){payment.students([...selected.values()]);chosen.replaceChildren();info.textContent=selected.size+' alunos selecionados';selected.forEach(a=>chosen.append(button(a.nome+' · RA '+a.ra+' · Remover',()=>{selected.delete(String(a.idaluno));paint();draw();},true)));}
    function draw(){list.replaceChildren(button('Selecionar alunos desta página',()=>{rows.filter(a=>Number(a.ativo)).forEach(a=>{if(selected.size<100)selected.set(String(a.idaluno),a);});paint();draw();},true));rows.forEach(a=>{const c=checkbox('',a.nome+' · RA '+a.ra+(Number(a.ativo)?'':' · Inativo'),selected.has(String(a.idaluno)));c.input.disabled=!Number(a.ativo);c.input.removeAttribute('name');c.input.onchange=()=>{if(c.input.checked){if(selected.size>=100){c.input.checked=false;return;}selected.set(String(a.idaluno),a);}else selected.delete(String(a.idaluno));paint();};list.append(c.node);});}
    async function load(){const turn=++serial;try{const d=await api('secretaria/alunos?'+new URLSearchParams({search:q.input.value,page,bolsas_aluno:'1'}));if(turn!==serial)return;rows=d.items;draw();prev.disabled=page===1;next.disabled=page*20>=d.total;}catch(e){list.replaceChildren(message(e.message,true));}}
    bind(f,'matriculas/lote',()=>{if(!selected.size)throw Error('Selecione pelo menos um aluno.');return {codperiodo:period.value(),idturma:classroom.value(),alunos:[...selected.keys()],...payment.data()};},async r=>{selected.clear();await enrollmentList();root.insertBefore(message(r.total+' aluno(s) matriculado(s) com sucesso. Contratos e parcelas gerados.'),root.children[1]);},'Confirmar matrícula dos selecionados');paint();await load();
  }
  let activeMeetingEditor=null;
  function disposeMeetingEditor(){
    if(activeMeetingEditor){
      const id=activeMeetingEditor;activeMeetingEditor=null;
      window.wp?.editor?.remove?.(id);
    }
  }

  function meetingEditor(text){
    const node=h('div',undefined,'erp-meeting-field'),label=h('label','Corpo do atendimento'),body=h('textarea',text);
    body.id='erp-meeting-editor-'+key();
    body.name='texto';body.rows=14;label.htmlFor=body.id;
    node.append(label,body);
    let ready=false;
    function fallback(){
      const doc=window.EDERPContractDocument.render(text,'html');
      body.value=doc.innerText||doc.textContent;
      return body.value;
    }
    let plainText;
    return {
      node,
      mount(status,save){
        const id=body.id;
        if(!window.wp?.editor?.initialize||!window.tinymce){
          plainText=fallback();
          status.textContent='Não foi possível carregar o editor visual. Recarregue a página para tentar novamente.';
          return;
        }
        activeMeetingEditor=id;
        save.disabled=true;
        let timer=setTimeout(()=>{
          if(ready||activeMeetingEditor!==id)return;
          disposeMeetingEditor();
          plainText=fallback();
          save.disabled=false;
          status.textContent='O editor visual não carregou. Recarregue a página para tentar novamente.';
        },7000);
        window.wp.editor.initialize(id,{
          mediaButtons:false,quicktags:false,
          tinymce:{
            plugins:'lists paste link textcolor colorpicker fullscreen hr',
            menubar:false,branding:false,resize:true,height:390,
            toolbar1:'undo redo | formatselect fontsizeselect | bold italic underline strikethrough | forecolor backcolor | removeformat',
            toolbar2:'fontselect | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | blockquote hr | link unlink | fullscreen',
            font_formats:'Arial=arial,sans-serif;Geórgia=georgia,serif;Times New Roman=times new roman,serif;Monoespaçada=monospace',
            fontsize_formats:'10pt 11pt 12pt 14pt 16pt 18pt 24pt 32pt',
            block_formats:'Parágrafo=p;Título 1=h1;Título 2=h2;Título 3=h3;Citação=blockquote',
            paste_data_images:false,
            setup(editor){
              editor.on('init',()=>{
                clearTimeout(timer);timer=null;
                if(activeMeetingEditor!==id){editor.remove();return;}
                ready=true;
                editor.getContentAreaContainer()?.querySelector('iframe')?.setAttribute('title','Corpo do atendimento');
                save.disabled=false;
              });
              editor.on('remove',()=>clearTimeout(timer));
            }
          }
        });
      },
      value(){
        const instance=ready?window.tinymce?.get(body.id):null;
        if(instance)return instance.getContent();
        if(body.value===plainText)return text??'';
        const plain=h('div');plain.textContent=body.value;
        return plain.innerHTML;
      }
    };
  }

  async function downloadMeeting(path,control,status){
    control.disabled=true;
    status.textContent='Gerando PDF...';
    try{
      const file=await api(path);
      if(file.mime!=='application/pdf'||typeof file.conteudo!=='string')throw Error('O servidor não retornou um PDF válido.');
      const raw=atob(file.conteudo);
      if(!raw.startsWith('%PDF-'))throw Error('O servidor não retornou um PDF válido.');
      const bytes=Uint8Array.from(raw,char=>char.charCodeAt(0));
      const href=URL.createObjectURL(new Blob([bytes],{type:'application/pdf'})),download=h('a');
      download.href=href;download.download=file.nome||'atendimento.pdf';
      document.body.append(download);download.click();download.remove();
      setTimeout(()=>URL.revokeObjectURL(href),60000);
      status.textContent='';
    }catch(error){status.textContent=error.message;}
    finally{control.disabled=false;}
  }

  async function meetingRecords(container,student,initial=null){
    const base='atendimentos/alunos/'+student;
    const header=h('header',undefined,'erp-page-heading'),results=h('div');
    header.append(h('h2','Atendimentos'));
    container.replaceChildren(header,results);
    let today='',page=1,serial=0;
    const create=button('Novo atendimento',()=>edit(null));header.append(create);create.disabled=true;
    async function load(target=1,cached=null,notice=''){
      disposeMeetingEditor();
      const turn=++serial;
      results.replaceChildren(message('Carregando atendimentos...'));
      try{
        const data=cached??await api(base+'?page='+target);
        if(turn!==serial||!container.isConnected)return;
        today=data.hoje;page=data.page;create.disabled=false;
        results.replaceChildren();
        if(notice)results.append(message(notice));
        if(!data.items.length)results.append(h('p','Nenhum atendimento registrado para este aluno.'));
        for(const row of data.items){
          const item=h('article',undefined,'ederp-card erp-meeting-item');
          const open=button(row.titulo,()=>openRecord(row.idatendimento),true);open.classList.add('erp-meeting-open');
          item.append(open,h('p',date(row.data_atendimento)+' · '+row.periodo_snapshot+' · '+row.turma_snapshot));
          results.append(item);
        }
        if(page>1||data.more){
          const pager=h('nav',undefined,'ederp-tools erp-pagination');
          const back=button('Anterior',()=>load(page-1),true),next=button('Próxima',()=>load(page+1),true);
          back.disabled=page<=1;next.disabled=!data.more;pager.append(back,h('span','Página '+page),next);results.append(pager);
        }
      }catch(error){if(turn===serial)results.replaceChildren(message(error.message,true));}
    }
    async function openRecord(id){
      disposeMeetingEditor();
      const turn=++serial;results.replaceChildren(message('Carregando documento...'));
      try{
        const row=await api(base+'/'+id);
        if(turn!==serial||!container.isConnected)return;
        const doc=card(row.titulo);doc.classList.add('erp-meeting-page');
        const tools=h('div',undefined,'ederp-tools'),pdfStatus=message('');
        const download=button('Baixar PDF',()=>downloadMeeting(base+'/'+row.idatendimento+'/pdf',download,pdfStatus),true);
        tools.append(button('Voltar aos atendimentos',()=>load(page),true),button('Editar atendimento',()=>edit(row)),download);
        if(caps.deleteMeetings){
          const requestKey=key(),feedback=message('');
          const remove=button('Excluir atendimento',async()=>{
            if(!window.confirm('Excluir definitivamente este atendimento?'))return;
            remove.disabled=true;
            try{
              await api(base+'/'+row.idatendimento+'/excluir',{versao:row.versao},requestKey);
              await load(page,null,'Atendimento excluído.');
            }catch(error){feedback.textContent=error.message;remove.disabled=false;}
          },true);
          remove.classList.add('erp-meeting-delete');tools.append(remove,feedback);
        }
        doc.append(h('p','RA '+row.ra_snapshot+' · '+row.nome_snapshot+' · '+date(row.data_atendimento)+' · '+row.periodo_snapshot+' · '+row.turma_snapshot));
        const body=window.EDERPContractDocument.render(row.texto,'html');body.classList.add('erp-meeting-body');
        doc.append(h('p','Atendimento realizado por: '+row.realizado_por_nome),tools,pdfStatus,body);results.replaceChildren(doc);
      }catch(error){if(turn===serial)results.replaceChildren(message(error.message,true),button('Voltar aos atendimentos',()=>load(page),true));}
    }
    async function edit(row){
      disposeMeetingEditor();
      const turn=++serial;
      results.replaceChildren(message('Carregando profissionais...'));
      try{
        const team=await api('atendimentos/profissionais');
        if(turn!==serial||!container.isConnected)return;
        const content=card(row?.titulo||'Novo atendimento'),form=h('form',undefined,'ederp-form erp-meeting-form');
        const attended=input('data_atendimento','Data do atendimento','date',row?.data_atendimento||today);
        const options=team.items.map(person=>[String(person.id),person.nome]);
        const previous=String(row?.realizado_por_wp_user_id||'');
        if(previous&&!options.some(([id])=>id===previous))options.push([previous,row.realizado_por_nome+' (registro anterior)']);
        const author=String(row?row.autor_wp_user_id:team.atual);
        const selected=previous||(options.some(([id])=>id===author)?author:'');
        const professional=select('realizado_por_wp_user_id','Atendimento realizado por',[
          ['',options.length?'Selecione o profissional':'Nenhum coordenador ou orientador cadastrado'],...options
        ],selected);
        const rich=meetingEditor(row?.texto);
        form.dataset.modalInline='1';
        form.append(attended.node,professional.node,rich.node,button('Cancelar',()=>row?openRecord(row.idatendimento):load(page),true));
        content.classList.add('erp-meeting-page');content.append(form);results.replaceChildren(content);
        const controls=bind(form,base+(row?'/'+row.idatendimento:''),()=>({
          data_atendimento:attended.input.value,texto:rich.value(),realizado_por_wp_user_id:professional.input.value,
          ...(row?{versao:row.versao}:{})
        }),()=>load(row?page:1,null,'Atendimento salvo.'),'Salvar atendimento');
        rich.mount(controls.feedback,controls.submit);
        attended.input.focus();
      }catch(error){
        if(turn===serial)results.replaceChildren(message(error.message,true),button('Voltar aos atendimentos',()=>load(page),true));
      }
    }
    await load(1,initial);
  }

  async function meetingDirectory(){
    if(!caps.meetings)return;
    if(studentId){
      const data=await api('atendimentos/alunos/'+studentId);
      root.replaceChildren(backLink('Voltar a atendimentos','atendimentos'),h('h1',data.aluno.nome),h('p','RA '+data.aluno.ra));
      const section=h('section');root.append(section);return meetingRecords(section,studentId,data);
    }
    root.replaceChildren(h('h1','Atendimentos'));
    const form=h('form',undefined,'ederp-tools'),search=input('search','Buscar aluno por nome ou RA','search','',false);
    const submit=h('button','Buscar');submit.type='submit';form.append(search.node,submit);
    const results=h('div');root.append(form,results);let serial=0;
    async function load(page=1){
      const turn=++serial;results.replaceChildren(message('Buscando alunos...'));
      try{
        const data=await api('atendimentos/alunos?'+new URLSearchParams({search:search.input.value,page}));
        if(turn!==serial)return;
        const name=(value,row)=>{
          const anchor=h('a',value,'erp-record-link');anchor.href=url('atendimentos',{aluno:row.idaluno});return anchor;
        };
        results.replaceChildren(table(data.items,[['ra','RA'],['nome','Aluno',name]]));
        if(page>1||data.more){
          const pager=h('nav',undefined,'ederp-tools erp-pagination');
          const prev=button('Anterior',()=>load(page-1),true),next=button('Próxima',()=>load(page+1),true);
          prev.disabled=page<=1;next.disabled=!data.more;pager.append(prev,h('span','Página '+page),next);results.append(pager);
        }
      }catch(error){if(turn===serial)results.replaceChildren(message(error.message,true));}
    }
    form.onsubmit=event=>{event.preventDefault();load();};
    await load();
  }
  window.EDERPContractDiscounts={open:discountContracts};if(root.hasAttribute('data-erp-contracts'))return;
  Promise.resolve(screen==='alunos'?students():screen==='atendimentos'?meetingDirectory():screen==='pessoas'?people():screen==='matriculas'?enrollment():screen==='rematriculas'?offers():screen==='configuracoes'?settings():screen==='professores'?window.EDERPCurriculum.view(root,'professores'):academic()).catch(e=>root.replaceChildren(message(e.message,true),link('Voltar aos alunos','alunos')));
})();
