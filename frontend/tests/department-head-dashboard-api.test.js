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
  localStorage.setItem('student_project_token', 'department-head-session');
});

test('department-head dashboard reads group-scoped data from its authenticated API endpoint', async () => {
  const payload = { success: true, academic_group: 'مهندسی حرفه ای نرم افزار', proposals: [], reviewHistory: [] };
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/department-head/proposals');
    assert.equal(options.method, 'GET');
    assert.equal(options.headers.Authorization, 'Bearer department-head-session');
    return Response.json(payload);
  };

  assert.deepEqual(await api.getDepartmentHeadProposals(), payload);
});

test('department-head decisions send the selected outcome and comments to the review endpoint', async () => {
  const review = { decision: 'revision_requested', comments: 'Please clarify the implementation plan.' };
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/proposals/23/department-review');
    assert.equal(options.method, 'POST');
    assert.equal(options.headers.Authorization, 'Bearer department-head-session');
    assert.deepEqual(JSON.parse(options.body), review);
    return Response.json({ success: true, proposal: { id: 23, status: 'revision_requested' } });
  };

  assert.deepEqual(await api.reviewProposalByDepartmentHead(23, review), {
    success: true,
    proposal: { id: 23, status: 'revision_requested' },
  });
});

test('department-head file download uses the authenticated scoped file route', async () => {
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/proposals/23/files/8/download');
    assert.equal(options.headers.Authorization, 'Bearer department-head-session');
    return new Response(new Blob(['proposal attachment']));
  };

  const blob = await api.downloadDepartmentProposalFile(23, 8);
  assert.equal(await blob.text(), 'proposal attachment');
});
