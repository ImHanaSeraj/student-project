import React, { useEffect, useState } from 'react';
import industryHero from '../assets/industry-reference-hero.jpg';
import industryCrest from '../assets/industry-reference-crest.jpg';
import { Activity, Sun, Moon, ArrowLeft, Zap,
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
} from '../services/api';

const navigation = [
  { id: 'dashboard', label: 'داشبورد', icon: LayoutDashboard },
  { id: 'groups', label: 'مدیریت گروه‌های آموزشی', icon: Building2 },
  { id: 'staff', label: 'مدیریت کادر آموزشی', icon: Users },
  { id: 'proposals', label: 'پروپوزال‌های تأییدشده', icon: FileCheck2 },
  { id: 'tracking', label: 'پیگیری اداری', icon: ClipboardList },
];

const roleLabels = {
  supervisor: 'استاد راهنما',
  department_head: 'مدیر گروه',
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

  const departmentHeads = staff.filter((member) =>
    getMemberRoles(member).includes('department_head')
  );

  const activeStaff = staff.filter(
    (member) => member.is_active
  );

  const pageTitle =
    navigation.find((item) => item.id === activePage)?.label || 'داشبورد';

  // =====================================================
  // داشبورد اصلی
  // =====================================================

  const renderDashboard = () => {
    const recentProposals = [...proposals]
      .sort((a, b) => new Date(b.approved_at || b.updated_at || b.created_at || 0) - new Date(a.approved_at || a.updated_at || a.created_at || 0))
      .slice(0, 5);
    const shortcuts = [
      { id: 'proposals', label: 'پروپوزال‌های تأییدشده', detail: 'مشاهده و پیگیری', icon: FileCheck2 },
      { id: 'staff', label: 'کادر آموزشی', detail: 'مدیریت اعضا', icon: Users },
      { id: 'groups', label: 'گروه‌های آموزشی', detail: 'تنظیم گروه‌ها', icon: Building2 },
      { id: 'tracking', label: 'پیگیری اداری', detail: 'مشاهده وضعیت‌ها', icon: ClipboardList },
    ];

    return (
      <>
        <section className="il-reference-hero" aria-label="پنل ارتباط با صنعت">
          <img src={industryHero} alt="پنل ارتباط با صنعت؛ مدیریت اعضای علمی و پیگیری پروپوزال‌های تأییدشده" />
        </section>

        <section className="il-stats-grid">
          <StatCard icon={Users} label="کل اعضای کادر آموزشی" value={staff.length} detail="تعداد حساب‌های ثبت‌شده" />
          <StatCard icon={GraduationCap} label="استادان راهنما" value={supervisors.length} detail="حساب‌های دارای نقش استاد راهنما" />
          <StatCard icon={Building2} label="مدیران گروه" value={departmentHeads.length} detail="حساب‌های دارای نقش مدیر گروه" />
          <StatCard icon={FileCheck2} label="پروپوزال‌های تأییدشده" value={proposals.length} detail="آماده پیگیری اداری" />
        </section>

        <section className="il-dashboard-grid il-reference-dashboard-grid">
          <div className="il-panel il-dashboard-proposals">
            <div className="il-panel-heading">
              <div><h2>پروپوزال‌های ارجاع‌شده</h2><p>آخرین پروپوزال‌های تأییدشده برای پیگیری اداری</p></div>
              <FileCheck2 size={22} />
            </div>
            {recentProposals.length === 0 ? <EmptyState text="هنوز پروپوزال تأییدشده‌ای ثبت نشده است." /> : (
              <div className="il-recent-list">
                {recentProposals.map((proposal) => (
                  <div className="il-recent-item" key={proposal.id}>
                    <div className="il-recent-icon"><FileCheck2 size={19} /></div>
                    <div className="il-recent-info">
                      <strong>{proposal.title || 'بدون عنوان'}</strong>
                      <span>{proposal.student?.name || 'نامشخص'}{proposal.supervisor?.name ? ` · استاد راهنما: ${proposal.supervisor.name}` : ''}</span>
                    </div>
                    <span className="il-status-badge">تأییدشده</span>
                  </div>
                ))}
              </div>
            )}
            <button className="il-text-button" onClick={() => setActivePage('proposals')}>مشاهده همه پروپوزال‌ها <ArrowLeft size={15} /></button>
          </div>

          <div className="il-dashboard-side-stack">
            <section className="il-panel il-quick-access">
              <div className="il-panel-heading"><div><h2>دسترسی سریع</h2><p>بخش‌های پرکاربرد پنل</p></div><Zap size={21} /></div>
              <div className="il-shortcut-list">
                {shortcuts.map(({ id, label, detail, icon: Icon }) => (
                  <button className="il-shortcut" key={id} onClick={() => setActivePage(id)}>
                    <span className="il-shortcut-icon"><Icon size={19} /></span>
                    <span className="il-shortcut-copy"><strong>{label}</strong><small>{detail}</small></span>
                    <ArrowLeft size={16} />
                  </button>
                ))}
              </div>
            </section>

            <section className="il-panel il-activity-panel">
              <div className="il-panel-heading"><div><h2>فعالیت‌های اخیر</h2><p>آخرین به‌روزرسانی‌های پروپوزال‌ها</p></div><Activity size={21} /></div>
              {recentProposals.length ? <div className="il-activity-list">
                {recentProposals.slice(0, 3).map((proposal) => {
                  const dateValue = proposal.approved_at || proposal.updated_at || proposal.created_at;
                  return <div className="il-activity-item" key={proposal.id}>
                    <span className="il-activity-dot" />
                    <div><strong>{proposal.title || 'پروپوزال بدون عنوان'}</strong><span>تأیید شده{dateValue ? ` · ${new Date(dateValue).toLocaleDateString('fa-IR')}` : ''}</span></div>
                  </div>;
                })}
              </div> : <EmptyState text="فعالیتی برای نمایش وجود ندارد." />}
            </section>

            <section className="il-panel il-staff-status-panel">
              <div className="il-panel-heading"><div><h2>وضعیت کادر آموزشی</h2><p>حساب‌های فعال از مجموع اعضا</p></div><Users size={21} /></div>
              <div className="il-progress-item"><div><span>حساب‌های فعال</span><strong>{activeStaff.length} از {staff.length}</strong></div>
                <div className="il-progress-track"><div className="il-progress-fill" style={{ width: `${staff.length ? (activeStaff.length / staff.length) * 100 : 0}%` }} /></div>
              </div>
              <div className="il-role-summary"><div><GraduationCap size={19} /><span>استاد راهنما</span><strong>{supervisors.length}</strong></div><div><Building2 size={19} /><span>مدیر گروه</span><strong>{departmentHeads.length}</strong></div></div>
            </section>

            <section className="il-panel il-managed-groups">
              <div className="il-panel-heading"><div><h2>گروه‌های تحت مدیریت</h2><p>{managedGroups.length} گروه آموزشی</p></div><Building2 size={21} /></div>
              {managedGroups.length ? <div className="il-managed-group-list">{managedGroups.slice(0, 4).map((group) => <span key={group.id}>{group.name}</span>)}</div> : <EmptyState text="هنوز گروه آموزشی انتخاب نشده است." />}
              <button className="il-text-button" onClick={() => setActivePage('groups')}>مدیریت گروه‌ها <ArrowLeft size={15} /></button>
            </section>
          </div>
        </section>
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
              placeholder="مثلاً مهندسی حرفه ای نرم افزار"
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

                <td>{member.academic_group}</td>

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
                  {new Date(proposal.approved_at).toLocaleDateString('fa-IR')}
                </div>
              )}
            </article>
          ))}
        </div>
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
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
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
          <div className="il-brand-icon">
            <img src={industryCrest} alt="نشان دانشگاه" />
          </div>

          <div>
            <strong>سامانه پروژه دانشجویی</strong>
            <span>پنل ارتباط با صنعت</span>
          </div>

          <button
            className="il-mobile-close"
            onClick={() => setMenuOpen(false)}
          >
            <X size={21} />
          </button>
        </div>

        <div className="il-user-card">
          <div className="il-user-avatar">
            <UserRound size={25} />
          </div>

          <div>
            <strong>{user?.name || 'مسئول ارتباط با صنعت'}</strong>
            <span>مسئول ارتباط با صنعت</span>
          </div>
        </div>

        <div className="il-nav-title">منوی اصلی</div>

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
            خروج از حساب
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
            >
              <Menu size={22} />
            </button>

            <div>
              <h2>{pageTitle}</h2>
              <span>سامانه مدیریت پروژه‌های دانشجویی</span>
            </div>
          </div>

          <div className="il-topbar-actions">
            {onThemeChange && (
              <button
                className="il-refresh-button"
                onClick={() =>
                  onThemeChange(theme === 'dark' ? 'light' : 'dark')
                }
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
            >
              <RefreshCw size={19} />
            </button>

            <div className="il-topbar-avatar">
              <UserRound size={20} />
            </div>
          </div>
        </header>

        <div className="il-content">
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
              <CheckCircle2 size={18} />
              {success}
              <button onClick={() => setSuccess('')}>
                <X size={16} />
              </button>
            </div>
          )}

          {loading ? (
            <div className="il-loading">
              <RefreshCw size={27} className="il-spin" />
              <span>در حال دریافت اطلاعات...</span>
            </div>
          ) : (
            <>
              {activePage === 'dashboard' && renderDashboard()}
              {activePage === 'groups' && renderGroups()}
              {activePage === 'staff' && renderStaff()}
              {activePage === 'proposals' && renderProposals()}
              {activePage === 'tracking' && renderTracking()}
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
      <strong className="il-stat-value">{value}</strong>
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
