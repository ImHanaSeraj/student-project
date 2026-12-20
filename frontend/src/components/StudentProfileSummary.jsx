
import React, { useCallback, useEffect, useState } from 'react';
import SkeletonCards from './SkeletonCards.jsx';
import { getStudentProfile } from '../services/api.js';
import { academicGroupName } from '../lib/academicGroupName.js';
import {
  GraduationCap,
  BookOpen,
  CalendarDays,
  Hash,
  Phone,
  MapPin,
  Pencil,
  RefreshCw,
  Users,
} from 'lucide-react';

const degreeLabels = {
  associate: 'کاردانی',
  bachelor: 'کارشناسی',
};

const systemLabels = {
  day: 'روزانه',
  evening: 'شبانه',
};

export default function StudentProfileSummary({ onEdit }) {
  const [profile, setProfile] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const loadProfile = useCallback(async () => {
    setLoading(true);
    setError('');

    try {
      const result = await getStudentProfile();
      setProfile(result.profile || null);
    } catch (err) {
      setError(err.message || 'دریافت اطلاعات تحصیلی ناموفق بود.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    loadProfile();
  }, [loadProfile]);

  const items = [
    { label: 'شماره دانشجویی', value: profile?.student_id, icon: Hash },
    { label: 'رشته تحصیلی', value: profile?.field_of_study, icon: BookOpen },
    { label: 'گرایش', value: profile?.specialization, icon: GraduationCap },
    { label: 'مقطع تحصیلی', value: degreeLabels[profile?.degree_level] || profile?.degree_level, icon: GraduationCap },
    { label: 'گروه آموزشی', value: academicGroupName(profile?.academic_group), icon: Users },
    { label: 'نیمسال ورود', value: profile?.semester_of_entry, icon: CalendarDays },
    { label: 'سال ورود', value: profile?.admission_year, icon: CalendarDays },
    { label: 'واحدهای گذرانده', value: profile?.completed_credits, icon: BookOpen },
    { label: 'نوع دوره', value: systemLabels[profile?.education_system] || profile?.education_system, icon: GraduationCap },
    { label: 'تلفن همراه', value: profile?.mobile, icon: Phone },
    { label: 'تلفن ثابت', value: profile?.landline, icon: Phone },
    { label: 'نشانی پستی', value: profile?.postal_address, icon: MapPin, full: true },
  ];

  return (
    <section className="dash-panel profile-summary-panel">
      <header className="panel-heading">
        <div>
          <h2>اطلاعات تحصیلی من</h2>
          <p>مشاهده اطلاعات ثبت‌شده در پرونده دانشجویی</p>
        </div>

        <button
          type="button"
          className="profile-summary-refresh"
          onClick={loadProfile}
          disabled={loading}
          title="بروزرسانی اطلاعات"
        >
          <RefreshCw size={17} />
        </button>
      </header>

      {loading ? (
        <SkeletonCards count={1} layout="compact" />
      ) : error ? (
        <div className="profile-summary-message error">
          <p>{error}</p>
          <button type="button" onClick={loadProfile}>تلاش مجدد</button>
        </div>
      ) : !profile ? (
        <div className="profile-summary-empty">
          <GraduationCap size={32} />
          <strong>هنوز اطلاعات تحصیلی ثبت نشده است.</strong>
          <p>برای تکمیل پرونده دانشجویی، اطلاعات خود را وارد کنید.</p>
        </div>
      ) : (
        <div className="profile-summary-content">
          <div className="profile-summary-grid">
            {items.map((item) => {
              const Icon = item.icon;

              return (
                <div
                  className={`profile-summary-item ${item.full ? 'full' : ''}`}
                  key={item.label}
                >
                  <span className="profile-summary-icon">
                    <Icon size={19} />
                  </span>
                  <div>
                    <small>{item.label}</small>
                    <strong>{item.value || 'ثبت نشده'}</strong>
                  </div>
                </div>
              );
            })}
          </div>
        </div>
      )}

      <footer className="profile-summary-footer">
        <button
          type="button"
          className="profile-summary-edit"
          onClick={onEdit}
        >
          <Pencil size={15} />
          ویرایش اطلاعات
        </button>
      </footer>
    </section>
  );
}
