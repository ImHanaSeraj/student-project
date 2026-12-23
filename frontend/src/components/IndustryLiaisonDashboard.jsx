import React, { useEffect, useMemo, useRef, useState } from 'react';
import industryHero from '../assets/industry-dashboard-reference-hero.jpg';
import industryActivityArt from '../assets/industry-dashboard-reference-activity-art.jpg';
import industryCrest from '../assets/logo.png';
import SkeletonCards from './SkeletonCards.jsx';
import SuccessMark from './SuccessMark.jsx';
import InternalNotifications from './InternalNotifications.jsx';
import PersianDatePicker from './PersianDatePicker.jsx';
import { academicGroupName } from '../lib/academicGroupName.js';
import { filterProposalRecords, filterStaffRecords, getAdministrativeStatus, sortList } from '../lib/dataListControls.js';
import { hasActiveFilters } from '../lib/emptyListMessage.js';
import { formatPersianDateTime, localDateTimeToIso } from '../lib/persianDate.js';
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
  KeyRound,
  Mail,
  Building2,
  Clock3,
  CheckCircle2,
  Menu,
  X,
  LogOut,
  AlertCircle,
  Download,
  Archive,
  FileText,
  Printer,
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
  createIndustryTrackingEvent,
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

const approvalStageLabels = {
  supervisor: 'بررسی استاد راهنما',
  department_head: 'بررسی مدیر گروه',
};

const approvalDecisionLabels = {
  pending: 'در انتظار بررسی',
  approved: 'تأیید شده',
  revision_requested: 'نیازمند اصلاح',
  rejected: 'رد نهایی',
};

const proposalStatusPrintLabels = {
  draft: 'پیش‌نویس',
  submitted: 'ثبت‌شده و در انتظار بررسی',
  supervisor_review: 'در حال بررسی استاد راهنما',
  revision_requested: 'نیازمند اصلاح',
  supervisor_approved: 'تأیید استاد راهنما',
  department_review: 'در انتظار بررسی مدیر گروه',
  approved: 'تأیید نهایی',
  rejected: 'رد نهایی',
};

const formatProposalDate = (value) => {
  if (!value) return 'ثبت نشده';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? 'ثبت نشده' : date.toLocaleDateString('fa-IR');
};

const formatProposalDateTime = formatPersianDateTime;

const administrativeStatusLabels = {
  referred: 'ارجاع‌شده',
  in_progress: 'در حال پیگیری',
  awaiting_response: 'در انتظار پاسخ',
  completed: 'انجام‌شده',
  closed: 'مختومه',
};

const administrativeResultLabels = {
  successful: 'موفق',
  partially_successful: 'تا حدی موفق',
  unsuccessful: 'ناموفق',
  cancelled: 'لغوشده',
};

const trackingActionLabels = {
  letter: 'نامه‌نگاری',
  phone: 'تماس تلفنی',
  email: 'رایانامه',
  meeting: 'جلسه',
  visit: 'بازدید',
  other: 'سایر',
};

const proposalTimeline = (proposal) => {
  const timeline = [];
  if (proposal.submitted_at || proposal.created_at) {
    timeline.push({
      key: `submitted-${proposal.id}`,
      title: 'ثبت پروپوزال',
      actor: proposal.student?.name,
      description: proposal.submitted_at ? 'پروپوزال برای بررسی ثبت شد.' : '',
      occurred_at: proposal.submitted_at || proposal.created_at,
    });
  }
  (proposal.approvals || []).forEach((approval) => timeline.push({
    key: `approval-${approval.id}`,
    title: `${approvalStageLabels[approval.stage] || 'بررسی علمی'} · ${approvalDecisionLabels[approval.decision] || approval.decision}`,
    actor: approval.reviewer?.name,
    description: approval.comments,
    occurred_at: approval.reviewed_at,
  }));
  (proposal.industry_events || []).forEach((event) => {
    const status = event.event_type === 'status'
      ? administrativeStatusLabels[event.administrative_status]
      : event.event_type === 'final_result'
        ? administrativeResultLabels[event.result_status]
        : null;
    timeline.push({
      key: `industry-${event.id}`,
      title: [event.title || 'رویداد اداری', status].filter(Boolean).join(' · '),
      actor: event.actor_name,
      description: [event.action_type ? trackingActionLabels[event.action_type] : null, event.related_party, event.description, event.outcome].filter(Boolean).join(' · '),
      occurred_at: event.occurred_at,
      created_at: event.created_at,
    });
  });
  return timeline
    .filter((item) => item.occurred_at)
    .sort((a, b) => new Date(a.occurred_at) - new Date(b.occurred_at));
};

const escapePrintableHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({
  '&': '&amp;',
  '<': '&lt;',
  '>': '&gt;',
  '"': '&quot;',
  "'": '&#39;',
}[character]));

const printableProposalHtml = (proposal) => {
  const title = escapePrintableHtml(proposal.title || 'بدون عنوان');
  const fields = [
    ['شناسه پروپوزال', proposal.id],
    ['وضعیت فعلی', proposalStatusPrintLabels[proposal.status] || proposal.status || 'نامشخص'],
    ['نام دانشجو', proposal.student?.name],
    ['ایمیل دانشجو', proposal.student?.email],
    ['شماره دانشجویی', proposal.student?.studentProfile?.student_id],
    ['گروه آموزشی', academicGroupName(proposal.student?.studentProfile?.academic_group) || academicGroupName(proposal.student?.academic_group)],
    ['استاد راهنما', proposal.supervisor?.name],
    ['ایمیل استاد راهنما', proposal.supervisor?.email],
    ['تاریخ ثبت', formatProposalDate(proposal.submitted_at)],
    ['تاریخ تأیید نهایی', formatProposalDate(proposal.approved_at)],
    ['چکیده', proposal.short_description],
    ['اهداف پروژه', proposal.objectives],
    ['شرح کامل پروژه', proposal.project_description],
    ['روش اجرای پروژه', proposal.methodology],
    ['تاریخ شروع پیشنهادی', formatProposalDate(proposal.start_date)],
    ['تاریخ پایان پیش‌بینی‌شده', formatProposalDate(proposal.expected_end_date)],
    ['جامعه بهره‌مند', proposal.beneficiary_community],
    ['امکانات موردنیاز', proposal.required_facilities],
    ['توضیحات تکمیلی', proposal.additional_explanations],
    ['کلیدواژه‌ها', Array.isArray(proposal.keywords) ? proposal.keywords.map((item) => item.keyword).join('، ') : ''],
  ];
  const rows = fields.map(([label, value]) => `<tr><th>${escapePrintableHtml(label)}</th><td>${escapePrintableHtml(value || 'ثبت نشده')}</td></tr>`).join('');
  const approvals = Array.isArray(proposal.approvals) ? proposal.approvals : [];
  const approvalRows = approvals.length
    ? approvals.map((approval) => `<tr><td>${escapePrintableHtml(approvalStageLabels[approval.stage] || approval.stage || 'مرحله بررسی')}</td><td>${escapePrintableHtml(approvalDecisionLabels[approval.decision] || approval.decision || 'نامشخص')}</td><td>${escapePrintableHtml(approval.reviewer?.name || 'ثبت نشده')}</td><td>${escapePrintableHtml(formatProposalDate(approval.reviewed_at))}</td><td>${escapePrintableHtml(approval.comments || 'بدون توضیح')}</td></tr>`).join('')
    : '<tr><td colspan="5">سابقه تأیید یا رد ثبت‌شده‌ای وجود ندارد.</td></tr>';

  return `<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>فرم پروپوزال ${title}</title><style>
    @page{size:A4;margin:16mm}*{box-sizing:border-box}body{margin:0;color:#16251d;font-family:Tahoma,Arial,sans-serif;font-size:12px;line-height:1.9}header{padding-bottom:14px;margin-bottom:18px;border-bottom:2px solid #15845e}h1{margin:0 0 4px;font-size:22px}header p{margin:0;color:#52675b}h2{margin:20px 0 8px;padding:7px 10px;border-right:4px solid #15845e;background:#eef7f1;font-size:15px}table{width:100%;border-collapse:collapse;table-layout:fixed}th,td{padding:8px 9px;border:1px solid #d9e4dc;vertical-align:top;text-align:right;overflow-wrap:anywhere;white-space:pre-wrap}th{width:26%;background:#f6faf7;font-weight:700}footer{margin-top:18px;padding-top:9px;border-top:1px solid #d9e4dc;color:#607268;font-size:10px}@media print{h2{break-after:avoid}tr{break-inside:avoid}body{print-color-adjust:exact;-webkit-print-color-adjust:exact}}
    </style></head><body><header><h1>فرم پروپوزال پروژه دانشجویی</h1><p>${title} · شناسه ${escapePrintableHtml(proposal.id)}</p></header><h2>مشخصات پروپوزال و افراد</h2><table><tbody>${rows}</tbody></table><h2>سوابق ثبت‌شده بررسی و تأیید</h2><table><thead><tr><th>مرحله</th><th>نتیجه</th><th>بررسی‌کننده</th><th>تاریخ</th><th>توضیحات ثبت‌شده</th></tr></thead><tbody>${approvalRows}</tbody></table><footer>این فرم فقط اطلاعات و سوابق واقعی ثبت‌شده در سامانه را بازتاب می‌دهد؛ امضا یا تأییدیهٔ جدیدی تولید نمی‌کند.</footer></body></html>`;
};

const downloadPrintableProposal = (proposal) => {
  const file = new Blob([printableProposalHtml(proposal)], { type: 'text/html;charset=utf-8' });
  const url = URL.createObjectURL(file);
  const link = document.createElement('a');
  link.href = url;
  link.download = `proposal-${proposal.id}-printable-form.html`;
  document.body.appendChild(link);
  link.click();
  link.remove();
  window.setTimeout(() => URL.revokeObjectURL(url), 1500);
};

const printProposal = (proposal, onPopupBlocked) => {
  const printWindow = window.open('', '_blank');
  if (!printWindow) {
    onPopupBlocked();
    return;
  }
  printWindow.document.open();
  printWindow.document.write(printableProposalHtml(proposal));
  printWindow.document.close();
  window.setTimeout(() => {
    printWindow.focus();
    printWindow.print();
  }, 300);
};

// دریافت نقش‌های یک عضو با پشتیبانی از ساختار قدیمی و جدید
const getMemberRoles = (member) => {
  if (Array.isArray(member?.roles) && member.roles.length > 0) {
    return member.roles;
  }

  return member?.role ? [member.role] : [];
};

function IndustryLiaisonDashboard({ user, theme, onThemeChange, onLogout, onChangePassword }) {
  const [activePage, setActivePage] = useState('dashboard');
  const [menuOpen, setMenuOpen] = useState(false);

  const [staff, setStaff] = useState([]);
  const [proposals, setProposals] = useState([]);
  const [selectedProposal, setSelectedProposal] = useState(null);
  const [proposalFiles, setProposalFiles] = useState([]);
  const [proposalFilesLoading, setProposalFilesLoading] = useState(false);
  const [proposalFilesError, setProposalFilesError] = useState('');
  const [expandedTrackingId, setExpandedTrackingId] = useState(null);
  const [trackingEventType, setTrackingEventType] = useState('follow_up');
  const [trackingTime, setTrackingTime] = useState('09:00');
  const [trackingForm, setTrackingForm] = useState({
    action_type: 'meeting',
    title: '',
    description: '',
    event_date: '',
    related_party: '',
    outcome: '',
    administrative_status: 'in_progress',
    result_status: 'successful',
  });
  const [downloadingFileId, setDownloadingFileId] = useState(null);
  const [downloadingArchive, setDownloadingArchive] = useState(false);
  const [allGroups, setAllGroups] = useState([]);
  const [managedGroups, setManagedGroups] = useState([]);
  const [selectedGroupIds, setSelectedGroupIds] = useState([]);

  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [trackingSaving, setTrackingSaving] = useState(false);
  const [busyStatusMemberIds, setBusyStatusMemberIds] = useState(() => new Set());
  const busyStatusMemberIdsRef = useRef(new Set());
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');

  const [search, setSearch] = useState('');
  const [roleFilter, setRoleFilter] = useState('all');
  const [staffStatusFilter, setStaffStatusFilter] = useState('all');
  const [staffSort, setStaffSort] = useState({ by: 'name', direction: 'asc' });
  const [trackingSearch, setTrackingSearch] = useState('');
  const [trackingStatusFilter, setTrackingStatusFilter] = useState('all');
  const [trackingSort, setTrackingSort] = useState({ by: 'approved_at', direction: 'desc' });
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

  const handleRecordTrackingEvent = async (event, proposal) => {
    event.preventDefault();
    const occurredAt = localDateTimeToIso(trackingForm.event_date, trackingTime);
    if (!occurredAt) {
      setError('تاریخ شمسی و زمان رویداد را انتخاب کنید.');
      return;
    }
    setTrackingSaving(true);
    setError('');
    setSuccess('');
    const formValues = Object.fromEntries(
      Object.entries(trackingForm).filter(([key]) => key !== 'event_date'),
    );
    const payload = {
      ...formValues,
      occurred_at: occurredAt,
      event_type: trackingEventType,
      action_type: trackingEventType === 'follow_up' ? trackingForm.action_type : undefined,
      title: trackingEventType === 'follow_up' ? trackingForm.title : undefined,
      description: trackingEventType === 'follow_up' || trackingEventType === 'status' ? trackingForm.description : undefined,
      related_party: trackingForm.related_party || undefined,
      outcome: trackingEventType === 'follow_up' || trackingEventType === 'final_result' ? trackingForm.outcome : undefined,
      administrative_status: trackingEventType === 'status' ? trackingForm.administrative_status : undefined,
      result_status: trackingEventType === 'final_result' ? trackingForm.result_status : undefined,
    };

    try {
      const response = await createIndustryTrackingEvent(proposal.id, payload);
      const updateProposal = (item) => Number(item.id) === Number(proposal.id)
        ? { ...item, industry_events: [...(item.industry_events || []), response.event] }
        : item;
      setProposals((previous) => previous.map(updateProposal));
      setSelectedProposal((previous) => previous ? updateProposal(previous) : previous);
      setTrackingForm((previous) => ({
        ...previous,
        title: '',
        description: '',
        event_date: '',
        related_party: '',
        outcome: '',
      }));
      setSuccess('رویداد جدید به تاریخچه دائمی پیگیری افزوده شد.');
    } catch (requestError) {
      const validationErrors = requestError.errors ? Object.values(requestError.errors).flat().join(' ') : '';
      setError(validationErrors || requestError.message || 'ثبت رویداد اداری انجام نشد.');
    } finally {
      setTrackingSaving(false);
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
    const memberKey = String(member.id);
    if (busyStatusMemberIdsRef.current.has(memberKey)) return;

    const nextStatus = !member.is_active;
    const confirmed = window.confirm(
      nextStatus
        ? `حساب ${member.name} فعال شود؟`
        : `حساب ${member.name} غیرفعال شود؟`
    );

    if (!confirmed) return;

    busyStatusMemberIdsRef.current.add(memberKey);
    setBusyStatusMemberIds((current) => new Set(current).add(memberKey));
    setError('');
    setSuccess('');

    try {
      await updateAcademicStaffStatus(member.id, nextStatus);

      setSuccess('وضعیت حساب با موفقیت تغییر کرد.');
      await loadData();
    } catch (err) {
      setError(err.message || 'تغییر وضعیت حساب انجام نشد.');
    } finally {
      busyStatusMemberIdsRef.current.delete(memberKey);
      setBusyStatusMemberIds((current) => {
        const next = new Set(current);
        next.delete(memberKey);
        return next;
      });
    }
  };

  // =====================================================
  // اطلاعات محاسباتی
  // =====================================================

  const filteredStaff = useMemo(() => {
    const filtered = filterStaffRecords(staff, {
      query: search,
      role: roleFilter,
      status: staffStatusFilter,
      getRoles: getMemberRoles,
    });
    return sortList(filtered, {
      direction: staffSort.direction,
      getValue: (member) => staffSort.by === 'email' ? member.email : staffSort.by === 'group' ? academicGroupName(member.academic_group) : staffSort.by === 'status' ? Boolean(member.is_active) : member.name,
    });
  }, [staff, search, roleFilter, staffStatusFilter, staffSort]);

  const trackingProposals = useMemo(() => {
    const filtered = filterProposalRecords(proposals, {
      query: trackingSearch,
      status: trackingStatusFilter === 'all' ? '' : trackingStatusFilter,
      getStatus: getAdministrativeStatus,
    });
    return sortList(filtered, {
      direction: trackingSort.direction,
      getValue: (proposal) => {
        if (trackingSort.by === 'title') return proposal.title;
        if (trackingSort.by === 'student') return proposal.student?.name;
        if (trackingSort.by === 'status') return getAdministrativeStatus(proposal);
        return proposal.approved_at;
      },
    });
  }, [proposals, trackingSearch, trackingStatusFilter, trackingSort]);

  const staffEmptyMessage = staff.length === 0
    ? 'هنوز عضوی از کادر آموزشی در سامانه ثبت نشده است.'
    : hasActiveFilters({ query: search, role: roleFilter !== 'all' ? roleFilter : '', status: staffStatusFilter !== 'all' ? staffStatusFilter : '' })
      ? 'عضوی با این جست‌وجو یا فیلتر پیدا نشد.'
      : 'در این صفحه عضوی برای نمایش وجود ندارد.';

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
    const recentProposals = sortList(proposals, { direction: 'desc', getValue: (proposal) => proposal.approved_at }).slice(0, 5);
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
                <caption className="sr-only">پنج پروپوزال اخیر بر اساس تاریخ تأیید</caption>
                <thead><tr><th scope="col">ردیف</th><th scope="col">نام دانشجو</th><th scope="col">موضوع پروپوزال</th><th scope="col">استاد راهنما</th><th scope="col">تاریخ تأیید</th><th scope="col">وضعیت</th><th scope="col">عملیات</th></tr></thead>
                <tbody>
                  {recentProposals.map((proposal, index) => (
                    <tr key={proposal.id}>
                      <td>{formatCount(index + 1)}</td>
                      <td>{proposal.student?.name || 'نامشخص'}</td>
                      <td className="il-reference-title-cell">{proposal.title || 'بدون عنوان'}</td>
                      <td>{proposal.supervisor?.name || 'نامشخص'}</td>
                      <td>{formatApprovalDate(proposal)}</td>
                      <td><span className="il-reference-status-pill">آماده پیگیری</span></td>
                      <td><button className="il-reference-row-action" type="button" aria-label={`مشاهده جزئیات ${proposal.title || 'بدون عنوان'} برای ${proposal.student?.name || 'دانشجوی نامشخص'}`} onClick={() => { setSelectedProposal(proposal); setActivePage('proposals'); }}>مشاهده جزئیات</button></td>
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
        <h3>گروه‌های آموزشی تخصیص‌یافته</h3>
        <p>تخصیص گروه‌های جدید فقط از پنل مدیر سامانه انجام می‌شود؛ در این بخش می‌توانید دسترسی‌های موجود را محدود کنید.</p>
      </div>

      {allGroups.length === 0 ? (
        <EmptyState text="در حال حاضر گروه آموزشی فعالی در سامانه ثبت نشده است." />
      ) : (
        <>
          <div className="il-group-selection">
            {allGroups.map((group) => {
              const groupId = Number(group.id);
              const checked = selectedGroupIds.includes(groupId);
              const assigned = managedGroups.some((managedGroup) => Number(managedGroup.id) === groupId);

              return (
                <label
                  className={`il-group-option ${checked ? 'selected' : ''}`}
                  key={group.id}
                >
                  <input
                    type="checkbox"
                    checked={checked}
                    disabled={!assigned}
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
            type="search"
            aria-label="جست‌وجوی اعضای کادر آموزشی بر اساس نام یا ایمیل"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="جست‌وجوی نام یا ایمیل..."
          />
        </div>

        <select
          aria-label="فیلتر نقش اعضای کادر آموزشی"
          value={roleFilter}
          onChange={(e) => setRoleFilter(e.target.value)}
          className="il-filter"
        >
          <option value="all">همه نقش‌ها</option>
          <option value="supervisor">استادان راهنما</option>
          <option value="department_head">مدیران گروه</option>
        </select>
        <select className="il-filter" aria-label="فیلتر وضعیت حساب کادر آموزشی" value={staffStatusFilter} onChange={(event) => setStaffStatusFilter(event.target.value)}><option value="all">همه وضعیت‌ها</option><option value="active">فعال</option><option value="inactive">غیرفعال</option></select>
        <select className="il-filter" aria-label="مرتب‌سازی اعضای کادر آموزشی بر اساس" value={staffSort.by} onChange={(event) => setStaffSort((current) => ({ ...current, by: event.target.value }))}><option value="name">نام</option><option value="email">ایمیل</option><option value="group">گروه آموزشی</option><option value="status">وضعیت</option></select>
        <button type="button" className="il-filter" aria-label={`تغییر جهت مرتب‌سازی کادر آموزشی: ${staffSort.direction === 'asc' ? 'صعودی' : 'نزولی'}`} onClick={() => setStaffSort((current) => ({ ...current, direction: current.direction === 'asc' ? 'desc' : 'asc' }))}>{staffSort.direction === 'asc' ? 'صعودی' : 'نزولی'}</button>
      </div>
      <p className="il-filter-announcement" role="status" aria-live="polite">{filteredStaff.length ? `${filteredStaff.length} عضو مطابق فیلتر` : staffEmptyMessage}</p>

      <div className="il-table-wrap">
        <table className="il-table">
          <caption className="sr-only">اعضای کادر آموزشی و مشخصات حساب</caption>
          <thead>
            <tr>
              <th scope="col" aria-sort={staffSort.by === 'name' ? (staffSort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>نام و نام خانوادگی</th>
              <th scope="col" aria-sort={staffSort.by === 'email' ? (staffSort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>ایمیل</th>
              <th scope="col">نقش‌ها</th>
              <th scope="col" aria-sort={staffSort.by === 'group' ? (staffSort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>گروه آموزشی</th>
              <th scope="col" aria-sort={staffSort.by === 'status' ? (staffSort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>وضعیت</th>
              <th scope="col">عملیات</th>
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
                    aria-label={`${member.is_active ? 'غیرفعال‌سازی' : 'فعال‌سازی'} حساب ${member.name}`}
                    onClick={() => handleStatusChange(member)}
                    disabled={busyStatusMemberIds.has(String(member.id))}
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
          <EmptyState text={staffEmptyMessage} />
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

              <div className="il-proposal-print-actions">
                <button type="button" className="il-proposal-details-button" onClick={() => downloadPrintableProposal(selectedProposal)}>
                  <Download size={16} />
                  دانلود فرم قابل چاپ
                </button>
                <button type="button" className="il-proposal-details-button" onClick={() => printProposal(selectedProposal, () => setError('پنجرهٔ چاپ باز نشد؛ اجازهٔ بازشدن پنجره‌های جدید را برای سامانه فعال کنید.'))}>
                  <Printer size={16} />
                  چاپ / ذخیره PDF
                </button>
              </div>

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
          <p>فقط پرونده‌های تأییدشده و ارجاع‌شده به گروه‌های تحت مدیریت شما</p>
        </div>
        <ClipboardList size={22} />
      </div>

      <div className="il-tracking-notice">
        <AlertCircle size={20} />
        <p>
          این گردش‌کار اداری از تصمیم علمی جداست. تأییدها، ردها و توضیحات استاد راهنما و مدیر گروه فقط‌خواندنی هستند؛
          هر پیگیری، تغییر وضعیت یا نتیجهٔ جدید به‌صورت رویداد مستقل و دائمی ثبت می‌شود.
        </p>
      </div>

      {proposals.length > 0 && <div className="il-toolbar il-tracking-controls">
        <label className="il-search"><Search size={18} /><input type="search" aria-label="جست‌وجوی پیگیری بر اساس عنوان، دانشجو یا کد رهگیری" value={trackingSearch} onChange={(event) => setTrackingSearch(event.target.value)} placeholder="عنوان، نام دانشجو یا کد رهگیری" /></label>
        <select className="il-filter" aria-label="فیلتر وضعیت اداری پیگیری" value={trackingStatusFilter} onChange={(event) => setTrackingStatusFilter(event.target.value)}><option value="all">همه وضعیت‌های اداری</option><option value="referred">ارجاع‌شده</option><option value="in_progress">در حال پیگیری</option><option value="awaiting_response">در انتظار پاسخ</option><option value="completed">انجام‌شده</option><option value="closed">مختومه</option></select>
        <select className="il-filter" aria-label="مرتب‌سازی جدول پیگیری بر اساس" value={trackingSort.by} onChange={(event) => setTrackingSort((current) => ({ ...current, by: event.target.value }))}><option value="approved_at">تاریخ تأیید</option><option value="title">عنوان</option><option value="student">دانشجو</option><option value="status">وضعیت اداری</option></select>
        <button type="button" className="il-filter" aria-label={`تغییر جهت مرتب‌سازی پیگیری: ${trackingSort.direction === 'asc' ? 'صعودی' : 'نزولی'}`} onClick={() => setTrackingSort((current) => ({ ...current, direction: current.direction === 'asc' ? 'desc' : 'asc' }))}>{trackingSort.direction === 'asc' ? 'صعودی' : 'نزولی'}</button>
      </div>}
      <p className="il-filter-announcement" role="status" aria-live="polite">{trackingProposals.length ? `${trackingProposals.length} پروندهٔ پیگیری` : proposals.length ? 'با جست‌وجو یا فیلتر فعلی پرونده‌ای پیدا نشد.' : 'پروندهٔ تأییدشده و ارجاع‌شده‌ای برای پیگیری ثبت نشده است.'}</p>
      {proposals.length === 0 ? (
        <EmptyState text="پروندهٔ تأییدشده و ارجاع‌شده‌ای برای پیگیری در گروه‌های شما وجود ندارد." />
      ) : trackingProposals.length === 0 ? (
        <EmptyState text="با جست‌وجو یا فیلتر فعلی پرونده‌ای پیدا نشد." />
      ) : (
        <>
          <div className="il-table-wrap">
            <table className="il-table">
              <caption className="sr-only">فهرست پیگیری‌های اداری پروپوزال‌های تأییدشده</caption>
              <thead>
                <tr>
                  <th scope="col" aria-sort={trackingSort.by === 'title' ? (trackingSort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>عنوان پروپوزال</th>
                  <th scope="col" aria-sort={trackingSort.by === 'student' ? (trackingSort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>دانشجو</th>
                  <th scope="col">استاد راهنما</th>
                  <th scope="col" aria-sort={trackingSort.by === 'approved_at' ? (trackingSort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>تاریخ تأیید</th>
                  <th scope="col" aria-sort={trackingSort.by === 'status' ? (trackingSort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>وضعیت اداری</th>
                  <th scope="col">نتیجه نهایی</th>
                  <th scope="col">عملیات</th>
                </tr>
              </thead>
              <tbody>
                {trackingProposals.map((proposal) => {
                  const events = proposal.industry_events || [];
                  const currentStatus = [...events].reverse().find((item) => item.administrative_status)?.administrative_status || 'referred';
                  const finalResult = [...events].reverse().find((item) => item.event_type === 'final_result');
                  return (
                    <tr key={proposal.id}>
                      <td>{proposal.title || 'بدون عنوان'}</td>
                      <td>{proposal.student?.name || 'نامشخص'}</td>
                      <td>{proposal.supervisor?.name || 'نامشخص'}</td>
                      <td>{formatProposalDate(proposal.approved_at)}</td>
                      <td><span className="il-status-badge">{administrativeStatusLabels[currentStatus] || currentStatus}</span></td>
                      <td>{finalResult ? administrativeResultLabels[finalResult.result_status] || finalResult.result_status : 'ثبت نشده'}</td>
                      <td>
                        <button
                          type="button"
                          className="il-proposal-details-button il-proposal-row-details"
                          aria-label={`${Number(expandedTrackingId) === Number(proposal.id) ? 'بستن' : 'بازکردن'} پیگیری پرونده ${proposal.title || 'بدون عنوان'} برای ${proposal.student?.name || 'دانشجوی نامشخص'}`}
                          aria-expanded={Number(expandedTrackingId) === Number(proposal.id)}
                          onClick={() => {
                            if (Number(expandedTrackingId) === Number(proposal.id)) {
                              setExpandedTrackingId(null);
                              return;
                            }
                            setTrackingForm({ action_type: 'meeting', title: '', description: '', event_date: '', related_party: '', outcome: '', administrative_status: 'in_progress', result_status: 'successful' });
                            setTrackingTime('09:00');
                            setTrackingEventType('follow_up');
                            setExpandedTrackingId(proposal.id);
                          }}
                        >
                          {Number(expandedTrackingId) === Number(proposal.id) ? 'بستن پرونده' : 'پیگیری / تاریخچه'}
                        </button>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>

          {trackingProposals.filter((proposal) => Number(proposal.id) === Number(expandedTrackingId)).map((proposal) => {
            const events = proposal.industry_events || [];
            const currentStatus = [...events].reverse().find((item) => item.administrative_status)?.administrative_status || 'referred';
            const finalResult = [...events].reverse().find((item) => item.event_type === 'final_result');
            const departmentHeadApproval = (proposal.approvals || []).find((approval) => approval.stage === 'department_head' && approval.decision === 'approved');
            return (
              <section className="il-tracking-case" key={`tracking-${proposal.id}`} aria-label={`پرونده اداری ${proposal.title}`}>
                <header className="il-tracking-case-heading">
                  <div>
                    <span className="il-status-badge">{administrativeStatusLabels[currentStatus] || currentStatus}</span>
                    <h3>{proposal.title || 'بدون عنوان'}</h3>
                    <p>دانشجو: {proposal.student?.name || 'نامشخص'} · استاد راهنما: {proposal.supervisor?.name || 'نامشخص'} · مدیر گروه: {departmentHeadApproval?.reviewer?.name || 'نامشخص'}</p>
                  </div>
                  <button type="button" className="il-proposal-details-button il-proposal-row-details" onClick={() => { setActivePage('proposals'); openProposalDetails(proposal); }}>
                    مشاهده جزئیات کامل و مدارک
                  </button>
                </header>

                <div className="il-tracking-current-summary">
                  <span><strong>وضعیت اداری:</strong> {administrativeStatusLabels[currentStatus] || currentStatus}</span>
                  <span><strong>تاریخ ارجاع:</strong> {formatProposalDateTime(events.find((item) => item.event_type === 'referral')?.occurred_at)}</span>
                  <span><strong>نتیجه نهایی:</strong> {finalResult ? `${administrativeResultLabels[finalResult.result_status] || finalResult.result_status} · ${formatProposalDateTime(finalResult.occurred_at)}` : 'هنوز ثبت نشده'}</span>
                </div>

                <div className="il-tracking-layout">
                  <section className="il-tracking-history" aria-labelledby={`il-timeline-${proposal.id}`}>
                    <h4 id={`il-timeline-${proposal.id}`}><Clock3 size={17} /> تاریخچه زمانی پرونده</h4>
                    <ol className="il-timeline">
                      {proposalTimeline(proposal).map((item) => (
                        <li key={item.key}>
                          <time>{formatProposalDateTime(item.occurred_at)}</time>
                          <strong>{item.title}</strong>
                          {item.actor && <small>{item.actor}</small>}
                          {item.created_at && <small>زمان ثبت در سامانه: {formatProposalDateTime(item.created_at)}</small>}
                          {item.description && <p>{item.description}</p>}
                        </li>
                      ))}
                    </ol>
                    {events.length === 0 && <p className="il-proposal-no-approvals">رویدادی در تاریخچه ثبت نشده است.</p>}
                  </section>

                  <form className="il-tracking-form" onSubmit={(event) => handleRecordTrackingEvent(event, proposal)}>
                    <h4><ClipboardList size={17} /> ثبت رویداد اداری</h4>
                    <label>
                      نوع رویداد
                      <select disabled={trackingSaving} value={trackingEventType} onChange={(event) => setTrackingEventType(event.target.value)}>
                        <option value="follow_up">ثبت پیگیری جدید</option>
                        <option value="status">تغییر وضعیت اداری</option>
                        <option value="final_result">ثبت / اصلاح نتیجه نهایی</option>
                      </select>
                    </label>
                    {trackingEventType === 'follow_up' && (
                      <>
                        <label>نوع اقدام<select disabled={trackingSaving} value={trackingForm.action_type} onChange={(event) => setTrackingForm((previous) => ({ ...previous, action_type: event.target.value }))}><option value="letter">نامه‌نگاری</option><option value="phone">تماس تلفنی</option><option value="email">رایانامه</option><option value="meeting">جلسه</option><option value="visit">بازدید</option><option value="other">سایر</option></select></label>
                        <label>عنوان پیگیری<input disabled={trackingSaving} required maxLength="200" value={trackingForm.title} onChange={(event) => setTrackingForm((previous) => ({ ...previous, title: event.target.value }))} placeholder="برای نمونه: هماهنگی جلسه با سازمان" /></label>
                        <label>شرح و توضیحات<textarea disabled={trackingSaving} required maxLength="10000" rows="3" value={trackingForm.description} onChange={(event) => setTrackingForm((previous) => ({ ...previous, description: event.target.value }))} /></label>
                        <label>شخص / سازمان مرتبط<input disabled={trackingSaving} maxLength="255" value={trackingForm.related_party} onChange={(event) => setTrackingForm((previous) => ({ ...previous, related_party: event.target.value }))} /></label>
                        <label>نتیجه پیگیری<textarea disabled={trackingSaving} maxLength="10000" rows="2" value={trackingForm.outcome} onChange={(event) => setTrackingForm((previous) => ({ ...previous, outcome: event.target.value }))} /></label>
                      </>
                    )}
                    {trackingEventType === 'status' && (
                      <>
                        <label>وضعیت جدید<select disabled={trackingSaving} value={trackingForm.administrative_status} onChange={(event) => setTrackingForm((previous) => ({ ...previous, administrative_status: event.target.value }))}><option value="in_progress">در حال پیگیری</option><option value="awaiting_response">در انتظار پاسخ</option><option value="completed">انجام‌شده</option><option value="closed">مختومه</option></select></label>
                        <label>توضیحات<textarea disabled={trackingSaving} maxLength="10000" rows="3" value={trackingForm.description} onChange={(event) => setTrackingForm((previous) => ({ ...previous, description: event.target.value }))} /></label>
                      </>
                    )}
                    {trackingEventType === 'final_result' && (
                      <>
                        <label>وضعیت نتیجه<select disabled={trackingSaving} value={trackingForm.result_status} onChange={(event) => setTrackingForm((previous) => ({ ...previous, result_status: event.target.value }))}><option value="successful">موفق</option><option value="partially_successful">تا حدی موفق</option><option value="unsuccessful">ناموفق</option><option value="cancelled">لغوشده</option></select></label>
                        <label>توضیحات و مستندات نتیجه<textarea disabled={trackingSaving} required maxLength="10000" rows="4" value={trackingForm.outcome} onChange={(event) => setTrackingForm((previous) => ({ ...previous, outcome: event.target.value }))} /></label>
                        <label>شخص / سازمان مرتبط<input disabled={trackingSaving} maxLength="255" value={trackingForm.related_party} onChange={(event) => setTrackingForm((previous) => ({ ...previous, related_party: event.target.value }))} /></label>
                      </>
                    )}
                    <div className="il-tracking-date-field">
                      <label htmlFor={`tracking-event-date-${proposal.id}`}>تاریخ رویداد (شمسی)</label>
                      <PersianDatePicker
                        id={`tracking-event-date-${proposal.id}`}
                        disabled={trackingSaving}
                        name={`tracking-event-date-${proposal.id}`}
                        value={trackingForm.event_date}
                        onChange={(value) => setTrackingForm((previous) => ({ ...previous, event_date: value }))}
                      />
                    </div>
                    <label>زمان رویداد<input type="time" disabled={trackingSaving} required value={trackingTime} onChange={(event) => setTrackingTime(event.target.value)} /></label>
                    <button type="submit" className="il-submit-button" disabled={trackingSaving}>{trackingSaving ? 'در حال ثبت...' : 'ثبت در تاریخچه دائمی'}</button>
                    <p className="il-tracking-append-note">رویداد ثبت‌شده قابل ویرایش یا حذف نیست؛ برای اصلاح، یک رویداد جدید ثبت کنید.</p>
                  </form>
                </div>
              </section>
            );
          })}
        </>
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

          <button className="il-logout-button" onClick={onChangePassword}>
            <KeyRound size={18} />
            تغییر رمز عبور
          </button>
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
            <InternalNotifications theme={theme} />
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
                <span dir="ltr">{user?.email || 'ایمیل ثبت نشده است'}</span>
              </div>
              <div className="il-topbar-avatar">
                {user?.avatar_url ? <img src={user.avatar_url} alt="" /> : <span>{(user?.name || 'م').trim().charAt(0)}</span>}
              </div>
            </div>
          </div>
        </header>

        <div className="il-content page-transition" key={activePage}>
          {error && (
            <div className="il-alert il-alert-error" role="alert">
              <AlertCircle size={18} />
              {error}
              <button onClick={() => setError('')}>
                <X size={16} />
              </button>
            </div>
          )}

          {success && (
            <div className="il-alert il-alert-success" role="status">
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
