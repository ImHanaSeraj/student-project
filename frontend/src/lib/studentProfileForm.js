import { displayScalarValue, profileFieldDisplayValue } from './proposalProfileDisplay.js';

// Keep this allowlist aligned with the existing student-profile PUT endpoint.
// Authenticated account fields (name/email) deliberately never enter update payloads.
export const editableStudentProfileFields = [
  'student_id',
  'academic_group',
  'semester_of_entry',
  'field_of_study',
  'specialization',
  'degree_level',
  'education_system',
  'admission_year',
  'completed_credits',
  'postal_address',
  'landline',
  'mobile',
];

export function studentProfileFormFromApi(profile, groups = []) {
  return Object.fromEntries(editableStudentProfileFields.map((field) => [
    field,
    field === 'academic_group'
      ? profileFieldDisplayValue(profile, field, groups, '')
      : displayScalarValue(profile?.[field], ''),
  ]));
}

export function studentProfileUpdatePayload(profileForm) {
  return Object.fromEntries(editableStudentProfileFields.map((field) => {
    const value = profileForm?.[field] ?? '';
    if (field === 'admission_year') {
      return [field, value === '' ? null : Number(value)];
    }
    if (field === 'completed_credits') {
      return [field, value === '' ? 0 : Number(value)];
    }
    return [field, value === '' ? null : value];
  }));
}
