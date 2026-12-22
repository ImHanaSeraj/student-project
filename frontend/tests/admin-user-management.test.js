import test from 'node:test';
import assert from 'node:assert/strict';
import { buildAdminUserPayload, toggleUserRole } from '../src/lib/adminUserManagement.js';

const sharedStaffForm = {
  name: '  Dr. Sooraya  ',
  email: '  sooraya@example.test  ',
  password: '',
  roles: ['supervisor'],
  academic_group: 'مهندسی حرفه ای نرم افزار',
  managed_group_ids: [],
  is_active: true,
};

test('role edits preserve the other academic role and never discard the group association', () => {
  const withDepartmentHead = toggleUserRole(sharedStaffForm, 'department_head');
  assert.deepEqual(withDepartmentHead.roles, ['supervisor', 'department_head']);
  assert.equal(withDepartmentHead.academic_group, sharedStaffForm.academic_group);
  assert.deepEqual(toggleUserRole(withDepartmentHead, 'supervisor').roles, ['department_head']);
});

test('liaison and academic decision roles cannot be combined in the admin form', () => {
  assert.equal(toggleUserRole(sharedStaffForm, 'industry_liaison'), sharedStaffForm);
  const liaison = { ...sharedStaffForm, roles: ['industry_liaison'], managed_group_ids: [4] };
  assert.equal(toggleUserRole(liaison, 'department_head'), liaison);
});

test('adding a liaison role preselects only the explicitly named current active group', () => {
  const groups = [
    { id: 4, name: sharedStaffForm.academic_group, is_active: true },
    { id: 5, name: 'Inactive group', is_active: false },
  ];
  assert.deepEqual(toggleUserRole(sharedStaffForm, 'industry_liaison', groups), sharedStaffForm);
  const adminOnly = { ...sharedStaffForm, roles: ['admin'], managed_group_ids: [] };
  assert.deepEqual(toggleUserRole(adminOnly, 'industry_liaison', groups).managed_group_ids, [4]);
});

test('admin payload serializes multi-role liaison scopes and does not send an unchanged password', () => {
  const payload = buildAdminUserPayload({
    ...sharedStaffForm,
    roles: ['industry_liaison'],
    academic_group: '',
    managed_group_ids: ['4', 5],
  });
  assert.deepEqual(payload, {
    name: 'Dr. Sooraya',
    email: 'sooraya@example.test',
    roles: ['industry_liaison'],
    academic_group: null,
    managed_group_ids: [4, 5],
    is_active: true,
  });
  assert.equal(Object.hasOwn(payload, 'password'), false);
});

test('removing liaison role removes only liaison group scopes from the next admin payload', () => {
  const payload = buildAdminUserPayload({
    ...sharedStaffForm,
    roles: ['supervisor', 'department_head'],
    managed_group_ids: [4],
  });
  assert.deepEqual(payload.roles, ['supervisor', 'department_head']);
  assert.deepEqual(payload.managed_group_ids, []);
  assert.equal(payload.academic_group, 'مهندسی حرفه ای نرم افزار');
});
