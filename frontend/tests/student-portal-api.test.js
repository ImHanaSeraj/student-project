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
  localStorage.setItem('student_project_token', 'student-session');
});

test('student profile get and update use the authenticated API and preserve every profile field', async () => {
  const profile = {
    student_id: 'S-9', academic_group: 'مهندسی حرفه ای نرم افزار', semester_of_entry: '1403-1',
    field_of_study: 'مهندسی نرم افزار', specialization: 'هوش مصنوعی', degree_level: 'bachelor',
    education_system: 'day', admission_year: 1403, completed_credits: 55,
    postal_address: 'تهران', landline: '02112345678', mobile: '09121234567',
  };
  const calls = [];
  globalThis.fetch = async (url, options) => {
    calls.push({ url, options });
    return Response.json({ success: true, profile });
  };

  assert.deepEqual(await api.getStudentProfile(), { success: true, profile });
  assert.deepEqual(await api.updateStudentProfile(profile), { success: true, profile });
  assert.deepEqual(calls.map(({ url, options }) => [url, options.method, options.headers.Authorization]), [
    ['/api/student-profile', 'GET', 'Bearer student-session'],
    ['/api/student-profile', 'PUT', 'Bearer student-session'],
  ]);
  assert.deepEqual(JSON.parse(calls[1].options.body), profile);
});

test('revision submission updates the same proposal through its owner-authenticated PUT endpoint', async () => {
  const proposalData = { title: 'Corrected title', keywords: ['one', 'two', 'three'] };
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/proposals/17');
    assert.equal(options.method, 'PUT');
    assert.equal(options.headers.Authorization, 'Bearer student-session');
    assert.deepEqual(JSON.parse(options.body), proposalData);
    return Response.json({ success: true, proposal: { id: 17, status: 'supervisor_review' } });
  };

  const response = await api.updateProposal(17, proposalData);
  assert.equal(response.proposal.id, 17);
  assert.equal(response.proposal.status, 'supervisor_review');
});

test('proposal file upload sends multipart data with authorization and no forced JSON content type', async () => {
  const uploaded = new File(['pdf-bytes'], 'proposal.pdf', { type: 'application/pdf' });
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/proposals/17/files');
    assert.equal(options.method, 'POST');
    assert.equal(options.headers.Authorization, 'Bearer student-session');
    assert.equal(options.headers['Content-Type'], undefined);
    assert.ok(options.body instanceof FormData);
    assert.equal(options.body.get('file').name, 'proposal.pdf');
    assert.equal(options.body.get('file_type'), 'attachment');
    return Response.json({ success: true, file: { id: 8, original_name: 'proposal.pdf' } }, { status: 201 });
  };

  const result = await api.uploadStudentProposalFile(17, uploaded);
  assert.equal(result.file.id, 8);
});
