import test, { beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { studentProfileUpdatePayload } from '../src/lib/studentProfileForm.js';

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

test('blank optional profile numerics serialize safely before the authenticated update request', async () => {
  const profilePayload = studentProfileUpdatePayload({
    student_id: 'S-10',
    academic_group: 'گروه نمونه',
    admission_year: '',
    completed_credits: '',
  });
  let sentPayload;
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/student-profile');
    assert.equal(options.method, 'PUT');
    sentPayload = JSON.parse(options.body);
    return Response.json({ success: true, profile: sentPayload });
  };

  await api.updateStudentProfile(profilePayload);
  assert.equal(sentPayload.admission_year, null);
  assert.equal(sentPayload.completed_credits, 0);
  assert.equal(sentPayload.academic_group, 'گروه نمونه');
});

test('profile API exposes validation messages and field errors for the form to display', async () => {
  globalThis.fetch = async () => Response.json({
    message: 'اطلاعات ارسال‌شده معتبر نیست.',
    errors: { completed_credits: ['تعداد واحدها باید بین صفر و ۳۰۰ باشد.'] },
  }, { status: 422 });

  await assert.rejects(
    api.updateStudentProfile(studentProfileUpdatePayload({ academic_group: 'گروه نمونه' })),
    (error) => {
      assert.equal(error.status, 422);
      assert.equal(error.message, 'اطلاعات ارسال‌شده معتبر نیست.');
      assert.deepEqual(error.errors.completed_credits, ['تعداد واحدها باید بین صفر و ۳۰۰ باشد.']);
      return true;
    },
  );
});

test('new proposal submission posts the full authenticated proposal payload and returns its tracking record', async () => {
  const payload = {
    title: 'عنوان آزمایشی',
    short_description: 'خلاصه هدف',
    objectives: 'اهداف پروژه',
    project_description: 'شرح فارسی حداقل یکصد نویسه و چهار سطر در این مجموعهٔ آزمون.',
    methodology: 'روش اجرای پروژه',
    academic_semester: 1,
    academic_year: 1405,
    supervisor_id: 42,
    keywords: ['پژوهش', 'دانشجو', 'سامانه'],
  };
  const idempotencyKey = 'cf2b21d2-4728-4210-a54a-2321b76ab141';
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/proposals');
    assert.equal(options.method, 'POST');
    assert.equal(options.headers['Idempotency-Key'], idempotencyKey);
    assert.equal(options.headers.Authorization, 'Bearer student-session');
    assert.deepEqual(JSON.parse(options.body), payload);
    return Response.json({
      success: true,
      proposal: { id: 31, tracking_code: 'SP-ABC123DEF456', student_id: 7, supervisor_id: 42 },
    }, { status: 201 });
  };

  const result = await api.createProposal(payload, idempotencyKey);
  assert.equal(result.proposal.id, 31);
  assert.equal(result.proposal.tracking_code, 'SP-ABC123DEF456');
  assert.equal(result.proposal.supervisor_id, 42);
});

test('new proposal API refuses requests without an idempotency key', async () => {
  await assert.rejects(api.createProposal({ title: 'Needs a key' }), /شناسه امن ارسال پروپوزال/);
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
