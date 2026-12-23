const USER_STORAGE_KEY = 'student_project_user';

export function isDefinitiveAuthFailure(error) {
  return error?.status === 401 || error?.data?.code === 'account_inactive';
}

export function readCachedUser(storage) {
  try {
    const cached = JSON.parse(storage?.getItem(USER_STORAGE_KEY) || 'null');
    return cached && typeof cached === 'object' && !Array.isArray(cached) ? cached : null;
  } catch {
    return null;
  }
}
