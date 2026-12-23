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
  localStorage.setItem('student_project_token', 'optional-session');
});

test('public proposal tracking uses the entered code and returns only API data', async () => {
  const tracked = { tracking_code: 'SP-AB12CD34EF56', status: 'department_review' };
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/proposals/track/SP-AB12CD34EF56');
    assert.equal(options.method, 'GET');
    assert.equal(options.cache, 'no-store');
    assert.equal(options.headers.Authorization, undefined);
    return Response.json({ success: true, tracking: tracked });
  };

  assert.deepEqual(await api.getProposalTracking('  sp-ab12cd34ef56  '), {
    success: true,
    tracking: tracked,
  });
});

test('proposal tracking refuses malformed and empty codes without making a request', async () => {
  globalThis.fetch = async () => { throw new Error('fetch should not be called'); };
  await assert.rejects(api.getProposalTracking('  '), /کد رهگیری/);
  await assert.rejects(api.getProposalTracking('SP-not-a-valid-code'), /کد رهگیری/);
});
