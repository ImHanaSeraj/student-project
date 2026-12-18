
import React, { useEffect, useMemo, useState } from 'react';
import {
  Bell,
  BookOpen,
  CheckCircle2,
  ClipboardList,
  Clock3,
  FileText,
  Home,
  LogOut,
  Menu,
  Moon,
  RefreshCw,
  Settings,
  Sun,
  UserRound,
  Users,
  X,
} from 'lucide-react';

import {
  getSupervisorProposals,
  reviewProposalBySupervisor,
} from '../services/api';

import ThemeToggle from './ThemeToggle.jsx';

import dashboardBannerArt from '../assets/dashboard-banner-art.png';
import dashboardSidebarCrest from '../assets/dashboard-sidebar-crest.png';
import dashboardSidebarFooter from '../assets/dashboard-sidebar-footer.png';

import '../styles/supervisor-dashboard.css';

const statusLabels = {
  submitted: 'ارسال‌شده',
  supervisor_review: 'در انتظار بررسی',
};

const statusColors = {
  submitted: 'blue',
  supervisor_review: 'green',
};

export default function SupervisorDashboard({
  user,
  theme,
  onThemeChange,
  onLogout,
  onChangeRole,
}) {
  const [proposals, setProposals] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [selectedProposal, setSelectedProposal] = useState(null);
  const [decision, setDecision] = useState('approved');
  const [comments, setComments] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [message, setMessage] = useState('');
  const [menuOpen, setMenuOpen] = useState(false);
  const [activePage, setActivePage] = useState('dashboard');
  const [noticeOpen, setNoticeOpen] = useState(false);

  const userName = user?.name || 'استاد گرامی';
  const avatarText = userName.trim().charAt(0) || 'ا';

  const loadProposals = async () => {
    try {
      setLoading(true);
      setError('');

      const response = await getSupervisorProposals();

      setProposals(
        Array.isArray(response?.proposals)
          ? response.proposals
          : []
      );
    } catch (err) {
      setError(err.message || 'دریافت پروپوزال‌ها ناموفق بود.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadProposals();
  }, []);

  const statistics = useMemo(() => {
    const total = proposals.length;

    const submitted = proposals.filter(
      (item) => item.status === 'submitted'
    ).length;

    const inReview = proposals.filter(
      (item) => item.status === 'supervisor_review'
    ).length;

    const reviewPercent = total
      ? Math.round((inReview / total) * 100)
      : 0;

    return {
      total,
      submitted,
      inReview,
      reviewPercent,
    };
  }, [proposals]);

  const submitReview = async (event) => {
    event.preventDefault();

    if (!selectedProposal) return;

    if (decision !== 'approved' && !comments.trim()) {
      setMessage('برای درخواست اصلاح یا رد، ثبت توضیحات الزامی است.');
      return;
    }

    try {
      setSubmitting(true);
      setMessage('');

      await reviewProposalBySupervisor(selectedProposal.id, {
        decision,
        comments: comments.trim() || null,
      });

      setMessage('تصمیم شما با موفقیت ثبت شد.');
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

  const openProposal = (proposal) => {
    setSelectedProposal(proposal);
    setDecision('approved');
    setComments('');
    setMessage('');
  };

  const closeProposal = () => {
    setSelectedProposal(null);
    setComments('');
    setMessage('');
  };

  const navigate = (page) => {
    setActivePage(page);
    setMenuOpen(false);
  };

  const latestProposals = [...proposals].slice(0, 4);

  return (
    <div className={`supervisor-dashboard ${theme === 'dark' ? 'dark-theme' : 'light-theme'}`} dir="rtl">

      {/* Sidebar */}
      <aside className={`supervisor-sidebar ${menuOpen ? 'show' : ''}`}>

        <div className="supervisor-brand">
          <img src={dashboardSidebarCrest} alt="" />
          <strong>دانشکده ملی مهارت</strong>
          <span>سامانه مدیریت پروپوزال</span>
        </div>

        <nav className="supervisor-navigation">
          <button
            type="button"
            className={activePage === 'dashboard' ? 'active' : ''}
            onClick={() => navigate('dashboard')}
          >
            <Home size={21} />
            <span>داشبورد</span>
          </button>

          <button
            type="button"
            className={activePage === 'proposals' ? 'active' : ''}
            onClick={() => navigate('proposals')}
          >
            <ClipboardList size={21} />
            <span>پروپوزال‌های ارجاع‌شده</span>
            <small>{statistics.total.toLocaleString('fa-IR')}</small>
          </button>

          <button
            type="button"
            className={activePage === 'profile' ? 'active' : ''}
            onClick={() => navigate('profile')}
          >
            <UserRound size={21} />
            <span>پروفایل</span>
          </button>

          <button
            type="button"
            className={activePage === 'settings' ? 'active' : ''}
            onClick={() => navigate('settings')}
          >
            <Settings size={21} />
            <span>تنظیمات</span>
          </button>
        </nav>

        <button
          type="button"
          className="supervisor-sidebar-logout"
          onClick={onLogout}
        >
          <LogOut size={20} />
          <span>خروج از سیستم</span>
        </button>

        <div className="supervisor-sidebar-footer">
          <img src={dashboardSidebarFooter} alt="" />
        </div>
      </aside>

      {/* Main */}
      <div className="supervisor-main">

        {/* Topbar */}
        <header className="supervisor-topbar">

          <div className="supervisor-topbar-user">
            <div className="supervisor-avatar">
              {avatarText}
            </div>

            <div>
              <strong>{userName}</strong>
              <span>استاد راهنما</span>
            </div>
          </div>

          <div className="supervisor-topbar-actions">

            <button
              type="button"
              className="supervisor-mobile-menu"
              onClick={() => setMenuOpen(!menuOpen)}
              aria-label="باز کردن منو"
            >
              {menuOpen ? <X size={21} /> : <Menu size={21} />}
            </button>

            <div className="supervisor-notification-wrap">
              <button
                type="button"
                className="supervisor-icon-button"
                onClick={() => setNoticeOpen(!noticeOpen)}
                aria-label="اعلان‌ها"
              >
                <Bell size={21} />
              </button>

              {noticeOpen && (
                <div className="supervisor-notification">
                  <strong>اعلان‌ها</strong>
                  <p>در حال حاضر اعلان جدیدی ندارید.</p>
                </div>
              )}
            </div>

            {onChangeRole && (
              <button
                type="button"
                className="supervisor-change-role"
                onClick={onChangeRole}
              >
                <Users size={18} />
                تغییر پنل
              </button>
            )}

            <ThemeToggle
              theme={theme}
              onChange={onThemeChange}
            />

            <button
              type="button"
              className="supervisor-refresh-button"
              onClick={loadProposals}
              disabled={loading}
              title="بروزرسانی"
            >
              <RefreshCw size={18} />
            </button>

            <button
              type="button"
              className="supervisor-logout-button"
              onClick={onLogout}
            >
              <LogOut size={18} />
              خروج
            </button>
          </div>
        </header>

        <main className="supervisor-content">

          {activePage === 'dashboard' && (
            <>
              {/* Banner */}
              <section className="supervisor-banner">
                <img src={dashboardBannerArt} alt="" />

                <div className="supervisor-banner-content">
                  <span>سامانه مدیریت پروژه‌های دانشجویی</span>
                  <h1>به پنل استاد راهنما خوش آمدید</h1>
                  <p>
                    در این بخش می‌توانید پروپوزال‌های دانشجویان را بررسی
                    کرده و نتیجه ارزیابی خود را ثبت کنید.
                  </p>

                  <button
                    type="button"
                    onClick={() => navigate('proposals')}
                  >
                    <BookOpen size={19} />
                    مشاهده پروپوزال‌ها
                  </button>
                </div>
              </section>

              {/* Statistics */}
              <section className="supervisor-statistics">

                <article className="supervisor-stat-card purple">
                  <div className="supervisor-stat-icon">
                    <Clock3 size={27} />
                  </div>
                  <div>
                    <strong>{statistics.inReview.toLocaleString('fa-IR')}</strong>
                    <span>در انتظار بررسی</span>
                  </div>
                </article>

                <article className="supervisor-stat-card blue">
                  <div className="supervisor-stat-icon">
                    <ClipboardList size={27} />
                  </div>
                  <div>
                    <strong>{statistics.total.toLocaleString('fa-IR')}</strong>
                    <span>کل پروپوزال‌های ارجاع‌شده</span>
                  </div>
                </article>

                <article className="supervisor-stat-card green">
                  <div className="supervisor-stat-icon">
                    <CheckCircle2 size={27} />
                  </div>
                  <div>
                    <strong>{statistics.submitted.toLocaleString('fa-IR')}</strong>
                    <span>ارسال‌شده</span>
                  </div>
                </article>

                <article className="supervisor-stat-card mint">
                  <div className="supervisor-stat-icon">
                    <FileText size={27} />
                  </div>
                  <div>
                    <strong>{(statistics.total - statistics.inReview).toLocaleString('fa-IR')}</strong>
                    <span>نیازمند شروع بررسی</span>
                  </div>
                </article>

              </section>

              {/* Bottom panels */}
              <section className="supervisor-bottom-grid">

                <article className="supervisor-panel supervisor-activity-panel">
                  <header className="supervisor-panel-heading">
                    <h2>
                      <Clock3 size={22} />
                      آخرین پروپوزال‌های ارجاع‌شده
                    </h2>

                    <button
                      type="button"
                      onClick={() => navigate('proposals')}
                    >
                      مشاهده همه
                    </button>
                  </header>

                  {loading ? (
                    <div className="supervisor-empty-state">
                      در حال دریافت اطلاعات...
                    </div>
                  ) : error ? (
                    <div className="supervisor-empty-state error">
                      {error}
                    </div>
                  ) : latestProposals.length ? (
                    <div className="supervisor-recent-list">
                      {latestProposals.map((proposal) => (
                        <div
                          className="supervisor-recent-item"
                          key={proposal.id}
                        >
                          <span className={`supervisor-recent-icon ${statusColors[proposal.status] || 'blue'}`}>
                            <FileText size={20} />
                          </span>

                          <div className="supervisor-recent-info">
                            <strong>{proposal.title}</strong>
                            <span>
                              {proposal.student?.name || 'دانشجوی نامشخص'}
                            </span>
                          </div>

                          <span className={`supervisor-status ${statusColors[proposal.status] || 'blue'}`}>
                            {statusLabels[proposal.status] || proposal.status}
                          </span>

                          <button
                            type="button"
                            onClick={() => openProposal(proposal)}
                          >
                            بررسی
                          </button>
                        </div>
                      ))}
                    </div>
                  ) : (
                    <div className="supervisor-empty-state">
                      هنوز پروپوزالی به شما ارجاع نشده است.
                    </div>
                  )}
                </article>

                <article className="supervisor-panel supervisor-chart-panel">
                  <header className="supervisor-panel-heading">
                    <h2>
                      <ClipboardList size={22} />
                      وضعیت پروپوزال‌ها
                    </h2>
                  </header>

                  <div className="supervisor-chart-content">
                    <div
                      className="supervisor-donut"
                      style={{ '--review-percent': `${statistics.reviewPercent}%` }}
                    >
                      <div>
                        <strong>{statistics.reviewPercent.toLocaleString('fa-IR')}٪</strong>
                        <span>در حال بررسی</span>
                      </div>
                    </div>

                    <div className="supervisor-chart-legend">
                      <div>
                        <span className="legend-dot green" />
                        <span>در حال بررسی</span>
                        <strong>{statistics.inReview.toLocaleString('fa-IR')}</strong>
                      </div>

                      <div>
                        <span className="legend-dot blue" />
                        <span>ارسال‌شده</span>
                        <strong>{statistics.submitted.toLocaleString('fa-IR')}</strong>
                      </div>
                    </div>
                  </div>
                </article>

              </section>
            </>
          )}

          {activePage === 'proposals' && (
            <section className="supervisor-proposals-page">
              <div className="supervisor-page-title">
                <div>
                  <span>مدیریت و ارزیابی</span>
                  <h1>پروپوزال‌های ارجاع‌شده</h1>
                  <p>فهرست پروپوزال‌هایی که برای بررسی به شما ارجاع شده‌اند.</p>
                </div>

                <button
                  type="button"
                  onClick={loadProposals}
                  disabled={loading}
                >
                  <RefreshCw size={18} />
                  بروزرسانی
                </button>
              </div>

              {loading ? (
                <div className="supervisor-empty-state">در حال دریافت پروپوزال‌ها...</div>
              ) : error ? (
                <div className="supervisor-empty-state error">
                  {error}
                  <button type="button" onClick={loadProposals}>تلاش مجدد</button>
                </div>
              ) : proposals.length === 0 ? (
                <div className="supervisor-empty-state">
                  <ClipboardList size={38} />
                  <h2>پروپوزالی برای بررسی وجود ندارد</h2>
                  <p>در حال حاضر پروپوزال جدیدی به شما ارجاع نشده است.</p>
                </div>
              ) : (
                <div className="supervisor-proposal-list">
                  {proposals.map((proposal) => (
                    <article className="supervisor-proposal-card" key={proposal.id}>
                      <div className="supervisor-proposal-card-icon">
                        <FileText size={25} />
                      </div>

                      <div className="supervisor-proposal-card-info">
                        <h2>{proposal.title}</h2>
                        <p>
                          دانشجو: {proposal.student?.name || 'نامشخص'}
                        </p>
                        <span>
                          تاریخ ارسال:{' '}
                          {proposal.submitted_at
                            ? new Date(proposal.submitted_at).toLocaleDateString('fa-IR')
                            : 'نامشخص'}
                        </span>
                      </div>

                      <span className={`supervisor-status ${statusColors[proposal.status] || 'blue'}`}>
                        {statusLabels[proposal.status] || proposal.status}
                      </span>

                      <button
                        type="button"
                        className="supervisor-review-button"
                        onClick={() => openProposal(proposal)}
                      >
                        بررسی پروپوزال
                      </button>
                    </article>
                  ))}
                </div>
              )}
            </section>
          )}

          {activePage === 'profile' && (
            <section className="supervisor-panel supervisor-simple-panel">
              <UserRound size={35} />
              <h1>پروفایل استاد</h1>
              <p>{userName}</p>
              <span>{user?.email || 'ایمیل ثبت نشده است'}</span>
            </section>
          )}

          {activePage === 'settings' && (
            <section className="supervisor-panel supervisor-simple-panel">
              <Settings size={35} />
              <h1>تنظیمات پنل</h1>
              <p>برای تغییر حالت نمایش از دکمه تغییر تم در بالای صفحه استفاده کنید.</p>
            </section>
          )}

          <footer className="supervisor-footer">
            <span>© ۱۴۰۵ دانشکده ملی مهارت</span>
            <span>سامانه مدیریت و پیگیری پروپوزال دانشجویی</span>
          </footer>

        </main>
      </div>

      {/* Review Modal */}
      {selectedProposal && (
        <div
          className="supervisor-modal-backdrop"
          onClick={closeProposal}
        >
          <section
            className="supervisor-modal"
            onClick={(event) => event.stopPropagation()}
          >
            <header>
              <div>
                <span>ارزیابی علمی</span>
                <h2>بررسی پروپوزال</h2>
              </div>

              <button type="button" onClick={closeProposal}>
                <X size={22} />
              </button>
            </header>

            <div className="supervisor-modal-body">

              <div className="supervisor-detail">
                <strong>عنوان پروپوزال</strong>
                <p>{selectedProposal.title}</p>
              </div>

              <div className="supervisor-detail">
                <strong>نام دانشجو</strong>
                <p>{selectedProposal.student?.name || 'نامشخص'}</p>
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
                <label htmlFor="supervisor-decision">تصمیم نهایی</label>

                <select
                  id="supervisor-decision"
                  value={decision}
                  onChange={(event) => setDecision(event.target.value)}
                >
                  <option value="approved">تأیید پروپوزال</option>
                  <option value="revision_requested">درخواست اصلاح</option>
                  <option value="rejected">رد پروپوزال</option>
                </select>

                <label htmlFor="supervisor-comments">توضیحات و نظر استاد</label>

                <textarea
                  id="supervisor-comments"
                  value={comments}
                  onChange={(event) => setComments(event.target.value)}
                  placeholder="توضیحات خود را بنویسید..."
                  rows={5}
                  required={decision !== 'approved'}
                />

                {message && (
                  <div className="supervisor-modal-message">{message}</div>
                )}

                <button
                  type="submit"
                  disabled={submitting}
                  className="supervisor-submit"
                >
                  {submitting ? 'در حال ثبت...' : 'ثبت تصمیم'}
                </button>
              </form>
            </div>
          </section>
        </div>
      )}

      {message && !selectedProposal && (
        <div className="supervisor-toast">
          <CheckCircle2 size={19} />
          {message}
        </div>
      )}
    </div>
  );
}
