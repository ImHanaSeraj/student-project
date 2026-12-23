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
Object.defineProperty(globalThis, 'window', { configurable: true, value: { dispatchEvent: () => true } });

const api = await import('../src/services/api.js');

beforeEach(() => { localStorage.clear(); });

test('admin proposal list forwards filters and sends the current authenticated session', async () => {
  localStorage.setItem('student_project_token', 'admin-token');
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/admin/proposals?q=SP-123&status=approved&group_id=7&page=2&per_page=15');
    assert.equal(options.method, 'GET');
    assert.equal(options.headers.Authorization, 'Bearer admin-token');
    return Response.json({ success: true, proposals: [], pagination: { total: 0 } });
  };
  assert.equal((await api.getAdminProposals({ q: 'SP-123', status: 'approved', group_id: 7, page: 2, per_page: 15 })).pagination.total, 0);
});

test('admin list API serializes server-side sorting without discarding page and active filters', async () => {
  localStorage.setItem('student_project_token', 'admin-token');
  let call = 0;
  globalThis.fetch = async (url, options) => {
    call += 1;
    assert.equal(options.headers.Authorization, 'Bearer admin-token');
    if (call === 1) assert.equal(url, '/api/admin/proposals?status=approved&sort_by=student&sort_direction=desc&page=2&per_page=15');
    else assert.equal(url, '/api/admin/users?q=ali&role=student&sort_by=email&sort_direction=asc&page=3&per_page=12');
    return Response.json({ success: true, proposals: [], users: [], pagination: { current_page: 2, total: 0 } });
  };
  await api.getAdminProposals({ status: 'approved', sort_by: 'student', sort_direction: 'desc', page: 2, per_page: 15 });
  await api.getAdminUsers({ q: 'ali', role: 'student', sort_by: 'email', sort_direction: 'asc', page: 3, per_page: 12 });
});

test('admin proposal details and secure file download use proposal-scoped routes', async () => {
  localStorage.setItem('student_project_token', 'admin-token');
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/admin/proposals/14');
    assert.equal(options.headers.Authorization, 'Bearer admin-token');
    return Response.json({ success: true, proposal: { id: 14, approvals: [] } });
  };
  assert.equal((await api.getAdminProposal(14)).proposal.id, 14);

  let opened;
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/admin/proposals/14/files/22/download');
    assert.equal(options.headers.Authorization, 'Bearer admin-token');
    return new Response('authorized-file');
  };
  globalThis.URL.createObjectURL = () => 'blob:admin-file';
  globalThis.URL.revokeObjectURL = () => {};
  globalThis.document = {
    createElement: () => ({ click() { opened = true; }, remove() {} }),
    body: { appendChild() {} },
  };
  globalThis.window.setTimeout = (callback) => callback();
  await api.downloadAdminProposalFile(14, 22, 'review.pdf');
  assert.equal(opened, true);
});

test('admin report overview applies combined search, user, status, group and date filters', async () => {
  localStorage.setItem('student_project_token', 'admin-token');
  let call = 0;
  globalThis.fetch = async (url, options) => {
    call += 1;
    assert.equal(options.method, 'GET');
    assert.equal(options.cache, 'no-store');
    assert.equal(options.headers.Authorization, 'Bearer admin-token');
    if (call === 1) assert.equal(url, '/api/admin/reports?status=approved&group_id=2');
    else assert.equal(url, '/api/admin/reports?status=approved&group_id=2&from=2026-12-01&to=2026-12-31&user_id=17&q=reviewer');
    return Response.json({
      success: true,
      stats: { proposals: 1, review_actions: 1 },
      proposal_statuses: { approved: 1 },
      reviewer_performance: [{ user_id: 17, actions: 1 }],
    });
  };
  assert.equal((await api.getAdminReport({ status: 'approved', group_id: 2 })).stats.proposals, 1);
  assert.equal((await api.getAdminReport({ status: 'approved', group_id: 2, from: '2026-12-01', to: '2026-12-31', user_id: 17, q: 'reviewer' })).reviewer_performance[0].user_id, 17);
});

test('admin report export serializes filters and returns CSV as a blob', async () => {
  localStorage.setItem('student_project_token', 'admin-token');
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/admin/reports/export?status=submitted&group_id=3&from=2026-12-01&to=2026-12-31');
    assert.equal(options.headers.Accept, 'text/csv');
    assert.equal(options.headers.Authorization, 'Bearer admin-token');
    return new Response('tracking,title\nSP-1,Proposal', { headers: { 'Content-Type': 'text/csv' } });
  };
  const blob = await api.exportAdminReport({ status: 'submitted', group_id: 3, from: '2026-12-01', to: '2026-12-31' });
  assert.match(await blob.text(), /SP-1,Proposal/);
});

test('admin activity filters send Persian-calendar selections as standard Gregorian ISO dates', async () => {
  localStorage.setItem('student_project_token', 'admin-token');
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/admin/activity?from=2026-12-01&to=2026-12-31');
    assert.equal(options.method, 'GET');
    assert.equal(options.cache, 'no-store');
    assert.equal(options.headers.Authorization, 'Bearer admin-token');
    return Response.json({ success: true, activities: [], pagination: { total: 0 } });
  };
  assert.equal((await api.getAdminActivity({ from: '2026-12-01', to: '2026-12-31' })).pagination.total, 0);
});

test('admin settings read and update use protected API endpoints and payload', async () => {
  localStorage.setItem('student_project_token', 'admin-token');
  let call = 0;
  globalThis.fetch = async (url, options) => {
    call += 1;
    assert.equal(options.headers.Authorization, 'Bearer admin-token');
    if (call === 1) {
      assert.equal(url, '/api/admin/settings');
      assert.equal(options.method, 'GET');
      return Response.json({ success: true, settings: { site_name: 'Student Project' } });
    }
    assert.equal(url, '/api/admin/settings');
    assert.equal(options.method, 'PUT');
    assert.deepEqual(JSON.parse(options.body), { site_name: 'پروژه', support_email: 'help@example.test', support_phone: '', public_notice: '' });
    return Response.json({ success: true, settings: JSON.parse(options.body) });
  };
  assert.equal((await api.getAdminSettings()).settings.site_name, 'Student Project');
  assert.equal((await api.updateAdminSettings({ site_name: 'پروژه', support_email: 'help@example.test', support_phone: '', public_notice: '' })).settings.site_name, 'پروژه');
});
