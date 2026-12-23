function storageKeyFor(user) {
  return user?.id == null ? null : `student_project_active_role_${user.id}`;
}

export function readActiveRolePreference(storage, user, availableRoles) {
  const key = storageKeyFor(user);
  if (!key || !storage) return null;

  try {
    const role = storage.getItem(key);
    return availableRoles.includes(role) ? role : null;
  } catch {
    return null;
  }
}

export function saveActiveRolePreference(storage, user, role, availableRoles) {
  const key = storageKeyFor(user);
  if (!key || !storage || !availableRoles.includes(role)) return;

  try {
    storage.setItem(key, role);
  } catch {
    // Role persistence is a convenience; restricted storage must not block role selection.
  }
}

export function clearActiveRolePreference(storage, user) {
  const key = storageKeyFor(user);
  if (!key || !storage) return;

  try {
    storage.removeItem(key);
  } catch {
    // Role persistence is a convenience; restricted storage must not block role selection.
  }
}
