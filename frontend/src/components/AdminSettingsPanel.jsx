import { useEffect, useState } from 'react';
import { Check, RefreshCw, Settings, Save } from 'lucide-react';
import { getAdminSettings, updateAdminSettings } from '../services/api.js';

const EMPTY = { site_name: '', support_email: '', support_phone: '', public_notice: '' };

export default function AdminSettingsPanel({ onNotice }) {
  const [values, setValues] = useState(EMPTY);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const load = async () => {
    setLoading(true);
    setError('');
    try {
      const result = await getAdminSettings();
      setValues({ ...EMPTY, ...(result.settings || {}) });
    } catch (requestError) {
      setError(requestError.message || 'دریافت تنظیمات سامانه ناموفق بود.');
    } finally { setLoading(false); }
  };

  useEffect(() => { load(); }, []);

  const submit = async (event) => {
    event.preventDefault();
    setSaving(true);
    setError('');
    try {
      const result = await updateAdminSettings(values);
      setValues({ ...EMPTY, ...(result.settings || {}) });
      onNotice?.('تنظیمات عمومی ذخیره شد و رویداد حسابرسی ثبت گردید.');
    } catch (requestError) {
      setError(requestError.message || 'ذخیره تنظیمات ناموفق بود.');
    } finally { setSaving(false); }
  };

  return <section className="admin-panel admin-settings-panel">
    <header className="admin-panel-heading"><div className="admin-panel-title"><span><Settings size={18} /></span><div><h2>تنظیمات عمومی سامانه</h2><p>فقط اطلاعات نمایشی و راه‌های تماس؛ رمزها و تنظیمات احراز هویت در این بخش نگهداری نمی‌شوند.</p></div></div><button className="admin-secondary-button" type="button" disabled={loading || saving} onClick={load}><RefreshCw size={15} /> تازه‌سازی</button></header>
    {error && <div className="admin-inline-error" role="alert">{error}</div>}
    {loading ? <div className="admin-empty-state" role="status">در حال بارگذاری تنظیمات…</div> : <form className="admin-settings-form" onSubmit={submit}>
      <label>نام نمایشی سامانه<input required minLength={2} maxLength={120} value={values.site_name} disabled={saving} onChange={(event) => setValues({ ...values, site_name: event.target.value })} /></label>
      <label>ایمیل پشتیبانی<input type="email" maxLength={255} value={values.support_email} disabled={saving} onChange={(event) => setValues({ ...values, support_email: event.target.value })} dir="ltr" placeholder="support@example.edu" /></label>
      <label>تلفن پشتیبانی<input type="tel" maxLength={40} value={values.support_phone} disabled={saving} onChange={(event) => setValues({ ...values, support_phone: event.target.value })} dir="ltr" /></label>
      <label className="admin-settings-notice">پیام عمومی اطلاع‌رسانی<textarea rows="4" maxLength={500} value={values.public_notice} disabled={saving} onChange={(event) => setValues({ ...values, public_notice: event.target.value })} placeholder="اختیاری؛ این پیام گردش‌کار یا دسترسی کاربران را تغییر نمی‌دهد." /></label>
      <div className="admin-settings-safety"><Check size={16} /><span>این تنظیمات اطلاع‌رسانی هستند و روی کاربران، گذرواژه‌ها یا تصمیم‌های آکادمیک اثری ندارند. تغییرات در سوابق فعالیت ثبت می‌شوند.</span></div>
      <button className="admin-primary-button" type="submit" disabled={saving}><Save size={16} />{saving ? 'در حال ذخیره…' : 'ذخیره تنظیمات'}</button>
    </form>}
  </section>;
}
