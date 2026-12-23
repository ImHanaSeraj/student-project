import { useEffect, useMemo, useRef, useState } from 'react';
import {
  Activity,
  AlertTriangle,
  BarChart3,
  BookOpenCheck,
  Building2,
  Check,
  ChevronLeft,
  ChevronRight,
  Clock3,
  Edit3,
  Download,
  FileText,
  Filter,
  GraduationCap,
  LayoutDashboard,
  KeyRound,
  LogOut,
  Menu,
  Plus,
  RefreshCw,
  Search,
  Settings,
  Shield,
  ShieldCheck,
  Trash2,
  UserRound,
  Users,
  X,
} from 'lucide-react';
import {
  createAdminGroup,
  createAdminUser,
  exportAdminReport,
  deleteAdminGroup,
  deleteAdminUser,
  getAdminActivity,
  getAdminGroups,
  getAdminOverview,
  getAdminReport,
  getAdminUsers,
  resetAdminProposals,
  updateAdminGroup,
  updateAdminUser,
} from '../services/api.js';
import adminDashboardBanner from '../assets/admin-dashboard-banner.jpg';
import { getEmptyListMessage } from '../lib/emptyListMessage.js';
import logo from '../assets/logo.png';
import ThemeToggle from './ThemeToggle.jsx';
import SkeletonCards from './SkeletonCards.jsx';
import SuccessMark from './SuccessMark.jsx';
import { buildAdminUserPayload, toggleUserRole } from '../lib/adminUserManagement.js';
import AdminProposalWorkspace from './AdminProposalWorkspace.jsx';
import AdminSettingsPanel from './AdminSettingsPanel.jsx';
import useModalAccessibility from '../hooks/useModalAccessibility.js';
import InternalNotifications from './InternalNotifications.jsx';
import PersianDatePicker from './PersianDatePicker.jsx';

const ROLE_INFO = {
  student: { label: 'دانشجو', icon: GraduationCap, tone: 'mint', description: 'ثبت و پیگیری پروپوزال‌ها' },
  supervisor: { label: 'استاد راهنما', icon: UserRound, tone: 'blue', description: 'بررسی علمی در نقش استاد راهنما' },
  department_head: { label: 'مدیر گروه', icon: ShieldCheck, tone: 'green', description: 'بررسی علمی در نقش مدیر گروه' },
  industry_liaison: { label: 'ارتباط با صنعت', icon: Building2, tone: 'gold', description: 'مدیریت گروه‌ها و کادر آموزشی' },
  admin: { label: 'مدیر سامانه', icon: Shield, tone: 'purple', description: 'مدیریت کاربران و تنظیمات سامانه' },
};
const ROLE_KEYS = Object.keys(ROLE_INFO);
const MENU = [
  { id: 'overview', label: 'داشبورد', icon: LayoutDashboard },
  { id: 'users', label: 'مدیریت کاربران', icon: Users },
  { id: 'roles', label: 'نقش‌ها و دسترسی‌ها', icon: ShieldCheck },
  { id: 'groups', label: 'گروه‌های آموزشی', icon: Building2 },
  { id: 'proposals', label: 'پروپوزال‌ها', icon: FileText },
  { id: 'reports', label: 'آمار و گزارش‌ها', icon: BarChart3 },
  { id: 'activity', label: 'گزارش فعالیت', icon: Activity },
  { id: 'settings', label: 'تنظیمات عمومی', icon: Settings },
  { id: 'proposal-reset', label: 'ریست پروپوزال‌ها', icon: Trash2 },
];
const STATUS_INFO = {
  submitted: { label: 'ثبت‌شده', color: '#8fdab2' },
  supervisor_review: { label: 'در انتظار استاد', color: '#48a9ff' },
  supervisor_approved: { label: 'در انتظار مدیر گروه', color: '#70c8ff' },
  department_review: { label: 'بررسی مدیر گروه', color: '#70c8ff' },
  revision_requested: { label: 'نیازمند اصلاح', color: '#efba4f' },
  approved: { label: 'تأییدشده', color: '#22d49b' },
  rejected: { label: 'رد نهایی', color: '#ed6572' },
  draft: { label: 'پیش‌نویس', color: '#9caea5' },
};
const faNumber = (value) => Number(value || 0).toLocaleString('fa-IR');
const getRoles = (user) => Array.isArray(user?.roles) && user.roles.length ? user.roles : user?.role ? [user.role] : [];
const formatDate = (date, options = { year: 'numeric', month: 'short', day: 'numeric' }) => date ? new Intl.DateTimeFormat('fa-IR', options).format(new Date(date)) : '—';

function initialUserForm(user = null) {
  return {
    name: user?.name || '',
    email: user?.email || '',
    password: '',
    roles: getRoles(user),
    academic_group: user?.academic_group || '',
    managed_group_ids: Array.isArray(user?.managed_group_ids) ? user.managed_group_ids.map(Number) : [],
    is_active: user?.is_active ?? true,
  };
}

export default function AdminDashboard({ user, theme, onThemeChange, onLogout, onChangeRole, onChangePassword }) {
  const [activePage, setActivePage] = useState('overview');
  const [mobileNav, setMobileNav] = useState(false);
  const [overview, setOverview] = useState(null);
  const [overviewLoading, setOverviewLoading] = useState(true);
  const [overviewRequestError, setOverviewRequestError] = useState('');
  const [users, setUsers] = useState([]);
  const [userPagination, setUserPagination] = useState({ current_page: 1, last_page: 1, total: 0 });
  const [usersLoading, setUsersLoading] = useState(false);
  const [usersRequestError, setUsersRequestError] = useState('');
  const [userRetryKey, setUserRetryKey] = useState(0);
  const [groups, setGroups] = useState([]);
  const [groupsLoading, setGroupsLoading] = useState(false);
  const [groupsRequestError, setGroupsRequestError] = useState('');
  const [activities, setActivities] = useState([]);
  const [activityPagination, setActivityPagination] = useState({ current_page: 1, last_page: 1, total: 0 });
  const [activityLoading, setActivityLoading] = useState(false);
  const [activityRequestError, setActivityRequestError] = useState('');
  const [activityRetryKey, setActivityRetryKey] = useState(0);
  const [activitySearch, setActivitySearch] = useState('');
  const [activityFilters, setActivityFilters] = useState({ action: '', from: '', to: '' });
  const [activityPage, setActivityPage] = useState(1);
  const [search, setSearch] = useState('');
  const [roleFilter, setRoleFilter] = useState('');
  const [groupFilter, setGroupFilter] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [userSort, setUserSort] = useState({ by: 'name', direction: 'asc' });
  const [userPage, setUserPage] = useState(1);
  const [userModal, setUserModal] = useState(null);
  const [userForm, setUserForm] = useState(initialUserForm());
  const [groupModal, setGroupModal] = useState(null);
  const [groupForm, setGroupForm] = useState({ name: '', is_active: true });
  const [saving, setSaving] = useState(false);
  const [resettingProposals, setResettingProposals] = useState(false);
  const [resetConfirmation, setResetConfirmation] = useState('');
  const [reportFilters, setReportFilters] = useState({ status: '', group_id: '', from: '', to: '', user_id: '', q: '' });
  const [reportData, setReportData] = useState(null);
  const [reportLoading, setReportLoading] = useState(false);
  const [reportRequestError, setReportRequestError] = useState('');
  const [reportRetryKey, setReportRetryKey] = useState(0);
  const [exportingReport, setExportingReport] = useState(false);
  const [error, setError] = useState('');
  const [modalError, setModalError] = useState('');
  const [notice, setNotice] = useState('');
  const [busyGroupId, setBusyGroupId] = useState(null);
  const [busyUserId, setBusyUserId] = useState(null);

  const activeMenu = MENU.find((item) => item.id === activePage) || MENU[0];
  const stats = overview?.stats || {};
  const roleCounts = overview?.role_counts || {};
  const roleData = useMemo(() => ROLE_KEYS.map((key) => ({ key, ...ROLE_INFO[key], count: roleCounts[key] || 0 })), [roleCounts]);
  const proposalStatusData = useMemo(() => Object.entries(overview?.proposal_statuses || {}).map(([status, count]) => ({
    status,
    count: Number(count),
    label: STATUS_INFO[status]?.label || status,
    color: STATUS_INFO[status]?.color || '#8ca398',
  })), [overview?.proposal_statuses]);
  const reportStatusData = useMemo(() => Object.entries(reportData?.proposal_statuses || {}).map(([status, count]) => ({
    status,
    count: Number(count),
    label: STATUS_INFO[status]?.label || status,
    color: STATUS_INFO[status]?.color || '#8ca398',
  })), [reportData?.proposal_statuses]);
  const userName = user?.name || 'مدیر سامانه';

  const refreshOverview = async () => {
    setOverviewLoading(true);
    try {
      const result = await getAdminOverview();
      setOverview(result);
      setOverviewRequestError('');
      setError('');
    } catch (requestError) {
      setOverviewRequestError(requestError.message || 'دریافت آمار سامانه ممکن نشد.');
      setError(requestError.message || 'دریافت آمار سامانه ممکن نشد.');
    } finally {
      setOverviewLoading(false);
    }
  };
  const refreshGroups = async () => {
    setGroupsLoading(true);
    setGroupsRequestError('');
    try {
      const result = await getAdminGroups();
      setGroups(result.groups || []);
      setGroupsRequestError('');
    } catch (requestError) {
      setGroupsRequestError(requestError.message || 'دریافت گروه‌ها ممکن نشد.');
    } finally {
      setGroupsLoading(false);
    }
  };

  useEffect(() => { refreshOverview(); refreshGroups(); }, []);
  useEffect(() => {
    if (!notice) return undefined;
    const timer = window.setTimeout(() => setNotice(''), 4500);
    return () => window.clearTimeout(timer);
  }, [notice]);

  useEffect(() => {
    if (activePage !== 'users') return undefined;
    let cancelled = false;
    setUsersLoading(true);
    setUsersRequestError('');
    const timer = window.setTimeout(() => {
      getAdminUsers({ q: search, role: roleFilter, group: groupFilter, status: statusFilter, sort_by: userSort.by, sort_direction: userSort.direction, page: userPage, per_page: 12 })
        .then((result) => {
          if (cancelled) return;
          setUsers(result.users || []);
          setUserPagination(result.pagination || { current_page: 1, last_page: 1, total: 0 });
          setUsersRequestError('');
          setError('');
        })
        .catch((requestError) => { if (!cancelled) setUsersRequestError(requestError.message || 'دریافت کاربران ممکن نشد.'); })
        .finally(() => { if (!cancelled) setUsersLoading(false); });
    }, search ? 220 : 0);
    return () => { cancelled = true; window.clearTimeout(timer); };
  }, [activePage, search, roleFilter, groupFilter, statusFilter, userPage, userSort, userRetryKey]);

  useEffect(() => {
    if (activePage !== 'activity') return undefined;
    let cancelled = false;
    setActivityLoading(true);
    setActivityRequestError('');
    const timer = window.setTimeout(() => {
      getAdminActivity({ q: activitySearch, ...activityFilters, page: activityPage, per_page: 20 })
        .then((result) => {
          if (cancelled) return;
          setActivities(result.activities || []);
          setActivityPagination(result.pagination || { current_page: 1, last_page: 1, total: 0 });
          setActivityRequestError('');
          setError('');
        })
        .catch((requestError) => { if (!cancelled) setActivityRequestError(requestError.message || 'دریافت گزارش فعالیت ممکن نشد.'); })
        .finally(() => { if (!cancelled) setActivityLoading(false); });
    }, activitySearch ? 220 : 0);
    return () => { cancelled = true; window.clearTimeout(timer); };
  }, [activePage, activitySearch, activityFilters, activityPage, activityRetryKey]);

  useEffect(() => {
    if (activePage !== 'reports') return undefined;
    let cancelled = false;
    setReportLoading(true);
    setReportRequestError('');
    const timer = window.setTimeout(() => {
      getAdminReport(reportFilters)
        .then((result) => { if (!cancelled) { setReportData(result); setReportRequestError(''); setError(''); } })
        .catch((requestError) => { if (!cancelled) setReportRequestError(requestError.message || 'دریافت آمار فیلترشده ناموفق بود.'); })
        .finally(() => { if (!cancelled) setReportLoading(false); });
    }, reportFilters.q ? 220 : 0);
    return () => { cancelled = true; window.clearTimeout(timer); };
  }, [activePage, reportFilters, reportRetryKey]);

  const changePage = (page) => { setActivePage(page); setMobileNav(false); setError(''); };
  const changeUserFilter = (setter, value) => { setter(value); setUserPage(1); };
  const closeUserModal = () => { setUserModal(null); setModalError(''); };
  const closeGroupModal = () => { setGroupModal(null); setModalError(''); };
  const openCreateUser = () => { setUserForm(initialUserForm()); setUserModal({ mode: 'create', user: null }); setModalError(''); setError(''); };
  const openEditUser = (selectedUser) => { setUserForm(initialUserForm(selectedUser)); setUserModal({ mode: 'edit', user: selectedUser }); setModalError(''); setError(''); };

  const toggleRole = (role) => {
    setUserForm((current) => toggleUserRole(current, role, groups));
  };

  const toggleManagedGroup = (groupId) => {
    const id = Number(groupId);
    setUserForm((current) => ({
      ...current,
      managed_group_ids: current.managed_group_ids.includes(id)
        ? current.managed_group_ids.filter((item) => item !== id)
        : [...current.managed_group_ids, id],
    }));
  };

  const submitUser = async (event) => {
    event.preventDefault();
    setSaving(true);
    setModalError('');
    setError('');
    try {
      const payload = buildAdminUserPayload(userForm);
      if (userModal.mode === 'create') await createAdminUser(payload);
      else await updateAdminUser(userModal.user.id, payload);
      setUserModal(null);
      setModalError('');
      setNotice(userModal.mode === 'create' ? 'حساب کاربری با موفقیت ایجاد شد.' : 'تغییرات کاربر ذخیره شد.');
      setUserPage(1);
      await Promise.all([refreshOverview(), refreshGroups()]);
    } catch (requestError) {
      setModalError(requestError.message || 'ذخیره کاربر انجام نشد.');
    } finally {
      setSaving(false);
    }
  };

  const removeAdminUser = async (target) => {
    if (target.is_protected || String(target.id) === String(user?.id)) return;
    const confirmed = window.confirm(
      `حذف حساب «${target.name}»؟ اگر سوابق دانشگاهی یا رویدادهای تاریخی داشته باشد، حساب فقط غیرفعال می‌شود و سوابق حفظ خواهند شد.`,
    );
    if (!confirmed) return;

    setBusyUserId(target.id);
    setError('');
    try {
      const result = await deleteAdminUser(target.id);
      setNotice(result.message || 'عملیات حساب انجام شد.');
      setUserPage(1);
      const [userResult] = await Promise.all([
        getAdminUsers({ q: search, role: roleFilter, group: groupFilter, status: statusFilter, sort_by: userSort.by, sort_direction: userSort.direction, page: 1, per_page: 12 }),
        refreshOverview(),
        refreshGroups(),
      ]);
      setUsers(userResult.users || []);
      setUserPagination(userResult.pagination || { current_page: 1, last_page: 1, total: 0 });
    } catch (requestError) {
      setError(requestError.message || 'حذف یا غیرفعال‌سازی کاربر انجام نشد.');
    } finally {
      setBusyUserId(null);
    }
  };

  const submitGroup = async (event) => {
    event.preventDefault();
    setSaving(true);
    setModalError('');
    setError('');
    try {
      if (groupModal?.mode === 'create') await createAdminGroup(groupForm.name.trim());
      else await updateAdminGroup(groupModal.group.id, { name: groupForm.name.trim(), is_active: groupForm.is_active });
      setGroupModal(null);
      setModalError('');
      setNotice(groupModal?.mode === 'create' ? 'گروه جدید ایجاد شد.' : 'گروه آموزشی به‌روزرسانی شد.');
      await Promise.all([refreshGroups(), refreshOverview()]);
    } catch (requestError) {
      setModalError(requestError.message || 'ذخیره گروه انجام نشد.');
    } finally {
      setSaving(false);
    }
  };

  const toggleGroupActive = async (group) => {
    setBusyGroupId(group.id);
    setError('');
    try {
      await updateAdminGroup(group.id, { name: group.name, is_active: !group.is_active });
      setNotice(group.is_active ? 'گروه غیرفعال شد.' : 'گروه فعال شد.');
      await Promise.all([refreshGroups(), refreshOverview()]);
    } catch (requestError) {
      setError(requestError.message || 'تغییر وضعیت گروه انجام نشد.');
    } finally {
      setBusyGroupId(null);
    }
  };

  const removeAdminGroup = async (group) => {
    const confirmed = window.confirm(
      `حذف گروه «${group.name}»؟ این عملیات فقط در صورت نبودن کاربر، پروفایل، پروپوزال یا مسئول ارتباط با صنعتِ وابسته انجام می‌شود.`,
    );
    if (!confirmed) return;

    setBusyGroupId(group.id);
    setError('');
    try {
      const result = await deleteAdminGroup(group.id);
      setNotice(result.message || 'گروه آموزشی حذف شد.');
      await Promise.all([refreshGroups(), refreshOverview()]);
    } catch (requestError) {
      setError(requestError.message || 'حذف گروه انجام نشد؛ وابستگی‌های گروه بررسی شوند.');
    } finally {
      setBusyGroupId(null);
    }
  };

  const openGroupEditor = (group = null) => {
    setGroupForm({ name: group?.name || '', is_active: group?.is_active ?? true });
    setGroupModal(group ? { mode: 'edit', group } : { mode: 'create', group: null });
    setModalError('');
    setError('');
  };

  const handleResetProposals = async (event) => {
    event.preventDefault();
    if (resetConfirmation !== 'RESET NON-REJECTED PROPOSALS') return;

    const confirmed = window.confirm(
      'تأیید نهایی: پروپوزال‌های غیرردنهایی به‌همراه سوابق و فایل‌های وابسته حذف می‌شوند. پروپوزال‌های رد نهایی و تمام تاریخچه و فایل‌های آن‌ها حفظ خواهند شد. این کار برای داده‌های حذف‌شونده برگشت‌پذیر نیست. ادامه می‌دهید؟',
    );
    if (!confirmed) return;

    setResettingProposals(true);
    setError('');
    setNotice('');
    try {
      const result = await resetAdminProposals();
      const deleted = result.deleted || {};
      setResetConfirmation('');
      await refreshOverview();
      const cleanupNote = result.file_cleanup_pending
        ? ` پاک‌سازی ${faNumber(result.file_cleanup_pending)} فایل در فضای ذخیره‌سازی نیازمند پیگیری است.`
        : '';
      setNotice(
        `${faNumber(deleted.proposals)} پروپوزال غیرردنهایی، ${faNumber(deleted.approvals)} سابقه بررسی، ${faNumber(deleted.keywords)} کلیدواژه، ${faNumber(deleted.proposal_activity_logs)} رویداد مرتبط و ${faNumber(deleted.files)} فایل حذف شد؛ ${faNumber(deleted.preserved_final_rejections)} پروپوزال رد نهایی حفظ شد.${cleanupNote}`,
      );
    } catch (requestError) {
      setError(requestError.message || 'ریست پروپوزال‌ها انجام نشد.');
    } finally {
      setResettingProposals(false);
    }
  };

  const renderProposalReset = () => {
    const totalProposals = Number(stats.proposals || 0);
    const finalRejected = Number(stats.rejected_proposals || 0);
    const resettableProposals = Math.max(0, totalProposals - finalRejected);

    return (
    <section className="admin-panel admin-proposal-reset-panel">
      <PanelTitle icon={Trash2} title="ریست پروپوزال‌ها" caption="پاک‌کردن اطلاعات پروپوزال و سوابق بررسی، بدون حذف حساب‌ها یا گروه‌ها" />
      <div className="admin-reset-warning" role="note">
        <AlertTriangle size={23} />
        <div>
          <strong>عملیات دائمی و غیرقابل‌بازگشت</strong>
          <p>پروپوزال‌های غیرردنهایی و سوابق، کلیدواژه‌ها، فایل‌ها و رویدادهای وابسته حذف می‌شوند. پروپوزال‌های رد نهایی، تصمیم‌ها، توضیحات، فایل‌ها و رویدادهای آن‌ها حذف یا بازنویسی نمی‌شوند. حساب‌ها، نقش‌ها، گروه‌ها، پروفایل دانشجویان و رویدادهای نامرتبط حفظ خواهند شد.</p>
          <p>کل پروپوزال‌ها: <b>{faNumber(totalProposals)}</b> — رد نهاییِ محفوظ: <b>{faNumber(finalRejected)}</b> — قابل ریست: <b>{faNumber(resettableProposals)}</b></p>
        </div>
      </div>
      <form className="admin-reset-form" onSubmit={handleResetProposals}>
        <label htmlFor="admin-proposal-reset-confirmation">برای ادامه عبارت زیر را دقیقاً وارد کنید: <bdi>RESET NON-REJECTED PROPOSALS</bdi></label>
        <input
          id="admin-proposal-reset-confirmation"
          type="text"
          value={resetConfirmation}
          onChange={(event) => setResetConfirmation(event.target.value)}
          placeholder="RESET NON-REJECTED PROPOSALS"
          autoComplete="off"
          spellCheck="false"
          dir="ltr"
        />
        <button
          className="admin-reset-button"
          type="submit"
          disabled={resettingProposals || resettableProposals === 0 || resetConfirmation !== 'RESET NON-REJECTED PROPOSALS'}
        >
          {resettingProposals ? <RefreshCw className="admin-spin" size={17} /> : <Trash2 size={17} />}
          {resettingProposals ? 'در حال حذف...' : 'حذف پروپوزال‌های غیرردنهایی'}
        </button>
      </form>
    </section>
    );
  };

  const renderStatCards = (values = stats) => (
    <div className="admin-stat-grid">
      <StatCard label="کل کاربران" value={values.users} icon={Users} tone="mint" note={`${faNumber(values.active_users)} حساب فعال`} />
      <StatCard label="کل پروپوزال‌ها" value={values.proposals} icon={FileText} tone="violet" note={`${faNumber(values.approved_proposals)} تأیید نهایی`} />
      <StatCard label="در حال بررسی" value={values.pending_proposals} icon={Clock3} tone="blue" note="پروپوزال‌های در گردش" />
      <StatCard label="گروه‌های آموزشی" value={values.groups} icon={Building2} tone="gold" note={`${faNumber(values.active_groups)} گروه فعال`} />
    </div>
  );

  const renderOverview = () => (
    <>
      <section className="admin-welcome">
        <div className="admin-welcome-copy">
          <span className="admin-welcome-eyebrow"><ShieldCheck size={16} /> پنل مدیریت سامانه</span>
          <h1>سلام {userName}، خوش آمدید <span aria-hidden="true">👋</span></h1>
          <p>نظارت، مدیریت و کنترل دسترسی‌های سامانه در یک نمای کلی.</p>
          <button className="admin-welcome-action" type="button" onClick={() => changePage('users')}><Users size={17} /> مدیریت کاربران <ChevronLeft size={17} /></button>
        </div>
        <img className="admin-welcome-image" src={adminDashboardBanner} alt="کتاب‌ها و کلاه فارغ‌التحصیلی در محیط دانشگاه" />
      </section>

      {overviewLoading && !overview ? <SkeletonCards count={4} /> : renderStatCards()}

      <div className="admin-overview-grid">
        <section className="admin-panel admin-trend-panel">
          <PanelTitle icon={Activity} title="روند فعالیت سامانه" caption="بر پایه داده‌های واقعی هفت روز اخیر" />
          <ActivityChart data={overview?.trend || []} requestError={!overview ? overviewRequestError : ''} onRetry={refreshOverview} />
        </section>
        <section className="admin-panel admin-status-panel">
          <PanelTitle icon={BookOpenCheck} title="وضعیت پروپوزال‌ها" caption="توزیع فعلی از پایگاه داده" />
          <StatusDonut data={proposalStatusData} total={stats.proposals || 0} requestError={!overview ? overviewRequestError : ''} onRetry={refreshOverview} />
        </section>
      </div>

      <div className="admin-overview-bottom">
        <section className="admin-panel admin-recent-panel">
          <PanelTitle icon={Clock3} title="آخرین فعالیت‌ها" actionLabel="گزارش کامل" onAction={() => changePage('activity')} />
          <ActivityList items={overview?.recent_activity || []} emptyText="هنوز فعالیتی برای گزارش ثبت نشده است." />
        </section>
        <section className="admin-panel admin-role-panel">
          <PanelTitle icon={Users} title="آمار نقش‌ها" actionLabel="مدیریت نقش‌ها" onAction={() => changePage('roles')} />
          <div className="admin-role-stat-grid">
            {roleData.filter((item) => item.key !== 'admin').map(({ key, label, icon: Icon, tone, count }) => (
              <button key={key} className={`admin-role-stat ${tone}`} type="button" onClick={() => { setRoleFilter(key); setUserPage(1); changePage('users'); }}>
                <span className="admin-role-stat-icon"><Icon size={20} /></span>
                <span className="admin-role-stat-label">{label}</span>
                <strong>{faNumber(count)}</strong>
              </button>
            ))}
          </div>
        </section>
      </div>
    </>
  );

  const renderUsers = () => {
    const emptyMessage = getEmptyListMessage({
      total: userPagination.total,
      filters: { search, roleFilter, groupFilter, statusFilter },
      empty: 'هنوز کاربری در سامانه ثبت نشده است.',
      filtered: 'کاربری با جست‌وجو یا فیلترهای انتخاب‌شده پیدا نشد.',
      pageEmpty: 'در این صفحه کاربری برای نمایش وجود ندارد؛ صفحه‌بندی را بررسی کنید.',
    });
    return (
    <section className="admin-panel admin-users-panel">
      <div className="admin-section-toolbar">
        <PanelTitle icon={Users} title="همه کاربران" caption={`${faNumber(userPagination.total)} حساب، با نمایش نقش‌های چندگانه`} />
        <button className="admin-primary-button" type="button" onClick={openCreateUser}><Plus size={17} /> افزودن کاربر</button>
      </div>
      <div className="admin-filters">
        <label className="admin-search"><Search size={18} /><input type="search" aria-label="جست‌وجوی کاربر با نام، ایمیل یا گروه آموزشی" value={search} onChange={(event) => changeUserFilter(setSearch, event.target.value)} placeholder="جستجو با نام، ایمیل یا گروه..." /></label>
        <label><Filter size={15} /><select aria-label="فیلتر نقش کاربران" value={roleFilter} onChange={(event) => changeUserFilter(setRoleFilter, event.target.value)}><option value="">همه نقش‌ها</option>{ROLE_KEYS.map((key) => <option key={key} value={key}>{ROLE_INFO[key].label}</option>)}</select></label>
        <select aria-label="فیلتر گروه کاربران" value={groupFilter} onChange={(event) => changeUserFilter(setGroupFilter, event.target.value)}><option value="">همه گروه‌ها</option>{groups.map((group) => <option key={group.id} value={group.name}>{group.name}</option>)}</select>
        <select aria-label="فیلتر وضعیت کاربران" value={statusFilter} onChange={(event) => changeUserFilter(setStatusFilter, event.target.value)}><option value="">همه وضعیت‌ها</option><option value="active">فعال</option><option value="inactive">غیرفعال</option></select>
        <label className="admin-sort-control"><span>مرتب‌سازی کاربران</span><select aria-label="مرتب‌سازی کاربران بر اساس" value={userSort.by} onChange={(event) => setUserSort((current) => ({ ...current, by: event.target.value }))}><option value="name">نام</option><option value="email">ایمیل</option><option value="role">نقش</option><option value="academic_group">گروه آموزشی</option><option value="is_active">وضعیت</option><option value="created_at">تاریخ عضویت</option></select></label>
        <button type="button" className="admin-secondary-button" aria-label={`تغییر جهت مرتب‌سازی کاربران: ${userSort.direction === 'asc' ? 'صعودی' : 'نزولی'}`} onClick={() => setUserSort((current) => ({ ...current, direction: current.direction === 'asc' ? 'desc' : 'asc' }))}>{userSort.direction === 'asc' ? 'صعودی' : 'نزولی'}</button>
      </div>
      <p className="admin-muted" role="status" aria-live="polite">{faNumber(userPagination.total)} کاربر؛ صفحه {faNumber(userPage)} از {faNumber(userPagination.last_page || 1)}</p>
      {usersRequestError && <RequestNotice message={usersRequestError} onRetry={() => setUserRetryKey((value) => value + 1)} disabled={usersLoading} />}
      {usersLoading ? <SkeletonCards count={4} /> : users.length ? (
        <div className="admin-table-wrap">
          <table className="admin-users-table">
            <caption className="sr-only">فهرست کاربران سامانه، صفحه {userPage}</caption>
            <thead><tr><th scope="col" aria-sort={['name', 'email'].includes(userSort.by) ? (userSort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>کاربر</th><th scope="col" aria-sort={userSort.by === 'role' ? (userSort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>نقش‌ها</th><th scope="col" aria-sort={userSort.by === 'academic_group' ? (userSort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>گروه آموزشی</th><th scope="col" aria-sort={userSort.by === 'is_active' ? (userSort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>وضعیت</th><th scope="col" aria-sort={userSort.by === 'created_at' ? (userSort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>تاریخ عضویت</th><th scope="col">مدیریت</th></tr></thead>
            <tbody>{users.map((item) => (
              <tr key={item.id}>
                <td><div className="admin-user-cell"><span className="admin-user-avatar">{(item.name || 'ک').trim().charAt(0)}</span><span><strong>{item.name}</strong><small dir="ltr">{item.email}</small></span></div></td>
                <td><div className="admin-role-pills">{getRoles(item).map((role) => <span key={role} className={`admin-role-pill ${ROLE_INFO[role]?.tone || 'muted'}`}>{ROLE_INFO[role]?.label || role}</span>)}</div></td>
                <td><div className="admin-user-group-summary"><span>{item.academic_group || <span className="admin-muted">ثبت نشده</span>}</span>{getRoles(item).includes('industry_liaison') && <small>گروه‌های تحت مدیریت: {(item.managed_groups || []).map((group) => group.name).join('، ') || 'تخصیص‌نیافته'}</small>}</div></td>
                <td><span className={`admin-status-pill ${item.is_active ? 'active' : 'inactive'}`}><i />{item.is_active ? 'فعال' : 'غیرفعال'}</span></td>
                <td>{formatDate(item.created_at)}</td>
                <td className="admin-user-actions">
                  <button className="admin-icon-action" type="button" onClick={() => openEditUser(item)} disabled={item.is_protected} title={item.is_protected ? 'حساب مدیر اصلی محافظت شده است' : 'ویرایش کاربر'} aria-label={`ویرایش ${item.name}`}><Edit3 size={16} /></button>
                  <button className="admin-icon-action admin-delete-action" type="button" onClick={() => removeAdminUser(item)} disabled={busyUserId === item.id || item.is_protected || String(item.id) === String(user?.id)} aria-label={`حذف یا غیرفعال‌سازی ${item.name}`} title={item.is_protected || String(item.id) === String(user?.id) ? 'این حساب محافظت شده است' : 'حذف امن یا غیرفعال‌سازی حساب'}>
                    {busyUserId === item.id ? <RefreshCw className="admin-spin" size={16} /> : <Trash2 size={16} />}
                  </button>
                </td>
              </tr>
            ))}</tbody>
          </table>
        </div>
      ) : usersRequestError ? null : <EmptyState icon={Users} text={emptyMessage} />}
      <Pagination pagination={userPagination} onPage={setUserPage} />
    </section>
    );
  };

  const renderRoles = () => (
    <section className="admin-role-page">
      <div className="admin-page-intro"><span>دسترسی‌ها</span><h2>نقش‌های سامانه</h2><p>یک کاربر می‌تواند هم‌زمان چند نقش داشته باشد؛ تغییر نقش‌ها از صفحه مدیریت کاربران انجام می‌شود.</p></div>
      <div className="admin-role-catalog">
        {roleData.map(({ key, label, description, icon: Icon, tone, count }) => (
          <article className={`admin-role-catalog-card ${tone}`} key={key}>
            <div className="admin-role-catalog-top"><span><Icon size={22} /></span><small>{faNumber(count)} کاربر</small></div>
            <h3>{label}</h3><p>{description}</p>
            <button type="button" onClick={() => { setRoleFilter(key); setUserPage(1); changePage('users'); }}>مشاهده کاربران <ChevronLeft size={16} /></button>
          </article>
        ))}
      </div>
      <div className="admin-permission-note"><ShieldCheck size={21} /><div><strong>مرز دسترسی علمی</strong><p>مدیر سامانه فقط کاربران، نقش‌ها، گروه‌ها و گزارش‌ها را مدیریت می‌کند. تأیید یا رد علمی پروپوزال در اختیار استاد راهنما و مدیر گروه باقی می‌ماند.</p></div></div>
    </section>
  );

  const renderGroups = () => (
    <section className="admin-panel admin-groups-panel">
      <div className="admin-section-toolbar"><PanelTitle icon={Building2} title="گروه‌های آموزشی" caption={`${faNumber(groups.length)} گروه در پایگاه داده`} /><button className="admin-primary-button" type="button" onClick={() => openGroupEditor()}><Plus size={17} /> افزودن گروه</button></div>
      {groupsRequestError && <RequestNotice message={groupsRequestError} onRetry={refreshGroups} disabled={groupsLoading} />}
      {groupsLoading ? <SkeletonCards count={3} /> : groups.length ? (
        <div className="admin-group-grid">{groups.map((group) => (
          <article className={`admin-group-card ${group.is_active ? '' : 'is-inactive'}`} key={group.id}>
            <span className="admin-group-icon"><Building2 size={22} /></span>
            <div className="admin-group-copy"><h3>{group.name}</h3><p>{faNumber(group.users_count)} کاربر مرتبط</p><span className={`admin-status-pill ${group.is_active ? 'active' : 'inactive'}`}><i />{group.is_active ? 'فعال' : 'غیرفعال'}</span><div className="admin-group-liaisons"><small>مسئولان ارتباط با صنعت</small>{group.industry_liaisons?.length ? group.industry_liaisons.map((liaison) => <span key={liaison.id} title={liaison.email}>{liaison.name}{!liaison.is_active ? ' (غیرفعال)' : ''}</span>) : <span className="admin-muted">تخصیص‌نیافته</span>}<button type="button" onClick={() => { setGroupFilter(group.name); setRoleFilter(''); setUserPage(1); changePage('users'); }}>مشاهده اعضای گروه</button></div></div>
            <div className="admin-group-actions">
              <button type="button" className="admin-icon-action" aria-label={`ویرایش گروه ${group.name}`} onClick={() => openGroupEditor(group)}><Edit3 size={16} /></button>
              <button type="button" className="admin-icon-action" disabled={busyGroupId === group.id} aria-label={group.is_active ? 'غیرفعال‌کردن گروه' : 'فعال‌کردن گروه'} onClick={() => toggleGroupActive(group)}>{group.is_active ? <X size={16} /> : <Check size={16} />}</button>
              <button type="button" className="admin-icon-action admin-delete-action" disabled={busyGroupId === group.id || group.id === 1} aria-label={`حذف گروه ${group.name}`} title={group.id === 1 ? 'گروه اصلی محافظت شده است' : 'حذف در صورت نداشتن وابستگی'} onClick={() => removeAdminGroup(group)}>{busyGroupId === group.id ? <RefreshCw className="admin-spin" size={16} /> : <Trash2 size={16} />}</button>
            </div>
          </article>
        ))}</div>
      ) : groupsRequestError ? null : <EmptyState icon={Building2} text="هنوز گروه آموزشی در پایگاه داده ثبت نشده است." />}
    </section>
  );

  const handleExportReport = async () => {
    setExportingReport(true);
    setError('');
    try {
      const blob = await exportAdminReport(reportFilters);
      const url = URL.createObjectURL(blob);
      const anchor = document.createElement('a');
      anchor.href = url;
      anchor.download = 'student-project-reports.csv';
      document.body.appendChild(anchor);
      anchor.click();
      anchor.remove();
      URL.revokeObjectURL(url);
      setNotice('گزارش CSV با فیلترهای انتخاب‌شده دریافت شد.');
    } catch (requestError) {
      setError(requestError.message || 'خروجی گزارش آماده نشد.');
    } finally {
      setExportingReport(false);
    }
  };

  const renderReports = () => {
    const groupsReport = reportData?.group_breakdown || [];
    const reviewerReport = reportData?.reviewer_performance || [];
    const liaisonReport = reportData?.liaison_performance || [];
    const reportUsers = reportData?.report_users || [];
    const maxGroupProposals = Math.max(1, ...groupsReport.map((group) => Number(group.proposals || 0)));
    const setReportFilter = (key, value) => setReportFilters((current) => ({ ...current, [key]: value }));
    const reportStats = reportData?.stats || {};

    return (
      <>
        <section className="admin-panel admin-report-filters">
          <div className="admin-report-filter-heading">
            <div><strong>گزارش‌ها و آمار سامانه</strong><small>داده‌های زندهٔ پروپوزال‌ها، سوابق بررسی و پیگیری‌های اداری</small></div>
            <button className="admin-primary-button" type="button" disabled={exportingReport} onClick={handleExportReport}><Download size={16} />{exportingReport ? 'در حال آماده‌سازی…' : 'دریافت خروجی کامل CSV'}</button>
          </div>
          <div className="admin-report-filter-controls">
            <label className="admin-report-search">جست‌وجو<input type="search" value={reportFilters.q} onChange={(event) => setReportFilter('q', event.target.value)} placeholder="عنوان، کد رهگیری یا نام کاربر" /></label>
            <label>وضعیت پروپوزال<select value={reportFilters.status} onChange={(event) => setReportFilter('status', event.target.value)}><option value="">همه وضعیت‌ها</option>{Object.entries(STATUS_INFO).map(([key, value]) => <option key={key} value={key}>{value.label}</option>)}</select></label>
            <label>گروه آموزشی<select value={reportFilters.group_id} onChange={(event) => setReportFilter('group_id', event.target.value)}><option value="">همه گروه‌ها</option>{groups.map((group) => <option key={group.id} value={group.id}>{group.name}</option>)}</select></label>
            <label>کاربر / مسئول<select value={reportFilters.user_id} onChange={(event) => setReportFilter('user_id', event.target.value)}><option value="">همه کاربران</option>{reportUsers.map((account) => <option key={account.id} value={account.id}>{account.name} — {account.roles.map((role) => ROLE_INFO[role]?.label || role).join('، ')}{!account.is_active ? ' (غیرفعال)' : ''}</option>)}</select></label>
            <label className="admin-report-date">از تاریخ<PersianDatePicker id="admin-report-from" calendarClassName="admin-report-calendar" value={reportFilters.from} onChange={(value) => { setReportFilter('from', value); if (value && reportFilters.to && reportFilters.to < value) setReportFilter('to', ''); }} /></label>
            <label className="admin-report-date">تا تاریخ<PersianDatePicker id="admin-report-to" calendarClassName="admin-report-calendar" value={reportFilters.to} min={reportFilters.from} onChange={(value) => setReportFilter('to', value)} /></label>
          </div>
          {reportLoading && reportData && <p className="admin-report-loading" role="status">در حال به‌روزرسانی گزارش‌های فیلترشده…</p>}
        </section>

        {reportRequestError && !reportData ? <RequestNotice message={reportRequestError} onRetry={() => setReportRetryKey((value) => value + 1)} disabled={reportLoading} /> : reportLoading && !reportData ? <SkeletonCards count={4} /> : <>
          {reportRequestError && reportData && <RequestNotice message={reportRequestError} onRetry={() => setReportRetryKey((value) => value + 1)} disabled={reportLoading} />}
          <div className="admin-report-summary-grid">
            <StatCard label="پروپوزال‌های منطبق" value={reportStats.proposals} icon={FileText} tone="violet" note={`${faNumber(reportStats.approved_proposals)} تأیید نهایی`} />
            <StatCard label="اقدامات بررسی ثبت‌شده" value={reportStats.review_actions} icon={ShieldCheck} tone="blue" note={`${faNumber(reportStats.revision_requests)} درخواست اصلاح`} />
            <StatCard label="پیگیری‌های ارتباط با صنعت" value={reportStats.liaison_follow_ups} icon={Activity} tone="mint" note={`${faNumber(reportStats.liaison_actions)} کل اقدامات اداری`} />
            <StatCard label="گروه‌های دارای پرونده" value={reportStats.groups} icon={Building2} tone="gold" note={`${faNumber(reportStats.pending_proposals)} پروپوزال در گردش`} />
          </div>

        <div className="admin-overview-grid admin-report-visual-grid">
          <section className="admin-panel admin-trend-panel">
            <PanelTitle icon={BarChart3} title="روند زمانی ثبت و اقدام" caption={reportData?.trend_granularity === 'month' ? 'تجمیع ماهانه بر اساس تاریخ واقعی رویداد' : 'روند روزانهٔ ۳۰ روز اخیر یا بازهٔ انتخاب‌شده'} />
            <ReportTrendChart data={reportData?.trend || []} granularity={reportData?.trend_granularity || 'day'} />
          </section>
          <section className="admin-panel admin-status-panel">
            <PanelTitle icon={BookOpenCheck} title="توزیع وضعیت پروپوزال‌ها" caption="همهٔ وضعیت‌های گردش‌کار بر اساس دادهٔ پایگاه داده" />
            <StatusDonut data={reportStatusData} total={reportStats.proposals || 0} />
          </section>
        </div>

        <section className="admin-panel admin-report-groups">
          <PanelTitle icon={Building2} title="گزارش بر اساس گروه آموزشی" caption="تعداد پرونده، وضعیت و اقدامات ثبت‌شده در هر گروه" />
          {groupsReport.length ? <div className="admin-report-table-wrap"><table className="admin-report-table">
            <thead><tr><th>گروه آموزشی</th><th>پروپوزال‌ها</th><th>وضعیت</th><th>اقدامات بررسی</th><th>پیگیری‌های اداری</th></tr></thead>
            <tbody>{groupsReport.map((group) => <tr key={group.group_id ?? 'no-group'}>
              <td>{group.group_name}</td>
              <td><strong>{faNumber(group.proposals)}</strong><div className="admin-report-group-meter"><i style={{ '--admin-report-share': `${Math.max(4, group.proposals / maxGroupProposals * 100)}%` }} /></div></td>
              <td><span className="admin-report-state-count is-approved">تأیید {faNumber(group.approved)}</span><span className="admin-report-state-count is-rejected">رد {faNumber(group.rejected)}</span><span className="admin-report-state-count is-pending">در گردش {faNumber(group.pending)}</span></td>
              <td>{faNumber(group.review_actions)}</td><td>{faNumber(group.liaison_follow_ups)}</td>
            </tr>)}</tbody>
          </table></div> : <EmptyState icon={Building2} text="برای فیلترهای انتخاب‌شده، پرونده‌ای در گروه‌های آموزشی ثبت نشده است." />}
        </section>

        <div className="admin-report-performance-grid">
          <section className="admin-panel admin-report-performance">
            <PanelTitle icon={UserRound} title="عملکرد استادان و مدیران گروه" caption="محاسبه‌شده از تصمیم‌های واقعی و تاریخچهٔ بررسی پروپوزال‌ها" />
            {reviewerReport.length ? <div className="admin-report-table-wrap"><table className="admin-report-table">
              <thead><tr><th>بررسی‌کننده</th><th>مرحله</th><th>تعداد اقدامات</th><th>تأیید</th><th>اصلاح</th><th>رد</th><th>آخرین اقدام</th></tr></thead>
              <tbody>{reviewerReport.map((item) => <tr key={`${item.user_id}-${item.stage}`}>
                <td><strong>{item.user_name}</strong><small className="admin-report-subvalue">{faNumber(item.proposals_reviewed)} پروپوزال متمایز</small></td>
                <td>{item.stage === 'supervisor' ? 'استاد راهنما' : 'مدیر گروه'}</td>
                <td>{faNumber(item.actions)}</td><td>{faNumber(item.approved)}</td><td>{faNumber(item.revision_requested)}</td><td>{faNumber(item.rejected)}</td><td>{formatDate(item.last_action_at)}</td>
              </tr>)}</tbody>
            </table></div> : <EmptyState icon={UserRound} text="در این بازه و با این فیلترها اقدام بررسی ثبت نشده است." />}
          </section>

          <section className="admin-panel admin-report-performance">
            <PanelTitle icon={Building2} title="فعالیت مسئولان ارتباط با صنعت" caption="بر اساس پیگیری، تغییر وضعیت و نتیجه‌های اداری ثبت‌شده" />
            {liaisonReport.length ? <div className="admin-report-table-wrap"><table className="admin-report-table">
              <thead><tr><th>مسئول</th><th>پرونده‌ها</th><th>پیگیری</th><th>تغییر وضعیت</th><th>نتیجه</th><th>مجموع</th></tr></thead>
              <tbody>{liaisonReport.map((item) => <tr key={item.user_id ?? item.user_name}>
                <td><strong>{item.user_name}</strong><small className="admin-report-subvalue">آخرین اقدام: {formatDate(item.last_action_at)}</small></td>
                <td>{faNumber(item.proposals)}</td><td>{faNumber(item.follow_ups)}</td><td>{faNumber(item.status_changes)}</td><td>{faNumber(item.final_results)}</td><td><strong>{faNumber(item.actions)}</strong></td>
              </tr>)}</tbody>
            </table></div> : <EmptyState icon={Building2} text="برای این فیلترها سابقهٔ پیگیری اداری ثبت نشده است." />}
          </section>
        </div>

        <section className="admin-panel admin-report-roles"><PanelTitle icon={Shield} title="ترکیب نقش‌های کاربران" caption="نمای کلی کاربران سامانه؛ حساب‌های چندنقشی در هر نقش محاسبه شده‌اند" /><div className="admin-role-count-list">{roleData.map(({ key, label, icon: Icon, count, tone }) => <div key={key} className={`admin-role-count-row ${tone}`}><span><Icon size={18} />{label}</span><strong>{faNumber(count)}</strong></div>)}</div></section>
        </>}
      </>
    );
  };

  const renderActivity = () => {
    const emptyMessage = getEmptyListMessage({
      total: activityPagination.total,
      filters: { search: activitySearch, ...activityFilters },
      empty: 'هنوز رویدادی در سامانه ثبت نشده است. فعالیت‌های واقعی از این پس در این بخش ثبت می‌شوند.',
      filtered: 'برای جست‌وجو یا فیلترهای انتخاب‌شده رویدادی پیدا نشد.',
      pageEmpty: 'در این صفحه رویدادی برای نمایش وجود ندارد.',
    });
    return (
    <section className="admin-panel admin-activity-panel">
      <div className="admin-section-toolbar"><PanelTitle icon={Activity} title="گزارش فعالیت سامانه" caption={`${faNumber(activityPagination.total)} رویداد ثبت‌شده در پایگاه داده`} /><label className="admin-search admin-activity-search"><Search size={17} /><input value={activitySearch} onChange={(event) => { setActivitySearch(event.target.value); setActivityPage(1); }} placeholder="جستجو در فعالیت‌ها..." /></label></div>
      <div className="admin-activity-filter-controls"><label>نوع عملیات<select value={activityFilters.action} onChange={(event) => { setActivityFilters({ ...activityFilters, action: event.target.value }); setActivityPage(1); }}><option value="">همه عملیات</option>{['user.created', 'user.updated', 'user.deactivated', 'user.deleted', 'group.created', 'group.updated', 'group.deleted', 'settings.updated', 'proposal.deleted', 'admin.proposals.reset'].map((action) => <option key={action} value={action}>{action}</option>)}</select></label><label className="admin-report-date">از تاریخ<PersianDatePicker id="admin-activity-from" calendarClassName="admin-report-calendar" value={activityFilters.from} onChange={(value) => { setActivityFilters((current) => ({ ...current, from: value, ...(value && current.to && current.to < value ? { to: '' } : {}) })); setActivityPage(1); }} /></label><label className="admin-report-date">تا تاریخ<PersianDatePicker id="admin-activity-to" calendarClassName="admin-report-calendar" value={activityFilters.to} min={activityFilters.from} onChange={(value) => { setActivityFilters((current) => ({ ...current, to: value })); setActivityPage(1); }} /></label></div>
      {activityRequestError && <RequestNotice message={activityRequestError} onRetry={() => setActivityRetryKey((value) => value + 1)} disabled={activityLoading} />}
      {activityLoading ? <SkeletonCards count={4} layout="list" /> : activities.length ? <ActivityList items={activities} /> : activityRequestError ? null : <EmptyState icon={Activity} text={emptyMessage} />}
      <Pagination pagination={activityPagination} onPage={setActivityPage} />
    </section>
    );
  };

  const renderContent = () => {
    if (activePage === 'users') return renderUsers();
    if (activePage === 'roles') return renderRoles();
    if (activePage === 'groups') return renderGroups();
    if (activePage === 'proposals') return <AdminProposalWorkspace groups={groups} />;
    if (activePage === 'reports') return renderReports();
    if (activePage === 'activity') return renderActivity();
    if (activePage === 'settings') return <AdminSettingsPanel onNotice={setNotice} />;
    if (activePage === 'proposal-reset') return renderProposalReset();
    return renderOverview();
  };

  return (
    <div className={`admin-shell ${theme === 'dark' ? 'admin-dark' : ''}`} dir="rtl">
      {mobileNav && <button className="admin-sidebar-overlay" type="button" aria-label="بستن منو" onClick={() => setMobileNav(false)} />}
      <aside className={`admin-sidebar ${mobileNav ? 'open' : ''}`}>
        <div className="admin-brand"><span className="admin-brand-logo"><img src={logo} alt="" /></span><strong>دانشکده ملی مهارت</strong><small>پنل مدیریت سامانه</small></div>
        <nav className="admin-navigation" aria-label="منوی مدیر سامانه">
          {MENU.map(({ id, label, icon: Icon }) => <button type="button" key={id} className={activePage === id ? 'active' : ''} onClick={() => changePage(id)}><Icon size={19} /><span>{label}</span>{activePage === id && <ChevronLeft size={15} />}</button>)}
        </nav>
        <div className="admin-sidebar-bottom">
          {onChangeRole && <button type="button" onClick={onChangeRole}><Users size={17} /> تغییر پنل کاربری</button>}
          <button type="button" onClick={onChangePassword}><KeyRound size={17} /> تغییر رمز عبور</button>
          <button type="button" className="admin-logout" onClick={onLogout}><LogOut size={18} /> خروج از سامانه</button>
        </div>
      </aside>

      <div className="admin-main">
        <header className="admin-topbar">
          <button className="admin-mobile-menu" type="button" onClick={() => setMobileNav((open) => !open)} aria-label="باز کردن منو"><Menu size={21} /></button>
          <div className="admin-breadcrumb"><span>مدیریت سامانه</span><ChevronLeft size={14} /><strong>{activeMenu.label}</strong></div>
          <div className="admin-topbar-actions"><InternalNotifications theme={theme} /><ThemeToggle theme={theme} onChange={onThemeChange} /><span className="admin-topbar-divider" /><div className="admin-topbar-user"><span><ShieldCheck size={17} /></span><div><strong>{userName}</strong><small>{user?.email || 'مدیر سامانه'}</small></div></div></div>
        </header>
        <main className="admin-content">
          {notice && <div className="admin-success-toast" role="status"><SuccessMark /><span>{notice}</span><button type="button" onClick={() => setNotice('')} aria-label="بستن"><X size={16} /></button></div>}
          {error && <div className="admin-error-banner" role="alert"><span>{error}</span><button type="button" onClick={() => setError('')} aria-label="بستن"><X size={16} /></button></div>}
          {activePage !== 'overview' && <div className="admin-page-heading"><div><span>مدیریت و گزارش</span><h1>{activeMenu.label}</h1></div><button className="admin-refresh-button" type="button" onClick={() => { if (activePage === 'users') setUserRetryKey((value) => value + 1); else if (activePage === 'groups') refreshGroups(); else if (activePage === 'activity') setActivityRetryKey((value) => value + 1); else if (activePage === 'reports') setReportRetryKey((value) => value + 1); refreshOverview(); }}><RefreshCw size={16} /> به‌روزرسانی</button></div>}
          {activePage === 'overview' && overviewLoading && !overview ? <div className="admin-overview-loading"><SkeletonCards count={4} /><SkeletonCards count={2} /></div> : renderContent()}
        </main>
      </div>

      {userModal && <UserModal mode={userModal.mode} form={userForm} setForm={setUserForm} groups={groups} saving={saving} error={modalError} onClose={closeUserModal} onSubmit={submitUser} onToggleRole={toggleRole} onToggleManagedGroup={toggleManagedGroup} />}
      {groupModal && <GroupModal mode={groupModal.mode} form={groupForm} setForm={setGroupForm} saving={saving} error={modalError} onClose={closeGroupModal} onSubmit={submitGroup} />}
    </div>
  );

}

function StatCard({ label, value, icon: Icon, tone, note }) {
  return <article className={`admin-stat-card ${tone}`}><span className="admin-stat-icon"><Icon size={22} /></span><div><small>{label}</small><strong>{faNumber(value)}</strong><span>{note}</span></div></article>;
}

function PanelTitle({ icon: Icon, title, caption, actionLabel, onAction }) {
  return <header className="admin-panel-heading"><div className="admin-panel-title"><span><Icon size={18} /></span><div><h2>{title}</h2>{caption && <p>{caption}</p>}</div></div>{actionLabel && <button type="button" onClick={onAction}>{actionLabel}<ChevronLeft size={15} /></button>}</header>;
}

function ActivityChart({ data, requestError = '', onRetry }) {
  const width = 720;
  const height = 210;
  const padding = { top: 20, right: 20, bottom: 38, left: 36 };
  const proposals = data.map((item) => Number(item.proposals || 0));
  const users = data.map((item) => Number(item.users || 0));
  const max = Math.max(1, ...proposals, ...users);
  if (requestError) return <ChartEmptyState text={`دریافت داده‌های نمودار ناموفق بود: ${requestError}`} onRetry={onRetry} error />;
  if (!data.length || ![...proposals, ...users].some((value) => value > 0)) return <ChartEmptyState text="در این بازه زمانی داده‌ای برای نمایش نمودار ثبت نشده است." />;
  const xFor = (index) => padding.left + (data.length < 2 ? 0 : index * (width - padding.left - padding.right) / (data.length - 1));
  const yFor = (value) => padding.top + (1 - value / max) * (height - padding.top - padding.bottom);
  const pathFor = (values) => values.map((value, index) => `${index ? 'L' : 'M'}${xFor(index)},${yFor(value)}`).join(' ');
  const proposalPath = pathFor(proposals);
  const usersPath = pathFor(users);
  const proposalArea = data.length ? `${proposalPath} L${xFor(data.length - 1)},${height - padding.bottom} L${xFor(0)},${height - padding.bottom} Z` : '';
  return <div className="admin-chart-wrap"><svg className="admin-activity-chart" viewBox={`0 0 ${width} ${height}`} role="img" aria-label="نمودار ثبت‌نام کاربران و پروپوزال‌های هفت روز اخیر"><defs><linearGradient id="admin-chart-fill" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stopColor="#27d89c" stopOpacity=".32" /><stop offset="1" stopColor="#27d89c" stopOpacity=".015" /></linearGradient></defs>{[0, .33, .66, 1].map((ratio) => { const y = padding.top + ratio * (height - padding.top - padding.bottom); return <g key={ratio}><line x1={padding.left} x2={width - padding.right} y1={y} y2={y} /><text x={padding.left - 9} y={y + 4} textAnchor="end">{faNumber(Math.round(max * (1 - ratio)))}</text></g>; })}{proposalArea && <path className="admin-chart-area" d={proposalArea} />}<path className="admin-chart-line" d={proposalPath} /><path className="admin-chart-line admin-chart-users-line" d={usersPath} />{data.map((item, index) => <g key={item.date}><circle className="admin-chart-point-halo" cx={xFor(index)} cy={yFor(proposals[index])} r="8" /><circle className="admin-chart-point" cx={xFor(index)} cy={yFor(proposals[index])} r="3.7" /><circle className="admin-chart-users-point" cx={xFor(index)} cy={yFor(users[index])} r="3.3" /><text className="admin-chart-date" x={xFor(index)} y={height - 10} textAnchor="middle">{formatDate(item.date, { weekday: 'short' })}</text></g>)}</svg><div className="admin-chart-legend"><span><i /> پروپوزال جدید</span><span><i /> ثبت‌نام کاربران</span></div></div>;
}

function ReportTrendChart({ data, granularity }) {
  const width = 720;
  const height = 210;
  const padding = { top: 20, right: 20, bottom: 38, left: 36 };
  const series = [
    { key: 'proposals', label: 'پروپوزال‌های ثبت‌شده', className: 'proposals' },
    { key: 'reviews', label: 'اقدامات بررسی', className: 'reviews' },
    { key: 'liaison_actions', label: 'اقدامات ارتباط با صنعت', className: 'liaison' },
  ];
  const values = Object.fromEntries(series.map(({ key }) => [key, data.map((item) => Number(item[key] || 0))]));
  const max = Math.max(1, ...Object.values(values).flat());
  const xFor = (index) => padding.left + (data.length < 2 ? 0 : index * (width - padding.left - padding.right) / (data.length - 1));
  const yFor = (value) => padding.top + (1 - value / max) * (height - padding.top - padding.bottom);
  const pathFor = (points) => points.map((value, index) => `${index ? 'L' : 'M'}${xFor(index)},${yFor(value)}`).join(' ');
  const showDate = (index) => data.length <= 8 || index === 0 || index === data.length - 1 || index % Math.ceil(data.length / 6) === 0;
  if (!data.length || !Object.values(values).flat().some((value) => value > 0)) return <ChartEmptyState text="در بازهٔ انتخاب‌شده رویدادی برای نمایش در نمودار روند ثبت نشده است." />;

  return <div className="admin-chart-wrap"><svg className="admin-activity-chart admin-report-trend-chart" viewBox={`0 0 ${width} ${height}`} role="img" aria-label="روند پروپوزال‌ها، بررسی‌ها و اقدامات ارتباط با صنعت">
    {[0, .33, .66, 1].map((ratio) => { const y = padding.top + ratio * (height - padding.top - padding.bottom); return <g key={ratio}><line x1={padding.left} x2={width - padding.right} y1={y} y2={y} /><text x={padding.left - 9} y={y + 4} textAnchor="end">{faNumber(Math.round(max * (1 - ratio)))}</text></g>; })}
    {series.map(({ key, className }) => <g key={key}><path className={`admin-report-trend-line ${className}`} d={pathFor(values[key])} />{data.map((item, index) => <circle key={`${key}-${item.date}`} className={`admin-report-trend-point ${className}`} cx={xFor(index)} cy={yFor(values[key][index])} r="3" />)}</g>)}
    {data.map((item, index) => <text key={item.date} className="admin-chart-date" x={xFor(index)} y={height - 10} textAnchor="middle" opacity={showDate(index) ? 1 : 0}>{formatDate(granularity === 'month' ? `${item.date}-01` : item.date, granularity === 'month' ? { year: '2-digit', month: 'short' } : { month: 'short', day: 'numeric' })}</text>)}
  </svg><div className="admin-chart-legend admin-report-trend-legend">{series.map(({ key, label, className }) => <span key={key}><i className={className} />{label}</span>)}</div></div>;
}

function StatusDonut({ data, total, requestError = '', onRetry }) {
  if (requestError) return <ChartEmptyState text={`دریافت داده‌های وضعیت ناموفق بود: ${requestError}`} onRetry={onRetry} error />;
  let cursor = 0;
  const segments = data.filter((item) => item.count > 0).map((item) => {
    const start = cursor;
    cursor += total ? item.count / total * 100 : 0;
    return `${item.color} ${start}% ${cursor}%`;
  });
  const background = segments.length ? `conic-gradient(${segments.join(',')})` : 'conic-gradient(#9eaaa3 0 100%)';
  return <div className="admin-status-donut-wrap"><div className="admin-status-donut" style={{ '--donut-bg': background }}><div><strong>{faNumber(total)}</strong><span>پروپوزال</span></div></div><ul className="admin-status-legend">{Number(total) === 0 ? <li className="admin-muted">در بازهٔ انتخاب‌شده پروپوزالی ثبت نشده است.</li> : data.length ? data.map((item) => <li key={item.status}><span><i style={{ background: item.color }} />{item.label}</span><strong>{faNumber(item.count)}</strong></li>) : <li className="admin-muted">جزئیات توزیع وضعیت در دسترس نیست.</li>}</ul></div>;
}

function ActivityList({ items, emptyText = 'فعالیتی برای نمایش وجود ندارد.' }) {
  if (!items.length) return <EmptyState icon={Activity} text={emptyText} />;
  return <ol className="admin-activity-list">{items.map((item) => <li key={item.id}><span className={`admin-activity-icon ${String(item.action).startsWith('proposal') ? 'proposal' : 'user'}`}>{String(item.action).startsWith('proposal') ? <FileText size={16} /> : <Users size={16} />}</span><div><strong>{item.description}</strong><small>{item.actor?.name || 'سامانه'}{item.target_label ? ` · ${item.target_label}` : ''}</small>{item.metadata && Object.keys(item.metadata).length > 0 && <details><summary>نمایش جزئیات تغییر</summary><pre>{JSON.stringify(item.metadata, null, 2)}</pre></details>}</div><time dateTime={item.created_at}>{formatDate(item.created_at, { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' })}</time></li>)}</ol>;
}

function Pagination({ pagination, onPage }) {
  const current = pagination.current_page || 1;
  const last = pagination.last_page || 1;
  if (last <= 1) return <div className="admin-pagination-total">{faNumber(pagination.total)} مورد</div>;
  return <div className="admin-pagination"><span>{faNumber(pagination.total)} مورد · صفحهٔ {faNumber(current)} از {faNumber(last)}</span><div><button type="button" disabled={current <= 1} onClick={() => onPage(current - 1)} aria-label="صفحه قبل"><ChevronRight size={17} /></button><button type="button" disabled={current >= last} onClick={() => onPage(current + 1)} aria-label="صفحه بعد"><ChevronLeft size={17} /></button></div></div>;
}

function EmptyState({ icon: Icon, text }) { return <div className="admin-empty-state"><span><Icon size={24} /></span><p>{text}</p></div>; }

function RequestNotice({ message, onRetry, disabled = false }) {
  return <div className="admin-request-error" role="alert"><span>{message}</span><button className="admin-secondary-button" type="button" onClick={onRetry} disabled={disabled}>{disabled ? 'در حال تلاش…' : 'تلاش مجدد'}</button></div>;
}

function ChartEmptyState({ text, onRetry, error = false }) {
  return <div className="admin-empty-state admin-chart-empty" role={error ? 'alert' : 'status'}><span><BarChart3 size={24} /></span><p>{text}</p>{onRetry && <button className="admin-secondary-button" type="button" onClick={onRetry}>تلاش مجدد</button>}</div>;
}

function UserModal({ mode, form, setForm, groups, saving, error, onClose, onSubmit, onToggleRole, onToggleManagedGroup }) {
  const dialogRef = useRef(null);
  const requiresGroup = form.roles.some((role) => ['student', 'supervisor', 'department_head'].includes(role));
  const isLiaison = form.roles.includes('industry_liaison');
  const hasLiaisonGroup = form.managed_group_ids.length > 0;
  useModalAccessibility({ open: true, containerRef: dialogRef, onEscape: () => { if (!saving) onClose(); } });
  return <div className="admin-modal-backdrop" onMouseDown={(event) => { if (event.target === event.currentTarget && !saving) onClose(); }}><section ref={dialogRef} className="admin-modal" role="dialog" aria-modal="true" aria-labelledby="admin-user-modal-title" tabIndex={-1}><header><div><span><Users size={18} /></span><div><h2 id="admin-user-modal-title">{mode === 'create' ? 'افزودن کاربر جدید' : 'ویرایش حساب کاربری'}</h2><p>نقش‌های چندگانه برای یک حساب قابل انتخاب هستند.</p></div></div><button type="button" data-dialog-close onClick={onClose} disabled={saving} aria-label="بستن"><X size={19} /></button></header><form onSubmit={onSubmit}>
    {error && <div className="admin-error-banner" role="alert">{error}</div>}
    <div className="admin-form-grid"><label>نام و نام خانوادگی<input data-dialog-initial-focus required maxLength={255} value={form.name} disabled={saving} onChange={(event) => setForm({ ...form, name: event.target.value })} placeholder="نام کاربر" /></label><label>ایمیل<input type="email" required value={form.email} disabled={saving} onChange={(event) => setForm({ ...form, email: event.target.value })} placeholder="name@example.com" dir="ltr" /></label></div>
    <label>{mode === 'create' ? 'گذرواژهٔ اولیه' : 'گذرواژهٔ جدید (اختیاری)'}<input type="password" minLength={8} required={mode === 'create'} autoComplete="new-password" value={form.password} disabled={saving} onChange={(event) => setForm({ ...form, password: event.target.value })} placeholder={mode === 'create' ? 'حداقل ۸ نویسه' : 'برای تغییر وارد کنید'} dir="ltr" /></label>
    <label>گروه آموزشی{requiresGroup && <small>برای نقش دانشجو، استاد راهنما یا مدیر گروه الزامی است.</small>}<select required={requiresGroup} value={form.academic_group} disabled={saving} onChange={(event) => setForm({ ...form, academic_group: event.target.value })}><option value="">بدون تخصیص / انتخاب گروه</option>{groups.filter((group) => group.is_active || group.name === form.academic_group).map((group) => <option key={group.id} value={group.name}>{group.name}{!group.is_active ? ' (غیرفعال)' : ''}</option>)}</select></label>
    {isLiaison && <fieldset className="admin-role-fieldset"><legend>گروه‌های تحت مدیریت مسئول ارتباط با صنعت <small>انتخاب صریح الزامی است</small></legend><p className="admin-liaison-group-help">این مجوزها دامنهٔ پرونده‌ها و فایل‌های قابل مشاهده را تعیین می‌کنند. نقش مسئول ارتباط با صنعت با نقش تصمیم‌گیری علمی ترکیب نمی‌شود.</p><div>{groups.map((group) => { const id = Number(group.id); return <label key={group.id} className={form.managed_group_ids.includes(id) ? 'checked' : ''}><input type="checkbox" checked={form.managed_group_ids.includes(id)} disabled={saving || (!group.is_active && !form.managed_group_ids.includes(id))} onChange={() => onToggleManagedGroup(id)} /><Building2 size={16} /><span>{group.name}{!group.is_active ? ' (غیرفعال)' : ''}</span></label>; })}</div>{!hasLiaisonGroup && <small className="admin-liaison-group-error">برای ساخت یا ذخیره مسئول ارتباط با صنعت، دست‌کم یک گروه مجاز انتخاب کنید.</small>}</fieldset>}
    <fieldset className="admin-role-fieldset"><legend>نقش‌ها <small>حداقل یک نقش</small></legend><div>{ROLE_KEYS.map((role) => { const Icon = ROLE_INFO[role].icon; const liaisonConflict = role === 'industry_liaison' ? form.roles.some((item) => ['supervisor', 'department_head'].includes(item)) : ['supervisor', 'department_head'].includes(role) && form.roles.includes('industry_liaison'); const blocked = liaisonConflict && !form.roles.includes(role); return <label key={role} className={form.roles.includes(role) ? 'checked' : ''}><input type="checkbox" checked={form.roles.includes(role)} disabled={saving || blocked} onChange={() => onToggleRole(role)} /><Icon size={17} /><span>{ROLE_INFO[role].label}</span></label>; })}</div></fieldset>
    <label className="admin-switch-row"><span><strong>وضعیت حساب</strong><small>{form.is_active ? 'کاربر امکان ورود دارد' : 'ورود کاربر مسدود است'}</small></span><input type="checkbox" checked={form.is_active} disabled={saving} onChange={(event) => setForm({ ...form, is_active: event.target.checked })} /></label>
    <footer><button className="admin-secondary-button" type="button" onClick={onClose} disabled={saving}>انصراف</button><button className="admin-primary-button" type="submit" disabled={saving || form.roles.length === 0 || (isLiaison && !hasLiaisonGroup)}>{saving ? <RefreshCw className="admin-spin" size={16} /> : <Check size={16} />}{mode === 'create' ? 'ایجاد کاربر' : 'ذخیره تغییرات'}</button></footer>
  </form></section></div>;
}

function GroupModal({ mode, form, setForm, saving, error, onClose, onSubmit }) {
  const dialogRef = useRef(null);
  useModalAccessibility({ open: true, containerRef: dialogRef, onEscape: () => { if (!saving) onClose(); } });
  return <div className="admin-modal-backdrop" onMouseDown={(event) => { if (event.target === event.currentTarget && !saving) onClose(); }}><section ref={dialogRef} className="admin-modal admin-group-modal" role="dialog" aria-modal="true" aria-labelledby="admin-group-modal-title" tabIndex={-1}><header><div><span><Building2 size={18} /></span><div><h2 id="admin-group-modal-title">{mode === 'create' ? 'افزودن گروه آموزشی' : 'ویرایش گروه آموزشی'}</h2><p>کاربران منتسب به این گروه با تغییر نام به‌روزرسانی می‌شوند.</p></div></div><button type="button" data-dialog-close onClick={onClose} disabled={saving} aria-label="بستن"><X size={19} /></button></header><form onSubmit={onSubmit}>{error && <div className="admin-error-banner" role="alert">{error}</div>}<label>نام گروه<input data-dialog-initial-focus required minLength={2} maxLength={150} value={form.name} disabled={saving} onChange={(event) => setForm({ ...form, name: event.target.value })} /></label>{mode === 'edit' && <label className="admin-switch-row"><span><strong>وضعیت گروه</strong><small>{form.is_active ? 'قابل انتساب به کاربران' : 'برای انتساب جدید غیرفعال'}</small></span><input type="checkbox" checked={form.is_active} disabled={saving} onChange={(event) => setForm({ ...form, is_active: event.target.checked })} /></label>}<footer><button type="button" className="admin-secondary-button" onClick={onClose} disabled={saving}>انصراف</button><button type="submit" className="admin-primary-button" disabled={saving}>{saving ? <RefreshCw className="admin-spin" size={16} /> : <Check size={16} />}{mode === 'create' ? 'ایجاد گروه' : 'ذخیره تغییرات'}</button></footer></form></section></div>;
}
