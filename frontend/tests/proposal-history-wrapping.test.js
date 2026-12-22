import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', 'src');
const css = readFileSync(path.join(root, 'styles/proposal-form.css'), 'utf8');

function ruleFor(selector) {
  const start = css.indexOf(`${selector} {`);
  assert.notEqual(start, -1, `Expected CSS rule for ${selector}`);
  const open = css.indexOf('{', start);
  const close = css.indexOf('}', open);
  assert.notEqual(close, -1, `Expected a closing brace for ${selector}`);
  return css.slice(open + 1, close);
}

test('Persian review comments wrap normally inside their existing box', () => {
  const ordinaryPersianText = 'توضیحات بررسی‌کننده شامل دلیل درخواست اصلاح و پیشنهادهای کاربردی است.';
  const box = ruleFor('.proposal-history-comments');
  const paragraph = ruleFor('.proposal-history-comments p');

  assert.ok(ordinaryPersianText.trim().split(/\s+/).length > 5);
  assert.match(box, /min-width:\s*0\s*;/);
  assert.match(paragraph, /white-space:\s*pre-wrap\s*;/);
  assert.match(paragraph, /overflow-wrap:\s*anywhere\s*;/);
  assert.match(paragraph, /word-break:\s*break-word\s*;/);
  assert.doesNotMatch(paragraph, /(?:overflow:\s*hidden|text-overflow:\s*ellipsis)/);
});

test('a long unbroken review comment has wrapping rules and is not clipped or truncated', () => {
  const longUnbrokenText = 'توضیحاتبررسی‌کننده'.repeat(120);
  const box = ruleFor('.proposal-history-comments');
  const paragraph = ruleFor('.proposal-history-comments p');
  const darkModeRule = ruleFor(":root[data-theme='dark'] .proposal-history-comments p");

  assert.ok(longUnbrokenText.length > 1000);
  assert.equal(/\s/.test(longUnbrokenText), false);
  assert.match(box, /min-width:\s*0\s*;/);
  assert.match(paragraph, /min-width:\s*0\s*;/);
  assert.match(paragraph, /overflow-wrap:\s*anywhere\s*;/);
  assert.match(paragraph, /word-break:\s*break-word\s*;/);
  assert.match(paragraph, /white-space:\s*pre-wrap\s*;/);
  assert.doesNotMatch(darkModeRule, /(?:white-space|overflow|text-overflow)\s*:/);
});
