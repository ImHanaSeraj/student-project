export function academicGroupName(value) {
  if (typeof value === 'string') {
    return value;
  }

  if (value && typeof value === 'object' && !Array.isArray(value)) {
    return typeof value.name === 'string' ? value.name : '';
  }

  return '';
}
