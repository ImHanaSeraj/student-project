import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const read = (path) => readFile(new URL(path, import.meta.url), 'utf8');

test('role workspaces expose search, status filtering, stable sorting and result announcements', async () => {
  const supervisor = await read('../src/components/SupervisorDashboard.jsx');
  const head = await read('../src/components/DepartmentHeadDashboard.jsx');
  const liaison = await read('../src/components/IndustryLiaisonDashboard.jsx');

  for (const component of [supervisor, head]) {
    assert.match(component, /filterProposalRecords\(proposals, \{ query: proposalSearch/);
    assert.match(component, /aria-label="فیلتر وضعیت پروپوزال‌های/);
    assert.match(component, /aria-live="polite"/);
    assert.match(component, /direction: proposalSort\.direction/);
  }
  assert.match(supervisor, /latestProposals = sortList\(activity.*slice\(0, 3\)/s);
  assert.match(liaison, /filterStaffRecords\(staff, \{/);
  assert.match(liaison, /filterProposalRecords\(proposals, \{\s*query: trackingSearch/s);
  assert.match(liaison, /getAdministrativeStatus/);
  assert.match(liaison, /staffStatusFilter/);
  assert.match(liaison, /مرتب‌سازی جدول پیگیری بر اساس/);
  assert.match(liaison, /sortList\(proposals.*slice\(0, 5\)/s);
  assert.match(liaison, /aria-sort=/);
});

test('admin users and proposals sort on the server across all pages and expose table semantics', async () => {
  const admin = await read('../src/components/AdminDashboard.jsx');
  const proposals = await read('../src/components/AdminProposalWorkspace.jsx');
  const controller = await read('../../backend/app/Http/Controllers/Api/AdminDashboardController.php');

  assert.match(admin, /sort_by: userSort\.by/);
  assert.match(admin, /aria-sort=/);
  assert.match(proposals, /sort_by: sort\.by/);
  assert.match(proposals, /aria-sort=/);
  assert.match(controller, /Rule::in\(\['title', 'tracking_code', 'student'/);
  assert.match(controller, /Rule::in\(\['name', 'email', 'role'/);
  assert.match(controller, /->paginate\(\(int\) \(\$filters\['per_page'\] \?\? 15\)\)->withQueryString\(\)/);
});
