import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import {
  editableStudentProfileFields,
  studentProfileFormFromApi,
  studentProfileUpdatePayload,
} from '../src/lib/studentProfileForm.js';

const groups = [{ id: 12, name: 'فناوری اطلاعات', is_active: true }];

test('student profile edit form hydrates official fields and resolves group IDs to canonical names', () => {
  const form = studentProfileFormFromApi({
    student_id: 'S-102',
    academic_group_id: '12',
    field_of_study: 'مهندسی کامپیوتر',
    admission_year: 1404,
    completed_credits: 42,
    mobile: null,
  }, groups);

  assert.equal(form.student_id, 'S-102');
  assert.equal(form.academic_group, 'فناوری اطلاعات');
  assert.equal(form.field_of_study, 'مهندسی کامپیوتر');
  assert.equal(form.admission_year, '1404');
  assert.equal(form.completed_credits, '42');
  assert.equal(form.mobile, '');
});

test('profile update payload only includes API allowlisted profile fields, never authenticated identity', () => {
  const payload = studentProfileUpdatePayload({
    ...Object.fromEntries(editableStudentProfileFields.map((field) => [field, ''])),
    student_id: 'S-102',
    academic_group: 'فناوری اطلاعات',
    admission_year: '1404',
    completed_credits: '42',
    name: 'نام دستکاری‌شده',
    email: 'fake@example.test',
  });

  assert.deepEqual(Object.keys(payload).sort(), [...editableStudentProfileFields].sort());
  assert.equal(payload.admission_year, 1404);
  assert.equal(payload.completed_credits, 42);
  assert.equal(payload.academic_group, 'فناوری اطلاعات');
  assert.equal(payload.name, undefined);
  assert.equal(payload.email, undefined);
});

test('blank profile numerics respect existing API/database field constraints', () => {
  const payload = studentProfileUpdatePayload({ academic_group: 'فناوری اطلاعات' });
  assert.equal(payload.admission_year, null);
  assert.equal(payload.completed_credits, 0);
});

test('student profile screen uses the shared API serializer for blank numeric fields', () => {
  const component = readFileSync(new URL('../src/components/StudentProfile.jsx', import.meta.url), 'utf8');
  assert.match(component, /studentProfileUpdatePayload\(form\)/);
});
