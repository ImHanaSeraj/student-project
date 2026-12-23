import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const src = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', 'src');
const read = (file) => readFileSync(path.join(src, file), 'utf8');
const supervisor = read('styles/supervisor-dashboard-reference.css');
const departmentHead = read('styles/department-head-dashboard.css');
const liaison = read('styles/industry-liaison-dashboard.css');

function rule(css, selector) {
  const escaped = selector.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const match = css.match(new RegExp(`(?:^|\\n)${escaped}\\s*\\{([^}]*)\\}`, 'm'));
  assert.ok(match, `Missing CSS rule for ${selector}`);
  return match[1];
}

test('supervisor dark stat cards have distinct dark greens and accessible light text without changing light palettes', () => {
  for (const [variant, background] of [
    ['aqua', '#203a35'],
    ['mint', '#203a2d'],
    ['green', '#263d2d'],
    ['blue', '#203a3a'],
  ]) {
    assert.match(rule(supervisor, `.supx-dark .supx-stat-${variant}`), new RegExp(`background:\\s*${background}`));
  }
  assert.match(rule(supervisor, '.supx-dark .supx-stat-card > strong, .supx-dark .supx-stat-label'), /color:\s*#eaf4ed/);
  assert.match(rule(supervisor, '.supx-dark .supx-stat-card'), /border-color:\s*var\(--sx-border\)/);
  assert.match(rule(supervisor, '.supx-stat-aqua'), /background:\s*#d8f0eb/);
  assert.match(rule(supervisor, '.supx-stat-mint'), /background:\s*#e6f3e3/);
});

test('important supervisor and department-head activity text wraps and student names remain fully visible', () => {
  const supervisorTitles = rule(supervisor, '.supx-announcement strong, .supx-announcement span');
  assert.match(supervisorTitles, /overflow-wrap:\s*anywhere/);
  assert.doesNotMatch(supervisorTitles, /text-overflow:\s*ellipsis|white-space:\s*nowrap/);
  assert.match(rule(supervisor, '.supx-student-card strong'), /overflow-wrap:\s*anywhere/);
  assert.match(rule(departmentHead, '.dh-timeline-copy strong, .dh-timeline-copy span'), /overflow-wrap:\s*anywhere/);
  assert.doesNotMatch(rule(departmentHead, '.dh-timeline-copy strong, .dh-timeline-copy span'), /text-overflow:\s*ellipsis|white-space:\s*nowrap/);
});

test('small dashboard activity, controls, and mobile labels use the updated readable sizes', () => {
  assert.match(rule(supervisor, '.supx-announcement span'), /font-size:\s*10px/);
  assert.match(rule(supervisor, '.supx-announcement time'), /font-size:\s*10px/);
  assert.match(rule(supervisor, '.supx-student-card small'), /font-size:\s*10px/);
  assert.match(rule(supervisor, '.supx-panel-heading > button'), /font-size:\s*10px/);
  assert.match(rule(departmentHead, '.dh-timeline-copy span, .dh-timeline-copy time'), /font-size:\s*11px/);
  assert.match(liaison, /\.il-reference-stats-grid \.il-stat-label \{[^}]*font-size:\s*11px/);
  assert.match(liaison, /\.il-reference-stats-grid \.il-stat-label \{ right: 11px; bottom: 10px; left: 54px; font-size: 10px; \}/);
  assert.match(liaison, /\.il-reference-footer \{[^}]*font-size:\s*10px/);
  assert.match(liaison, /\.il-reference-footer \{[^}]*font-size:\s*9px; \}/);
});

test('Vazirmatn is the shared Persian font with Tahoma and Arial retained as fallbacks', () => {
  const appCss = readFileSync(path.join(src, 'App.css'), 'utf8');
  const globalCss = read('styles/global.css');
  assert.match(rule(appCss, ':root'), /font-family:\s*'Vazirmatn',\s*Tahoma,\s*Arial,\s*sans-serif/);
  assert.match(rule(globalCss, 'body'), /font-family:\s*'Vazirmatn',\s*system-ui,\s*sans-serif/);
});
