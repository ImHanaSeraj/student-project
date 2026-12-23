import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const dashboard = readFileSync(new URL('../src/components/AdminDashboard.jsx', import.meta.url), 'utf8');
const proposalWorkspace = readFileSync(new URL('../src/components/AdminProposalWorkspace.jsx', import.meta.url), 'utf8');
const settingsPanel = readFileSync(new URL('../src/components/AdminSettingsPanel.jsx', import.meta.url), 'utf8');
const css = readFileSync(new URL('../src/styles/admin-dashboard.css', import.meta.url), 'utf8');

test('admin navigation exposes proposal oversight, reports, activity and general settings', () => {
  for (const page of ["id: 'proposals'", "id: 'reports'", "id: 'activity'", "id: 'settings'"]) assert.ok(dashboard.includes(page), `Missing navigation entry ${page}`);
  assert.match(dashboard, /<AdminProposalWorkspace groups=\{groups\} \/>/);
  assert.match(dashboard, /<AdminSettingsPanel onNotice=\{setNotice\} \/>/);
  assert.match(dashboard, /getAdminReport\(reportFilters\)/);
  assert.match(dashboard, /exportAdminReport\(reportFilters\)/);
  assert.match(dashboard, /reportFilters\.q/);
  assert.match(dashboard, /reportFilters\.user_id/);
  assert.match(dashboard, /reviewer_performance/);
  assert.match(dashboard, /liaison_performance/);
  assert.match(dashboard, /group_breakdown/);
  assert.match(dashboard, /ReportTrendChart/);
  assert.match(dashboard, /reportStats\.proposals/);
  assert.match(dashboard, /reportStats\.review_actions/);
  assert.match(dashboard, /reportStats\.liaison_follow_ups/);
  assert.match(css, /\.admin-report-table/);
  assert.match(css, /\.admin-report-trend-line/);
  assert.match(css, /\.admin-dark \.admin-report-state-count/);
});

test('admin report range filters use the Persian calendar and keep ordered Gregorian ISO API values', () => {
  assert.match(dashboard, /import PersianDatePicker from '\.\/PersianDatePicker\.jsx'/);
  assert.match(dashboard, /className="admin-report-date">از تاریخ<PersianDatePicker id="admin-report-from" calendarClassName="admin-report-calendar"/);
  assert.match(dashboard, /className="admin-report-date">تا تاریخ<PersianDatePicker id="admin-report-to" calendarClassName="admin-report-calendar" value=\{reportFilters\.to\} min=\{reportFilters\.from\}/);
  assert.match(dashboard, /reportFilters\.to < value\) setReportFilter\('to', ''\)/);
  assert.match(css, /\.admin-report-date \.persian-date-trigger/);
  assert.match(css, /\.admin-report-calendar/);
  assert.match(css, /\.admin-shell\.admin-dark \.persian-calendar\.admin-report-calendar/);
  assert.match(dashboard, /id="admin-activity-from" calendarClassName="admin-report-calendar"/);
  assert.match(dashboard, /id="admin-activity-to" calendarClassName="admin-report-calendar" value=\{activityFilters\.to\} min=\{activityFilters\.from\}/);
});

test('admin proposal details are read-only and present workflow, activity, student, group and files', () => {
  for (const feature of ['getAdminProposals', 'getAdminProposal', 'proposal?.approvals', 'proposal?.industry_events', 'detail?.activity', 'proposal.files', 'proposal.student', 'proposal.academic_group', 'downloadAdminProposalFile']) {
    assert.ok(proposalWorkspace.includes(feature), `Missing admin proposal detail feature: ${feature}`);
  }
  assert.doesNotMatch(proposalWorkspace, /reviewBySupervisor|reviewByDepartmentHead|approveProposal|rejectProposal/);
});

test('admin settings avoid credentials and workflow controls while saving audited general display data', () => {
  for (const key of ['site_name', 'support_email', 'support_phone', 'public_notice']) assert.ok(settingsPanel.includes(key));
  assert.match(settingsPanel, /رمزها و تنظیمات احراز هویت/);
  assert.match(settingsPanel, /گردش‌کار یا دسترسی کاربران را تغییر نمی‌دهد/);
  assert.doesNotMatch(settingsPanel, /password|maintenance_mode|review_decision/i);
});

test('admin dashboard has responsive styles and a dedicated dark palette for new workspaces', () => {
  assert.match(css, /\.admin-dark\s*\{/);
  assert.match(css, /\.admin-dark \.admin-inline-error/);
  assert.match(css, /\.admin-dark \.admin-proposal-status\.status-approved/);
  assert.match(css, /\.admin-proposal-detail/);
  assert.match(css, /\.admin-settings-form/);
  assert.match(css, /@media \(max-width: 700px\)/);
});

test('admin sidebar has no inner scrolling and compacts without hiding logout', () => {
  const navigation = css.match(/\.admin-navigation\s*\{([^}]*)\}/)?.[1] ?? '';
  const footer = css.match(/\.admin-sidebar-bottom\s*\{([^}]*)\}/)?.[1] ?? '';
  const compact760 = css.match(/@media \(max-height: 760px\)\s*\{([\s\S]*?)\n\}/)?.[1] ?? '';
  const compact560 = css.match(/@media \(max-height: 560px\)\s*\{([\s\S]*?)\n\}/)?.[1] ?? '';
  const compact500 = css.match(/@media \(max-height: 500px\)\s*\{([\s\S]*?)\n\}/)?.[1] ?? '';
  const compact460 = css.match(/@media \(max-height: 460px\)\s*\{([\s\S]*?)\n\}/)?.[1] ?? '';

  assert.match(navigation, /flex:\s*0 0 auto/);
  assert.match(navigation, /overflow:\s*visible/);
  assert.doesNotMatch(css, /\.admin-navigation\s*\{[^}]*overflow(?:-y)?:\s*(?:auto|scroll)/);
  assert.match(footer, /flex:\s*0 0 auto/);
  assert.match(footer, /margin-top:\s*auto/);
  assert.match(dashboard, /className="admin-sidebar-bottom"[\s\S]*?onClick=\{onLogout\}/);
  assert.match(dashboard, /className="admin-logout"/);

  assert.ok(compact760, 'Mid-height screens should reduce menu dimensions and spacing');
  assert.match(compact760, /\.admin-navigation button\s*\{[^}]*min-height:\s*34px/);
  assert.match(compact760, /\.admin-sidebar-bottom button\s*\{[^}]*min-height:\s*34px/);
  assert.ok(compact560, 'Short screens should use a denser, still readable vertical layout');
  assert.match(compact560, /\.admin-navigation button\s*\{[^}]*min-height:\s*31px[^}]*font-size:\s*12px/);
  assert.ok(compact500, 'Very short screens should further tighten vertical spacing');
  assert.match(compact500, /\.admin-navigation button\s*\{[^}]*min-height:\s*29px/);
  assert.ok(compact460, 'Very short screens should compress spacing while preserving the vertical menu');
  assert.match(compact460, /\.admin-navigation\s*\{[^}]*gap:\s*1px/);
  assert.doesNotMatch(compact460, /\.admin-navigation\s*\{[^}]*display:\s*grid/);
  assert.match(compact460, /\.admin-sidebar-bottom\s*\{[^}]*grid-template-columns:\s*repeat\(3/);
  assert.match(compact460, /\.admin-sidebar-bottom button\s*\{[^}]*min-height:\s*54px/);

  assert.match(css, /@media \(max-width: 850px\)[^{]*\{[^}]*\.admin-sidebar\s*\{[^}]*width:\s*min\(310px,88vw\)/);
  assert.match(css, /\.admin-sidebar\s*\{[^}]*background:/);
  assert.match(css, /\.admin-dark \.admin-sidebar\s*\{[^}]*background:/);
});
