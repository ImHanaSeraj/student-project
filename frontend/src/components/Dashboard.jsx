
import React, { lazy, Suspense, useEffect, useState } from 'react';
import { clearActiveRolePreference, readActiveRolePreference, saveActiveRolePreference } from '../lib/activeRolePreference.js';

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
  KeyRound,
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

import StudentProfileSummary from './StudentProfileSummary.jsx';
import ThemeToggle from './ThemeToggle.jsx';
import SuccessMark from './SuccessMark.jsx';
import InternalNotifications from './InternalNotifications.jsx';

const IndustryLiaisonDashboard = lazy(() => import('./IndustryLiaisonDashboard.jsx'));
const SupervisorDashboard = lazy(() => import('./SupervisorDashboard.jsx'));
const DepartmentHeadDashboard = lazy(() => import('./DepartmentHeadDashboard.jsx'));
const AdminDashboard = lazy(() => import('./AdminDashboard.jsx'));
const MyProposals = lazy(() => import('./MyProposals.jsx'));
const StudentProfile = lazy(() => import('./StudentProfile.jsx'));
const ProposalForm = lazy(() => import('./ProposalForm.jsx'));

function PanelLoading() {
  return <div className="app-loading" dir="rtl" role="status" aria-live="polite"><span className="app-loading-spinner" aria-hidden="true" /><span>در حال آماده‌سازی پنل...</span></div>;
}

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
    ['student', 'supervisor', 'department_head', 'industry_liaison', 'admin'].includes(role)
  );

  let rolePreferenceStorage = null;
  try {
    rolePreferenceStorage = window.sessionStorage;
  } catch {
    // Session storage can be restricted; role selection remains available without persistence.
  }

  const [selectedRole, setSelectedRole] = useState(() => (
    availableRoles.length === 1
      ? availableRoles[0]
      : readActiveRolePreference(rolePreferenceStorage, user, availableRoles)
  ));

  if (availableRoles.length === 0) {
    return (
      <div className="role-coming-soon" dir="rtl">
        <div>
          <h1>نقش کاربری مشخص نیست</h1>
          <p>برای این حساب کاربری پنل فعالی تعریف نشده است.</p>
          <button type="button" onClick={props.onChangePassword}>
            تغییر رمز عبور
          </button>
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
        onSelect={(role) => {
          setSelectedRole(role);
          saveActiveRolePreference(rolePreferenceStorage, user, role, availableRoles);
        }}
        onLogout={props.onLogout}
        onChangePassword={props.onChangePassword}
      />
    );
  }

  const activeRole = availableRoles.includes(selectedRole)
    ? selectedRole
    : availableRoles[0];

  const changeRole = () => {
    clearActiveRolePreference(rolePreferenceStorage, user);
    setSelectedRole(null);
  };

  if (activeRole === 'admin') {
    return (
      <Suspense fallback={<PanelLoading />}>
        <AdminDashboard
          {...props}
          onChangeRole={availableRoles.length > 1 ? changeRole : undefined}
        />
      </Suspense>
    );
  }

  if (activeRole === 'industry_liaison') {
    return (
      <Suspense fallback={<PanelLoading />}>
        <IndustryLiaisonDashboard {...props} />
      </Suspense>
    );
  }

  if (activeRole === 'supervisor') {
    return (
      <Suspense fallback={<PanelLoading />}>
        <SupervisorDashboard
          {...props}
          onChangeRole={availableRoles.length > 1 ? changeRole : undefined}
        />
      </Suspense>
    );
  }

  if (activeRole === 'department_head') {
    return (
      <Suspense fallback={<PanelLoading />}>
        <DepartmentHeadDashboard
          {...props}
          onChangeRole={availableRoles.length > 1 ? changeRole : undefined}
        />
      </Suspense>
    );
  }

  return <StudentDashboard {...props} />;
}

// =====================================================
// صفحه انتخاب پنل برای حساب‌های چندنقشی
// =====================================================

function RoleSelector({ roles, user, onSelect, onLogout, onChangePassword }) {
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
          {user?.email && <><br /><bdi dir="ltr">{user.email}</bdi></>}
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

        <div className="role-selector-actions">
          <button type="button" className="role-selector-security" onClick={onChangePassword}>
            <KeyRound size={17} />
            تغییر رمز عبور
          </button>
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
    </div>
  );
}

// =====================================================
// مراحل گردش کار پروپوزال دانشجو
// =====================================================

const workflowSteps = [
  {
    title: 'ثبت و ارسال پروپوزال',
    detail: 'اطلاعات پروژه را تکمیل کنید و برای بررسی بفرستید.',
    icon: FileText,
    phase: 'ثبت دانشجو',
  },
  {
    title: 'بررسی استاد راهنما',
    detail: 'استاد راهنما موضوع و محتوای پروپوزال را بررسی می‌کند.',
    icon: UserRound,
    phase: 'بررسی تخصصی',
  },
  {
    title: 'بررسی مدیر گروه',
    detail: 'مدیر گروه نتیجه بررسی نهایی گروه آموزشی را ثبت می‌کند.',
    icon: Users,
    phase: 'تأیید گروه',
  },
  {
    title: 'تأیید نهایی',
    detail: 'پس از تأیید مدیر گروه، نتیجه نهایی در سامانه ثبت می‌شود.',
    icon: Handshake,
    phase: 'پایان فرایند',
  },
];

const historyEvents = [];

const dashboardNav = [
  { label: 'داشبورد', icon: Home },
  { label: 'پروفایل', icon: UserRound },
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
  onChangePassword,
  user,
}) {
  const [active, setActive] = useState('داشبورد');
  const [menuOpen, setMenuOpen] = useState(false);
  const [noticeOpen, setNoticeOpen] = useState(false);
  const [proposalSuccess, setProposalSuccess] = useState(false);
  const [proposalSuccessMessage, setProposalSuccessMessage] = useState('پروپوزال با موفقیت ارسال شد.');
  const [proposalToEdit, setProposalToEdit] = useState(null);

  useEffect(() => {
    if (!proposalSuccess) return undefined;
    const timer = window.setTimeout(() => setProposalSuccess(false), 5200);
    return () => window.clearTimeout(timer);
  }, [proposalSuccess]);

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
  const openNewProposal = () => {
    setProposalToEdit(null);
    navigateTo('ثبت پروپوزال');
  };
  const openProposalForEdit = (proposal) => {
    setProposalToEdit(proposal);
    navigateTo('ثبت پروپوزال');
  };
  const backFromProposalForm = () => {
    setProposalToEdit(null);
    openProposals();
  };
  const handleProposalSuccess = (_proposal, attachmentWarning = '') => {
    const wasResubmission = Boolean(proposalToEdit);
    setProposalToEdit(null);
    setProposalSuccessMessage(attachmentWarning
      ? `${attachmentWarning} فایل را می‌توانید از جزئیات پروپوزال دوباره بارگذاری کنید.`
      : wasResubmission ? 'اصلاحات ثبت شد و همان پروپوزال دوباره به جریان بررسی بازگشت.' : 'پروپوزال با موفقیت ارسال شد.');
    setProposalSuccess(true);
    openProposals();
  };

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

      <section className="workflow-section" aria-labelledby="workflow-guide-title">
        <header className="workflow-heading">
          <div>
            <span className="workflow-kicker">راهنمای مراحل ثبت</span>
            <h2 id="workflow-guide-title">از ثبت پروپوزال تا تأیید نهایی</h2>
            <p>با روند بررسی و تأیید پروپوزال در سامانه آشنا شوید.</p>
          </div>
          <button type="button" className="workflow-start-button" onClick={openNewProposal}>
            <FileText size={17} />
            <span>ثبت پروپوزال</span>
          </button>
        </header>
        <ol className="workflow-grid">
          {workflowSteps.map(({ title, detail, icon: Icon, phase }, index) => (
            <li className="workflow-card guide-step-card" key={title}>
              <span className="workflow-step-marker guide-step-marker" aria-hidden="true">
                {(index + 1).toLocaleString('fa-IR')}
              </span>
              <span className="workflow-icon">
                <Icon size={31} strokeWidth={1.8} />
              </span>
              <h3>{title}</h3>
              <p>{detail}</p>
              <div className="workflow-card-foot">
                <span className="workflow-phase guide-step-phase">{phase}</span>
              </div>
            </li>
          ))}
        </ol>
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
      {proposalSuccess && <div className="success-feedback-toast" role="status" aria-live="polite"><SuccessMark /><span>{proposalSuccessMessage}</span><button type="button" className="success-feedback-dismiss" onClick={() => setProposalSuccess(false)} aria-label="بستن پیام موفقیت"><X size={16} /></button></div>}
      {menuOpen && <button className="dash-sidebar-overlay" type="button" aria-label="بستن منو" onClick={() => setMenuOpen(false)} />}
      <aside className={`dash-sidebar ${menuOpen ? 'show' : ''}`}>
        <div className="dash-brand">
          <img
            className="dash-brand-mark"
            src={logo}
            alt="نشان دانشگاه ملی مهارت"
          />
          <strong>دانشگاه ملی مهارت</strong>
        </div>

        <nav className="dash-nav" aria-label="منوی پنل کاربری">
          {dashboardNav.map(({ label, icon: Icon }) => (
            <button
              type="button"
              key={label}
              className={active === label || (active === 'ثبت پروپوزال' && label === 'پروپوزال‌های من') ? 'selected' : ''}
              aria-current={active === label || (active === 'ثبت پروپوزال' && label === 'پروپوزال‌های من') ? 'page' : undefined}
              onClick={() => navigateTo(label)}
            >
              <Icon size={21} strokeWidth={1.9} />
              <span>{label}</span>
            </button>
          ))}
        </nav>

        <div className="dash-sidebar-bottom">
          <span>سامانه مدیریت پروپوزال</span>
          <button
            type="button"
            className="dash-nav-logout"
            onClick={() => {
              setMenuOpen(false);
              onLogout?.();
            }}
          >
            <LogOut size={19} strokeWidth={1.9} />
            <span>خروج از حساب کاربری</span>
          </button>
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

            <InternalNotifications theme={theme} />

            <ThemeToggle theme={theme} onChange={onThemeChange} />
          </div>
        </header>

        <main className="dash-content page-transition" key={active}>
          <Suspense fallback={<PanelLoading />}>
            {active === 'داشبورد' && renderDashboard()}

            {active === 'پروفایل' && <StudentProfile />}

            {active === 'پروپوزال‌های من' && (
              <MyProposals onCreateNew={openNewProposal} onEditProposal={openProposalForEdit} />
            )}

            {active === 'ثبت پروپوزال' && (
              <section className="new-proposal-page">
                <ProposalForm
                  onBack={backFromProposalForm}
                  onSuccess={handleProposalSuccess}
                  proposalToEdit={proposalToEdit}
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
              <section className="dash-panel student-account-settings">
                <div>
                  <h2>امنیت حساب</h2>
                  <p>تغییر رمز عبور حساب شما و پایان دادن به نشست‌های قبلی.</p>
                </div>
                <button type="button" className="btn btn-outline" onClick={onChangePassword}><KeyRound size={17} /> تغییر رمز عبور</button>
              </section>
            )}
          </Suspense>
        </main>
      </div>
    </div>
  );
}
