const persianPartsFormatter = new Intl.DateTimeFormat('en-US-u-ca-persian-nu-latn', {
  year: 'numeric',
  month: 'numeric',
  day: 'numeric',
  timeZone: 'UTC',
});

const persianIsoDateFormatter = new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
  year: 'numeric',
  month: 'long',
  day: 'numeric',
  timeZone: 'UTC',
});

const persianDateTimeFormatter = new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
  year: 'numeric',
  month: 'long',
  day: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
});

export function parseGregorianIsoDate(value) {
  if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return null;
  const [year, month, day] = value.split('-').map(Number);
  const date = new Date(Date.UTC(year, month - 1, day));
  if (
    !year || month < 1 || month > 12 || day < 1
    || date.getUTCFullYear() !== year
    || date.getUTCMonth() !== month - 1
    || date.getUTCDate() !== day
  ) return null;
  return date;
}

export function gregorianIsoDateFromUtc(date) {
  const year = date.getUTCFullYear();
  const month = String(date.getUTCMonth() + 1).padStart(2, '0');
  const day = String(date.getUTCDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

export function persianDateParts(date) {
  const parts = persianPartsFormatter.formatToParts(date);
  return Object.fromEntries(
    parts
      .filter(({ type }) => type !== 'literal' && type !== 'era')
      .map(({ type, value }) => [type, Number(value)]),
  );
}

export function persianMonthDays(year, month) {
  if (!Number.isInteger(year) || !Number.isInteger(month) || month < 1 || month > 12) return [];
  const scanStart = Date.UTC(year + 621, 2, 1);
  const dates = [];
  for (let offset = 0; offset < 400; offset += 1) {
    const date = new Date(scanStart + offset * 86400000);
    const parts = persianDateParts(date);
    if (parts.year === year && parts.month === month) dates.push(date);
  }
  return dates;
}

export function formatPersianIsoDate(value) {
  const date = parseGregorianIsoDate(value);
  return date ? persianIsoDateFormatter.format(date) : '';
}

export function formatPersianDateTime(value) {
  if (!value) return 'ثبت نشده';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? 'ثبت نشده' : persianDateTimeFormatter.format(date);
}

/** Place the shared calendar wholly inside the visible viewport. */
export function calculateCalendarPosition(trigger, calendar, viewport, margin = 12, gap = 8) {
  const rightAligned = trigger.right - calendar.width;
  const leftAligned = trigger.left;
  let left = rightAligned >= margin
    ? rightAligned
    : (leftAligned + calendar.width <= viewport.width - margin ? leftAligned : viewport.width - calendar.width - margin);
  left = Math.max(margin, Math.min(left, viewport.width - calendar.width - margin));

  const below = trigger.bottom + gap;
  const above = trigger.top - calendar.height - gap;
  const top = below + calendar.height <= viewport.height - margin
    ? below
    : (above >= margin ? above : Math.max(margin, viewport.height - calendar.height - margin));

  return { left, top };
}

/** Convert local date and time fields to a standards-compliant UTC ISO timestamp. */
export function localDateTimeToIso(date, time) {
  if (!parseGregorianIsoDate(date) || !/^([01]\d|2[0-3]):[0-5]\d$/.test(time || '')) return null;
  const localDate = new Date(`${date}T${time}:00`);
  if (Number.isNaN(localDate.getTime())) return null;
  return localDate.toISOString();
}

/** Keep the calendar's selected civil date when choosing it; the API conversion happens on submit. */
export function selectPersianCalendarDate(date, onChange) {
  const isoDate = gregorianIsoDateFromUtc(date);
  onChange(isoDate);
  return isoDate;
}
