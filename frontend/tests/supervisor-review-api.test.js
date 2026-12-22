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

const api = await import('../src/services/api.js');

beforeEach(() => {
  localStorage.clear();
  localStorage.setItem('student_project_token', 'supervisor-session');
});

test('supervisor dashboard fetches the scoped proposal endpoint without caching', async () => {
  const payload = { success: true, proposals: [], reviewHistory: [], revisionRequests: [] };
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/supervisor/proposals');
    assert.equal(options.method, 'GET');
    assert.equal(options.cache, 'no-store');
    assert.equal(options.headers.Authorization, 'Bearer supervisor-session');
    return Response.json(payload);
  };

  assert.deepEqual(await api.getSupervisorProposals(), payload);
});

test('supervisor attachment download uses authenticated proposal-file route and returns the blob', async () => {
  const expected = new Blob(['file contents']);
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/proposals/17/files/4/download');
    assert.equal(options.headers.Authorization, 'Bearer supervisor-session');
    assert.equal(options.headers.Accept, 'application/octet-stream');
    return new Response(expected, { status: 200 });
  };

  const blob = await api.downloadSupervisorProposalFile(17, 4);
  assert.equal(await blob.text(), 'file contents');
});

test('supervisor file download surfaces a readable API error', async () => {
  globalThis.fetch = async () => Response.json({ message: 'Assigned supervisor only.' }, { status: 404 });
  await assert.rejects(api.downloadSupervisorProposalFile(17, 4), /Assigned supervisor only/);
});
