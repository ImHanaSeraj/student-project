import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import {
  calculateCalendarPosition,
  formatPersianDateTime,
  formatPersianIsoDate,
  gregorianIsoDateFromUtc,
  localDateTimeToIso,
  parseGregorianIsoDate,
  persianDateParts,
  persianMonthDays,
  selectPersianCalendarDate,
} from '../src/lib/persianDate.js';

function findPersianDay(year, month, day) {
  return persianMonthDays(year, month).find((date) => persianDateParts(date).day === day);
}

test('the reusable calendar exposes Persian weekdays, a Persian label and RTL direction', () => {
  const component = readFileSync(new URL('../src/components/PersianDatePicker.jsx', import.meta.url), 'utf8');
  const styles = readFileSync(new URL('../src/styles/persian-date-picker.css', import.meta.url), 'utf8');
  for (const weekday of ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه']) {
    assert.ok(component.includes(weekday), `Missing Persian weekday ${weekday}`);
  }
  assert.match(component, /dir="rtl"/);
  assert.match(component, /انتخاب تاریخ فارسی/);
  assert.match(component, /createPortal\(/);
  assert.match(component, /getBoundingClientRect\(\)/);
  assert.match(component, /visualViewport/);
  assert.match(component, /formatPersianIsoDate\(selectedIso\)/);
  assert.match(component, /if \(minIso && iso < minIso\) return/);
  assert.match(component, /disabled=\{Boolean\(minIso && todayIso < minIso\)\}/);
  assert.match(styles, /\.persian-calendar\s*\{/);
  assert.match(styles, /:root\[data-theme='dark'\] \.persian-calendar/);
});

test('calendar placement flips around both viewport edges and remains within desktop and compact viewports', () => {
  const popup = { width: 330, height: 390 };
  const farLeft = calculateCalendarPosition(
    { left: 38, right: 118, top: 120, bottom: 160 }, popup, { width: 1280, height: 800 },
  );
  const farRight = calculateCalendarPosition(
    { left: 1110, right: 1190, top: 120, bottom: 160 }, popup, { width: 1280, height: 800 },
  );
  const nearBottom = calculateCalendarPosition(
    { left: 760, right: 840, top: 730, bottom: 770 }, popup, { width: 900, height: 800 },
  );
  const compact = calculateCalendarPosition(
    { left: 10, right: 90, top: 180, bottom: 220 }, { width: 336, height: 300 }, { width: 360, height: 400 },
  );

  assert.ok(farLeft.left >= 12);
  assert.ok(farLeft.left + popup.width <= 1280 - 12);
  assert.ok(farRight.left >= 12);
  assert.ok(farRight.left + popup.width <= 1280 - 12);
  assert.ok(nearBottom.top + popup.height <= 800 - 12);
  assert.ok(compact.left >= 12);
  assert.ok(compact.left + 336 <= 360 - 12);
  assert.ok(compact.top >= 12);
});

test('Gregorian ISO calendar values validate strictly and preserve UTC civil dates', () => {
  assert.equal(gregorianIsoDateFromUtc(parseGregorianIsoDate('2025-03-21')), '2025-03-21');
  assert.equal(parseGregorianIsoDate('2025-02-29'), null);
  assert.equal(parseGregorianIsoDate('2025-13-01'), null);
  assert.equal(parseGregorianIsoDate('1404/01/01'), null);
});

test('Persian month generation respects leap Esfand and non-leap Esfand lengths', () => {
  const leapEsfand = persianMonthDays(1403, 12);
  const commonEsfand = persianMonthDays(1404, 12);

  assert.equal(leapEsfand.length, 30);
  assert.equal(gregorianIsoDateFromUtc(leapEsfand.at(-1)), '2025-03-20');
  assert.equal(formatPersianIsoDate('2025-03-20'), '۳۰ اسفند ۱۴۰۳');
  assert.equal(commonEsfand.length, 29);
  assert.equal(formatPersianIsoDate('2026-03-20'), '۲۹ اسفند ۱۴۰۴');
});

test('Persian year boundary and calendar selection emit the correct Gregorian ISO date', () => {
  const selectedDay = findPersianDay(1404, 1, 1);
  let selectedIso = '';
  const returnedIso = selectPersianCalendarDate(selectedDay, (value) => { selectedIso = value; });

  assert.equal(returnedIso, '2025-03-21');
  assert.equal(selectedIso, '2025-03-21');
  assert.deepEqual(persianDateParts(selectedDay), { month: 1, day: 1, year: 1404 });
  assert.equal(formatPersianIsoDate(selectedIso), '۱ فروردین ۱۴۰۴');
});

test('stored Gregorian ISO timestamps redisplay in the Persian calendar and Persian digits', () => {
  const rendered = formatPersianDateTime('2025-03-21T09:15:00.000Z');
  assert.match(rendered, /فروردین/);
  assert.match(rendered, /۱۴۰۴/);
  assert.match(rendered, /۱/);
  assert.equal(formatPersianDateTime('not-a-date'), 'ثبت نشده');
});

test('a selected local date and time convert to a valid UTC ISO timestamp for API storage', () => {
  const isoTimestamp = localDateTimeToIso('2025-03-21', '09:15');
  assert.match(isoTimestamp, /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/);
  assert.equal(new Date(isoTimestamp).getTime(), new Date(2025, 2, 21, 9, 15).getTime());
  assert.equal(localDateTimeToIso('2025-03-21', '25:00'), null);
  assert.equal(localDateTimeToIso('', '09:15'), null);
});
