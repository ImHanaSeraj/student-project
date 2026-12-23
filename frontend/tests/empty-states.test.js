import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { getEmptyListMessage, hasActiveFilters } from '../src/lib/emptyListMessage.js';

const source = (path) => readFile(new URL(`../src/${path}`, import.meta.url), 'utf8');

test('empty-list message distinguishes true zero, active filters, and an empty server page', () => {
  const messages = { empty: 'empty', filtered: 'filtered', pageEmpty: 'page' };
  assert.equal(getEmptyListMessage({ total: 0, filters: {}, ...messages }), 'empty');
  assert.equal(getEmptyListMessage({ total: 0, filters: { q: '   ' }, ...messages }), 'empty');
  assert.equal(getEmptyListMessage({ total: 0, filters: { q: 'unknown' }, ...messages }), 'filtered');
  assert.equal(getEmptyListMessage({ total: 0, filters: { status: 'approved' }, ...messages }), 'filtered');
  assert.equal(getEmptyListMessage({ total: 7, filters: {}, ...messages }), 'page');
  assert.equal(hasActiveFilters({ q: '', group: null, status: false }), false);
  assert.equal(hasActiveFilters({ q: '  Ali  ' }), true);
});

test('department-head real-empty and filtered-empty states use the same resolved message', async () => {
  const component = await source('components/DepartmentHeadDashboard.jsx');
  assert.match(component, /getEmptyListMessage\(\{\s*total: proposals\.length,\s*filters: \{ query: proposalSearch, status: proposalStatus \}/);
  assert.match(component, /visibleProposals\.length \? `\$\{visibleProposals\.length\} نتیجه از \$\{proposals\.length\} پروپوزال` : emptyMessage/);
  assert.match(component, /<EmptyState text=\{emptyMessage\} \/>/);
  assert.match(component, /پروپوزالی در صف بررسی نیست/);
  assert.match(component, /با جست‌وجو یا فیلتر فعلی نتیجه‌ای پیدا نشد/);
});

test('admin user and proposal empty states derive from server totals and active filters', async () => {
  const admin = await source('components/AdminDashboard.jsx');
  const proposals = await source('components/AdminProposalWorkspace.jsx');
  assert.match(admin, /total: userPagination\.total,[\s\S]*?filters: \{ search, roleFilter, groupFilter, statusFilter \}/);
  assert.match(admin, /usersRequestError \? null : <EmptyState icon=\{Users\} text=\{emptyMessage\}/);
  assert.match(proposals, /total: result\.pagination\.total,[\s\S]*?filters,[\s\S]*?empty: 'هنوز پروپوزالی/);
  assert.match(proposals, /listError \? null : <div className="admin-empty-state"><span><FileText/);
});

test('liaison staff count and empty message distinguish no staff from no filtered matches', async () => {
  const component = await source('components/IndustryLiaisonDashboard.jsx');
  assert.match(component, /const staffEmptyMessage = staff\.length === 0/);
  assert.match(component, /filteredStaff\.length \? `\$\{filteredStaff\.length\} عضو مطابق فیلتر` : staffEmptyMessage/);
  assert.match(component, /<EmptyState text=\{staffEmptyMessage\} \/>/);
  assert.match(component, /هنوز عضوی از کادر آموزشی در سامانه ثبت نشده است/);
  assert.match(component, /عضوی با این جست‌وجو یا فیلتر پیدا نشد/);
});

test('initial notification failure has retry and never falls through to the normal empty-inbox message', async () => {
  const component = await source('components/InternalNotifications.jsx');
  assert.match(component, /setInitialLoadFailed\(true\)/);
  assert.match(component, /initialLoadFailed \|\| \(error && items\.length === 0\) \? <div className="internal-notifications-initial-error" role="alert">[\s\S]*?onClick=\{refresh\}[\s\S]*?تلاش مجدد/);
  assert.match(component, /: items\.length === 0 \? <p className="internal-notifications-empty">اعلانی برای نمایش وجود ندارد/);
  assert.match(component, /setItems\(Array\.isArray\(result\.notifications\) \? result\.notifications : \[\]\)/);
  assert.doesNotMatch(component, /catch \(err\)[\s\S]*?setItems\(\[\]\)/);
});

test('admin list request errors preserve successful data, suppress false empty states, and expose retry', async () => {
  const admin = await source('components/AdminDashboard.jsx');
  const proposals = await source('components/AdminProposalWorkspace.jsx');
  for (const [component, rowsSetter, errorSetter, retryLabel] of [
    [admin, 'setUsers', 'setUsersRequestError', 'setUserRetryKey'],
    [admin, 'setActivities', 'setActivityRequestError', 'setActivityRetryKey'],
    [admin, 'setGroups', 'setGroupsRequestError', 'refreshGroups'],
    [proposals, 'setResult', 'setListError', 'setRetryKey'],
  ]) {
    assert.ok(component.includes(errorSetter), `${errorSetter} is tracked independently`);
    assert.ok(component.includes(retryLabel), `${retryLabel} supports a retry`);
    assert.doesNotMatch(component, new RegExp(`catch\\s*\\([^)]*\\)[^}]*${rowsSetter}\\(\\[\\]\\)`), `${rowsSetter} is not cleared on failure`);
  }
  assert.match(admin, /usersRequestError \? null : <EmptyState/);
  assert.match(admin, /groupsRequestError \? null : <EmptyState/);
  assert.match(admin, /activityRequestError \? null : <EmptyState/);
  assert.match(proposals, /listError \? null : <div className="admin-empty-state"/);
  assert.match(admin, /function RequestNotice\([\s\S]*?تلاش مجدد/);
});

test('admin charts explain zero-data cases while retaining the existing non-zero SVG rendering', async () => {
  const admin = await source('components/AdminDashboard.jsx');
  const styles = await source('styles/admin-dashboard.css');
  assert.match(admin, /!data\.length \|\| !\[\.\.\.proposals, \.\.\.users\]\.some\(\(value\) => value > 0\)/);
  assert.match(admin, /Object\.values\(values\)\.flat\(\)\.some\(\(value\) => value > 0\)/);
  assert.match(admin, /Number\(total\) === 0 \? <li className="admin-muted">در بازهٔ انتخاب‌شده پروپوزالی ثبت نشده است/);
  assert.match(admin, /<svg className="admin-activity-chart admin-report-trend-chart"/);
  assert.match(admin, /className="admin-status-donut"/);
  assert.match(styles, /\.admin-chart-empty/);
  assert.match(styles, /\.admin-dark \.admin-request-error/);
});
