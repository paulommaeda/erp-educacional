const {JSDOM}=require('jsdom');
const fs=require('node:fs');
const assert=require('node:assert/strict');

async function until(condition){
  for(let attempt=0;attempt<60;attempt++){
    if(condition())return;
    await new Promise(resolve=>setTimeout(resolve,10));
  }
  throw Error('A tela não recebeu o resultado esperado');
}

(async()=>{
  const dom=new JSDOM('<main class="ederp" data-erp-screen="configuracoes"></main>',{url:'https://school.test/portal',runScripts:'outside-only'});
  const w=dom.window,d=w.document,calls=[],consultations=[];
  let active=false,queueStatus='conferir';
  const config=()=>({ativo:active,credencial_pronta:true,tenant:'fixture-tenant',client:'fixture-client',dominio:'aluno.example.test',sku:'STANDARDWOFFPACK_STUDENT',versao:active?1:0});
  w.EDERP={root:'https://school.test/api/',front:true,portal:'/portal',caps:{admin:true}};
  w.EDERPModal={defer(){},success(){}};
  w.fetch=async(raw,options)=>{
    const u=new URL(raw);let value;
    if(u.pathname.endsWith('/api/configuracoes'))value={periodos:[],manual_aluno:null};
    else if(u.pathname.endsWith('/microsoft365/configuracao')){
      if(options.method==='POST'){
        active=JSON.parse(options.body).ativo;
        value=config();
      }else{
        consultations.push(u.searchParams.get('consulta'));
        value={configuracao:{...config(),ativo:false,versao:0},periodos:[{codperiodo:8,codigo:'2027',descricao:'2027'},{codperiodo:9,codigo:'2028',descricao:'2028'}],periodo_atual:8,
          items:[{idconta:9,idaluno:42,nome:'ALUNO EM CONFERÊNCIA',upn:null,situacao:queueStatus,acao:'criar'}],total:1};
      }
    }
    else if(u.pathname.endsWith('/microsoft365/testar'))value={disponiveis:624};
    else if(u.pathname.endsWith('/microsoft365/9/reprocessar')){queueStatus='pendente';value={reenfileirada:true};}
    else if(u.pathname.endsWith('/microsoft365/alunos-existentes')){
      if(options.method==='GET'){
        assert.equal(u.searchParams.get('codperiodo'),'8');
        value={disponiveis:51,na_fila:0,com_email:1};
      }else{
        calls.push(JSON.parse(options.body));
        value=calls.length===1?{enfileirados:50,disponiveis:1,na_fila:50,com_email:0}:{enfileirados:1,disponiveis:0,na_fila:51,com_email:0};
      }
    }else throw Error('Unexpected '+u.pathname);
    return {ok:true,json:async()=>value};
  };
  for(const script of ['app.js','workflow.js'])w.eval(fs.readFileSync(__dirname+'/../assets/'+script,'utf8'));
  const button=label=>[...d.querySelectorAll('button')].find(el=>el.textContent===label);
  await until(()=>button('Microsoft 365')&&!button('Microsoft 365').disabled);
  button('Microsoft 365').click();
  await until(()=>button('Consultar alunos'));
  const studentLink=d.querySelector('a.erp-record-link');
  assert.equal(studentLink.textContent,'ALUNO EM CONFERÊNCIA');
  assert.equal(studentLink.getAttribute('href'),'https://school.test/portal?erp_tela=alunos&aluno=42');
  button('Reprocessar').click();
  await until(()=>!button('Reprocessar'));
  assert.match(d.body.textContent,/recolocado na fila/);
  assert.ok(d.body.textContent.includes('Alunos já matriculados'));
  assert.match(d.body.textContent,/Automação desativada/);
  assert.equal(button('Enfileirar alunos').disabled,true);
  button('Consultar alunos').click();
  await until(()=>!button('Enfileirar alunos').disabled);
  const period=button('Consultar alunos').parentElement.querySelector('[name="codperiodo"]');
  period.value='9';period.dispatchEvent(new w.Event('change'));
  assert.equal(button('Enfileirar alunos').disabled,true);
  period.value='8';period.dispatchEvent(new w.Event('change'));
  button('Consultar alunos').click();
  await until(()=>!button('Enfileirar alunos').disabled);
  button('Enfileirar alunos').click();
  await until(()=>d.body.textContent.includes('51 aluno(s) incluído(s) na fila.'));
  await until(()=>button('Enfileirar alunos').disabled);
  assert.deepEqual(calls,[{codperiodo:'8'},{codperiodo:'8'}]);
  assert.equal(active,false);
  const enable=d.querySelector('[name="ativo"]');
  enable.checked=true;enable.dispatchEvent(new w.Event('change'));
  assert.match(d.body.textContent,/Alteração da automação ainda não salva/);
  enable.closest('form').querySelector('[type="submit"]').click();
  await until(()=>active&&d.body.textContent.includes('Automação ativa'));
  button('Testar conexão').click();
  await until(()=>d.body.textContent.includes('624 licenças disponíveis.'));
  assert.ok(d.body.textContent.includes('Configuração salva.'));
  assert.ok(d.querySelector('[name="ativo"]').checked);
  assert.ok(consultations.every(Boolean));
  assert.equal(new Set(consultations).size,consultations.length);
  dom.window.close();
  console.log('MICROSOFT365_EXISTING_UI_OK');
})().catch(error=>{console.error(error);process.exitCode=1;});
