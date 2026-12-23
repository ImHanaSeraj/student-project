import test, { beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const localStore = new Map();
Object.defineProperty(globalThis, 'localStorage', {
  configurable: true,
  value: {
    getItem: (key) => localStore.get(key) ?? null,
    setItem: (key, value) => localStore.set(key, String(value)),
    removeItem: (key) => localStore.delete(key),
    clear: () => localStore.clear(),
  },
});

const api = await import('../src/services/api.js');

beforeEach(() => {
  localStorage.clear();
  localStorage.setItem('student_project_token', 'notification-session');
});

test('notification inbox uses the authenticated no-cache endpoint and marks a selected item read', async () => {
  const calls = [];
  globalThis.fetch = async (url, options) => {
    calls.push({ url, options });
    return Response.json({ success: true, unread_count: 3, notifications: [] });
  };

  assert.deepEqual(await api.getInternalNotifications(), { success: true, unread_count: 3, notifications: [] });
  assert.deepEqual(await api.markInternalNotificationRead(27), { success: true, unread_count: 3, notifications: [] });
  assert.deepEqual(calls.map(({ url, options }) => [url, options.method, options.cache, options.headers.Authorization]), [
    ['/api/notifications', 'GET', 'no-store', 'Bearer notification-session'],
    ['/api/notifications/27/read', 'POST', undefined, 'Bearer notification-session'],
  ]);
});

test('admin, department head, and industry liaison expose the shared inbox in their top bars', async () => {
  const dashboardCases = [
    ['AdminDashboard.jsx', /admin-topbar-actions"><InternalNotifications theme=\{theme\} \/>/],
    ['DepartmentHeadDashboard.jsx', /dh-topbar-tools">\s*<InternalNotifications theme=\{theme\} \/>/],
    ['IndustryLiaisonDashboard.jsx', /il-topbar-actions">\s*<InternalNotifications theme=\{theme\} \/>/],
  ];
  for (const [path, headerPattern] of dashboardCases) {
    const source = await readFile(new URL(`../src/components/${path}`, import.meta.url), 'utf8');
    assert.match(source, /import InternalNotifications from '\.\/InternalNotifications\.jsx';/, `${path} imports shared notifications`);
    assert.match(source, headerPattern, `${path} renders themed notifications in the header`);
  }
  const styles = await readFile(new URL('../src/components/internal-notifications.css', import.meta.url), 'utf8');
  const departmentHeadStyles = await readFile(new URL('../src/styles/department-head-dashboard.css', import.meta.url), 'utf8');
  const departmentHeadHeader = departmentHeadStyles.match(/\.dh-topbar\s*\{[^}]*\}/)?.[0] || '';
  assert.match(departmentHeadHeader, /overflow:\s*visible/);
  assert.match(departmentHeadHeader, /z-index:\s*10/);
  assert.match(styles, /\.internal-notifications-dark \.internal-notifications-popover/);
  assert.match(styles, /@media\(max-width:520px\)/);
});

test('all five role dashboards share the internal notification center and dark palette', async () => {
  const dashboardPaths = [
    'AdminDashboard.jsx', 'Dashboard.jsx', 'DepartmentHeadDashboard.jsx',
    'IndustryLiaisonDashboard.jsx', 'SupervisorDashboard.jsx',
  ];
  for (const path of dashboardPaths) {
    const source = await readFile(new URL(`../src/components/${path}`, import.meta.url), 'utf8');
    assert.match(source, /InternalNotifications/, `${path} should use the shared inbox`);
  }
  const component = await readFile(new URL('../src/components/InternalNotifications.jsx', import.meta.url), 'utf8');
  const styles = await readFile(new URL('../src/components/internal-notifications.css', import.meta.url), 'utf8');
  const supervisor = await readFile(new URL('../src/components/SupervisorDashboard.jsx', import.meta.url), 'utf8');
  const supervisorStyles = await readFile(new URL('../src/styles/supervisor-dashboard-reference.css', import.meta.url), 'utf8');
  assert.match(component, /unread_count/);
  assert.match(component, /readNotification/);
  assert.match(styles, /internal-notifications-dark/);
  assert.match(styles, /@media\(max-width:520px\)/);
  assert.match(supervisor, /<div className="supx-topbar-actions">\s*<InternalNotifications theme=\{theme\} refreshKey=\{notificationRefreshKey\} \/>\s*\{onThemeChange/);
  assert.match(supervisorStyles, /\.supx-topbar-actions > \.internal-notifications \{ flex: 0 0 auto;/);
  assert.match(supervisorStyles, /\.supx-dark \.supx-topbar-actions > \.internal-notifications \{ color: #e2f2e8;/);
  assert.match(supervisorStyles, /\.supx-topbar-actions > \.internal-notifications \.internal-notifications-trigger \{ flex-basis: 34px/);
});
