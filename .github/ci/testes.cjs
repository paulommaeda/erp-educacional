'use strict';

// Cada teste define suas próprias funções globais e deve rodar em processo isolado.
const { appendFileSync, readdirSync } = require('node:fs');
const { spawnSync } = require('node:child_process');

const suite = process.argv[2];
if (!['php', 'js'].includes(suite)) throw new Error('Use testes.cjs php ou testes.cjs js');
const php = suite === 'php';
const helpers = new Set(['mail-bootstrap.php', 'sqlite-bootstrap.php', 'wordpress-migration-fixtures.php']);
const files = readdirSync('tests', { withFileTypes: true })
  .filter(entry => entry.isFile() && entry.name.endsWith(php ? '.php' : '.cjs'))
  .map(entry => entry.name).sort();
const wordpress = files.filter(file => !helpers.has(file) &&
  (file.startsWith('wordpress-') || file === 'scholarship-requests.php'));
const tests = files.filter(file => !helpers.has(file) && !wordpress.includes(file));
if (!tests.length) throw new Error('Nenhum teste encontrado em ' + suite);

function report(lines) {
  const text = lines.join('\n') + '\n';
  console.log(text);
  if (process.env.GITHUB_STEP_SUMMARY) appendFileSync(process.env.GITHUB_STEP_SUMMARY, text);
}

if (php) {
  report(['### Fora da execução automática — WordPress e banco descartável (' + wordpress.length + ')',
    '', ...wordpress.map(name => '- ' + name), '',
    'contract-repricing.php e contract-rescheduling.php rodam somente no modo SQLite.',
    'Os arquivos de apoio e as fixtures não contam como testes.', '']);
}

// Inclusive se o script for chamado em uma máquina que tenha um wp-load.php configurado.
const env = { ...process.env };
for (const key of Object.keys(env)) if (key.startsWith('EDERP_')) delete env[key];
const failed = [];
for (const file of tests) {
  const args = php ? ['-d', 'zend.assertions=1', '-d', 'assert.exception=1'] : ['--unhandled-rejections=strict'];
  args.push('tests/' + file);
  if (file === 'fluent-brevo.php' && process.argv[3]) args.push(process.argv[3]);
  const result = spawnSync(php ? 'php' : process.execPath, args,
    { env, timeout: 90000, encoding: 'utf8', maxBuffer: 4 * 1024 * 1024 });
  const output = [result.stdout, result.stderr].filter(Boolean).join('\n').trim();
  const skipped = /^\s*(?:skip(?:ped)?|não executado|pulado)\b/im.test(output);
  if (result.error || result.status !== 0 || !result.stdout?.trim() || skipped) {
    failed.push(file);
    console.error('Falha ou execução incompleta em', file, result.error?.message || result.signal || result.status);
    for (const line of output.split('\n').slice(-25)) console.error('  | ' + line);
  } else {
    console.log('OK', file);
  }
}

report(['### ' + (php ? 'PHP' : 'JavaScript') + ' — ' + (tests.length - failed.length) +
  ' de ' + tests.length + ' arquivos concluídos com sucesso', '',
  ...failed.map(file => '- Falha ou execução incompleta em ' + file)]);
if (failed.length) process.exitCode = 1;
