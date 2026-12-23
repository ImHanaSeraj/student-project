import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const cssPath = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../src/styles/supervisor-dashboard-reference.css');
const css = readFileSync(cssPath, 'utf8');

test('supervisor user menu stays within the viewport on compact screens', () => {
  assert.match(css, /@media\s*\(max-width:\s*850px\)\s*\{\s*\.supx-dropdown\.supx-user-dropdown\s*\{[^}]*position:\s*fixed/);
  assert.match(css, /\.supx-dropdown\.supx-user-dropdown\s*\{[^}]*right:\s*12px/);
  assert.match(css, /\.supx-dropdown\.supx-user-dropdown\s*\{[^}]*width:\s*min\(260px,\s*calc\(100vw\s*-\s*24px\)\)/);
  assert.match(css, /\.supx-dropdown\.supx-user-dropdown\s*\{[^}]*max-height:\s*calc\(100dvh\s*-\s*104px\)/);
});
