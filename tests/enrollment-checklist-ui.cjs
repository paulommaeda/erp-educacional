const {JSDOM}=require('jsdom');
const fs=require('node:fs');
const assert=require('node:assert/strict');

async function until(condition){
  for(let attempt=0;attempt<50;attempt++){
    if(condition())return;
    await new Promise(resolve=>setTimeout(resolve,10));
  }
  throw Error('A tela não terminou de carregar');
}

(async()=>{
  const dom=new JSDOM('<main class="ederp" data-erp-screen="matriculas"></main>',{
    url:'https://school.test/portal?erp_tela=matriculas&aba=checklist',runScripts:'outside-only',
  });
  const w=dom.window,d=w.document,requests=[];
  w.EDERP={root:'https://school.test/api/',nonce:'fixture',period:'7',front:true,portal:'https://school.test/portal',caps:{academic:true}};
  w.fetch=async raw=>{
    const url=new URL(raw);
    let data;
    if(url.pathname.endsWith('/configuracoes'))data={codperiodo:7,periodos:[{codperiodo:7,codigo:'2027',descricao:'2027'}]};
    else if(url.pathname.endsWith('/matriculas/filtros'))data={turmas:[{idturma:8,codperiodo:7,nome:'Turma A'},{idturma:9,codperiodo:6,nome:'Outra' }]};
    else if(url.pathname.endsWith('/matriculas/checklist')){
      requests.push(Object.fromEntries(url.searchParams));
      data={total:22,page:Number(url.searchParams.get('page')),per_page:20,microsoft365:requests.length>1,items:[
        {ra:'000000',aluno:'JOSÉ DA SILVA',turma:'Turma A',situacao:'cursando',matriculado:true,documentos:true,
          envio_usuario:true,senha_alterada:false,contrato_assinado:true,email_institucional:{situacao:'ativa',rotulo:'Criada'},
          envio_por_papel:{aluno:true,academico:true,financeiro:true},senha_por_papel:{aluno:true,academico:true,financeiro:false}},
      ]};
    }else throw Error('Unexpected '+url.pathname);
    return {ok:true,json:async()=>data};
  };
  w.eval(fs.readFileSync(__dirname+'/../assets/workflow.js','utf8'));
  await until(()=>d.querySelector('tbody td'));
  assert.deepEqual([...d.querySelectorAll('th')].map(th=>th.textContent),
    ['RA','Aluno','Turma','Matriculado','Envio de documentos','Envio de usuário','Senha alterada','Contrato assinado']);
  assert.equal(d.querySelector('td').textContent,'000000');
  assert.equal(d.querySelector('[data-label="Matriculado"] .is-done').textContent,'✓');
  const password=d.querySelector('[data-label="Senha alterada"] span');
  assert.equal(password.classList.contains('is-done'),false);
  assert.equal(password.textContent,'—');
  assert.match(password.getAttribute('aria-label'),/Responsável financeiro: pendente/);
  assert.deepEqual([...d.querySelectorAll('[name="idturma"] option')].map(option=>option.value),['','8']);
  d.querySelector('[name="idturma"]').value='8';
  d.querySelector('[name="search"]').value='José';
  d.querySelector('form').dispatchEvent(new w.Event('submit',{cancelable:true,bubbles:true}));
  await until(()=>d.querySelector('tbody td'));
  assert.deepEqual(requests[1],{codperiodo:'7',idturma:'8',search:'José',page:'1'});
  assert.equal(d.querySelector('[data-label="E-mail institucional"] .is-done').textContent,'✓');
  [...d.querySelectorAll('button')].find(button=>button.textContent==='Próxima').click();
  await until(()=>d.querySelector('tbody td'));
  assert.deepEqual(requests[2],{...requests[1],page:'2'});
  dom.window.close();
  console.log('ENROLLMENT_CHECKLIST_UI_OK');
})().catch(error=>{console.error(error);process.exitCode=1;});
