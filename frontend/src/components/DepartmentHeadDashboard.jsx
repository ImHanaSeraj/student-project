
import React, { useEffect, useState } from 'react';
import {
  getDepartmentHeadProposals,
  reviewProposalByDepartmentHead,
} from '../services/api';
import '../styles/supervisor-dashboard.css';

const statusLabels = {
  supervisor_approved: 'تأییدشده توسط استاد راهنما',
  department_review: 'در انتظار بررسی مدیر گروه',
};

export default function DepartmentHeadDashboard({
  user,
  onLogout,
  onChangeRole,
}) {
  const [proposals, setProposals] = useState([]);
  const [academicGroup, setAcademicGroup] = useState('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [selectedProposal, setSelectedProposal] = useState(null);
  const [decision, setDecision] = useState('approved');
  const [comments, setComments] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [message, setMessage] = useState('');

  const loadProposals = async () => {
    try {
      setLoading(true);
      setError('');

      const response = await getDepartmentHeadProposals();

      setProposals(
        Array.isArray(response?.proposals)
          ? response.proposals
          : []
      );

      setAcademicGroup(response?.academic_group || '');
    } catch (err) {
      setError(err.message || 'دریافت پروپوزال‌ها ناموفق بود.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadProposals();
  }, []);

  const submitReview = async (event) => {
    event.preventDefault();

    if (!selectedProposal) return;

    if (decision !== 'approved' && !comments.trim()) {
      setMessage('برای درخواست اصلاح یا رد پروپوزال، ثبت توضیحات الزامی است.');
      return;
    }

    try {
      setSubmitting(true);
      setMessage('');

      await reviewProposalByDepartmentHead(
        selectedProposal.id,
        {
          decision,
          comments: comments.trim() || null,
        }
      );

      setMessage('تصمیم مدیر گروه با موفقیت ثبت شد.');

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

  return (
    <main className="supervisor-dashboard" dir="rtl">
      <header className="supervisor-header">
        <div>
          <span className="supervisor-eyebrow">
            پنل مدیریت گروه آموزشی
          </span>

          <h1>پنل مدیر گروه</h1>

          <p>
            سلام {user?.name || 'مدیر گروه گرامی'}،
            پروپوزال‌های تأییدشده توسط استادان راهنما در این بخش قرار دارند.
          </p>

          <p>
            گروه آموزشی: {academicGroup || 'در حال دریافت اطلاعات گروه...'}
          </p>
        </div>

        <div className="supervisor-header-actions">
          {onChangeRole && (
            <button
              type="button"
              onClick={onChangeRole}
              className="supervisor-refresh"
            >
              تغییر پنل
            </button>
          )}

          <button
            type="button"
            onClick={loadProposals}
            className="supervisor-refresh"
          >
            بروزرسانی
          </button>

          {onLogout && (
            <button
              type="button"
              onClick={onLogout}
              className="supervisor-logout"
            >
              خروج
            </button>
          )}
        </div>
      </header>

      <section className="supervisor-summary">
        <div>
          <span>پروپوزال‌های در انتظار بررسی</span>
          <strong>{proposals.length}</strong>
        </div>
      </section>

      {message && (
        <div className="supervisor-message">
          {message}
        </div>
      )}

      {loading ? (
        <div className="supervisor-state">
          در حال دریافت پروپوزال‌ها...
        </div>
      ) : error ? (
        <div className="supervisor-state supervisor-error">
          <p>{error}</p>

          <button type="button" onClick={loadProposals}>
            تلاش مجدد
          </button>
        </div>
      ) : proposals.length === 0 ? (
        <div className="supervisor-state">
          <h2>پروپوزالی برای بررسی وجود ندارد</h2>
          <p>
            در حال حاضر پروپوزال تأییدشده‌ای از طرف استادان راهنما
            به گروه شما ارجاع نشده است.
          </p>
        </div>
      ) : (
        <section className="supervisor-list">
          {proposals.map((proposal) => (
            <article
              className="supervisor-card"
              key={proposal.id}
            >
              <div className="supervisor-card-content">
                <h2>{proposal.title}</h2>

                <div className="supervisor-meta">
                  <span>
                    دانشجو: {proposal.student?.name || 'نامشخص'}
                  </span>

                  <span>
                    استاد راهنما: {proposal.supervisor?.name || 'نامشخص'}
                  </span>

                  <span>
                    وضعیت: {statusLabels[proposal.status] || proposal.status}
                  </span>

                  <span>
                    تاریخ ارسال:{' '}
                    {proposal.submitted_at
                      ? new Date(proposal.submitted_at).toLocaleDateString('fa-IR')
                      : 'نامشخص'}
                  </span>
                </div>
              </div>

              <button
                type="button"
                className="supervisor-view"
                onClick={() => {
                  setSelectedProposal(proposal);
                  setDecision('approved');
                  setComments('');
                  setMessage('');
                }}
              >
                بررسی پروپوزال
              </button>
            </article>
          ))}
        </section>
      )}

      {selectedProposal && (
        <div
          className="supervisor-modal-backdrop"
          onClick={() => {
            if (!submitting) setSelectedProposal(null);
          }}
        >
          <section
            className="supervisor-modal"
            onClick={(event) => event.stopPropagation()}
          >
            <header>
              <h2>بررسی پروپوزال توسط مدیر گروه</h2>

              <button
                type="button"
                disabled={submitting}
                onClick={() => setSelectedProposal(null)}
              >
                ×
              </button>
            </header>

            <div className="supervisor-detail">
              <strong>عنوان پروپوزال</strong>
              <p>{selectedProposal.title}</p>
            </div>

            <div className="supervisor-detail">
              <strong>نام دانشجو</strong>
              <p>{selectedProposal.student?.name || 'نامشخص'}</p>
            </div>

            <div className="supervisor-detail">
              <strong>استاد راهنما</strong>
              <p>{selectedProposal.supervisor?.name || 'نامشخص'}</p>
            </div>

            <div className="supervisor-detail">
              <strong>چکیده</strong>
              <p>
                {selectedProposal.abstract || 'چکیده‌ای ثبت نشده است.'}
              </p>
            </div>

            <div className="supervisor-detail">
              <strong>کلیدواژه‌ها</strong>
              <p>
                {Array.isArray(selectedProposal.keywords)
                  ? selectedProposal.keywords
                      .map((item) => item.keyword || item.name || item)
                      .join('، ')
                  : 'کلیدواژه‌ای ثبت نشده است.'}
              </p>
            </div>

            <form onSubmit={submitReview}>
              <label htmlFor="department-head-decision">
                تصمیم نهایی مدیر گروه
              </label>

              <select
                id="department-head-decision"
                value={decision}
                onChange={(event) => setDecision(event.target.value)}
                disabled={submitting}
              >
                <option value="approved">تأیید پروپوزال</option>
                <option value="revision_requested">درخواست اصلاح</option>
                <option value="rejected">رد پروپوزال</option>
              </select>

              <label htmlFor="department-head-comments">
                توضیحات و نظر مدیر گروه
              </label>

              <textarea
                id="department-head-comments"
                value={comments}
                onChange={(event) => setComments(event.target.value)}
                placeholder="توضیحات خود را بنویسید..."
                rows={5}
                required={decision !== 'approved'}
                disabled={submitting}
              />

              <button
                type="submit"
                disabled={submitting}
                className="supervisor-submit"
              >
                {submitting ? 'در حال ثبت...' : 'ثبت تصمیم مدیر گروه'}
              </button>
            </form>
          </section>
        </div>
      )}
    </main>
  );
}
