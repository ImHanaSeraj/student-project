
import React, { useEffect, useState } from 'react';
import SkeletonCards from './SkeletonCards.jsx';
import { academicGroupName } from '../lib/academicGroupName.js';
import {
  getAcademicGroups,
  getStudentProfile,
  updateStudentProfile,
} from '../services/api.js';

const initialForm = {
  student_id: '',
  academic_group: '',
  semester_of_entry: '',
  field_of_study: '',
  specialization: '',
  degree_level: '',
  education_system: '',
  admission_year: '',
  completed_credits: '',
  postal_address: '',
  landline: '',
  mobile: '',
};

export default function StudentProfile() {
  const [form, setForm] = useState(initialForm);
  const [groups, setGroups] = useState([]);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');

  useEffect(() => {
    async function loadProfile() {
      try {
        const [result, groupsResult] = await Promise.all([
          getStudentProfile(),
          getAcademicGroups(),
        ]);
        setGroups(groupsResult.groups || []);

        if (result.profile) {
          const profile = result.profile;

          setForm({
            ...initialForm,
            ...Object.fromEntries(
              Object.keys(initialForm).map((key) => [
                key,
                key === 'academic_group'
                  ? academicGroupName(profile[key])
                  : profile[key] ?? '',
              ])
            ),
          });
        }
      } catch (err) {
        setError(err.message || 'دریافت اطلاعات پروفایل ناموفق بود.');
      } finally {
        setLoading(false);
      }
    }

    loadProfile();
  }, []);

  const handleChange = (e) => {
    const { name, value } = e.target;

    setForm((previous) => ({
      ...previous,
      [name]: value,
    }));
  };

  const handleSubmit = async (e) => {
    e.preventDefault();

    setSaving(true);
    setMessage('');
    setError('');

    try {
      const data = {
        ...form,
        admission_year: form.admission_year
          ? Number(form.admission_year)
          : null,
        completed_credits: form.completed_credits
          ? Number(form.completed_credits)
          : null,
      };
      const result = await updateStudentProfile(data);

      const savedProfile = result.profile || {};
      setForm(Object.fromEntries(
        Object.keys(initialForm).map((key) => [
          key,
          key === 'academic_group'
            ? academicGroupName(savedProfile[key])
            : savedProfile[key] ?? '',
        ])
      ));

      setMessage(result.message || 'اطلاعات با موفقیت ذخیره شد.');
    } catch (err) {
      const validationError = Object.values(err.errors || {}).flat()[0];

      setError(
        validationError ||
        err.message ||
        'ذخیره اطلاعات با خطا مواجه شد.'
      );
    } finally {
      setSaving(false);
    }
  };

  if (loading) {
    return <SkeletonCards count={3} />;
  }

  const inputFields = [
    { name: 'student_id', label: 'شماره دانشجویی' },
    { name: 'semester_of_entry', label: 'نیمسال ورود' },
    { name: 'field_of_study', label: 'رشته تحصیلی' },
    { name: 'specialization', label: 'گرایش' },
    { name: 'admission_year', label: 'سال ورود', type: 'number', min: 1300, max: 1500 },
    { name: 'completed_credits', label: 'تعداد واحدهای گذرانده', type: 'number', min: 0, max: 300 },
    { name: 'mobile', label: 'شماره تلفن همراه', type: 'tel', maxLength: 20 },
    { name: 'landline', label: 'شماره تلفن ثابت', type: 'tel', maxLength: 20 },
  ];

  return (
    <section className="dash-panel student-profile-panel">
      <header className="panel-heading">
        <h2>اطلاعات تحصیلی و شخصی دانشجو</h2>
      </header>

      <form className="form student-profile-form" onSubmit={handleSubmit}>
        {error && (
          <p className="notice" role="alert">
            {error}
          </p>
        )}

        {message && (
          <p className="notice ok" role="status">
            {message}
          </p>
        )}

        <div className="student-profile-grid">
          {inputFields.map((field) => (
            <label key={field.name}>
              {field.label}
              <input
                name={field.name}
                type={field.type || 'text'}
                value={form[field.name]}
                onChange={handleChange}
                min={field.min}
                max={field.max}
                maxLength={field.maxLength}
              />
            </label>
          ))}

          <label>
            گروه آموزشی
            <select
              name="academic_group"
              value={form.academic_group}
              required
              onChange={handleChange}
            >
              <option value="">انتخاب گروه آموزشی</option>
              {form.academic_group && !groups.some((group) => group.name === form.academic_group) && (
                <option value={form.academic_group} disabled>
                  {form.academic_group} (ثبت‌نشده؛ برای تغییر گروه، یک گزینه معتبر انتخاب کنید)
                </option>
              )}
              {groups.map((group) => (
                <option
                  key={group.id}
                  value={group.name}
                  disabled={!group.is_active}
                >
                  {group.name}{group.is_active ? '' : ' (غیرفعال؛ انتخاب فعلی)'}
                </option>
              ))}
            </select>
          </label>

          <label>
            مقطع تحصیلی
            <select
              name="degree_level"
              value={form.degree_level}
              onChange={handleChange}
            >
              <option value="">انتخاب مقطع</option>
              <option value="associate">کاردانی</option>
              <option value="bachelor">کارشناسی</option>
            </select>
          </label>

          <label>
            نوع دوره
            <select
              name="education_system"
              value={form.education_system}
              onChange={handleChange}
            >
              <option value="">انتخاب دوره</option>
              <option value="day">روزانه</option>
              <option value="evening">شبانه</option>
            </select>
          </label>

          <label className="student-profile-full">
            نشانی پستی
            <textarea
              name="postal_address"
              value={form.postal_address}
              onChange={handleChange}
              rows={3}
            />
          </label>
        </div>

        <button
          type="submit"
          className="btn btn-primary"
          disabled={saving}
        >
          {saving ? 'در حال ذخیره...' : 'ذخیره اطلاعات'}
        </button>
      </form>
    </section>
  );
}
