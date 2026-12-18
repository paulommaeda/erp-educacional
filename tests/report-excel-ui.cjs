const assert = require('node:assert/strict');
const fs = require('node:fs');
const { JSDOM } = require('jsdom');

const dom = new JSDOM(`<section class="erp-reports">
  <form data-erp-report-filters>
    <input name="relatorio" value="alunos">
    <div class="erp-report-field-actions" hidden>
      <button type="button" data-erp-roster-fields="student">Somente dados do aluno</button>
      <button type="button" data-erp-roster-fields="all">Marcar todos</button>
    </div>
    <span data-erp-report-field-count></span>
    <input type="checkbox" name="relatorio_campos[]" value="0" data-erp-roster-student checked>
    <input type="checkbox" name="relatorio_campos[]" value="14" data-erp-roster-student>
    <input type="checkbox" name="relatorio_campos[]" value="19" checked>
    <input type="checkbox" name="relatorio_campos[]" value="6" checked>
    <a data-erp-report-download>Salvar em PDF</a>
    <button type="button" data-erp-report-download data-erp-report-excel hidden>Exportar para Excel</button>
    <span data-erp-excel-status></span>
  </form>
  <article><table data-erp-excel-sheet="Turma A"><thead><tr><th>RA</th><th>Nome</th><th>Valor pago</th></tr></thead>
    <tbody><tr><td rowspan="2">00042</td><td>=2+2</td><td>R$ 1.250,00</td></tr><tr><td>João &amp; Maria</td><td>—</td></tr></tbody>
    <tfoot><tr><th colspan="2">Total</th><td>R$ 1.250,00</td></tr></tfoot>
  </table></article>
  <article><table data-erp-excel-sheet="Turma/A"><thead><tr><th>Nome</th><th aria-label="Assinatura"></th></tr></thead>
    <tbody><tr><td>Ana<br>2º ano</td><td><input type="checkbox" checked disabled></td></tr></tbody></table></article>
  <article><table data-erp-excel-sheet="Alunos"><thead><tr><th>CPF do aluno</th><th>RG do responsável</th><th>Nascimento do aluno</th><th>Endereço do aluno</th></tr></thead>
    <tbody><tr><td rowspan="2">00123987654</td><td>000012</td><td rowspan="2">09/05/2014</td><td rowspan="2">Rua das Flores, 10</td></tr><tr><td>000033-X</td></tr></tbody></table></article>
</section>`, { runScripts: 'outside-only' });
const w = dom.window;
let blob, name;
w.Blob = Blob;
w.TextEncoder = TextEncoder;
w.URL.createObjectURL = file => { blob = file; return 'blob:report'; };
w.HTMLAnchorElement.prototype.click = function () { name = this.download; };
w.eval(fs.readFileSync(__dirname + '/../assets/report-excel.js', 'utf8'));
w.eval(fs.readFileSync(__dirname + '/../assets/reports.js', 'utf8'));

(async () => {
    const d = w.document;
    const exportButton = d.querySelector('[data-erp-report-excel]');
    assert.equal(exportButton.hidden, false);
    exportButton.click();
    assert.equal(name, 'relatorio-alunos.xlsx');
    assert.equal(blob.type, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    const bytes = Buffer.from(await blob.arrayBuffer());
    const files = new Map();
    for (let offset = 0; bytes.readUInt32LE(offset) === 0x04034b50;) {
        const size = bytes.readUInt32LE(offset + 18);
        const length = bytes.readUInt16LE(offset + 26);
        const extra = bytes.readUInt16LE(offset + 28);
        const name = bytes.toString('utf8', offset + 30, offset + 30 + length);
        const start = offset + 30 + length + extra;
        files.set(name, bytes.toString('utf8', start, start + size));
        offset = start + size;
    }
    const sheet = files.get('xl/worksheets/sheet1.xml');
    assert.match(sheet, /r="A3" t="inlineStr"[^>]*><is><t xml:space="preserve">00042/);
    assert.match(sheet, /r="B2" t="inlineStr"[^>]*><is><t xml:space="preserve">=2\+2/);
    assert.match(sheet, /r="C2" s="2"><v>1250.00<\/v>/);
    assert.match(sheet, /r="C4" s="2"><v>1250.00<\/v>/);
    assert.match(sheet, /João &amp; Maria/);
    assert.match(files.get('xl/workbook.xml'), /name="Turma A \(2\)"/);
    assert.match(files.get('xl/worksheets/sheet2.xml'), /Assinatura[\s\S]*Ana\n2º ano[\s\S]*Sim/);
    const roster = files.get('xl/worksheets/sheet3.xml');
    assert.match(roster, /r="A3" t="inlineStr"[^>]*><is><t xml:space="preserve">00123987654/);
    assert.match(roster, /r="B2" t="inlineStr"[^>]*><is><t xml:space="preserve">000012/);
    assert.match(roster, /r="C3" t="inlineStr"[^>]*><is><t xml:space="preserve">09\/05\/2014/);
    assert.match(roster, /Rua das Flores, 10/);
    if (process.env.EDERP_TEST_XLSX) fs.writeFileSync(process.env.EDERP_TEST_XLSX, bytes);
    d.querySelector('[data-erp-roster-fields="student"]').click();
    assert.equal(d.querySelector('input[value="6"]').checked, false);
    assert.equal(d.querySelector('input[value="14"]').checked, true);
    assert.equal(d.querySelector('input[value="19"]').checked, false);
    assert.equal(d.querySelector('[data-erp-report-field-count]').textContent, '2 selecionado(s)');
    assert.equal(exportButton.hidden, true);
    assert.equal(d.querySelector('a[data-erp-report-download]').hidden, true);
    d.querySelector('[data-erp-roster-fields="all"]').click();
    assert.equal(d.querySelector('input[value="6"]').checked, true);
    console.log('REPORT_EXCEL_UI_OK');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
}).finally(() => w.close());
