import { useEffect, useMemo, useRef, useState } from 'react';
import { CalendarDays, ChevronDown, ChevronLeft, ChevronRight } from 'lucide-react';
import '../styles/persian-date-picker.css';

const numericPersianDate = new Intl.DateTimeFormat('en-US-u-ca-persian-nu-latn', {
  year: 'numeric',
  month: 'numeric',
  day: 'numeric',
  timeZone: 'UTC',
});
const persianDate = new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
  year: 'numeric',
  month: 'long',
  day: 'numeric',
  timeZone: 'UTC',
});
const persianMonth = new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
  year: 'numeric',
  month: 'long',
  timeZone: 'UTC',
});
const persianDigits = new Intl.NumberFormat('fa-IR');
const weekdays = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'];

function utcDateFromIso(value) {
  if (!value) return null;
  const [year, month, day] = value.split('-').map(Number);
  if (!year || !month || !day) return null;
  return new Date(Date.UTC(year, month - 1, day));
}

function isoFromUtcDate(date) {
  const year = date.getUTCFullYear();
  const month = String(date.getUTCMonth() + 1).padStart(2, '0');
  const day = String(date.getUTCDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

function getPersianParts(date) {
  const parts = numericPersianDate.formatToParts(date);
  return Object.fromEntries(parts.filter(({ type }) => type !== 'literal' && type !== 'era').map(({ type, value }) => [type, Number(value)]));
}

function getMonthDays(year, month) {
  const start = Date.UTC(year + 621, 2, 1);
  const days = [];
  for (let offset = 0; offset < 400; offset += 1) {
    const date = new Date(start + offset * 86400000);
    const parts = getPersianParts(date);
    if (parts.year === year && parts.month === month) days.push(date);
  }
  return days;
}

function getTodayIso() {
  const today = new Date();
  return isoFromUtcDate(new Date(Date.UTC(today.getFullYear(), today.getMonth(), today.getDate())));
}

export default function PersianDatePicker({ id, name, value, onChange, min }) {
  const rootRef = useRef(null);
  const buttonRef = useRef(null);
  const initialDate = utcDateFromIso(value) || utcDateFromIso(getTodayIso());
  const initialParts = getPersianParts(initialDate);
  const [open, setOpen] = useState(false);
  const [viewYear, setViewYear] = useState(initialParts.year);
  const [viewMonth, setViewMonth] = useState(initialParts.month);
  const selectedDate = utcDateFromIso(value);
  const selectedIso = selectedDate ? isoFromUtcDate(selectedDate) : '';
  const minIso = min || '';
  const days = useMemo(() => getMonthDays(viewYear, viewMonth), [viewYear, viewMonth]);
  const leadingSpaces = days.length ? (days[0].getUTCDay() + 1) % 7 : 0;
  const monthTitle = days.length ? persianMonth.format(days[0]) : '';
  const todayIso = getTodayIso();

  useEffect(() => {
    const date = utcDateFromIso(value);
    if (!date) return;
    const parts = getPersianParts(date);
    setViewYear(parts.year);
    setViewMonth(parts.month);
  }, [value]);

  useEffect(() => {
    if (!open) return undefined;
    const closeOnOutsideClick = (event) => {
      if (!rootRef.current?.contains(event.target)) setOpen(false);
    };
    const closeOnEscape = (event) => {
      if (event.key === 'Escape') {
        setOpen(false);
        buttonRef.current?.focus();
      }
    };
    document.addEventListener('pointerdown', closeOnOutsideClick);
    document.addEventListener('keydown', closeOnEscape);
    return () => {
      document.removeEventListener('pointerdown', closeOnOutsideClick);
      document.removeEventListener('keydown', closeOnEscape);
    };
  }, [open]);

  const moveMonth = (direction) => {
    const nextMonth = viewMonth + direction;
    if (nextMonth < 1) {
      setViewMonth(12);
      setViewYear((year) => year - 1);
    } else if (nextMonth > 12) {
      setViewMonth(1);
      setViewYear((year) => year + 1);
    } else {
      setViewMonth(nextMonth);
    }
  };

  const chooseDate = (date) => {
    const iso = isoFromUtcDate(date);
    onChange(iso);
    setOpen(false);
  };

  return (
    <div className="persian-date-picker" ref={rootRef} dir="rtl">
      <button
        id={id}
        ref={buttonRef}
        className="persian-date-trigger"
        type="button"
        aria-haspopup="dialog"
        aria-expanded={open}
        aria-controls={`${id}-calendar`}
        onClick={() => setOpen((current) => !current)}
      >
        <CalendarDays size={19} aria-hidden="true" />
        <span>{selectedDate ? persianDate.format(selectedDate) : 'انتخاب تاریخ'}</span>
        <ChevronDown className="persian-date-chevron" size={17} aria-hidden="true" />
      </button>
      <input type="hidden" name={name} value={selectedIso} />

      {open && (
        <div className="persian-calendar" id={`${id}-calendar`} role="dialog" aria-label="انتخاب تاریخ فارسی">
          <div className="persian-calendar-header">
            <button type="button" aria-label="ماه بعد" onClick={() => moveMonth(1)}><ChevronRight size={19} /></button>
            <strong>{monthTitle}</strong>
            <button type="button" aria-label="ماه قبل" onClick={() => moveMonth(-1)}><ChevronLeft size={19} /></button>
          </div>
          <div className="persian-calendar-grid" role="grid" aria-label={monthTitle}>
            {weekdays.map((day) => <span className="persian-calendar-weekday" key={day} role="columnheader">{day}</span>)}
            {Array.from({ length: leadingSpaces }, (_, index) => <span className="persian-calendar-empty" key={`empty-${index}`} />)}
            {days.map((date) => {
              const iso = isoFromUtcDate(date);
              const day = getPersianParts(date).day;
              const isSelected = iso === selectedIso;
              const isToday = iso === todayIso;
              const isDisabled = Boolean(minIso && iso < minIso);
              return (
                <button
                  key={iso}
                  className={`persian-calendar-day${isSelected ? ' selected' : ''}${isToday ? ' today' : ''}`}
                  type="button"
                  role="gridcell"
                  aria-label={persianDate.format(date)}
                  aria-pressed={isSelected}
                  disabled={isDisabled}
                  onClick={() => chooseDate(date)}
                >
                  {persianDigits.format(day)}
                </button>
              );
            })}
          </div>
          <div className="persian-calendar-footer">
            <button type="button" onClick={() => chooseDate(utcDateFromIso(todayIso))}>امروز</button>
            {selectedDate && <button type="button" onClick={() => { onChange(''); setOpen(false); }}>پاک کردن</button>}
          </div>
        </div>
      )}
    </div>
  );
}

