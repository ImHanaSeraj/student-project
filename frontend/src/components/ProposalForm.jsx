import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
  BookOpen,
  Check,
  CheckCircle2,
  ClipboardList,
  FileText,
  GraduationCap,
  Lightbulb,
  Plus,
  Send,
  Tag,
  Trash2,
  Users,
  CalendarDays,
  Building2,
  Wrench,
  Target,
  AlignRight,
  AlertCircle,
  LoaderCircle,
  ChevronDown,
  ChevronRight,
  Search,
} from 'lucide-react';

import {
  createProposal,
  updateProposal,
  getStudentProfile,
  getAcademicGroups,
  getAvailableSupervisors,
  uploadStudentProposalFile,
  updateStudentProfile,
} from '../services/api.js';

import PersianDatePicker from './PersianDatePicker.jsx';
import SuccessMark from './SuccessMark.jsx';
import { academicGroupDisplayName, displayScalarValue, profileFieldDisplayValue } from '../lib/proposalProfileDisplay.js';
import { studentProfileFormFromApi, studentProfileUpdatePayload } from '../lib/studentProfileForm.js';
import { runOnce, submitProposalIdempotently } from '../lib/proposalSubmissionIdempotency.js';
import '../styles/proposal-form.css';
import '../styles/proposal-form-reference.css';
import proposalWideBanner from '../assets/proposal-wide-banner.jpg';

const initialForm = {
  title: '',
  short_description: '',
  objectives: '',
  project_description: '',
  methodology: '',
  start_date: '',
  expected_end_date: '',
  beneficiary_community: '',
  required_facilities: '',
  additional_explanations: '',
};

const formalProfileFields = [
  ['student_id', 'شماره دانشجویی'],
  ['semester_of_entry', 'نیمسال ورود'],
  ['field_of_study', 'رشته تحصیلی'],
  ['specialization', 'گرایش'],
  ['degree_level', 'مقطع تحصیلی'],
  ['education_system', 'نظام آموزشی'],
  ['admission_year', 'سال ورود'],
  ['postal_address', 'نشانی پستی'],
  ['landline', 'تلفن ثابت'],
  ['mobile', 'تلفن همراه'],
  ['academic_group', 'گروه آموزشی'],
];

function estimateDescriptionLines(value) {
  return value.split(/\r?\n/).reduce((count, line) => {
    const length = [...line.trim()].length;
    return count + (length ? Math.ceil(length / 85) : 0);
  }, 0);
}

const steps = [
  { title: 'اطلاعات اولیه', icon: FileText },
  { title: 'جزئیات پژوهش', icon: Lightbulb },
  { title: 'استاد راهنما', icon: Users },
  { title: 'تأیید نهایی', icon: CheckCircle2 },
];

function ProposalForm({ onSuccess, onBack, proposalToEdit = null }) {
  const [form, setForm] = useState(initialForm);
  const [academicSemester, setAcademicSemester] = useState('');
  const [academicYear, setAcademicYear] = useState('');
  const [studentProfile, setStudentProfile] = useState(null);
  const [studentIdentity, setStudentIdentity] = useState(null);
  const [profileForm, setProfileForm] = useState(() => studentProfileFormFromApi(null, []));
  const [academicGroups, setAcademicGroups] = useState([]);
  const [profileLoading, setProfileLoading] = useState(true);
  const [profileSaving, setProfileSaving] = useState(false);
  const [profileMessage, setProfileMessage] = useState('');
  const [profileError, setProfileError] = useState('');
  const [keywords, setKeywords] = useState(['', '', '']);
  const [attachments, setAttachments] = useState([]);

  const [supervisors, setSupervisors] = useState([]);
  const [supervisorId, setSupervisorId] = useState('');
  const [supervisorsLoading, setSupervisorsLoading] = useState(true);
  const [supervisorError, setSupervisorError] = useState('');

  const [supervisorOpen, setSupervisorOpen] = useState(false);
  const [supervisorSearch, setSupervisorSearch] = useState('');

  const supervisorPickerRef = useRef(null);
  const submissionLockRef = useRef(false);

  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');
  const [activeStep, setActiveStep] = useState(0);

  useEffect(() => {
    if (!proposalToEdit) return;

    setForm(Object.fromEntries(
      Object.keys(initialForm).map((key) => {
        const value = proposalToEdit[key] ?? '';
        return [key, ['start_date', 'expected_end_date'].includes(key) && value
          ? String(value).slice(0, 10)
          : value];
      })
    ));
    const savedKeywords = (proposalToEdit.keywords || []).map((item) => item.keyword || item).slice(0, 8);
    setKeywords(savedKeywords.length >= 3
      ? savedKeywords
      : [...savedKeywords, ...Array(3 - savedKeywords.length).fill('')]);
    setAcademicSemester(proposalToEdit.academic_semester ? String(proposalToEdit.academic_semester) : '');
    setAcademicYear(proposalToEdit.academic_year ? String(proposalToEdit.academic_year) : '');
    setSupervisorId(proposalToEdit.supervisor_id ? String(proposalToEdit.supervisor_id) : '');
    setActiveStep(0);
  }, [proposalToEdit]);

  useEffect(() => {
    let isMounted = true;
    Promise.all([
      getStudentProfile(),
      getAcademicGroups().catch(() => ({ groups: [] })),
    ])
      .then(([result, groupsResult]) => {
        if (!isMounted) return;
        const groups = Array.isArray(groupsResult.groups) ? groupsResult.groups : [];
        const profile = result.profile || null;
        setAcademicGroups(groups);
        setStudentProfile(profile);
        setStudentIdentity(result.student || null);
        setProfileForm(studentProfileFormFromApi(profile, groups));
      })
      .catch((requestError) => {
        if (isMounted) {
          const message = requestError.message || 'دریافت اطلاعات پروفایل دانشجو انجام نشد.';
          setError(message);
          setProfileError(message);
        }
      })
      .finally(() => {
        if (isMounted) setProfileLoading(false);
      });
    return () => { isMounted = false; };
  }, []);

  const missingProfileFields = formalProfileFields
    .filter(([field]) => !profileFieldDisplayValue(profileForm, field, academicGroups, '').trim())
    .map(([, label]) => label);

  // دریافت استادان راهنمای مجاز
  useEffect(() => {
    let isMounted = true;

    const loadSupervisors = async () => {
      setSupervisorsLoading(true);
      setSupervisorError('');

      try {
        const result = await getAvailableSupervisors();

        if (!isMounted) return;

        const available = Array.isArray(result.supervisors)
          ? result.supervisors
          : [];

        setSupervisors(available);

        if (available.length === 0) {
          setSupervisorError(
            'در حال حاضر استاد راهنمای فعالی برای گروه آموزشی شما ثبت نشده است.'
          );
        }
      } catch (requestError) {
        if (!isMounted) return;

        setSupervisorError(
          requestError.message ||
          'دریافت فهرست استادان راهنما انجام نشد.'
        );
      } finally {
        if (isMounted) {
          setSupervisorsLoading(false);
        }
      }
    };

    loadSupervisors();

    return () => {
      isMounted = false;
    };
  }, []);

  // بستن فهرست استادان با کلیک بیرون یا Escape
  useEffect(() => {
    const handleOutsideClick = (event) => {
      if (
        supervisorPickerRef.current &&
        !supervisorPickerRef.current.contains(event.target)
      ) {
        setSupervisorOpen(false);
      }
    };

    const handleEscape = (event) => {
      if (event.key === 'Escape') {
        setSupervisorOpen(false);
      }
    };

    document.addEventListener('mousedown', handleOutsideClick);
    document.addEventListener('keydown', handleEscape);

    return () => {
      document.removeEventListener('mousedown', handleOutsideClick);
      document.removeEventListener('keydown', handleEscape);
    };
  }, []);

  const cleanKeywords = useMemo(
    () => keywords.map((item) => item.trim()).filter(Boolean),
    [keywords]
  );

  const selectedSupervisor = supervisors.find(
    (supervisor) => String(supervisor.id) === String(supervisorId)
  ) || proposalToEdit?.supervisor || null;

  const selectedSupervisorGroup = selectedSupervisor
    ? academicGroupDisplayName(
      selectedSupervisor.academic_group ?? selectedSupervisor.academicGroup ?? selectedSupervisor.academic_group_id,
      academicGroups,
      selectedSupervisor.academic_group_id,
    )
    : '';

  const filteredSupervisors = supervisors.filter((supervisor) =>
    displayScalarValue(supervisor.name, '')
      .toLocaleLowerCase('fa-IR')
      .includes(supervisorSearch.trim().toLocaleLowerCase('fa-IR'))
  );

  // به‌روزرسانی فیلدهای فرم
  const updateField = (event) => {
    const { name, value } = event.target;

    setForm((previous) => ({
      ...previous,
      [name]: value,
    }));
  };

  const updateProfileField = (event) => {
    const { name, value } = event.target;
    setProfileForm((previous) => ({ ...previous, [name]: value }));
    setProfileMessage('');
    setProfileError('');
  };

  const persistStudentProfile = async () => {
    const currentGroup = profileFieldDisplayValue(studentProfile, 'academic_group', academicGroups, '');
    const payload = studentProfileUpdatePayload(profileForm);
    const result = await updateStudentProfile(payload);
    const savedProfile = result.profile || payload;
    setStudentProfile(savedProfile);
    setProfileForm(studentProfileFormFromApi(savedProfile, academicGroups));
    const savedGroup = profileFieldDisplayValue(savedProfile, 'academic_group', academicGroups, '');
    let supervisorSelectionInvalidated = false;
    if (savedGroup && currentGroup !== savedGroup) {
      try {
        const supervisorResult = await getAvailableSupervisors();
        const available = Array.isArray(supervisorResult.supervisors) ? supervisorResult.supervisors : [];
        setSupervisors(available);
        supervisorSelectionInvalidated = Boolean(supervisorId) && !available.some((supervisor) => String(supervisor.id) === String(supervisorId));
        if (supervisorSelectionInvalidated) setSupervisorId('');
        setSupervisorError(available.length ? '' : 'برای گروه آموزشی جدید استاد راهنمای فعالی ثبت نشده است.');
      } catch {
        supervisorSelectionInvalidated = Boolean(supervisorId);
        if (supervisorSelectionInvalidated) setSupervisorId('');
        setSupervisors([]);
        setSupervisorError('فهرست استادان گروه جدید دریافت نشد؛ دوباره تلاش کنید.');
      }
    }
    return { ...result, supervisorSelectionInvalidated };
  };

  const handleProfileSave = async () => {
    setProfileSaving(true);
    setProfileMessage('');
    setProfileError('');
    try {
      const result = await persistStudentProfile();
      setProfileMessage(result.supervisorSelectionInvalidated
        ? 'اطلاعات ذخیره شد. گروه آموزشی تغییر کرد؛ استاد راهنمای سازگار با گروه جدید را دوباره انتخاب کنید.'
        : result.message || 'اطلاعات پروفایل ذخیره شد.');
    } catch (requestError) {
      const validationMessage = Object.values(requestError.errors || {}).flat()[0];
      setProfileError(validationMessage || requestError.message || 'ذخیره اطلاعات پروفایل انجام نشد.');
    } finally {
      setProfileSaving(false);
    }
  };

  // به‌روزرسانی کلیدواژه
  const updateKeyword = (index, value) => {
    setKeywords((previous) =>
      previous.map((item, currentIndex) =>
        currentIndex === index ? value : item
      )
    );
  };

  // افزودن کلیدواژه
  const addKeyword = () => {
    if (keywords.length < 8) {
      setKeywords((previous) => [...previous, '']);
    }
  };

  // حذف کلیدواژه
  const removeKeyword = (index) => {
    if (keywords.length <= 3) return;

    setKeywords((previous) =>
      previous.filter((_, currentIndex) => currentIndex !== index)
    );
  };

  // انتخاب استاد راهنما
  const chooseSupervisor = (supervisor) => {
    setSupervisorId(String(supervisor.id));
    setSupervisorOpen(false);
    setSupervisorSearch('');
    setError('');
  };

  // اعتبارسنجی اطلاعات فرم
  const validateForm = () => {
    if (profileLoading) {
      return 'لطفاً تا پایان دریافت اطلاعات پروفایل صبر کنید.';
    }
    if (!form.title.trim()) {
      return 'لطفاً عنوان پیشنهادی پروژه را وارد کنید.';
    }

    if (!form.project_description.trim()) {
      return 'شرح کامل پروژه الزامی است.';
    }

    const descriptionLines = estimateDescriptionLines(form.project_description);
    if ([...form.project_description.trim()].length < 100) {
      return 'شرح پروژه باید دست‌کم ۱۰۰ نویسه و چهار سطر متنی داشته باشد.';
    }
    if (descriptionLines < 4) {
      return 'شرح پروژه باید دست‌کم چهار سطر متنی داشته باشد.';
    }
    if (descriptionLines > 32 || [...form.project_description].length > 2720) {
      return 'شرح پروژه باید در محدوده حداکثر یک صفحه (حداکثر ۳۲ سطر متنی) باشد.';
    }
    if (!form.short_description.trim() || !form.objectives.trim()) {
      return 'شرح خلاصه عنوان و اهداف پروژه را تکمیل کنید.';
    }
    if (!academicSemester || !academicYear) {
      return 'نیمسال و سال تحصیلی پروپوزال را انتخاب کنید.';
    }
    if (!proposalToEdit && missingProfileFields.length) {
      return `ابتدا اطلاعات پروفایل تحصیلی را تکمیل کنید: ${missingProfileFields.join('، ')}`;
    }

    if (!form.methodology.trim()) {
      return 'لطفاً روش اجرای پروژه را وارد کنید.';
    }
    if (!form.start_date || !form.expected_end_date) {
      return 'تاریخ شروع و تاریخ تقریبی پایان پروژه را مشخص کنید.';
    }

    if (!proposalToEdit && !supervisorId) {
      return 'لطفاً استاد راهنمای خود را انتخاب کنید.';
    }

    if (cleanKeywords.length < 3) {
      return 'حداقل سه کلیدواژه وارد کنید.';
    }

    const normalizedKeywords = cleanKeywords.map((item) =>
      item.toLocaleLowerCase('fa-IR')
    );

    if (new Set(normalizedKeywords).size !== normalizedKeywords.length) {
      return 'کلیدواژه‌های تکراری را حذف کنید.';
    }

    if (
      form.start_date &&
      form.expected_end_date &&
      form.expected_end_date < form.start_date
    ) {
      return 'تاریخ پایان نمی‌تواند قبل از تاریخ شروع باشد.';
    }

    return '';
  };

  // ثبت پروپوزال با قفل هم‌زمانی و کلید idempotency پایدار در همان تب
  const handleSubmit = async (event) => {
    event.preventDefault();

    await runOnce(submissionLockRef, async () => {
      setError('');
      setSuccess('');

      const validationError = validateForm();
      if (validationError) {
        setError(validationError);
        return;
      }

      setLoading(true);
      try {
        // Save the editable profile through its existing authenticated API before
        // creating/updating the proposal. Authenticated name/email never enter this payload.
        const profileSaveResult = await persistStudentProfile();
        if (profileSaveResult.supervisorSelectionInvalidated) {
          setError('اطلاعات پروفایل و گروه آموزشی ذخیره شد؛ استاد راهنما برای گروه جدید را انتخاب کنید و دوباره ثبت نهایی را بزنید.');
          return;
        }
        const proposalData = {
          ...form,
          academic_semester: Number(academicSemester),
          academic_year: Number(academicYear),
          ...(supervisorId ? { supervisor_id: Number(supervisorId) } : {}),
          keywords: cleanKeywords,
        };
        let result;
        if (proposalToEdit) {
          result = await updateProposal(proposalToEdit.id, proposalData);
        } else {
          if (!studentIdentity?.id) {
            throw new Error('شناسهٔ حساب دانشجو دریافت نشد؛ برای جلوگیری از ثبت تکراری، ارسال ممکن نیست.');
          }
          result = await submitProposalIdempotently(
            studentIdentity.id,
            proposalData,
            (idempotencyKey) => createProposal(proposalData, idempotencyKey),
          );
        }

        let attachmentWarning = '';
        for (const file of attachments) {
          try {
            await uploadStudentProposalFile(result.proposal.id, file);
          } catch (uploadError) {
            attachmentWarning = `پروپوزال ثبت شد، اما بارگذاری «${file.name}» انجام نشد: ${uploadError.message}`;
            break;
          }
        }

        const trackingNotice = result.proposal?.tracking_code
          ? ` کد رهگیری: ${result.proposal.tracking_code}`
          : '';
        setSuccess(`${attachmentWarning || result.message || 'پروپوزال با موفقیت ثبت شد.'}${trackingNotice}`);

        setForm(initialForm);
        setAttachments([]);
        setKeywords(['', '', '']);
        setAcademicSemester('');
        setAcademicYear('');
        setSupervisorId('');
        setSupervisorSearch('');
        setSupervisorOpen(false);
        setActiveStep(0);

        if (onSuccess) {
          onSuccess(result.proposal, attachmentWarning);
        }
      } catch (requestError) {
        const validationMessages = requestError.errors
          ? Object.values(requestError.errors).flat()
          : [];

        setError(
          validationMessages[0] ||
          requestError.message ||
          'ثبت پروپوزال انجام نشد. لطفاً دوباره تلاش کنید.'
        );
      } finally {
        setLoading(false);
      }
    });
  };

  const renderEditableProfileField = ([field, label]) => {
    const value = profileForm[field] ?? '';
    const controlProps = {
      id: `proposal-profile-${field}`,
      name: field,
      value,
      onChange: updateProfileField,
      className: 'proposal-profile-control',
      disabled: profileLoading || profileSaving || loading,
    };

    let control;
    if (field === 'academic_group') {
      control = (
        <select {...controlProps} required>
          <option value="">انتخاب گروه آموزشی</option>
          {value && !academicGroups.some((group) => String(group.name) === String(value)) && (
            <option value={value} disabled>{value} (ثبت‌شده؛ برای تغییر، یک گروه معتبر انتخاب کنید)</option>
          )}
          {academicGroups.map((group) => (
            <option key={group.id} value={group.name} disabled={!group.is_active && group.name !== value}>
              {group.name}{group.is_active ? '' : ' (گروه غیرفعال فعلی)'}
            </option>
          ))}
        </select>
      );
    } else if (field === 'degree_level' || field === 'education_system') {
      const options = field === 'degree_level'
        ? [['associate', 'کاردانی'], ['bachelor', 'کارشناسی']]
        : [['day', 'روزانه'], ['evening', 'شبانه']];
      control = (
        <select {...controlProps}>
          <option value="">انتخاب کنید</option>
          {options.map(([optionValue, optionLabel]) => <option key={optionValue} value={optionValue}>{optionLabel}</option>)}
        </select>
      );
    } else if (field === 'postal_address') {
      control = <textarea {...controlProps} rows={3} maxLength={2000} />;
    } else {
      const numeric = ['admission_year', 'completed_credits'].includes(field);
      control = (
        <input
          {...controlProps}
          type={numeric ? 'number' : ['mobile', 'landline'].includes(field) ? 'tel' : 'text'}
          min={field === 'admission_year' ? 1300 : field === 'completed_credits' ? 0 : undefined}
          max={field === 'admission_year' ? 1500 : field === 'completed_credits' ? 300 : undefined}
          maxLength={['mobile', 'landline'].includes(field) ? 20 : undefined}
        />
      );
    }

    return (
      <label className={`proposal-profile-field ${['postal_address', 'academic_group'].includes(field) ? 'proposal-profile-field-wide' : ''}`} htmlFor={controlProps.id} key={field}>
        <span>{label}{field === 'academic_group' && <i aria-label="الزامی"> *</i>}</span>
        {control}
      </label>
    );
  };

  return (
    <div className="proposal-page" dir="rtl">

      {/* دکمه بازگشت */}
      <div className="proposal-form-top-actions">
        <button
          type="button"
          className="proposal-back-button"
          onClick={onBack}
          disabled={!onBack || loading}
        >
          <ChevronRight size={19} />
          <span>بازگشت به پروپوزال‌های من</span>
        </button>
      </div>

      {/* Header Banner */}
      <section className="proposal-hero">
        <img className="proposal-hero-reference-image" src={proposalWideBanner} alt="تصویرسازی برگ‌های سبز در کنار کتاب‌ها و کلاه فارغ‌التحصیلی" />
        <div className="proposal-hero-content">
          <h1>{proposalToEdit ? 'اصلاح پروپوزال و ارسال مجدد' : 'ثبت پروپوزال پایان‌نامه'}</h1>
          <p>{proposalToEdit ? 'اصلاحات درخواستی را اعمال کنید تا همین پرونده به مرحله بررسی بازگردد.' : 'لطفاً اطلاعات مربوط به پروپوزال خود را با دقت تکمیل کنید.'}</p>
        </div>
      </section>

      {/* Progress */}
      <section className="proposal-progress">
        <div className="proposal-progress-line">
          <span
            className="proposal-progress-line-fill"
            style={{ width: `${(activeStep / 3) * 100}%` }}
          />
        </div>

        {steps.map((step, index) => {
          const StepIcon = step.icon;
          const completed = index < activeStep;
          const active = index === activeStep;

          return (
            <button
              type="button"
              key={step.title}
              className={`proposal-progress-step ${
                active ? 'active' : ''
              } ${completed ? 'completed' : ''}`}
              onClick={() => setActiveStep(index)}
            >
              <span className="proposal-progress-icon">
                {completed ? (
                  <Check size={21} />
                ) : (
                  <StepIcon size={21} />
                )}
              </span>

              <span className="proposal-progress-title">
                {step.title}
              </span>
            </button>
          );
        })}
      </section>

      <form className="proposal-form" onSubmit={handleSubmit}>
        <section className="proposal-profile-panel" aria-labelledby="proposal-profile-title">
          <header className="proposal-profile-intro">
            <span className="proposal-profile-mark" aria-hidden="true"><GraduationCap size={21} /></span>
            <div>
              <h2 id="proposal-profile-title">اطلاعات دانشجو و گروه آموزشی</h2>
              <p>مشخصات پروفایل را همین‌جا اصلاح و ذخیره کنید؛ نام و ایمیل از حساب احراز‌شده دریافت می‌شوند.</p>
            </div>
            <span className="proposal-profile-status"><Check size={14} /> متصل به پروفایل</span>
          </header>

          {profileLoading ? (
            <p className="proposal-profile-loading" role="status"><LoaderCircle size={17} /> در حال دریافت اطلاعات پروفایل...</p>
          ) : (
            <div className="proposal-profile-content">
              <section className="proposal-profile-group proposal-profile-identity">
                <h3><Users size={17} /> اطلاعات حساب دانشجو</h3>
                <div className="proposal-profile-account-grid">
                  <div className="proposal-profile-account-value"><span>نام دانشجو</span><strong>{displayScalarValue(studentIdentity?.name)}</strong></div>
                  <div className="proposal-profile-account-value"><span>ایمیل حساب</span><strong>{displayScalarValue(studentIdentity?.email)}</strong></div>
                  {renderEditableProfileField(['student_id', 'شماره دانشجویی'])}
                </div>
              </section>

              <div className="proposal-profile-groups">
                <section className="proposal-profile-group">
                  <h3><BookOpen size={17} /> اطلاعات آموزشی</h3>
                  <div className="proposal-profile-fields-grid">
                    {formalProfileFields.filter(([field]) => ['semester_of_entry', 'field_of_study', 'specialization', 'degree_level', 'education_system', 'admission_year'].includes(field)).map(renderEditableProfileField)}
                    {renderEditableProfileField(['completed_credits', 'واحدهای گذرانده'])}
                  </div>
                </section>
                <section className="proposal-profile-group">
                  <h3><Building2 size={17} /> مشخصات تماس و نشانی</h3>
                  <div className="proposal-profile-fields-grid">
                    {formalProfileFields.filter(([field]) => ['mobile', 'landline', 'postal_address'].includes(field)).map(renderEditableProfileField)}
                  </div>
                </section>
                <section className="proposal-profile-group proposal-profile-group-academic">
                  <h3><GraduationCap size={17} /> گروه آموزشی</h3>
                  <div className="proposal-profile-fields-grid">
                    {renderEditableProfileField(['academic_group', 'گروه آموزشی'])}
                  </div>
                </section>
              </div>
            </div>
          )}

          {!profileLoading && missingProfileFields.length > 0 && (
            <p className="proposal-profile-missing" role="status"><AlertCircle size={17} /><span>برای ثبت پروپوزال، این موارد را تکمیل کنید: {missingProfileFields.join('، ')}</span></p>
          )}
          {profileError && <p className="proposal-profile-feedback is-error" role="alert">{profileError}</p>}
          {profileMessage && <p className="proposal-profile-feedback is-success" role="status">{profileMessage}</p>}
          <footer className="proposal-profile-footer">
            <span>تغییرات با ذخیره یا ثبت نهایی فرم در پروفایل شما ثبت می‌شوند.</span>
            <button type="button" className="proposal-profile-save" onClick={handleProfileSave} disabled={profileLoading || profileSaving || loading}>
              {profileSaving ? <><LoaderCircle size={16} /> در حال ذخیره...</> : <><Check size={16} /> ذخیره اطلاعات دانشجو</>}
            </button>
          </footer>
        </section>

        {/* Section 1: اطلاعات اولیه */}
        <section className="proposal-card">
          <div className="proposal-card-heading">
            <div className="proposal-card-heading-icon">
              <FileText size={21} />
            </div>

            <div>
              <h2>اطلاعات اولیه</h2>
              <p>عنوان و مشخصات پایه پروپوزال خود را وارد کنید.</p>
            </div>

            <span className="proposal-section-number">۰۱</span>
          </div>

          <div className="proposal-fields-grid">
            <div className="proposal-field proposal-field-full">
              <label htmlFor="proposal-title">
                عنوان پیشنهادی
                <span className="required-star">*</span>
              </label>

              <div className="proposal-input-wrap">
                <AlignRight size={18} />

                <input
                  id="proposal-title"
                  name="title"
                  type="text"
                  value={form.title}
                  onChange={updateField}
                  placeholder="عنوان پیشنهادی پروژه را وارد کنید..."
                  required
                />
              </div>
            </div>

            <div className="proposal-field">
              <label htmlFor="proposal-academic-semester">نیمسال تحصیلی پروپوزال <span className="required-star">*</span></label>
              <select id="proposal-academic-semester" value={academicSemester} onChange={(event) => setAcademicSemester(event.target.value)} required>
                <option value="">انتخاب نیمسال...</option>
                <option value="1">نیمسال اول</option>
                <option value="2">نیمسال دوم</option>
              </select>
            </div>
            <div className="proposal-field">
              <label htmlFor="proposal-academic-year">سال تحصیلی (هجری شمسی) <span className="required-star">*</span></label>
              <input id="proposal-academic-year" type="number" min="1300" max="1500" value={academicYear} onChange={(event) => setAcademicYear(event.target.value)} placeholder="برای نمونه: ۱۴۰۵" required />
            </div>
          </div>
        </section>

        {/* Section 2: جزئیات پژوهش */}
        <section className="proposal-card">
          <div className="proposal-card-heading">
            <div className="proposal-card-heading-icon">
              <Lightbulb size={21} />
            </div>

            <div>
              <h2>چکیده و توضیحات پژوهش</h2>
              <p>جزئیات علمی و اجرایی پروژه را تکمیل کنید.</p>
            </div>

            <span className="proposal-section-number">۰۲</span>
          </div>

          <div className="proposal-fields-grid">
            <div className="proposal-field proposal-field-full">
              <label htmlFor="proposal-short-description">شرح خلاصه‌ای از عنوان و اهداف پروژه <span className="required-star">*</span></label>
              <textarea
                id="proposal-short-description"
                name="short_description"
                value={form.short_description}
                onChange={updateField}
                placeholder="چکیده طرح خود را وارد کنید..."
                rows={3}
                required
              />
            </div>

            <div className="proposal-field proposal-field-full">
              <label htmlFor="proposal-objectives">
                اهداف پروژه <span className="required-star">*</span>
              </label>

              <textarea
                id="proposal-objectives"
                name="objectives"
                value={form.objectives}
                onChange={updateField}
                placeholder="اهداف اصلی و فرعی پروژه را شرح دهید..."
                rows={3}
                required
              />
            </div>

            <div className="proposal-field proposal-field-full">
              <div className="proposal-label-row">
                <label htmlFor="proposal-description">
                  شرح کامل پروژه
                  <span className="required-star">*</span>
                </label>

                <span className="proposal-character-count">
                  {estimateDescriptionLines(form.project_description)} از ۳۲ سطر تقریبی
                </span>
              </div>

              <textarea
                id="proposal-description"
                name="project_description"
                value={form.project_description}
                onChange={updateField}
                placeholder="شرح پروژه، ضرورت انجام آن، مسئله مورد بررسی و نتایج مورد انتظار را توضیح دهید..."
                rows={6}
                maxLength={2720}
                required
              />

              <small className="proposal-field-hint">
                شرح باید دست‌کم ۴ سطر و حداکثر ۳۲ سطر تقریبی (معادل حداکثر یک صفحه) باشد؛ برآورد هر سطر بر پایه ۸۵ نویسه است.
              </small>
            </div>

            <div className="proposal-field proposal-field-full">
              <label htmlFor="proposal-methodology">
                روش اجرای پروژه
                <span className="required-star">*</span>
              </label>

              <textarea
                id="proposal-methodology"
                name="methodology"
                value={form.methodology}
                onChange={updateField}
                placeholder="روش تحقیق، مراحل اجرا و شیوه جمع‌آوری اطلاعات را توضیح دهید..."
                rows={4}
                maxLength={10000}
                required
              />
            </div>
          </div>
        </section>

        {/* Section 3: زمان‌بندی و امکانات */}
        <section className="proposal-card">
          <div className="proposal-card-heading">
            <div className="proposal-card-heading-icon">
              <CalendarDays size={21} />
            </div>

            <div>
              <h2>زمان‌بندی و امکانات</h2>
              <p>برنامه زمانی و نیازمندی‌های اجرای پروژه را مشخص کنید.</p>
            </div>

            <span className="proposal-section-number">۰۳</span>
          </div>

          <div className="proposal-fields-grid">
            <div className="proposal-field">
              <label htmlFor="proposal-start-date">
                تاریخ شروع پیشنهادی <span className="required-star">*</span>
              </label>

              <PersianDatePicker
                id="proposal-start-date"
                name="start_date"
                value={form.start_date}
                onChange={(value) => setForm((previous) => ({ ...previous, start_date: value }))}
              />
            </div>

            <div className="proposal-field">
              <label htmlFor="proposal-end-date">
                تاریخ پایان تقریبی و تحویل پروژه <span className="required-star">*</span>
              </label>

              <PersianDatePicker
                id="proposal-end-date"
                name="expected_end_date"
                value={form.expected_end_date}
                min={form.start_date || undefined}
                onChange={(value) => setForm((previous) => ({ ...previous, expected_end_date: value }))}
              />
            </div>

            <div className="proposal-field proposal-field-full">
              <label htmlFor="proposal-beneficiary">
                جامعه بهره‌مند از نتایج پروژه
              </label>

              <div className="proposal-input-wrap">
                <Building2 size={18} />

                <input
                  id="proposal-beneficiary"
                  name="beneficiary_community"
                  type="text"
                  value={form.beneficiary_community}
                  onChange={updateField}
                  maxLength={255}
                  placeholder="افراد، سازمان‌ها یا گروه‌های بهره‌مند..."
                />
              </div>
            </div>

            <div className="proposal-field proposal-field-full">
              <label htmlFor="proposal-facilities">
                امکانات و تجهیزات موردنیاز
              </label>

              <div className="proposal-input-wrap">
                <Wrench size={18} />

                <input
                  id="proposal-facilities"
                  name="required_facilities"
                  type="text"
                  value={form.required_facilities}
                  onChange={updateField}
                  maxLength={5000}
                  placeholder="تجهیزات، نرم‌افزارها و امکانات موردنیاز..."
                />
              </div>
            </div>

            <div className="proposal-field proposal-field-full">
              <label htmlFor="proposal-additional">
                توضیحات تکمیلی
              </label>

              <textarea
                id="proposal-additional"
                name="additional_explanations"
                value={form.additional_explanations}
                onChange={updateField}
                maxLength={5000}
                placeholder="در صورت نیاز توضیحات بیشتری درباره پروژه بنویسید..."
                rows={3}
              />
            </div>
          </div>
        </section>

        <div className="proposal-selection-sections">
        {/* Section 4: انتخاب استاد راهنما */}
        <section className={`proposal-card proposal-supervisor-card ${supervisorOpen ? 'is-picker-open' : ''}`}>
          <div className="proposal-card-heading">
            <div className="proposal-card-heading-icon">
              <Users size={21} />
            </div>

            <div>
              <h2>انتخاب استاد راهنما</h2>
              <p>
                استاد راهنمای موردنظر خود را از میان استادان گروه آموزشی انتخاب کنید.
              </p>
            </div>

            <span className="proposal-section-number">۰۴</span>
          </div>

          <div className="proposal-fields-grid">
            <div className="proposal-field proposal-field-full">
              <label>
                استاد راهنما
                <span className="required-star">*</span>
              </label>

              <div className="sp-picker" ref={supervisorPickerRef}>
                <button
                  type="button"
                  className={`sp-trigger ${supervisorOpen ? 'is-open' : ''}`}
                  onClick={() => {
                    if (!supervisorsLoading && supervisors.length > 0) {
                      setSupervisorOpen((previous) => !previous);
                    }
                  }}
                  disabled={supervisorsLoading || supervisors.length === 0}
                  aria-expanded={supervisorOpen}
                  aria-haspopup="listbox"
                >
                  <span className="sp-trigger-icon">
                    {supervisorsLoading ? (
                      <LoaderCircle
                        size={21}
                        className="proposal-loading-icon"
                      />
                    ) : (
                      <GraduationCap size={22} />
                    )}
                  </span>

                  <span className="sp-trigger-content">
                    <span className="sp-trigger-title">
                      {selectedSupervisor
                        ? displayScalarValue(selectedSupervisor.name)
                        : supervisorsLoading
                          ? 'در حال دریافت استادان راهنما...'
                          : 'انتخاب استاد راهنما'}
                    </span>

                    <span className="sp-trigger-subtitle">
                      {selectedSupervisor
                        ? selectedSupervisorGroup === 'ثبت نشده'
                          ? 'استاد راهنمای انتخاب‌شده'
                          : selectedSupervisorGroup
                        : supervisors.length > 0
                          ? `${supervisors.length} استاد راهنما در دسترس است`
                          : 'استادی برای گروه آموزشی شما ثبت نشده است'}
                    </span>
                  </span>

                  {selectedSupervisor && (
                    <CheckCircle2
                      size={20}
                      className="sp-selected-icon"
                    />
                  )}

                  <ChevronDown
                    size={20}
                    className={`sp-chevron ${
                      supervisorOpen ? 'rotated' : ''
                    }`}
                  />
                </button>

                {supervisorOpen && (
                  <div className="sp-dropdown">
                    <div className="sp-search">
                      <Search size={17} className="sp-search-icon" />

                      <input
                        type="text"
                        value={supervisorSearch}
                        onChange={(event) =>
                          setSupervisorSearch(event.target.value)
                        }
                        placeholder="جست‌وجوی نام استاد..."
                        autoFocus
                      />
                    </div>

                    <div
                      className="sp-list"
                      role="listbox"
                      aria-label="فهرست استادان راهنما"
                    >
                      {filteredSupervisors.length > 0 ? (
                        filteredSupervisors.map((supervisor) => {
                          const isSelected =
                            String(supervisor.id) === String(supervisorId);

                          return (
                            <button
                              type="button"
                              key={supervisor.id}
                              role="option"
                              aria-selected={isSelected}
                              className={`sp-option ${
                                isSelected ? 'selected' : ''
                              }`}
                              onClick={() => chooseSupervisor(supervisor)}
                            >
                              <span className="sp-avatar">
                                <GraduationCap size={20} />
                              </span>

                              <span className="sp-option-info">
                                <span className="sp-option-name">
                                  {displayScalarValue(supervisor.name)}
                                </span>

                                <span className="sp-option-group">
                                  {academicGroupDisplayName(
                                    supervisor.academic_group ?? supervisor.academicGroup ?? supervisor.academic_group_id,
                                    academicGroups,
                                    supervisor.academic_group_id,
                                  )}
                                </span>
                              </span>

                              {isSelected && (
                                <CheckCircle2
                                  size={19}
                                  className="sp-option-check"
                                />
                              )}
                            </button>
                          );
                        })
                      ) : (
                        <div className="sp-empty">
                          <Search size={23} />
                          <p>استادی با این نام پیدا نشد.</p>
                        </div>
                      )}
                    </div>
                  </div>
                )}
              </div>

              {supervisorsLoading && (
                <small className="sp-status">
                  <LoaderCircle
                    size={14}
                    className="proposal-loading-icon"
                  />
                  در حال دریافت فهرست استادان راهنما...
                </small>
              )}

              {!supervisorsLoading && supervisorError && (
                <small className="sp-status error">
                  <AlertCircle size={15} />
                  {supervisorError}
                </small>
              )}

              {!supervisorsLoading &&
                supervisors.length > 0 &&
                !selectedSupervisor && (
                  <small className="sp-status">
                    <Users size={15} />
                    فقط استادان فعال گروه آموزشی شما نمایش داده می‌شوند.
                  </small>
                )}

              {selectedSupervisor && (
                <small className="sp-status success">
                  <CheckCircle2 size={15} />
                  استاد راهنمای شما انتخاب شده است.{selectedSupervisor?.email ? ` ${displayScalarValue(selectedSupervisor.email, '')}` : ''}
                </small>
              )}
            </div>
          </div>
        </section>

        {/* فایل‌های مستندات */}
        <section className="proposal-card">
          <div className="proposal-card-heading">
            <div className="proposal-card-heading-icon"><FileText size={21} /></div>
            <div>
              <h2>پیوست‌های پروپوزال</h2>
              <p>فایل‌های PDF، Word، ODT، RTF یا تصویر؛ حداکثر ۲۰ مگابایت برای هر فایل.</p>
            </div>
            <span className="proposal-section-number">۰۶</span>
          </div>
          <div className="proposal-fields-grid">
            <div className="proposal-field proposal-field-full">
              <label htmlFor="proposal-attachments">انتخاب فایل</label>
              <input
                id="proposal-attachments"
                type="file"
                accept=".pdf,.doc,.docx,.odt,.rtf,.jpg,.jpeg,.png"
                multiple
                onChange={(event) => setAttachments((previous) => [...previous, ...Array.from(event.target.files || [])])}
              />
              {attachments.length > 0 && (
                <ul aria-label="فایل‌های انتخاب‌شده">
                  {attachments.map((file, index) => (
                    <li key={`${file.name}-${file.size}-${index}`}>{file.name} ({Math.ceil(file.size / 1024)} کیلوبایت)</li>
                  ))}
                </ul>
              )}
            </div>
          </div>
        </section>

        {/* Section 5: کلیدواژه‌ها */}
        <section className="proposal-card proposal-keywords-card">
          <div className="proposal-card-heading">
            <div className="proposal-card-heading-icon">
              <Tag size={21} />
            </div>

            <div>
              <h2>کلیدواژه‌ها</h2>
              <p>واژه‌های اصلی مرتبط با موضوع پژوهش را مشخص کنید.</p>
            </div>

            <span className="proposal-section-number">۰۵</span>
          </div>

          <div className="proposal-keywords-description">
            <Target size={18} />
            حداقل سه کلیدواژه و حداکثر هشت کلیدواژه وارد کنید.
          </div>

          <div className="proposal-keyword-list">
            {keywords.map((keyword, index) => (
              <div className="proposal-keyword-input" key={index}>
                <span className="proposal-keyword-index">
                  {String(index + 1).padStart(2, '0')}
                </span>

                <input
                  type="text"
                  value={keyword}
                  onChange={(event) =>
                    updateKeyword(index, event.target.value)
                  }
                  placeholder={`کلیدواژه شماره ${index + 1}`}
                  maxLength={100}
                  aria-label={`کلیدواژه شماره ${index + 1}`}
                />

                {keywords.length > 3 && (
                  <button
                    type="button"
                    className="proposal-remove-keyword"
                    onClick={() => removeKeyword(index)}
                    aria-label="حذف کلیدواژه"
                  >
                    <Trash2 size={16} />
                  </button>
                )}
              </div>
            ))}
          </div>

          <button
            type="button"
            className="proposal-add-keyword"
            onClick={addKeyword}
            disabled={keywords.length >= 8}
          >
            <Plus size={18} />
            افزودن کلیدواژه
          </button>
        </section>
        </div>

        {/* پیام خطا */}
        {error && (
          <div className="proposal-message error" role="alert">
            <AlertCircle size={19} />
            <span>{error}</span>
          </div>
        )}

        {/* پیام موفقیت */}
        {success && (
          <div className="proposal-message success" role="status">
            <SuccessMark />
            <span>{success}</span>
          </div>
        )}

        {/* دکمه ثبت */}
        <div className="proposal-submit-area">
          <div className="proposal-submit-note">
            <ClipboardList size={19} />
            <span>
              لطفاً پیش از ارسال، اطلاعات واردشده را بررسی کنید.
            </span>
          </div>

          <button
            type="submit"
            className="proposal-submit-button"
            disabled={
              loading ||
              supervisorsLoading ||
              (!proposalToEdit && supervisors.length === 0)
            }
          >
            {loading ? (
              <>
                <LoaderCircle
                  className="proposal-loading-icon"
                  size={20}
                />
                {proposalToEdit ? 'در حال ارسال مجدد...' : 'در حال ثبت پروپوزال...'}
              </>
            ) : (
              <>
                <Send size={20} />
                {proposalToEdit ? 'ثبت اصلاحات و ارسال مجدد' : 'ثبت و ارسال پروپوزال'}
              </>
            )}
          </button>
        </div>
      </form>
    </div>
  );
}

export default ProposalForm;
