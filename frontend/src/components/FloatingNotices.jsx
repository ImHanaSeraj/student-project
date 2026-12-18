import { useEffect, useState } from 'react';
import { ArrowUpLeft, BellRing, CheckCircle2, FileText, X } from 'lucide-react';
import '../styles/floating-notices.css';

const NOTICES = [
  { icon: FileText, label: 'راهنمای ثبت', title: 'پروپوزال خود را با خیال راحت ثبت کنید', text: 'پیش از ارسال نهایی، فایل و اطلاعات فرم را یک‌بار مرور کنید.' },
  { icon: CheckCircle2, label: 'پیگیری آسان', title: 'وضعیت درخواست همیشه در دسترس شماست', text: 'با کد رهگیری، مراحل بررسی پروپوزال را دنبال کنید.' },
  { icon: BellRing, label: 'یادآوری سامانه', title: 'اطلاعیه‌های درخواست را بررسی کنید', text: 'آخرین توضیحات و نتیجه‌ها را در پنل کاربری ببینید.' },
];

export default function FloatingNotices() {
  const [index, setIndex] = useState(-1);
  const notice = NOTICES[index];
  const NoticeIcon = notice?.icon;

  useEffect(() => {
    if (index < -1) return undefined;
    const timer = window.setTimeout(() => {
      setIndex((current) => current === -1 ? 0 : current < NOTICES.length - 1 ? current + 1 : -2);
    }, index === -1 ? 2400 : 6800);
    return () => window.clearTimeout(timer);
  }, [index]);

  if (!notice) return null;

  return (
    <aside className="floating-notice" key={index} aria-label="راهنمای سامانه">
      <span className="floating-notice-icon"><NoticeIcon size={21} strokeWidth={1.9} /></span>
      <div className="floating-notice-content" aria-live="polite">
        <span className="floating-notice-label">{notice.label}</span>
        <h2>{notice.title}</h2>
        <p>{notice.text}</p>
      </div>
      <button className="floating-notice-link" type="button" onClick={() => document.getElementById('steps')?.scrollIntoView({ behavior: 'smooth', block: 'center' })} aria-label="رفتن به مراحل ثبت پروپوزال">
        <ArrowUpLeft size={17} />
      </button>
      <button className="floating-notice-close" type="button" onClick={() => setIndex((current) => current < NOTICES.length - 1 ? current + 1 : -2)} aria-label="بستن اعلان">
        <X size={15} />
      </button>
    </aside>
  );
}
