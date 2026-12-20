import React, { useEffect, useState } from 'react';
import industryHero from '../assets/industry-dashboard-reference-hero.jpg';
import industryActivityArt from '../assets/industry-dashboard-reference-activity-art.jpg';
import industryCrest from '../assets/logo.png';
import SkeletonCards from './SkeletonCards.jsx';
import SuccessMark from './SuccessMark.jsx';
import { academicGroupName } from '../lib/academicGroupName.js';
import { Activity, Sun, Moon, ArrowLeft, Leaf,
  LayoutDashboard,
  Users,
  GraduationCap,
  FileCheck2,
  ClipboardList,
  Plus,
  Search,
  RefreshCw,
  Power,
  UserRound,
  Mail,
  Building2,
  Clock3,
  CheckCircle2,
  Menu,
  X,
  LogOut,
  AlertCircle,
  Trash2,
  Download,
  Archive,
  FileText,
} from 'lucide-react';

import {
  getAcademicStaff,
  createAcademicStaff,
  updateAcademicStaffStatus,
  getApprovedProposals,
  getAcademicGroups,
  createAcademicGroup,
  getManagedAcademicGroups,
  updateManagedAcademicGroups,
  getIndustryProposalFiles,
  downloadIndustryProposalFile,
  downloadIndustryProposalArchive,
  resetIndustryLiaisonWorkspace,
} from '../services/api';

const navigation = [
  { id: 'dashboard', label: 'داشبورد', icon: LayoutDashboard },
  { id: 'groups', label: 'مدیریت گروه‌های آموزشی', icon: Building2 },
  { id: 'staff', label: 'مدیریت کادر آموزشی', icon: Users },
  { id: 'proposals', label: 'پروپوزال‌های تأییدشده', icon: FileCheck2 },
  { id: 'tracking', label: 'پیگیری اداری', icon: ClipboardList },
  { id: 'reset', label: 'ریست اطلاعات و فایل‌ها', icon: Trash2 },
];

const roleLabels = {
  supervisor: 'استاد راهنما',
  department_head: 'مدیر گروه',
};

const approvalStageLabels = {
  supervisor: 'بررسی استاد راهنما',
  department_head: 'بررسی مدیر گروه',
};

const approvalDecisionLabels = {
  pending: 'در انتظار بررسی',
  approved: 'تأیید شده',
  revision_requested: 'نیازمند اصلاح',
  rejected: 'رد شده',
};

const formatProposalDate = (value) => {
  if (!value) return 'ثبت نشده';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? 'ثبت نشده' : date.toLocaleDateString('fa-IR');
};

// دریافت نقش‌های یک عضو با پشتیبانی از ساختار قدیمی و جدید
const getMemberRoles = (member) => {
  if (Array.isArray(member?.roles) && member.roles.length > 0) {
    return member.roles;
  }

  return member?.role ? [member.role] : [];
};

function IndustryLiaisonDashboard({ user, theme, onThemeChange, onLogout }) {
  const [activePage, setActivePage] = useState('dashboard');
  const [menuOpen, setMenuOpen] = useState(false);

  const [staff, setStaff] = useState([]);
  const [proposals, setProposals] = useState([]);
  const [selectedProposal, setSelectedProposal] = useState(null);
  const [proposalFiles, setProposalFiles] = useState([]);
  const [proposalFilesLoading, setProposalFilesLoading] = useState(false);
  const [proposalFilesError, setProposalFilesError] = useState('');
  const [downloadingFileId, setDownloadingFileId] = useState(null);
  const [downloadingArchive, setDownloadingArchive] = useState(false);
  const [resetConfirmation, setResetConfirmation] = useState('');
  const [resettingWorkspace, setResettingWorkspace] = useState(false);
  const [allGroups, setAllGroups] = useState([]);
  const [managedGroups, setManagedGroups] = useState([]);
  const [selectedGroupIds, setSelectedGroupIds] = useState([]);

  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');

  const [search, setSearch] = useState('');
  const [roleFilter, setRoleFilter] = useState('all');
  const [showForm, setShowForm] = useState(false);

  const [newGroupName, setNewGroupName] = useState('');

  const [form, setForm] = useState({
    name: '',
    email: '',
    password: '',
    roles: ['supervisor'],
    academic_group_id: '',
  });

  // =====================================================
  // دریافت اطلاعات داشبورد
  // =====================================================

  const loadData = async () => {
    setLoading(true);
    setError('');

    try {
      const [
        staffResponse,
        proposalResponse,
        groupsResponse,
        managedResponse,
      ] = await Promise.all([
        getAcademicStaff(),
        getApprovedProposals(),
        getAcademicGroups(),
        getManagedAcademicGroups(),
      ]);

      const groups = groupsResponse.groups || [];
      const managed = managedResponse.groups || [];

      setStaff(staffResponse.staff || []);
      setProposals(proposalResponse.proposals || []);
      setAllGroups(groups);
      setManagedGroups(managed);

      const managedIds = managed.map((group) => Number(group.id));

      setSelectedGroupIds(managedIds);

      setForm((previous) => ({
        ...previous,
        academic_group_id: managedIds.includes(
          Number(previous.academic_group_id)
        )
          ? String(previous.academic_group_id)
          : managedIds.length
            ? String(managedIds[0])
            : '',
      }));
    } catch (err) {
      setError(err.message || 'دریافت اطلاعات با مشکل مواجه شد.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadData();
  }, []);

  const openProposalDetails = async (proposal) => {
    setSelectedProposal(proposal);
    setProposalFiles([]);
    setProposalFilesError('');
    setProposalFilesLoading(true);

    try {
      const result = await getIndustryProposalFiles(proposal.id);
      setProposalFiles(Array.isArray(result.files) ? result.files : []);
    } catch (requestError) {
      setProposalFilesError(requestError.message || 'دریافت فهرست مدارک با مشکل روبه‌رو شد.');
    } finally {
      setProposalFilesLoading(false);
    }
  };

  const handleDownloadProposalFile = async (file) => {
    setDownloadingFileId(file.id);
    setProposalFilesError('');
    try {
      await downloadIndustryProposalFile(
        selectedProposal.id,
        file.id,
        file.download_name || `proposal-${selectedProposal.id}-document-${file.id}`,
      );
    } catch (requestError) {
      setProposalFilesError(requestError.message || 'دانلود مدرک انجام نشد.');
    } finally {
      setDownloadingFileId(null);
    }
  };

  const handleDownloadProposalArchive = async () => {
    if (!selectedProposal) return;
    setDownloadingArchive(true);
    setProposalFilesError('');
    try {
      await downloadIndustryProposalArchive(
        selectedProposal.id,
        `proposal-${selectedProposal.id}-documents.zip`,
      );
    } catch (requestError) {
      setProposalFilesError(requestError.message || 'دریافت فایل فشرده انجام نشد.');
    } finally {
      setDownloadingArchive(false);
    }
  };

  const handleResetWorkspace = async (event) => {
    event.preventDefault();
    if (resetConfirmation !== 'RESET INDUSTRY LIAISON') return;
    const confirmed = window.confirm(
      'هشدار نهایی: فقط اتصال گروه‌های تحت مدیریت این حساب پاک می‌شود. حساب‌ها، گروه‌ها، پروپوزال‌ها، فایل‌ها و سوابق تأیید مشترک حذف نمی‌شوند. آیا ادامه می‌دهید؟',
    );
    if (!confirmed) return;

    setResettingWorkspace(true);
    setError('');
    setSuccess('');
    try {
      const result = await resetIndustryLiaisonWorkspace();
      setResetConfirmation('');
      setSelectedProposal(null);
      setProposalFiles([]);
      setManagedGroups([]);
      setSelectedGroupIds([]);
      setStaff([]);
      setProposals([]);
      setForm((previous) => ({ ...previous, academic_group_id: '' }));
      await loadData();
      setSuccess(result.message || 'اطلاعات اختصاصی پنل بازنشانی شد.');
    } catch (requestError) {
      setError(requestError.message || 'بازنشانی پنل انجام نشد.');
    } finally {
      setResettingWorkspace(false);
    }
  };

  // =====================================================
  // افزودن گروه آموزشی جدید
  // =====================================================

  const handleCreateGroup = async (event) => {
    event.preventDefault();

    const groupName = newGroupName.trim();

    if (!groupName) {
      setError('لطفاً نام گروه آموزشی را وارد کنید.');
      return;
    }

    setSaving(true);
    setError('');
    setSuccess('');

    try {
      const response = await createAcademicGroup(groupName);
      const newGroup = response.group;

      if (!newGroup || !newGroup.id) {
        throw new Error('گروه ثبت شد اما اطلاعات آن از سرور دریافت نشد.');
      }

      const newId = Number(newGroup.id);

      setAllGroups((previous) => {
        const alreadyExists = previous.some(
          (group) => Number(group.id) === newId
        );

        if (alreadyExists) {
          return previous;
        }

        return [...previous, newGroup].sort((a, b) =>
          a.name.localeCompare(b.name, 'fa')
        );
      });

      setSelectedGroupIds((previous) =>
        previous.includes(newId)
          ? previous
          : [...previous, newId]
      );

      setNewGroupName('');

      setSuccess(
        'گروه آموزشی اضافه شد. برای اختصاص آن به حساب خود، دکمه ذخیره گروه‌های انتخاب‌شده را بزنید.'
      );
    } catch (err) {
      const validationErrors = err.errors
        ? Object.values(err.errors).flat().join(' ')
        : '';

      setError(
        validationErrors ||
        err.message ||
        'افزودن گروه آموزشی انجام نشد.'
      );
    } finally {
      setSaving(false);
    }
  };

  // =====================================================
  // انتخاب گروه‌های آموزشی
  // =====================================================

  const handleGroupSelection = (groupId) => {
    const id = Number(groupId);

    setSelectedGroupIds((previous) =>
      previous.includes(id)
        ? previous.filter((item) => item !== id)
        : [...previous, id]
    );
  };

  const loadStaffOnly = async () => {
    try {
      const response = await getAcademicStaff();
      setStaff(response.staff || []);
    } catch (err) {
      setError(err.message || 'دریافت کادر آموزشی انجام نشد.');
    }
  };

  const handleSaveGroups = async () => {
    if (selectedGroupIds.length === 0) {
      setError('حداقل یک گروه آموزشی باید انتخاب شود.');
      return;
    }

    setSaving(true);
    setError('');
    setSuccess('');

    try {
      const response = await updateManagedAcademicGroups(
        selectedGroupIds
      );

      const managed = response.groups || [];

      setManagedGroups(managed);
      setSelectedGroupIds(managed.map((group) => Number(group.id)));

      setForm((previous) => ({
        ...previous,
        academic_group_id: managed.some(
          (group) => Number(group.id) === Number(previous.academic_group_id)
        )
          ? previous.academic_group_id
          : managed.length
            ? String(managed[0].id)
            : '',
      }));

      setSuccess('گروه‌های آموزشی با موفقیت ذخیره شدند.');

      await loadStaffOnly();
    } catch (err) {
      setError(err.message || 'ذخیره گروه‌های آموزشی انجام نشد.');
    } finally {
      setSaving(false);
    }
  };

  // =====================================================
  // انتخاب و حذف نقش‌های حساب
  // =====================================================

  const handleRoleSelection = (role, checked) => {
    setForm((previous) => {
      const currentRoles = previous.roles || [];

      const nextRoles = checked
        ? [...new Set([...currentRoles, role])]
        : currentRoles.filter((item) => item !== role);

      return {
        ...previous,
        roles: nextRoles,
      };
    });
  };

  // =====================================================
  // ایجاد حساب استاد یا مدیر گروه
  // =====================================================

  const handleCreateStaff = async (event) => {
    event.preventDefault();

    if (managedGroups.length === 0) {
      setError('ابتدا باید گروه آموزشی تحت مدیریت خود را انتخاب کنید.');
      setActivePage('groups');
      return;
    }

    if (!form.academic_group_id) {
      setError('انتخاب گروه آموزشی الزامی است.');
      return;
    }

    if (!form.roles || form.roles.length === 0) {
      setError('حداقل یک نقش برای حساب کاربری انتخاب کنید.');
      return;
    }

    setSaving(true);
    setError('');
    setSuccess('');

    try {
      await createAcademicStaff({
        name: form.name,
        email: form.email,
        password: form.password,
        roles: form.roles,
        role: form.roles[0],
        academic_group_id: Number(form.academic_group_id),
      });

      setSuccess('حساب کاربری با موفقیت ایجاد شد.');

      setForm({
        name: '',
        email: '',
        password: '',
        roles: ['supervisor'],
        academic_group_id: managedGroups.length
          ? String(managedGroups[0].id)
          : '',
      });

      setShowForm(false);
      await loadData();
    } catch (err) {
      const validationErrors = err.errors
        ? Object.values(err.errors).flat().join(' ')
        : '';

      setError(
        validationErrors ||
        err.message ||
        'ایجاد حساب انجام نشد.'
      );
    } finally {
      setSaving(false);
    }
  };

  // =====================================================
  // فعال یا غیرفعال کردن حساب
  // =====================================================

  const handleStatusChange = async (member) => {
    const nextStatus = !member.is_active;

    const confirmed = window.confirm(
      nextStatus
        ? `حساب ${member.name} فعال شود؟`
        : `حساب ${member.name} غیرفعال شود؟`
    );

    if (!confirmed) return;

    setError('');
    setSuccess('');

    try {
      await updateAcademicStaffStatus(member.id, nextStatus);

      setSuccess('وضعیت حساب با موفقیت تغییر کرد.');
      await loadData();
    } catch (err) {
      setError(err.message || 'تغییر وضعیت حساب انجام نشد.');
    }
  };

  // =====================================================
  // اطلاعات محاسباتی
  // =====================================================

  const filteredStaff = staff.filter((member) => {
    const matchesSearch =
      member.name?.toLowerCase().includes(search.toLowerCase()) ||
      member.email?.toLowerCase().includes(search.toLowerCase());

    const memberRoles = getMemberRoles(member);

    const matchesRole =
      roleFilter === 'all' || memberRoles.includes(roleFilter);

    return matchesSearch && matchesRole;
  });

  const supervisors = staff.filter((member) =>
    getMemberRoles(member).includes('supervisor')
  );

  const activeStaff = staff.filter(
    (member) => member.is_active
  );

  // =====================================================
  // داشبورد اصلی
  // =====================================================

  const renderDashboard = () => {
    const recentProposals = [...proposals]
      .sort((a, b) => new Date(b.approved_at || b.updated_at || b.created_at || 0) - new Date(a.approved_at || a.updated_at || a.created_at || 0))
      .slice(0, 5);
    const activeRate = staff.length ? Math.round((activeStaff.length / staff.length) * 100) : 0;
    const formatCount = (value) => Number(value || 0).toLocaleString('fa-IR');
    const formatApprovalDate = (proposal) => {
      const value = proposal.approved_at || proposal.updated_at || proposal.created_at;
      return value ? new Date(value).toLocaleDateString('fa-IR') : 'ثبت نشده';
    };

    return (
      <>
        <section className="il-reference-hero" aria-label="پنل ارتباط با صنعت">
          <img src={industryHero} alt="ارتباط با صنعت؛ پل ارتباطی دانشگاه و صنعت برای آینده‌ای روشن" />
        </section>

        <section className="il-stats-grid il-reference-stats-grid" aria-label="آمار ارتباط با صنعت">
          <StatCard icon={Building2} label="گروه‌های آموزشی تحت مدیریت" value={managedGroups.length} detail="گروه‌های انتخاب‌شده" />
          <StatCard icon={Users} label="اعضای فعال کادر آموزشی" value={activeStaff.length} detail={`از ${formatCount(staff.length)} حساب ثبت‌شده`} />
          <StatCard icon={FileCheck2} label="پروپوزال‌های آماده پیگیری" value={proposals.length} detail="تأییدشده در مراحل آموزشی" />
          <StatCard icon={GraduationCap} label="استادان راهنما" value={supervisors.length} detail="از کادر آموزشی ثبت‌شده" />
        </section>

        <section className="il-panel il-reference-proposals-panel">
          <div className="il-panel-heading il-reference-panel-heading">
            <div><h2>پروپوزال‌های آمادهٔ پیگیری</h2><p>آخرین پروپوزال‌های تأییدشده برای پیگیری اداری</p></div>
            <button className="il-reference-see-all" type="button" onClick={() => setActivePage('proposals')}>مشاهده همه <ArrowLeft size={16} /></button>
          </div>
          {recentProposals.length ? (
            <div className="il-table-wrap il-reference-table-wrap">
              <table className="il-table il-reference-table">
                <thead><tr><th>ردیف</th><th>نام دانشجو</th><th>موضوع پروپوزال</th><th>استاد راهنما</th><th>تاریخ تأیید</th><th>وضعیت</th><th>عملیات</th></tr></thead>
                <tbody>
                  {recentProposals.map((proposal, index) => (
                    <tr key={proposal.id}>
                      <td>{formatCount(index + 1)}</td>
                      <td>{proposal.student?.name || 'نامشخص'}</td>
                      <td className="il-reference-title-cell">{proposal.title || 'بدون عنوان'}</td>
                      <td>{proposal.supervisor?.name || 'نامشخص'}</td>
                      <td>{formatApprovalDate(proposal)}</td>
                      <td><span className="il-reference-status-pill">آماده پیگیری</span></td>
                      <td><button className="il-reference-row-action" type="button" onClick={() => { setSelectedProposal(proposal); setActivePage('proposals'); }}>مشاهده جزئیات</button></td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          ) : <EmptyState text="هنوز پروپوزال تأییدشده‌ای برای پیگیری ثبت نشده است." />}
        </section>

        <section className="il-reference-bottom-grid">
          <article className="il-panel il-reference-staff-status">
            <div className="il-panel-heading il-reference-panel-heading">
              <div><h2>وضعیت کادر آموزشی</h2><p>حساب‌های فعال از مجموع اعضا</p></div><Activity size={22} />
            </div>
            <div className="il-reference-status-content">
              <div className="il-reference-status-legend">
                <div><i className="il-reference-dot-active" /><span>حساب‌های فعال</span><strong>{formatCount(activeStaff.length)}</strong></div>
                <div><i className="il-reference-dot-inactive" /><span>حساب‌های غیرفعال</span><strong>{formatCount(staff.length - activeStaff.length)}</strong></div>
                <div><i className="il-reference-dot-groups" /><span>گروه‌های تحت مدیریت</span><strong>{formatCount(managedGroups.length)}</strong></div>
              </div>
              <div className="il-reference-donut" style={{ '--il-active-rate': `${activeRate}%` }}>
                <div><strong>{staff.length ? `${formatCount(activeRate)}٪` : '—'}</strong><span>درصد اعضای فعال</span></div>
              </div>
            </div>
          </article>

          <article className="il-panel il-reference-activity-panel">
            <div className="il-panel-heading il-reference-panel-heading">
              <div><h2>فعالیت‌های اخیر</h2><p>آخرین تغییرات پروپوزال‌های تأییدشده</p></div>
              <button className="il-reference-text-link" type="button" onClick={() => setActivePage('proposals')}>مشاهده همه <ArrowLeft size={15} /></button>
            </div>
            <div className="il-reference-activity-content">
              <div className="il-reference-activity-list">
                {recentProposals.slice(0, 2).map((proposal) => (
                  <div className="il-reference-activity-item" key={proposal.id}>
                    <span />
                    <div><strong>{proposal.title || 'پروپوزال بدون عنوان'}</strong><time>{formatApprovalDate(proposal)}</time></div>
                  </div>
                ))}
                {!recentProposals.length && <p className="il-reference-empty">فعالیتی برای نمایش وجود ندارد.</p>}
              </div>
              <img src={industryActivityArt} alt="" aria-hidden="true" />
            </div>
          </article>
        </section>

        <footer className="il-reference-footer">
          <span>سامانه مدیریت پروژه‌های دانشجویی</span><span>دانشگاه ملی مهارت · ارتباط با صنعت</span>
        </footer>
      </>
    );
  };

  // =====================================================
  // مدیریت گروه‌های آموزشی
  // =====================================================

  const renderGroups = () => (
    <section className="il-panel">
      <div className="il-panel-heading">
        <div>
          <h2>مدیریت گروه‌های آموزشی</h2>
          <p>
            گروه‌هایی را که مسئولیت مدیریت آن‌ها را دارید انتخاب کنید.
            امکان انتخاب هم‌زمان چند گروه وجود دارد.
          </p>
        </div>
        <Building2 size={23} />
      </div>

      <div className="il-group-management-info">
        <Building2 size={22} />
        <div>
          <strong>انتخاب گروه‌های تحت مدیریت</strong>
          <p>
            استادان راهنما و مدیران گروه فقط برای گروه‌های انتخاب‌شده
            توسط شما قابل ثبت خواهند بود.
          </p>
        </div>
      </div>

      <form className="il-staff-form" onSubmit={handleCreateGroup}>
        <h3>افزودن گروه آموزشی جدید</h3>

        <div className="il-form-grid">
          <label className="il-full-field">
            نام گروه آموزشی
            <input
              type="text"
              value={newGroupName}
              onChange={(event) => setNewGroupName(event.target.value)}
              placeholder="نام گروه آموزشی را وارد کنید"
              maxLength={150}
              required
            />
          </label>
        </div>

        <button
          type="submit"
          className="il-primary-button"
          disabled={saving || !newGroupName.trim()}
        >
          <Plus size={18} />
          {saving ? 'در حال ثبت...' : 'افزودن گروه جدید'}
        </button>
      </form>

      <div className="il-group-selection-heading">
        <h3>فهرست گروه‌های آموزشی</h3>
        <p>گروه‌های موردنظر را برای مدیریت انتخاب کنید.</p>
      </div>

      {allGroups.length === 0 ? (
        <EmptyState text="در حال حاضر گروه آموزشی فعالی در سامانه ثبت نشده است." />
      ) : (
        <>
          <div className="il-group-selection">
            {allGroups.map((group) => {
              const checked = selectedGroupIds.includes(Number(group.id));

              return (
                <label
                  className={`il-group-option ${checked ? 'selected' : ''}`}
                  key={group.id}
                >
                  <input
                    type="checkbox"
                    checked={checked}
                    onChange={() => handleGroupSelection(group.id)}
                  />

                  <span className="il-group-option-icon">
                    <Building2 size={21} />
                  </span>

                  <span className="il-group-option-name">
                    {group.name}
                  </span>

                  {checked && (
                    <CheckCircle2
                      className="il-group-option-check"
                      size={20}
                    />
                  )}
                </label>
              );
            })}
          </div>

          <div className="il-group-selection-footer">
            <span>
              {selectedGroupIds.length} گروه انتخاب شده است.
            </span>

            <button
              className="il-primary-button"
              onClick={handleSaveGroups}
              disabled={saving || selectedGroupIds.length === 0}
            >
              {saving ? 'در حال ذخیره...' : 'ذخیره گروه‌های انتخاب‌شده'}
            </button>
          </div>
        </>
      )}

      <div className="il-group-current">
        <h3>گروه‌های فعلی تحت مدیریت</h3>

        {managedGroups.length === 0 ? (
          <p>هنوز گروهی به حساب شما اختصاص داده نشده است.</p>
        ) : (
          <div className="il-group-list">
            {managedGroups.map((group) => (
              <div className="il-group-name" key={group.id}>
                {group.name}
              </div>
            ))}
          </div>
        )}
      </div>
    </section>
  );

  // =====================================================
  // مدیریت کادر آموزشی
  // =====================================================

  const renderStaff = () => (
    <section className="il-panel">
      <div className="il-panel-heading il-staff-heading">
        <div>
          <h2>مدیریت کادر آموزشی</h2>
          <p>ایجاد و مدیریت حساب استادان راهنما و مدیران گروه</p>
        </div>

        <button
          className="il-primary-button"
          onClick={() => setShowForm(!showForm)}
          disabled={managedGroups.length === 0}
          title={
            managedGroups.length === 0
              ? 'ابتدا گروه آموزشی انتخاب کنید'
              : ''
          }
        >
          {showForm ? <X size={18} /> : <Plus size={18} />}
          {showForm ? 'بستن فرم' : 'افزودن عضو جدید'}
        </button>
      </div>

      {managedGroups.length === 0 && (
        <div className="il-alert il-alert-error">
          <AlertCircle size={18} />
          ابتدا از بخش مدیریت گروه‌های آموزشی، حداقل یک گروه انتخاب کنید.
          <button onClick={() => setActivePage('groups')}>
            انتخاب گروه
          </button>
        </div>
      )}

      {showForm && managedGroups.length > 0 && (
        <form className="il-staff-form" onSubmit={handleCreateStaff}>
          <h3>ایجاد حساب کادر آموزشی</h3>

          <div className="il-form-grid">
            <label>
              نام و نام خانوادگی
              <input
                required
                value={form.name}
                onChange={(e) =>
                  setForm({ ...form, name: e.target.value })
                }
                placeholder="نام کامل"
              />
            </label>

            <label>
              ایمیل
              <input
                required
                type="email"
                value={form.email}
                onChange={(e) =>
                  setForm({ ...form, email: e.target.value })
                }
                placeholder="example@email.com"
              />
            </label>

            <label>
              رمز عبور
              <input
                required
                minLength={8}
                type="password"
                value={form.password}
                onChange={(e) =>
                  setForm({ ...form, password: e.target.value })
                }
                placeholder="حداقل ۸ کاراکتر"
              />
            </label>

            <div className="il-role-selection">
              <strong className="il-role-selection-title">
                نقش‌های حساب کاربری
              </strong>

              <p>
                می‌توانید برای یک شخص هر دو نقش را هم‌زمان فعال کنید.
              </p>

              <label className="il-role-option">
                <input
                  type="checkbox"
                  checked={form.roles.includes('supervisor')}
                  onChange={(e) =>
                    handleRoleSelection('supervisor', e.target.checked)
                  }
                />
                <GraduationCap size={19} />
                <span>استاد راهنما</span>
              </label>

              <label className="il-role-option">
                <input
                  type="checkbox"
                  checked={form.roles.includes('department_head')}
                  onChange={(e) =>
                    handleRoleSelection('department_head', e.target.checked)
                  }
                />
                <Building2 size={19} />
                <span>مدیر گروه</span>
              </label>

              {form.roles.length === 0 && (
                <span className="il-role-error">
                  حداقل یک نقش باید انتخاب شود.
                </span>
              )}
            </div>

            <label className="il-full-field">
              گروه آموزشی
              <select
                required
                value={form.academic_group_id}
                onChange={(e) =>
                  setForm({
                    ...form,
                    academic_group_id: e.target.value,
                  })
                }
              >
                <option value="">انتخاب گروه آموزشی</option>

                {managedGroups.map((group) => (
                  <option key={group.id} value={group.id}>
                    {group.name}
                  </option>
                ))}
              </select>
            </label>
          </div>

          <button
            type="submit"
            className="il-primary-button"
            disabled={saving || form.roles.length === 0}
          >
            {saving ? 'در حال ثبت...' : 'ثبت حساب کاربری'}
          </button>
        </form>
      )}

      <div className="il-toolbar">
        <div className="il-search">
          <Search size={18} />
          <input
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="جست‌وجوی نام یا ایمیل..."
          />
        </div>

        <select
          value={roleFilter}
          onChange={(e) => setRoleFilter(e.target.value)}
          className="il-filter"
        >
          <option value="all">همه نقش‌ها</option>
          <option value="supervisor">استادان راهنما</option>
          <option value="department_head">مدیران گروه</option>
        </select>
      </div>

      <div className="il-table-wrap">
        <table className="il-table">
          <thead>
            <tr>
              <th>نام و نام خانوادگی</th>
              <th>ایمیل</th>
              <th>نقش‌ها</th>
              <th>گروه آموزشی</th>
              <th>وضعیت</th>
              <th>عملیات</th>
            </tr>
          </thead>

          <tbody>
            {filteredStaff.map((member) => (
              <tr key={member.id}>
                <td>{member.name}</td>
                <td>{member.email}</td>

                <td>
                  <div className="il-member-roles">
                    {getMemberRoles(member).map((role) => (
                      <span className="il-role-badge" key={role}>
                        {roleLabels[role] || role}
                      </span>
                    ))}
                  </div>
                </td>

                <td>{academicGroupName(member.academic_group)}</td>

                <td>
                  <span
                    className={`il-status-badge ${
                      member.is_active ? '' : 'il-inactive'
                    }`}
                  >
                    {member.is_active ? 'فعال' : 'غیرفعال'}
                  </span>
                </td>

                <td>
                  <button
                    className={`il-action-button ${
                      member.is_active ? 'danger' : 'activate'
                    }`}
                    onClick={() => handleStatusChange(member)}
                  >
                    <Power size={16} />
                    {member.is_active ? 'غیرفعال‌سازی' : 'فعال‌سازی'}
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>

        {filteredStaff.length === 0 && (
          <EmptyState text="عضوی با این مشخصات پیدا نشد." />
        )}
      </div>
    </section>
  );

  // =====================================================
  // پروپوزال‌های تأییدشده
  // =====================================================

  const renderProposals = () => (
    <section className="il-panel">
      <div className="il-panel-heading">
        <div>
          <h2>پروپوزال‌های تأییدشده</h2>
          <p>پروپوزال‌هایی که تأیید مراحل آموزشی را دریافت کرده‌اند</p>
        </div>
        <FileCheck2 size={22} />
      </div>

      {proposals.length === 0 ? (
        <EmptyState text="در حال حاضر پروپوزال تأییدشده‌ای وجود ندارد." />
      ) : (
        <>
          <div className="il-proposal-grid">
            {proposals.map((proposal) => (
              <article className="il-proposal-card" key={proposal.id}>
                <div className="il-proposal-card-top">
                  <span className="il-status-badge">تأییدشده</span>
                  <FileCheck2 size={22} />
                </div>

                <h3>{proposal.title || 'بدون عنوان'}</h3>

                <div className="il-proposal-meta">
                  <span>
                    <UserRound size={16} />
                    {proposal.student?.name || 'نامشخص'}
                  </span>

                  <span>
                    <GraduationCap size={16} />
                    {proposal.supervisor?.name || 'نامشخص'}
                  </span>

                  <span>
                    <Mail size={16} />
                    {proposal.student?.email || 'ایمیل ثبت نشده'}
                  </span>
                </div>

                {proposal.approved_at && (
                  <div className="il-approved-date">
                    <Clock3 size={15} />
                    تاریخ تأیید:{' '}
                    {formatProposalDate(proposal.approved_at)}
                  </div>
                )}

                <button
                  type="button"
                  className="il-proposal-details-button"
                  onClick={() => openProposalDetails(proposal)}
                  aria-expanded={selectedProposal?.id === proposal.id}
                >
                  <FileCheck2 size={16} />
                  مشاهدهٔ جزئیات کامل
                </button>
              </article>
            ))}
          </div>

          {selectedProposal && (
            <section className="il-proposal-details" aria-labelledby="il-proposal-details-title">
              <header className="il-proposal-details-heading">
                <div>
                  <span className="il-status-badge">تأییدشده</span>
                  <h3 id="il-proposal-details-title">جزئیات کامل پروپوزال</h3>
                  <p>{selectedProposal.title || 'بدون عنوان'}</p>
                </div>
                <button
                  type="button"
                  className="il-proposal-details-close"
                  onClick={() => setSelectedProposal(null)}
                  aria-label="بستن جزئیات پروپوزال"
                >
                  <X size={20} />
                </button>
              </header>

              <div className="il-proposal-details-grid">
                {[
                  { label: 'نام دانشجو', value: selectedProposal.student?.name },
                  { label: 'ایمیل دانشجو', value: selectedProposal.student?.email },
                  { label: 'شماره دانشجویی', value: selectedProposal.student?.studentProfile?.student_id },
                  { label: 'گروه آموزشی', value: academicGroupName(selectedProposal.student?.studentProfile?.academic_group) || academicGroupName(selectedProposal.student?.academic_group) },
                  { label: 'استاد راهنما', value: selectedProposal.supervisor?.name },
                  { label: 'ایمیل استاد راهنما', value: selectedProposal.supervisor?.email },
                  { label: 'تاریخ ثبت', value: formatProposalDate(selectedProposal.submitted_at) },
                  { label: 'تاریخ تأیید نهایی', value: formatProposalDate(selectedProposal.approved_at) },
                  { label: 'چکیده / توضیح کوتاه', value: selectedProposal.short_description, full: true },
                  { label: 'اهداف پروژه', value: selectedProposal.objectives, full: true },
                  { label: 'شرح کامل پروژه', value: selectedProposal.project_description, full: true },
                  { label: 'روش اجرای پروژه', value: selectedProposal.methodology, full: true },
                  { label: 'تاریخ شروع', value: formatProposalDate(selectedProposal.start_date) },
                  { label: 'تاریخ پایان پیش‌بینی‌شده', value: formatProposalDate(selectedProposal.expected_end_date) },
                  { label: 'جامعه بهره‌مند', value: selectedProposal.beneficiary_community, full: true },
                  { label: 'امکانات و تجهیزات موردنیاز', value: selectedProposal.required_facilities, full: true },
                  { label: 'توضیحات تکمیلی', value: selectedProposal.additional_explanations, full: true },
                  { label: 'کلیدواژه‌ها', value: Array.isArray(selectedProposal.keywords) ? selectedProposal.keywords.map((item) => item.keyword).join('، ') : '', full: true },
                ].map((item) => (
                  <div className={`il-proposal-detail-item ${item.full ? 'full' : ''}`} key={item.label}>
                    <small>{item.label}</small>
                    <p>{item.value || 'ثبت نشده'}</p>
                  </div>
                ))}
              </div>

              <section className="il-proposal-approval-history">
                <h4>سوابق تأیید و بررسی</h4>
                {Array.isArray(selectedProposal.approvals) && selectedProposal.approvals.length ? (
                  <div className="il-proposal-approval-list">
                    {selectedProposal.approvals.map((approval) => (
                      <article className="il-proposal-approval-item" key={approval.id}>
                        <div>
                          <strong>
                            {approvalStageLabels[approval.stage] || 'مرحله بررسی'}
                            {' · '}
                            {approvalDecisionLabels[approval.decision] || approval.decision || 'وضعیت نامشخص'}
                          </strong>
                          <small>{approval.reviewer?.name || 'بررسی‌کننده نامشخص'} · {formatProposalDate(approval.reviewed_at)}</small>
                        </div>
                        {approval.comments && <p>{approval.comments}</p>}
                      </article>
                    ))}
                  </div>
                ) : (
                  <p className="il-proposal-no-approvals">جزئیات سابقه بررسی در دسترس نیست.</p>
                )}
              </section>

              <section className="il-proposal-documents" aria-labelledby="il-proposal-documents-title">
                <div className="il-proposal-documents-heading">
                  <div>
                    <h4 id="il-proposal-documents-title">مدارک واقعی ثبت‌شده</h4>
                    <p>فقط فایل‌هایی نمایش داده می‌شوند که برای این پروپوزال در سامانه ثبت و در فضای ذخیره‌سازی موجود باشند.</p>
                  </div>
                  {proposalFiles.length > 0 && (
                    <button
                      type="button"
                      className="il-proposal-download-button"
                      onClick={handleDownloadProposalArchive}
                      disabled={downloadingArchive || proposalFilesLoading}
                    >
                      <Archive size={16} />
                      {downloadingArchive ? 'در حال آماده‌سازی ZIP...' : 'دانلود همه مدارک (ZIP)'}
                    </button>
                  )}
                </div>
                {proposalFilesLoading ? (
                  <p className="il-proposal-documents-message">در حال دریافت فهرست مدارک...</p>
                ) : proposalFilesError ? (
                  <p className="il-proposal-documents-message error" role="alert">{proposalFilesError}</p>
                ) : proposalFiles.length > 0 ? (
                  <div className="il-proposal-document-list">
                    {proposalFiles.map((file) => (
                      <article className="il-proposal-document" key={file.id}>
                        <div>
                          <FileText size={17} />
                          <span>
                            <strong>{file.original_name || `مدرک ${file.id}`}</strong>
                            <small>{file.file_type_label}{file.file_size ? ` · ${(file.file_size / 1024).toFixed(0)} کیلوبایت` : ''}</small>
                          </span>
                        </div>
                        <button
                          type="button"
                          className="il-proposal-download-button secondary"
                          onClick={() => handleDownloadProposalFile(file)}
                          disabled={downloadingFileId === file.id}
                        >
                          <Download size={15} />
                          {downloadingFileId === file.id ? 'در حال دانلود...' : 'دانلود'}
                        </button>
                      </article>
                    ))}
                  </div>
                ) : (
                  <p className="il-proposal-documents-message">برای این پروپوزال فایلی در سامانه ثبت نشده است؛ هیچ تأییدیه یا امضای جایگزینی تولید نمی‌شود.</p>
                )}
                <p className="il-proposal-documents-note">در ساختار فعلی، نوع فایل به مرحله/امضاکنندهٔ تأییدیه متصل نیست و امکان تشخیص جداگانهٔ تأییدیه استاد، مدیر گروه یا امضای هرکدام وجود ندارد.</p>
              </section>
            </section>
          )}
        </>
      )}
    </section>
  );

  // =====================================================
  // پیگیری اداری
  // =====================================================

  const renderTracking = () => (
    <section className="il-panel">
      <div className="il-panel-heading">
        <div>
          <h2>پیگیری اداری پروپوزال‌ها</h2>
          <p>فهرست پروپوزال‌های تأییدشده جهت پیگیری اداری</p>
        </div>
        <ClipboardList size={22} />
      </div>

      <div className="il-tracking-notice">
        <AlertCircle size={20} />
        <p>
          این بخش برای پیگیری اداری است. تأیید یا رد علمی پروپوزال
          در اختیار استاد راهنما و مدیر گروه قرار دارد.
        </p>
      </div>

      {proposals.length === 0 ? (
        <EmptyState text="پروپوزالی برای پیگیری وجود ندارد." />
      ) : (
        <div className="il-table-wrap">
          <table className="il-table">
            <thead>
              <tr>
                <th>عنوان پروپوزال</th>
                <th>دانشجو</th>
                <th>استاد راهنما</th>
                <th>تاریخ تأیید</th>
                <th>وضعیت</th>
                <th>عملیات</th>
              </tr>
            </thead>

            <tbody>
              {proposals.map((proposal) => (
                <tr key={proposal.id}>
                  <td>{proposal.title || 'بدون عنوان'}</td>
                  <td>{proposal.student?.name || 'نامشخص'}</td>
                  <td>{proposal.supervisor?.name || 'نامشخص'}</td>
                  <td>
                    {proposal.approved_at
                      ? new Date(proposal.approved_at).toLocaleDateString('fa-IR')
                      : 'ثبت نشده'}
                  </td>
                  <td>
                    <span className="il-status-badge">
                      آماده پیگیری
                    </span>
                  </td>
                  <td>
                    <button
                      type="button"
                      className="il-proposal-details-button il-proposal-row-details"
                      onClick={() => {
                        setActivePage('proposals');
                        openProposalDetails(proposal);
                      }}
                    >
                      جزئیات کامل
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </section>
  );

  const renderResetWorkspace = () => (
    <section className="il-panel il-reset-panel">
      <div className="il-panel-heading">
        <div>
          <h2>ریست اطلاعات و فایل‌ها</h2>
          <p>پاک‌سازی محدود به اطلاعات اختصاصی این پنل</p>
        </div>
        <Trash2 size={22} />
      </div>

      <div className="il-reset-warning" role="note">
        <AlertCircle size={22} />
        <div>
          <strong>هشدار: این عملیات فقط گروه‌های آموزشی متصل به حساب مسئول ارتباط با صنعت را از پنل جدا می‌کند.</strong>
          <p>حساب‌های کاربری و نقش‌ها، اطلاعات دانشجویان، گروه‌های آموزشی، پروپوزال‌ها، فایل‌های پروپوزال، تأییدیه‌ها و سوابق بررسی مشترک پاک یا تغییر داده نمی‌شوند. در نسخهٔ فعلی سامانه فایل مستقلی که فقط متعلق به پنل ارتباط با صنعت باشد ثبت نمی‌شود؛ بنابراین هیچ فایل مشترکی حذف نخواهد شد. پس از ریست، گروه‌ها را می‌توان دوباره به پنل اختصاص داد.</p>
        </div>
      </div>

      <form className="il-reset-form" onSubmit={handleResetWorkspace}>
        <label htmlFor="il-reset-confirmation">برای تأیید نهایی، عبارت زیر را عیناً وارد کنید: <bdi>RESET INDUSTRY LIAISON</bdi></label>
        <input
          id="il-reset-confirmation"
          value={resetConfirmation}
          onChange={(event) => setResetConfirmation(event.target.value)}
          autoComplete="off"
          spellCheck="false"
          placeholder="RESET INDUSTRY LIAISON"
          dir="ltr"
        />
        <button
          type="submit"
          className="il-reset-action"
          disabled={resettingWorkspace || resetConfirmation !== 'RESET INDUSTRY LIAISON'}
        >
          <Trash2 size={17} />
          {resettingWorkspace ? 'در حال بازنشانی...' : 'ریست اطلاعات و فایل‌ها'}
        </button>
      </form>
    </section>
  );

  // =====================================================
  // ساختار اصلی داشبورد
  // =====================================================

  return (
    <div
      className={`industry-dashboard ${theme === 'dark' ? 'il-dark' : ''}`}
      dir="rtl"
    >
      <aside className={`il-sidebar ${menuOpen ? 'il-sidebar-open' : ''}`}>
        <div className="il-brand">
          <img src={industryCrest} alt="نشان دانشگاه ملی مهارت" />
          <strong>دانشگاه ملی مهارت</strong>
          <button
            className="il-mobile-close"
            onClick={() => setMenuOpen(false)}
            aria-label="بستن منو"
          >
            <X size={21} />
          </button>
        </div>

        <nav className="il-navigation">
          {navigation.map((item) => {
            const Icon = item.icon;

            return (
              <button
                key={item.id}
                className={`il-nav-item ${
                  activePage === item.id ? 'active' : ''
                }`}
                onClick={() => {
                  setActivePage(item.id);
                  setMenuOpen(false);
                }}
              >
                <Icon size={20} />
                <span>{item.label}</span>
              </button>
            );
          })}
        </nav>

        <div className="il-sidebar-bottom">
          <div className="il-sidebar-group">
            <Building2 size={18} />
            <span>
              {managedGroups.length
                ? `${managedGroups.length} گروه آموزشی`
                : 'گروهی انتخاب نشده'}
            </span>
          </div>

          <button className="il-logout-button" onClick={onLogout}>
            <LogOut size={19} />
            خروج از حساب کاربری
          </button>
        </div>
      </aside>

      {menuOpen && (
        <button
          className="il-mobile-overlay"
          onClick={() => setMenuOpen(false)}
          aria-label="بستن منو"
        />
      )}

      <main className="il-main">
        <header className="il-topbar">
          <div className="il-topbar-title">
            <button
              className="il-menu-button"
              onClick={() => setMenuOpen(true)}
              aria-label="باز کردن منو"
            >
              <Menu size={22} />
            </button>
            <div>
              <h2>سامانه مدیریت پروژه‌های دانشجویی</h2>
              <span><Leaf size={15} /> دانشگاه ملی مهارت</span>
            </div>
          </div>

          <div className="il-topbar-actions">
            {onThemeChange && (
              <button
                className="il-refresh-button"
                onClick={() => onThemeChange(theme === 'dark' ? 'light' : 'dark')}
                title={theme === 'dark' ? 'فعال‌سازی پوسته روشن' : 'فعال‌سازی پوسته تیره'}
                aria-label="تغییر پوسته"
              >
                {theme === 'dark' ? <Sun size={19} /> : <Moon size={19} />}
              </button>
            )}
            <button
              className="il-refresh-button"
              onClick={loadData}
              title="به‌روزرسانی اطلاعات"
              aria-label="به‌روزرسانی اطلاعات"
            >
              <RefreshCw size={19} className={loading ? 'il-spin' : ''} />
            </button>
            <div className="il-topbar-profile">
              <div className="il-topbar-profile-copy">
                <strong>{user?.name || 'مسئول ارتباط با صنعت'}</strong>
                <span>مسئول ارتباط با صنعت</span>
              </div>
              <div className="il-topbar-avatar">
                {user?.avatar_url ? <img src={user.avatar_url} alt="" /> : <span>{(user?.name || 'م').trim().charAt(0)}</span>}
              </div>
            </div>
          </div>
        </header>

        <div className="il-content page-transition" key={activePage}>
          {error && (
            <div className="il-alert il-alert-error">
              <AlertCircle size={18} />
              {error}
              <button onClick={() => setError('')}>
                <X size={16} />
              </button>
            </div>
          )}

          {success && (
            <div className="il-alert il-alert-success">
              <SuccessMark />
              {success}
              <button onClick={() => setSuccess('')}>
                <X size={16} />
              </button>
            </div>
          )}

          {loading ? (
            <SkeletonCards count={4} />
          ) : (
            <>
              {activePage === 'dashboard' && renderDashboard()}
              {activePage === 'groups' && renderGroups()}
              {activePage === 'staff' && renderStaff()}
              {activePage === 'proposals' && renderProposals()}
              {activePage === 'tracking' && renderTracking()}
              {activePage === 'reset' && renderResetWorkspace()}
            </>
          )}
        </div>
      </main>
    </div>
  );
}

function StatCard({ icon: Icon, label, value, detail }) {
  return (
    <div className="il-stat-card">
      <div className="il-stat-icon">
        <Icon size={24} />
      </div>

      <div className="il-stat-label">{label}</div>
      <strong className="il-stat-value">{Number(value || 0).toLocaleString('fa-IR')}</strong>
      <span className="il-stat-detail">{detail}</span>
    </div>
  );
}

function EmptyState({ text }) {
  return (
    <div className="il-empty-state">
      <FileCheck2 size={35} />
      <p>{text}</p>
    </div>
  );
}

export default IndustryLiaisonDashboard;
