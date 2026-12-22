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
} from '../services/api.js';

import PersianDatePicker from './PersianDatePicker.jsx';
import SuccessMark from './SuccessMark.jsx';
import { academicGroupDisplayName, displayScalarValue, profileFieldDisplayValue } from '../lib/proposalProfileDisplay.js';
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
  const [academicGroups, setAcademicGroups] = useState([]);
  const [profileLoading, setProfileLoading] = useState(true);
  const [keywords, setKeywords] = useState(['', '', '']);
  const [attachments, setAttachments] = useState([]);

  const [supervisors, setSupervisors] = useState([]);
  const [supervisorId, setSupervisorId] = useState('');
  const [supervisorsLoading, setSupervisorsLoading] = useState(true);
  const [supervisorError, setSupervisorError] = useState('');

  const [supervisorOpen, setSupervisorOpen] = useState(false);
  const [supervisorSearch, setSupervisorSearch] = useState('');

  const supervisorPickerRef = useRef(null);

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
    getStudentProfile()
      .then((result) => {
        if (!isMounted) return;
        setStudentProfile(result.profile || null);
        setStudentIdentity(result.student || null);
      })
      .catch((requestError) => {
        if (isMounted) setError(requestError.message || 'دریافت اطلاعات پروفایل دانشجو انجام نشد.');
      })
      .finally(() => {
        if (isMounted) setProfileLoading(false);
      });
    return () => { isMounted = false; };
  }, []);

  useEffect(() => {
    let isMounted = true;
    getAcademicGroups()
      .then((result) => {
        if (isMounted) setAcademicGroups(Array.isArray(result.groups) ? result.groups : []);
      })
      .catch(() => {
        // Group objects from the profile/supervisor response still render by name;
        // an ID-only value gets a safe identifier label if lookup is unavailable.
      });
    return () => { isMounted = false; };
  }, []);

  const missingProfileFields = formalProfileFields
    .filter(([field]) => !profileFieldDisplayValue(studentProfile, field, academicGroups, '').trim())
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

  // ثبت پروپوزال
  const handleSubmit = async (event) => {
    event.preventDefault();

    setError('');
    setSuccess('');

    const validationError = validateForm();

    if (validationError) {
      setError(validationError);
      return;
    }

    setLoading(true);

    try {
      const proposalData = {
        ...form,
        academic_semester: Number(academicSemester),
        academic_year: Number(academicYear),
        ...(supervisorId ? { supervisor_id: Number(supervisorId) } : {}),
        keywords: cleanKeywords,
      };
      const result = proposalToEdit
        ? await updateProposal(proposalToEdit.id, proposalData)
        : await createProposal(proposalData);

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
            <div className="proposal-field proposal-field-full">
              <div className="proposal-profile-panel" aria-label="اطلاعات نمایشی پروفایل دانشجو">
                <div className="proposal-profile-intro">
                  <span className="proposal-profile-mark" aria-hidden="true"><GraduationCap size={20} /></span>
                  <div>
                    <strong>مشخصات دانشجو و گروه آموزشی</strong>
                    <p>این اطلاعات از پروفایل ثبت‌شده شما دریافت شده و فقط جهت مشاهده است.</p>
                  </div>
                  <span className="proposal-profile-readonly"><Check size={14} /> فقط‌خواندنی</span>
                </div>
                {profileLoading ? (
                  <p className="proposal-profile-loading" role="status"><LoaderCircle size={17} /> در حال دریافت اطلاعات پروفایل...</p>
                ) : (
                  <>
                    <div className="proposal-profile-groups">
                      <section className="proposal-profile-group">
                        <h3><Users size={16} /> اطلاعات هویتی</h3>
                        <dl className="proposal-official-profile">
                          <div><dt>نام دانشجو</dt><dd>{displayScalarValue(studentIdentity?.name)}</dd></div>
                          <div><dt>شماره دانشجویی</dt><dd>{profileFieldDisplayValue(studentProfile, 'student_id', academicGroups)}</dd></div>
                          <div><dt>ایمیل</dt><dd>{displayScalarValue(studentIdentity?.email)}</dd></div>
                        </dl>
                      </section>
                      <section className="proposal-profile-group">
                        <h3><BookOpen size={16} /> اطلاعات آموزشی</h3>
                        <dl className="proposal-official-profile">
                          {formalProfileFields.filter(([field]) => ['semester_of_entry', 'field_of_study', 'specialization', 'degree_level', 'education_system', 'admission_year'].includes(field)).map(([field, label]) => <div key={field}><dt>{label}</dt><dd>{profileFieldDisplayValue(studentProfile, field, academicGroups)}</dd></div>)}
                          <div><dt>واحدهای گذرانده</dt><dd>{displayScalarValue(studentProfile?.completed_credits)}</dd></div>
                        </dl>
                      </section>
                      <section className="proposal-profile-group">
                        <h3><Building2 size={16} /> اطلاعات تماس و نشانی</h3>
                        <dl className="proposal-official-profile">
                          {formalProfileFields.filter(([field]) => ['mobile', 'landline', 'postal_address'].includes(field)).map(([field, label]) => <div key={field}><dt>{label}</dt><dd>{profileFieldDisplayValue(studentProfile, field, academicGroups)}</dd></div>)}
                        </dl>
                      </section>
                      <section className="proposal-profile-group proposal-profile-group-academic">
                        <h3><GraduationCap size={16} /> گروه آموزشی</h3>
                        <dl className="proposal-official-profile">
                          {formalProfileFields.filter(([field]) => field === 'academic_group').map(([field, label]) => <div key={field}><dt>{label}</dt><dd>{profileFieldDisplayValue(studentProfile, field, academicGroups)}</dd></div>)}
                        </dl>
                      </section>
                    </div>
                    {missingProfileFields.length > 0 && <p className="proposal-profile-missing" role="status"><AlertCircle size={17} /><span>برای ثبت پروپوزال، ابتدا این موارد را در بخش پروفایل دانشجو تکمیل کنید: {missingProfileFields.join('، ')}</span></p>}
                  </>
                )}
              </div>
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
          <div className="proposal-message error">
            <AlertCircle size={19} />
            <span>{error}</span>
          </div>
        )}

        {/* پیام موفقیت */}
        {success && (
          <div className="proposal-message success">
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
