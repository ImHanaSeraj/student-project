import { useEffect, useRef, useState } from 'react';
import { Bell, Check, LoaderCircle } from 'lucide-react';
import { getInternalNotifications, isApiAbortError, markInternalNotificationRead } from '../services/api.js';
import { formatPersianDateTime } from '../lib/persianDate.js';
import './internal-notifications.css';

export default function InternalNotifications({ theme = 'light' }) {
  const [items, setItems] = useState([]);
  const [unread, setUnread] = useState(0);
  const [open, setOpen] = useState(false);
  const [initialLoading, setInitialLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const refreshInFlight = useRef(false);
  const refreshController = useRef(null);
  const initialLoadComplete = useRef(false);
  const mounted = useRef(true);
  const [error, setError] = useState('');
  const [initialLoadFailed, setInitialLoadFailed] = useState(false);

  const refresh = async () => {
    if (refreshInFlight.current) return;
    refreshInFlight.current = true;
    const isInitial = !initialLoadComplete.current;
    const controller = new AbortController();
    refreshController.current = controller;
    if (isInitial) setInitialLoading(true);
    else setRefreshing(true);

    try {
      const result = await getInternalNotifications({ signal: controller.signal });
      if (!mounted.current) return;
      setItems(Array.isArray(result.notifications) ? result.notifications : []);
      setUnread(Number(result.unread_count) || 0);
      setError('');
      setInitialLoadFailed(false);
      initialLoadComplete.current = true;
    } catch (err) {
      if (mounted.current && !isApiAbortError(err)) {
        setError(err.message || 'دریافت اعلان‌ها انجام نشد.');
        if (isInitial) setInitialLoadFailed(true);
      }
    } finally {
      if (refreshController.current === controller) {
        refreshInFlight.current = false;
        refreshController.current = null;
        if (mounted.current) {
          setInitialLoading(false);
          setRefreshing(false);
        }
      }
    }
  };

  useEffect(() => {
    mounted.current = true;
    refresh();
    const timer = window.setInterval(refresh, 60000);
    return () => {
      mounted.current = false;
      window.clearInterval(timer);
      refreshController.current?.abort();
      refreshController.current = null;
      refreshInFlight.current = false;
    };
  }, []);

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
        <header><div><strong>اعلان‌های داخلی</strong><small>{unread.toLocaleString('fa-IR')} خوانده‌نشده</small></div><button type="button" onClick={refresh} disabled={initialLoading || refreshing} aria-busy={initialLoading || refreshing} aria-label="به‌روزرسانی اعلان‌ها"><LoaderCircle size={17} className={initialLoading || refreshing ? 'internal-notifications-spin' : ''} /></button></header>
        {error && !initialLoadFailed && items.length > 0 && <p className="internal-notifications-error" role="alert">{error}</p>}
        {refreshing && <p className="internal-notifications-refreshing" role="status" aria-live="polite"><LoaderCircle size={14} className="internal-notifications-spin" aria-hidden="true" /> در حال به‌روزرسانی اعلان‌ها…</p>}
        {initialLoading ? <p className="internal-notifications-empty" role="status" aria-live="polite">در حال دریافت اعلان‌ها…</p> : initialLoadFailed || (error && items.length === 0) ? <div className="internal-notifications-initial-error" role="alert"><p>{error || 'دریافت اعلان‌ها انجام نشد.'}</p><button type="button" onClick={refresh} disabled={initialLoading || refreshing}>تلاش مجدد</button></div> : items.length === 0 ? <p className="internal-notifications-empty">اعلانی برای نمایش وجود ندارد.</p> : <ul>{items.map((item) => <li key={item.id} className={item.read_at ? '' : 'unread'}>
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
