const {JSDOM}=require('jsdom');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const {setup}=require('./contracts-ui.cjs');

async function waitFor(find){
  for(let count=0;count<75;count++){
    const value=find();
    if(value)return value;
    await new Promise(done=>setTimeout(done,10));
  }
  throw Error('A interface não terminou de carregar.');
}
const button=(scope,label)=>[...scope.querySelectorAll('button')].find(node=>node.textContent===label);

async function addendumFlow(){
  const x=await setup(),fallback=x.w.fetch,posts=[];
  const addendum={idaditivo:'77',contrato_numero_snapshot:'1234-2027',versao:'3',termo_snapshot:'Valor líquido: R$ 1.000,00',formato_texto:'texto'};
  const model={idmodelo_aditivo:'9',versao:'2',nome:'Bolsas',texto:'Modelo: [aditivo_valor_liquido_sem_pontualidade]',ativo:'1'};
  x.w.fetch=async(raw,request)=>{
    const path=new URL(raw).pathname.slice(5),data=request?.body&&JSON.parse(request.body);
    if(data)posts.push({path,data});
    const results={
      'modelos-aditivo':{items:[model],texto_padrao:'Texto padrão',shortcodes:{aditivo_valor_liquido_sem_pontualidade:'Líquido'}},
      'contratos/1/assinatura':{items:[],configurado:true},
      'contratos/1/aditivos':data?addendum:{items:[],ativo:true},
      'contratos/1/aditivos/77':addendum,
      'contratos/1/aditivos/77/assinatura':{items:[],configurado:true},
      'contratos/1/aditivos/77/assinatura/enviar':{items:[{idenvio:'12',revisao:'1',situacao:'sent',referencia:'aditivo'}],configurado:true},
    };
    return results[path]?{ok:true,json:async()=>results[path]}:fallback(raw,request);
  };
  button(x.d,'Modelos de aditivo').click();
  await waitFor(()=>button(x.d,'Novo modelo de aditivo'));
  button(x.d,'Contratos dos alunos').click();
  (await waitFor(()=>button(x.d,'Ver contrato'))).click();
  (await waitFor(()=>button(x.d,'Termos aditivos'))).click();
  (await waitFor(()=>button(x.d,'Criar termo aditivo'))).click();
  const form=await waitFor(()=>x.d.querySelector('dialog[open] form'));
  form.elements.idmodelo_aditivo.value='9';
  form.elements.idmodelo_aditivo.dispatchEvent(new x.w.Event('change'));
  assert.equal(form.elements.texto.value,model.texto);
  form.requestSubmit();
  await waitFor(()=>x.d.querySelector('dialog[open] pre')?.textContent.includes('R$ 1.000,00'));
  const dialog=x.d.querySelector('dialog[open]');
  (await waitFor(()=>button(dialog,'Enviar PDF para assinatura'))).click();
  await waitFor(()=>button(dialog,'Consultar situação'));
  assert.deepEqual(posts.map(request=>request.path),['contratos/1/aditivos','contratos/1/aditivos/77/assinatura/enviar']);
  assert.equal(posts[0].data.modelo_versao,'2');
  assert.equal(posts[1].data.versao,'3');
  x.w.close();
}

async function meetingFlow(){
  const dom=new JSDOM('<main class="ederp" data-erp-screen="atendimentos"></main>',{
    url:'https://school.test/portal?erp_tela=atendimentos&aluno=20',runScripts:'outside-only',
  });
  const w=dom.window,d=w.document,posts=[];let saved=false,removed=false,configuration=null,html='';
  const row={idatendimento:1,versao:'2',realizado_por_nome:'COORDENADORA TESTE',titulo:'0020-ALUNO TESTE-100227-2027-6º ANO',data_atendimento:'2027-02-10',
    ra_snapshot:'0020',nome_snapshot:'ALUNO TESTE',periodo_snapshot:'2027',turma_snapshot:'6º ANO',texto:'<p>Pauta registrada</p>'};
  w.EDERP={root:'https://school.test/api/',front:true,portal:'https://school.test/portal',caps:{meetings:true,deleteMeetings:true}};
  w.confirm=()=>true;
  let filename;
  w.URL.createObjectURL=()=> 'blob:https://school.test/meeting';
  w.URL.revokeObjectURL=()=>{};
  w.HTMLAnchorElement.prototype.click=function(){filename=this.download;};
  w.tinymce={get:()=>({getContent:()=>html})};
  w.wp={editor:{initialize(id,settings){
    assert.ok(d.getElementById(id));
    configuration=settings;
    settings.tinymce.setup({on(name,fn){if(name==='init')fn();},getContentAreaContainer:()=>null});
  },remove(){removed=true;}}};
  w.fetch=async(raw,request)=>{
    const data=request?.body&&JSON.parse(request.body);
    const path=new URL(raw).pathname;
    if(data){posts.push({path,data});saved=!path.endsWith('/excluir');}
    const result=path.endsWith('/profissionais')?{atual:20,items:[{id:23,nome:'COORDENADORA TESTE'}]}
      :path.endsWith('/pdf')?{mime:'application/pdf',nome:'atendimento.pdf',conteudo:w.btoa('%PDF-1.7')}
      :data?{idatendimento:1,excluido:!saved}:path.endsWith('/20/1')?row:{aluno:{nome:'ALUNO TESTE',ra:'0020'},items:saved?[row]:[],hoje:'2027-02-10',page:1};
    return {ok:true,json:async()=>result};
  };
  for(const file of ['modals.js','contract-document.js','workflow.js'])w.eval(fs.readFileSync(__dirname+'/../assets/'+file,'utf8'));
  (await waitFor(()=>button(d,'Novo atendimento'))).click();
  const form=await waitFor(()=>d.querySelector('.erp-meeting-form'));
  assert.deepEqual([...form.querySelectorAll('input')].map(node=>node.name),['data_atendimento']);
  assert.equal(form.elements.data_atendimento.value,'2027-02-10');
  assert.match(configuration.tinymce.toolbar1,/formatselect.*forecolor/);
  assert.match(configuration.tinymce.toolbar2,/aligncenter.*bullist.*link/);
  assert.equal(form.elements.realizado_por_wp_user_id.value,'');
  form.elements.realizado_por_wp_user_id.value='23';
  html='<p><strong>Pauta registrada</strong></p>';
  form.requestSubmit();
  const open=await waitFor(()=>button(d,row.titulo));
  assert.equal(removed,true);
  assert.equal(d.querySelector('.erp-meeting-body'),null);
  assert.deepEqual(posts[0].data,{data_atendimento:'2027-02-10',texto:html,realizado_por_wp_user_id:'23'});
  open.click();
  await waitFor(()=>d.querySelector('.erp-meeting-body'));
  assert.equal(d.querySelector('.erp-meeting-page h2').textContent,row.titulo);
  assert.equal(d.querySelector('.erp-meeting-body').textContent,'Pauta registrada');
  assert.match(d.querySelector('.erp-meeting-page').textContent,/Atendimento realizado por: COORDENADORA TESTE/);
  button(d,'Baixar PDF').click();
  await waitFor(()=>filename==='atendimento.pdf');
  button(d,'Excluir atendimento').click();
  await waitFor(()=>d.body.textContent.includes('Atendimento excluído.'));
  assert.equal(posts.at(-1).path,'/api/atendimentos/alunos/20/1/excluir');
  assert.deepEqual(posts.at(-1).data,{versao:'2'});
  assert.equal(button(d,row.titulo),undefined);
  w.close();
}

(async()=>{
  await addendumFlow();
  await meetingFlow();
  console.log('ADDENDA_MEETINGS_UI_OK');
})().catch(error=>{console.error(error);process.exitCode=1;});
