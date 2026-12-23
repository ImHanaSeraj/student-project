import test from 'node:test';
import assert from 'node:assert/strict';
import { compareListValues, filterListByText, filterProposalRecords, filterStaffRecords, getAdministrativeStatus, normalizeSearchText, sortList } from '../src/lib/dataListControls.js';

test('search normalizes whitespace, Unicode and Persian text before matching multiple fields', () => {
  assert.equal(normalizeSearchText('  پروژهٔ  '), 'پروژهٔ');
  assert.deepEqual(
    filterListByText([
      { title: 'سامانهٔ آموزشی', tracking_code: 'SP-240' },
      { title: 'پژوهش دیگر', tracking_code: 'SP-241' },
    ], ' SP-240 ', (item) => [item.title, item.tracking_code]).map((item) => item.tracking_code),
    ['SP-240'],
  );
});

test('proposal filtering combines Persian-aware title, student and tracking searches with exact status', () => {
  const proposals = [
    { id: 1, title: 'درگاه هوشمند', tracking_code: 'SP-001', student: { name: 'سارا' }, status: 'submitted' },
    { id: 2, title: 'پژوهش انرژی', tracking_code: 'SP-002', student: { name: 'علی رضایی' }, status: 'supervisor_review' },
  ];

  assert.deepEqual(filterProposalRecords(proposals, { query: 'SP-002' }).map(({ id }) => id), [2]);
  assert.deepEqual(filterProposalRecords(proposals, { query: 'سارا', status: 'submitted' }).map(({ id }) => id), [1]);
  assert.deepEqual(filterProposalRecords(proposals, { query: 'سارا', status: 'approved' }), []);
});

test('liaison staff filters search both identity fields and combine role and active status', () => {
  const staff = [
    { id: 1, name: 'علی رضایی', email: 'ali@example.test', roles: ['supervisor'], is_active: true },
    { id: 2, name: 'علی احمدی', email: 'ahmadi@example.test', roles: ['department_head'], is_active: false },
    { id: 3, name: 'مینا', email: 'mina@example.test', roles: ['supervisor'], is_active: false },
  ];
  const getRoles = (member) => member.roles;

  assert.deepEqual(filterStaffRecords(staff, { query: 'ALI@EXAMPLE', getRoles }).map(({ id }) => id), [1]);
  assert.deepEqual(filterStaffRecords(staff, { query: 'علی', role: 'supervisor', status: 'active', getRoles }).map(({ id }) => id), [1]);
  assert.deepEqual(filterStaffRecords(staff, { role: 'supervisor', status: 'inactive', getRoles }).map(({ id }) => id), [3]);
});

test('liaison tracking status resolves the latest persisted administrative event, not final result', () => {
  const records = [
    { id: 1, title: 'پرونده الف', student: { name: 'سارا' }, industry_events: [{ administrative_status: 'in_progress' }, { event_type: 'final_result', result_status: 'successful' }] },
    { id: 2, title: 'پرونده ب', student: { name: 'علی' }, industry_events: [{ administrative_status: 'awaiting_response' }, { administrative_status: 'closed' }] },
    { id: 3, title: 'پرونده پ', student: { name: 'مینا' }, industry_events: [] },
  ];

  assert.equal(getAdministrativeStatus(records[0]), 'in_progress');
  assert.equal(getAdministrativeStatus(records[1]), 'closed');
  assert.equal(getAdministrativeStatus(records[2]), 'referred');
  assert.deepEqual(filterProposalRecords(records, { status: 'in_progress', getStatus: getAdministrativeStatus }).map(({ id }) => id), [1]);
  assert.deepEqual(filterProposalRecords(records, { query: 'علی', status: 'closed', getStatus: getAdministrativeStatus }).map(({ id }) => id), [2]);
});

test('sorting handles direction, null values, equal keys and stable IDs', () => {
  const rows = [
    { id: 4, name: 'B', date: '2026-01-02' },
    { id: 3, name: 'A', date: null },
    { id: 1, name: 'A', date: '2026-01-01' },
    { id: 2, name: 'A', date: '2026-01-01' },
  ];
  assert.deepEqual(sortList(rows, { direction: 'asc', getValue: (row) => row.name }).map((row) => row.id), [1, 2, 3, 4]);
  assert.deepEqual(sortList(rows, { direction: 'desc', getValue: (row) => row.date }).map((row) => row.id), [4, 1, 2, 3]);
  assert.equal(compareListValues(9, 2), 7);
});

test('student proposal search, status filter, and recent-first sort stay scoped to the student workspace', async () => {
  const source = await import('node:fs/promises');
  const component = await source.readFile(new URL('../src/components/MyProposals.jsx', import.meta.url), 'utf8');
  const dashboard = await source.readFile(new URL('../src/components/Dashboard.jsx', import.meta.url), 'utf8');
  const helpers = await source.readFile(new URL('../src/lib/dataListControls.js', import.meta.url), 'utf8');
  assert.match(component, /filterProposalRecords\(proposals, \{ query: searchQuery/);
  assert.match(helpers, /proposal\.tracking_code/);
  assert.match(component, /setStatusFilter/);
  assert.match(component, /direction: 'desc'/);
  assert.match(component, /با جست‌وجو یا فیلتر فعلی نتیجه‌ای پیدا نشد/);
  assert.doesNotMatch(dashboard, /جستجو در سامانه/);
});
