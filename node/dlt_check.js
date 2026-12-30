#!/usr/bin/env node
/**
 * DLT SMS template checker (India) - Node.js 16+, no packages needed.
 *
 * Usage:
 *   node dlt_check.js template "Your order {#var#} has shipped"
 *   node dlt_check.js match "Your order {#var#} has shipped" "Your order 1042 has shipped"
 *   node dlt_check.js parts "Your OTP is 482913"
 *   node dlt_check.js header DVCONN
 *
 * MIT License - DV Group (https://dvconnect.in)
 */
'use strict';

const PLACEHOLDER = '{#var#}';
const SUSPECT = /\{\s*#?\s*var\s*#?\s*\}/gi;
const MAX_INPUT = 5000;

const GSM_BASIC = new Set(
  '@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?' +
  '¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà'
);
const GSM_EXT = new Set('^{}\\[~]|€\f');

function checkLen(text) {
  if (typeof text !== 'string') throw new Error('text must be a string');
  if ([...text].length > MAX_INPUT) throw new Error(`text is longer than ${MAX_INPUT} characters`);
}

function escapeRe(s) {
  return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function checkTemplate(template) {
  checkLen(template);
  const count = template.split(PLACEHOLDER).length - 1;
  const warnings = [];
  for (const m of template.matchAll(SUSPECT)) {
    if (m[0] !== PLACEHOLDER) warnings.push(`'${m[0]}' is not a DLT placeholder; use ${PLACEHOLDER}`);
  }
  if (count === 0) warnings.push(`no ${PLACEHOLDER} placeholder: the message must match the template word for word`);
  if (template !== template.trim()) warnings.push('leading or trailing spaces: they count as part of the approved wording');
  return { placeholders: count, warnings };
}

function matches(template, message) {
  checkLen(template);
  checkLen(message);
  const pattern = '^' + template.split(PLACEHOLDER).map(escapeRe).join('(.+?)') + '$';
  const m = new RegExp(pattern, 's').exec(message);
  return m ? { ok: true, values: m.slice(1) } : { ok: false, values: [] };
}

function smsParts(message) {
  checkLen(message);
  const chars = [...message];
  let units, single, multi, encoding;
  if (chars.every((c) => GSM_BASIC.has(c) || GSM_EXT.has(c))) {
    units = chars.reduce((n, c) => n + (GSM_EXT.has(c) ? 2 : 1), 0);
    single = 160; multi = 153; encoding = 'GSM-7';
  } else {
    units = message.length; // UTF-16 code units = UCS-2 units
    single = 70; multi = 67; encoding = 'Unicode';
  }
  const parts = units === 0 ? 0 : units <= single ? 1 : Math.ceil(units / multi);
  return { encoding, units, parts };
}

function checkHeader(header) {
  checkLen(header);
  const problems = [];
  if (header.length !== 6) problems.push(`header must be 6 characters, got ${header.length}`);
  if (!/^[A-Za-z0-9]+$/.test(header)) problems.push('use letters or digits only');
  return problems;
}

function main(argv) {
  const [cmd, a, b] = argv;
  try {
    if (cmd === 'template' && a !== undefined) {
      const r = checkTemplate(a);
      console.log('placeholders:', r.placeholders);
      r.warnings.forEach((w) => console.log('warning:', w));
      return r.warnings.length ? 1 : 0;
    }
    if (cmd === 'match' && a !== undefined && b !== undefined) {
      const r = matches(a, b);
      console.log(r.ok ? 'match' : 'NO MATCH - DLT will reject this message');
      r.values.forEach((v, i) => console.log(`  var ${i + 1}: ${JSON.stringify(v)}`));
      return r.ok ? 0 : 1;
    }
    if (cmd === 'parts' && a !== undefined) {
      const r = smsParts(a);
      console.log(`encoding: ${r.encoding}, length: ${r.units}, SMS parts: ${r.parts}`);
      return 0;
    }
    if (cmd === 'header' && a !== undefined) {
      const p = checkHeader(a);
      console.log(p.length ? p.join('\n') : 'ok');
      return p.length ? 1 : 0;
    }
  } catch (e) {
    console.log('error:', e.message);
    return 2;
  }
  console.log('usage: node dlt_check.js template|match|parts|header ...');
  return 2;
}

module.exports = { checkTemplate, matches, smsParts, checkHeader };

if (require.main === module) process.exit(main(process.argv.slice(2)));
