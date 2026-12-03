(()=>{'use strict';
const h=(tag,text,cls)=>{const n=document.createElement(tag);if(text!==undefined)n.textContent=text;if(cls)n.className=cls;return n;},button=(text,fn)=>{const b=h('button',text);b.type='button';b.onclick=fn;return b;},money=value=>String(value??'0').trim().replace(/\./g,String(value).includes(',')?'':'.').replace(',','.'),cents=value=>{const v=money(value);if(!/^\d+(\.\d{1,2})?$/.test(v))throw Error('Confira os valores das bolsas.');const [a,b='']=v.split('.');return BigInt(a)*100n+BigInt(b.padEnd(2,'0'));},br=value=>(value/100n).toLocaleString('pt-BR')+','+String(value%100n).padStart(2,'0');
const key=()=>crypto.randomUUID();
async function api(path,body,id){const response=await fetch(EDERP.root+path,{method:body?'POST':'GET',credentials:'same-origin',cache:'no-store',headers:{'X-WP-Nonce':EDERP.nonce,...(body?{'Content-Type':'application/json','Idempotency-Key':id||key()}:{})},...(body?{body:JSON.stringify(body)}:{})});const data=await response.json();if(!response.ok)throw Error(data.message||'Não foi possível concluir a operação de bolsas.');return data;}
function field(parent,label,value='',type='text'){const box=h('label',label),input=h(type==='textarea'?'textarea':'input');if(type!=='textarea')input.type=type;input.value=value??'';input.required=true;input.setAttribute('aria-label',label);if(type==='number'){input.min='1';input.step='1';}box.append(input);parent.append(box);return input;}
function select(parent,label,items,value=''){const box=h('label',label),input=h('select');input.setAttribute('aria-label',label);for(const [v,text] of items)input.append(new Option(text,v));input.value=String(value);box.append(input);parent.append(box);return input;}
function dialog(title,opener=document.activeElement){
 const shell=h('div',undefined,'ederp'),d=h('dialog',undefined,'erp-form-dialog erp-scholarships-dialog'),header=h('header',undefined,'erp-modal-header'),body=h('div',undefined,'erp-modal-body'),f=h('form',undefined,'ederp-form'),feedback=h('p',undefined,'erp-feedback'),heading=h('h2',title);
 const close=button('Fechar',()=>{if(f.dataset.saving!=='1')d.close();});close.classList.add('erp-secondary');
 heading.id='erp-scholarship-'+key();d.setAttribute('aria-labelledby',heading.id);feedback.setAttribute('role','status');header.append(heading,close);body.append(f,feedback);d.append(header,body);shell.append(d);d.addEventListener('cancel',e=>{if(f.dataset.saving==='1')e.preventDefault();});d.addEventListener('close',()=>{shell.remove();if(opener?.isConnected)opener.focus();});document.body.append(shell);d.showModal();return {d,f,feedback};
}
function submit(ui,text,path,body,success){const save=h('button',text);save.type='submit';ui.f.append(save);let last='',id='';ui.f.onsubmit=async e=>{e.preventDefault();if(ui.f.dataset.saving==='1'||!ui.f.reportValidity())return;try{const data=body(),encoded=JSON.stringify(data);if(encoded!==last){last=encoded;id=key();}ui.f.dataset.saving='1';save.disabled=true;ui.feedback.textContent='Salvando e recalculando...';const result=await api(path,data,id);await success(result);ui.d.close();}catch(error){ui.feedback.textContent=error.message;ui.feedback.className='erp-feedback error';}finally{ui.f.dataset.saving='0';save.disabled=false;}};}
function labelRule(row){return row.forma_calculo==='percentual'?String(row.valor).replace('.',',')+'%':'R$ '+br(cents(row.valor))+' por parcela';}
function benefitDetails(fields){
 const grid=h('dl',undefined,'erp-record-grid erp-record-panel');
 for(const [label,value,wide] of fields){const item=h('div',undefined,wide?'erp-record-wide':'');item.append(h('dt',label),h('dd',value));grid.append(item);}
 return grid;
}
function grantDetails(grant){
 return benefitDetails([['Desconto',String(grant.percentual).replace('.',',')+'%'],['Situação',Number(grant.ativo)?'Ativa':'Inativa'],['Descrição',grant.descricao||'Não informada',true]]);
}
function picker(parent,count,onchange){const box=h('fieldset',undefined,'erp-scholarship-picker');box.append(h('legend','Bolsas cadastradas'),h('p','Selecione uma ou mais bolsas. Bolsas percentuais usam a parcela total como base e definem o valor em dia. Bolsas em reais reduzem a parcela total e mantêm a pontualidade adicional.'));const status=h('p','Carregando bolsas...');box.append(status);parent.append(box);let ready=false,failed=false;const controls=[];
 api('bolsas').then(data=>{for(const row of data.items.filter(r=>Number(r.ativo))){const article=h('article',undefined,'erp-scholarship-option'),checkBox=h('label',undefined,'ederp-check'),check=h('input');check.type='checkbox';checkBox.append(check,h('span',row.nome+' · '+labelRule(row)));article.append(checkBox);const ranges=h('div',undefined,'erp-scholarship-ranges'),first=field(ranges,'Da parcela',1,'number'),last=field(ranges,'Até a parcela',count.value||12,'number');first.disabled=last.disabled=true;first.max=last.max=count.value||'120';article.append(ranges);box.append(article);const item={row,check,first,last,previous:Number(count.value||12)};controls.push(item);check.onchange=()=>{first.disabled=last.disabled=!check.checked;onchange();};for(const control of [first,last])control.addEventListener('input',onchange);}ready=true;status.textContent=EDERP.caps?.admin?'Bolsas integral e 50% são padrões. Novas bolsas podem ser cadastradas em Configurações → Bolsas.':'Selecione as bolsas disponibilizadas para esta coligada.';onchange();}).catch(error=>{failed=true;status.textContent=error.message;status.className='erp-feedback error';});
 count.addEventListener('input',()=>{const n=Number(count.value||0);for(const c of controls){if(Number(c.last.value)===c.previous)c.last.value=String(n||1);c.first.max=c.last.max=String(n||120);c.previous=n;}onchange();});
 return {data(){if(!ready)throw Error(failed?'Recarregue a tela para consultar as bolsas.':'Aguarde carregar as bolsas.');return controls.filter(c=>c.check.checked).map(c=>({idbolsa:c.row.idbolsa,bolsa_versao:c.row.versao,parcela_inicio:c.first.value,parcela_fim:c.last.value}));},rules(){if(!ready)return [];return controls.filter(c=>c.check.checked).map(c=>({...c.row,parcela_inicio:Number(c.first.value),parcela_fim:Number(c.last.value)}));}};
}
function summary(plan,count,manual,rules=[]){const n=Number(count);if(!Number.isInteger(n)||n<1||n>120)throw Error('Confira o número de parcelas.');const total=cents(plan.valor_anuidade),discount=cents(manual),punctuality=cents(plan.pontualidade_valor||'0.00');if(total-punctuality*BigInt(n)-discount<BigInt(n))throw Error('O valor do plano deve superar a pontualidade e os descontos manuais.');const base=total/BigInt(n),rest=total%BigInt(n),part=discount/BigInt(n),discountRest=discount%BigInt(n),faces=[],onTime=[];let sum=0n;
 for(let i=0;i<n;i++){const original=base+(BigInt(i)<rest?1n:0n),cash=part+(BigInt(i)<discountRest?1n:0n);let percent=0n,fixed=0n;for(const r of rules){if(r.parcela_inicio<1||r.parcela_fim>n||r.parcela_inicio>r.parcela_fim)throw Error('Confira a faixa de parcelas das bolsas.');if(i+1<r.parcela_inicio||i+1>r.parcela_fim)continue;if(r.forma_calculo==='percentual')percent+=cents(r.valor);else fixed+=cents(r.valor);}if(percent>10000n)throw Error('A soma das bolsas percentuais não pode superar 100%.');const nominal=(original*percent+5000n)/10000n;if(percent>0n&&nominal+fixed<punctuality)throw Error('A bolsa percentual não pode aumentar a parcela. Confira o percentual e a pontualidade.');const remaining=original-cash-fixed-nominal;if(remaining<0n)throw Error('Bolsas e descontos ultrapassam o valor da parcela.');const face=percent>0n?(remaining===0n?0n:remaining+punctuality):remaining;faces.push(face);onTime.push(face>punctuality?face-punctuality:0n);sum+=face;}
 const range=values=>{const low=values.reduce((a,b)=>a<b?a:b),high=values.reduce((a,b)=>a>b?a:b);return 'R$ '+br(low)+(low!==high?' a R$ '+br(high):'');};return 'Mensalidade-base: R$ '+br(base)+(rest?' (centavos distribuídos)':'')+' · '+n+' parcelas, sem desconto de pontualidade: '+range(faces)+' · Em dia: '+range(onTime)+' · Total das parcelas: R$ '+br(sum)+'.';
}
async function settings(root){const card=h('section',undefined,'ederp-card erp-scholarship-catalog');root.append(card);async function load(){const data=await api('bolsas');card.replaceChildren(h('h2','Cadastro de bolsas'),h('p','Bolsas integral e 50% são padrões. Cadastre outras condições em percentual ou valor fixo por parcela. A edição do cadastro vale para novas concessões; benefícios já aplicados mantêm sua regra.'),button('Cadastrar bolsa',()=>edit()));for(const row of data.items){const article=h('article',undefined,'erp-scholarship-card');const details=[['Desconto',labelRule(row)],['Situação',Number(row.ativo)?'Ativa':'Inativa']];if(row.descricao)details.push(['Descrição',row.descricao,true]);article.append(h('h3',row.nome),benefitDetails(details));article.append(button('Editar bolsa',()=>edit(row)));card.append(article);}}
 function edit(row){const ui=dialog(row?'Editar bolsa':'Cadastrar bolsa'),name=field(ui.f,'Nome da bolsa',row?.nome||''),description=field(ui.f,'Descrição',row?.descricao||'','textarea'),type=select(ui.f,'Forma de cálculo',[['percentual','Percentual da parcela total'],['valor','Valor fixo por parcela']],row?.forma_calculo||'percentual'),value=field(ui.f,'Percentual (%) ou valor por parcela (R$)',row?.valor||''),active=select(ui.f,'Situação',[['1','Ativa'],['0','Inativa']],row?.ativo??1);description.required=false;if(row?.codigo_padrao){type.disabled=true;value.readOnly=true;ui.f.append(h('p','O percentual desta bolsa padrão é fixo. Para outra condição, cadastre uma nova bolsa.'));}submit(ui,'Salvar bolsa','bolsas',()=>({nome:name.value,descricao:description.value,forma_calculo:type.value,valor:money(value.value),ativo:active.value,...(row?{idbolsa:row.idbolsa,versao:row.versao}:{})}),load);}
 await load();}
async function manage(contract,changed=async()=>{}){const ui=dialog('Bolsas cadastradas · '+contract.numero),area=h('div',undefined,'erp-scholarship-management');area.style.gridColumn='1 / -1';ui.f.append(area);ui.f.onsubmit=e=>e.preventDefault();let catalogue=[];async function load(result){const [data,definitions]=await Promise.all([api('contratos/'+contract.idcontrato+'/bolsas'),api('bolsas')]);contract=data.contrato;catalogue=definitions.items;area.replaceChildren(h('p','Escolha as parcelas para cada bolsa. Parcelas e lançamentos sem pagamento serão recalculados juntos; baixas e encargos registrados são preservados.'),button('Aplicar bolsa cadastrada',()=>edit()));if(result)area.append(h('p',(result.parcelas_alteradas||0)+' parcelas recalculadas; '+(result.parcelas_preservadas||0)+' com pagamento preservadas.'));area.append(h('p','Total atual do contrato: R$ '+br(cents(contract.valor_liquido_total))));if(data.bolsas_aluno?.length)area.append(contractStudentGrants(data.bolsas_aluno));for(const row of data.items){const article=h('article',undefined,'erp-scholarship-card');article.append(h('h3',row.nome_snapshot),benefitDetails([['Desconto',labelRule(row)],['Parcelas',row.parcela_inicio+' a '+row.parcela_fim],['Situação',!Number(row.ativo)?'Retirada':Number(row.habilitado)?'Habilitada':'Suspensa a partir da alteração']]));if(Number(row.ativo))article.append(button('Editar faixa e situação',()=>edit(row)),button('Retirar bolsa',()=>remove(row)));area.append(article);}}
 async function done(result){await load(result);await changed();}
 function edit(row){const form=dialog(row?'Editar faixa e situação da bolsa':'Aplicar bolsa cadastrada');let choice;if(!row)choice=select(form.f,'Bolsa',[['','Selecione...'],...catalogue.filter(b=>Number(b.ativo)).map(b=>[String(b.idbolsa),b.nome+' · '+labelRule(b)])],'');else form.f.append(h('p',row.nome_snapshot+' · '+labelRule(row)));const first=field(form.f,'Da parcela',row?.parcela_inicio||1,'number'),last=field(form.f,'Até a parcela',row?.parcela_fim||contract.quantidade_parcelas,'number');first.max=last.max=String(contract.quantidade_parcelas);let enabled,from;if(row){enabled=select(form.f,'Situação da concessão',[['1','Habilitada'],['0','Suspensa']],row.habilitado);from=field(form.f,'Aplicar alterações a partir da parcela',1,'number');from.max=String(contract.quantidade_parcelas);form.f.append(h('p','Parcelas anteriores mantêm as regras já registradas.'));}
 submit(form,'Aplicar e recalcular',row?'bolsas-concedidas/'+row.idconcessao+'/editar':'contratos/'+contract.idcontrato+'/bolsas',()=>{const base={parcela_inicio:first.value,parcela_fim:last.value};if(row)return {...base,versao:row.versao,habilitado:enabled.value,aplicar_a_partir:from.value};const selected=catalogue.find(b=>String(b.idbolsa)===choice.value);if(!selected)throw Error('Selecione a bolsa.');return {...base,idbolsa:selected.idbolsa,bolsa_versao:selected.versao};},done);}
 function remove(row){const form=dialog('Retirar '+row.nome_snapshot),from=field(form.f,'Retirar a partir da parcela',1,'number');from.max=String(contract.quantidade_parcelas);form.f.append(h('p','Os lançamentos sem pagamento serão recalculados. Pagamentos existentes permanecerão intactos.'));submit(form,'Retirar e recalcular','bolsas-concedidas/'+row.idconcessao+'/retirar',()=>({versao:row.versao,aplicar_a_partir:from.value}),done);}
 await load();}
function contractStudentGrants(rows){
 const section=h('section',undefined,'erp-scholarship-management');
 if(rows?.length){
  section.append(h('h3','Bolsas do aluno'));
  for(const grant of rows){
   const item=h('article',undefined,'erp-scholarship-card');
   item.append(h('h4',grant.titulo),grantDetails(grant));
   section.append(item);
  }
 }
 return section;
}
async function studentPanel(area,id,changed=async()=>{}){
 const path='bolsas-alunos/'+id;
 async function load(result){
  const data=await api(path);
  const student=h('h3');student.append(window.EDERPRecordLinks?.student(data.aluno.idaluno,data.aluno.nome)??data.aluno.nome,' · RA '+data.aluno.ra);area.replaceChildren(student,button('Cadastrar bolsa do aluno',()=>editGrant()));
  if(result){
   const count=(n,one,many)=>n+' '+(Number(n)===1?one:many);
   const status=h('p',[count(result.contratos_atualizados,'contrato atualizado','contratos atualizados'),count(result.parcelas_alteradas,'parcela recalculada','parcelas recalculadas'),count(result.parcelas_preservadas,'parcela preservada','parcelas preservadas')].join(' · '));
   status.setAttribute('role','status');area.append(status);
  }
  if(!data.items.length)area.append(h('p','Nenhuma bolsa cadastrada para este aluno.'));
  for(const grant of data.items){
   const article=h('article',undefined,'erp-scholarship-card');
   article.append(h('h3',grant.titulo),grantDetails(grant),button('Editar bolsa do aluno',()=>editGrant(grant)));
   area.append(article);
  }
 }
 function editGrant(grant){
  const ui=dialog(grant?'Editar bolsa do aluno':'Cadastrar bolsa do aluno');
  const title=field(ui.f,'Título',grant?.titulo),description=field(ui.f,'Descrição',grant?.descricao,'textarea'),percent=field(ui.f,'Percentual da parcela original (%)',String(grant?.percentual||'').replace('.',','));
  title.maxLength=191;description.maxLength=2000;percent.inputMode='decimal';
  const active=select(ui.f,'Situação',[['1','Ativa'],['0','Inativa']],grant?.ativo??1);
  ui.f.append(h('p','A bolsa ativa acompanha os contratos atuais e futuros do aluno nesta coligada. Alterações recalculam as parcelas sem pagamento, inclusive vencidas.'));
  submit(ui,'Salvar bolsa do aluno',grant?path+'/'+grant.idbolsa_aluno:path,()=>({titulo:title.value,descricao:description.value,percentual:money(percent.value),ativo:active.value,...(grant?{versao:grant.versao}:{})}),async result=>{await load(result);await changed();});
 }
 await load();
}
function chooseStudent(changed){
 const opener=document.activeElement,ui=dialog('Bolsas por aluno',opener),filters=h('div',undefined,'erp-student-search-filters'),query=field(filters,'Buscar por nome ou RA','','search');
 const results=h('ul',undefined,'erp-student-search-results'),nav=h('nav',undefined,'erp-student-search-pagination'),pageInfo=h('span');
 let page=1,total=0,appliedSearch='',request=0;
 const pageSize=20,prev=button('Anterior',()=>search(page-1)),next=button('Próxima',()=>search(page+1));
 prev.classList.add('erp-secondary');next.classList.add('erp-secondary');
 query.required=false;query.maxLength=191;
 results.setAttribute('role','list');results.setAttribute('aria-label','Alunos encontrados');
 nav.setAttribute('aria-label','Páginas de alunos');nav.hidden=true;nav.append(prev,pageInfo,next);
 const find=h('button','Buscar aluno');find.type='submit';filters.append(find);ui.f.append(filters,ui.feedback,results,nav);
 ui.f.onsubmit=e=>{e.preventDefault();search(1,query.value.trim());};
 async function search(target,term=appliedSearch){
  const turn=++request;prev.disabled=next.disabled=true;results.setAttribute('aria-busy','true');
  ui.feedback.className='erp-feedback';ui.feedback.textContent='Buscando alunos...';
  try{
   const data=await api('bolsas-alunos?'+new URLSearchParams({search:term,page:target}));
   if(turn!==request||!ui.d.open)return;
   page=target;total=Number(data.total);appliedSearch=term;
   results.replaceChildren();
   for(const row of data.items){
    const item=h('li'),control=button('',async()=>{
     ui.d.close();const editor=dialog('Bolsas do aluno',opener),area=h('section',undefined,'erp-scholarship-management');
     area.style.gridColumn='1 / -1';editor.f.append(area);editor.f.onsubmit=e=>e.preventDefault();
     try{await studentPanel(area,row.idaluno,changed);}catch(error){editor.feedback.textContent=error.message;}
    });
    control.className='erp-student-search-option';control.setAttribute('aria-label',row.nome+' · RA '+row.ra);
    control.append(h('span',row.nome,'erp-student-search-name'),h('span','RA '+row.ra,'erp-student-search-ra'));
    item.append(control);results.append(item);
   }
   const count=total===1?'1 aluno encontrado':total+' alunos encontrados';
   ui.feedback.textContent=data.items.length?count:'Nenhum aluno encontrado.';
   pageInfo.textContent='Página '+page+' de '+Math.ceil(total/pageSize);nav.hidden=total<=pageSize;
  }catch(error){if(turn===request&&ui.d.open){ui.feedback.className='erp-feedback error';ui.feedback.textContent=error.message;}}
  finally{if(turn===request){prev.disabled=page===1;next.disabled=page*pageSize>=total;results.setAttribute('aria-busy','false');}}
 }
 query.focus();search(1);
}
window.EDERPScholarships={picker,summary,settings,manage,studentPanel,chooseStudent,contractStudentGrants};
})();
