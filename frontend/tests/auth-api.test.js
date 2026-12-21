import test, { beforeEach } from 'node:test';
import assert from 'node:assert/strict';

const events = [];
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
Object.defineProperty(globalThis, 'window', {
  configurable: true,
  value: { dispatchEvent: (event) => { events.push(event.type); return true; } },
});

const api = await import('../src/services/api.js');

beforeEach(() => {
  localStorage.clear();
  events.length = 0;
});

test('login stores the authoritative user payload and Sanctum token', async () => {
  const serverUser = { id: 12, name: 'Backend Name', email: 'multi@example.test', roles: ['admin', 'supervisor'] };
  globalThis.fetch = async (_url, options) => {
    assert.equal(options.method, 'POST');
    assert.deepEqual(JSON.parse(options.body), { email: 'multi@example.test', password: 'secure' });
    return Response.json({ success: true, user: serverUser, token: 'sanctum-token' });
  };

  const result = await api.login('Multi@Example.Test', 'secure');
  assert.deepEqual(result.user, serverUser);
  assert.equal(localStorage.getItem('student_project_token'), 'sanctum-token');
  assert.deepEqual(JSON.parse(localStorage.getItem('student_project_user')), serverUser);
});

test('current-user data comes from the authenticated backend response, including all assigned roles', async () => {
  localStorage.setItem('student_project_token', 'current-token');
  const backendUser = { id: 42, name: 'Fresh Name', email: 'fresh@example.test', role: 'student', roles: ['student', 'supervisor'] };
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/user');
    assert.equal(options.method, 'GET');
    assert.equal(options.cache, 'no-store');
    assert.equal(options.headers.Authorization, 'Bearer current-token');
    return Response.json({ success: true, user: backendUser });
  };

  const result = await api.getCurrentUser();
  assert.deepEqual(result.user, backendUser);
});

test('successful logout revokes by calling the authenticated endpoint and clears session state', async () => {
  localStorage.setItem('student_project_token', 'token-to-revoke');
  localStorage.setItem('student_project_user', JSON.stringify({ name: 'Old user' }));
  globalThis.fetch = async (_url, options) => {
    assert.equal(options.headers.Authorization, 'Bearer token-to-revoke');
    return Response.json({ success: true });
  };

  await api.logout();
  assert.equal(localStorage.getItem('student_project_token'), null);
  assert.equal(localStorage.getItem('student_project_user'), null);
  assert.ok(events.includes('student-project:auth-expired'));
});

test('logout clears both local session keys even when the server request fails', async () => {
  localStorage.setItem('student_project_token', 'token-to-revoke');
  localStorage.setItem('student_project_user', JSON.stringify({ name: 'Old user' }));
  globalThis.fetch = async (_url, options) => {
    assert.equal(options.method, 'POST');
    assert.equal(options.headers.Authorization, 'Bearer token-to-revoke');
    return Response.json({ message: 'Unauthorized' }, { status: 401 });
  };

  await assert.rejects(api.logout());
  assert.equal(localStorage.getItem('student_project_token'), null);
  assert.equal(localStorage.getItem('student_project_user'), null);
  assert.ok(events.includes('student-project:auth-expired'));
});

test('an expired or inactive session clears local state and notifies the application', async () => {
  localStorage.setItem('student_project_token', 'expired');
  localStorage.setItem('student_project_user', JSON.stringify({ name: 'Stale user' }));
  globalThis.fetch = async () => Response.json({ code: 'account_inactive', message: 'Inactive' }, { status: 403 });

  await assert.rejects(api.getCurrentUser(), (error) => error.status === 403);
  assert.equal(localStorage.getItem('student_project_token'), null);
  assert.equal(localStorage.getItem('student_project_user'), null);
  assert.ok(events.includes('student-project:auth-expired'));
});

test('password change uses the authenticated endpoint and submits confirmation', async () => {
  localStorage.setItem('student_project_token', 'active-token');
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/change-password');
    assert.equal(options.method, 'PUT');
    assert.equal(options.headers.Authorization, 'Bearer active-token');
    assert.deepEqual(JSON.parse(options.body), {
      current_password: 'old',
      password: 'New-Secure-Password-72!',
      password_confirmation: 'New-Secure-Password-72!',
    });
    return Response.json({ success: true, reauthenticate: true });
  };

  const result = await api.changePassword({
    current_password: 'old',
    password: 'New-Secure-Password-72!',
    password_confirmation: 'New-Secure-Password-72!',
  });
  assert.equal(result.reauthenticate, true);
});

test('password recovery and reset call public backend endpoints with normalized email', async () => {
  const calls = [];
  globalThis.fetch = async (url, options) => {
    calls.push({ url, body: JSON.parse(options.body) });
    return Response.json({ success: true, message: 'Generic response' });
  };

  await api.requestPasswordReset('Person@Example.Test');
  await api.resetPassword({
    token: 'one-time-reset-token',
    email: 'Person@Example.Test',
    password: 'New-Secure-Password-72!',
    password_confirmation: 'New-Secure-Password-72!',
  });

  assert.deepEqual(calls, [
    { url: '/api/forgot-password', body: { email: 'person@example.test' } },
    { url: '/api/reset-password', body: {
      token: 'one-time-reset-token',
      email: 'person@example.test',
      password: 'New-Secure-Password-72!',
      password_confirmation: 'New-Secure-Password-72!',
    } },
  ]);
});
