import { useCallback, useEffect, useRef, useState } from 'react';
import { Bell, Check, LoaderCircle } from 'lucide-react';
import { getInternalNotifications, markInternalNotificationRead } from '../services/api.js';
import { formatPersianDateTime } from '../lib/persianDate.js';
import './internal-notifications.css';

export default function InternalNotifications({ theme = 'light', refreshKey = 0 }) {
  const [items, setItems] = useState([]);
  const [unread, setUnread] = useState(0);
  const [open, setOpen] = useState(false);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const refreshInFlightRef = useRef(false);
  const refreshPendingRef = useRef(false);
  const lastRefreshKeyRef = useRef(null);

  const refresh = useCallback(async (showLoading = false) => {
    if (refreshInFlightRef.current) {
      refreshPendingRef.current = true;
      if (showLoading) setLoading(true);
      return;
    }

    refreshInFlightRef.current = true;
    if (showLoading) setLoading(true);
    try {
      do {
        refreshPendingRef.current = false;
        try {
          const result = await getInternalNotifications();
          setItems(Array.isArray(result.notifications) ? result.notifications : []);
          setUnread(Number(result.unread_count) || 0);
          setError('');
        } catch (err) {
          setError(err.message || 'دریافت اعلان‌ها انجام نشد.');
        }
      } while (refreshPendingRef.current);
    } finally {
      refreshInFlightRef.current = false;
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    if (lastRefreshKeyRef.current !== refreshKey) {
      lastRefreshKeyRef.current = refreshKey;
      void refresh(true);
    }
    const timer = window.setInterval(refresh, 60000);
    return () => window.clearInterval(timer);
  }, [refresh, refreshKey]);

  const readNotification = async (item) => {
    if (!item.read_at) {
      try {
        const result = await markInternalNotificationRead(item.id);
        setItems((current) => current.map((entry) => entry.id === item.id ? result.notification : entry));
        setUnread((count) => Math.max(0, count - 1));
      } catch (err) {
        setError(err.message || 'خوانده‌شدن اعلان ثبت نشد.');
        return;
      }
    }
  };

  return (
    <div className={`internal-notifications ${theme === 'dark' ? 'internal-notifications-dark' : ''}`} dir="rtl">
      <button className="internal-notifications-trigger" type="button" aria-label={`اعلان‌ها، ${unread} خوانده‌نشده`} aria-expanded={open} onClick={() => setOpen((value) => !value)}>
        <Bell size={21} />
        {unread > 0 && <span>{unread > 99 ? '۹۹+' : unread.toLocaleString('fa-IR')}</span>}
      </button>
      {open && <section className="internal-notifications-popover" aria-label="فهرست اعلان‌ها">
        <header><div><strong>اعلان‌های داخلی</strong><small>{unread.toLocaleString('fa-IR')} خوانده‌نشده</small></div><button type="button" onClick={refresh} aria-label="به‌روزرسانی اعلان‌ها"><LoaderCircle size={17} className={loading ? 'internal-notifications-spin' : ''} /></button></header>
        {error && <p className="internal-notifications-error" role="alert">{error}</p>}
        {loading ? <p className="internal-notifications-empty">در حال دریافت اعلان‌ها…</p> : items.length === 0 ? <p className="internal-notifications-empty">اعلانی برای نمایش وجود ندارد.</p> : <ul>{items.map((item) => <li key={item.id} className={item.read_at ? '' : 'unread'}>
          <button type="button" className="internal-notification-item" onClick={() => readNotification(item)}>
            <span className="internal-notification-copy"><strong>{item.title}</strong><span>{item.message}</span><time>{formatPersianDateTime(item.created_at)}</time></span>
            {!item.read_at && <span className="internal-notification-unread" aria-label="خوانده‌نشده" />}
            {item.read_at && <Check size={16} className="internal-notification-read-icon" aria-label="خوانده‌شده" />}
          </button>
        </li>)}</ul>}
      </section>}
    </div>
  );
}
