import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const frontendRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relativePath) => readFileSync(path.join(frontendRoot, relativePath), 'utf8');

const modalFiles = [
  'src/components/DepartmentHeadDashboard.jsx',
  'src/components/SupervisorDashboard.jsx',
  'src/components/AdminDashboard.jsx',
  'src/components/AdminProposalWorkspace.jsx',
  'src/components/MyProposals.jsx',
  'src/components/Modal.jsx',
];

test('custom modal implementations share initial focus, keyboard trap, escape and focus restoration', () => {
  const hook = read('src/hooks/useModalAccessibility.js');
  assert.match(hook, /data-dialog-initial-focus/);
  assert.match(hook, /event\.key === 'Escape'/);
  assert.match(hook, /event\.key !== 'Tab'/);
  assert.match(hook, /event\.shiftKey && currentIndex <= 0/);
  assert.match(hook, /currentIndex === focusable\.length - 1/);
  assert.match(hook, /opener\.focus\(/);
  assert.match(hook, /activeModals\[activeModals\.length - 1\]/);

  for (const file of modalFiles) {
    assert.match(read(file), /useModalAccessibility/, `${file} should use shared modal handling`);
  }
});

test('admin user and group save failures render an accessible message inside their own modal', () => {
  const admin = read('src/components/AdminDashboard.jsx');
  assert.match(admin, /catch \(requestError\) \{\s*setModalError\(requestError\.message \|\| 'ذخیره کاربر انجام نشد\.'/);
  assert.match(admin, /catch \(requestError\) \{\s*setModalError\(requestError\.message \|\| 'ذخیره گروه انجام نشد\.'/);
  assert.match(admin, /function UserModal\([\s\S]*?\{error && <div className="admin-error-banner" role="alert">\{error\}<\/div>/);
  assert.match(admin, /function GroupModal\([\s\S]*?\{error && <div className="admin-error-banner" role="alert">\{error\}<\/div>/);
  assert.match(admin, /className="admin-error-banner" role="alert"><span>\{error\}<\/span>/, 'page-level errors remain available for other operations');
});

test('review and proposal form feedback has screen-reader alert and status semantics', () => {
  const departmentHead = read('src/components/DepartmentHeadDashboard.jsx');
  const supervisor = read('src/components/SupervisorDashboard.jsx');
  const proposal = read('src/components/ProposalForm.jsx');

  assert.match(departmentHead, /className="dh-alert dh-alert-error" role="alert">\{message\}/);
  assert.match(supervisor, /className="supx-modal-message" role="alert">\{message\}/);
  assert.match(proposal, /className="proposal-message error" role="alert"/);
  assert.match(proposal, /className="proposal-message success" role="status"/);
});

test('industry liaison status actions lock only the active member and retain native confirmation', () => {
  const liaison = read('src/components/IndustryLiaisonDashboard.jsx');
  assert.equal((liaison.match(/window\.confirm\(/g) || []).length, 1);
  assert.match(liaison, /busyStatusMemberIdsRef\.current\.has\(memberKey\)/);
  assert.match(liaison, /setBusyStatusMemberIds\(\(current\) => new Set\(current\)\.add\(memberKey\)\)/);
  assert.match(liaison, /disabled=\{busyStatusMemberIds\.has\(String\(member\.id\)\)\}/);
  assert.match(liaison, /finally \{\s*busyStatusMemberIdsRef\.current\.delete\(memberKey\);[\s\S]*?next\.delete\(memberKey\)/);
});

test('all five existing native confirmation calls remain present', () => {
  const files = [
    'src/components/AdminDashboard.jsx',
    'src/components/MyProposals.jsx',
    'src/components/IndustryLiaisonDashboard.jsx',
  ];
  const count = files.reduce((total, file) => total + (read(file).match(/window\.confirm\(/g) || []).length, 0);
  assert.equal(count, 5);
});

test('student proposal detail loading and error overlays expose modal semantics and retain close flow', () => {
  const student = read('src/components/MyProposals.jsx');
  assert.match(student, /className="my-proposal-detail-loading"\s+role="dialog"\s+aria-modal="true"/);
  assert.match(student, /className="my-proposal-detail-error"\s+role="alertdialog"\s+aria-modal="true"/);
  assert.match(student, /onEscape: \(\) => \{ if \(!loading\) onClose\(\); \}/);
  assert.match(student, /className="my-proposals-primary"\s+onClick=\{onClose\}/);
});
