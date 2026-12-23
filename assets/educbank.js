(()=>{'use strict';
const h=(t,text,cls)=>{const x=document.createElement(t);if(text instanceof Node)x.append(text);else if(text!==undefined)x.textContent=text;if(cls)x.className=cls;return x;};
const button=(text,fn)=>{const b=h('button',text);b.type='button';b.onclick=fn;return b;};
const studentName=row=>{const name=document.createDocumentFragment();name.append(window.EDERPRecordLinks?.student(row.idaluno,row.aluno)??row.aluno??'Aluno',row.ra?' · RA '+row.ra:'');return name;};
const statuses={espera_assinatura:'Aguardando envio para assinatura',pendente:'Pendente',sincronizado:'Sincronizado',erro:'Erro',revisao:'Conferir',ignorado:'Não enviado'};
const remoteStates={Paid:'Paga',Canceled:'Cancelada',Pending:'Pendente',Generated:'Gerada',Overdue:'Vencida',Expired:'Expirada'};
const events={solicitar_cancelamento:'Cancelamento solicitado',tentar:'Início da tentativa',resultado:'Resultado do processamento',
 pausar:'Registro pausado',retomar:'Registro retomado',priorizar:'Prioridade aumentada',prioridade_normal:'Prioridade normal',reprocessar:'Reprocessamento solicitado'};
const localTime=value=>value?new Date(value.replace(' ','T')+'Z').toLocaleString('pt-BR'):'—';
function detailsPanel(fields){
 const panel=h('dl',undefined,'erp-record-grid erp-record-panel');
 for(const [label,value] of fields){const item=h('div');item.append(h('dt',label),h('dd',value??'Não informado'));panel.append(item);}
 return panel;
}
async function api(path,body){const r=await fetch(EDERP.root+'educbank/'+path,{method:body?'POST':'GET',credentials:'same-origin',cache:'no-store',headers:{'X-WP-Nonce':EDERP.nonce,...(body?{'Content-Type':'application/json','Idempotency-Key':crypto.randomUUID()}:{})},...(body?{body:JSON.stringify(body)}:{})});const d=await r.json();if(!r.ok)throw Error(d.message||'Não foi possível concluir.');return d;}
function input(f,key,label,value='',type='text'){const l=h('label',label),i=h('input');i.name=key;i.type=type;i.value=value;i.dataset.preserveCase='1';i.setAttribute('aria-label',label);l.append(i);f.append(l);return i;}
function select(f,label,options,value=''){const l=h('label',label),s=h('select');s.setAttribute('aria-label',label);for(const [key,text]of options)s.append(new Option(text,key));s.value=String(value);l.append(s);f.append(l);return s;}
function modal(title,host){const opener=document.activeElement,d=h('dialog',undefined,'ederp erp-form-dialog erp-educbank-dialog'),head=h('header',undefined,'erp-modal-header'),body=h('div',undefined,'erp-modal-body'),f=h('form',undefined,'ederp-form'),msg=h('p','', 'erp-feedback'),close=button('Fechar',()=>{if(f.dataset.saving!=='1')d.close();});close.className='erp-secondary';d.setAttribute('aria-label',title);head.append(h('h2',title),close);body.append(f,msg);d.append(head,body);(host.closest('.journey-app,.ederp')||document.body).append(d);d.addEventListener('cancel',e=>{if(f.dataset.saving==='1')e.preventDefault();});d.addEventListener('close',()=>{d.remove();if(opener?.isConnected)opener.focus();});d.showModal();return {d,f,msg};}
function submit(f,msg,text,run,done){const b=h('button',text);b.type='submit';f.append(b);f.onsubmit=async e=>{e.preventDefault();if(b.disabled||!f.reportValidity())return;b.disabled=true;f.dataset.saving='1';msg.textContent='Processando...';try{const r=await run();await done(r);}catch(e){msg.className='erp-feedback error';msg.textContent=e.message;}finally{b.disabled=false;f.dataset.saving='0';}};}
async function settings(root){
 const payload=await api('configuracao'),s=payload.configuracao,c=h('section',undefined,'ederp-card erp-educbank');root.append(c);const head=h('div',undefined,'erp-page-heading');head.append(h('h2','Cobranças Educbank'),h('span',(s.ativo?'Ativa':'Desativada')+' · '+(s.ambiente==='sandbox'?'Sandbox':'Produção'),'erp-badge'));c.append(head,h('p','O envio confirmado do contrato para assinatura libera a integração. A fila cria primeiro a matrícula no Educbank e depois uma fatura por parcela elegível. Se o contrato ainda estiver sem parcelas, o ERP as gera automaticamente. Alunos com bolsa integral ficam fora do envio.'),h('p','Ative o retorno de pagamentos para registrar automaticamente a baixa com os valores confirmados no Educbank.'),h('p','A fila é processada automaticamente. Use Processar fila para executar um lote agora.'));
 const notice=h('p','', 'erp-feedback'),tools=h('div',undefined,'ederp-tools');notice.setAttribute('role','status');c.append(tools,notice);const reload=async()=>{c.remove();await settings(root);};
 function config(){const {d,f,msg}=modal('Configurar Educbank desta coligada',root),active=select(f,'Integração',[['0','Desativada'],['1','Ativa']],String(s.ativo)),env=select(f,'Ambiente de envio',[['sandbox','Sandbox'],['producao','Produção']],s.ambiente),credentials={};
  for(const key of ['sandbox','producao']){const box=h('fieldset');box.append(h('legend',key==='sandbox'?'Sandbox':'Produção'));const tenant=input(box,'tenant_'+key,'Tenant · '+key,s[key].tenant),token=input(box,'token_'+key,(s[key].token_configurado?'Novo token (vazio mantém o atual)':'Token')+' · '+key,'','password');tenant.placeholder='nome-da-escola';token.autocomplete='new-password';credentials[key]={tenant,token};f.append(box);}
  const item=input(f,'item_nome','Identificador do produto mensalidade',s.item_nome),plan=select(f,'Plano contratado no Educbank',[['','Selecione...'],...payload.planos.map(x=>[x,x])],s.plano),fine=input(f,'multa','Multa (%)',s.multa),interest=input(f,'juros_diarios','Juros diários (%)',s.juros_diarios);f.append(h('p','Use o identificador do produto e os percentuais acordados com o Educbank. Exemplo: 2.00 significa 2%. Desconto por pontualidade usa a configuração já existente do ERP.'));
  submit(f,msg,'Salvar configuração',()=>api('configuracao',{...s,ativo:active.value==='1',ambiente:env.value,item_nome:item.value,plano:plan.value,multa:fine.value.replace(',','.'),juros_diarios:interest.value.replace(',','.'),...Object.fromEntries(Object.entries(credentials).map(([key,x])=>[key,{tenant:x.tenant.value.trim(),token:x.token.value.trim()}]))}),async()=>{d.close();await reload();});
 }
 let chosenPeriod=String(Number(EDERP.period)||Number(EDERP.currentPeriod)||''),cursor=0,busy=false;
 async function mapping(){try{const data=await api('mapeamentos?codperiodo='+encodeURIComponent(chosenPeriod||'0')),{d,f,msg}=modal('Mapear período e séries Educbank',root);let classes=data.turmas;
  const period=select(f,'Período letivo',[['','Selecione...'],...data.periodos.map(p=>[p.codperiodo,p.codigo+' · '+p.descricao])],chosenPeriod),year=input(f,'ano','Ano letivo Educbank','','number'),term=select(f,'Ciclo',[['','Anual'],['1','1º semestre'],['2','2º semestre']]),area=h('div',undefined,'erp-educbank-class-map');f.append(area);let inputs={},loading=false;
  function render(){const current=data.periodos.find(p=>String(p.codperiodo)===period.value),map=s.periodos[period.value];year.value=map?.ano||current?.data_inicio?.slice(0,4)||'';year.min='1900';year.max='2200';year.required=true;term.value=map?.semestre??'';inputs={};area.replaceChildren();for(const row of classes)inputs[row.idturma]=select(area,row.nome+' · '+row.curso,[['','Não mapeada'],...payload.programas.map(x=>[x,x])],s.turmas[row.idturma]||'');}
  period.onchange=async()=>{if(loading)return;loading=true;period.disabled=true;msg.textContent='Carregando turmas...';try{classes=(await api('mapeamentos?codperiodo='+encodeURIComponent(period.value||0))).turmas;render();msg.textContent='';}catch(e){msg.textContent=e.message;}finally{loading=false;period.disabled=false;}};render();
  submit(f,msg,'Salvar mapeamento',()=>{if(loading)throw Error('Aguarde as turmas.');if(!period.value)throw Error('Selecione o período.');const turmas={...s.turmas};for(const [id,i]of Object.entries(inputs)){if(i.value)turmas[id]=i.value;else delete turmas[id];}return api('configuracao',{...s,periodos:{...s.periodos,[period.value]:{ano:Number(year.value),semestre:term.value?Number(term.value):null}},turmas});},async()=>{chosenPeriod=period.value;d.close();await reload();});
 }catch(e){notice.textContent=e.message;}}
 async function action(b,fn){if(busy)return;busy=true;b.disabled=true;notice.className='erp-feedback';notice.textContent='Processando...';try{await fn();}catch(e){notice.className='erp-feedback error';notice.textContent=e.message;}finally{b.disabled=false;busy=false;}}
 const test=button('Testar conexão',()=>action(test,async()=>{const r=await api('testar',{});notice.textContent='Consultas de matrículas e faturas confirmadas em '+r.ambiente+'. Criações e alterações são verificadas ao processar a fila. Nenhum registro foi criado.';})),process=button('Processar fila',()=>action(process,async()=>{const r=await api('processar',{});notice.textContent=r.ocupado?'A fila já está em processamento.':r.desativado?'Integração desativada.':r.pausada?'A fila de envios está pausada.':r.processados+' registros processados neste lote.';await listing();}));
 async function paymentReturns(){
  const {f,msg}=modal('Retorno de pagamentos Educbank',root);f.onsubmit=e=>e.preventDefault();f.classList.add('erp-return-form');let state=payload.retorno||{ativo:false},page=1,serial=0;
  const summary=h('p'),details=h('p'),url=input(f,'url_retorno','Endereço do retorno',state.url||'');url.readOnly=true;
  const tools=h('div',undefined,'ederp-tools erp-return-tools'),results=h('div',undefined,'erp-return-results'),nav=h('div',undefined,'ederp-tools erp-educbank-pagination'),info=h('span');
  f.prepend(h('p','O Educbank avisa o pagamento e o ERP confirma a fatura na API antes de baixar. A consulta periódica recupera avisos não entregues. Em sandbox, os pagamentos são de teste.'),summary,details);f.append(tools);
  async function run(b,fn){if(f.dataset.saving==='1')return;f.dataset.saving='1';b.disabled=true;msg.className='erp-feedback';msg.textContent='Processando...';try{await fn();}catch(e){msg.className='erp-feedback error';msg.textContent=e.message;}finally{f.dataset.saving='0';b.disabled=false;render();}}
  const enable=button('Ativar retorno e configurar webhook',()=>run(enable,async()=>{const r=await api('retorno/configuracao',{ativo:1});state=r.retorno;payload.retorno=state;msg.textContent=r.mensagem;})),disable=button('Desativar retorno',()=>run(disable,async()=>{const r=await api('retorno/configuracao',{ativo:0});state=r.retorno;payload.retorno=state;msg.textContent=r.mensagem;})),process=button('Processar avisos',()=>run(process,async()=>{const r=await api('retorno/processar',{});msg.textContent=r.ocupado?'Retorno já em processamento.':r.desativado?'Ative o retorno neste ambiente.':r.processados+' avisos processados.';await listing();})),query=button('Consultar pagamentos',()=>run(query,async()=>{const r=await api('retorno/consultar',{});if(r.retorno){state=r.retorno;payload.retorno=state;}msg.textContent=r.ocupado?'Retorno já em processamento.':r.desativado?'Ative o retorno neste ambiente.':r.consultadas+' faturas consultadas; '+r.baixadas+' baixas; '+r.conferir+' para conferência.'+(r.mais?' Há mais faturas. Clique em Consultar pagamentos para o próximo lote.':'');await listing();}));tools.append(enable,disable,process,query);
  const filters=h('div',undefined,'ederp-tools'),filter=select(filters,'Situação do retorno',[['','Todas'],['pendente','Pendente'],['processado','Processado'],['erro','Erro temporário'],['revisao','Conferir']]),refresh=button('Atualizar retornos',()=>listing());filters.append(refresh);f.append(h('h3','Histórico de retornos'),filters,results,nav);
  const prev=button('Anterior',()=>{if(page>1){page--;listing();}}),next=button('Próxima',()=>{page++;listing();});nav.append(prev,info,next);filter.onchange=()=>{page=1;listing();};
  function render(){summary.textContent=(s.ambiente==='sandbox'?'Sandbox':'Produção')+' · '+(state.ativo?'Retorno ativo':'Retorno desativado')+' · '+(state.webhook_confirmado?'Webhook confirmado':'Webhook pendente');details.textContent=state.erro_consulta||state.erro||'As baixas são processadas em segundo plano pelo WordPress. Você também pode executar um lote abaixo.';if(state.ultima_consulta)details.textContent+=' Última consulta: '+new Date(state.ultima_consulta.replace(' ','T')+'Z').toLocaleString('pt-BR')+'.';url.value=state.url||url.value;for(const b of [enable,disable,process,query])b.disabled=f.dataset.saving==='1';disable.hidden=!state.ativo;enable.textContent=state.ativo?'Reconfigurar webhook':'Ativar retorno e configurar webhook';process.disabled=query.disabled=f.dataset.saving==='1'||!state.ativo;}
  async function listing(){const turn=++serial;prev.disabled=next.disabled=refresh.disabled=true;try{const data=await api('retorno/historico?page='+page+'&status='+encodeURIComponent(filter.value));if(turn!==serial||!f.isConnected)return;results.replaceChildren();for(const row of data.items){const card=h('article',undefined,'ederp-card erp-return-card'),head=h('div',undefined,'erp-page-heading');head.append(h('strong',studentName(row)),h('span',{pendente:'Pendente',processado:'Processado',erro:'Erro temporário',revisao:'Conferir'}[row.status]||row.status,'erp-badge'));const fields=[['Parcela / lançamento',row.external_id],['Situação no Educbank',row.status_remoto],['Recebido em',row.criado_em],['Tentativas',row.tentativas]];if(row.resultado?.acao)fields.push(['Resultado',({baixado:'Baixa registrada',ja_processado:'Pagamento já registrado',estornado:'Baixa estornada',baixa_local_conciliada:'Baixa manual conciliada',sem_baixa:'Sem novo recebimento'})[row.resultado.acao]||row.resultado.acao]);if(row.resultado?.valor_pago)fields.push(['Valor pago confirmado',Number(row.resultado.valor_pago).toLocaleString('pt-BR',{style:'currency',currency:'BRL'})]);card.append(head,detailsPanel(fields));if(row.erro)card.append(h('p',row.erro,'erp-feedback error'));if(['erro','revisao'].includes(row.status)){const retry=button('Reprocessar retorno',()=>run(retry,async()=>{await api('retorno/'+row.idretorno+'/reprocessar',{});msg.textContent='Aviso recolocado na fila. Use Processar avisos ou aguarde o processamento automático.';await listing();}));card.append(retry);}results.append(card);}if(!data.items.length)results.append(h('p','Nenhum retorno encontrado.'));prev.disabled=page<=1;next.disabled=page*20>=data.total;info.textContent='Página '+page+' · '+data.total+' retornos';}catch(e){if(turn===serial)msg.textContent=e.message;}finally{if(turn===serial)refresh.disabled=false;}}
  render();await listing();
 }
 tools.append(button('Configurar conexão',config),button('Mapear período e séries',mapping),button('Retorno de pagamentos',paymentReturns),test,process);
 const old=h('section',undefined,'erp-educbank-backlog');old.append(h('h3','Matrículas já existentes'));const periods=await api('mapeamentos?codperiodo=0'),period=select(old,'Período para enfileirar',[['','Selecione...'],...periods.periodos.map(p=>[p.codperiodo,p.codigo+' · '+p.descricao])],chosenPeriod),enqueue=button('Enfileirar até 20 matrículas',()=>action(enqueue,async()=>{if(!period.value)throw Error('Selecione o período para enfileirar.');const r=await api('enfileirar',{codperiodo:period.value,cursor});cursor=r.proximo_cursor;enqueue.textContent=cursor?'Enfileirar próximas 20 matrículas':'Enfileirar até 20 matrículas';notice.textContent=r.enfileiradas+' matrículas e seus lançamentos enfileirados.'+(cursor?' Há mais matrículas neste período.':' Período concluído.');if(cursor===null)cursor=0;await listing();}));period.onchange=()=>{cursor=0;enqueue.textContent='Enfileirar até 20 matrículas';};old.append(enqueue,h('p','Os novos envios deste período exigem contrato enviado para assinatura ou já assinado.'));c.append(old);
 const queue=h('section',undefined,'erp-educbank-queue'),heading=h('div',undefined,'erp-page-heading');
 const queueStatus=h('span','', 'erp-badge');
 let queuePaused=false,page=1,serial=0,term='';
 const pauseQueue=button('Pausar fila',()=>action(pauseQueue,async()=>{
   const response=await api('fila/controle',{acao:queuePaused?'retomar':'pausar'});
   notice.textContent=response.pausada?'Fila de envios pausada. Novas alterações continuam entrando na fila.':'Fila de envios retomada.';
   await listing();
 }));
 tools.append(pauseQueue);heading.append(h('h3','Fila e histórico de envios'),queueStatus);
 const filters=h('form',undefined,'ederp-tools'),filter=select(filters,'Situação do envio',[['','Todas'],...Object.entries(statuses),['pausado','Pausados']]);
 const search=input(filters,'busca','Buscar por aluno, RA ou lançamento','','search');search.maxLength=80;
 const find=h('button','Buscar na fila');find.type='submit';
 const refresh=button('Atualizar fila',()=>listing()),results=h('div'),nav=h('div',undefined,'ederp-tools erp-educbank-pagination'),info=h('span');
 const prev=button('Anterior',()=>{page--;listing();}),next=button('Próxima',()=>{page++;listing();});nav.append(prev,info,next);
 filters.append(find,refresh);queue.append(heading,filters,results,nav);c.append(queue);
 filter.onchange=()=>{page=1;listing();};
 filters.onsubmit=e=>{e.preventDefault();term=search.value.trim();page=1;listing();};

 function history(row){
   const {f,msg}=modal('Histórico · '+(row.tipo==='matricula'?'Matrícula':'Fatura')+' #'+row.external_id,root);
   f.onsubmit=event=>event.preventDefault();
   const logs=h('div',undefined,'erp-educbank-history'),nav=h('div',undefined,'ederp-tools erp-educbank-pagination'),info=h('span');
   let historyPage=1;
   const prev=button('Anterior',()=>{historyPage--;load();}),next=button('Próxima',()=>{historyPage++;load();});
   nav.append(prev,info,next);f.append(logs,nav);
   async function load(){
     prev.disabled=next.disabled=true;msg.textContent='Carregando histórico...';
     try{
       const data=await api('fila/'+row.idintegracao+'/historico?page='+historyPage);
       logs.replaceChildren();msg.textContent='';
       for(const event of data.items){
         const item=h('article',undefined,'erp-educbank-job'),details=event.dados||{};
         item.append(h('strong',events[event.acao]||event.acao),h('small',localTime(event.ocorrido_em)+' · '+event.autor));
         const summary=[details.tentativa?'Tentativa '+details.tentativa:'',statuses[details.status],remoteStates[details.status_remoto]||details.status_remoto].filter(Boolean);
         if(summary.length)item.append(h('p',summary.join(' · ')));
         if(details.detalhe)item.append(h('p',details.detalhe,'erp-feedback'));
         logs.append(item);
       }
       if(!data.items.length)logs.append(h('p','Nenhum evento registrado para este envio.'));
       info.textContent='Página '+historyPage+' · '+data.total+' eventos';prev.disabled=historyPage===1;next.disabled=historyPage*20>=data.total;
     }catch(e){msg.textContent=e.message;}
   }
   load();
 }

 function jobCard(row){
   const card=h('article',undefined,'erp-educbank-job'),heading=h('div',undefined,'erp-educbank-job-heading'),badges=h('div',undefined,'erp-educbank-job-badges');
   const paused=Number(row.pausado)===1,high=Number(row.prioridade)===1;
   const cancelling=row.situacao_lancamento==='cancelado'&&row.status_remoto!=='Canceled'&&row.status!=='ignorado';
   const label=row.status_remoto==='Canceled'?'Fatura cancelada':statuses[row.status]||row.status;
   badges.append(h('span',label,'erp-badge erp-educbank-status-'+row.status));
   if(paused)badges.append(h('span','Pausado','erp-badge'));
   if(high)badges.append(h('span','Prioridade alta','erp-badge'));
   if(cancelling)badges.append(h('span','Cancelamento solicitado','erp-badge'));
   heading.append(h('strong',(row.tipo==='matricula'?'Matrícula':'Fatura')+' #'+row.external_id),badges);
   const fields=[['Aluno',studentName(row)],['Tentativas',row.tentativas]];
   if(row.status_remoto)fields.push(['Situação no Educbank',remoteStates[row.status_remoto]||row.status_remoto]);
   if(row.idremoto)fields.push(['ID Educbank',row.idremoto]);
   if(row.proxima_tentativa)fields.push(['Próxima tentativa',localTime(row.proxima_tentativa)]);
   card.append(heading,detailsPanel(fields));
   if(row.erro)card.append(h('p',row.erro,'erp-feedback error'));
   if(row.situacao_lancamento!=='cancelado'&&row.status_remoto!=='Canceled'&&row.url_fatura&&/^https:\/\//.test(row.url_fatura)){
     const a=h('a','Abrir fatura');a.href=row.url_fatura;a.target='_blank';a.rel='noopener noreferrer';card.append(a);
   }
   const actions=h('div',undefined,'ederp-tools');
   const update=(label,command,message)=>{
     const b=button(label,()=>action(b,async()=>{await api('fila/'+row.idintegracao+'/controle',{acao:command});notice.textContent=message;await listing();}));
     b.className='erp-secondary';return b;
   };
   actions.append(button('Ver histórico',()=>history(row)),
     update(paused?'Retomar envio':'Pausar envio',paused?'retomar':'pausar',paused?'Envio retomado.':'Envio pausado.'),
     update(high?'Voltar à prioridade normal':'Priorizar envio',high?'prioridade_normal':'priorizar',high?'Prioridade normal restaurada.':'Prioridade alta aplicada.'));
   if(['erro','revisao','ignorado'].includes(row.status)){
     const retry=button('Reprocessar',()=>action(retry,async()=>{
       const response=await api('fila/'+row.idintegracao+'/reprocessar',{});
       notice.textContent=response.ignorado?'Registro ignorado.':response.pausado?'Registro reenfileirado e pausado.':'Registro reenfileirado.';
       await listing();
     }));
     actions.append(retry);
   }
   card.append(actions);return card;
 }

 async function listing(){
   const turn=++serial;prev.disabled=next.disabled=refresh.disabled=true;
   try{
     const data=await api('fila?'+new URLSearchParams({page,status:filter.value,search:term}));
     if(turn!==serial)return;
     queuePaused=Boolean(data.pausada);pauseQueue.textContent=queuePaused?'Retomar fila':'Pausar fila';
     queueStatus.textContent=queuePaused?'Fila pausada':'Fila disponível';
     results.replaceChildren(...data.items.map(jobCard));
     if(!data.items.length)results.append(h('p','Nenhum envio nesta consulta.'));
     info.textContent='Página '+page+' · '+data.total+' envios';prev.disabled=page===1;next.disabled=page*20>=data.total;
   }catch(e){if(turn===serial)results.replaceChildren(h('p',e.message,'erp-feedback error'));}
   finally{if(turn===serial)refresh.disabled=false;}
 }
 await listing();
}
window.EDERPEducbank={settings};
})();
