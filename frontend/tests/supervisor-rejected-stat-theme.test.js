import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', 'src');
const read = (file) => readFileSync(path.join(root, file), 'utf8');
const css = read('styles/supervisor-dashboard-reference.css');
const dashboard = read('components/SupervisorDashboard.jsx');

test('supervisor final-rejection stat has a dedicated light palette and preserves its status meaning', () => {
  assert.match(dashboard, /label: 'رد نهایی', icon: XCircle, tone: 'red'/);
  assert.match(dashboard, /supx-stat-\$\{tone\}/);
  assert.match(css, /\.supx-stat-red\s*\{[^}]*background:\s*#ffe2e2;[^}]*border-color:\s*var\(--sx-border\)/);
  assert.match(css, /\.supx-stat-red \.supx-stat-icon\s*\{\s*color:\s*#fff;\s*background:\s*#b83337/);
  assert.match(css, /\.supx-stat-red i\s*\{\s*background:\s*#b83337/);
  assert.match(css, /:root\[data-theme='light'\] \.supx-shell \.supx-stat-red::after/);
});

test('supervisor final-rejection stat uses a legible, semantically red palette in dark mode', () => {
  assert.match(css, /\.supx-dark \.supx-stat-red\s*\{\s*border-color:\s*#842b2b;\s*background:\s*#482b2b/);
  assert.match(css, /\.supx-dark \.supx-stat-red > strong, \.supx-dark \.supx-stat-red \.supx-stat-label\s*\{\s*color:\s*#ffdede/);
  assert.match(css, /\.supx-dark \.supx-stat-red \.supx-stat-icon\s*\{\s*color:\s*#ffdede;\s*background:\s*#842b2b/);
  assert.match(css, /\.supx-dark \.supx-stat-red::after/);
  assert.match(dashboard, /theme === 'dark' \? 'supx-dark' : ''/);
});
