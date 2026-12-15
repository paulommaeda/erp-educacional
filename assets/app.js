(() => {
  'use strict';
  if(window.EDERPAppInitialized)return;window.EDERPAppInitialized=true;
  const el = (tag, text, cls) => { const n=document.createElement(tag); if(text instanceof Node)n.append(text);else if(text!==undefined)n.textContent=text; if(cls)n.className=cls; return n; };
  function recordLink(page,param,id,label){
    const settings=window.EDERP||{},text=label||'—';
    if(!/^[1-9][0-9]{0,17}$/.test(String(id))||(!settings.caps?.admin&&!settings.caps?.people)
      ||(settings.allowed&&!settings.allowed.includes(page)))return text;
    const base=settings.front?settings.portal:settings.admin;
    if(!base)return text;
    const url=new URL(base,location.href);
    for(const key of ['aluno','pessoa','aba'])url.searchParams.delete(key);
    url.searchParams.set(settings.front?'erp_tela':'page',settings.front?page:'ederp-'+page);
    url.searchParams.set(param,String(id));
    const anchor=el('a',text,'erp-record-link');anchor.href=url.href;return anchor;
  }
  window.EDERPRecordLinks={student:(id,label)=>recordLink('alunos','aluno',id,label),person:(id,label)=>recordLink('pessoas','pessoa',id,label)};
  const uuid = () => globalThis.crypto?.randomUUID?.() || Array.from(globalThis.crypto.getRandomValues(new Uint8Array(24)),n=>n.toString(16).padStart(2,'0')).join('');
  async function api(path, data, key) {
    const r=await fetch(EDERP.root+path,{method:data?'POST':'GET',credentials:'same-origin',cache:'no-store',headers:{'X-WP-Nonce':EDERP.nonce,...(data?{'Content-Type':'application/json','Idempotency-Key':key}: {})},...(data?{body:JSON.stringify(data)}:{})});
    let j; try { j=await r.json(); } catch { throw Error('O servidor retornou uma resposta inválida. Confira a conexão antes de tentar novamente.'); }
    if(!r.ok)throw Error(j.message||'Operação não concluída.'); return j;
  }
  const financialLabels={em_aberto:'Em aberto',vencido:'Vencido',baixado:'Pago',cancelado:'Cancelado'};
  const financialStatus=value=>{const badge=el('span',financialLabels[value]||value,'erp-financial-badge erp-status-'+value);return badge;};
  function financialIndicators(row){
    const group=el('span',undefined,'erp-financial-indicators');group.append(financialStatus(row.status));
    if(row.educbank){const integrated=row.educbank.integrado===true,badge=el('span',row.educbank.cancelamento||(integrated?'Integrado':'Não integrado'),'erp-financial-badge '+(integrated?'erp-educbank-integrated':'erp-educbank-not-integrated')),environment=row.educbank.ambiente==='producao'?'Produção':'Sandbox';badge.title='Educbank · '+environment+'. '+(row.educbank.mensagem||'');badge.setAttribute('aria-label',badge.textContent+' ao Educbank. '+environment+'. '+(row.educbank.mensagem||''));group.append(badge);}
    return group;
  }
  function invoiceLink(row,label='Abrir fatura'){
    if(typeof row.url_fatura!=='string'||!/^https:\/\/[^\s<>]+$/.test(row.url_fatura))return null;
    try{const url=new URL(row.url_fatura);if(url.protocol!=='https:'||url.username||url.password)return null;}catch{return null;}
    const link=el('a',label,'erp-link-button erp-invoice-link');link.href=row.url_fatura;link.target='_blank';link.rel='noopener noreferrer';link.setAttribute('aria-label',label+' · contrato '+row.contrato+' · parcela '+row.parcela);return link;
  }
  function receiptButton(row){
    if(row.status!=='baixado')return null;
    const button=el('button','Recibo','erp-receipt-button');button.type='button';button.setAttribute('aria-label','Recibo · contrato '+row.contrato+' · parcela '+row.parcela);
    button.onclick=async()=>{
      if(button.disabled)return;button.disabled=true;
      const opener=button.closest('details')?.querySelector('summary')||button,dialog=el('dialog',undefined,'ederp erp-receipt-dialog'),head=el('header',undefined,'erp-modal-header'),body=el('div',undefined,'erp-receipt-body'),close=el('button','Fechar','erp-secondary'),message=el('p','Gerando recibo...','erp-feedback');let objectUrl=null;
      close.type='button';close.onclick=()=>dialog.close();dialog.setAttribute('aria-label','Recibo de pagamento');message.setAttribute('role','status');head.append(el('h2','Recibo de pagamento'),close);body.append(message);dialog.append(head,body);(button.closest('.journey-app,.ederp')||document.body).append(dialog);
      dialog.addEventListener('close',()=>{if(objectUrl)URL.revokeObjectURL(objectUrl);dialog.remove();if(opener.isConnected)opener.focus();},{once:true});dialog.showModal();
      try{const file=await api('lancamentos/'+encodeURIComponent(row.idlancamento)+'/recibo');if(!dialog.isConnected)return;if(file.mime!=='application/pdf'||typeof file.conteudo!=='string')throw Error('O recibo não foi recebido em formato PDF.');const bytes=Uint8Array.from(atob(file.conteudo),c=>c.charCodeAt(0));if(String.fromCharCode(...bytes.slice(0,5))!=='%PDF-')throw Error('O arquivo do recibo é inválido.');objectUrl=URL.createObjectURL(new Blob([bytes],{type:'application/pdf'}));const download=el('a','Baixar PDF','erp-link-button'),frame=el('iframe');download.href=objectUrl;download.download=file.nome||'recibo.pdf';frame.src=objectUrl;frame.title='Recibo de pagamento da parcela '+row.parcela;body.replaceChildren(download,frame);}
      catch(error){if(dialog.isConnected){message.className='erp-feedback error';message.textContent=error.message;}}
      finally{button.disabled=false;}
    };return button;
  }
  function discountBlock(row){
    const box=el('section',undefined,'erp-discount-breakdown');box.append(el('h3','Descontos incondicionais'));
    for(const d of row.descontos_detalhados||[]){const item=el('article');item.append(el('strong',d.nome+' · '+currency(d.valor)));if(d.descricao)item.append(el('p',d.descricao));box.append(item);}return box;
  }
  function recordPanel(fields){
    const panel=el('dl',undefined,'erp-record-grid erp-record-panel');
    for(const [label,value,wide] of fields){
      const item=el('div',undefined,wide?'erp-record-wide':'');
      item.append(el('dt',label),el('dd',value??'Não informado'));panel.append(item);
    }
    return panel;
  }
  function installmentSummary(row,context={},opener=document.activeElement){
    const dialog=el('dialog',undefined,'ederp erp-receipt-dialog erp-installment-dialog'),head=el('header',undefined,'erp-modal-header'),body=el('div',undefined,'erp-installment-body'),close=el('button','Fechar','erp-secondary');
    const title='Resumo da parcela '+row.parcela;close.type='button';close.onclick=()=>dialog.close();head.append(el('h2',title),close);dialog.setAttribute('aria-label',title);
    const identity=el('section',undefined,'erp-installment-identity');if(context.nome)identity.append(el('strong',context.nome));if(context.ra)identity.append(el('span','RA '+context.ra));identity.append(el('span','Contrato '+row.contrato),el('span','Vencimento '+dateBR(row.vencimento)));body.append(identity,context.family?financialStatus(row.status):financialIndicators(row));
    const values=el('dl',undefined,'erp-installment-summary-grid erp-record-grid erp-record-panel');
    for(const [key,label,value]of [
      ['original','Valor original',row.valor_original],
      ['incondicional','Desconto incondicional',row.desconto_incondicional],
      ['liquido','Valor líquido',row.valor_liquido],
      ['condicional','Desconto condicional previsto (pontualidade)',row.desconto_condicional_previsto??row.desconto_condicional],
      ['condicional_aplicado','Desconto condicional concedido',row.desconto_condicional_aplicado],
      ['juros','Juros',row.juros_aplicados],['multa','Multa',row.multa_aplicada],
      ['pago','Valor pago',row.valor_baixa],['saldo','Saldo a pagar',row.saldo_a_pagar??row.saldo_aberto]
    ]){const item=el('div',undefined,'erp-installment-summary-field erp-installment-summary-'+key);item.append(el('dt',label),el('dd',currency(value)));values.append(item);}
    if(Number(row.valor_cancelado)>0){const item=el('div',undefined,'erp-installment-summary-field');item.append(el('dt','Valor cancelado'),el('dd',currency(row.valor_cancelado)));values.append(item);}body.append(values);
    if(row.cancelado_em)body.append(el('p','Cancelamento registrado em '+dateBR(row.cancelado_em),'erp-muted'));
    if(Number(row.desconto_condicional_previsto??row.desconto_condicional)>0)body.append(el('p','O desconto por pontualidade depende do pagamento até o vencimento e não é descontado do valor líquido.','erp-installment-note'));
    if(row.descontos_detalhados?.length)body.append(discountBlock(row));
    const actions=el('footer',undefined,'erp-installment-actions');const invoice=(!context.family||['em_aberto','vencido'].includes(row.status))?invoiceLink(row,context.family?'Pagar':'Abrir fatura'):null,receipt=receiptButton(row);if(invoice)actions.append(invoice);if(receipt)actions.append(receipt);if(actions.children.length)body.append(actions);
    dialog.append(head,body);(opener?.closest('.journey-app,.ederp')||document.querySelector('.journey-app')||document.body).append(dialog);dialog.addEventListener('close',()=>{dialog.remove();if(opener?.isConnected)opener.focus();},{once:true});dialog.showModal();return dialog;
  }
  function summaryLink(row,context={},label=String(row.parcela)){
    const link=el('button',label,'erp-installment-link');link.type='button';link.setAttribute('aria-label','Resumo da parcela '+row.parcela+' · contrato '+row.contrato);link.setAttribute('aria-haspopup','dialog');link.title='Ver resumo da parcela';link.onclick=()=>installmentSummary(row,context,link);return link;
  }
  function installmentActions(row){const actions=el('div',undefined,'erp-installment-actions');for(const action of [invoiceLink(row),receiptButton(row)])if(action)actions.append(action);return actions;}
  window.EDERPFinancialStatus={labels:financialLabels,badge:financialStatus,indicators:financialIndicators,invoiceLink,receiptButton,summaryLink,summary:installmentSummary,actions:installmentActions};
  function applyConsultationPeriod(value){EDERP.period=value;for(const a of document.querySelectorAll('a[href]')){const target=new URL(a.href,location.href);if(target.origin===location.origin&&(target.searchParams.has('erp_tela')||target.searchParams.get('page')?.startsWith('ederp-'))){target.searchParams.set('erp_periodo',value);a.href=target.href;}}for(const context of [EDERP,typeof JOURNEY!=='undefined'?JOURNEY:null])if(context){const key=context===EDERP?'portal':'url';if(context[key]){const target=new URL(context[key],location.href);target.searchParams.set('erp_periodo',value);context[key]=target.href;}}}
  window.EDERPConsultationPeriod=applyConsultationPeriod;
  const periodQuery=()=>'?codperiodo='+encodeURIComponent(EDERP.period||'todos');
  window.EDERPPeriodQuery=periodQuery;
  const scopeHost=document.querySelector('.journey-content')||document.querySelector('.erp-workflow')?.parentElement||document.querySelector('[data-erp-contracts], [data-erp-financial-dashboard]')?.parentElement;
  const scopeView=document.querySelector('[data-journey-screen]')?.dataset.journeyScreen||new URLSearchParams(location.search).get('erp_tela')||document.querySelector('[data-erp-screen]')?.dataset.erpScreen||document.querySelector('[data-journey-view]')?.dataset.journeyView||(document.querySelector('[data-erp-contracts]')?'contratos':document.querySelector('[data-erp-financial-dashboard]')?'gestao_financeira':undefined);
  window.EDERPBack={place(arrow){if(!scopeHost||!arrow)return;let slot=scopeHost.querySelector(':scope > .erp-record-back');if(!slot){slot=el('div',undefined,'ederp erp-record-back');}slot.replaceChildren(arrow);scopeHost.prepend(slot);}};
  function context(parent){let box=parent.querySelector(':scope > .erp-context-selectors');if(!box){box=el('div',undefined,'erp-context-selectors');parent.prepend(box);}return box;}
  if(scopeHost&&EDERP.caps?.periods&&['inicio','academico','financeiro','gestao_financeira','contratos','bolsas','alunos','professores'].includes(scopeView)){
    const bar=el('div',undefined,'erp-period-bar'),label=el('label','Período da consulta'),choice=el('select');label.append(choice);bar.append(label);if(document.querySelector('.journey-content'))context(scopeHost).append(bar);else context(scopeHost).append(bar);
    api('configuracoes').then(d=>{if(scopeView!=='professores')choice.append(new Option('Todos os períodos','todos'));else choice.append(new Option('Selecione o período',''));d.periodos.forEach(p=>choice.append(new Option(p.codigo+' — '+p.descricao,p.codperiodo)));choice.value=String(scopeView==='professores'?(Number(EDERP.period)>0?EDERP.period:d.codperiodo||''):(new URLSearchParams(location.search).get('erp_periodo')||EDERP.period||d.codperiodo||'todos'));if(scopeView==='professores'){EDERP.period=choice.value;window.dispatchEvent(new CustomEvent('ederp:period-changed',{detail:{period:choice.value}}));}if(!d.codperiodo)bar.append(el('small','Período atual ainda não configurado.'));choice.onchange=()=>{const u=new URL(location.href);u.searchParams.set('erp_periodo',choice.value);if(scopeView==='gestao_financeira'){history.replaceState({},'',u);applyConsultationPeriod(choice.value);window.dispatchEvent(new CustomEvent('ederp:period-changed',{detail:{period:choice.value}}));}else if(scopeView==='professores'){EDERP.period=choice.value;history.replaceState({},'',u);window.dispatchEvent(new CustomEvent('ederp:period-changed',{detail:{period:choice.value}}));}else location.href=u.href;};}).catch(e=>bar.append(el('small',e.message)));
  }
  if(EDERP.caps&&(EDERP.caps.admin||EDERP.caps.meetings||EDERP.caps.people||EDERP.caps.academic||EDERP.caps.finance||EDERP.caps.financialDashboard||EDERP.caps.contracts||EDERP.caps.discounts||EDERP.allowed?.includes('requerimentos_bolsa'))){
    const parent=document.querySelector('.journey-content')||document.querySelector('.ederp');if(parent){const bar=el('div',undefined,'erp-coligada-bar'),label=el('label','Coligada de trabalho'),select=el('select');label.append(select);bar.append(label);context(parent).prepend(bar);api('coligadas').then(d=>{EDERP.coligada=d.codcoligada;d.items.filter(c=>Number(c.ativo)).forEach(c=>select.append(new Option(c.nome+' · '+(c.cnpj||'CNPJ não informado'),c.codcoligada)));select.value=String(d.codcoligada);select.onchange=async()=>{select.disabled=true;try{await api('coligadas/selecionar',{codcoligada:select.value},uuid());const u=new URL(location.href);for(const key of ['erp_periodo','aluno','vinculo','aba'])u.searchParams.delete(key);location.href=u.href;}catch(e){select.disabled=false;bar.append(el('p',e.message));}};}).catch(()=>bar.remove());}
  }
  const labels={idaluno:'ID aluno',codpessoa:'Pessoa',ra:'RA',nome:'Nome',cpf:'CPF',idmatricula:'Matrícula',idturma:'Turma',codperiodo:'Período',idcurso:'Curso',idturno:'Turno',codigo:'Código',descricao:'Descrição',status:'Situação',vencimento:'Vencimento',valor_baixa:'Pago',saldo_aberto:'Saldo contábil',saldo_a_pagar:'Saldo a pagar',desconto_condicional:'Desconto condicional',desconto_incondicional:'Desconto incondicional',valor_original:'Valor original',valor_liquido:'Valor líquido',idlancamento:'Lançamento',idcontrato:'Contrato'};
  const dateBR=value=>{const match=String(value||'').match(/^(\d{4})-(\d{2})-(\d{2})/);return match?match[3]+'/'+match[2]+'/'+match[1]:'—';};
  Object.assign(labels,{data_matricula:'Data da matrícula',contratos:'Contratos',periodo:'Período',curso:'Curso',turma:'Turma',turno:'Turno'});
  function table(rows, onSelect, columns=null) {
    const wrap=el('div',undefined,'ederp-table-wrap');
    if(!rows.length){wrap.append(el('p','Nenhum registro encontrado.'));return wrap;}
    const keys=columns?columns.filter(k=>k in rows[0]):Object.keys(rows[0]).filter(k=>!['criado_em','atualizado_em','versao','termo_snapshot','ativo_unico','idmatricula_origem'].includes(k)&&typeof rows[0][k]!=='object');
    const t=el('table',undefined,'journey-cards'), head=el('tr'); keys.forEach(k=>head.append(el('th',labels[k]||k.replaceAll('_',' ')))); if(onSelect)head.append(el('th','Ficha'));
    const thead=el('thead');thead.append(head);t.append(thead);const body=el('tbody');
    rows.forEach(row=>{const tr=el('tr');keys.forEach(k=>{const td=el('td',k==='data_matricula'?dateBR(row[k]):k==='status'?({em_aberto:'Em aberto',vencido:'Vencido',baixado:'Pago',cancelado:'Cancelado',reservado:'Reservado',cursando:'Cursando',transferencia_externa:'Transferência externa',aprovado:'Aprovado',reprovado:'Reprovado',cancelada:'Cancelada'}[row[k]]||row[k]||''):(row[k]??''));td.dataset.label=labels[k]||k.replaceAll('_',' ');if(k==='status'&&financialLabels[row[k]])td.replaceChildren(financialStatus(row[k]));if(k==='aluno'||(onSelect&&k==='nome'))td.replaceChildren(window.EDERPRecordLinks.student(row.idaluno,row[k]));tr.append(td);});if(onSelect){const cell=el('td'),b=el('button','Abrir');b.type='button';b.onclick=()=>onSelect(row);cell.append(b);tr.append(cell);}body.append(tr);});
    t.append(body);wrap.append(t);return wrap;
  }
  function field(name,label,type='text',required=true){const l=el('label',label),i=el(type==='textarea'?'textarea':'input');i.name=name;if(type!=='textarea')i.type=type;i.required=required;l.append(i);return l;}
  function form(title,route,fields,preset={}){
    const card=el('section',undefined,'ederp-card');card.append(el('h3',title));const f=el('form',undefined,'ederp-form');f.dataset.ederpForm=route;
    fields.forEach(([n,l,t])=>f.append(field(n,l,t||'text')));
    Object.entries(preset).forEach(([name,value])=>{const i=el('input');i.type='hidden';i.name=name;i.value=value;f.append(i);});
    const b=el('button','Confirmar');b.type='submit';f.append(b);const status=el('p',undefined,'ederp-status');status.setAttribute('role','status');f.append(status);card.append(f);window.EDERPModal.defer(f);return card;
  }
  document.addEventListener('submit',async e=>{
    const f=e.target;if(!f.matches('[data-ederp-form]'))return;e.preventDefault();
    const data={};for(const [k,v] of new FormData(f)){if(v!=='')data[k]=v;}
    let route=f.dataset.ederpForm;
    if(route.includes('{id}')){route=route.replace('{id}',encodeURIComponent(data.id));delete data.id;}
    for(const k of ['valor_pago','valor_delta','valor_total','valor_original_total','desconto_incondicional_total'])if(typeof data[k]==='string'&&data[k].includes(','))data[k]=data[k].replaceAll('.','').replace(',','.');
    if(data.turmas)data.turmas=data.turmas.split(',').map(s=>s.trim()).filter(Boolean);
    if(Object.hasOwn(data,'aceite'))data.aceite=true;
    if(Object.hasOwn(data,'aceite_manual'))data.aceite_manual=true;
    if(Object.hasOwn(data,'pontualidade_inclusa'))data.pontualidade_inclusa=data.pontualidade_inclusa==='true';
    const fingerprint=route+'|'+JSON.stringify(data);
    if(f.dataset.fingerprint!==fingerprint){f.dataset.key=uuid();f.dataset.fingerprint=fingerprint;}
    const status=f.querySelector('.ederp-status'),button=f.querySelector('[type=submit]');button.disabled=true;f.dataset.saving='1';status.textContent='Processando...';
    try{const result=await api(route,data,f.dataset.key);status.textContent='Operação concluída com sucesso.';f.dataset.completed='1';window.EDERPModal.success(f,'Operação concluída com sucesso.');document.dispatchEvent(new Event('ederp:refresh'));}
    catch(err){status.textContent=err.message;}finally{button.disabled=false;f.dataset.saving='0';}
  });
  document.querySelectorAll('form[data-ederp-form]').forEach(f=>{window.EDERPModal.defer(f);if(f.closest('.erp-finance-operations'))queueMicrotask(()=>{const modal=window.EDERPModal.prepare(f);modal?.launch.addEventListener('click',()=>{if(f.dataset.completed==='1'){f.reset();delete f.dataset.key;delete f.dataset.fingerprint;delete f.dataset.completed;}const id=f.querySelector('[name=id]');if(id)id.readOnly=false;});});});
  document.querySelectorAll('[data-ederp-list]').forEach(container=>{
    let page=1,q='';const tools=el('form',undefined,'ederp-tools'),search=field('search','Pesquisar'),button=el('button','Buscar');button.type='submit';tools.append(search,button);
    const result=el('div'),nav=el('div',undefined,'ederp-tools'),prev=el('button','Anterior'),next=el('button','Próxima'),info=el('span');prev.type=next.type='button';nav.append(prev,info,next);container.append(tools,result,nav);
    async function load(){result.textContent='Carregando...';try{const d=await api(container.dataset.ederpList+'?page='+page+'&search='+encodeURIComponent(q));result.replaceChildren(table(d.items,container.dataset.students?studentSheet:null));info.textContent='Página '+page+' · '+d.total+' registros';prev.disabled=page===1;next.disabled=page*20>=d.total;}catch(e){result.textContent=e.message;}}
    tools.onsubmit=e=>{e.preventDefault();q=new FormData(tools).get('search');page=1;load();};prev.onclick=()=>{page--;load();};next.onclick=()=>{page++;load();};document.addEventListener('ederp:refresh',load);load();
  });
  async function studentSheet(row){
    const area=document.querySelector('#ederp-student');area.replaceChildren(el('h2','Ficha do aluno · RA '+row.ra));area.scrollIntoView({behavior:'smooth'});
    const hist=el('div');area.append(el('h3','Histórico de matrículas'),hist);try{hist.append(table(await api('alunos/'+row.idaluno+'/matriculas')));}catch(e){hist.textContent=e.message;}
    const guardians=el('div');area.append(el('h3','Responsáveis e vigências'),guardians);try{guardians.append(table(await api('alunos/'+row.idaluno+'/responsaveis')));}catch(e){guardians.textContent=e.message;}
    area.append(form('Vincular responsável','alunos/'+row.idaluno+'/responsaveis',[
      ['codpessoa_responsavel','Código da pessoa','number'],['parentesco','Parentesco: mae, pai, tutor, proprio_aluno ou outro'],
      ['responsavel_academico','Responsável acadêmico: 0 ou 1','number'],['responsavel_financeiro','Responsável financeiro: 0 ou 1','number'],['pode_rematricular','Pode rematricular: 0 ou 1','number']]));
    area.append(form('Matrícula inicial','matriculas',[['idturma','ID da turma','number'],['valor_original_total','Valor original total (ex.: 12000.00)'],['desconto_incondicional_total','Bolsa total (ex.: 0.00)'],['quantidade_parcelas','Quantidade de parcelas','number'],['primeiro_vencimento','Primeiro vencimento','date']],{idaluno:row.idaluno}));
  }
  document.querySelectorAll('[data-finance-tab]').forEach(button=>{button.onclick=()=>{const workspace=button.closest('.erp-finance-workspace');workspace.querySelectorAll('[data-finance-tab]').forEach(b=>{const active=b===button;b.classList.toggle('active',active);b.setAttribute('aria-pressed',String(active));});workspace.querySelectorAll('[data-finance-panel]').forEach(panel=>panel.hidden=panel.dataset.financePanel!==button.dataset.financeTab);};});
  const currency=v=>new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'}).format(Number(v||0));
  function familyFinancialTable(rows,context={}){
    const wrap=el('div',undefined,'ederp-table-wrap erp-family-finance');if(!rows.length){wrap.append(el('p','Nenhum lançamento encontrado.'));return wrap;}
    const t=el('table',undefined,'journey-cards erp-family-finance-table erp-installments-table'),thead=el('thead'),head=el('tr'),body=el('tbody'),columns=['Parcela','Vencimento','Valor original','Desconto condicional','Desconto incondicional','Valor líquido','Status','Pagamento'];
    columns.forEach(label=>{const th=el('th',label);th.scope='col';head.append(th);});thead.append(head);t.append(thead,body);
    for(const row of rows){const tr=el('tr'),values=[String(row.parcela),dateBR(row.vencimento),currency(row.valor_original),currency(row.desconto_condicional_previsto??row.desconto_condicional),currency(row.desconto_incondicional),currency(row.valor_liquido)];values.forEach((value,i)=>{const td=el('td');td.append(i===0?summaryLink(row,{...context,family:true}):el('span',value,'erp-finance-value'));td.dataset.label=columns[i];tr.append(td);});const status=el('td'),payment=el('td');status.dataset.label=columns[6];status.append(financialStatus(row.status));payment.dataset.label=columns[7];payment.className='erp-family-finance-payment';const actions=el('div',undefined,'erp-installment-actions');if(['em_aberto','vencido'].includes(row.status)){const link=invoiceLink(row,'Pagar');actions.append(link||el('span','Aguardando fatura','erp-muted'));}else actions.append(receiptButton(row)||el('span','—'));payment.append(actions);tr.append(status,payment);body.append(tr);}
    wrap.append(t);return wrap;
  }
  document.querySelectorAll('.erp-finance-operations form[data-ederp-form]').forEach(f=>{
    const route=f.dataset.ederpForm,reverse=route.startsWith('baixas/'),guardian=route.startsWith('alunos/');
    const target=f.querySelector('[name=id]');target.type='hidden';target.required=false;target.parentElement.hidden=true;
    const group=el('section',undefined,'erp-finance-selectors'),notice=el('p');notice.setAttribute('role','status');
    function choice(label){const wrap=el('label',label),select=el('select');select.required=true;wrap.append(select);group.append(wrap);return select;}
    function reset(select,label){select.replaceChildren(new Option(label,''));select.disabled=true;}
    const search=field('','Buscar aluno por nome ou RA','search',false);search.querySelector('input').removeAttribute('name');const find=el('button','Buscar aluno');find.type='button';group.append(search,find);
    const student=choice('Aluno'),contract=guardian?null:choice('Contrato'),title=guardian?null:choice('Parcela'),payment=reverse?choice('Baixa a estornar'):null;
    const newPerson=f.querySelector('[name=codpessoa_nova]');let responsible=null;if(newPerson){newPerson.type='hidden';newPerson.required=false;newPerson.parentElement.hidden=true;responsible=choice('Novo responsável financeiro');}
    reset(student,'Selecione o aluno');if(contract)reset(contract,'Selecione o contrato');if(title)reset(title,'Selecione a parcela');if(payment)reset(payment,'Selecione a baixa');if(responsible)reset(responsible,'Selecione o responsável');
    const fixedInfo=el('section',undefined,'erp-finance-fixed-info');fixedInfo.hidden=true;f.prepend(fixedInfo,group);group.append(notice);let data=null,request=0,fixedId=null;
    f.financialFixed=(row,studentLabel)=>{++request;fixedId=String(row.idlancamento);target.value=fixedId;group.hidden=true;group.querySelectorAll('input,select,button').forEach(i=>i.disabled=true);fixedInfo.hidden=false;fixedInfo.replaceChildren(el('p','Aluno: '+studentLabel),el('p','Contrato: '+row.contrato),el('p','Parcela: '+row.parcela+' · Vencimento: '+dateBR(row.vencimento)));const reference=f.querySelector('[name=referencia_externa]');if(reference){reference.value='';reference.disabled=true;reference.parentElement.hidden=true;}f.querySelector('[name=valor_pago]').value=Number(row.saldo_a_pagar??row.saldo_aberto??0).toFixed(2);f.querySelector('[name=forma_pagamento]').value='';payRow=row;autoValue=null;preview();submit.disabled=false;};
    const submit=f.querySelector('[type=submit]');submit.disabled=true;const payInfo=el('p',undefined,'erp-payment-preview');payInfo.hidden=true;f.append(payInfo);let payRow=null,autoValue=null;function preview(){if(!payRow)return;const date=f.querySelector('[name=data_pagamento]').value;const grant=date&&date<=payRow.vencimento&&Number(payRow.desconto_condicional_aplicado||0)===0?Math.min(Number(payRow.desconto_condicional_previsto??payRow.desconto_condicional??0),Math.max(0,Number(payRow.valor_liquido||0)-Number(payRow.valor_baixa||0))):0;const value=Math.max(0,Number(payRow.saldo_aberto??payRow.saldo_a_pagar??0)-grant).toFixed(2),amount=f.querySelector('[name=valor_pago]');if(autoValue===null||amount.value===autoValue)amount.value=value;autoValue=value;payInfo.hidden=false;payInfo.textContent='Desconto por pontualidade na data informada: '+currency(grant)+' · Saldo para pagamento: '+currency(value)+'. O valor líquido não inclui este desconto.';}const paymentDate=f.querySelector('[name=data_pagamento]');if(paymentDate)paymentDate.addEventListener('change',preview);
    async function searchStudents(){const token=++request;find.disabled=true;notice.textContent='Buscando alunos...';target.value='';submit.disabled=true;try{const d=await api('financeiro/alunos?search='+encodeURIComponent(search.querySelector('input').value));if(token!==request)return;reset(student,'Selecione o aluno');d.items.forEach(a=>student.append(new Option(a.nome+' · RA '+a.ra,a.idaluno)));student.disabled=false;notice.textContent=d.total>20?'Refine a busca pelo nome ou RA: exibindo os primeiros 20 alunos.':d.items.length?'':'Nenhum aluno encontrado.';}catch(e){notice.textContent=e.message;}finally{find.disabled=false;}}
    find.onclick=searchStudents;search.querySelector('input').addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();searchStudents();}});
    student.onchange=async()=>{const token=++request;target.value='';submit.disabled=true;data=null;if(contract)reset(contract,'Selecione o contrato');if(title)reset(title,'Selecione a parcela');if(payment)reset(payment,'Selecione a baixa');if(responsible){reset(responsible,'Selecione o responsável');newPerson.value='';}if(!student.value)return;notice.textContent='Carregando opções...';try{const d=await api('financeiro/alunos/'+student.value+'/opcoes');if(token!==request)return;data=d;notice.textContent='';if(guardian){target.value=student.value;const seen=new Set();d.responsaveis.filter(r=>!r.fim_vigencia&&(!r.inicio_vigencia||r.inicio_vigencia.slice(0,10)<=new Date().getFullYear()+'-'+String(new Date().getMonth()+1).padStart(2,'0')+'-'+String(new Date().getDate()).padStart(2,'0'))).forEach(r=>{if(!seen.has(r.codpessoa_responsavel)){seen.add(r.codpessoa_responsavel);responsible.append(new Option(r.nome+' · '+r.parentesco,r.codpessoa_responsavel));}});responsible.disabled=false;if(!seen.size)notice.textContent='Vincule um responsável na ficha do aluno antes desta operação.';}else{d.contratos.forEach(c=>contract.append(new Option(c.numero,c.idcontrato)));contract.disabled=false;}}catch(e){notice.textContent=e.message;}};
    if(responsible)responsible.onchange=()=>{newPerson.value=responsible.value;submit.disabled=!responsible.value;};
    if(contract)contract.onchange=()=>{target.value='';submit.disabled=true;reset(title,'Selecione a parcela');if(payment)reset(payment,'Selecione a baixa');const c=data?.contratos.find(c=>String(c.idcontrato)===contract.value);if(!c)return;data.lancamentos.filter(l=>l.contrato===c.numero&&(reverse?data.baixas.some(b=>String(b.idlancamento)===String(l.idlancamento)):['em_aberto','vencido'].includes(l.status))).forEach(l=>title.append(new Option('Parcela '+l.parcela+' · '+dateBR(l.vencimento)+' · '+currency(l.valor_liquido),l.idlancamento)));title.disabled=false;if(title.options.length===1)notice.textContent='Nenhuma parcela elegível para esta operação.';else notice.textContent='';};
    if(title)title.onchange=()=>{target.value=reverse?'':title.value;submit.disabled=!target.value;if(route.endsWith('/baixas')){payRow=data.lancamentos.find(l=>String(l.idlancamento)===title.value);autoValue=null;preview();}if(payment){reset(payment,'Selecione a baixa');data.baixas.filter(b=>String(b.idlancamento)===title.value).forEach(b=>payment.append(new Option(dateBR(b.data_pagamento)+' · '+currency(b.valor_pago)+' · Baixa '+b.idbaixa,b.idbaixa)));payment.disabled=false;}};
    if(payment)payment.onchange=()=>{target.value=payment.value;submit.disabled=!target.value;};
    function selectField(name,options){const old=f.querySelector('[name='+name+']');if(!old)return;const select=el('select');select.name=name;select.required=true;select.append(new Option('Selecione',''));options.forEach(([value,label])=>select.append(new Option(label,value)));old.replaceWith(select);}
    selectField('forma_pagamento',[['pix','Pix'],['boleto','Boleto'],['cartao','Cartão'],['dinheiro','Dinheiro'],['transferencia','Transferência'],['outro','Outro']]);
    selectField('componente',[['desconto_incondicional','Desconto incondicional'],['desconto_condicional_aplicado','Desconto por pontualidade aplicado'],['juros_aplicados','Juros'],['multa_aplicada','Multa']]);
    f.addEventListener('submit',e=>{if(fixedId){if(target.value===fixedId)return;e.preventDefault();e.stopPropagation();return;}if(!target.value||!student.value||(!guardian&&(!contract.value||!title.value))||(responsible&&!responsible.value)){e.preventDefault();e.stopPropagation();notice.textContent='Selecione as opções antes de confirmar.';}});
    f.financialSelection=async (id,studentId)=>{fixedId=null;payRow=null;autoValue=null;payInfo.hidden=true;fixedInfo.hidden=true;group.hidden=false;group.querySelectorAll('input,button').forEach(i=>i.disabled=false);const reference=f.querySelector('[name=referencia_externa]');if(reference){reference.disabled=false;reference.parentElement.hidden=false;}if(studentId){student.replaceChildren(new Option("Aluno selecionado",studentId));student.disabled=false;}else await searchStudents();if(!id)return;for(const option of [...student.options].slice(1)){student.value=option.value;await student.onchange();if(data?.lancamentos.some(l=>String(l.idlancamento)===String(id))){const row=data.lancamentos.find(l=>String(l.idlancamento)===String(id));contract.value=String(data.contratos.find(c=>c.numero===row.contrato)?.idcontrato||'');contract.onchange();title.value=String(id);title.onchange();return;}}notice.textContent='Busque o aluno para selecionar esta parcela.';};
    queueMicrotask(()=>window.EDERPModal.prepare(f)?.launch.addEventListener('click',()=>f.financialSelection()));
  });

  function financialOperation(route,id,studentId,row,studentLabel){const f=[...document.querySelectorAll('form[data-ederp-form]')].find(f=>f.dataset.ederpForm===route);if(!f)return;if(f.dataset.completed==='1'){f.reset();delete f.dataset.key;delete f.dataset.fingerprint;delete f.dataset.completed;}const input=f.querySelector('[name=id]');if(input){input.value=id;input.readOnly=true;}if(route.endsWith('/baixas')){const date=f.querySelector('[name=data_pagamento]');if(date&&!date.value){const now=new Date();date.value=[now.getFullYear(),String(now.getMonth()+1).padStart(2,'0'),String(now.getDate()).padStart(2,'0')].join('-');}}window.EDERPModal.prepare(f)?.open();if(row)f.financialFixed?.(row,studentLabel);else f.financialSelection?.(id,studentId);}
  document.querySelectorAll('[data-ederp-pending]').forEach(host=>{
    const f=el('form',undefined,'ederp-tools'),search=field('search','Buscar contrato por aluno ou RA','search',false),b=el('button','Buscar');b.type='submit';f.append(search,b);const out=el('div',undefined,'erp-pending-grid'),nav=el('div',undefined,'ederp-tools erp-pagination'),info=el('span'),prev=el('button','Anterior'),next=el('button','Próxima');prev.type=next.type='button';nav.append(prev,info,next);host.append(el('p','Rematrículas geram contratos sem cobranças. Confira o período da consulta para localizar os contratos do próximo ano.'),f,out,nav);let page=1;
    async function load(){out.replaceChildren(el('p','Carregando...'));try{const d=await api('financeiro/pendentes'+periodQuery()+'&page='+page+'&search='+encodeURIComponent(f.querySelector('input').value));out.replaceChildren();for(const c of d.items){const box=el('article',undefined,'ederp-card');const title=el('h3');title.append(window.EDERPRecordLinks.student(c.idaluno,c.aluno),' · RA '+c.ra);box.append(title,recordPanel([['Contrato',c.numero],['Período letivo',c.periodo],['Turma',c.turma],['Plano',c.plano],['Anuidade',currency(c.valor_original_total)],['Valor líquido',currency(c.valor_liquido_total)],['Quantidade de parcelas',c.quantidade_parcelas],['Primeiro vencimento',dateBR(c.primeiro_vencimento)]]));const button=el('button','Gerar parcelas');button.type='button';const feedback=el('p');feedback.setAttribute('role','status');const key=uuid();button.onclick=()=>{const dialog=el('dialog',undefined,'journey-confirm ederp erp-finance-dialog'),confirm=el('button','Confirmar geração'),cancel=el('button','Cancelar'),status=el('p');dialog.append(el('h2','Gerar parcelas · '+c.aluno),el('p','Contrato '+c.numero+': '+c.quantidade_parcelas+' parcelas, total líquido R$ '+c.valor_liquido_total+'. Esta ação cria os lançamentos a receber.'),confirm,cancel,status);cancel.onclick=()=>dialog.close();dialog.onclose=()=>dialog.remove();dialog.addEventListener('cancel',e=>{if(confirm.disabled)e.preventDefault();});confirm.onclick=async()=>{confirm.disabled=true;cancel.disabled=true;try{await api('contratos/'+c.idcontrato+'/parcelas',{confirmado:true},key);dialog.close();await load();}catch(e){status.textContent=e.message;confirm.disabled=false;cancel.disabled=false;}};document.body.append(dialog);dialog.showModal();};box.append(button,feedback);out.append(box);}if(!d.items.length)out.append(el('p','Nenhum contrato aguardando parcelas neste período.'));info.textContent=d.total+' contratos · Página '+page;prev.disabled=page===1;next.disabled=page*20>=d.total;}catch(e){out.textContent=e.message;}}
    f.onsubmit=e=>{e.preventDefault();page=1;load();};prev.onclick=()=>{page--;load();};next.onclick=()=>{page++;load();};document.addEventListener('ederp:refresh',load);load();
  });
  document.querySelectorAll('[data-ederp-finance-search]').forEach(c=>{
    const f=el('form',undefined,'ederp-tools erp-finance-search-form'),q=field('search','Buscar aluno por nome ou RA','search',false),b=el('button','Buscar'),list=el('select'),label=el('label','Aluno'),out=el('div'),notice=el('p'),nav=el('div',undefined,'ederp-tools erp-pagination'),prev=el('button','Anterior'),next=el('button','Próxima');let page=1,rows=[],generation=0,directoryLoading=false,directoryTotal=0;prev.disabled=next.disabled=true;const selected=new Map();list.setAttribute('aria-label','Selecionar aluno');b.type='submit';prev.type=next.type='button';label.append(list);nav.append(prev,next);f.append(q,b);const filters=el('section',undefined,'ederp-card erp-finance-filters');filters.append(el('h2','Consultar lançamentos'),f,label,nav,notice);c.append(filters,out);
    const tools=el('div',undefined,'ederp-tools erp-finance-filter-tools'),status=el('select'),batch=el('button','Editar selecionados'),bulkRemove=el('button','Excluir selecionados'),canSelect=!!(EDERP.caps?.editFinance||EDERP.caps?.deleteFinance),count=el('span'),selectVisible=el('button','Selecionar todos');status.setAttribute('aria-label','Situação dos lançamentos');[['','Todas as situações'],['em_aberto','Em aberto'],['vencido','Vencidos'],['baixado','Pagos'],['cancelado','Cancelados']].forEach(([v,t])=>status.append(new Option(t,v)));batch.type='button';const statusLabel=el('label','Situação dos lançamentos');statusLabel.append(status);tools.append(statusLabel);if(canSelect){selectVisible.type=bulkRemove.type='button';tools.append(selectVisible);if(EDERP.caps?.editFinance)tools.append(batch);if(EDERP.caps?.deleteFinance){bulkRemove.classList.add('erp-finance-delete-action');tools.append(bulkRemove);}count.setAttribute('aria-live','polite');tools.append(count);}filters.append(tools);const summary=el('div',undefined,'erp-finance-summary');c.insertBefore(summary,out);
    if(EDERP.caps?.admin&&(EDERP.front?EDERP.portal:EDERP.admin)){
      const target=new URL(EDERP.front?EDERP.portal:EDERP.admin,location.href);
      target.searchParams.set(EDERP.front?'erp_tela':'page',EDERP.front?'configuracoes':'ederp-config');
      target.searchParams.set('aba','educbank');
      const integration=el('a','Fila do Educbank','erp-link-button');integration.href=target.href;tools.append(integration);
    }
    const editable=r=>!['baixado','cancelado'].includes(r.status);
    const cancellable=r=>EDERP.caps?.deleteFinance&&editable(r)&&Number(r.valor_baixa)===0&&Number(r.saldo_aberto)>0;
    function cancelTitle(row){
      const dialog=el('dialog',undefined,'journey-confirm ederp erp-finance-dialog'),
        title=el('h2','Cancelar lançamento #'+row.idlancamento),
        form=el('form',undefined,'ederp-form'),
        reason=field('motivo','Motivo do cancelamento','textarea'),
        confirm=el('button','Confirmar cancelamento'),
        close=el('button','Voltar'),feedback=el('p');
      title.id='erp-finance-cancel-title';dialog.setAttribute('aria-labelledby',title.id);
      const motive=reason.querySelector('textarea');motive.maxLength=2000;
      confirm.type='submit';close.type='button';feedback.setAttribute('role','status');
      const buttons=el('div',undefined,'ederp-tools');buttons.append(confirm,close);
      const identity=recordPanel([['Aluno',window.EDERPRecordLinks.student(list.value,list.selectedOptions[0]?.textContent),true],
        ['Contrato',row.contrato],['Parcela',row.parcela],['Vencimento',dateBR(row.vencimento)],['Saldo a cancelar',currency(row.saldo_aberto)]]);
      form.append(reason,buttons,feedback);
      dialog.append(title,identity,el('p','O lançamento ficará no histórico como cancelado. Se houver uma fatura vinculada, o ERP solicitará o cancelamento ao Educbank pela fila.'),form);
      close.onclick=()=>dialog.close();dialog.onclose=()=>dialog.remove();
      dialog.addEventListener('cancel',event=>{if(confirm.disabled)event.preventDefault();});
      let key='',previousMotive='';
      form.onsubmit=async event=>{
        event.preventDefault();if(confirm.disabled)return;
        const value=motive.value.trim();
        if(!value){feedback.textContent='Informe o motivo do cancelamento.';return;}
        if(value!==previousMotive){previousMotive=value;key=uuid();}
        confirm.disabled=close.disabled=true;
        try{
          await api('lancamentos/'+row.idlancamento+'/cancelar',{versao:row.versao,motivo:value},key);
          dialog.close();notice.textContent='Lançamento cancelado no ERP. Confira a situação do Educbank na listagem.';
          document.dispatchEvent(new Event('ederp:refresh'));
        }catch(error){feedback.textContent=error.message;}
        finally{confirm.disabled=close.disabled=false;}
      };
      document.body.append(dialog);dialog.showModal();
    }
    function edit(items){
      const dialog=el('dialog',undefined,'journey-confirm ederp erp-finance-dialog'),form=el('form',undefined,'ederp-form'),due=field('vencimento','Novo vencimento','date',false),value=field('valor_original','Novo valor original (R$)','number',false),reason=field('motivo','Motivo','textarea'),save=el('button','Salvar alterações'),cancel=el('button','Fechar'),feedback=el('p');value.querySelector('input').step='0.01';value.querySelector('input').min='0.01';save.type='submit';cancel.type='button';feedback.setAttribute('role','status');if(items.length===1){due.querySelector('input').value=items[0].vencimento;value.querySelector('input').value=items[0].valor_original;}
      form.append(due,value,reason,el('p','Em lote, preencha apenas os campos que deseja alterar. O valor informado será aplicado a cada lançamento. Pagamentos e condições do contrato são preservados.'),save,cancel,feedback);dialog.append(el('h2',items.length===1?'Editar lançamento #'+items[0].idlancamento:'Editar '+items.length+' lançamentos'),form);cancel.onclick=()=>dialog.close();dialog.onclose=()=>dialog.remove();dialog.addEventListener('cancel',e=>{if(save.disabled)e.preventDefault();});let fingerprint='',key='';form.onsubmit=async e=>{e.preventDefault();const data=new FormData(form),changes={};if(data.get('vencimento'))changes.vencimento=data.get('vencimento');if(data.get('valor_original'))changes.valor_original=data.get('valor_original');if(!Object.keys(changes).length){feedback.textContent='Preencha ao menos um campo.';return;}const payload={lancamentos:items.map(r=>({idlancamento:r.idlancamento,versao:r.versao})),alteracoes:changes,motivo:data.get('motivo')};const mark=JSON.stringify(payload);if(mark!==fingerprint){fingerprint=mark;key=uuid();}save.disabled=cancel.disabled=true;try{await api('lancamentos/editar-lote',payload,key);dialog.close();selected.clear();document.dispatchEvent(new Event('ederp:refresh'));}catch(e){feedback.textContent=e.message;}finally{save.disabled=cancel.disabled=false;}};document.body.append(dialog);dialog.showModal();
    }
    const deletable=r=>EDERP.caps?.deleteFinance&&(EDERP.caps?.admin||(r.status!=='baixado'&&Number(r.valor_baixa||0)===0));
    const selectable=r=>(EDERP.caps?.editFinance&&editable(r))||deletable(r);
    function removeTitle(row){removeTitles([row],false);}
    function removeTitles(items,bulk=true){
      if(!items.length||items.length>100||!items.every(deletable))return;
      const dialog=el('dialog',undefined,'journey-confirm ederp erp-finance-dialog erp-finance-delete'),form=el('form',undefined,'ederp-form'),reason=field('motivo','Motivo da exclusão','textarea'),save=el('button',bulk?'Excluir selecionados':'Excluir lançamento'),cancel=el('button','Voltar'),feedback=el('p'),title=el('h2',bulk?'Excluir '+items.length+' lançamento'+(items.length===1?'':'s'):'Excluir lançamento #'+items[0].idlancamento);title.id='erp-finance-delete-title';dialog.setAttribute('aria-labelledby',title.id);reason.querySelector('textarea').maxLength=2000;save.type='submit';cancel.type='button';save.classList.add('erp-finance-delete-confirm');feedback.setAttribute('role','status');
      const sum=key=>items.reduce((n,r)=>n+Math.round(Number(r[key]||0)*100),0)/100;
      const fields=bulk?[['Quantidade',items.length],['Valor líquido total',currency(sum('valor_liquido'))],['Valor pago total',currency(sum('valor_baixa'))]]:[['Contrato',items[0].contrato],['Parcela',items[0].parcela],['Situação',financialLabels[items[0].status]||items[0].status],['Valor líquido',currency(items[0].valor_liquido)],['Valor pago',currency(items[0].valor_baixa)]];
      const identity=recordPanel([['Aluno',window.EDERPRecordLinks.student(list.value,list.selectedOptions[0]?.textContent),true],...fields]);
      identity.classList.add('erp-finance-delete-details');dialog.append(title,identity);
      if(bulk){const preview=el('ol',undefined,'erp-finance-delete-items');preview.setAttribute('aria-label','Lançamentos selecionados para exclusão');for(const row of items){const item=el('li');item.append(el('strong','Contrato '+row.contrato+' · Parcela '+row.parcela),el('span','Lançamento #'+row.idlancamento+' · Vencimento '+dateBR(row.vencimento)+' · '+(financialLabels[row.status]||row.status)),el('span','Líquido '+currency(row.valor_liquido)+' · Pago '+currency(row.valor_baixa)));preview.append(item);}dialog.append(preview,el('p','Todos os lançamentos serão validados antes da exclusão. Se algum estiver alterado ou sem permissão, nenhum será excluído.'));}
      const warning=el('p',(bulk?'Os lançamentos sairão':'O lançamento sairá')+' das consultas e dos totais do ERP. Os pagamentos e o histórico de auditoria serão preservados. Esta exclusão não cancela a fatura nem estorna pagamentos no Educbank.','erp-finance-delete-warning');
      form.append(reason,save,cancel,feedback);dialog.append(warning,form);cancel.onclick=()=>dialog.close();dialog.onclose=()=>dialog.remove();dialog.addEventListener('cancel',e=>{if(save.disabled)e.preventDefault();});let key='',fingerprint='';
      form.onsubmit=async e=>{e.preventDefault();if(save.disabled)return;const motive=reason.querySelector('textarea').value.trim();if(!motive){feedback.textContent='Informe o motivo da exclusão.';return;}const payload=bulk?{lancamentos:items.map(r=>({idlancamento:r.idlancamento,versao:r.versao})),motivo:motive}:{versao:items[0].versao,motivo:motive};const mark=JSON.stringify(payload);if(mark!==fingerprint){fingerprint=mark;key=uuid();}save.disabled=cancel.disabled=true;try{const result=await api(bulk?'lancamentos/excluir-lote':'lancamentos/'+items[0].idlancamento+'/excluir',payload,key);dialog.close();const count=bulk?Number(result.excluidos):1;notice.textContent=(count===1?'Lançamento excluído':count+' lançamentos excluídos')+' com registro no histórico de auditoria.';document.dispatchEvent(new Event('ederp:refresh'));}catch(error){feedback.textContent=error.message;}finally{save.disabled=cancel.disabled=false;}};document.body.append(dialog);dialog.showModal();if(bulk){title.tabIndex=-1;title.focus({preventScroll:true});dialog.scrollTop=0;}
    }
    function details(row){return installmentSummary(row,{nome:list.selectedOptions[0]?.textContent||''});}
    function paint(){const visible=rows.filter(r=>!status.value||r.status===status.value),wrap=el('div',undefined,'ederp-table-wrap'),t=el('table',undefined,'journey-cards'),head=el('tr'),thead=el('thead'),body=el('tbody');const cols=['Lançamento','Contrato / parcela','Vencimento','Valor original','Desconto condicional previsto','Desconto incondicional','Valor líquido','Pago','Saldo a pagar','Situação'];
      if(canSelect){const cell=el('th'),all=el('input');all.type='checkbox';all.setAttribute('aria-label',EDERP.caps?.deleteFinance?'Selecionar todos os lançamentos disponíveis':'Selecionar todos os lançamentos editáveis');const eligible=visible.filter(selectable);all.disabled=!eligible.length;all.checked=eligible.length>0&&eligible.every(r=>selected.has(r.idlancamento));all.indeterminate=!all.checked&&eligible.some(r=>selected.has(r.idlancamento));all.onchange=()=>{for(const r of eligible)if(all.checked)selected.set(r.idlancamento,r);else selected.delete(r.idlancamento);paint();};cell.append(all);head.append(cell);}cols.forEach((name,i)=>{const th=el('th',name);if([4,5,6].includes(i))th.classList.add('erp-finance-extra');if(i>=3&&i<=8)th.classList.add('erp-finance-amount');head.append(th);});head.append(el('th','Ações'));t.classList.add('erp-finance-table','erp-installments-table');thead.append(head);t.append(thead,body);
      for(const r of visible){const tr=el('tr');if(canSelect){const cell=el('td'),check=el('input');cell.dataset.label='Selecionar';check.type='checkbox';check.checked=selected.has(r.idlancamento);check.disabled=!selectable(r);check.setAttribute('aria-label','Selecionar lançamento '+r.idlancamento);check.onchange=()=>{if(check.checked)selected.set(r.idlancamento,r);else selected.delete(r.idlancamento);paint();};cell.append(check);tr.append(cell);}const vals=[r.idlancamento,r.contrato+' / '+r.parcela,dateBR(r.vencimento),currency(r.valor_original),currency(r.desconto_condicional_previsto??r.desconto_condicional),currency(r.desconto_incondicional),currency(r.valor_liquido),currency(r.valor_baixa),currency(r.saldo_a_pagar??r.saldo_aberto),{em_aberto:'Em aberto',vencido:'Vencido',baixado:'Pago',cancelado:'Cancelado'}[r.status]||r.status];vals.forEach((v,i)=>{const td=el('td',v);td.dataset.label=cols[i];if([4,5,6].includes(i))td.classList.add('erp-finance-extra');if(i>=3&&i<=8)td.classList.add('erp-finance-amount');if(i===1)td.replaceChildren(summaryLink(r,{nome:list.selectedOptions[0]?.textContent||''},r.contrato+' / '+r.parcela));if(i===9){td.classList.add('erp-finance-status');td.replaceChildren(financialIndicators(r));}tr.append(td);});{const cell=el('td',undefined,'erp-finance-row-actions'),detail=el('button','Detalhes');cell.dataset.label='Ações';const actions=[detail],invoice=invoiceLink(r),receipt=receiptButton(r);if(invoice)actions.push(invoice);if(receipt)actions.push(receipt);detail.type='button';detail.onclick=()=>details(r);if(EDERP.caps?.editFinance){const button=el('button','Editar');button.type='button';button.disabled=!editable(r);button.onclick=()=>edit([r]);actions.push(button);}if(EDERP.caps?.settle&&editable(r)){const pay=el('button','Registrar baixa');pay.type='button';pay.onclick=()=>financialOperation('lancamentos/{id}/baixas',r.idlancamento,list.value,r,list.selectedOptions[0]?.textContent||'');actions.push(pay);}if(cancellable(r)){const cancel=el('button','Cancelar lançamento');cancel.type='button';cancel.onclick=()=>cancelTitle(r);actions.push(cancel);}if(deletable(r)){const remove=el('button','Excluir lançamento');remove.type='button';remove.classList.add('erp-finance-delete-action');remove.onclick=()=>removeTitle(r);actions.push(remove);}cell.append(window.EDERPActionMenu.create(actions,c,'Ações do lançamento '+r.idlancamento));tr.append(cell);}body.append(tr);}wrap.append(t);out.replaceChildren(visible.length?wrap:el('p','Nenhum lançamento encontrado.'));summary.replaceChildren();if(list.value){for(const [label,key]of [['Valor total','valor_original'],['Valor pago','valor_baixa'],['Valor líquido','valor_liquido'],['Inadimplente','vencido']]){const card=el('section',undefined,'ederp-card');const cents=visible.reduce((sum,row)=>sum+Math.round(Number(key==='vencido'?(row.status==='vencido'?Math.max(0,Number(row.saldo_a_pagar??row.saldo_aberto??0)):0):(row[key]??0))*100),0);card.append(el('span',label),el('strong',currency(cents/100)));if(key==='vencido')card.classList.add('erp-finance-overdue');summary.append(card);}}const eligible=visible.filter(selectable),selection=[...selected.values()],valid=selection.length>0&&selection.length<=100;selectVisible.disabled=!eligible.length;selectVisible.textContent=eligible.length&&eligible.every(r=>selected.has(r.idlancamento))?'Limpar seleção':'Selecionar todos';count.textContent=selected.size+' selecionados'+(selected.size>100?' · Limite: 100 por operação':'');batch.disabled=!valid||selection.some(r=>!editable(r));batch.title=selection.some(r=>!editable(r))?'Selecione apenas lançamentos em aberto ou vencidos para editar.':'';bulkRemove.disabled=!valid||selection.some(r=>!deletable(r));bulkRemove.title=selection.some(r=>!deletable(r))?'A seleção inclui lançamentos que seu perfil não pode excluir.':'';}
    async function loadTitles(){const token=++generation;if(!list.value){rows=[];paint();return;}rows=[];paint();out.replaceChildren(el('p','Carregando lançamentos…'));try{const data=await api('alunos/'+list.value+'/financeiro'+periodQuery());if(token!==generation)return;rows=data;paint();}catch(e){if(token===generation)out.textContent=e.message;}}
    async function load(){if(directoryLoading)return;directoryLoading=true;prev.disabled=next.disabled=b.disabled=list.disabled=true;const requestPage=page;notice.textContent='Buscando alunos...';try{const d=await api('financeiro/alunos?page='+requestPage+'&search='+encodeURIComponent(f.querySelector('input').value));directoryTotal=Math.max(0,Number(d.total)||0);list.replaceChildren(new Option('Selecione...',''));d.items.forEach(a=>list.append(new Option(a.nome+' · RA '+a.ra,a.idaluno)));notice.textContent=d.total+' alunos encontrados · Página '+requestPage;selected.clear();rows=[];generation++;paint();}catch(e){directoryTotal=0;notice.textContent=e.message;}finally{directoryLoading=false;b.disabled=list.disabled=false;prev.disabled=page<=1;next.disabled=page*20>=directoryTotal;nav.hidden=directoryTotal<=20;}}
    f.onsubmit=e=>{e.preventDefault();if(directoryLoading)return;page=1;load();};prev.onclick=()=>{if(directoryLoading||page<=1)return;page--;load();};next.onclick=()=>{if(directoryLoading||page*20>=directoryTotal)return;page++;load();};list.onchange=()=>{selected.clear();loadTitles();};status.onchange=()=>{selected.clear();paint();};selectVisible.onclick=()=>{const eligible=rows.filter(r=>(!status.value||r.status===status.value)&&selectable(r));const clear=eligible.every(r=>selected.has(r.idlancamento));for(const r of eligible)if(clear)selected.delete(r.idlancamento);else selected.set(r.idlancamento,r);paint();};batch.onclick=()=>edit([...selected.values()]);bulkRemove.onclick=()=>removeTitles([...selected.values()]);document.addEventListener('ederp:refresh',()=>{selected.clear();loadTitles();});load();
  });
  function familySchedule(lessons){
    const dayNames=['Segunda-feira','Terça-feira','Quarta-feira','Quinta-feira','Sexta-feira','Sábado','Domingo'];
    const lastDay=Math.max(5,...lessons.map(lesson=>Number(lesson.dia_semana)));
    const periods=new Map(),assignments=new Map();
    for(const lesson of lessons){
      periods.set(Number(lesson.numero),lesson);
      assignments.set(lesson.numero+'-'+lesson.dia_semana,lesson.disciplina);
    }
    const region=el('div',undefined,'erp-schedule-scroll'),schedule=el('table',undefined,'erp-schedule-table erp-family-schedule');
    const thead=el('thead'),head=el('tr'),tbody=el('tbody');
    region.tabIndex=0;region.setAttribute('role','region');region.setAttribute('aria-label','Horário semanal');
    for(const label of ['Aula e horário',...dayNames.slice(0,lastDay)]){
      const th=el('th',label);th.scope='col';head.append(th);
    }
    thead.append(head);schedule.append(thead,tbody);region.append(schedule);
    for(const [number,period] of [...periods.entries()].sort((a,b)=>a[0]-b[0])){
      const tr=el('tr'),time=el('th');time.scope='row';
      time.append(el('strong','Aula '+String(number).padStart(2,'0')),el('small',period.inicio+' – '+period.fim));tr.append(time);
      for(let day=1;day<=lastDay;day++)tr.append(el('td',assignments.get(number+'-'+day)||'—'));
      tbody.append(tr);
    }
    return region;
  }
  document.querySelectorAll('[data-ederp-portal]').forEach(async portal=>{
    const scope=portal.dataset.ederpPortal;
    try{const students=await api('me/alunos');portal.replaceChildren(el('h2','Portal educacional'));if(!students.length){portal.append(el('p','Não há alunos vinculados à sua conta. Procure a secretaria.'));return;}
      const label=el('label','Aluno'),select=el('select');students.forEach(s=>{const o=el('option',s.nome+' · RA '+s.ra);o.value=s.idaluno;select.append(o);});label.append(select);portal.append(label);const contents=el('div');portal.append(contents);
      let generation=0;
      async function show(){const current=++generation,id=select.value;contents.replaceChildren();
        const sections=scope==='all'?['academic','finance','renew']:[scope];
        for(const section of sections){if(current!==generation)return;const box=el('section',undefined,'ederp-card');contents.append(box);
          try{if(section==='renew'){box.classList.add('erp-renewal-section');const offers=await api('alunos/'+id+'/ofertas-rematricula?codperiodo='+encodeURIComponent(EDERP.currentPeriod||''));if(current!==generation)return;box.append(el('h3','Rematrícula'));if(!offers.length)box.append(el('p','Nenhuma oferta disponível neste momento.'));
            offers.forEach(o=>{
              const card=el('section',undefined,'ederp-card erp-renewal-flow'),target=o.turmas[0];box.append(card);
              card.append(el('h3','Rematrícula · '+(o.periodo_destino?.codigo||'Próximo período')),el('p','Disponível de '+dateBR(o.abertura_em)+' até '+dateBR(o.encerramento_em)));
              const start=el('button','Iniciar rematrícula');start.type='button';card.append(start);
              start.onclick=()=>{
                if(o.indisponivel){const warning=el('div',undefined,'erp-renewal-danger');warning.setAttribute('role','alert');warning.append(el('h4','Rematrícula indisponível'),el('p',o.mensagem_indisponivel));card.replaceChildren(warning);return;}
                let step=0,manualAccepted=false;const steps=o.manual_aluno?['Apresentação','Turma de destino','Manual do Aluno','Termo e confirmação']:['Apresentação','Turma de destino','Termo e confirmação'];const progress=el('p',undefined,'erp-renewal-progress'),body=el('div'),nav=el('div',undefined,'erp-renewal-nav'),back=el('button','Voltar'),next=el('button','Avançar');back.type=next.type='button';nav.append(back,next);card.replaceChildren(progress,body,nav);progress.setAttribute('aria-live','polite');
                function paint(){progress.textContent='Etapa '+(step+1)+' de '+steps.length+' · '+steps[step];body.replaceChildren();back.hidden=step===0;next.hidden=step===steps.length-1;next.disabled=false;
                  if(step===0)body.append(el('h3','Vamos iniciar a rematrícula'),el('p',o.texto_apresentacao,'ederp-term'));
                  if(step===1){body.append(el('h3','Próxima turma'),recordPanel([['Turma',target?.nome],['Curso',target?.curso]]),el('p','A turma de destino foi definida pela escola.'));}
                  if(o.manual_aluno&&step===2){const viewer=el('section',undefined,'erp-pdf-reader'),tools=el('div',undefined,'erp-pdf-toolbar'),download=el('a','Baixar PDF'),full=el('button','Tela cheia'),frame=el('iframe');download.href=o.manual_aluno.url;download.target='_blank';download.rel='noopener';download.setAttribute('download','Manual-do-Aluno.pdf');frame.src=o.manual_aluno.url+'#toolbar=1&view=FitH';frame.title='Manual do Aluno — visualizador PDF';full.type='button';full.onclick=()=>viewer.requestFullscreen?.().catch(()=>{});tools.append(download,full);viewer.append(tools,frame);const check=el('label',undefined,'ederp-check'),agree=el('input');agree.type='checkbox';agree.checked=manualAccepted;check.append(agree,el('span','Li e concordo com o Manual do Aluno.'));next.disabled=!manualAccepted;agree.onchange=()=>{manualAccepted=agree.checked;next.disabled=!manualAccepted;};body.append(el('h3','Manual do Aluno'),viewer,el('p','Use os controles do PDF para navegar e ampliar. Caso o documento não apareça no seu dispositivo, use Baixar PDF.'),check);}
                  if(step===steps.length-1){const panel=form('Termo de rematrícula','rematriculas',[],{idoferta:o.idoferta,idmatricula_origem:o.idmatricula_origem,versao_termo:o.versao_termo,idturma:target.idturma,idplano:target.plano.idplano,plano_versao:target.plano.versao,pontualidade_valor:target.plano.pontualidade_valor||'0.00',pontualidade_inclusa:true,...(o.manual_aluno?{aceite_manual:'1',manual_versao:o.manual_aluno.versao}:{})}),f=panel.querySelector('form');f.dataset.modalInline='1';
                    const submit=f.querySelector('[type=submit]');submit.textContent='Confirmar rematrícula';
                    const check=el('label',undefined,'ederp-check'),accept=el('input');accept.type='checkbox';accept.name='aceite';accept.required=true;check.append(accept,el('span','Li e aceito o termo da rematrícula.'));
                    const values=recordPanel([['Anuidade sem desconto de pontualidade',currency(target.plano.valor_anuidade)],['Primeiro vencimento',dateBR(o.primeiro_vencimento)],['Pontualidade por parcela',currency(target.plano.pontualidade_valor||0)]]);
                    submit.before(el('div',o.texto_termo,'ederp-term'),values,el('p','A pontualidade já está incluída no plano e é abatida no pagamento em dia. As parcelas serão geradas posteriormente pelo setor financeiro.'),check);body.append(panel);
                  }
                }
                back.onclick=()=>{step--;paint();};next.onclick=()=>{if(o.manual_aluno&&step===2&&!manualAccepted)return;step++;paint();};paint();
              };
            });
          }else{const rows=await api('alunos/'+id+'/'+(section==='finance'?'financeiro':'matriculas')+'?codperiodo='+encodeURIComponent(EDERP.currentPeriod||''));if(current!==generation)return;box.append(el('h3',section==='finance'?'Financeiro':'Matrículas'),section==='finance'?familyFinancialTable(rows,students.find(s=>String(s.idaluno)===String(id))||{}):table(rows,undefined,['status','data_matricula','contratos','periodo','curso','turma','turno']));
            if(section==='academic'){
              const active=rows.filter(row=>row.status==='cursando'&&Array.isArray(row.disciplinas));
              if(active.length)box.append(el('h3','Disciplinas da turma'));
              for(const row of active){
                if(active.length>1)box.append(el('h4',row.turma+' · '+row.periodo));
                if(row.disciplinas.length){
                  const list=el('ul',undefined,'erp-study-subjects');
                  row.disciplinas.forEach(name=>list.append(el('li',name)));
                  box.append(list);
                }else box.append(el('p','A escola ainda não cadastrou as disciplinas desta turma.'));
                if(row.horario?.length)box.append(el('h4','Horário semanal'),familySchedule(row.horario));
              }
            }
          }}
          catch(e){box.append(el('p',e.message));}
        }
      }
      select.onchange=show;document.addEventListener('ederp:refresh',show);show();
    }catch(e){portal.replaceChildren(el('p',e.message));}
  });
})();
