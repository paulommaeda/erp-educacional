const {JSDOM}=require('jsdom'),fs=require('fs'),path=require('path'),assert=require('node:assert/strict'),wait=()=>new Promise(r=>setTimeout(r,25));
const fixture=JSON.parse(fs.readFileSync(path.join(__dirname,'fixtures/student-record.json'),'utf8'));
async function boot(admin=true,directory=false){
 const dom=new JSDOM('<main class="ederp" data-erp-screen="alunos"></main>',{runScripts:'dangerously',url:'https://example.test/portal?erp_tela=alunos'+(directory?'':'&aluno=1')}),w=dom.window,d=w.document;
 w.EDERP=structuredClone(fixture.settings);if(!admin){w.EDERP.caps.admin=false;w.EDERP.studentSections={};w.EDERP.additionalFields=[];}
 if(directory)w.EDERP.caps.people=true;
 w.HTMLDialogElement.prototype.showModal=function(){this.open=true;};w.HTMLDialogElement.prototype.close=function(){this.open=false;this.dispatchEvent(new w.Event('close'));};
 const sheet=structuredClone(fixture.sheet),posts=[];
 w.fetch=async(raw,options={})=>{
   if(options.method==='POST'){
     const body=JSON.parse(options.body);posts.push({route:new URL(raw).pathname,body});
     Object.assign(sheet.aluno,{tipo_aluno:body.tipo_aluno,versao:String(Number(body.versao)+1)});
   }
   const data=directory?{items:[
     {idaluno:1,nome:'REGULAR TESTE',ra:'0001',tipo_aluno:'Regular'},
     {idaluno:2,nome:'AEE TESTE',ra:'0002',tipo_aluno:'AEE'},
   ],total:2}:sheet;
   return {ok:true,json:async()=>structuredClone(data)};
 };
 for(const f of ['modals.js','person-fields.js','app.js','workflow.js'])w.eval(fs.readFileSync(path.join(__dirname,'../assets',f),'utf8'));await wait();return {dom,w,d,posts};
}
(async()=>{
 let x=await boot();assert.equal(x.d.querySelector('table'),null);for(const label of ['Local de Nascimento','UF Nascimento','Raça/Etnia','Nacionalidade','Grau de Instrução','Profissão'])assert.ok([...x.d.querySelectorAll('dt')].some(n=>n.textContent===label));for(const value of ['LONDRINA','PARDA','BRASILEIRA','ENSINO BÁSICO','ESTUDANTE'])assert.ok(x.d.body.textContent.includes(value));
 const personal=x.d.querySelector('.erp-personal-record');assert.deepEqual([...personal.querySelectorAll('h3')].map(h=>h.textContent),['Identificação','Contato','Informações complementares','Endereço','Acesso ao portal']);assert.equal(personal.querySelectorAll('dt').length,26);
 assert.ok(x.d.querySelector('a[href="mailto:carlos%40example.test"]'));assert.ok(x.d.body.textContent.includes('RUA DAS FLORES'));assert.ok(x.d.body.textContent.includes('CURITIBA'));
 assert.ok(x.d.body.textContent.includes('ALERGIA A AMENDOIM'));assert.ok(x.d.body.textContent.includes('RELATÓRIO DE ACOMPANHAMENTO'));assert.ok(![...x.d.querySelectorAll('dt')].some(n=>n.textContent==='Medicação condicional'));
 const editStudent=()=>x.d.querySelector('.erp-student-header .erp-modal-trigger');
 const header=()=>x.d.querySelector('.erp-student-header');
 assert.equal(editStudent().textContent,'Editar cadastro');
 assert.equal(header().classList.contains('erp-student-aee'),false);
 editStudent().click();
 let studentForm=x.d.querySelector('dialog[open] form');
 assert.equal(studentForm.querySelector('[name=tipo_aluno]').value,'REGULAR');
 studentForm.querySelector('[name=tipo_aluno]').value='AEE';studentForm.requestSubmit();await wait();
 assert.match(x.posts[0].route,/\/cadastros\/alunos\/1$/);
 assert.equal(x.posts[0].body.tipo_aluno,'AEE');
 assert.equal(header().classList.contains('erp-student-aee'),true);
 assert.match(header().querySelector('p').textContent,/· AEE/);
 editStudent().click();studentForm=x.d.querySelector('dialog[open] form');
 studentForm.querySelector('[name=tipo_aluno]').value='REGULAR';studentForm.requestSubmit();await wait();
 assert.equal(header().classList.contains('erp-student-aee'),false);
 const launch=[...x.d.querySelectorAll('.erp-modal-trigger')].find(b=>b.textContent==='Editar Ficha médica');assert.ok(launch);launch.click();assert.ok(x.d.querySelector('dialog[open] [name=extra__ficha_medica]'));assert.equal(x.d.querySelector('dialog[open] [name=extra__laudos]'),null);x.d.querySelector('dialog[open] .erp-modal-header button').click();
 [...x.d.querySelectorAll('[data-tab]')].find(b=>b.dataset.tab==='responsaveis').click();
 assert.equal(x.d.querySelectorAll('.erp-guardian-card').length,2);const card=x.d.querySelector('.erp-guardian-card');
 assert.equal(card.querySelectorAll('.erp-guardian-roles .erp-badge').length,3);assert.ok(card.querySelector('a[href="mailto:camila%40example.test"]'));assert.ok(card.querySelector('a[href="tel:41999990002"]'));assert.deepEqual([...card.querySelectorAll('.erp-guardian-actions button')].map(b=>b.textContent),['Editar atribuições','Excluir']);
 const personLink=card.querySelector('h2 a.erp-record-link');
 assert.equal(new URL(personLink.href).searchParams.get('erp_tela'),'pessoas');
 assert.equal(new URL(personLink.href).searchParams.get('pessoa'),'2');
 assert.equal(new URL(personLink.href).searchParams.has('aluno'),false);
 const personPage=new JSDOM('<main data-erp-screen="pessoas"></main>',{runScripts:'dangerously',url:personLink.href});
 personPage.window.EDERP=structuredClone(fixture.settings);
 const requests=[];
 personPage.window.fetch=async raw=>{requests.push(new URL(raw));return {ok:true,json:async()=>({items:[{codpessoa:2,codigo_pessoa:'002',nome:'CAMILA HELENA DA SILVA',email:'camila@example.test',ativo:1}]})};};
 personPage.window.eval(fs.readFileSync(path.join(__dirname,'../assets/workflow.js'),'utf8'));await wait();
 assert.equal(requests[0].searchParams.get('codpessoa'),'2');
 assert.equal(personPage.window.document.querySelector('h1').textContent,'CAMILA HELENA DA SILVA');
 assert.ok(personPage.window.document.querySelector('a[href^="mailto:"]'));personPage.window.close();
 console.log('PASS: ficha com contato/endereço, áreas condicionais, edição em modal e contatos/ações dos responsáveis.');x.dom.window.close();
 x=await boot(false);for(const value of ['LONDRINA','PARDA','BRASILEIRA','ENSINO BÁSICO','ESTUDANTE'])assert.ok(!x.d.body.textContent.includes(value));assert.ok(!x.d.body.textContent.includes('CURITIBA'));assert.ok(!x.d.body.textContent.includes('carlos@example.test'));assert.ok(!x.d.body.textContent.includes('20/11/2012'));assert.ok(!x.d.body.textContent.includes('ALERGIA A AMENDOIM'));assert.ok(!x.d.body.textContent.includes('Ficha médica'));assert.ok(!x.d.querySelector('.erp-modal-trigger'));x.w.EDERP.allowed=['alunos'];x.d.querySelector('[data-tab=responsaveis]').click();assert.equal(x.d.querySelector('.erp-guardian-card h2 a'),null);console.log('PASS: usuário sem áreas liberadas só recebe a ficha comum na interface.');x.dom.window.close();
 for(const admin of [true,false]){
   x=await boot(admin,true);
   const [regular,aee]=x.d.querySelectorAll('tbody tr');
   assert.equal(regular.classList.contains('erp-student-aee'),false);
   assert.equal(aee.classList.contains('erp-student-aee'),true);
   const studentLink=aee.querySelector('.erp-record-link');
   assert.equal(new URL(studentLink.href).searchParams.get('aluno'),'2');
   assert.equal(studentLink.textContent,'AEE TESTE');
   assert.equal(aee.querySelector('.erp-student-type-badge').textContent,'AEE');
   assert.deepEqual([...aee.querySelectorAll('button')].map(b=>b.textContent),admin?['Excluir']:[]);
   assert.equal([...x.d.querySelectorAll('th')].some(th=>th.textContent==='Ações'),admin);
   x.dom.window.close();
 }
 console.log('PASS: a lista destaca AEE e abre a ficha pelo nome.');
})().catch(e=>{console.error(e);process.exit(1)});
