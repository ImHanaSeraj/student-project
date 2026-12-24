import React, { useCallback, useEffect, useId, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import {
  Check,
  ChevronDown,
  FileText,
  Plus,
  CalendarDays,
  Clock3,
  Eye,
  RefreshCw,
  FileSearch,
  X,
  CheckCircle2,
  AlertCircle,
  ChevronLeft,
  UserRound,
  Users,
  History,
  CircleDot,
  RotateCcw,
  Ban,
  LoaderCircle,
  Search,
  Trash2,
} from 'lucide-react';

import useModalAccessibility from '../hooks/useModalAccessibility.js';
import {
  getProposals,
  getProposal,
  deleteProposal,
  getStudentProposalFiles,
  uploadStudentProposalFile,
  downloadStudentProposalFile,
  viewStudentProposalFile,
  isApiAbortError,
} from '../services/api.js';

import '../styles/my-proposals.css';
import '../styles/student-proposal-files.css';
import SkeletonCards from './SkeletonCards.jsx';
import { filterProposalRecords, sortList } from '../lib/dataListControls.js';

const statusLabels = {
  draft: 'پیش‌نویس',
  submitted: 'ثبت‌شده و در انتظار بررسی',
  supervisor_review: 'در حال بررسی استاد راهنما',
  revision_requested: 'نیازمند اصلاح',
  supervisor_approved: 'تأیید استاد راهنما',
  department_review: 'در انتظار بررسی مدیر گروه',
  approved: 'تأیید نهایی',
  rejected: 'رد نهایی',
};

const statusFilterOptions = [
  { value: '', label: 'همه وضعیت‌ها' },
  ...Object.entries(statusLabels).map(([value, label]) => ({ value, label })),
];

const stageLabels = {
  supervisor: 'بررسی استاد راهنما',
  department_head: 'بررسی مدیر گروه',
};

const decisionLabels = {
  pending: 'در انتظار بررسی',
  approved: 'تأیید شده',
  revision_requested: 'درخواست اصلاح',
  rejected: 'رد نهایی',
};

const decisionIcons = {
  pending: Clock3,
  approved: CheckCircle2,
  revision_requested: RotateCcw,
  rejected: Ban,
};

export default function MyProposals({ onCreateNew, onEditProposal }) {
  const [proposals, setProposals] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [deleteError, setDeleteError] = useState('');
  const [deletingProposalId, setDeletingProposalId] = useState(null);
  const [fileBusy, setFileBusy] = useState(false);
  const [downloadingFileIds, setDownloadingFileIds] = useState(() => new Set());
  const downloadingFileIdsRef = useRef(new Set());
  const [fileError, setFileError] = useState('');
  const [searchQuery, setSearchQuery] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [statusMenuOpen, setStatusMenuOpen] = useState(false);
  const [activeStatusIndex, setActiveStatusIndex] = useState(0);
  const [statusMenuPosition, setStatusMenuPosition] = useState(null);
  const statusFilterControlRef = useRef(null);
  const statusFilterTriggerRef = useRef(null);
  const statusFilterMenuRef = useRef(null);
  const statusFilterId = useId();
  const statusFilterLabelId = `${statusFilterId}-label`;
  const statusFilterValueId = `${statusFilterId}-value`;
  const selectedStatusIndex = Math.max(0, statusFilterOptions.findIndex((option) => option.value === statusFilter));

  const getStatusMenuPosition = useCallback(() => {
    const trigger = statusFilterTriggerRef.current;
    if (!trigger || typeof window === 'undefined') return null;

    const rect = trigger.getBoundingClientRect();
    const viewportWidth = window.innerWidth;
    const viewportHeight = window.innerHeight;
    const edge = 12;
    const gap = 8;
    const width = Math.max(0, Math.min(Math.max(rect.width, 280), viewportWidth - edge * 2));
    const left = Math.max(edge, Math.min(rect.right - width, viewportWidth - width - edge));
    const expectedHeight = Math.min(320, statusFilterOptions.length * 46 + 14);
    const belowSpace = Math.max(0, viewportHeight - rect.bottom - edge);
    const aboveSpace = Math.max(0, rect.top - edge);
    const openAbove = belowSpace < Math.min(expectedHeight, 190) && aboveSpace > belowSpace;
    const availableSpace = Math.max(0, (openAbove ? aboveSpace : belowSpace) - gap);
    const maxHeight = Math.min(expectedHeight, availableSpace);
    const top = openAbove ? Math.max(edge, rect.top - maxHeight - gap) : rect.bottom + gap;

    return { top, left, width, maxHeight };
  }, []);

  const openStatusMenu = (index = selectedStatusIndex) => {
    setActiveStatusIndex(index);
    setStatusMenuPosition(getStatusMenuPosition());
    setStatusMenuOpen(true);
  };

  const selectStatusOption = (index) => {
    const option = statusFilterOptions[index];
    if (!option) return;
    setStatusFilter(option.value);
    setStatusMenuOpen(false);
    statusFilterTriggerRef.current?.focus();
  };

  const handleStatusFilterKeyDown = (event) => {
    const lastIndex = statusFilterOptions.length - 1;
    if (event.key === 'ArrowDown') {
      event.preventDefault();
      if (statusMenuOpen) setActiveStatusIndex((index) => (index + 1) % statusFilterOptions.length);
      else openStatusMenu(selectedStatusIndex);
    } else if (event.key === 'ArrowUp') {
      event.preventDefault();
      if (statusMenuOpen) setActiveStatusIndex((index) => (index - 1 + statusFilterOptions.length) % statusFilterOptions.length);
      else openStatusMenu(selectedStatusIndex);
    } else if (event.key === 'Home') {
      event.preventDefault();
      if (!statusMenuOpen) openStatusMenu(0);
      else setActiveStatusIndex(0);
    } else if (event.key === 'End') {
      event.preventDefault();
      if (!statusMenuOpen) openStatusMenu(lastIndex);
      else setActiveStatusIndex(lastIndex);
    } else if (event.key === 'Escape' && statusMenuOpen) {
      event.preventDefault();
      setStatusMenuOpen(false);
    } else if ((event.key === 'Enter' || event.key === ' ') && statusMenuOpen) {
      event.preventDefault();
      selectStatusOption(activeStatusIndex);
    } else if (event.key === 'Tab' && statusMenuOpen) {
      setStatusMenuOpen(false);
    }
  };

  useEffect(() => {
    if (!statusMenuOpen) return;
    document.getElementById(`${statusFilterId}-option-${activeStatusIndex}`)?.scrollIntoView?.({ block: 'nearest' });
  }, [activeStatusIndex, statusMenuOpen, statusFilterId]);

  useEffect(() => {
    if (!statusMenuOpen) return undefined;

    const closeOnOutsidePointer = (event) => {
      const insideControl = statusFilterControlRef.current?.contains(event.target);
      const insideMenu = statusFilterMenuRef.current?.contains(event.target);
      if (!insideControl && !insideMenu) setStatusMenuOpen(false);
    };
    const repositionMenu = () => {
      const nextPosition = getStatusMenuPosition();
      if (nextPosition) setStatusMenuPosition(nextPosition);
    };

    document.addEventListener('pointerdown', closeOnOutsidePointer);
    window.addEventListener('resize', repositionMenu);
    window.addEventListener('scroll', repositionMenu, true);
    return () => {
      document.removeEventListener('pointerdown', closeOnOutsidePointer);
      window.removeEventListener('resize', repositionMenu);
      window.removeEventListener('scroll', repositionMenu, true);
    };
  }, [statusMenuOpen, getStatusMenuPosition]);

  const visibleProposals = useMemo(() => {
    const filtered = filterProposalRecords(proposals, { query: searchQuery, status: statusFilter });

    return sortList(filtered, {
      direction: 'desc',
      getValue: (proposal) => proposal.submitted_at || proposal.created_at,
    });
  }, [proposals, searchQuery, statusFilter]);

  const [selectedProposal, setSelectedProposal] = useState(null);
  const detailDialogRef = useRef(null);
  const [detailLoading, setDetailLoading] = useState(false);
  const [detailError, setDetailError] = useState('');

  // دریافت فهرست پروپوزال‌های دانشجو
  const loadProposals = useCallback(async () => {
    try {
      setLoading(true);
      setError('');

      const response = await getProposals();

      setProposals(
        Array.isArray(response?.proposals)
          ? response.proposals
          : []
      );
    } catch (err) {
      setError(
        err.message || 'دریافت فهرست پروپوزال‌ها با مشکل مواجه شد.'
      );
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    loadProposals();
  }, [loadProposals]);

  const deleteDraft = async (proposal) => {
    if (
      proposal.status !== 'draft'
      || proposal.supervisor_id
      || proposal.submitted_at
    ) {
      return;
    }

    const confirmed = window.confirm(
      `آیا از حذف دائمی پیش‌نویس «${proposal.title || 'بدون عنوان'}» مطمئن هستید؟ این کار قابل بازگشت نیست.`,
    );
    if (!confirmed) return;

    setDeleteError('');
    setDeletingProposalId(proposal.id);

    try {
      await deleteProposal(proposal.id);
      setProposals((current) => current.filter((item) => item.id !== proposal.id));
      if (selectedProposal?.id === proposal.id) {
        setSelectedProposal(null);
      }
    } catch (err) {
      setDeleteError(err.message || 'حذف پیش‌نویس انجام نشد.');
    } finally {
      setDeletingProposalId(null);
    }
  };

  // تبدیل تاریخ
  const formatDate = (date) => {
    if (!date) return 'ثبت نشده';

    const parsedDate = new Date(date);

    if (Number.isNaN(parsedDate.getTime())) {
      return 'ثبت نشده';
    }

    return parsedDate.toLocaleDateString('fa-IR');
  };

  // تبدیل تاریخ و ساعت
  const formatDateTime = (date) => {
    if (!date) return 'ثبت نشده';

    const parsedDate = new Date(date);

    if (Number.isNaN(parsedDate.getTime())) {
      return 'ثبت نشده';
    }

    return parsedDate.toLocaleString('fa-IR', {
      dateStyle: 'medium',
      timeStyle: 'short',
    });
  };

  const getStatusLabel = (status) => {
    return statusLabels[status] || 'وضعیت نامشخص';
  };

  const getDecisionLabel = (decision) => {
    return decisionLabels[decision] || 'وضعیت نامشخص';
  };

  // دریافت جزئیات کامل پروپوزال
  const openProposalDetails = async (proposalId) => {
    try {
      setSelectedProposal(null);
      setDetailError('');
      setDetailLoading(true);

      const [response, fileResponse] = await Promise.all([
        getProposal(proposalId),
        getStudentProposalFiles(proposalId),
      ]);

      if (!response?.proposal) {
        throw new Error('اطلاعات پروپوزال دریافت نشد.');
      }

      setSelectedProposal({ ...response.proposal, files: fileResponse.files || [] });
    } catch (err) {
      setDetailError(
        err.message || 'دریافت جزئیات پروپوزال با مشکل مواجه شد.'
      );
    } finally {
      setDetailLoading(false);
    }
  };

  // بستن جزئیات
  const closeDetails = () => {
    setSelectedProposal(null);
    setDetailError('');
    setFileError('');
  };

  useModalAccessibility({
    open: Boolean(selectedProposal),
    containerRef: detailDialogRef,
    onEscape: closeDetails,
  });

  const downloadProposalFile = async (file) => {
    const fileId = String(file.id);
    if (downloadingFileIdsRef.current.has(fileId)) return;
    downloadingFileIdsRef.current.add(fileId);
    setDownloadingFileIds((current) => new Set(current).add(fileId));
    setFileError('');
    try {
      await downloadStudentProposalFile(selectedProposal.id, file.id, file.original_name);
    } catch (error) {
      if (!isApiAbortError(error)) setFileError(error.message || 'دریافت فایل انجام نشد.');
    } finally {
      downloadingFileIdsRef.current.delete(fileId);
      setDownloadingFileIds((current) => { const next = new Set(current); next.delete(fileId); return next; });
    }
  };

  const uploadProposalAttachment = async (event) => {
    const file = event.target.files?.[0];
    event.target.value = '';
    if (!file || !selectedProposal) return;

    setFileBusy(true);
    setFileError('');
    try {
      await uploadStudentProposalFile(selectedProposal.id, file);
      const response = await getStudentProposalFiles(selectedProposal.id);
      setSelectedProposal((current) => current ? { ...current, files: response.files || [] } : current);
    } catch (uploadError) {
      setFileError(uploadError.message || 'بارگذاری فایل انجام نشد.');
    } finally {
      setFileBusy(false);
    }
  };

  // مرتب‌سازی تاریخچه بررسی‌ها
  const getSortedApprovals = (proposal) => {
    const approvals = Array.isArray(proposal?.approvals)
      ? proposal.approvals
      : [];

    return [...approvals].sort((a, b) => {
      const dateA = a.reviewed_at
        ? new Date(a.reviewed_at).getTime()
        : 0;

      const dateB = b.reviewed_at
        ? new Date(b.reviewed_at).getTime()
        : 0;

      return dateA - dateB;
    });
  };

  // تشخیص مرحله فعلی گردش‌کار
  const getCurrentStage = (status) => {
    if (status === 'draft') {
      return 'draft';
    }

    if (
      status === 'submitted' ||
      status === 'supervisor_review'
    ) {
      return 'supervisor';
    }

    if (
      status === 'supervisor_approved' ||
      status === 'department_review'
    ) {
      return 'department_head';
    }

    if (status === 'approved') {
      return 'completed';
    }

    if (
      status === 'revision_requested' ||
      status === 'rejected'
    ) {
      return 'stopped';
    }

    return 'unknown';
  };

  // نمایش هر بررسی در تاریخچه
  const renderApprovalItem = (approval) => {
    const Icon = decisionIcons[approval.decision] || CircleDot;

    const reviewerRole =
      approval.reviewer?.role === 'supervisor'
        ? 'استاد راهنما'
        : approval.reviewer?.role === 'department_head'
          ? 'مدیر گروه'
          : 'بررسی‌کننده';

    return (
      <article
        className={`proposal-history-item ${approval.decision || 'pending'}`}
        key={approval.id}
      >
        <div className="proposal-history-marker">
          <Icon size={19} />
        </div>

        <div className="proposal-history-content">
          <div className="proposal-history-heading">
            <strong>
              {stageLabels[approval.stage] || 'مرحله بررسی'}
            </strong>

            <span className={`proposal-decision ${approval.decision || 'pending'}`}>
              {getDecisionLabel(approval.decision)}
            </span>
          </div>

          <div className="proposal-history-reviewer">
            <UserRound size={15} />

            <span>
              {approval.reviewer?.name || 'نامشخص'}
            </span>

            <small>{reviewerRole}</small>
          </div>

          <div className="proposal-history-date">
            <CalendarDays size={14} />
            <span>{formatDateTime(approval.reviewed_at)}</span>
          </div>

          {approval.comments && (
            <div className="proposal-history-comments">
              <strong>توضیحات بررسی‌کننده:</strong>
              <p>{approval.comments}</p>
            </div>
          )}
        </div>
      </article>
    );
  };

  // نمایش کامل گردش‌کار پروپوزال
  const renderWorkflowHistory = (proposal) => {
    const approvals = getSortedApprovals(proposal);
    const currentStage = getCurrentStage(proposal.status);

    const supervisorApprovals = approvals.filter(
      (item) => item.stage === 'supervisor'
    );

    const departmentApprovals = approvals.filter(
      (item) => item.stage === 'department_head'
    );
    const latestRevisionRequest = [...approvals]
      .reverse()
      .find((item) => item.decision === 'revision_requested');

    return (
      <section className="proposal-history-section">
        <div className="proposal-section-title">
          <History size={21} />
          <h3>تاریخچه بررسی و پیگیری</h3>
        </div>

        {proposal.status === 'revision_requested' && latestRevisionRequest && (
          <div className="my-proposal-revision-notice" role="status">
            <strong>درخواست اصلاح فعال — {stageLabels[latestRevisionRequest.stage] || 'مرحله بررسی'}</strong>
            <span>تاریخ: {formatDateTime(latestRevisionRequest.reviewed_at)}</span>
            <p>{latestRevisionRequest.comments || 'توضیحی برای اصلاح ثبت نشده است.'}</p>
          </div>
        )}

        <p className="proposal-field-hint">ثبت الکترونیکی دانشجو با زمان ارسال و سابقهٔ تصمیم‌های واقعی در گردش‌کار ثبت می‌شود؛ تصویر یا امضای ساختگی تولید نمی‌شود.</p>

        {/* ثبت اولیه پروپوزال */}
        <div className="proposal-submitted-event">
          <span className="proposal-submitted-icon">
            <FileText size={19} />
          </span>

          <div>
            <strong>
              {proposal.status === 'draft'
                ? 'ذخیره پیش‌نویس پروپوزال'
                : 'ثبت و ارسال پروپوزال'}
            </strong>

            <small>
              {formatDateTime(proposal.submitted_at)}
            </small>
          </div>

          <span className="proposal-decision approved">
            {proposal.status === 'draft' ? 'پیش‌نویس' : 'ثبت شده'}
          </span>
        </div>

        <div className="proposal-history-list">

          {/* مرحله استاد راهنما */}
          <div className="proposal-history-stage">
            <div className="proposal-stage-heading">
              <UserRound size={19} />
              <strong>مرحله اول: استاد راهنما</strong>
            </div>

            {supervisorApprovals.length > 0 ? (
              supervisorApprovals.map(renderApprovalItem)
            ) : (
              <div className="proposal-stage-pending">
                <Clock3 size={17} />

                <span>
                  {currentStage === 'draft'
                    ? 'پروپوزال هنوز ارسال نشده است.'
                    : currentStage === 'supervisor'
                      ? 'پروپوزال در انتظار بررسی استاد راهنما است.'
                      : 'هنوز سابقه بررسی برای این مرحله ثبت نشده است.'}
                </span>
              </div>
            )}
          </div>

          {/* مرحله مدیر گروه */}
          <div className="proposal-history-stage">
            <div className="proposal-stage-heading">
              <Users size={19} />
              <strong>مرحله دوم: مدیر گروه</strong>
            </div>

            {departmentApprovals.length > 0 ? (
              departmentApprovals.map(renderApprovalItem)
            ) : (
              <div className="proposal-stage-pending">
                <Clock3 size={17} />

                <span>
                  {currentStage === 'department_head'
                    ? 'پروپوزال در انتظار بررسی مدیر گروه است.'
                    : currentStage === 'completed'
                      ? 'تأیید مدیر گروه در سوابق ثبت نشده است.'
                      : currentStage === 'stopped'
                        ? 'این مرحله هنوز به جریان بررسی نرسیده است.'
                        : 'پس از تأیید استاد راهنما، پروپوزال به مدیر گروه ارجاع می‌شود.'}
                </span>
              </div>
            )}
          </div>

          {/* مرحله مسئول ارتباط با صنعت */}
          <div className="proposal-history-stage final">
            <div className="proposal-stage-heading">
              <CheckCircle2 size={19} />
              <strong>مرحله نهایی: مسئول ارتباط با صنعت</strong>
            </div>

            {proposal.status === 'approved' ? (
              <div className="proposal-stage-pending approved">
                <CheckCircle2 size={17} />

                <span>
                  پروپوزال توسط مدیر گروه تأیید شده و برای پیگیری اداری به مسئول ارتباط با صنعت تحویل شده است.
                </span>
              </div>
            ) : (
              <div className="proposal-stage-pending">
                <Clock3 size={17} />

                <span>
                  این مرحله پس از تأیید مدیر گروه آغاز می‌شود.
                </span>
              </div>
            )}
          </div>

        </div>
      </section>
    );
  };

  return (
    <section className="my-proposals" dir="rtl">

      {/* سربرگ صفحه */}
      <header className="my-proposals-header">
        <div>
          <span className="my-proposals-eyebrow">
            مدیریت درخواست‌ها
          </span>

          <h1>پروپوزال‌های من</h1>

          <p>
            در این بخش می‌توانید پیشنهادهای پروژه خود را مشاهده و پیگیری کنید.
          </p>
        </div>

        <button
          type="button"
          className="my-proposals-primary"
          onClick={onCreateNew}
        >
          <Plus size={19} />
          ثبت پروپوزال جدید
        </button>
      </header>

      {/* آمار پروپوزال‌ها */}
      <div className="my-proposals-summary">
        <div className="my-proposals-summary-icon">
          <FileText size={25} />
        </div>

        <div>
          <span>تعداد کل پروپوزال‌های ثبت‌شده</span>

          <strong>
            {proposals.length.toLocaleString('fa-IR')}
          </strong>
        </div>
      </div>

      {/* وضعیت بارگذاری */}
      {loading && <SkeletonCards count={3} layout="list" />}

      {/* پیام خطا */}
      {!loading && error && (
        <div className="my-proposals-state error">
          <AlertCircle size={30} />
          <p>{error}</p>

          <button
            type="button"
            onClick={loadProposals}
          >
            <RefreshCw size={16} />
            تلاش مجدد
          </button>
        </div>
      )}

      {/* فهرست خالی */}
      {!loading && !error && proposals.length === 0 && (
        <div className="my-proposals-empty">
          <div className="my-proposals-empty-icon">
            <FileSearch size={42} />
          </div>

          <h2>هنوز پروپوزالی ثبت نکرده‌اید</h2>

          <p>
            پس از ثبت پیشنهاد پروژه، اطلاعات و مراحل بررسی آن
            در این قسمت نمایش داده خواهد شد.
          </p>

          <button
            type="button"
            className="my-proposals-primary"
            onClick={onCreateNew}
          >
            <Plus size={18} />
            ثبت اولین پروپوزال
          </button>
        </div>
      )}

      {deleteError && (
        <div className="my-proposals-delete-error" role="alert">
          <AlertCircle size={18} />
          <span>{deleteError}</span>
        </div>
      )}

      {/* فهرست پروپوزال‌ها */}
      {!loading && !error && proposals.length > 0 && (
        <>
          <div className="my-proposals-filters">
            <label className="my-proposals-filter-field my-proposals-search-field">
              <span className="my-proposals-filter-label">جست‌وجو در پروپوزال‌های من</span>
              <span className="my-proposals-search-control">
                <Search className="my-proposals-search-icon" size={18} aria-hidden="true" />
                <input
                  type="search"
                  value={searchQuery}
                  onChange={(event) => setSearchQuery(event.target.value)}
                  placeholder="عنوان یا کد رهگیری"
                  aria-label="جست‌وجوی عنوان یا کد رهگیری پروپوزال‌های من"
                />
              </span>
            </label>
            <div className="my-proposals-filter-field my-proposals-status-field" ref={statusFilterControlRef}>
              <span className="my-proposals-filter-label" id={statusFilterLabelId}>فیلتر وضعیت پروپوزال‌ها</span>
              <button
                ref={statusFilterTriggerRef}
                type="button"
                className="my-proposals-status-trigger"
                role="combobox"
                aria-labelledby={`${statusFilterLabelId} ${statusFilterValueId}`}
                aria-haspopup="listbox"
                aria-expanded={statusMenuOpen}
                aria-controls={statusMenuOpen ? `${statusFilterId}-listbox` : undefined}
                aria-activedescendant={statusMenuOpen ? `${statusFilterId}-option-${activeStatusIndex}` : undefined}
                onClick={() => {
                  if (statusMenuOpen) setStatusMenuOpen(false);
                  else openStatusMenu();
                }}
                onKeyDown={handleStatusFilterKeyDown}
              >
                <span id={statusFilterValueId}>{statusFilterOptions[selectedStatusIndex].label}</span>
                <ChevronDown className="my-proposals-status-chevron" size={18} aria-hidden="true" />
              </button>
              {statusMenuOpen && statusMenuPosition && typeof document !== 'undefined' && createPortal(
                <div
                  id={`${statusFilterId}-listbox`}
                  ref={statusFilterMenuRef}
                  className="my-proposals-status-menu"
                  role="listbox"
                  dir="rtl"
                  aria-labelledby={statusFilterLabelId}
                  style={statusMenuPosition}
                >
                  {statusFilterOptions.map((option, index) => (
                    <div
                      id={`${statusFilterId}-option-${index}`}
                      className={`my-proposals-status-option${activeStatusIndex === index ? ' is-active' : ''}${statusFilter === option.value ? ' is-selected' : ''}`}
                      key={option.value || 'all'}
                      role="option"
                      aria-selected={statusFilter === option.value}
                      onMouseEnter={() => setActiveStatusIndex(index)}
                      onClick={() => selectStatusOption(index)}
                    >
                      <span>{option.label}</span>
                      {statusFilter === option.value && <Check size={17} aria-hidden="true" />}
                    </div>
                  ))}
                </div>,
                document.body,
              )}
            </div>
          </div>
          <p className="my-proposals-result-count" role="status" aria-live="polite">
            {`تعداد نتایج: ${visibleProposals.length.toLocaleString('fa-IR')}`}
          </p>
          {visibleProposals.length > 0 ? (
        <div className="my-proposals-list">
          {visibleProposals.map((proposal) => (
            <article
              className="my-proposal-card"
              key={proposal.id}
            >
              <div className="my-proposal-card-icon">
                <FileText size={24} />
              </div>

              <div className="my-proposal-card-content">
                <h2>{proposal.title}</h2>

                <div className="my-proposal-meta">
                  <span>
                    <CalendarDays size={15} />
                    {formatDate(proposal.submitted_at)}
                  </span>

                  <span>
                    <Clock3 size={15} />
                    {getStatusLabel(proposal.status)}
                  </span>
                </div>
              </div>

              <div className="my-proposal-actions">
                <button
                  type="button"
                  className="my-proposal-view"
                  onClick={() => openProposalDetails(proposal.id)}
                >
                  <Eye size={17} />
                  مشاهده جزئیات
                  <ChevronLeft size={15} />
                </button>
                {proposal.status === 'revision_requested' && (
                  <button
                    type="button"
                    className="my-proposal-view my-proposal-edit"
                    onClick={() => onEditProposal?.(proposal)}
                  >
                    <RotateCcw size={16} />
                    اصلاح و ارسال مجدد
                  </button>
                )}
                {proposal.status === 'draft' && !proposal.supervisor_id && !proposal.submitted_at && (
                  <button
                    type="button"
                    className="my-proposal-view my-proposal-delete"
                    onClick={() => deleteDraft(proposal)}
                    disabled={deletingProposalId === proposal.id}
                    aria-label={`حذف پیش‌نویس ${proposal.title || ''}`}
                  >
                    {deletingProposalId === proposal.id
                      ? <LoaderCircle className="spin" size={16} />
                      : <Trash2 size={16} />}
                    {deletingProposalId === proposal.id ? 'در حال حذف...' : 'حذف پیش‌نویس'}
                  </button>
                )}
              </div>
            </article>
          ))}
        </div>
          ) : (
            <div className="my-proposals-state" role="status">
              <FileSearch size={30} />
              <p>با جست‌وجو یا فیلتر فعلی نتیجه‌ای پیدا نشد.</p>
            </div>
          )}
        </>
      )}

      {/* وضعیت دریافت یا خطای جزئیات، در همان لایهٔ modal و با چرخهٔ فوکوس ثابت */}
      {(detailLoading || detailError) && (
        <ProposalDetailsOverlay
          loading={detailLoading}
          error={detailError}
          onClose={() => setDetailError('')}
        />
      )}

      {/* پنجره جزئیات پروپوزال */}
      {selectedProposal && (
        <div
          className="my-proposal-modal-backdrop"
          onClick={closeDetails}
        >
          <article
            ref={detailDialogRef}
            className="my-proposal-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="proposal-detail-title"
            tabIndex={-1}
            onClick={(event) => event.stopPropagation()}
          >
            <header>
              <div>
                <span className="my-proposals-eyebrow">
                  پرونده پروژه
                </span>

                <h2 id="proposal-detail-title" tabIndex={-1} data-dialog-initial-focus>
                  جزئیات پروپوزال
                </h2>
              </div>

              <button
                type="button"
                aria-label="بستن"
                onClick={closeDetails}
              >
                <X size={20} />
              </button>
            </header>

            <div className={`my-proposal-modal-status ${selectedProposal.status === 'rejected' ? 'rejected' : ''}`}>
              {selectedProposal.status === 'rejected' ? <Ban size={19} /> : <CheckCircle2 size={19} />}
              {getStatusLabel(selectedProposal.status)}
            </div>
            {selectedProposal.status === 'rejected' && (
              <p className="my-proposal-final-rejection" role="note">
                تصمیم رد نهایی است و این پرونده قابل ویرایش یا ارسال مجدد نیست. برای درخواست دوباره، پروپوزال جدید ثبت کنید.
              </p>
            )}

            <h3>{selectedProposal.title}</h3>

            <div className="my-proposal-detail">
              <strong>کد رهگیری:</strong>
              <p dir="ltr">{selectedProposal.tracking_code || 'برای پرونده‌های قدیمی کدی ثبت نشده'}</p>
            </div>
            <div className="my-proposal-detail">
              <strong>نیمسال و سال تحصیلی:</strong>
              <p>{selectedProposal.academic_semester ? `نیمسال ${selectedProposal.academic_semester}، سال ${selectedProposal.academic_year}` : 'اطلاعات این پرونده قدیمی ثبت نشده'}</p>
            </div>
            <div className="my-proposal-detail">
              <strong>گروه آموزشی ثبت‌شده در پروفایل:</strong>
              <p>{selectedProposal.academic_group_id ? (selectedProposal.academic_group?.name || 'گروه متصل به این پرونده در دسترس نیست') : 'در داده تاریخی این پرونده ثبت نشده'}</p>
            </div>

            <div className="my-proposal-detail">
              <strong>استاد راهنما:</strong>
              <p>
                {selectedProposal.supervisor?.name || 'ثبت نشده'}{selectedProposal.supervisor?.email ? ` — ${selectedProposal.supervisor.email}` : ''}
              </p>
            </div>

            <div className="my-proposal-detail">
              <strong>تاریخ ثبت:</strong>
              <p>{formatDate(selectedProposal.submitted_at)}</p>
            </div>

            <div className="my-proposal-detail">
              <strong>توضیحات کوتاه:</strong>
              <p>
                {selectedProposal.short_description || 'ثبت نشده'}
              </p>
            </div>

            <div className="my-proposal-detail">
              <strong>اهداف پروژه:</strong>
              <p>
                {selectedProposal.objectives || 'ثبت نشده'}
              </p>
            </div>

            <div className="my-proposal-detail">
              <strong>شرح کامل پروژه:</strong>
              <p>
                {selectedProposal.project_description || 'ثبت نشده'}
              </p>
            </div>

            <div className="my-proposal-detail">
              <strong>روش اجرای پروژه:</strong>
              <p>
                {selectedProposal.methodology || 'ثبت نشده'}
              </p>
            </div>

            <div className="my-proposal-detail">
              <strong>تاریخ شروع:</strong>
              <p>{formatDate(selectedProposal.start_date)}</p>
            </div>

            <div className="my-proposal-detail">
              <strong>تاریخ پایان پیش‌بینی‌شده:</strong>
              <p>{formatDate(selectedProposal.expected_end_date)}</p>
            </div>

            <div className="my-proposal-detail">
              <strong>جامعه بهره‌مند:</strong>
              <p>
                {selectedProposal.beneficiary_community || 'ثبت نشده'}
              </p>
            </div>

            <div className="my-proposal-detail">
              <strong>امکانات و تجهیزات موردنیاز:</strong>
              <p>
                {selectedProposal.required_facilities || 'ثبت نشده'}
              </p>
            </div>

            <div className="my-proposal-detail">
              <strong>توضیحات تکمیلی:</strong>
              <p>
                {selectedProposal.additional_explanations || 'ثبت نشده'}
              </p>
            </div>

            <div className="my-proposal-detail">
              <strong>کلیدواژه‌ها:</strong>
              <p>
                {selectedProposal.keywords
                  ?.map((item) => item.keyword)
                  .join('، ') || 'ثبت نشده'}
              </p>
            </div>

            <section className="my-proposal-detail" aria-labelledby="proposal-files-heading">
              <strong id="proposal-files-heading">فایل‌های پروپوزال</strong>
              <p>فایل‌های PDF، Word، ODT، RTF یا تصویر؛ حداکثر ۲۰ مگابایت برای هر فایل.</p>
              {selectedProposal.status !== 'rejected' ? (
                <label>
                  افزودن فایل
                  <input
                    type="file"
                    accept=".pdf,.doc,.docx,.odt,.rtf,.jpg,.jpeg,.png"
                    disabled={fileBusy}
                    onChange={uploadProposalAttachment}
                  />
                </label>
              ) : <p>با توجه به رد نهایی، امکان افزودن یا تغییر فایل‌های این پرونده وجود ندارد.</p>}
              {fileBusy && <p role="status">در حال بارگذاری فایل...</p>}
              {fileError && <p role="alert">{fileError}</p>}
              {selectedProposal.files?.length ? (
                <ul>
                  {selectedProposal.files.map((file) => (
                    <li key={file.id}>
                      {file.original_name} ({Math.ceil((file.file_size || 0) / 1024)} کیلوبایت){' '}
                      <button type="button" onClick={() => viewStudentProposalFile(selectedProposal.id, file.id).catch((err) => setFileError(err.message))}>مشاهده</button>{' '}
                      <button type="button" disabled={downloadingFileIds.has(String(file.id))} aria-busy={downloadingFileIds.has(String(file.id))} onClick={() => downloadProposalFile(file)}>{downloadingFileIds.has(String(file.id)) ? 'در حال دانلود…' : 'دانلود'}</button>
                    </li>
                  ))}
                </ul>
              ) : <p>هنوز فایلی بارگذاری نشده است.</p>}
            </section>

            {/* تاریخچه بررسی‌ها */}
            {renderWorkflowHistory(selectedProposal)}

            <footer>
              <button
                type="button"
                className="my-proposals-primary"
                onClick={closeDetails}
              >
                بستن جزئیات
              </button>
            </footer>
          </article>
        </div>
      )}

    </section>
  );
}

function ProposalDetailsOverlay({ loading, error, onClose }) {
  const dialogRef = useRef(null);

  useModalAccessibility({
    open: true,
    containerRef: dialogRef,
    onEscape: () => { if (!loading) onClose(); },
  });

  return (
    <div className="my-proposal-modal-backdrop">
      {loading ? (
        <div
          ref={dialogRef}
          className="my-proposal-detail-loading"
          role="dialog"
          aria-modal="true"
          aria-labelledby="proposal-details-overlay-title"
          tabIndex={-1}
        >
          <LoaderCircle className="spin" size={34} />
          <p id="proposal-details-overlay-title">در حال دریافت جزئیات و تاریخچه بررسی...</p>
        </div>
      ) : (
        <div
          ref={dialogRef}
          className="my-proposal-detail-error"
          role="alertdialog"
          aria-modal="true"
          aria-labelledby="proposal-details-overlay-title"
          tabIndex={-1}
        >
          <AlertCircle size={32} />
          <p id="proposal-details-overlay-title">{error}</p>
          <button
            type="button"
            className="my-proposals-primary"
            onClick={onClose}
          >
            بستن
          </button>
        </div>
      )}
    </div>
  );
}
