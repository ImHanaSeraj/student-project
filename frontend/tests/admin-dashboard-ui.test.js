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
  assert.match(dashboard, /renderStatCards\(reportStats\)/);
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

test('admin sidebar keeps logout visible while only menu navigation scrolls at short heights', () => {
  const navigation = css.match(/\.admin-navigation\s*\{([^}]*)\}/)?.[1] ?? '';
  const brand = css.match(/\.admin-brand\s*\{([^}]*)\}/)?.[1] ?? '';
  const footer = css.match(/\.admin-sidebar-bottom\s*\{([^}]*)\}/)?.[1] ?? '';
  const compactHeight = css.match(/@media \(max-height: 520px\)\s*\{([\s\S]*?)\n\}/)?.[1] ?? '';

  assert.match(navigation, /flex:\s*1 1 auto/);
  assert.match(navigation, /min-height:\s*0/);
  assert.match(navigation, /overflow-y:\s*auto/);
  assert.match(navigation, /overscroll-behavior:\s*contain/);
  assert.match(brand, /flex:\s*0 0 auto/);
  assert.match(footer, /flex:\s*0 0 auto/);
  assert.match(footer, /margin-top:\s*auto/);
  assert.match(dashboard, /className="admin-sidebar-bottom"[\s\S]*?onClick=\{onLogout\}/);
  assert.match(dashboard, /className="admin-logout"/);

  assert.ok(compactHeight, 'Short viewport heights should have a compact sidebar layout');
  assert.match(compactHeight, /\.admin-navigation\s*\{[^}]*margin-top:\s*12px/);
  assert.match(compactHeight, /\.admin-sidebar-bottom\s*\{[^}]*gap:\s*6px/);
  assert.match(compactHeight, /\.admin-sidebar-bottom button\s*\{[^}]*min-height:\s*40px/);
  assert.match(css, /@media \(max-width: 850px\)[^{]*\{[^}]*\.admin-sidebar\s*\{[^}]*width:\s*min\(310px,88vw\)/);
  assert.match(css, /\.admin-sidebar\s*\{[^}]*background:/);
  assert.match(css, /\.admin-dark \.admin-sidebar\s*\{[^}]*background:/);
  assert.doesNotMatch(css, /\.admin-dark \.admin-navigation\s*\{[^}]*overflow-y:\s*hidden/);
});
