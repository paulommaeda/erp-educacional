'use strict';

const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { test } = require('node:test');

function field(text, regex, name) {
  const matches = Array.from(text.matchAll(regex));
  assert.equal(matches.length, 1, 'Esperado um único campo ' + name);
  assert.match(matches[0][1], /^\d+\.\d+\.\d+$/, 'Formato inválido em ' + name);
  return matches[0][1];
}

function validate(plugin, readme) {
  const header = field(plugin, /^\s*\*\s*Version:\s*([^\s]+)\s*$/gmi, 'Version');
  const constant = field(plugin, /^[ \t]*define\s*\(\s*['"]EDERP_VERSION['"]\s*,\s*['"]([^'"]+)['"]\s*\)\s*;/gm, 'EDERP_VERSION');
  const stable = field(readme, /^Stable tag:[ \t]*([^\s]+)\s*$/gmi, 'Stable tag');
  assert.equal(constant, header, 'EDERP_VERSION difere de Version');
  assert.equal(stable, header, 'Stable tag difere de Version');
  return header;
}

test('A versão do plugin coincide com EDERP_VERSION e Stable tag', () => {
  const version = validate(readFileSync('erp-educacional.php', 'utf8'), readFileSync('readme.txt', 'utf8'));
  console.log('Versão conferida', version);
});

test('Rejeita divergências, campos ausentes, duplicados e versões inválidas', () => {
  const source = " * Version: 1.2.3\n */\ndefine('EDERP_VERSION', '1.2.3');";
  const stable = 'Stable tag: 1.2.3';
  assert.equal(validate(source, stable), '1.2.3');
  assert.throws(() => validate(source.replace('1.2.3', '1.2.4'), stable), /EDERP_VERSION difere/);
  assert.throws(() => validate(source.replace("'1.2.3'", "'1.2.4'"), stable), /EDERP_VERSION difere/);
  assert.throws(() => validate(source, 'Stable tag: 1.2.4'), /Stable tag difere/);
  assert.throws(() => validate(source, ''), /único campo/);
  assert.throws(() => validate(source, stable + '\n' + stable), /único campo/);
  assert.throws(() => validate(source, 'Stable tag: inválida'), /Formato inválido/);
});
