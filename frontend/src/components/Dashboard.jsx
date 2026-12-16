import React, { useState } from 'react';
import ThemeToggle from './ThemeToggle.jsx';
import {
  Bell, BookOpen, Check, CheckCircle2, ChevronLeft, ClipboardList, Clock3,
  Download, FileCheck2, FileText, GraduationCap, Handshake, Home, LogOut,
  Menu, MessageSquare, PencilLine, Settings, UserRound, Users, X, CircleHelp,
  UploadCloud, Search, MoreHorizontal
} from 'lucide-react';

const steps = [
  { title: 'ثبت پروپوزال توسط دانشجو', detail: 'انتخاب موضوع و بارگذاری فایل پروپوزال', date: '۱۴۰۵/۰۸/۱۲ - ۱۰:۳۰', icon: FileText, state: 'done' },
  { title: 'بررسی توسط استاد راهنما', detail: 'بررسی محتوای پروپوزال و اعلام نظر استاد', date: '۱۴۰۵/۰۸/۱۴ - ۱۲:۲۰', icon: UserRound, state: 'done' },
  { title: 'بررسی توسط مدیر گروه', detail: 'ارزیابی و تأیید نهایی در گروه آموزشی', date: 'در انتظار بررسی', icon: Users, state: 'current' },
  { title: 'تحویل به مسئول ارتباط با صنعت', detail: 'ارسال پرونده پس از تأیید مدیر گروه', date: 'پس از تأیید مرحله قبل', icon: Handshake, state: 'waiting' },
];

export default function Dashboard({ theme, onThemeChange, onLogout }) {
  const [active, setActive] = useState('داشبورد');
  const [menuOpen, setMenuOpen] = useState(false);
  const [noticeOpen, setNoticeOpen] = useState(false);
  const [showUpload, setShowUpload] = useState(false);
  const nav = [
    { label: 'داشبورد', icon: Home }, { label: 'پروپوزال‌های من', icon: FileText },
    { label: 'پیام‌ها', icon: MessageSquare, count: '۳' }, { label: 'راهنما', icon: CircleHelp },
    { label: 'تنظیمات', icon: Settings }, { label: 'پروفایل', icon: UserRound },
  ];
  return <div className="dashboard-shell" dir="rtl">
    <aside className={`dash-sidebar ${menuOpen ? 'show' : ''}`}>
      <div className="dash-brand"><span className="dash-brand-mark"><GraduationCap size={42}/></span><b>سامانه مدیریت</b><small>پروژه‌های دانشجویی</small></div>
      <nav className="dash-nav">{nav.map(({label, icon: Icon, count}) => <button key={label} className={active === label ? 'selected' : ''} onClick={() => {setActive(label);setMenuOpen(false);}}><Icon size={19}/><span>{label}</span>{count && <i>{count}</i>}</button>)}</nav>
      <div className="dash-sidebar-bottom"><div className="sidebar-help"><BookOpen size={22}/><b>نیاز به راهنمایی دارید؟</b><span>راهنمای سامانه را مطالعه کنید.</span><button onClick={() => setActive('راهنما')}>مشاهده راهنما <ChevronLeft size={15}/></button></div><button className="logout-btn" onClick={onLogout}><LogOut size={18}/> خروج از سامانه</button></div>
    </aside>
    <div className="dash-main">
      <header className="dash-topbar"><button className="dash-mobile-menu" onClick={() => setMenuOpen(!menuOpen)} aria-label="منو">{menuOpen ? <X/> : <Menu/>}</button><div className="dash-user"><div className="avatar">ع‌م</div><div><b>علی محمدی</b><small>دانشجو</small></div><ChevronLeft size={16}/></div><div className="dash-top-actions"><button className="dash-icon-btn" onClick={() => setNoticeOpen(!noticeOpen)} aria-label="اعلان‌ها"><Bell size={20}/><i>۲</i></button>{noticeOpen && <div className="notification-pop"><b>اعلان‌های اخیر</b><p><CheckCircle2/> پروپوزال شما توسط استاد راهنما تأیید شد.</p><p><Clock3/> پرونده در انتظار بررسی مدیر گروه است.</p></div>}<ThemeToggle theme={theme} onChange={onThemeChange}/><span className="university-name">دانشگاه ملی مهارت و نوآوری</span><span className="university-seal"><GraduationCap size={30}/></span></div></header>
      <main className="dash-content">
        <section className="dash-banner"><div><span className="eyebrow">پنل کاربری دانشجو</span><h1>فرآیند بررسی پروپوزال پروژه</h1><p>از ثبت موضوع تا تحویل به مسئول ارتباط با صنعت، در چند مرحله ساده و شفاف</p></div><div className="banner-art"><div className="art-circle"><GraduationCap size={76}/><FileCheck2 size={62}/><BookOpen size={48}/></div></div></section>
        <div className="dash-welcome-row"><div><h2>{active === 'داشبورد' ? 'سلام، علی عزیز 👋' : active}</h2><p>{active === 'داشبورد' ? 'از این بخش می‌توانید وضعیت پروپوزال خود را مشاهده و پیگیری کنید.' : 'این بخش در نسخه نمایشی سامانه قرار دارد.'}</p></div><button className="dash-primary" onClick={() => setShowUpload(true)}><PencilLine size={17}/> ثبت پروپوزال جدید</button></div>
        <section className="progress-overview"><div className="progress-copy"><span className="status-pill"><span/> در حال بررسی</span><h3>وضعیت پروپوزال شما</h3><p>پروژه طراحی سامانه هوشمند مدیریت پروژه‌های دانشجویی</p><div className="progress-track"><span style={{width:'58%'}}/></div><small>۲ مرحله از ۴ مرحله انجام شده است <b>۵۸٪</b></small></div><div className="progress-stat"><div className="progress-ring"><strong>۲/۴</strong><span>مرحله انجام‌شده</span></div></div></section>
        <section className="workflow-section"><div className="dash-section-title"><div><h3>مراحل گردش‌کار پروپوزال</h3><p>وضعیت پرونده در هر مرحله به‌روزرسانی می‌شود.</p></div><button className="text-action" onClick={() => setActive('پروپوزال‌های من')}>مشاهده جزئیات <ChevronLeft size={16}/></button></div><div className="workflow-grid">{steps.map(({title,detail,date,icon:Icon,state},i)=><article key={title} className={`workflow-card ${state}`}><div className="workflow-card-top"><span className="workflow-icon"><Icon size={26}/></span><span className="workflow-number">{state === 'done' ? <Check size={18}/> : (i+1).toLocaleString('fa-IR')}</span></div><span className="workflow-step">مرحله {(i+1).toLocaleString('fa-IR')}</span><h4>{title}</h4><p>{detail}</p><div className="workflow-card-foot"><span>{date}</span>{state === 'done' ? <b className="mini-done">تأیید شد</b> : state === 'current' ? <b className="mini-current">در حال بررسی</b> : <b className="mini-wait">در انتظار</b>}</div></article>)}</div></section>
        <section className="dash-bottom-grid"><article className="dash-panel history-panel"><div className="panel-heading"><h3><Clock3 size={19}/> تاریخچه وضعیت‌ها</h3><button aria-label="بیشتر"><MoreHorizontal/></button></div><div className="history-list">{steps.filter(s=>s.state!=='waiting').map((s,i)=><div className="history-item" key={s.title}><span className={`history-check ${s.state}`}><Check size={15}/></span><div className="history-info"><b>{s.state==='current'?'در انتظار بررسی مدیر گروه':s.title+'؛ تأیید شد'}</b><small>{s.date}</small></div><span className={`history-tag ${s.state}`}>{s.state==='current'?'در انتظار':'تکمیل‌شده'}</span></div>)}</div></article>
          <article className="dash-panel detail-panel"><div className="panel-heading"><h3><ClipboardList size={19}/> جزئیات پروپوزال</h3><button aria-label="بیشتر"><MoreHorizontal/></button></div><dl><div><dt>موضوع پروژه:</dt><dd>طراحی سامانه هوشمند مدیریت پروژه‌های دانشجویی</dd></div><div><dt>استاد راهنما:</dt><dd>دکتر سهراب رضایی</dd></div><div><dt>مدیر گروه:</dt><dd>دکتر مهدی کریمی</dd></div><div><dt>فایل پروپوزال:</dt><dd><button className="download-file"><Download size={15}/> دانلود فایل</button></dd></div><div><dt>وضعیت فعلی:</dt><dd><span className="status-pill"><span/> بررسی مدیر گروه</span></dd></div></dl></article></section>
        <footer className="dash-footer">© ۱۴۰۵ سامانه مدیریت و پیگیری پروپوزال دانشگاهی <span>نسخه نمایشی رابط کاربری</span></footer>
      </main>
    </div>
    {showUpload && <div className="dash-modal-backdrop" onClick={e=>e.target===e.currentTarget&&setShowUpload(false)}><div className="dash-modal"><button className="dash-modal-close" onClick={()=>setShowUpload(false)}><X/></button><span className="upload-modal-icon"><UploadCloud size={30}/></span><h3>ثبت پروپوزال جدید</h3><p>فرم ثبت پروپوزال در مرحله اتصال به بک‌اند تکمیل خواهد شد.</p><label>عنوان پیشنهادی پروژه<input placeholder="عنوان پروپوزال را وارد کنید"/></label><label>فایل پروپوزال<div className="fake-upload"><UploadCloud size={20}/> انتخاب فایل (نمایشی)</div></label><button className="dash-primary" onClick={()=>setShowUpload(false)}>متوجه شدم</button></div></div>}
  </div>;
}
