import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import { clearActiveRolePreference, readActiveRolePreference, saveActiveRolePreference } from '../src/lib/activeRolePreference.js';
import { isDefinitiveAuthFailure, readCachedUser } from '../src/lib/sessionBootstrap.js';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../src');
const read = (file) => readFileSync(path.join(root, file), 'utf8');

function createStorage(initial = {}) {
  const values = new Map(Object.entries(initial));
  return {
    getItem: (key) => values.get(key) ?? null,
    setItem: (key, value) => values.set(key, String(value)),
    removeItem: (key) => values.delete(key),
  };
}

test('transient bootstrap errors preserve cached authenticated users; definitive auth failures do not', () => {
  const cached = { id: 27, roles: ['supervisor', 'department_head'] };
  const storage = createStorage({ student_project_user: JSON.stringify(cached) });

  assert.deepEqual(readCachedUser(storage), cached);
  assert.equal(isDefinitiveAuthFailure({ status: 500 }), false);
  assert.equal(isDefinitiveAuthFailure(new Error('network unavailable')), false);
  assert.equal(isDefinitiveAuthFailure({ status: 401 }), true);
  assert.equal(isDefinitiveAuthFailure({ data: { code: 'account_inactive' } }), true);
  assert.equal(readCachedUser(createStorage({ student_project_user: '{broken' })), null);
});

test('a selected assigned panel survives refresh per authenticated user and can be explicitly cleared', () => {
  const storage = createStorage();
  const user = { id: 27 };
  const roles = ['supervisor', 'department_head'];

  saveActiveRolePreference(storage, user, 'supervisor', roles);
  assert.equal(readActiveRolePreference(storage, user, roles), 'supervisor');
  assert.equal(readActiveRolePreference(storage, { id: 28 }, roles), null);
  assert.equal(readActiveRolePreference(storage, user, ['department_head']), null);
  saveActiveRolePreference(storage, user, 'admin', roles);
  assert.equal(readActiveRolePreference(storage, user, roles), 'supervisor');

  clearActiveRolePreference(storage, user);
  assert.equal(readActiveRolePreference(storage, user, roles), null);
});

test('bootstrap keeps the session on temporary failures and the dashboard restores an assigned role', () => {
  const app = read('App.jsx');
  const dashboard = read('components/Dashboard.jsx');
  const supervisor = read('components/SupervisorDashboard.jsx');
  const api = read('services/api.js');

  assert.match(app, /if \(isDefinitiveAuthFailure\(error\)\)[\s\S]*?readCachedUser\(localStorage\)/);
  assert.doesNotMatch(app, /catch \(error\) \{\s*if \(isMounted\) \{\s*localStorage\.removeItem\('student_project_token'\)/);
  assert.match(dashboard, /readActiveRolePreference\(rolePreferenceStorage, user, availableRoles\)/);
  assert.match(dashboard, /saveActiveRolePreference\(rolePreferenceStorage, user, role, availableRoles\)/);
  assert.match(supervisor, /onClick=\{loadProposals\}/);
  assert.match(supervisor, /useEffect\(\(\) => \{\s*loadProposals\(\);/);
  assert.match(api, /getSupervisorProposals\(\)[\s\S]*?cache: 'no-store'/);
});
