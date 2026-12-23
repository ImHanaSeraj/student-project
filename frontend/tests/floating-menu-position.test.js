import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import { calculateFloatingMenuPosition } from '../src/lib/floatingMenuPosition.js';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../src');
const read = (file) => readFileSync(path.join(root, file), 'utf8');

const menuSize = { height: 132 };

test('supervisor role menu remains inside desktop viewport widths and keeps edge spacing', () => {
  for (const width of [1024, 1280, 1366, 1920]) {
    const position = calculateFloatingMenuPosition({
      anchor: { left: 10, right: 66, top: 42, bottom: 92 },
      menu: menuSize,
      viewport: { width, height: 900 },
    });

    assert.ok(position.left >= 12, `left edge at ${width}px`);
    assert.ok(position.left + position.width <= width - 12, `right edge at ${width}px`);
    assert.ok(position.top >= 12, `top edge at ${width}px`);
    assert.ok(position.top + menuSize.height <= 900 - 12, `bottom edge at ${width}px`);
    assert.equal(position.top, 102, 'menu keeps a 10px gap below its trigger');
  }
});

test('floating role menu flips up when needed and fits narrow viewports without horizontal overflow', () => {
  const narrow = calculateFloatingMenuPosition({
    anchor: { left: 2, right: 42, top: 280, bottom: 320 },
    menu: { height: 220 },
    viewport: { width: 320, height: 360 },
  });
  assert.ok(narrow.left >= 12);
  assert.ok(narrow.left + narrow.width <= 320 - 12);
  assert.ok(narrow.top >= 12);
  assert.ok(narrow.top + 220 <= 360 - 12);
  assert.ok(narrow.top < 280, 'menu flips above its trigger when there is not enough room below');
});

test('supervisor menu uses a body portal and recalculates on resize and scrolling', () => {
  const supervisor = read('components/SupervisorDashboard.jsx');
  const css = read('styles/supervisor-dashboard-reference.css');

  assert.match(supervisor, /createPortal\([\s\S]*?document\.body/);
  assert.match(supervisor, /aria-expanded=\{userMenuOpen\}/);
  assert.match(supervisor, /calculateFloatingMenuPosition/);
  assert.match(supervisor, /addEventListener\('resize', updateUserMenuPosition\)/);
  assert.match(supervisor, /addEventListener\('scroll', updateUserMenuPosition, true\)/);
  assert.match(css, /\.supx-user-dropdown\s*\{[^}]*position:\s*fixed/);
  assert.match(css, /\.supx-user-dropdown\s*\{[^}]*box-sizing:\s*border-box/);
  assert.match(css, /\.supx-user-dropdown\s*\{[^}]*z-index:\s*1000/);
  assert.match(css, /\.supx-user-dropdown\.supx-user-menu-dark\s*\{[^}]*--sx-card:\s*#1a2a22/);
});

test('department-head multi-role switch remains in the sidebar action area for both themes', () => {
  const departmentHead = read('components/DepartmentHeadDashboard.jsx');
  const css = read('styles/department-head-dashboard.css');

  assert.match(departmentHead, /className="dh-sidebar-footer"[\s\S]*?className="dh-change-role" onClick=\{onChangeRole\}/);
  assert.match(css, /\.dh-sidebar-footer\s*\{[^}]*display:\s*flex/);
  assert.match(css, /\.dh-dark \.dh-sidebar\s*\{/);
});
