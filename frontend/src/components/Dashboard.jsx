
import React, { useState } from 'react';

import {
  Bell,
  Check,
  ChevronDown,
  ChevronRight,
  ClipboardList,
  Clock3,
  FileText,
  Handshake,
  Home,
  LogOut,
  Menu,
  MessageSquare,
  MoreHorizontal,
  Settings,
  Search,
  UserRound,
  Users,
  X,
} from 'lucide-react';

import logo from '../assets/logo.png';
import dashboardBannerArt from '../assets/dashboard-banner-art.png';
import dashboardSidebarCrest from '../assets/dashboard-sidebar-crest.png';
import dashboardSidebarFooter from '../assets/dashboard-sidebar-footer.png';
import proposalFormCrest from '../assets/proposal-form-crest.png';
import proposalFormFoliage from '../assets/proposal-form-foliage.png';

import IndustryLiaisonDashboard from './IndustryLiaisonDashboard';
import SupervisorDashboard from './SupervisorDashboard.jsx';
import DepartmentHeadDashboard from './DepartmentHeadDashboard.jsx';
import StudentProfileSummary from './StudentProfileSummary.jsx';
import MyProposals from './MyProposals.jsx';
import ThemeToggle from './ThemeToggle.jsx';
import StudentProfile from './StudentProfile.jsx';
import ProposalForm from './ProposalForm.jsx';

// =====================================================
// برچسب نقش‌ها
// =====================================================

const roleLabels = {
  student: 'دانشجو',
  supervisor: 'استاد راهنما',
  department_head: 'مدیر گروه',
  industry_liaison: 'مسئول ارتباط با صنعت',
  admin: 'مدیر سامانه',
};

// =====================================================
// انتخاب پنل بر اساس نقش‌های کاربر
// =====================================================

export default function Dashboard(props) {
  const { user } = props;

  const roles =
    Array.isArray(user?.roles) && user.roles.length
      ? user.roles
      : user?.role
        ? [user.role]
        : [];

  const availableRoles = roles.filter((role) =>
    ['student', 'supervisor', 'department_head', 'industry_liaison'].includes(role)
  );

  const [selectedRole, setSelectedRole] = useState(
    availableRoles.length === 1 ? availableRoles[0] : null
  );

  if (availableRoles.length === 0) {
    return (
      <div className="role-coming-soon" dir="rtl">
        <div>
          <h1>نقش کاربری مشخص نیست</h1>
          <p>برای این حساب کاربری پنل فعالی تعریف نشده است.</p>
          <button type="button" onClick={props.onLogout}>
            خروج از حساب
          </button>
        </div>
      </div>
    );
  }

  if (availableRoles.length > 1 && !selectedRole) {
    return (
      <RoleSelector
        roles={availableRoles}
        user={user}
        onSelect={setSelectedRole}
        onLogout={props.onLogout}
      />
    );
  }

  const activeRole = availableRoles.includes(selectedRole)
    ? selectedRole
    : availableRoles[0];

  const changeRole = () => setSelectedRole(null);

  if (activeRole === 'industry_liaison') {
    return (
      <IndustryLiaisonDashboard
        {...props}
      />
    );
  }

  if (activeRole === 'supervisor') {
    return (
      <SupervisorDashboard
        {...props}
        onChangeRole={availableRoles.length > 1 ? changeRole : undefined}
      />
    );
  }

  if (activeRole === 'department_head') {
    return (
      <DepartmentHeadDashboard
        {...props}
        onChangeRole={availableRoles.length > 1 ? changeRole : undefined}
      />
    );
  }

  return <StudentDashboard {...props} />;
}

// =====================================================
// صفحه انتخاب پنل برای حساب‌های چندنقشی
// =====================================================

function RoleSelector({ roles, user, onSelect, onLogout }) {
  return (
    <div className="role-selector-page" dir="rtl">
      <div className="role-selector-card">
        <img src={logo} alt="نشان دانشکده ملی مهارت" />

        <span className="role-selector-eyebrow">
          سامانه مدیریت پروپوزال
        </span>

        <h1>انتخاب پنل کاربری</h1>

        <p>
          {user?.name || 'کاربر گرامی'}، حساب شما دارای چند نقش فعال است.
          برای ورود، پنل موردنظر خود را انتخاب کنید.
        </p>

        <div className="role-selector-options">
          {roles.map((role) => (
            <button
              type="button"
              key={role}
              onClick={() => onSelect(role)}
            >
              <span>{roleLabels[role] || role}</span>
              <ChevronRight size={19} />
            </button>
          ))}
        </div>

        <button
          type="button"
          className="role-selector-logout"
          onClick={() => onLogout?.()}
        >
          <LogOut size={18} />
          خروج از حساب
        </button>
      </div>
    </div>
  );
}

// =====================================================
// مراحل گردش کار پروپوزال دانشجو
// =====================================================

const workflowSteps = [
  {
    title: 'ثبت پروپوزال توسط دانشجو',
    detail: 'دانشجو موضوع پروژه را انتخاب کرده و پروپوزال خود را ارسال می‌کند.',
    date: 'در انتظار ثبت',
    icon: FileText,
    state: 'done',
    highlight: true,
    phase: 'مرحله اول',
  },
  {
    title: 'بررسی توسط استاد راهنما',
    detail: 'استاد راهنما پروپوزال را بررسی و نظر خود را اعلام می‌کند.',
    date: 'در انتظار بررسی',
    icon: UserRound,
    state: 'pending',
    phase: 'مرحله دوم',
  },
  {
    title: 'بررسی توسط مدیر گروه',
    detail: 'مدیر گروه پروپوزال را بررسی کرده و نتیجه را در سامانه ثبت می‌کند.',
    date: 'در انتظار بررسی',
    icon: Users,
    state: 'pending',
    phase: 'مرحله سوم',
  },
  {
    title: 'تحویل به مسئول ارتباط با صنعت',
    detail: 'پس از تأیید نهایی، پرونده به مسئول ارتباط با صنعت تحویل می‌شود.',
    date: 'در انتظار تأیید نهایی',
    icon: Handshake,
    state: 'pending',
    phase: 'مرحله نهایی',
  },
];

const historyEvents = [];

const dashboardNav = [
  { label: 'داشبورد', icon: Home },
  { label: 'پروفایل', icon: UserRound },
  { label: 'ثبت پروپوزال', icon: FileText },
  { label: 'پروپوزال‌های من', icon: ClipboardList },
  { label: 'پیام‌ها', icon: MessageSquare },
  { label: 'تنظیمات', icon: Settings },
];

// =====================================================
// داشبورد دانشجو
// =====================================================

function StudentDashboard({
  theme,
  onThemeChange,
  onLogout,
  user,
}) {
  const [active, setActive] = useState('داشبورد');
  const [menuOpen, setMenuOpen] = useState(false);
  const [noticeOpen, setNoticeOpen] = useState(false);

  const userName = user?.name || 'کاربر سامانه';

  const userRoles =
    Array.isArray(user?.roles) && user.roles.length
      ? user.roles
      : [user?.role].filter(Boolean);

  const userRole = userRoles
    .map((role) => roleLabels[role] || role)
    .join('، ');

  const avatarText = userName.trim().charAt(0) || 'ک';

  const navigateTo = (page) => {
    setActive(page);
    setMenuOpen(false);
    setNoticeOpen(false);
  };

  const openProfile = () => navigateTo('پروفایل');
  const openProposals = () => navigateTo('پروپوزال‌های من');
  const openNewProposal = () => navigateTo('ثبت پروپوزال');

  const renderDashboard = () => (
    <>
      <section className="dash-banner" aria-labelledby="dashboard-title">
        <img
          className="dash-banner-art"
          src={dashboardBannerArt}
          alt="کتاب‌ها، کلاه فارغ‌التحصیلی و پرونده پروپوزال در کنار دانشگاه"
        />

        <div className="dash-banner-copy">
          <h1 id="dashboard-title">
            سلام {userName}، خوش آمدید
          </h1>

          <p>
            به سامانه مدیریت و پیگیری پروپوزال پروژه‌های دانشجویی خوش آمدید.
          </p>
        </div>
      </section>

      <section className="workflow-section" aria-label="مراحل بررسی پروپوزال">
        <div className="workflow-grid">
          {workflowSteps.map(
            ({ title, detail, date, icon: Icon, state, phase, highlight }, index) => (
              <article
                className={`workflow-card ${state} ${highlight ? 'highlight' : ''}`}
                key={title}
              >
                <span
                  className={`workflow-step-marker ${highlight ? 'highlight' : state}`}
                  aria-label={phase}
                >
                  {highlight
                    ? (index + 1).toLocaleString('fa-IR')
                    : <Clock3 size={20} />}
                </span>

                <span className="workflow-icon">
                  <Icon size={31} strokeWidth={1.8} />
                </span>

                <h2>{title}</h2>
                <p>{detail}</p>

                <div className="workflow-card-foot">
                  <span className={`workflow-phase ${state}`}>
                    {phase}
                  </span>
                  <small>{date}</small>
                </div>
              </article>
            )
          )}
        </div>
      </section>

      <StudentProfileSummary onEdit={openProfile} />

      <section className="dash-bottom-grid" aria-label="جزئیات پروپوزال و تاریخچه">
        <article className="dash-panel detail-panel">
          <header className="panel-heading">
            <h2>
              <ClipboardList size={22} />
              جزئیات پروپوزال
            </h2>

            <button type="button" aria-label="گزینه‌های بیشتر">
              <MoreHorizontal size={21} />
            </button>
          </header>

          <dl>
            <div>
              <dt>نام دانشجو:</dt>
              <dd>{userName}</dd>
            </div>

            <div>
              <dt>ایمیل:</dt>
              <dd>{user?.email || 'ثبت نشده'}</dd>
            </div>

            <div>
              <dt>نقش کاربر:</dt>
              <dd>{userRole || 'دانشجو'}</dd>
            </div>

            <div>
              <dt>موضوع پروژه:</dt>
              <dd>
                برای مشاهده پروپوزال‌های ثبت‌شده وارد بخش پروپوزال‌های من شوید.
              </dd>
            </div>

            <div>
              <dt>وضعیت فعلی:</dt>
              <dd>
                <span className="status-pill">
                  <span />
                  قابل پیگیری از بخش پروپوزال‌های من
                </span>
              </dd>
            </div>
          </dl>

          <button
            type="button"
            className="dash-view-proposals"
            onClick={openProposals}
          >
            مشاهده پروپوزال‌های من
            <ChevronRight size={17} />
          </button>
        </article>

        <article className="dash-panel history-panel">
          <header className="panel-heading">
            <h2>
              <Clock3 size={22} />
              تاریخچه وضعیت‌ها
            </h2>

            <button type="button" aria-label="گزینه‌های بیشتر">
              <MoreHorizontal size={21} />
            </button>
          </header>

          <div className="history-list">
            {historyEvents.length > 0 ? (
              historyEvents.map((event) => (
                <div className="history-item" key={event.title}>
                  <span className="history-check done">
                    <Check size={15} />
                  </span>

                  <div className="history-info">
                    <strong>{event.title}</strong>
                    <small>{event.date}</small>
                  </div>

                  <span className="history-tag done">
                    {event.tag}
                  </span>
                </div>
              ))
            ) : (
              <p>هنوز فعالیتی برای نمایش ثبت نشده است.</p>
            )}
          </div>
        </article>
      </section>

      <footer className="dash-footer">
        <span>© ۱۴۰۵ دانشکده ملی مهارت</span>
        <span>سامانه مدیریت و پیگیری پروپوزال دانشجویی</span>
      </footer>
    </>
  );

  return (
    <div className={`dashboard-shell ${active === 'ثبت پروپوزال' ? 'proposal-active' : ''}`} dir="rtl">
      <aside className={`dash-sidebar ${menuOpen ? 'show' : ''}`}>
        <div className="dash-brand">
          <img
            className="dash-brand-mark"
            src={active === 'ثبت پروپوزال' ? proposalFormCrest : dashboardSidebarCrest}
            alt=""
            aria-hidden="true"
          />

          <strong>{active === 'ثبت پروپوزال' ? 'سامانه پژوهش و فناوری' : 'سامانه مدیریت'}</strong>
          {active !== 'ثبت پروپوزال' && <small>پروژه‌های دانشجویی</small>}
        </div>

        <nav className="dash-nav" aria-label="منوی پنل کاربری">
          {dashboardNav.map(({ label, icon: Icon }) => (
            <button
              type="button"
              key={label}
              className={active === label ? 'selected' : ''}
              aria-current={active === label ? 'page' : undefined}
              onClick={() => navigateTo(label)}
            >
              <Icon size={21} strokeWidth={1.9} />
              <span>{label}</span>
            </button>
          ))}
        </nav>

        <button
          type="button"
          className="dash-nav-logout"
          onClick={() => {
            setMenuOpen(false);
            onLogout?.();
          }}
        >
          <LogOut size={20} strokeWidth={1.9} />
          <span>خروج از سیستم</span>
        </button>

        <div className="dash-sidebar-bottom">
          <img
            className="sidebar-footer-art"
            src={active === 'ثبت پروپوزال' ? proposalFormFoliage : dashboardSidebarFooter}
            alt=""
            aria-hidden="true"
          />
        </div>
      </aside>

      <div className="dash-main">
        <header className="dash-topbar">
          <div className="dash-institution">
            <span>دانشکده ملی مهارت</span>
            <img src={logo} alt="نشان دانشکده ملی مهارت" />
          </div>

          {active === 'ثبت پروپوزال' && (
            <label className="proposal-dashboard-search">
              <input type="search" placeholder="جستجو در سامانه..." aria-label="جستجو در سامانه" />
              <Search size={20} />
            </label>
          )}

          <div className="dash-top-actions">
            <button
              className="dash-mobile-menu"
              type="button"
              onClick={() => setMenuOpen((open) => !open)}
              aria-label="باز کردن منو"
              aria-expanded={menuOpen}
            >
              {menuOpen ? <X size={21} /> : <Menu size={21} />}
            </button>

            <div className="dash-user" tabIndex={0}>
              <span className="avatar" aria-hidden="true">
                {avatarText}
              </span>

              <span className="dash-user-copy">
                <strong>{userName}</strong>
                <small>{userRole || 'دانشجو'}</small>
              </span>

              <ChevronDown size={17} />
            </div>

            <div className="dash-notification-wrap">
              <button
                className="dash-icon-btn"
                type="button"
                onClick={() => setNoticeOpen((open) => !open)}
                aria-label="اعلان‌ها"
                aria-expanded={noticeOpen}
              >
                <Bell size={20} />
              </button>

              {noticeOpen && (
                <div className="notification-pop" role="status">
                  <strong>اعلان‌های اخیر</strong>
                  <p>در حال حاضر اعلان جدیدی ندارید.</p>
                </div>
              )}
            </div>

            <ThemeToggle theme={theme} onChange={onThemeChange} />
          </div>
        </header>

        <main className="dash-content">
          {active === 'داشبورد' && renderDashboard()}

          {active === 'پروفایل' && <StudentProfile />}

          {active === 'پروپوزال‌های من' && (
            <MyProposals onCreateNew={openNewProposal} />
          )}

          {active === 'ثبت پروپوزال' && (
            <section className="new-proposal-page">
              <ProposalForm
                onBack={openProposals}
                onSuccess={openProposals}
              />
            </section>
          )}

          {active === 'پیام‌ها' && (
            <section className="dash-panel">
              <h2>پیام‌ها</h2>
              <p>هنوز پیامی برای نمایش وجود ندارد.</p>
            </section>
          )}

          {active === 'تنظیمات' && (
            <section className="dash-panel">
              <h2>تنظیمات</h2>
              <p>تنظیمات حساب کاربری در حال آماده‌سازی است.</p>
            </section>
          )}
        </main>
      </div>
    </div>
  );
}
