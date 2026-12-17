const {JSDOM,VirtualConsole}=require('jsdom'),fs=require('node:fs'),assert=require('node:assert/strict'),path=require('node:path');
const tick=()=>new Promise(r=>setTimeout(r,35));
const button=(root,text)=>[...root.querySelectorAll('button')].find(b=>b.textContent===text);
const fixture={idcontrato:'1',idmatricula:'10',idaluno:'20',numero:'1234-2027',aluno:'ALUNO TESTE',ra:'1234',responsavel:'MARIA TESTE',periodo:'2027',turma:'6º ANO',versao:'4',status:'ativo',parcelas_geradas:'0',quantidade_parcelas:'12',primeiro_vencimento:'2027-01-31',data_contrato:'2026-11-06',valor_original_total:'12000.00',desconto_incondicional_total:'0.00',valor_liquido_total:'12000.00',versao_termo:'1',termo_snapshot:'CONTRATO DO ALUNO\n<img src=x onerror="window.compromised=true">\nTexto preservado.',total_parcelas:0,lancamentos_ativos:0};
const model={idmodelo:'3',nome:'Modelo anual',texto:'Aluno: [aluno_nome] / [contrato_valor_liquido]',versao_texto:'2',versao:'5',ativo:'1',padrao:'1'};
async function setup(options={}){
 const calls=[],errors=[],vc=new VirtualConsole();vc.on('jsdomError',e=>errors.push(e));const dom=new JSDOM('<main class="ederp"><section data-erp-contracts></section></main>',{url:'https://school.test/portal?erp_tela=contratos',runScripts:'dangerously',virtualConsole:vc}),w=dom.window,d=w.document;
 w.HTMLDialogElement.prototype.showModal=function(){this.open=true;};w.HTMLDialogElement.prototype.close=function(){this.open=false;this.dispatchEvent(new w.Event('close'));};w.EDERP={root:'https://school.test/api/',nonce:'contracts-nonce',period:7,currentPeriod:7,today:'2026-12-17',front:true,portal:'https://school.test/portal',admin:'https://school.test/wp-admin/admin.php',caps:options.caps||{admin:true}};
 let fail=false,current={...fixture,...options.contract},models=[{...model}],externalTokens=[];
 w.fetch=async(raw,request={})=>{const u=new URL(raw),route=u.pathname.slice(5),body=request.body&&JSON.parse(request.body);calls.push({route,query:u.searchParams,body,headers:request.headers});
   if(body&&fail){fail=false;return {ok:false,json:async()=>({message:'Falha temporária. Tente novamente.'})};}
   let result;
   if(route==='modelos-contrato/previa')result={texto:'PRÉVIA: ALUNO TESTE\n<img src=x onerror="window.compromised=true">'};
   else if(route==='modelos-contrato'&&!body)result={items:models,shortcodes_externos:externalTokens,shortcodes:{aluno_nome:'Nome do aluno',contrato_valor_liquido:'Total líquido',contrato_valor_total:'Total contratado',contrato_valor_parcela:'Valor das parcelas',contrato_parcelamento:'Parcelamento contratado',contrato_dia_vencimento:'Somente o dia de vencimento',contrato_valor_original:'Total original',contrato_valor_parcela_original:'Parcela original',contrato_parcelamento_original:'Parcelamento original'}};
   else if(route==='modelos-contrato/shortcodes-externos'&&body){externalTokens=body.expressoes;result={shortcodes_externos:externalTokens};}
   else if(route==='contratos'&&!body)result={items:Number(u.searchParams.get('page')||1)===1?[current]:[],total:options.total||1,page:Number(u.searchParams.get('page')||1)};
   else if(route==='contratos/1'&&!body)result=current;
   else if(route==='contratos/1'&&body){current={...current,...body,versao:'5'};result=current;}
   else if(route==='contratos/1/replanejamento/previa')result={previa:'snapshot',parcelas:[{numero:1,vencimento:body.primeiro_vencimento,valor:'1150.00',em_dia:'1047.00'}],descontos:'100.00',valor_anterior:'12000.00',valor_novo:'12000.00'};
   else if(route==='contratos/1/replanejamento')result=body?{idcontrato:'2',aguarda_assinatura:true}:
     {assinado:true,quantidade_parcelas:12,primeiro_vencimento:'2027-01-31',planos:[]};
   else if(route==='contratos/2')result={...fixture,idcontrato:'2',numero:'1234-2027-2',status:'replanejamento',quantidade_parcelas:11};
   else if(route==='contratos/2/assinatura')result={configurado:true,items:[]};
   else if(route==='contratos/1/competencia')result=body?{competencias_alteradas:1}:{versao:'4',competencia_inicial:'2026-01',parcelas_geradas:true,parcelas:[{numero:2,competencia:'2026-02',vencimento:'2027-02-10'}]};
   else if(route==='contratos/1/regerar')result=body?{plano_alterado:true,parcelas_alteradas:1,parcelas_preservadas:0,competencias_alteradas:1}:
     {versao:'4',competencia_inicial:'2026-01',desconto_manual:'0.00',planos:[{idplano:8,nome:'Plano 2027',valor_anuidade:'12000.00',versao:1}]};
   else if(route==='modelos-contrato'&&body){models.push({...body,idmodelo:'4',versao:'1'});result=models.at(-1);}
   else if(route==='modelos-contrato/3'&&body){models=[{...models[0],...body,versao:'6'}];result=models[0];}
   else result={excluido:true};return {ok:true,json:async()=>result};
 };
 for(const script of ['action-menu.js','contracts.js'])w.eval(fs.readFileSync(path.join(__dirname,'../assets',script),'utf8'));await tick();return {dom,w,d,calls,errors,failNext:()=>{fail=true;}};
}
async function test(){
 const plan=await setup({contract:{assinado_em:'2026-12-16 10:00:00',parcelas_geradas:1}});
 button(plan.d,'Replanejar parcelas').click();await tick();
 let planner=plan.d.querySelector('dialog'),planForm=planner.querySelector('form');
 planForm.elements.quantidade_parcelas.value='11';planForm.elements.primeiro_vencimento.value='2027-02-10';planForm.elements.motivo.value='Calendário de fevereiro';
 assert(button(planner,'Preparar para assinatura').disabled);
 button(planner,'Ver prévia').click();await tick();assert.match(planner.textContent,/10\/02\/2027/);
 planForm.elements.primeiro_vencimento.dispatchEvent(new plan.w.Event('input'));assert(button(planner,'Preparar para assinatura').disabled);
 button(planner,'Ver prévia').click();await tick();planForm.requestSubmit();await tick();
 const submit=plan.calls.find(call=>call.route==='contratos/1/replanejamento'&&call.body);
 assert.deepEqual(submit.body,{quantidade_parcelas:'11',primeiro_vencimento:'2027-02-10',previa:'snapshot',motivo:'Calendário de fevereiro',confirmado:true});
 assert(button(plan.d.querySelector('dialog'),'Enviar PDF para assinatura'));assert.deepEqual(plan.errors,[]);
 plan.dom.window.close();console.log('PASS: replanejamento exige prévia vigente e abre a nova proposta para assinatura');
 const tuitionClause='A CONTRATANTE pagará a anuidade escolar de [contrato_valor_original], dividida em [contrato_parcelamento_original].';
 const competence=await setup({contract:{parcelas_geradas:'1'}});
 button(competence.d,'Ajustar competência').click();await tick();let competenceForm=competence.d.querySelector('dialog form');
 const part=competenceForm.elements.parcela;part.value='2';part.dispatchEvent(new competence.w.Event('change'));
 assert.equal(competenceForm.elements.competencia.value,'2026-02');competenceForm.elements.competencia.value='2027-02';
 competenceForm.elements.motivo.value='Correção de competência';competenceForm.requestSubmit();await tick();
 assert.deepEqual(competence.calls.find(c=>c.body).body,{versao:'4',competencia:'2027-02',parcela:'2',motivo:'Correção de competência'});
 button(competence.d,'Regerar ou trocar plano').click();await tick();competenceForm=competence.d.querySelector('dialog form');
 assert.equal(competenceForm.elements.competencia_inicial.value,'');competenceForm.elements.competencia_inicial.value='2027-01';
 competenceForm.elements.idplano.value='8';competenceForm.elements.motivo.value='Atualização';competenceForm.querySelector('[type=checkbox]').checked=true;
 competenceForm.requestSubmit();await tick();const repricing=competence.calls.find(c=>c.route.endsWith('/regerar')&&c.body);
 assert.equal(repricing.body.competencia_inicial,'2027-01');assert.equal(repricing.body.idplano,8);
 assert.match(competence.d.body.textContent,/competência\(s\) atualizada/);competence.dom.window.close();
 let x=await setup({total:25});assert.match(x.d.body.textContent,/1234-2027/);assert.equal(x.calls[0].query.get('codperiodo'),'7');assert.equal(x.calls[0].headers['X-WP-Nonce'],'contracts-nonce');button(x.d,'Próxima').click();await tick();assert.equal(x.calls.at(-1).query.get('page'),'2');assert.match(x.d.body.textContent,/Nenhum contrato encontrado/);button(x.d,'Anterior').click();await tick();x.d.querySelector('[name=search]').value='ALUNO';x.d.querySelector('[name=status]').value='pendente';x.d.querySelector('.erp-contract-filters').requestSubmit();await tick();assert.equal(x.calls.at(-1).query.get('search'),'ALUNO');assert.equal(x.calls.at(-1).query.get('status'),'pendente');x.dom.window.close();console.log('PASS: busca, período, situação, paginação e autenticação');
 x=await setup();button(x.d,'Ver contrato').click();await tick();let dialog=x.d.querySelector('dialog');assert.equal(dialog.querySelector('pre').textContent,fixture.termo_snapshot);assert.equal(dialog.querySelector('img'),null);assert.equal(x.w.compromised,undefined);button(dialog,'Fechar').click();assert.equal(x.d.querySelector('dialog'),null);x.dom.window.close();console.log('PASS: visualização preserva texto e impede execução de HTML');
 x=await setup();button(x.d,'Editar').click();await tick();dialog=x.d.querySelector('dialog');let form=dialog.querySelector('form');form.querySelector('[name=valor_original_total]').value='15.000,00';form.querySelector('[name=desconto_incondicional_total]').value='3.000,00';form.querySelector('[name=motivo]').value='Revisão comercial';const select=form.querySelector('[name=idmodelo]');select.value='3';select.dispatchEvent(new x.w.Event('change'));assert(form.querySelector('[name=termo]').parentElement.hidden);x.failNext();form.requestSubmit();form.requestSubmit();await tick();let posts=x.calls.filter(c=>c.body);assert.equal(posts.length,1);assert.match(dialog.textContent,/Falha temporária/);assert.equal(posts[0].body.valor_original_total,'15000.00');assert.equal(posts[0].body.desconto_incondicional_total,'3000.00');assert.equal(posts[0].body.modelo_versao,'5');assert.equal(posts[0].body.termo,undefined);form.requestSubmit();await tick();posts=x.calls.filter(c=>c.body);assert.equal(posts.length,2);assert.equal(posts[0].headers['Idempotency-Key'],posts[1].headers['Idempotency-Key']);assert.equal(x.d.querySelector('dialog'),null);x.dom.window.close();console.log('PASS: edição pendente normaliza valores, usa versão do modelo, bloqueia envio duplicado e permite repetição idempotente');
 x=await setup({contract:{parcelas_geradas:'1',total_parcelas:12,lancamentos_ativos:12}});button(x.d,'Editar').click();await tick();assert.equal(x.d.querySelector('dialog [name=quantidade_parcelas]'),null);button(x.d.querySelector('dialog'),'Fechar').click();button(x.d,'Excluir').click();await tick();dialog=x.d.querySelector('dialog');assert.equal(dialog.querySelector('form'),null);assert.match(dialog.textContent,/Há 12 lançamentos vinculados/);assert.match(dialog.querySelector('a').href,/erp_tela=financeiro/);assert.equal(x.calls.filter(c=>c.body).length,0);x.dom.window.close();console.log('PASS: parcelas emitidas não podem ser reconfiguradas; exclusão orienta para os lançamentos vinculados');
 x=await setup();button(x.d,'Excluir').click();await tick();dialog=x.d.querySelector('dialog');form=dialog.querySelector('form');form.requestSubmit();await tick();assert.equal(x.calls.filter(c=>c.body).length,0);form.querySelector('[name=motivo]').value='Contrato duplicado';form.querySelector('[name=confirmado]').checked=true;form.requestSubmit();await tick();const removal=x.calls.find(c=>c.body);assert.equal(removal.route,'contratos/1/excluir');assert.deepEqual(removal.body,{versao:'4',motivo:'Contrato duplicado',confirmado:true});x.dom.window.close();console.log('PASS: exclusão exige motivo e confirmação do contrato correto');
 x=await setup();button(x.d,'Modelos de contrato').click();await tick();button(x.d,'Novo modelo').click();dialog=x.d.querySelector('dialog');form=dialog.querySelector('form');const text=form.querySelector('[name=texto]');text.value='Aluno: ';text.setSelectionRange(7,7);button(form,'[aluno_nome]').click();assert.equal(text.value,'Aluno: [aluno_nome]');form.querySelector('[name=nome]').value='Modelo personalizado';button(form,'Prévia com dados de um contrato').click();await tick();button(dialog,'Gerar prévia').click();await tick();assert.match(dialog.querySelector('pre').textContent,/PRÉVIA: ALUNO TESTE/);assert.equal(dialog.querySelector('img'),null);assert.equal(x.calls.filter(c=>c.body).length,1);form.requestSubmit();await tick();const save=x.calls.find(c=>c.route==='modelos-contrato'&&c.body);assert.equal(save.body.texto,'Aluno: [aluno_nome]');assert.equal(save.body.ativo,'1');assert.equal(save.body.padrao,'0');assert.equal(x.d.querySelector('dialog'),null);assert.match(x.d.body.textContent,/Modelo salvo/);x.dom.window.close();console.log('PASS: cadastro insere shortcodes na posição do cursor, gera prévia segura e salva o modelo');
 x=await setup();button(x.d,'Modelos de contrato').click();await tick();button(x.d,'Editar modelo').click();dialog=x.d.querySelector('dialog');form=dialog.querySelector('form');form.querySelector('[name=versao_texto]').value='3';form.querySelector('[name=motivo]').value='Nova redação';form.requestSubmit();await tick();const saved=x.calls.find(c=>c.route==='modelos-contrato/3'&&c.body);assert.equal(saved.body.versao,'5');assert.equal(saved.body.versao_texto,'3');button(x.d,'Excluir modelo').click();dialog=x.d.querySelector('dialog');assert.match(dialog.textContent,/modelo padrão/);form=dialog.querySelector('form');form.querySelector('[name=motivo]').value='Descontinuado';form.requestSubmit();await tick();assert(x.calls.some(c=>c.route==='modelos-contrato/3/excluir'));assert.equal(x.errors.length,0);x.dom.window.close();console.log('PASS: revisão e exclusão de modelo usam versão e motivo com orientação sobre o padrão');
 x=await setup();button(x.d,'Modelos de contrato').click();await tick();button(x.d,'Novo modelo').click();dialog=x.d.querySelector('dialog');form=dialog.querySelector('form');const paymentText=form.querySelector('[name=texto]');assert(paymentText.value.includes(tuitionClause));assert(paymentText.value.includes('[contrato_dia_vencimento]'));assert(paymentText.value.includes('[contrato_primeiro_vencimento]'));assert(button(form,'Inserir cláusula de anuidade').hidden);for(const name of ['contrato_valor_total','contrato_valor_parcela','contrato_parcelamento','contrato_dia_vencimento','contrato_valor_original','contrato_valor_parcela_original','contrato_parcelamento_original']){paymentText.value='Antes  depois';paymentText.setSelectionRange(6,6);button(form,'['+name+']').click();assert.equal(paymentText.value,'Antes ['+name+'] depois');}assert.match(dialog.textContent,/antes de qualquer bolsa ou desconto/);x.dom.window.close();console.log('PASS: modelo inicial e inserção dos campos de total, valor da parcela, parcelamento e dia de vencimento');
 x=await setup();button(x.d,'Modelos de contrato').click();await tick();button(x.d,'Editar modelo').click();
 dialog=x.d.querySelector('dialog');form=dialog.querySelector('form');
 const modelText=form.querySelector('[name=texto]'),insertClause=button(form,'Inserir cláusula de anuidade');
 assert(!insertClause.hidden);assert.equal(modelText.value,model.texto);
 modelText.value='Início. Cláusula antiga. Fim.';
 const start=modelText.value.indexOf('Cláusula antiga.');
 modelText.setSelectionRange(start,start+'Cláusula antiga.'.length);insertClause.click();
 assert.equal(modelText.value,'Início. '+tuitionClause+' Fim.');assert(insertClause.hidden);
 assert.equal(x.calls.filter(call=>call.body).length,0);
 modelText.value=model.texto;modelText.dispatchEvent(new x.w.Event('input',{bubbles:true}));
 assert(!insertClause.hidden);x.dom.window.close();console.log('PASS: substitui só o texto selecionado e oferece a cláusula uma única vez');
 x=await setup();button(x.d,'Modelos de contrato').click();await tick();button(x.d,'Shortcodes externos').click();
 dialog=x.d.querySelector('dialog');form=dialog.querySelector('form');
 const external='[unidade_escolar campus="centro"]';
 form.querySelector('[name=expressoes]').value='  '+external+'  \n';form.requestSubmit();await tick();
 const configCall=x.calls.find(c=>c.route==='modelos-contrato/shortcodes-externos');
 assert.deepEqual(configCall.body,{expressoes:[external],anteriores:[]});
 button(x.d,'Novo modelo').click();form=x.d.querySelector('dialog form');
 const template=form.querySelector('[name=texto]');template.value='Unidade ';template.setSelectionRange(8,8);
 button(form,external).click();assert.equal(template.value,'Unidade '+external);x.dom.window.close();
 x=await setup({caps:{contracts:true}});button(x.d,'Modelos de contrato').click();await tick();
 assert.equal(button(x.d,'Shortcodes externos'),undefined);x.dom.window.close();
 console.log('PASS: administrador seleciona o shortcode externo e o editor insere a expressão no cursor');
}
module.exports={fixture,model,setup};if(require.main===module)test().catch(e=>{console.error(e);process.exit(1);});
