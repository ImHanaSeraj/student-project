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
