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
const source = async (path) => readFile(new URL(`../src/${path}`, import.meta.url), 'utf8');

beforeEach(() => {
  localStorage.clear();
  localStorage.setItem('student_project_token', 'loading-session');
});

test('API timeout is distinct, aborts fetch, and its timer is cleaned after success', async () => {
  let signal;
  globalThis.fetch = (_url, options) => {
    signal = options.signal;
    return new Promise((_resolve, reject) => {
      signal.addEventListener('abort', () => reject(new DOMException('aborted', 'AbortError')), { once: true });
    });
  };

  await assert.rejects(api.getInternalNotifications({ timeoutMs: 8 }), (error) => {
    assert.equal(error.name, 'ApiTimeoutError');
    assert.equal(error.code, 'ETIMEDOUT');
    assert.match(error.message, /زمان مجاز/);
    return true;
  });
  assert.equal(signal.aborted, true);

  globalThis.fetch = async (_url, options) => {
    signal = options.signal;
    return Response.json({ notifications: [], unread_count: 0 });
  };
  await api.getInternalNotifications({ timeoutMs: 30 });
  await new Promise((resolve) => setTimeout(resolve, 40));
  assert.equal(signal.aborted, false, 'successful request cleared its timeout');
});

test('caller AbortSignal is forwarded and reported separately from network failure', async () => {
  const controller = new AbortController();
  let signal;
  globalThis.fetch = (_url, options) => {
    signal = options.signal;
    return new Promise((_resolve, reject) => {
      if (signal.aborted) reject(new DOMException('aborted', 'AbortError'));
      else signal.addEventListener('abort', () => reject(new DOMException('aborted', 'AbortError')), { once: true });
    });
  };
  const request = api.getInternalNotifications({ signal: controller.signal });
  controller.abort();
  await assert.rejects(request, (error) => error.name === 'ApiAbortError' && api.isApiAbortError(error));
  assert.equal(signal.aborted, true);
});

test('authenticated student file download observes AbortSignal and download timeout policy', async () => {
  let optionsSeen;
  globalThis.fetch = (_url, options) => {
    optionsSeen = options;
    return new Promise((_resolve, reject) => options.signal.addEventListener('abort', () => reject(new DOMException('aborted', 'AbortError')), { once: true }));
  };
  await assert.rejects(api.downloadStudentProposalFile(2, 7, 'attachment.pdf', { timeoutMs: 8 }), (error) => error.name === 'ApiTimeoutError');
  assert.equal(optionsSeen.signal.aborted, true);
});

test('request timeout cleanup and component loading states settle in finally blocks', async () => {
  const apiSource = await source('services/api.js');
  assert.match(apiSource, /DEFAULT_REQUEST_TIMEOUT_MS = 30_000/);
  assert.match(apiSource, /finally \{\s*guard\.cleanup\(\)/);
  const proposals = await source('components/MyProposals.jsx');
  assert.match(proposals, /finally \{\s*setLoading\(false\)/);
  assert.match(proposals, /finally \{\s*downloadingFileIdsRef\.current\.delete\(fileId\)/);
  const industry = await source('components/IndustryLiaisonDashboard.jsx');
  const eventHandler = industry.slice(industry.indexOf('const handleRecordTrackingEvent'), industry.indexOf('// افزودن گروه آموزشی جدید'));
  assert.match(eventHandler, /finally \{\s*setTrackingSaving\(false\)/);
});

test('academic proposal download buttons use per-file duplicate guards and always clear busy state', async () => {
  for (const path of ['components/SupervisorDashboard.jsx', 'components/DepartmentHeadDashboard.jsx', 'components/MyProposals.jsx']) {
    const component = await source(path);
    assert.match(component, /downloadingFileIdsRef\.current\.has\(fileId\)/, `${path} rejects repeated click for the same file`);
    assert.match(component, /finally\s*\{\s*downloadingFileIdsRef\.current\.delete\(fileId\)/, `${path} clears its busy guard in finally`);
    assert.match(component, /disabled=\{downloadingFileIds\.has\(String\(file\.id\)\)\}/, `${path} disables only that file button`);
    assert.match(component, /aria-busy=\{downloadingFileIds\.has\(String\(file\.id\)\)\}/);
  }
});

test('admin, settings, and industry event form controls are disabled while their own save is pending', async () => {
  const admin = await source('components/AdminDashboard.jsx');
  const userModal = admin.slice(admin.indexOf('function UserModal('), admin.indexOf('function GroupModal('));
  const groupModal = admin.slice(admin.indexOf('function GroupModal('));
  assert.match(userModal, /value=\{form\.email\} disabled=\{saving\}/);
  assert.match(userModal, /disabled=\{saving \|\| blocked\}/);
  assert.match(groupModal, /value=\{form\.name\} disabled=\{saving\}/);

  const settings = await source('components/AdminSettingsPanel.jsx');
  assert.match(settings, /value=\{values\.site_name\} disabled=\{saving\}/);
  assert.match(settings, /value=\{values\.public_notice\} disabled=\{saving\}/);

  const industry = await source('components/IndustryLiaisonDashboard.jsx');
  const eventForm = industry.slice(industry.indexOf('<form className="il-tracking-form"'), industry.indexOf('</form>', industry.indexOf('<form className="il-tracking-form"')));
  assert.match(eventForm, /<select disabled=\{trackingSaving\}/);
  assert.match(eventForm, /<textarea disabled=\{trackingSaving\}/);
  assert.match(eventForm, /disabled=\{trackingSaving\} required value=\{trackingTime\}/);
  assert.match(eventForm, /PersianDatePicker[\s\S]*?disabled=\{trackingSaving\}/);
  assert.match(eventForm, /disabled=\{trackingSaving\}>\{trackingSaving \?/);
});

test('notification refresh is separate from first load, deduplicated, cancellable, and preserves stale rows on failure', async () => {
  const component = await source('components/InternalNotifications.jsx');
  assert.match(component, /const \[initialLoading, setInitialLoading\]/);
  assert.match(component, /const \[refreshing, setRefreshing\]/);
  assert.match(component, /if \(refreshInFlight\.current\) return/);
  assert.match(component, /getInternalNotifications\(\{ signal: controller\.signal \}\)/);
  assert.match(component, /if \(mounted\.current && !isApiAbortError\(err\)\) \{\s*setError/);
  assert.match(component, /if \(isInitial\) setInitialLoadFailed\(true\)/);
  assert.match(component, /role="status" aria-live="polite">\s*<LoaderCircle[^>]*\/?>\s* در حال به‌روزرسانی اعلان‌ها/);
  assert.match(component, /items\.length === 0 \? <p/);
  assert.doesNotMatch(component, /catch \(err\)[\s\S]*?setItems\(\[\]\)/);
});
