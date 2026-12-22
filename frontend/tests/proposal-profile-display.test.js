import test from 'node:test';
import assert from 'node:assert/strict';
import {
  academicGroupDisplayName,
  displayScalarValue,
  profileFieldDisplayValue,
} from '../src/lib/proposalProfileDisplay.js';

const groups = [
  { id: 7, name: 'مهندسی نرم‌افزار', is_active: true },
  { id: '12', name: 'فناوری اطلاعات', is_active: true },
];

test('academic group objects render their name and never leak the object into JSX text', () => {
  const group = {
    id: 7,
    name: 'مهندسی نرم‌افزار',
    is_active: true,
    created_at: '2026-01-01T00:00:00Z',
    updated_at: '2026-01-02T00:00:00Z',
  };

  assert.equal(academicGroupDisplayName(group, groups), 'مهندسی نرم‌افزار');
  assert.equal(profileFieldDisplayValue({ academic_group: group }, 'academic_group', groups), 'مهندسی نرم‌افزار');
});

test('academic group IDs resolve through canonical group records whether numeric or string', () => {
  assert.equal(academicGroupDisplayName(7, groups), 'مهندسی نرم‌افزار');
  assert.equal(academicGroupDisplayName('12', groups), 'فناوری اطلاعات');
  assert.equal(profileFieldDisplayValue({ academic_group_id: 7 }, 'academic_group', groups), 'مهندسی نرم‌افزار');
  assert.equal(academicGroupDisplayName(99, groups), 'گروه آموزشی (شناسه 99)');
});

test('academic group strings remain intact and generic profile objects use a human-readable scalar', () => {
  assert.equal(academicGroupDisplayName('گروه ثبت‌شده', groups), 'گروه ثبت‌شده');
  assert.equal(displayScalarValue({ label: 'کارشناسی' }), 'کارشناسی');
  assert.equal(displayScalarValue({ id: 41 }), 'شناسه 41');
  assert.equal(displayScalarValue(['واحد اول', 'واحد دوم']), 'واحد اول، واحد دوم');
  assert.equal(displayScalarValue(null), 'ثبت نشده');
});
