import { useEffect, useMemo, useRef, useState } from 'react';
import { CalendarDays, ChevronDown, ChevronLeft, ChevronRight } from 'lucide-react';
import {
  formatPersianIsoDate,
  gregorianIsoDateFromUtc,
  parseGregorianIsoDate,
  persianDateParts,
  persianMonthDays,
  selectPersianCalendarDate,
} from '../lib/persianDate.js';
import '../styles/persian-date-picker.css';

const persianMonth = new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
  year: 'numeric',
  month: 'long',
  timeZone: 'UTC',
});
const persianDigits = new Intl.NumberFormat('fa-IR');
const weekdays = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'];

function getTodayIso() {
  const today = new Date();
  return gregorianIsoDateFromUtc(new Date(Date.UTC(today.getFullYear(), today.getMonth(), today.getDate())));
}

export default function PersianDatePicker({ id, name, value, onChange, min }) {
  const rootRef = useRef(null);
  const buttonRef = useRef(null);
  const initialDate = parseGregorianIsoDate(value) || parseGregorianIsoDate(getTodayIso());
  const initialParts = persianDateParts(initialDate);
  const [open, setOpen] = useState(false);
  const [viewYear, setViewYear] = useState(initialParts.year);
  const [viewMonth, setViewMonth] = useState(initialParts.month);
  const selectedDate = parseGregorianIsoDate(value);
  const selectedIso = selectedDate ? gregorianIsoDateFromUtc(selectedDate) : '';
  const minIso = min || '';
  const days = useMemo(() => persianMonthDays(viewYear, viewMonth), [viewYear, viewMonth]);
  const leadingSpaces = days.length ? (days[0].getUTCDay() + 1) % 7 : 0;
  const monthTitle = days.length ? persianMonth.format(days[0]) : '';
  const todayIso = getTodayIso();

  useEffect(() => {
    const date = parseGregorianIsoDate(value);
    if (!date) return;
    const parts = persianDateParts(date);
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
    const iso = gregorianIsoDateFromUtc(date);
    if (minIso && iso < minIso) return;
    selectPersianCalendarDate(date, onChange);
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
        <span>{selectedDate ? formatPersianIsoDate(selectedIso) : 'انتخاب تاریخ'}</span>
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
              const iso = gregorianIsoDateFromUtc(date);
              const day = persianDateParts(date).day;
              const isSelected = iso === selectedIso;
              const isToday = iso === todayIso;
              const isDisabled = Boolean(minIso && iso < minIso);
              return (
                <button
                  key={iso}
                  className={`persian-calendar-day${isSelected ? ' selected' : ''}${isToday ? ' today' : ''}`}
                  type="button"
                  role="gridcell"
                  aria-label={formatPersianIsoDate(iso)}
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
            <button type="button" disabled={Boolean(minIso && todayIso < minIso)} onClick={() => chooseDate(parseGregorianIsoDate(todayIso))}>امروز</button>
            {selectedDate && <button type="button" onClick={() => { onChange(''); setOpen(false); }}>پاک کردن</button>}
          </div>
        </div>
      )}
    </div>
  );
}

