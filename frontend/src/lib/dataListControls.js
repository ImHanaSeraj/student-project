const PERSIAN_LOCALE = 'fa-IR';

export function normalizeSearchText(value) {
  return String(value ?? '').normalize('NFKC').trim().toLocaleLowerCase(PERSIAN_LOCALE);
}

export function compareListValues(left, right) {
  if (left === right) return 0;
  if (left == null || left === '') return 1;
  if (right == null || right === '') return -1;

  if (typeof left === 'number' && typeof right === 'number') return left - right;
  if (typeof left === 'boolean' && typeof right === 'boolean') return Number(left) - Number(right);

  return String(left).localeCompare(String(right), PERSIAN_LOCALE, {
    sensitivity: 'base',
    numeric: true,
  });
}

export function filterListByText(records, query, getSearchValues) {
  const normalizedQuery = normalizeSearchText(query);
  if (!normalizedQuery) return records;

  return records.filter((record) => getSearchValues(record)
    .some((value) => normalizeSearchText(value).includes(normalizedQuery)));
}

export function sortList(records, { direction = 'asc', getValue }) {
  const directionFactor = direction === 'desc' ? -1 : 1;

  return records
    .map((record, index) => ({ record, index, value: getValue(record) }))
    .sort((left, right) => {
      const leftMissing = left.value == null || left.value === '';
      const rightMissing = right.value == null || right.value === '';
      if (leftMissing !== rightMissing) return leftMissing ? 1 : -1;

      const compared = compareListValues(left.value, right.value) * directionFactor;
      if (compared) return compared;

      const idCompared = compareListValues(left.record.id, right.record.id);
      return idCompared || left.index - right.index;
    })
    .map(({ record }) => record);
}
