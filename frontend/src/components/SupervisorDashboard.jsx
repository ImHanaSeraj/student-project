import React, { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import {
  BarChart3,
  BookOpen,
  CheckCircle2,
  ChevronDown,
  ChevronLeft,
  ClipboardList,
  Clock3,
  FileText,
  Home,
  KeyRound,
  Leaf,
  LogOut,
  Megaphone,
  Menu,
  RotateCcw,
  Search,
  Settings,
  Users,
  UserRound,
  X,
  XCircle,
} from 'lucide-react';
import {
  downloadSupervisorProposalFile,
  getSupervisorProposals,
  isApiAbortError,
  reviewProposalBySupervisor,
} from '../services/api';
import { calculateFloatingMenuPosition } from '../lib/floatingMenuPosition.js';
import ThemeToggle from './ThemeToggle.jsx';
import InternalNotifications from './InternalNotifications.jsx';
import useModalAccessibility from '../hooks/useModalAccessibility.js';
import supervisorBanner from '../assets/supervisor-reference-banner.jpg';
import supervisorCrest from '../assets/logo.png';
import SkeletonCards from './SkeletonCards.jsx';
import SuccessMark from './SuccessMark.jsx';
import supervisorSkillCard from '../assets/supervisor-reference-skill-card.jpg';
import '../styles/supervisor-dashboard-reference.css';
import { filterProposalRecords, sortList } from '../lib/dataListControls.js';

const EMPTY_STATS = {
  total: 0,
  inReview: 0,
  approved: 0,
  revisionRequests: 0,
  rejected: 0,
  activeStudents: 0,
};

const statusLabels = {
  submitted: 'در حال بررسی',
  supervisor_review: 'در حال بررسی',
  supervisor_approved: 'تأیید شده',
  approved: 'تأیید شده',
  revision_requested: 'نیاز به اصلاح',
  rejected: 'رد نهایی',
  department_review: 'ارسال‌شده به مدیر گروه',
  draft: 'پیش‌نویس',
};

const decisionLabels = {
  approved: 'تأیید استاد راهنما',
  revision_requested: 'درخواست اصلاح',
  rejected: 'رد نهایی',
};

const statusTones = {
  submitted: 'blue',
  supervisor_review: 'blue',
  supervisor_approved: 'green',
  approved: 'green',
  revision_requested: 'orange',
  rejected: 'red',
  department_review: 'green',
  draft: 'muted',
};

const navigation = [
  { id: 'dashboard', label: 'داشبورد', icon: Home },
  { id: 'proposals', label: 'پروپوزال‌ها', icon: ClipboardList },
  { id: 'students', label: 'دانشجویان', icon: Users },
  { id: 'revisions', label: 'درخواست‌های اصلاح', icon: RotateCcw },
  { id: 'announcements', label: 'اطلاعیه‌ها', icon: Megaphone },
  { id: 'reports', label: 'گزارش‌ها', icon: BarChart3 },
  { id: 'settings', label: 'تنظیمات', icon: Settings },
];

const faNumber = (value) => (value == null ? '—' : Number(value).toLocaleString('fa-IR'));

function formatDate(value) {
  if (!value) return 'تاریخ نامشخص';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? 'تاریخ نامشخص' : date.toLocaleDateString('fa-IR');
}

function statusMessage(status) {
  return ({
    submitted: 'پروپوزال جدید ارسال شد',
    supervisor_review: 'پروپوزال در صف بررسی استاد راهنماست',
    supervisor_approved: 'پروپوزال توسط استاد راهنما تأیید شد',
    approved: 'پروپوزال تأیید نهایی شد',
    revision_requested: 'برای پروپوزال درخواست اصلاح ثبت شد',
    rejected: 'رد نهایی پروپوزال ثبت شد',
    department_review: 'پروپوزال به مدیر گروه ارجاع شد',
    draft: 'پیش‌نویس پروپوزال به‌روزرسانی شد',
  }[status] || 'پروپوزال به‌روزرسانی شد');
}

function isReviewable(proposal) {
  return ['submitted', 'supervisor_review'].includes(proposal?.status);
}

export default function SupervisorDashboard({
  user,
  theme = 'light',
  onThemeChange,
  onLogout,
  onChangeRole,
  onChangePassword,
}) {
  const [proposals, setProposals] = useState([]);
  const [students, setStudents] = useState([]);
  const [activity, setActivity] = useState([]);
  const [reviewHistory, setReviewHistory] = useState([]);
  const [revisionRequests, setRevisionRequests] = useState([]);
  const [statistics, setStatistics] = useState(null);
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
  const [menuOpen, setMenuOpen] = useState(false);
  const [activePage, setActivePage] = useState('dashboard');
  const [proposalSearch, setProposalSearch] = useState('');
  const [proposalStatus, setProposalStatus] = useState('');
  const [proposalSort, setProposalSort] = useState({ by: 'date', direction: 'desc' });
  const [noticeOpen, setNoticeOpen] = useState(false);
  const [noticePosition, setNoticePosition] = useState(null);
  const proposalsRequestRef = useRef(null);
  const noticeWrapRef = useRef(null);
  const userMenuWrapRef = useRef(null);
  const userMenuPanelRef = useRef(null);
  const [userMenuPosition, setUserMenuPosition] = useState(null);
  const [userMenuOpen, setUserMenuOpen] = useState(false);

  const toggleUserMenu = () => {
    setUserMenuPosition(null);
    setUserMenuOpen((open) => !open);
    setNoticeOpen(false);
  };

  const toggleNotice = () => {
    const nextOpen = !noticeOpen;
    if (nextOpen && noticeWrapRef.current) {
      const anchor = noticeWrapRef.current.getBoundingClientRect();
      const viewportWidth = document.documentElement.clientWidth;
      const maxWidth = viewportWidth <= 640 ? 220 : 300;
      const width = Math.max(0, Math.min(maxWidth, viewportWidth - 24));
      const right = Math.max(12, viewportWidth - Math.min(anchor.right, viewportWidth - 12));
      setNoticePosition({ top: anchor.bottom + 10, right, width });
    }
    setNoticeOpen(nextOpen);
    setUserMenuOpen(false);
  };

  const userName = user?.name || 'استاد راهنما';
  const avatarText = userName.trim().charAt(0) || 'ا';
  const latestProposals = sortList(activity, { direction: 'desc', getValue: (item) => item.updated_at }).slice(0, 3);
  const visibleProposals = useMemo(() => {
    const filtered = filterProposalRecords(proposals, { query: proposalSearch, status: proposalStatus });
    return sortList(filtered, {
      direction: proposalSort.direction,
      getValue: (proposal) => proposalSort.by === 'title' ? proposal.title : proposalSort.by === 'student' ? proposal.student?.name : proposalSort.by === 'status' ? statusLabels[proposal.status] || proposal.status : proposal.submitted_at,
    });
  }, [proposals, proposalSearch, proposalStatus, proposalSort]);
  const statsLoaded = Boolean(statistics);
  const fullStatistics = statistics || EMPTY_STATS;

  const loadProposals = async () => {
    if (proposalsRequestRef.current) return proposalsRequestRef.current;

    setLoading(true);
    setError('');
    const request = getSupervisorProposals();
    proposalsRequestRef.current = request;

    try {
      const response = await request;
      setProposals(Array.isArray(response?.proposals) ? response.proposals : []);
      setStudents(Array.isArray(response?.students) ? response.students : []);
      setActivity(Array.isArray(response?.activity) ? response.activity : (Array.isArray(response?.proposals) ? response.proposals : []));
      setReviewHistory(Array.isArray(response?.reviewHistory) ? response.reviewHistory : []);
      setRevisionRequests(Array.isArray(response?.revisionRequests) ? response.revisionRequests : []);
      setStatistics(response?.statistics || null);
    } catch (err) {
      setStatistics(null);
      setError(err.message || 'دریافت اطلاعات پروپوزال‌ها ناموفق بود.');
    } finally {
      if (proposalsRequestRef.current === request) proposalsRequestRef.current = null;
      setLoading(false);
    }
  };

  useEffect(() => {
    loadProposals();
  }, []);

  useEffect(() => {
    if (!noticeOpen) return undefined;
    const updateNoticePosition = () => {
      if (!noticeWrapRef.current) return;
      const anchor = noticeWrapRef.current.getBoundingClientRect();
      const viewportWidth = document.documentElement.clientWidth;
      const maxWidth = viewportWidth <= 640 ? 220 : 300;
      const width = Math.max(0, Math.min(maxWidth, viewportWidth - 24));
      const right = Math.max(12, viewportWidth - Math.min(anchor.right, viewportWidth - 12));
      setNoticePosition({ top: anchor.bottom + 10, right, width });
    };
    window.addEventListener('resize', updateNoticePosition);
    window.addEventListener('scroll', updateNoticePosition, true);
    return () => {
      window.removeEventListener('resize', updateNoticePosition);
      window.removeEventListener('scroll', updateNoticePosition, true);
    };
  }, [noticeOpen]);

  useLayoutEffect(() => {
    if (!userMenuOpen) return undefined;

    const updateUserMenuPosition = () => {
      const anchor = userMenuWrapRef.current?.getBoundingClientRect();
      const panel = userMenuPanelRef.current;
      if (!anchor || !panel) return;

      setUserMenuPosition(calculateFloatingMenuPosition({
        anchor,
        menu: { height: panel.getBoundingClientRect().height },
        viewport: {
          width: document.documentElement.clientWidth,
          height: window.innerHeight,
        },
      }));
    };

    updateUserMenuPosition();
    window.addEventListener('resize', updateUserMenuPosition);
    window.addEventListener('scroll', updateUserMenuPosition, true);
    return () => {
      window.removeEventListener('resize', updateUserMenuPosition);
      window.removeEventListener('scroll', updateUserMenuPosition, true);
    };
  }, [userMenuOpen]);

  const computedStudents = useMemo(() => {
    if (students.length) return students;
    const unique = new Map();
    [...proposals, ...activity].forEach((proposal) => {
      const student = proposal.student;
      if (student?.id && !unique.has(student.id)) unique.set(student.id, student);
    });
    return [...unique.values()];
  }, [students, proposals, activity]);

  const computedStats = useMemo(() => {
    if (statsLoaded) return fullStatistics;
    return {
      ...EMPTY_STATS,
      total: activity.length || proposals.length,
      inReview: proposals.filter((item) => item.status === 'supervisor_review').length,
      activeStudents: computedStudents.length,
    };
  }, [statsLoaded, fullStatistics, activity, proposals, computedStudents]);

  const submitReview = async (event) => {
    event.preventDefault();
    if (!selectedProposal) return;
    if (decision !== 'approved' && !comments.trim()) {
      setMessage('برای درخواست اصلاح یا رد، ثبت توضیحات الزامی است.');
      return;
    }

    try {
      setSubmitting(true);
      setMessage('');
      await reviewProposalBySupervisor(selectedProposal.id, {
        decision,
        comments: comments.trim() || null,
      });
      setMessage('تصمیم شما با موفقیت ثبت شد.');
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

  const downloadProposalFile = async (file) => {
    const fileId = String(file.id);
    if (downloadingFileIdsRef.current.has(fileId)) return;
    downloadingFileIdsRef.current.add(fileId);
    setDownloadingFileIds((current) => new Set(current).add(fileId));
    try {
      const blob = await downloadSupervisorProposalFile(selectedProposal.id, file.id);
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

  const openProposal = (proposal) => {
    setSelectedProposal(proposal);
    setDecision('approved');
    setComments('');
    setMessage('');
  };

  const closeProposal = () => {
    if (submitting) return;
    setSelectedProposal(null);
    setComments('');
    setMessage('');
  };

  useModalAccessibility({
    open: Boolean(selectedProposal),
    containerRef: reviewDialogRef,
    onEscape: closeProposal,
  });

  const navigate = (page) => {
    setActivePage(page);
    setMenuOpen(false);
    setNoticeOpen(false);
    setUserMenuOpen(false);
  };

  const statCards = [
    { key: 'activeStudents', value: computedStats.activeStudents, label: 'دانشجویان فعال', icon: Users, tone: 'aqua' },
    { key: 'revisionRequests', value: computedStats.revisionRequests, label: 'درخواست اصلاح', icon: RotateCcw, tone: 'mint' },
    { key: 'approved', value: computedStats.approved, label: 'پروپوزال تأیید شده', icon: CheckCircle2, tone: 'green' },
    { key: 'rejected', value: computedStats.rejected, label: 'رد نهایی', icon: XCircle, tone: 'red' },
    { key: 'inReview', value: computedStats.inReview, label: 'پروپوزال در دست بررسی', icon: FileText, tone: 'blue' },
  ];

  const renderStats = () => (
    <section className="supx-stats-grid" aria-label="آمار پنل استاد راهنما">
      {statCards.map(({ key, value, label, icon: Icon, tone }) => (
        <article className={`supx-stat-card supx-stat-${tone}`} key={key}>
          <span className="supx-stat-icon"><Icon size={31} strokeWidth={2.6} /></span>
          <strong>{statsLoaded ? faNumber(value) : '—'}</strong>
          <span className="supx-stat-label">{label}</span>
          <i aria-hidden="true" />
        </article>
      ))}
    </section>
  );

  const renderLatestTable = (rows = latestProposals, sort = { by: 'date', direction: 'desc' }) => (
    <div className="supx-table-scroll">
      <table className="supx-table">
        <caption className="sr-only">فهرست پروپوزال‌ها و وضعیت بررسی</caption>
        <thead><tr><th scope="col" aria-sort={sort.by === 'title' ? (sort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>عنوان پروپوزال</th><th scope="col" aria-sort={sort.by === 'student' ? (sort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>دانشجو</th><th scope="col" aria-sort={sort.by === 'status' ? (sort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>وضعیت</th><th scope="col" aria-sort={sort.by === 'date' ? (sort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>تاریخ ارسال</th><th scope="col" aria-label="عملیات" /></tr></thead>
        <tbody>
          {rows.map((proposal) => (
            <tr key={proposal.id}>
              <td className="supx-title-cell">{proposal.title || 'بدون عنوان'}</td>
              <td>{proposal.student?.name || 'نامشخص'}</td>
              <td><span className={`supx-status supx-status-${statusTones[proposal.status] || 'muted'}`}>{statusLabels[proposal.status] || proposal.status}</span></td>
              <td>{formatDate(proposal.submitted_at || proposal.updated_at)}</td>
              <td>{isReviewable(proposal) && <button className="supx-table-review" type="button" aria-label={`بررسی پروپوزال ${proposal.title || 'بدون عنوان'} برای دانشجوی ${proposal.student?.name || 'نامشخص'}`} onClick={() => openProposal(proposal)}>بررسی</button>}</td>
            </tr>
          ))}
          {!rows.length && <tr><td colSpan="5" className="supx-empty-cell" role="status">{error ? 'اطلاعات پس از اتصال به سامانه بارگذاری می‌شود.' : proposals.length ? 'با جست‌وجو یا فیلتر فعلی نتیجه‌ای پیدا نشد.' : 'هنوز پروپوزالی ثبت نشده است.'}</td></tr>}
        </tbody>
      </table>
    </div>
  );

  const renderActivity = (items = activity.slice(0, 3)) => (
    <div className="supx-announcement-list">
      {items.length ? items.map((item) => (
        <article className="supx-announcement" key={item.id}>
          <span className={`supx-announcement-dot supx-dot-${statusTones[item.status] || 'muted'}`} />
          <div><strong>{item.title || 'پروپوزال بدون عنوان'}</strong><span>{statusMessage(item.status)}</span></div>
          <time>{formatDate(item.updated_at)}</time>
        </article>
      )) : <div className="supx-empty-state">{error ? 'اطلاعات پس از اتصال به سامانه نمایش داده می‌شود.' : 'اطلاعیه‌ای برای نمایش وجود ندارد.'}</div>}
    </div>
  );

  const renderDashboard = () => {
    const approvedPct = computedStats.total ? computedStats.approved / computedStats.total * 100 : 0;
    const reviewPct = computedStats.total ? computedStats.inReview / computedStats.total * 100 : 0;
    const revisionsPct = computedStats.total ? computedStats.revisionRequests / computedStats.total * 100 : 0;
    return (
      <>
        <section className="supx-reference-hero">
          <img src={supervisorBanner} alt="سامانه مدیریت پروژه‌های دانشجویی دانشگاه ملی مهارت؛ به دانشگاه ملی مهارت خوش آمدید" />
        </section>
        {renderStats()}
        <section className="supx-dashboard-grid">
          <article className="supx-panel supx-latest-panel">
            <PanelHeading icon={FileText} title="آخرین پروپوزال‌ها" onAll={() => navigate('proposals')} />
            {renderLatestTable()}
          </article>
          <div className="supx-side-stack">
            <article className="supx-panel supx-announcements-panel">
              <PanelHeading icon={Megaphone} title="اطلاعیه‌ها" onAll={() => navigate('announcements')} />
              {renderActivity(latestProposals)}
            </article>
            <button type="button" className="supx-skill-card" onClick={() => navigate('reports')} aria-label="مشاهده گزارش‌های مهارت و پیشرفت">
              <img src={supervisorSkillCard} alt="مهارت، مسیر پیشرفت" />
            </button>
          </div>
          <article className="supx-panel supx-status-panel">
            <PanelHeading icon={BarChart3} title="وضعیت کلی پروپوزال‌ها" onAll={() => navigate('reports')} />
            <div className="supx-status-content">
              <div className="supx-status-list">
                <div><i className="supx-legend-approved" /><span>تأیید شده</span><strong>{statsLoaded ? faNumber(computedStats.approved) : '—'}</strong></div>
                <div><i className="supx-legend-review" /><span>در حال بررسی</span><strong>{statsLoaded ? faNumber(computedStats.inReview) : '—'}</strong></div>
                <div><i className="supx-legend-revision" /><span>نیاز به اصلاح</span><strong>{statsLoaded ? faNumber(computedStats.revisionRequests) : '—'}</strong></div>
              </div>
              <div className="supx-donut-wrap">
                <div className="supx-donut" style={{ '--supx-approved': `${approvedPct}%`, '--supx-review': `${approvedPct + reviewPct}%`, '--supx-revision': `${approvedPct + reviewPct + revisionsPct}%` }}>
                  <div><strong>{statsLoaded ? faNumber(computedStats.total) : '—'}</strong><span>کل پروپوزال‌ها</span></div>
                </div>
              </div>
            </div>
          </article>
          <article className="supx-panel supx-students-panel">
            <PanelHeading icon={Users} title="درخواست‌های دانشجویان" onAll={() => navigate('students')} />
            <div className="supx-student-summary"><span className="supx-student-summary-icon"><Users size={26} /></span><div><strong>{statsLoaded ? faNumber(computedStats.activeStudents) : '—'}</strong><span>دانشجوی فعال تحت راهنمایی</span></div><button type="button" onClick={() => navigate('students')} aria-label="مشاهده فهرست دانشجویان"><ChevronLeft size={18} /></button></div>
            <div className="supx-student-preview">{students.slice(0, 2).map((student) => <span key={student.id}>{student.name}</span>)}</div>
          </article>
        </section>
      </>
    );
  };

  const renderProposalsPage = () => (
    <section className="supx-section-page">
      <PageHeading title="پروپوزال‌های ارجاع‌شده" description="پروپوزال‌های در انتظار بررسی استاد راهنما." />
      <div className="supx-page-count"><ClipboardList size={18} />{faNumber(visibleProposals.length)} پروپوزال مطابق فیلتر در صف بررسی</div>
      <div className="supx-data-controls">
        <label>جست‌وجوی عنوان، دانشجو یا کد رهگیری<input type="search" aria-label="جست‌وجوی پروپوزال‌های استاد بر اساس عنوان، دانشجو یا کد رهگیری" value={proposalSearch} onChange={(event) => setProposalSearch(event.target.value)} placeholder="عنوان، نام دانشجو یا کد رهگیری" /></label>
        <label>فیلتر وضعیت<select aria-label="فیلتر وضعیت پروپوزال‌های استاد" value={proposalStatus} onChange={(event) => setProposalStatus(event.target.value)}><option value="">همه وضعیت‌ها</option><option value="submitted">ثبت‌شده</option><option value="supervisor_review">در حال بررسی</option></select></label>
        <label>مرتب‌سازی بر اساس<select aria-label="مرتب‌سازی پروپوزال‌های استاد بر اساس" value={proposalSort.by} onChange={(event) => setProposalSort((current) => ({ ...current, by: event.target.value }))}><option value="date">تاریخ ارسال</option><option value="title">عنوان</option><option value="student">دانشجو</option><option value="status">وضعیت</option></select></label>
        <button type="button" aria-label={`تغییر جهت مرتب‌سازی: ${proposalSort.direction === 'asc' ? 'صعودی' : 'نزولی'}`} onClick={() => setProposalSort((current) => ({ ...current, direction: current.direction === 'asc' ? 'desc' : 'asc' }))}>{proposalSort.direction === 'asc' ? 'صعودی' : 'نزولی'}</button>
      </div>
      <p className="supx-filter-announcement" role="status" aria-live="polite">{faNumber(visibleProposals.length)} نتیجه از {faNumber(proposals.length)} پروپوزال</p>
      <div className="supx-panel">{renderLatestTable(visibleProposals, proposalSort)}</div>
    </section>
  );

  const renderStudentsPage = () => (
    <section className="supx-section-page">
      <PageHeading title="دانشجویان" description="دانشجویان فعال دارای پروپوزال تحت راهنمایی شما." />
      {computedStudents.length ? <div className="supx-student-grid">{computedStudents.map((student) => <article className="supx-student-card" key={student.id}><span><UserRound size={22} /></span><div><strong>{student.name}</strong><small>{student.email || 'ایمیل ثبت نشده است'}</small></div><b>{faNumber(student.supervised_proposals_count || 1)} پروپوزال</b></article>)}</div> : <EmptyState text={error ? 'اطلاعات دانشجویان پس از اتصال به سامانه نمایش داده می‌شود.' : 'دانشجویی برای نمایش وجود ندارد.'} />}
    </section>
  );

  const renderRevisionsPage = () => (
    <section className="supx-section-page">
      <PageHeading title="درخواست‌های اصلاح" description="پروپوزال‌هایی که برای اصلاح به دانشجو بازگردانده شده‌اند." />
      {revisionRequests.length ? <div className="supx-proposal-cards">{revisionRequests.map((proposal) => <ProposalCard key={proposal.id} proposal={proposal} onReview={() => openProposal(proposal)} showReview={isReviewable(proposal)} />)}</div> : <EmptyState text={error ? 'پس از اتصال به سامانه، درخواست‌های اصلاح نمایش داده می‌شوند.' : 'درخواست اصلاح فعالی وجود ندارد.'} />}
    </section>
  );

  const renderReviewHistory = () => (
    <div className="supx-review-history" aria-label="سوابق بررسی استاد راهنما">
      {reviewHistory.length ? reviewHistory.map((record) => (
        <article className="supx-review-history-item" key={record.id}>
          <span className={`supx-announcement-dot supx-dot-${statusTones[record.decision] || 'muted'}`} />
          <div>
            <strong>{record.proposal?.title || 'پروپوزال بدون عنوان'} · {decisionLabels[record.decision] || record.decision}</strong>
            <span>دانشجو: {record.proposal?.student?.name || 'نامشخص'}</span>
            {record.comments && <p>{record.comments}</p>}
          </div>
          <time>{formatDate(record.reviewed_at)}</time>
        </article>
      )) : <div className="supx-empty-state">هنوز تصمیمی از سوی شما ثبت نشده است.</div>}
    </div>
  );

  const renderAnnouncementsPage = () => (
    <section className="supx-section-page">
      <PageHeading title="اطلاعیه‌ها و سوابق بررسی" description="رویدادهای پروپوزال‌ها و تاریخچهٔ ثبت‌شدهٔ تصمیم‌های شما." />
      <h2 className="supx-subsection-title">آخرین به‌روزرسانی‌ها</h2>
      {renderActivity(activity)}
      <h2 className="supx-subsection-title">سوابق کامل بررسی</h2>
      {renderReviewHistory()}
    </section>
  );

  const renderReportsPage = () => (
    <section className="supx-section-page">
      <PageHeading title="گزارش‌ها" description="خلاصهٔ زندهٔ وضعیت پروپوزال‌های ارجاع‌شده به شما." />
      {renderStats()}
      <article className="supx-panel supx-report-panel"><PanelHeading icon={BarChart3} title="ترکیب وضعیت پروپوزال‌ها" /><div className="supx-report-description"><div className="supx-donut supx-report-donut" style={{ '--supx-approved': `${computedStats.total ? computedStats.approved / computedStats.total * 100 : 0}%`, '--supx-review': `${computedStats.total ? (computedStats.approved + computedStats.inReview) / computedStats.total * 100 : 0}%`, '--supx-revision': `${computedStats.total ? (computedStats.approved + computedStats.inReview + computedStats.revisionRequests) / computedStats.total * 100 : 0}%` }}><div><strong>{statsLoaded ? faNumber(computedStats.total) : '—'}</strong><span>کل پروپوزال‌ها</span></div></div><p>آمار بر اساس پروپوزال‌های واقعی ارجاع‌شده به حساب شما محاسبه شده است.</p></div></article>
    </section>
  );

  const renderSettingsPage = () => (
    <section className="supx-section-page supx-settings-page">
      <PageHeading title="تنظیمات" description="حساب کاربری و شیوهٔ نمایش پنل استاد راهنما." />
      <div className="supx-settings-welcome">
        <span className="supx-settings-welcome-icon"><Settings size={24} /></span>
        <div><span>فضای کاری شما</span><strong>تنظیمات پنل استاد راهنما</strong><p>نمای پنل را مطابق سلیقه‌تان تنظیم کنید و اطلاعات حساب را مرور کنید.</p></div>
        <Leaf className="supx-settings-welcome-leaf" size={72} />
      </div>
      <div className="supx-settings-grid">
        <article className="supx-setting-card supx-account-card">
          <div className="supx-setting-card-heading"><span className="supx-setting-icon"><UserRound size={21} /></span><div><strong>حساب کاربری</strong><span>اطلاعات حساب متصل به این پنل</span></div></div>
          <div className="supx-account-profile">
            {user?.avatar_url ? <img src={user.avatar_url} alt="" /> : <span className="supx-account-avatar">{avatarText}</span>}
            <div><strong>{userName}</strong><span>{user?.email || 'ایمیل ثبت نشده است'}</span></div>
          </div>
          <span className="supx-account-role">استاد راهنما</span>
        </article>
        <article className="supx-setting-card supx-theme-card">
          <div className="supx-setting-card-heading"><span className="supx-setting-icon supx-theme-setting-icon"><Leaf size={21} /></span><div><strong>پوستهٔ سامانه</strong><span>حالت روشن یا تیره را انتخاب کنید</span></div></div>
          <div className="supx-theme-current"><span className="supx-theme-status-dot" /><div><strong>حالت فعلی</strong><span>{theme === 'dark' ? 'نمایش تیره' : 'نمایش روشن'}</span></div></div>
          {onThemeChange && <ThemeToggle theme={theme} onChange={onThemeChange} />}
        </article>
      </div>
    </section>
  );

  const pageTitle = navigation.find((item) => item.id === activePage)?.label || 'داشبورد';
  const badgeCount = statsLoaded ? proposals.length : null;

  return (
    <div className={`supx-shell ${theme === 'dark' ? 'supx-dark' : ''}`} dir="rtl">
      {menuOpen && <button className="supx-overlay" type="button" aria-label="بستن منو" onClick={() => setMenuOpen(false)} />}
      <aside className={`supx-sidebar ${menuOpen ? 'supx-sidebar-open' : ''}`}>
        <div className="supx-brand"><img src={supervisorCrest} alt="نشان دانشگاه ملی مهارت" /><strong>دانشگاه ملی مهارت</strong></div>
        <nav className="supx-navigation" aria-label="منوی اصلی">
          {navigation.map(({ id, label, icon: Icon }) => {
            const count = id === 'proposals' ? proposals.length : id === 'students' ? computedStats.activeStudents : id === 'revisions' ? revisionRequests.length : null;
            return <button type="button" key={id} className={`supx-nav-item ${id === 'revisions' ? 'revision-request-nav-item' : ''} ${activePage === id ? 'active' : ''}`} onClick={() => navigate(id)}><Icon size={22} /><span>{label}</span>{count !== null && statsLoaded && <small>{faNumber(count)}</small>}</button>;
          })}
        </nav>
        <div className="supx-sidebar-bottom">
          <span>سامانه مدیریت پروپوزال</span>
          <button type="button" className="supx-sidebar-logout" onClick={onChangePassword}><KeyRound size={18} /> تغییر رمز عبور</button>
          <button type="button" className="supx-sidebar-logout" onClick={onLogout}><LogOut size={19} /> خروج از حساب کاربری</button>
        </div>
      </aside>

      <div className="supx-main">
        <header className="supx-topbar">
          <div className="supx-system-title"><span>سامانه مدیریت پروژه‌های دانشجویی</span><Leaf size={23} fill="currentColor" /></div>
          <div className="supx-topbar-actions">
            <InternalNotifications theme={theme} />
            {onThemeChange && <ThemeToggle theme={theme} onChange={onThemeChange} />}
            <button type="button" className="supx-top-icon supx-settings-top" onClick={() => navigate('settings')} aria-label="تنظیمات"><Settings size={23} /></button>
            <div className="supx-user-wrap" ref={userMenuWrapRef}>
              <button type="button" className="supx-user-chip" onClick={toggleUserMenu} aria-expanded={userMenuOpen} aria-controls="supx-user-menu">
                {user?.avatar_url ? <img src={user.avatar_url} alt="" /> : <span className="supx-avatar-initial">{avatarText}</span>}
                <span className="supx-user-name"><strong>{userName}</strong><small>استاد راهنما</small></span><ChevronDown size={15} />
              </button>
            </div>
            {userMenuOpen && createPortal(
              <div
                id="supx-user-menu"
                ref={userMenuPanelRef}
                className={`supx-dropdown supx-user-dropdown ${theme === 'dark' ? 'supx-user-menu-dark' : ''}`}
                style={{
                  left: userMenuPosition?.left ?? 12,
                  top: userMenuPosition?.top ?? 12,
                  width: userMenuPosition?.width,
                  maxHeight: userMenuPosition?.maxHeight,
                  visibility: userMenuPosition ? 'visible' : 'hidden',
                }}
              >
                <strong>{user?.email || userName}</strong>
                {onChangeRole && <button type="button" onClick={onChangeRole}><Users size={17} /> تغییر پنل</button>}
                <button type="button" onClick={onLogout}><LogOut size={17} /> خروج از سیستم</button>
              </div>,
              document.body,
            )}
            <button type="button" className="supx-mobile-menu" onClick={() => setMenuOpen(true)} aria-label="باز کردن منو"><Menu size={22} /></button>
          </div>
        </header>

        <main className="supx-content page-transition" key={activePage}>
          {message && !selectedProposal && <div className="supx-toast"><SuccessMark />{message}<button type="button" onClick={() => setMessage('')} aria-label="بستن"><X size={16} /></button></div>}
          {error && <div className="supx-error"><XCircle size={18} /><span>{error}</span><button type="button" onClick={loadProposals}>تلاش دوباره</button></div>}
          {loading && !statsLoaded ? <SkeletonCards count={4} /> : <>
            {activePage === 'dashboard' && renderDashboard()}
            {activePage === 'proposals' && renderProposalsPage()}
            {activePage === 'students' && renderStudentsPage()}
            {activePage === 'revisions' && renderRevisionsPage()}
            {activePage === 'announcements' && renderAnnouncementsPage()}
            {activePage === 'reports' && renderReportsPage()}
            {activePage === 'settings' && renderSettingsPage()}
          </>}
        </main>
      </div>

      {selectedProposal && (
        <div className="supx-modal-backdrop" onClick={closeProposal}>
          <section ref={reviewDialogRef} className="supx-modal" role="dialog" aria-modal="true" aria-labelledby="supx-review-title" tabIndex={-1} onClick={(event) => event.stopPropagation()}>
            <header><div><span>ارزیابی علمی</span><h2 id="supx-review-title" tabIndex={-1} data-dialog-initial-focus>بررسی پروپوزال</h2></div><button type="button" disabled={submitting} onClick={closeProposal} aria-label="بستن"><X size={21} /></button></header>
            <div className="supx-modal-body">
              <Detail title="عنوان پروپوزال">{selectedProposal.title || 'ثبت نشده است'}</Detail>
              <Detail title="دانشجو">{selectedProposal.student?.name || 'نامشخص'}{selectedProposal.student?.email ? ` · ${selectedProposal.student.email}` : ''}</Detail>
              <Detail title="گروه آموزشی">{selectedProposal.academic_group?.name || selectedProposal.student?.student_profile?.academic_group || 'ثبت نشده است'}</Detail>
              <Detail title="شماره دانشجویی">{selectedProposal.student?.student_profile?.student_id || 'ثبت نشده است'}</Detail>
              <Detail title="رشته و گرایش">{[selectedProposal.student?.student_profile?.field_of_study, selectedProposal.student?.student_profile?.specialization].filter(Boolean).join(' · ') || 'ثبت نشده است'}</Detail>
              <Detail title="نیمسال و سال تحصیلی">{[selectedProposal.academic_semester && `نیمسال ${faNumber(selectedProposal.academic_semester)}`, selectedProposal.academic_year && faNumber(selectedProposal.academic_year)].filter(Boolean).join(' · ') || 'ثبت نشده است'}</Detail>
              <Detail title="شرح کوتاه">{selectedProposal.short_description || 'ثبت نشده است'}</Detail>
              <Detail title="اهداف پروژه">{selectedProposal.objectives || 'ثبت نشده است'}</Detail>
              <Detail title="شرح کامل پروژه">{selectedProposal.project_description || 'ثبت نشده است'}</Detail>
              <Detail title="روش‌شناسی">{selectedProposal.methodology || 'ثبت نشده است'}</Detail>
              <Detail title="کلیدواژه‌ها">{Array.isArray(selectedProposal.keywords) && selectedProposal.keywords.length ? selectedProposal.keywords.map((item) => item.keyword || item.name || item).join('، ') : 'کلیدواژه‌ای ثبت نشده است.'}</Detail>
              <Detail title="بازهٔ زمانی پروژه">{`${formatDate(selectedProposal.start_date)} تا ${formatDate(selectedProposal.expected_end_date)}`}</Detail>
              <Detail title="جامعهٔ بهره‌مند">{selectedProposal.beneficiary_community || 'ثبت نشده است'}</Detail>
              <Detail title="امکانات موردنیاز">{selectedProposal.required_facilities || 'ثبت نشده است'}</Detail>
              <Detail title="توضیحات تکمیلی">{selectedProposal.additional_explanations || 'ثبت نشده است'}</Detail>
              <div className="supx-detail supx-detail-full"><strong>پیوست‌ها و مستندات</strong>{selectedProposal.files?.length ? <ul>{selectedProposal.files.map((file) => <li key={file.id}><span>{file.original_name} {file.file_size ? `(${faNumber(Math.ceil(file.file_size / 1024))} کیلوبایت)` : ''}</span><button type="button" disabled={downloadingFileIds.has(String(file.id))} aria-busy={downloadingFileIds.has(String(file.id))} onClick={() => downloadProposalFile(file)}>{downloadingFileIds.has(String(file.id)) ? 'در حال دریافت…' : 'دریافت فایل'}</button></li>)}</ul> : <p>فایلی بارگذاری نشده است.</p>}</div>
              <div className="supx-detail supx-detail-full"><strong>سوابق کامل تصمیم‌ها</strong>{selectedProposal.approvals?.length ? <ol>{[...selectedProposal.approvals].sort((a, b) => new Date(a.reviewed_at || a.created_at) - new Date(b.reviewed_at || b.created_at)).map((record) => <li key={record.id}><b>{record.stage === 'supervisor' ? 'استاد راهنما' : 'مدیر گروه'} · {decisionLabels[record.decision] || record.decision}</b><time>{formatDate(record.reviewed_at)}</time>{record.reviewer?.name && <span>ثبت‌کننده: {record.reviewer.name}</span>}{record.comments && <p>{record.comments}</p>}</li>)}</ol> : <p>هنوز سابقهٔ تصمیمی ثبت نشده است.</p>}</div>
              {message && <div className="supx-modal-message" role="alert">{message}</div>}
              {isReviewable(selectedProposal) && <form onSubmit={submitReview}>
                <label htmlFor="supervisor-decision">تصمیم نهایی</label>
                <select id="supervisor-decision" value={decision} onChange={(event) => setDecision(event.target.value)} disabled={submitting}><option value="approved">تأیید پروپوزال</option><option value="revision_requested">درخواست اصلاح</option><option value="rejected">رد نهایی پروپوزال</option></select>
                {decision === 'rejected' && <p className="workflow-final-rejection-note">رد نهایی است؛ دانشجو فقط با ثبت یک پروپوزال جدید می‌تواند دوباره درخواست بدهد.</p>}
                <label htmlFor="supervisor-comments">توضیحات و نظر استاد</label>
                <textarea id="supervisor-comments" value={comments} onChange={(event) => setComments(event.target.value)} placeholder="توضیحات خود را بنویسید..." rows={5} required={decision !== 'approved'} disabled={submitting} />
                <button type="submit" disabled={submitting} className="supx-submit">{submitting ? 'در حال ثبت...' : 'ثبت تصمیم'}</button>
              </form>}
            </div>
          </section>
        </div>
      )}
    </div>
  );
}

function PanelHeading({ icon: Icon, title, onAll }) {
  return <header className="supx-panel-heading"><h2><Icon size={22} />{title}</h2>{onAll && <button type="button" onClick={onAll}>مشاهده همه <ChevronLeft size={16} /></button>}</header>;
}

function PageHeading({ title, description }) {
  return <div className="supx-page-heading"><div><h1>{title}</h1><p>{description}</p></div></div>;
}

function ProposalCard({ proposal, onReview, showReview }) {
  return <article className="supx-proposal-card"><div><span className={`supx-status supx-status-${statusTones[proposal.status] || 'muted'}`}>{statusLabels[proposal.status] || proposal.status}</span><h2>{proposal.title || 'بدون عنوان'}</h2><p>دانشجو: {proposal.student?.name || 'نامشخص'}</p></div><button type="button" onClick={onReview}>{showReview ? 'بررسی پروپوزال' : 'مشاهده جزئیات و سوابق'} <ChevronLeft size={17} /></button></article>;
}

function EmptyState({ text }) {
  return <div className="supx-empty-state"><BookOpen size={33} /><p>{text}</p></div>;
}

function Detail({ title, children }) {
  return <div className="supx-detail"><strong>{title}</strong><p>{children}</p></div>;
}
