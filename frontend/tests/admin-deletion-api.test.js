import test, { beforeEach } from 'node:test';
import assert from 'node:assert/strict';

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
  value: { dispatchEvent: () => true },
});

const api = await import('../src/services/api.js');

beforeEach(() => {
  localStorage.clear();
});

test('admin user deletion uses the authenticated DELETE endpoint and returns safe-deletion details', async () => {
  localStorage.setItem('student_project_token', 'admin-token');
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/admin/users/17');
    assert.equal(options.method, 'DELETE');
    assert.equal(options.headers.Authorization, 'Bearer admin-token');
    return Response.json({ success: true, mode: 'deactivated', message: 'History retained.' });
  };

  assert.deepEqual(await api.deleteAdminUser(17), {
    success: true,
    mode: 'deactivated',
    message: 'History retained.',
  });
});

test('admin group deletion surfaces dependency conflicts from the API unchanged', async () => {
  localStorage.setItem('student_project_token', 'admin-token');
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/admin/groups/test-group-id');
    assert.equal(options.method, 'DELETE');
    return Response.json({
      success: false,
      message: 'Group still has dependencies.',
      references: { industry_liaison_links: 1 },
    }, { status: 409 });
  };

  await assert.rejects(
    api.deleteAdminGroup('test-group-id'),
    (error) => error.status === 409
      && error.data.references.industry_liaison_links === 1
      && error.message === 'Group still has dependencies.',
  );
});
