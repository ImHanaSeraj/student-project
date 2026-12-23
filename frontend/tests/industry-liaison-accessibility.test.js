import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const componentPath = fileURLToPath(new URL('../src/components/IndustryLiaisonDashboard.jsx', import.meta.url));
const component = readFileSync(path.resolve(componentPath), 'utf8');

test('industry liaison error and success messages expose one appropriate live announcement role', () => {
  const errorBlock = component.match(/\{error && \([\s\S]*?<div className="il-alert il-alert-error"[^>]*>[\s\S]*?<\/div>\s*\)\}/)?.[0];
  const successBlock = component.match(/\{success && \([\s\S]*?<div className="il-alert il-alert-success"[^>]*>[\s\S]*?<\/div>\s*\)\}/)?.[0];

  assert.ok(errorBlock, 'the existing error message block remains present');
  assert.match(errorBlock, /<div className="il-alert il-alert-error" role="alert">/);
  assert.doesNotMatch(errorBlock, /aria-live=/, 'role=alert already provides assertive live semantics');

  assert.ok(successBlock, 'the existing success message block remains present');
  assert.match(successBlock, /<div className="il-alert il-alert-success" role="status">/);
  assert.doesNotMatch(successBlock, /aria-live=/, 'role=status already provides polite live semantics');
});

test('industry liaison loading skeleton stays separate from operation live announcements', () => {
  const loadingBlock = component.match(/\{loading \? \([\s\S]*?<SkeletonCards count=\{4\} \/>[\s\S]*?\) : \(/)?.[0];

  assert.ok(loadingBlock, 'the existing loading skeleton remains present');
  assert.doesNotMatch(loadingBlock, /role="(?:alert|status)"|aria-live=/);
});
