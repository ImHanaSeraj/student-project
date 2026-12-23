import test from 'node:test';
import assert from 'node:assert/strict';
import { compareListValues, filterListByText, normalizeSearchText, sortList } from '../src/lib/dataListControls.js';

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
  assert.match(component, /filterListByText\(proposals, searchQuery/);
  assert.match(component, /proposal\.tracking_code/);
  assert.match(component, /setStatusFilter/);
  assert.match(component, /direction: 'desc'/);
  assert.match(component, /با جست‌وجو یا فیلتر فعلی نتیجه‌ای پیدا نشد/);
  assert.doesNotMatch(dashboard, /جستجو در سامانه/);
});
