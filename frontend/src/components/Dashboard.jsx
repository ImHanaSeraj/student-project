import React, { useState } from 'react';
import {
  Bell,
  Check,
  CheckCircle2,
  ChevronDown,
  ChevronLeft,
  ClipboardList,
  Clock3,
  Download,
  FileText,
  Handshake,
  Home,
  LogOut,
  Menu,
  MessageSquare,
  MoreHorizontal,
  Settings,
  UserRound,
  Users,
  X,
} from 'lucide-react';
import logo from '../assets/logo.png';
import dashboardBannerArt from '../assets/dashboard-banner-art.png';
import dashboardSidebarCrest from '../assets/dashboard-sidebar-crest.png';
import dashboardSidebarFooter from '../assets/dashboard-sidebar-footer.png';
import ThemeToggle from './ThemeToggle.jsx';

const workflowSteps = [
  {
    title: 'ثبت پروپوزال توسط دانشجو',
    detail: 'دانشجو موضوع پروژه را انتخاب کرده و پروپوزال خود را ارسال می‌کند.',
    date: '۱۴۰۵/۰۸/۱۲ - ۱۰:۳۰',
    icon: FileText,
    state: 'done',
    highlight: true,
    phase: 'مرحله اول',
  },
  {
    title: 'بررسی توسط استاد راهنما',
    detail: 'استاد راهنما پروپوزال را بررسی و نظر خود را اعلام می‌کند.',
    date: '۱۴۰۵/۰۸/۱۵ - ۱۰:۳۰',
    icon: UserRound,
    state: 'done',
    phase: 'مرحله دوم',
  },
  {
    title: 'بررسی توسط مدیر گروه',
    detail: 'مدیر گروه پروپوزال را بررسی کرده و نتیجه را در سامانه ثبت می‌کند.',
    date: '۱۴۰۵/۰۸/۱۶ - ۱۴:۲۰',
    icon: Users,
    state: 'done',
    phase: 'مرحله سوم',
  },
  {
    title: 'تحویل به مسئول ارتباط با صنعت',
    detail: 'پس از تأیید نهایی، پرونده به مسئول ارتباط با صنعت تحویل می‌شود.',
    date: '۱۴۰۵/۰۸/۱۷ - ۰۹:۰۰',
    icon: Handshake,
    state: 'done',
    phase: 'مرحله نهایی',
  },
];

const historyEvents = [
  { title: 'توسط استاد راهنما تأیید شد', date: '۱۴۰۵/۰۸/۱۵ - ۱۰:۳۰', tag: 'تأیید استاد' },
  { title: 'توسط مدیر گروه تأیید شد', date: '۱۴۰۵/۰۸/۱۶ - ۱۴:۲۰', tag: 'تأیید مدیر گروه' },
  { title: 'به مسئول ارتباط با صنعت تحویل داده شد', date: '۱۴۰۵/۰۸/۱۷ - ۰۹:۰۰', tag: 'تحویل نهایی' },
];

const dashboardNav = [
  { label: 'داشبورد', icon: Home },
  { label: 'پروپوزال‌های من', icon: FileText },
  { label: 'پیام‌ها', icon: MessageSquare, count: '۳' },
  { label: 'تنظیمات', icon: Settings },
  { label: 'پروفایل', icon: UserRound },
];

export default function Dashboard({ theme, onThemeChange, onLogout }) {
  const [active, setActive] = useState('داشبورد');
  const [menuOpen, setMenuOpen] = useState(false);
  const [noticeOpen, setNoticeOpen] = useState(false);

  return (
    <div className="dashboard-shell" dir="rtl">
      <aside className={`dash-sidebar ${menuOpen ? 'show' : ''}`}>
        <div className="dash-brand">
          <img className="dash-brand-mark" src={dashboardSidebarCrest} alt="" aria-hidden="true" />
          <strong>سامانه مدیریت</strong>
          <small>پروژه‌های دانشجویی</small>
        </div>

        <nav className="dash-nav" aria-label="منوی پنل کاربری">
          {dashboardNav.map(({ label, icon: Icon, count }) => (
            <button
              type="button"
              key={label}
              className={active === label ? 'selected' : ''}
              aria-current={active === label ? 'page' : undefined}
              onClick={() => { setActive(label); setMenuOpen(false); }}
            >
              <Icon size={21} strokeWidth={1.9} />
              <span>{label}</span>
              {count && <i>{count}</i>}
            </button>
          ))}
        </nav>

        <button type="button" className="dash-nav-logout" onClick={() => { setMenuOpen(false); onLogout(); }}>
          <LogOut size={20} strokeWidth={1.9} />
          <span>خروج از سیستم</span>
        </button>

        <div className="dash-sidebar-bottom">
          <img className="sidebar-footer-art" src={dashboardSidebarFooter} alt="" aria-hidden="true" />
        </div>
      </aside>

      <div className="dash-main">
        <header className="dash-topbar">
          <div className="dash-institution">
            <span>دانشکده ملی مهارت</span>
            <img src={logo} alt="نشان دانشکده ملی مهارت" />
          </div>

          <div className="dash-top-actions">
            <button className="dash-mobile-menu" type="button" onClick={() => setMenuOpen((open) => !open)} aria-label="باز کردن منو" aria-expanded={menuOpen}>
              {menuOpen ? <X size={21} /> : <Menu size={21} />}
            </button>
            <div className="dash-user" tabIndex={0}>
              <span className="avatar" aria-hidden="true">ع‌م</span>
              <span className="dash-user-copy"><strong>علی محمدی</strong><small>دانشجو</small></span>
              <ChevronDown size={17} />
            </div>
            <div className="dash-notification-wrap">
              <button className="dash-icon-btn" type="button" onClick={() => setNoticeOpen((open) => !open)} aria-label="اعلان‌ها" aria-expanded={noticeOpen}>
                <Bell size={20} /><i>۳</i>
              </button>
              {noticeOpen && (
                <div className="notification-pop" role="status">
                  <strong>اعلان‌های اخیر</strong>
                  <p><CheckCircle2 size={17} /> پروپوزال شما توسط استاد راهنما تأیید شد.</p>
                  <p><Clock3 size={17} /> پرونده در انتظار بررسی مدیر گروه است.</p>
                </div>
              )}
            </div>
            <ThemeToggle theme={theme} onChange={onThemeChange} />
          </div>
        </header>

        <main className="dash-content">
          <section className="dash-banner" aria-labelledby="dashboard-title">
            <img className="dash-banner-art" src={dashboardBannerArt} alt="کتاب‌ها، کلاه فارغ‌التحصیلی و پرونده پروپوزال در کنار دانشگاه" />
            <div className="dash-banner-copy">
              <h1 id="dashboard-title">فرآیند بررسی پروپوزال پروژه</h1>
              <p>از ثبت موضوع تا تحویل به مسئول ارتباط با صنعت، در چند مرحله ساده و شفاف</p>
            </div>
          </section>

          <section className="workflow-section" aria-label="مراحل بررسی پروپوزال">
            <div className="workflow-grid">
              {workflowSteps.map(({ title, detail, date, icon: Icon, state, phase, highlight }, index) => (
                <article className={`workflow-card ${state} ${highlight ? 'highlight' : ''}`} key={title}>
                  <span className={`workflow-step-marker ${highlight ? 'highlight' : state}`} aria-label={highlight ? phase : 'انجام شده'}>
                    {highlight ? (index + 1).toLocaleString('fa-IR') : <Check size={22} />}
                  </span>
                  <span className="workflow-icon"><Icon size={31} strokeWidth={1.8} /></span>
                  <h2>{title}</h2>
                  <p>{detail}</p>
                  <div className="workflow-card-foot">
                    <span className={`workflow-phase ${state}`}>{phase}</span>
                    <small>{date}</small>
                  </div>
                </article>
              ))}
            </div>
          </section>

          <section className="dash-bottom-grid" aria-label="جزئیات پروپوزال و تاریخچه">
            <article className="dash-panel detail-panel">
              <header className="panel-heading"><h2><ClipboardList size={22} /> جزئیات پروپوزال</h2><button type="button" aria-label="گزینه‌های بیشتر"><MoreHorizontal size={21} /></button></header>
              <dl>
                <div><dt>موضوع پروژه:</dt><dd>طراحی سامانه هوشمند مدیریت پروژه‌های دانشجویی</dd></div>
                <div><dt>استاد راهنما:</dt><dd>دکتر سهراب رضایی</dd></div>
                <div><dt>مدیر گروه:</dt><dd>دکتر مهدی کریمی</dd></div>
                <div><dt>فایل پروپوزال:</dt><dd><button type="button" className="download-file"><Download size={16} /> دانلود فایل</button></dd></div>
                <div><dt>وضعیت فعلی:</dt><dd><span className="status-pill"><span /> تحویل نهایی به مسئول ارتباط با صنعت</span></dd></div>
              </dl>
            </article>

            <article className="dash-panel history-panel">
              <header className="panel-heading"><h2><Clock3 size={22} /> تاریخچه وضعیت‌ها</h2><button type="button" aria-label="گزینه‌های بیشتر"><MoreHorizontal size={21} /></button></header>
              <div className="history-list">
                {historyEvents.map((event) => (
                  <div className="history-item" key={event.title}>
                    <span className="history-check done"><Check size={15} /></span>
                    <div className="history-info">
                      <strong>{event.title}</strong>
                      <small>{event.date}</small>
                    </div>
                    <span className="history-tag done">{event.tag}</span>
                  </div>
                ))}
              </div>
            </article>
          </section>

          <footer className="dash-footer"><span>© ۱۴۰۵ دانشکده ملی مهارت</span><span>سامانه مدیریت و پیگیری پروپوزال دانشجویی</span></footer>
        </main>
      </div>
    </div>
  );
}
