const DISPLAY_KEYS = ['name', 'label', 'title', 'display_name', 'value'];

function isDisplayScalar(value) {
  return typeof value === 'string' || (typeof value === 'number' && Number.isFinite(value));
}

export function displayScalarValue(value, fallback = 'ثبت نشده') {
  if (typeof value === 'string') {
    return value.trim() ? value : fallback;
  }

  if (typeof value === 'number' && Number.isFinite(value)) {
    return String(value);
  }

  if (typeof value === 'boolean') {
    return value ? 'بله' : 'خیر';
  }

  if (Array.isArray(value)) {
    const values = value
      .map((item) => displayScalarValue(item, ''))
      .filter(Boolean);
    return values.length ? values.join('، ') : fallback;
  }

  if (value && typeof value === 'object') {
    for (const key of DISPLAY_KEYS) {
      if (isDisplayScalar(value[key]) && String(value[key]).trim()) {
        return displayScalarValue(value[key], fallback);
      }
    }

    if (isDisplayScalar(value.id)) {
      return `شناسه ${value.id}`;
    }
  }

  return fallback;
}

function findGroupById(id, groups) {
  if (id === null || id === undefined || id === '') return null;
  return groups.find((group) => group && String(group.id) === String(id)) || null;
}

export function academicGroupDisplayName(value, groups = [], fallbackId = null) {
  if (value && typeof value === 'object' && !Array.isArray(value)) {
    const name = displayScalarValue(value.name, '');
    if (name) return name;

    const group = findGroupById(value.id ?? value.academic_group_id ?? fallbackId, groups);
    if (group) return displayScalarValue(group.name);

    const id = value.id ?? value.academic_group_id ?? fallbackId;
    return id === null || id === undefined || id === ''
      ? 'ثبت نشده'
      : `گروه آموزشی (شناسه ${displayScalarValue(id, '')})`;
  }

  if (typeof value === 'string' && value.trim()) {
    const normalized = value.trim();
    const isNumericId = /^\d+$/.test(normalized);
    if (!isNumericId) return normalized;

    const group = findGroupById(normalized, groups);
    return group
      ? displayScalarValue(group.name)
      : `گروه آموزشی (شناسه ${normalized})`;
  }

  if (typeof value === 'number' && Number.isFinite(value)) {
    const group = findGroupById(value, groups);
    return group
      ? displayScalarValue(group.name)
      : `گروه آموزشی (شناسه ${value})`;
  }

  if (fallbackId !== null && fallbackId !== undefined && fallbackId !== '') {
    const group = findGroupById(fallbackId, groups);
    return group
      ? displayScalarValue(group.name)
      : `گروه آموزشی (شناسه ${displayScalarValue(fallbackId, '')})`;
  }

  return 'ثبت نشده';
}

export function profileFieldDisplayValue(profile, field, groups = [], fallback = 'ثبت نشده') {
  if (field === 'academic_group') {
    const value = profile?.academic_group || profile?.academicGroup || profile?.academic_group_id;
    const groupName = academicGroupDisplayName(value, groups, profile?.academic_group_id);
    return groupName === 'ثبت نشده' ? fallback : groupName;
  }

  return displayScalarValue(profile?.[field], fallback);
}
