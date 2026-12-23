export function hasActiveFilters(filters = {}) {
  return Object.values(filters).some((value) => (
    typeof value === 'string' ? value.trim().length > 0 : Boolean(value)
  ));
}

export function getEmptyListMessage({ total = 0, filters = {}, empty, filtered, pageEmpty }) {
  if (Number(total) > 0) return pageEmpty;
  return hasActiveFilters(filters) ? filtered : empty;
}
