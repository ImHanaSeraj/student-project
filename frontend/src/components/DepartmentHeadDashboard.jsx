import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
  BarChart3,
  Bell,
  BookOpen,
  Check,
  CheckCircle2,
  ChevronLeft,
  ClipboardList,
  Clock3,
  FileCheck2,
  FileText,
  Home,
  KeyRound,
  LogOut,
  Menu,
  MessageSquare,
  RefreshCw,
  Search,
  Settings,
  Users,
  X,
  XCircle,
  UserRound,
} from 'lucide-react';
import ThemeToggle from './ThemeToggle.jsx';
import InternalNotifications from './InternalNotifications.jsx';
import { getEmptyListMessage } from '../lib/emptyListMessage.js';
import SkeletonCards from './SkeletonCards.jsx';
import useModalAccessibility from '../hooks/useModalAccessibility.js';
import SuccessMark from './SuccessMark.jsx';
import {
  downloadDepartmentProposalFile,
  getDepartmentHeadProposals,
  isApiAbortError,
  reviewProposalByDepartmentHead,
} from '../services/api';
import departmentHeadBanner from '../assets/department-head-banner.jpg';
import departmentHeadCrest from '../assets/department-head-crest.jpg';
import '../styles/department-head-dashboard.css';
import { filterProposalRecords, sortList } from '../lib/dataListControls.js';

const EMPTY_STATS = { total: 0, pending: 0, approved: 0, rejected: 0 };

const decisionLabels = {
  approved: 'تأیید',
  revision_requested: 'درخواست اصلاح',
  rejected: 'رد نهایی',
};

const stageLabels = {
  supervisor: 'استاد راهنما',
  department_head: 'مدیر گروه',
};

const statusLabels = {
  submitted: 'ثبت پروپوزال',
  supervisor_review: 'در انتظار بررسی استاد',
  supervisor_approved: 'در انتظار بررسی مدیر گروه',
  department_review: 'در انتظار بررسی مدیر گروه',
  approved: 'تأییدشده',
  revision_requested: 'درخواست اصلاح',
  rejected: 'رد نهایی',
};

const sectionItems = [
  { id: 'dashboard', label: 'داشبورد', icon: Home },
  { id: 'proposals', label: 'پروپوزال‌های گروه', icon: ClipboardList },
  { id: 'reports', label: 'گزارش‌ها', icon: BarChart3 },
  { id: 'messages', label: 'پیام‌ها و یادداشت‌ها', icon: MessageSquare },
  { id: 'settings', label: 'تنظیمات', icon: Settings },
  { id: 'profile', label: 'پروفایل', icon: UserRound },
];

function formatDate(value) {
  if (!value) return 'تاریخ نامشخص';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? 'تاریخ نامشخص' : date.toLocaleDateString('fa-IR');
}

export default function DepartmentHeadDashboard({
  user,
  theme = 'light',
  onThemeChange,
  onLogout,
  onChangeRole,
  onChangePassword,
}) {
  const [proposals, setProposals] = useState([]);
  const [academicGroup, setAcademicGroup] = useState('');
  const [statistics, setStatistics] = useState(EMPTY_STATS);
  const [statisticsReady, setStatisticsReady] = useState(false);
  const [activity, setActivity] = useState([]);
  const [reviewHistory, setReviewHistory] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [selectedProposal, setSelectedProposal] = useState(null);
  const reviewDialogRef = useRef(null);
  const [decision, setDecision] = useState('approved');
  const [comments, setComments] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [downloadingFileIds, setDownloadingFileIds] = useState(() => new Set());
  const downloadingFileIdsRef = useRef(new Set());
  const [message, setMessage] = useState('');
  const [activeSection, setActiveSection] = useState('dashboard');
  const [proposalSearch, setProposalSearch] = useState('');
  const [proposalStatus, setProposalStatus] = useState('');
  const [proposalSort, setProposalSort] = useState({ by: 'date', direction: 'desc' });
  const [menuOpen, setMenuOpen] = useState(false);

  useModalAccessibility({
    open: Boolean(selectedProposal),
    containerRef: reviewDialogRef,
    onEscape: () => { if (!submitting) setSelectedProposal(null); },
  });

  const visibleProposals = useMemo(() => {
    const filtered = filterProposalRecords(proposals, { query: proposalSearch, status: proposalStatus });
    return sortList(filtered, {
      direction: proposalSort.direction,
      getValue: (proposal) => proposalSort.by === 'title' ? proposal.title : proposalSort.by === 'student' ? proposal.student?.name : proposalSort.by === 'status' ? statusLabels[proposal.status] || proposal.status : proposal.submitted_at,
    });
  }, [proposals, proposalSearch, proposalStatus, proposalSort]);

  const loadProposals = async () => {
    try {
      setLoading(true);
      setError('');
      const response = await getDepartmentHeadProposals();
      setProposals(Array.isArray(response?.proposals) ? response.proposals : []);
      setAcademicGroup(response?.academic_group || '');
      setStatistics({ ...EMPTY_STATS, ...(response?.statistics || {}) });
      setStatisticsReady(Boolean(response?.statistics));
      setActivity(Array.isArray(response?.activity) ? response.activity : []);
      setReviewHistory(Array.isArray(response?.reviewHistory) ? response.reviewHistory : []);
    } catch (err) {
      setStatisticsReady(false);
      setError(err.message || 'دریافت اطلاعات گروه ناموفق بود.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadProposals();
  }, []);

  const notes = useMemo(() => reviewHistory.map((record) => ({
    ...record,
    proposalTitle: record.proposal?.title || 'پروپوزال بدون عنوان',
    proposalId: record.proposal_id,
  })), [reviewHistory]);

  const openSection = (section) => {
    setActiveSection(section);
    setMenuOpen(false);
  };

  const downloadProposalFile = async (file) => {
    const fileId = String(file.id);
    if (downloadingFileIdsRef.current.has(fileId)) return;
    downloadingFileIdsRef.current.add(fileId);
    setDownloadingFileIds((current) => new Set(current).add(fileId));
    try {
      const blob = await downloadDepartmentProposalFile(selectedProposal.id, file.id);
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = file.original_name || 'proposal-file';
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (err) {
      if (!isApiAbortError(err)) setMessage(err.message || 'دریافت فایل پروپوزال ناموفق بود.');
    } finally {
      downloadingFileIdsRef.current.delete(fileId);
      setDownloadingFileIds((current) => { const next = new Set(current); next.delete(fileId); return next; });
    }
  };

  const startReview = (proposal) => {
    setSelectedProposal(proposal);
    setDecision('approved');
    setComments('');
    setMessage('');
  };

  const submitReview = async (event) => {
    event.preventDefault();
    if (!selectedProposal) return;
    if (decision !== 'approved' && !comments.trim()) {
      setMessage('برای درخواست اصلاح یا رد پروپوزال، ثبت توضیحات الزامی است.');
      return;
    }

    try {
      setSubmitting(true);
      setMessage('');
      await reviewProposalByDepartmentHead(selectedProposal.id, {
        decision,
        comments: comments.trim() || null,
      });
      setMessage(decision === 'approved'
        ? 'پروپوزال تأیید شد و در فهرست مسئول ارتباط با صنعتِ مرتبط با گروه قرار گرفت.'
        : 'تصمیم مدیر گروه با موفقیت ثبت شد.');
      setSelectedProposal(null);
      setComments('');
      setDecision('approved');
      await loadProposals();
    } catch (err) {
      setMessage(err.message || 'ثبت تصمیم ناموفق بود.');
    } finally {
      setSubmitting(false);
    }
  };

  const pendingCards = [
    { key: 'rejected', title: 'پروپوزال با رد نهایی', value: statistics.rejected, icon: XCircle, tone: 'red' },
    { key: 'approved', title: 'پروپوزال تأیید شده', value: statistics.approved, icon: CheckCircle2, tone: 'green' },
    { key: 'total', title: 'کل پروپوزال‌های گروه', value: statistics.total, icon: ClipboardList, tone: 'blue' },
    { key: 'pending', title: 'پروپوزال در انتظار بررسی', value: statistics.pending, icon: Clock3, tone: 'purple' },
  ];

  const getActivityTitle = (status) => ({
    submitted: 'پروپوزال جدید ثبت شد',
    supervisor_review: 'پروپوزال در انتظار بررسی استاد است',
    supervisor_approved: 'پروپوزال برای بررسی گروه ارجاع شد',
    department_review: 'پروپوزال در انتظار بررسی گروه است',
    approved: 'پروپوزال تأیید شد',
    revision_requested: 'درخواست اصلاح پروپوزال ثبت شد',
    rejected: 'رد نهایی پروپوزال ثبت شد',
  }[status] || 'پروپوزال به‌روزرسانی شد');

  const renderStats = () => (
    <section className="dh-stats-grid" aria-label="آمار پروپوزال‌های گروه">
      {pendingCards.map(({ key, title, value, icon: Icon, tone }) => (
        <article className={`dh-stat-card dh-tone-${tone}`} key={key}>
          <div className="dh-stat-icon"><Icon size={24} strokeWidth={2.6} /></div>
          <strong className="dh-stat-value">{statisticsReady ? value : '—'}</strong>
          <span className="dh-stat-title">{title}</span>
          <span className="dh-stat-wave" />
        </article>
      ))}
    </section>
  );

  const renderActivity = () => (
    <section className="dh-panel dh-activity-panel">
      <div className="dh-panel-heading">
        <div className="dh-panel-heading-title"><Clock3 size={23} /><h2>آخرین فعالیت‌ها</h2></div>
        <button className="dh-soft-link" type="button" onClick={() => openSection('proposals')}>
          مشاهده همه <ChevronLeft size={16} />
        </button>
      </div>
      {activity.length ? (
        <div className="dh-timeline">
          {activity.slice(0, 3).map((item) => (
            <article className="dh-timeline-item" key={item.id}>
              <span className={`dh-timeline-icon dh-status-${item.status}`}>
                {item.status === 'approved' ? <CheckCircle2 size={19} /> : item.status === 'rejected' ? <XCircle size={19} /> : item.status === 'revision_requested' ? <FileText size={19} /> : <FileCheck2 size={19} />}
              </span>
              <div className="dh-timeline-copy">
                <strong>{getActivityTitle(item.status)}</strong>
                <span>{item.title || 'پروپوزال بدون عنوان'}{item.student?.name ? ` · ${item.student.name}` : ''}</span>
                <time>{formatDate(item.updated_at)}</time>
              </div>
              <span className="dh-timeline-dot" />
            </article>
          ))}
        </div>
      ) : <EmptyState text={statisticsReady ? 'هنوز فعالیتی برای این گروه ثبت نشده است.' : 'با اتصال سامانه، فعالیت‌های گروه نمایش داده می‌شود.'} />}
    </section>
  );

  const renderOverview = () => {
    const approvalRate = statisticsReady
      ? (statistics.total ? Math.round((statistics.approved / statistics.total) * 100) : 0)
      : null;
    return (
      <>
        <section className="dh-hero">
          <img className="dh-hero-art" src={departmentHeadBanner} alt="فضای دانشگاهی و کتاب‌های آموزشی" />
          <div className="dh-hero-copy">
            <h1>به پنل مدیریت گروه خوش آمدید</h1>
            <p>در این بخش می‌توانید پروپوزال‌های گروه خود را بررسی و مدیریت کنید.</p>
            <button type="button" className="dh-guide-button" onClick={() => openSection('proposals')}>
              مشاهده پروپوزال‌ها <BookOpen size={18} />
            </button>
          </div>
        </section>
        {renderStats()}
        <section className="dh-overview-grid">
          <section className="dh-panel dh-status-panel">
            <div className="dh-panel-heading">
              <div className="dh-panel-heading-title"><BarChart3 size={23} /><h2>وضعیت بررسی‌های گروه</h2></div>
            </div>
            <div className="dh-status-content">
              <div className="dh-status-breakdown">
                <div><span className="dh-status-key dh-key-approved" /><strong>{statisticsReady ? statistics.approved : '—'}</strong><span>تأیید شده</span></div>
                <div><span className="dh-status-key dh-key-pending" /><strong>{statisticsReady ? statistics.pending : '—'}</strong><span>در انتظار بررسی</span></div>
                <div><span className="dh-status-key dh-key-rejected" /><strong>{statisticsReady ? statistics.rejected : '—'}</strong><span>رد نهایی</span></div>
              </div>
              <div className="dh-donut-wrap">
                <div className="dh-donut" style={{ '--dh-rate': `${approvalRate ?? 0}%` }}>
                  <div><strong>{approvalRate === null ? '—' : `${approvalRate}٪`}</strong><span>نرخ تأیید</span></div>
                </div>
              </div>
            </div>
          </section>
          {renderActivity()}
        </section>
      </>
    );
  };

  const renderProposalList = () => {
    const emptyMessage = getEmptyListMessage({
      total: proposals.length,
      filters: { query: proposalSearch, status: proposalStatus },
      empty: 'پروپوزالی در صف بررسی نیست.',
      filtered: 'با جست‌وجو یا فیلتر فعلی نتیجه‌ای پیدا نشد.',
    });
    return (
    <section className="dh-section-page">
      <div className="dh-page-heading">
        <div><h1>پروپوزال‌های گروه</h1><p>پروپوزال‌هایی که در مرحله بررسی مدیر گروه قرار دارند.</p></div>
        <button className="dh-outline-button" type="button" onClick={loadProposals}><RefreshCw size={17} /> به‌روزرسانی</button>
      </div>
      <div className="dh-section-count"><ClipboardList size={18} /><span>{visibleProposals.length} پروپوزال مطابق فیلتر در صف بررسی</span></div>
      {proposals.length > 0 && <div className="dh-data-controls">
        <label>جست‌وجوی عنوان، دانشجو یا کد رهگیری<input type="search" aria-label="جست‌وجوی پروپوزال‌های گروه بر اساس عنوان، دانشجو یا کد رهگیری" value={proposalSearch} onChange={(event) => setProposalSearch(event.target.value)} placeholder="عنوان، نام دانشجو یا کد رهگیری" /></label>
        <label>فیلتر وضعیت<select aria-label="فیلتر وضعیت پروپوزال‌های گروه" value={proposalStatus} onChange={(event) => setProposalStatus(event.target.value)}><option value="">همه وضعیت‌ها</option><option value="supervisor_approved">تأیید استاد</option><option value="department_review">در انتظار بررسی گروه</option></select></label>
        <label>مرتب‌سازی بر اساس<select aria-label="مرتب‌سازی پروپوزال‌های گروه بر اساس" value={proposalSort.by} onChange={(event) => setProposalSort((current) => ({ ...current, by: event.target.value }))}><option value="date">تاریخ ارسال</option><option value="title">عنوان</option><option value="student">دانشجو</option><option value="status">وضعیت</option></select></label>
        <button type="button" aria-label={`تغییر جهت مرتب‌سازی: ${proposalSort.direction === 'asc' ? 'صعودی' : 'نزولی'}`} onClick={() => setProposalSort((current) => ({ ...current, direction: current.direction === 'asc' ? 'desc' : 'asc' }))}>{proposalSort.direction === 'asc' ? 'صعودی' : 'نزولی'}</button>
      </div>}
      <p className="dh-filter-announcement" role="status" aria-live="polite">{visibleProposals.length ? `${visibleProposals.length} نتیجه از ${proposals.length} پروپوزال` : emptyMessage}</p>
      {visibleProposals.length ? (
        <section className="dh-proposal-list">
          {visibleProposals.map((proposal) => (
            <article className="dh-proposal-card" key={proposal.id}>
              <div className="dh-proposal-card-top"><span className="dh-proposal-label">{statusLabels[proposal.status] || proposal.status}</span><FileText size={22} /></div>
              <h2>{proposal.title || 'بدون عنوان'}</h2>
              <div className="dh-proposal-meta">
                <span>دانشجو: {proposal.student?.name || 'نامشخص'}</span>
                <span>استاد راهنما: {proposal.supervisor?.name || 'نامشخص'}</span>
                <span>تاریخ ارسال: {formatDate(proposal.submitted_at)}</span>
              </div>
              <button className="dh-review-button" type="button" onClick={() => startReview(proposal)}>بررسی پروپوزال <ChevronLeft size={17} /></button>
            </article>
          ))}
        </section>
      ) : <EmptyState text={emptyMessage} />}
    </section>
    );
  };

  const renderReports = () => {
    const rate = statisticsReady
      ? (statistics.total ? Math.round(statistics.approved / statistics.total * 100) : 0)
      : null;
    return (
      <section className="dh-section-page">
        <div className="dh-page-heading"><div><h1>گزارش‌های گروه</h1><p>خلاصه وضعیت پروپوزال‌های ثبت‌شده در گروه {academicGroup || 'آموزشی شما'}.</p></div><BarChart3 size={26} /></div>
        {renderStats()}
        <div className="dh-report-summary">
          <div className="dh-report-ring" style={{ '--dh-rate': `${rate ?? 0}%` }}><strong>{rate === null ? '—' : `${rate}٪`}</strong><span>نرخ تأیید</span></div>
          <div><h2>خلاصه عملکرد</h2><p>{statisticsReady ? `از مجموع ${statistics.total} پروپوزال گروه، ${statistics.approved} مورد تأیید و ${statistics.rejected} مورد رد شده است.` : 'گزارش‌ها پس از دریافت اطلاعات سامانه نمایش داده می‌شوند.'}</p></div>
        </div>
      </section>
    );
  };

  const renderMessages = () => (
    <section className="dh-section-page">
      <div className="dh-page-heading"><div><h1>پیام‌ها و یادداشت‌ها</h1><p>توضیحات ثبت‌شده در سوابق بررسی پروپوزال‌های ارجاع‌شده.</p></div><MessageSquare size={26} /></div>
      {notes.length ? <div className="dh-notes-list">{notes.map((note, index) => <article className="dh-note-card" key={`${note.proposalId}-${note.id || index}`}><span className="dh-note-icon"><MessageSquare size={18} /></span><div><strong>{note.proposalTitle}</strong><p>{stageLabels[note.stage] || note.stage} · {decisionLabels[note.decision] || note.decision}{note.comments ? ` — ${note.comments}` : ' — توضیحی ثبت نشده است.'}</p><small>{note.reviewer?.name || 'عضو گروه بررسی'} · {formatDate(note.reviewed_at)}</small></div></article>)}</div> : <EmptyState text="هنوز سابقهٔ بررسی برای پروپوزال‌های این گروه ثبت نشده است." />}
    </section>
  );

  const renderSettings = () => (
    <section className="dh-section-page">
      <div className="dh-page-heading"><div><h1>تنظیمات پنل</h1><p>تنظیمات نمایشی و دسترسی‌های حساب شما.</p></div><Settings size={26} /></div>
      <div className="dh-setting-card"><div><strong>پوستهٔ سامانه</strong><span>حالت روشن یا تیره را انتخاب کنید.</span></div>{onThemeChange && <ThemeToggle theme={theme} onChange={onThemeChange} />}</div>
      <div className="dh-setting-card"><div><strong>گروه آموزشی</strong><span>{academicGroup || 'گروه آموزشی ثبت نشده است.'}</span></div><Users size={21} /></div>
    </section>
  );

  const renderProfile = () => (
    <section className="dh-section-page">
      <div className="dh-page-heading"><div><h1>پروفایل مدیر گروه</h1><p>اطلاعات حساب و گروه تحت مدیریت.</p></div><UserRound size={26} /></div>
      <div className="dh-profile-card"><div className="dh-profile-avatar"><UserRound size={34} /></div><div className="dh-profile-details"><h2>{user?.name || 'مدیر گروه'}</h2><span>مدیر گروه آموزشی</span><p>{user?.email || 'ایمیل ثبت نشده است'}</p><p>گروه آموزشی: {academicGroup || 'نامشخص'}</p></div></div>
    </section>
  );

  const activeLabel = sectionItems.find((item) => item.id === activeSection)?.label || 'داشبورد';
  const ContentIcon = sectionItems.find((item) => item.id === activeSection)?.icon || Home;

  return (
    <div className={`dh-shell ${theme === 'dark' ? 'dh-dark' : ''}`} dir="rtl">
      {menuOpen && <button className="dh-sidebar-overlay" type="button" aria-label="بستن منو" onClick={() => setMenuOpen(false)} />}
      <aside className={`dh-sidebar ${menuOpen ? 'dh-sidebar-open' : ''}`}>
        <div className="dh-brand">
          <img src={departmentHeadCrest} alt="نشان دانشکده ملی مهارت" />
          <strong>دانشکده ملی مهارت</strong>
        </div>
        <nav className="dh-navigation" aria-label="منوی اصلی">
          {sectionItems.map(({ id, label, icon: Icon }) => (
            <button type="button" key={id} className={`dh-nav-item ${activeSection === id ? 'active' : ''}`} onClick={() => openSection(id)}>
              <Icon size={22} /><span>{label}</span>
            </button>
          ))}
        </nav>
        <div className="dh-sidebar-footer">
          {onChangeRole && <button type="button" className="dh-change-role" onClick={onChangeRole}><Users size={18} /> تغییر پنل</button>}
          <button type="button" className="dh-change-role" onClick={onChangePassword}><KeyRound size={18} /> تغییر رمز عبور</button>
          <button type="button" className="dh-logout" onClick={onLogout}><LogOut size={20} /> خروج از سیستم</button>
        </div>
      </aside>

      <div className="dh-main">
        <header className="dh-topbar">
          <div className="dh-topbar-brand">
            <span className="dh-topbar-brand-icon"><Users size={25} fill="currentColor" /></span>
            <div><h1>پنل مدیر گروه</h1><p>مدیریت و بررسی پروپوزال‌های گروه به صورت حرفه‌ای و سریع</p></div>
          </div>
          <div className="dh-topbar-tools">
            <InternalNotifications theme={theme} />
            <div className="dh-user-chip"><span className="dh-user-initial">{(user?.name || 'م گ').trim().charAt(0)}</span><div><strong>{user?.name || 'مدیر گروه'}</strong><small>{academicGroup || 'مدیر گروه آموزشی'}</small></div></div>
            {onThemeChange && <ThemeToggle theme={theme} onChange={onThemeChange} />}
            <button type="button" className="dh-mobile-menu" aria-label="باز کردن منو" onClick={() => setMenuOpen(true)}><Menu size={22} /></button>
          </div>
        </header>

        <main className="dh-content page-transition" key={activeSection}>
          <div className="dh-content-heading"><ContentIcon size={18} /><span>{activeLabel}</span><button type="button" onClick={loadProposals} aria-label="به‌روزرسانی اطلاعات"><RefreshCw size={16} /></button></div>
          {message && !selectedProposal && <div className="dh-alert" role="status"><SuccessMark />{message}<button type="button" aria-label="بستن پیام" onClick={() => setMessage('')}><X size={16} /></button></div>}
          {error && <div className="dh-alert dh-alert-error" role="alert">{error}<button type="button" onClick={loadProposals}>تلاش دوباره</button></div>}
          {loading ? <SkeletonCards count={4} /> : <>
            {activeSection === 'dashboard' && renderOverview()}
            {activeSection === 'proposals' && renderProposalList()}
            {activeSection === 'reports' && renderReports()}
            {activeSection === 'messages' && renderMessages()}
            {activeSection === 'settings' && renderSettings()}
            {activeSection === 'profile' && renderProfile()}
          </>}
        </main>
      </div>

      {selectedProposal && (
        <div className="dh-modal-backdrop" onClick={() => { if (!submitting) setSelectedProposal(null); }}>
          <section ref={reviewDialogRef} className="dh-modal" role="dialog" aria-modal="true" aria-labelledby="dh-review-title" tabIndex={-1} onClick={(event) => event.stopPropagation()}>
            <header><h2 id="dh-review-title" tabIndex={-1} data-dialog-initial-focus>بررسی پروپوزال توسط مدیر گروه</h2><button type="button" disabled={submitting} aria-label="بستن" onClick={() => setSelectedProposal(null)}><X size={20} /></button></header>
            <div className="dh-modal-details">
              <div><strong>عنوان پروپوزال</strong><p>{selectedProposal.title || 'ثبت نشده است'}</p></div>
              <div><strong>گروه آموزشی</strong><p>{selectedProposal.academic_group?.name || academicGroup || 'ثبت نشده است'}</p></div>
              <div><strong>دانشجو</strong><p>{selectedProposal.student?.name || 'نامشخص'}</p></div>
              <div><strong>اطلاعات آموزشی موردنیاز برای بررسی</strong><p>{[selectedProposal.student?.student_profile?.student_id && `شماره دانشجویی ${selectedProposal.student.student_profile.student_id}`, selectedProposal.student?.student_profile?.field_of_study, selectedProposal.student?.student_profile?.specialization, selectedProposal.student?.student_profile?.degree_level, selectedProposal.student?.student_profile?.education_system, selectedProposal.student?.student_profile?.admission_year && `سال ورود ${selectedProposal.student.student_profile.admission_year}`, selectedProposal.student?.student_profile?.completed_credits != null && `واحد گذرانده ${selectedProposal.student.student_profile.completed_credits}`].filter(Boolean).join(' · ') || 'اطلاعات تکمیلی ثبت نشده است.'}</p></div>
              <div><strong>وضعیت و زمان ثبت</strong><p>{statusLabels[selectedProposal.status] || selectedProposal.status} · {formatDate(selectedProposal.submitted_at)}</p></div>
              <div><strong>استاد راهنما</strong><p>{selectedProposal.supervisor?.name || 'نامشخص'}{selectedProposal.supervisor?.email ? ` · ${selectedProposal.supervisor.email}` : ''}</p></div>
              <div><strong>نیمسال و سال تحصیلی</strong><p>{[selectedProposal.academic_semester && `نیمسال ${Number(selectedProposal.academic_semester).toLocaleString('fa-IR')}`, selectedProposal.academic_year && Number(selectedProposal.academic_year).toLocaleString('fa-IR')].filter(Boolean).join(' · ') || 'ثبت نشده است'}</p></div>
              <div><strong>شرح کوتاه</strong><p>{selectedProposal.short_description || 'ثبت نشده است'}</p></div>
              <div><strong>اهداف پروژه</strong><p>{selectedProposal.objectives || 'ثبت نشده است'}</p></div>
              <div><strong>شرح کامل پروژه</strong><p>{selectedProposal.project_description || 'ثبت نشده است'}</p></div>
              <div><strong>روش‌شناسی</strong><p>{selectedProposal.methodology || 'ثبت نشده است'}</p></div>
              <div><strong>کلیدواژه‌ها</strong><p>{Array.isArray(selectedProposal.keywords) && selectedProposal.keywords.length ? selectedProposal.keywords.map((item) => item.keyword || item.name || item).join('، ') : 'کلیدواژه‌ای ثبت نشده است.'}</p></div>
              <div><strong>زمان‌بندی پروژه</strong><p>{formatDate(selectedProposal.start_date)} تا {formatDate(selectedProposal.expected_end_date)}</p></div>
              <div><strong>جامعهٔ بهره‌مند</strong><p>{selectedProposal.beneficiary_community || 'ثبت نشده است'}</p></div>
              <div><strong>امکانات موردنیاز</strong><p>{selectedProposal.required_facilities || 'ثبت نشده است'}</p></div>
              <div><strong>توضیحات اجرایی تکمیلی</strong><p>{selectedProposal.additional_explanations || 'ثبت نشده است'}</p></div>
              <div className="dh-detail-full"><strong>پیوست‌ها و مستندات</strong>{selectedProposal.files?.length ? <ul>{selectedProposal.files.map((file) => <li key={file.id}><span>{file.original_name}{file.file_size ? ` (${Math.ceil(file.file_size / 1024).toLocaleString('fa-IR')} کیلوبایت)` : ''}</span><button type="button" disabled={downloadingFileIds.has(String(file.id))} aria-busy={downloadingFileIds.has(String(file.id))} onClick={() => downloadProposalFile(file)}>{downloadingFileIds.has(String(file.id)) ? 'در حال دریافت…' : 'دریافت فایل'}</button></li>)}</ul> : <p>فایلی برای این پروپوزال بارگذاری نشده است.</p>}</div>
              <div className="dh-detail-full"><strong>تاریخچهٔ بررسی و تصمیم‌ها</strong>{selectedProposal.approvals?.length ? <ol>{[...selectedProposal.approvals].sort((a, b) => new Date(a.reviewed_at || a.created_at) - new Date(b.reviewed_at || b.created_at)).map((approval) => <li key={approval.id}><b>{stageLabels[approval.stage] || approval.stage} · {decisionLabels[approval.decision] || approval.decision}</b><time>{formatDate(approval.reviewed_at)}</time>{approval.reviewer?.name && <span>ثبت‌کننده: {approval.reviewer.name}</span>}{approval.comments && <p>{approval.comments}</p>}</li>)}</ol> : <p>سابقه‌ای ثبت نشده است.</p>}</div>
            </div>
            <form onSubmit={submitReview}>
              <label htmlFor="department-head-decision">تصمیم نهایی مدیر گروه</label>
              <select id="department-head-decision" value={decision} onChange={(event) => setDecision(event.target.value)} disabled={submitting}>
                <option value="approved">تأیید پروپوزال</option><option value="revision_requested">درخواست اصلاح</option><option value="rejected">رد نهایی پروپوزال</option>
              </select>
              {decision === 'rejected' && <p className="workflow-final-rejection-note">رد نهایی است؛ دانشجو فقط با ثبت یک پروپوزال جدید می‌تواند دوباره درخواست بدهد.</p>}
              <label htmlFor="department-head-comments">توضیحات و نظر مدیر گروه</label>
              <textarea id="department-head-comments" value={comments} onChange={(event) => setComments(event.target.value)} placeholder="توضیحات خود را بنویسید..." rows={5} required={decision !== 'approved'} disabled={submitting} />
              {message && <div className="dh-alert dh-alert-error" role="alert">{message}</div>}
              <button type="submit" disabled={submitting} className="dh-submit-button">{submitting ? 'در حال ثبت...' : 'ثبت تصمیم مدیر گروه'}</button>
            </form>
          </section>
        </div>
      )}
    </div>
  );
}

function EmptyState({ text }) {
  return <div className="dh-empty-state"><FileCheck2 size={32} /><p>{text}</p></div>;
}
