const ACADEMIC_DECISION_ROLES = new Set(['supervisor', 'department_head']);

export function toggleUserRole(form, role, groups = []) {
  const roles = Array.isArray(form.roles) ? form.roles : [];
  const isAssigned = roles.includes(role);
  if (!isAssigned && role === 'industry_liaison' && roles.some((item) => ACADEMIC_DECISION_ROLES.has(item))) {
    return form;
  }
  if (!isAssigned && ACADEMIC_DECISION_ROLES.has(role) && roles.includes('industry_liaison')) {
    return form;
  }

  const nextRoles = isAssigned ? roles.filter((item) => item !== role) : [...roles, role];
  let managedGroupIds = Array.isArray(form.managed_group_ids) ? form.managed_group_ids : [];
  if (role === 'industry_liaison') {
    if (isAssigned) {
      managedGroupIds = [];
    } else if (managedGroupIds.length === 0) {
      const currentGroup = groups.find((group) => group.name === form.academic_group && group.is_active);
      managedGroupIds = currentGroup ? [Number(currentGroup.id)] : [];
    }
  }
  return { ...form, roles: nextRoles, managed_group_ids: managedGroupIds };
}

export function buildAdminUserPayload(form) {
  const roles = Array.isArray(form.roles) ? form.roles : [];
  const payload = {
    name: String(form.name || '').trim(),
    email: String(form.email || '').trim(),
    roles,
    academic_group: form.academic_group || null,
    managed_group_ids: roles.includes('industry_liaison') ? (form.managed_group_ids || []).map(Number) : [],
    is_active: Boolean(form.is_active),
  };
  if (form.password) payload.password = form.password;
  return payload;
}
