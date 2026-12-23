import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const proposalForm = await readFile(new URL('../src/components/ProposalForm.jsx', import.meta.url), 'utf8');
const departmentDashboard = await readFile(new URL('../src/components/DepartmentHeadDashboard.jsx', import.meta.url), 'utf8');

test('proposal text controls mirror API maximum lengths', () => {
  for (const limit of [2720, 10000, 255, 5000, 100]) {
    assert.ok(proposalForm.includes(`maxLength={${limit}}`), `missing maxLength ${limit}`);
  }
});

test('department-head proposal detail omits student contact and account email fields', () => {
  assert.doesNotMatch(departmentDashboard, /selectedProposal\.student\?\.email/);
  assert.doesNotMatch(departmentDashboard, /selectedProposal\.student\?\.student_profile\?\.(?:mobile|landline|postal_address)/);
  assert.match(departmentDashboard, /selectedProposal\.student\?\.student_profile\?\.student_id/);
  assert.match(departmentDashboard, /selectedProposal\.student\?\.student_profile\?\.field_of_study/);
  assert.match(departmentDashboard, /selectedProposal\.student\?\.student_profile\?\.degree_level/);
});
