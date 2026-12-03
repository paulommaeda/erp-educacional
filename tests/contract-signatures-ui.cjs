const assert = require('node:assert/strict');
const {setup} = require('./contracts-ui.cjs');
const wait = () => new Promise(resolve => setTimeout(resolve, 30));
function click(root, label) {
    const button = [...root.querySelectorAll('button')].find(node => node.textContent === label);
    assert.ok(button, label);
    button.click();
}
(async () => {
    const x = await setup({contract:{responsavel:'RESPONSÁVEL TESTE',responsavel_email:'familia@example.test'}});
    const original = x.w.fetch, calls = [], filters = [];
    const settings = {base:'https://signing.example.test/wp-json/edu-sign/v1',usuario:'gestor',tem_senha:true,tem_segredo:true,retorno:'https://erp.example.test/wp-json/erp-educacional/v1/assinatura-eletronica/retorno',enviar_apos_documentos:false};
    let rows = [], signed = false, batched = false;
    const row = {idenvio:4,revisao:1,situacao:'sent',uuid:'7c3fd426-269b-4b93-9513-255d55881215',referencia:'erp-teste/coligada-1/contrato-1/rev-1'};
    x.w.fetch = async (raw, options = {}) => {
        const route = new URL(raw).pathname.replace('/api/',''), body = options.body && JSON.parse(options.body);
        if (!route.includes('assinatura')) {
            const response = await original(raw, options);
            if (signed && route === 'contratos/1' && !body) return {ok:true,json:async()=>({...await response.json(),assinado_em:'2026-11-20 12:00:00',assinado_por_nome:'RESPONSÁVEL TESTE'})};
            if (route==='contratos' && !body) return {ok:true,json:async()=>{
                filters.push(new URL(raw).searchParams.get('assinatura'));
                const data=await response.json();
                return {...data,items:data.items.map(c=>({...c,envio_assinatura:rows[0]??null,
                    assinatura_situacao:signed?'assinado_eletronico':rows[0]?.situacao??'nao_enviado'}))};
            }};
            return response;
        }
        calls.push({route,body,headers:options.headers});
        let result;
        if (route.endsWith('/documentos-aprovados')) {
            if(body){batched=true;result={enfileirados:1,fora_da_fila:0};}
            else result={items:batched?[]:[{idcontrato:'44',aluno:'ALUNO PRÉVIO',ra:'000020',numero:'000020-2027',periodo:'2027',turma:'TURMA A'}],proximo:null};
        }else if (route.includes('configuracao')) {
            if(body)settings.enviar_apos_documentos=body.enviar_apos_documentos;
            result = settings;
        }
        else if (route.endsWith('/lembrete')) {
            result={situacao:'enviado',mensagem:'Lembrete encaminhado.'};
        }else {
            if (route.endsWith('/enviar')) rows = [row];
            if (route.endsWith('/consultar')) {signed = true;rows = [{...row,situacao:'signed',assinado_em:'2026-11-20 12:00:00',vinculado:1}];}
            result = {configurado:true,whatsapp_disponivel:true,items:rows};
        }
        return {ok:true,json:async()=>result};
    };
    click(x.d,'Configurar assinatura eletrônica');
    await wait();
    let dialog = x.d.querySelector('dialog'), form = dialog.querySelector('form');
    assert.equal(form.querySelector('[name=retorno]').value,settings.retorno);
    for(const name of ['senha','segredo'])assert.equal(form.querySelector('[name='+name+']').value,'');
    const automatic = form.querySelector('[name=enviar_apos_documentos]');
    assert.equal(automatic.checked,false);
    assert.equal(form.querySelector('[name=whatsapp_ativo]').checked,false);
    assert.equal(form.querySelector('[name=whatsapp_token]').type,'password');
    form.querySelector('[name=whatsapp_url]').value='https://appapi.nxsystems.com.br/v2/api/external/11111111-2222-4333-8444-555555555555';
    form.querySelector('[name=whatsapp_ativo]').click();
    automatic.click();
    form.requestSubmit();await wait();
    assert.equal(calls.find(c=>c.body).body.base,settings.base);
    assert.equal(calls.find(c=>c.body).body.enviar_apos_documentos,true);
    assert.equal(calls.find(c=>c.body).body.whatsapp_ativo,true);
    assert.equal(calls.find(c=>c.body).body.whatsapp_token,'');
    click(x.d,'Configurar assinatura eletrônica');await wait();
    assert.equal(x.d.querySelector('dialog [name=enviar_apos_documentos]').checked,true);
    x.d.querySelector('dialog').close();
    click(x.d,'Documentos já aprovados');await wait();
    dialog=x.d.querySelector('dialog');
    assert.match(dialog.textContent,/ALUNO PRÉVIO/);
    const selected=dialog.querySelector('input[value="44"]');
    assert.ok(selected.checked);
    selected.click();
    assert.ok([...dialog.querySelectorAll('button')].find(b=>b.textContent==='Enfileirar selecionados').disabled);
    selected.click();click(dialog,'Enfileirar selecionados');await wait();
    assert.deepEqual(calls.find(c=>c.route.endsWith('/documentos-aprovados')&&c.body).body,{contratos:['44']});
    assert.match(dialog.textContent,/1 contrato\(s\) incluído\(s\) na fila/);
    dialog.close();
    click(x.d,'Ver contrato');await wait();
    dialog = x.d.querySelector('dialog');
    assert.match(dialog.textContent,/familia@example.test/);
    assert.match(x.d.querySelector('tbody [data-label="Envio para assinatura"]').textContent,/Não enviado/);
    assert.ok(!x.d.querySelector('th.erp-contract-signed, td[data-label="Assinado"]'));
    const filter=x.d.querySelector('select[name="assinatura"]');
    assert.deepEqual([...filter.options].map(o=>o.value),['','assinado','nao_assinado','nao_enviado','automatico_pendente','automatico_erro',
        'preparado','draft','sent','viewed','assinado_eletronico','assinado_registrado','revisao_assinada','rejeitado','expired','cancelled']);
    click(dialog,'Enviar PDF para assinatura');await wait();
    const issue = calls.find(c=>c.route.endsWith('/enviar'));
    assert.ok(issue.headers['Idempotency-Key']);
    assert.equal(issue.body.versao,'4');
    assert.match(dialog.textContent,/Convite solicitado/);
    assert.match(x.d.querySelector('tbody [data-label="Envio para assinatura"]').textContent,/Enviado para assinatura/);
    assert.ok(x.d.querySelector('tbody .erp-contract-dispatch.sent'));
    assert.equal([...dialog.querySelectorAll('button')].some(b=>b.textContent==='Enviar PDF para assinatura'),false);
    click(dialog,'Enviar lembrete');await wait();
    const reminder=[...x.d.querySelectorAll('dialog')].at(-1);
    click(reminder,'Enviar por e-mail');await wait();
    click(reminder,'Enviar por WhatsApp');await wait();
    assert.match(reminder.textContent,/Lembrete encaminhado/);
    const requests=calls.filter(c=>c.route.endsWith('/4/lembrete'));
    assert.deepEqual(requests.map(c=>c.body.canal),['email','whatsapp']);
    assert.notEqual(requests[0].headers['Idempotency-Key'],requests[1].headers['Idempotency-Key']);
    reminder.close();
    click(dialog,'Consultar situação');await wait();await wait();
    assert.match(x.d.querySelector('dialog').textContent,/Baixar PDF assinado/);
    assert.equal(x.d.querySelector('dialog [name=assinado]').checked,true);
    assert.ok(x.d.querySelector('tbody .erp-contract-dispatch.assinado_eletronico'));
    x.d.querySelector('dialog').close();
    filter.value='expired';filter.dispatchEvent(new x.w.Event('change'));await wait();
    assert.equal(filters.at(-1),'expired');
    assert.deepEqual(x.errors,[]);x.dom.window.close();
    const restricted=await setup({caps:{discounts:true}});
    assert.doesNotMatch(restricted.d.body.textContent,/Configurar assinatura eletrônica|Enviar PDF para assinatura/);
    restricted.dom.window.close();
    console.log('CONTRACT_SIGNATURES_UI_OK: configuração, destinatário, emissão, protocolo, consulta e PDF assinado');
})().catch(error=>{console.error(error);process.exit(1);});
