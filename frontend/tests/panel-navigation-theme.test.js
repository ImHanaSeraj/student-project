import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', 'src');
const read = (file) => readFileSync(path.join(root, file), 'utf8');
const themeCss = read('styles/global.css');

const panelMenus = [
  {
    panel: 'student',
    selector: '.dashboard-shell .dash-nav > button:not(.selected)',
    focus: '.dashboard-shell .dash-nav > button:focus-visible',
    active: '.dashboard-shell .dash-nav button.selected',
    css: 'styles/dashboard-reference.css',
  },
  {
    panel: 'supervisor',
    selector: '.supx-shell .supx-navigation > .supx-nav-item:not(.active)',
    focus: '.supx-shell .supx-navigation > .supx-nav-item:focus-visible',
    active: '.supx-nav-item.active',
    css: 'styles/supervisor-dashboard-reference.css',
  },
  {
    panel: 'department head',
    selector: '.dh-shell .dh-navigation > .dh-nav-item:not(.active)',
    focus: '.dh-shell .dh-navigation > .dh-nav-item:focus-visible',
    active: '.dh-nav-item.active',
    css: 'styles/department-head-dashboard.css',
  },
  {
    panel: 'industry liaison',
    selector: '.industry-dashboard .il-navigation > .il-nav-item:not(.active)',
    focus: '.industry-dashboard .il-navigation > .il-nav-item:focus-visible',
    active: '.il-nav-item.active',
    css: 'styles/industry-liaison-dashboard.css',
  },
  {
    panel: 'system admin',
    selector: '.admin-shell .admin-navigation > button:not(.active)',
    focus: '.admin-shell .admin-navigation > button:focus-visible',
    active: '.admin-navigation button.active',
    css: 'styles/admin-dashboard.css',
  },
];

test('the app theme state updates the root theme attribute without a page reload', () => {
  const hook = read('hooks/useTheme.js');
  const app = read('App.jsx');
  const dashboard = read('components/Dashboard.jsx');

  assert.match(hook, /document\.documentElement\.setAttribute\('data-theme', theme\)/);
  assert.match(hook, /\}, \[theme\]\)/);
  assert.match(app, /<Dashboard\s+theme=\{theme\}\s+onThemeChange=\{setTheme\}/);
  assert.match(dashboard, /<AdminDashboard\s+\{\.\.\.props\}/);
  assert.match(dashboard, /<IndustryLiaisonDashboard\s+\{\.\.\.props\}/);
  assert.match(dashboard, /<SupervisorDashboard\s+\{\.\.\.props\}/);
  assert.match(dashboard, /<DepartmentHeadDashboard\s+\{\.\.\.props\}/);
});

test('all five panel menus have scoped light colors, keyboard focus states, and retain their active selectors', () => {
  for (const menu of panelMenus) {
    assert.ok(themeCss.includes(`:root[data-theme='light'] ${menu.selector}`), `${menu.panel} menu needs a light-mode rule`);
    assert.ok(themeCss.includes(menu.focus), `${menu.panel} menu needs a visible focus state`);
    assert.ok(read(menu.css).includes(menu.active), `${menu.panel} active style must remain in place`);
  }
  assert.match(themeCss, /--panel-nav-idle-background:\s*#f7fbf8/);
  assert.match(themeCss, /--panel-nav-hover-background:\s*#deefe5/);
  assert.match(themeCss, /--panel-nav-focus-ring:\s*#b6f2d2/);
});

test('multi-role selector action buttons have clear spacing and a dark-mode password button palette', () => {
  const dashboard = read('components/Dashboard.jsx');
  const css = read('styles/dashboard-reference.css');

  assert.match(dashboard, /className="role-selector-actions">[\s\S]*?className="role-selector-security"[\s\S]*?className="role-selector-logout"/);
  assert.match(css, /\.role-selector-actions\s*\{[^}]*gap:\s*12px/);
  assert.match(css, /\.role-selector-security\s*\{[^}]*background:\s*#dcefe1/);
  assert.match(css, /:root\[data-theme='dark'\] \.role-selector-security\s*\{[^}]*background:\s*#274b34/);
});

test('industry liaison group-management label stays unbroken without ellipsis truncation at responsive widths', () => {
  const component = read('components/IndustryLiaisonDashboard.jsx');
  const css = read('styles/industry-liaison-dashboard.css');

  assert.match(component, /label:\s*'مدیریت گروه‌های آموزشی'/);
  assert.match(css, /\.il-nav-item\s*\{[\s\S]*?white-space:\s*nowrap/);
  assert.match(css, /\.il-nav-item > span\s*\{[^}]*white-space:\s*nowrap/);
  assert.doesNotMatch(css, /\.il-nav-item > span\s*\{[^}]*text-overflow:\s*ellipsis/);
  assert.match(css, /@media\s*\(max-width:\s*1100px\)[\s\S]*?\.il-nav-item\s*\{[^}]*font-size:\s*10\.5px/);
  assert.match(css, /@media\s*\(max-width:\s*850px\)[\s\S]*?\.il-nav-item\s*\{[^}]*font-size:\s*12px/);
});
