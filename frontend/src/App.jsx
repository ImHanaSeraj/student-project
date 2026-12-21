import React, { useCallback, useEffect, useState } from 'react';
import Header from './components/Header.jsx';
import Footer from './components/Footer.jsx';
import Modal from './components/Modal.jsx';
import LoginForm from './components/LoginForm.jsx';
import RegisterForm from './components/RegisterForm.jsx';
import TrackForm from './components/TrackForm.jsx';
import AmbientParticles from './components/AmbientParticles.jsx';
import ScrollProgress from './components/ScrollProgress.jsx';
import CursorGlow from './components/CursorGlow.jsx';
import MagneticButtons from './components/MagneticButtons.jsx';

import HomePage from './pages/HomePage.jsx';
import AboutPage from './pages/AboutPage.jsx';
import ContactPage from './pages/ContactPage.jsx';

import Dashboard from './components/Dashboard.jsx';
import PasswordChangeForm from './components/PasswordChangeForm.jsx';
import PasswordResetForm from './components/PasswordResetForm.jsx';
import useTheme from './hooks/useTheme.js';
import { navigate, useLocation } from './lib/router.js';

import { clearAuthSession, getCurrentUser, logout } from './services/api.js';

export default function App() {
  const { theme, setTheme } = useTheme();
  const { path, hash } = useLocation();

  const [modal, setModal] = useState(null);
  const [user, setUser] = useState(null);
  const [checkingAuth, setCheckingAuth] = useState(true);
  const [loginHint, setLoginHint] = useState('');

  const close = useCallback(() => setModal(null), []);

  useEffect(() => {
    const clearExpiredSession = () => {
      setUser(null);
      setModal('login');
      setLoginHint('نشست شما پایان یافته است. برای ادامه دوباره وارد شوید.');
    };
    const onStorage = async (event) => {
      if (event.key !== 'student_project_token') return;
      if (!event.newValue) {
        clearExpiredSession();
        return;
      }
      try {
        const result = await getCurrentUser();
        setUser(result.user);
        localStorage.setItem('student_project_user', JSON.stringify(result.user));
        setModal(null);
        setLoginHint('');
      } catch {
        // The common auth-expired handler clears invalid tokens.
      }
    };
    window.addEventListener('student-project:auth-expired', clearExpiredSession);
    window.addEventListener('storage', onStorage);
    return () => {
      window.removeEventListener('student-project:auth-expired', clearExpiredSession);
      window.removeEventListener('storage', onStorage);
    };
  }, []);

  const page =
    path === '/about'
      ? 'about'
      : path === '/contact'
        ? 'contact'
        : path === '/reset-password'
          ? 'reset-password'
          : 'home';

  // بررسی وضعیت ورود کاربر هنگام بارگذاری برنامه
  useEffect(() => {
    let isMounted = true;

    const checkLogin = async () => {
      if (window.location.pathname.replace(/\/+$/, '') === '/reset-password') {
        if (isMounted) setCheckingAuth(false);
        return;
      }

      const token = localStorage.getItem('student_project_token');

      if (!token) {
        if (isMounted) {
          setCheckingAuth(false);
        }
        return;
      }

      try {
        const result = await getCurrentUser();

        if (isMounted) {
          setUser(result.user);
          localStorage.setItem(
            'student_project_user',
            JSON.stringify(result.user)
          );
        }
      } catch (error) {
        if (isMounted) {
          localStorage.removeItem('student_project_token');
          localStorage.removeItem('student_project_user');
          setUser(null);
        }
      } finally {
        if (isMounted) {
          setCheckingAuth(false);
        }
      }
    };

    checkLogin();

    return () => {
      isMounted = false;
    };
  }, []);

  // همگام‌سازی نام، ایمیل، نقش‌ها و وضعیت حساب با بک‌اند هنگام بازگشت به برنامه.
  useEffect(() => {
    if (!user) return undefined;
    let active = true;
    const refreshAccount = async () => {
      if (!localStorage.getItem('student_project_token')) return;
      try {
        const result = await getCurrentUser();
        if (!active) return;
        setUser(result.user);
        localStorage.setItem('student_project_user', JSON.stringify(result.user));
      } catch {
        // Authentication errors clear the session through the API event handler.
        // Transient network/server errors should not discard a valid local session.
      }
    };
    const onVisible = () => {
      if (document.visibilityState === 'visible') refreshAccount();
    };
    window.addEventListener('focus', refreshAccount);
    document.addEventListener('visibilitychange', onVisible);
    return () => {
      active = false;
      window.removeEventListener('focus', refreshAccount);
      document.removeEventListener('visibilitychange', onVisible);
    };
  }, [user?.id]);

  // مدیریت اسکرول صفحات
  useEffect(() => {
    if (user || checkingAuth) return;

    const el = hash ? document.getElementById(hash.slice(1)) : null;

    if (el) {
      el.scrollIntoView({ block: 'start' });
    } else {
      window.scrollTo({ top: 0, behavior: 'instant' });
    }
  }, [path, hash, user, checkingAuth]);

  // سکشن‌ها و کارت‌ها را هنگام ورود به محدوده دید، در همه مسیرها آشکار کن.
  useEffect(() => {
    const root = document.getElementById('root');
    if (!root || !('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return undefined;

    const sectionSelector = 'main section, .dashboard-shell section, .supx-shell section, .dh-shell section, .industry-dashboard section';
    const homeCardClasses = new Set(['faq-item', 'guide-item', 'timeline-item']);
    const isVisualCard = (element) => element.tagName === 'ARTICLE' || Array.from(element.classList).some((className) => homeCardClasses.has(className) || /(?:^|[-_])(card|panel|tile)$/i.test(className));

    const observer = new IntersectionObserver((entries) => {
      entries.forEach(({ isIntersecting, target }) => {
        if (!isIntersecting) return;
        target.classList.add(target.classList.contains('card-reveal-ready') ? 'card-reveal-entered' : 'section-reveal-entered');
        observer.unobserve(target);
      });
    }, { threshold: 0.08, rootMargin: '0px 0px -40px 0px' });

    const markRevealTarget = (element) => {
      const isCard = isVisualCard(element);
      if (element.classList.contains('card-reveal-entered') || element.classList.contains('section-reveal-entered')) return;
      if (element.classList.contains('card-reveal-ready') || element.classList.contains('section-reveal-ready')) {
        observer.observe(element);
        return;
      }
      if (isCard) {
        const siblings = Array.from(element.parentElement?.children || []).filter(isVisualCard);
        const siblingIndex = Math.max(0, siblings.indexOf(element));
        const gridColumns = getComputedStyle(element.parentElement || element).gridTemplateColumns;
        const columnCount = gridColumns === 'none' ? siblings.length || 1 : gridColumns.split(' ').length;
        element.style.setProperty('--card-reveal-delay', `${(siblingIndex % columnCount) * 150}ms`);
        element.classList.add('card-reveal-ready');
      } else {
        element.classList.add('section-reveal-ready');
      }
      observer.observe(element);
    };

    const scanAddedNode = (node) => {
      if (!node || node.nodeType !== Node.ELEMENT_NODE) return;
      if (node.matches(sectionSelector) || isVisualCard(node)) markRevealTarget(node);
      node.querySelectorAll(`${sectionSelector}, article, [class]`).forEach((element) => {
        if (element.matches(sectionSelector) || isVisualCard(element)) markRevealTarget(element);
      });
    };

    scanAddedNode(root);
    const mutations = new MutationObserver((records) => {
      records.forEach((record) => record.addedNodes.forEach(scanAddedNode));
    });
    mutations.observe(root, { childList: true, subtree: true });

    return () => {
      mutations.disconnect();
      observer.disconnect();
    };
  }, []);

  // خروج از حساب کاربری
  const handleLogout = async () => {
    let requestFailed = false;
    try {
      await logout();
    } catch {
      requestFailed = true;
    } finally {
      setUser(null);
      setModal('login');
      setLoginHint(requestFailed
        ? 'نشست این دستگاه پاک شد، اما تأیید ابطال توکن از سرور دریافت نشد. پس از بررسی اتصال، دوباره خروج را انجام دهید.'
        : 'با موفقیت خارج شدید. برای ورود دوباره، اطلاعات حساب را وارد کنید.');
    }
  };

  const handlePasswordChangeComplete = (result) => {
    clearAuthSession();
    setUser(null);
    setModal('login');
    setLoginHint(result.message || 'رمز عبور تغییر کرد. دوباره وارد شوید.');
  };

  const handlePasswordResetComplete = (result) => {
    clearAuthSession();
    setUser(null);
    setModal(null);
    setLoginHint(result.message || 'رمز عبور بازنشانی شد. اکنون وارد شوید.');
  };

  const openPasswordChange = () => {
    setLoginHint('');
    setModal('change-password');
  };

  // ورود یا ثبت‌نام موفق
  const handleAuthSuccess = (loggedInUser) => {
    setModal(null);
    setLoginHint('');
    setUser(loggedInUser);
  };

  // نمایش هنگام بررسی ورود
  if (checkingAuth) {
    return <><ScrollProgress /><AmbientParticles /><CursorGlow /><MagneticButtons /><div className="notice">در حال بررسی وضعیت ورود...</div></>;
  }

  // نمایش داشبورد کاربر واردشده
  if (user) {
    return (
      <>
        <ScrollProgress />
        <AmbientParticles />
        <CursorGlow />
        <MagneticButtons />
        <Dashboard
          theme={theme}
          onThemeChange={setTheme}
          onLogout={handleLogout}
          onChangePassword={openPasswordChange}
          user={user}
        />
        <Modal open={modal === 'change-password'} title="تغییر رمز عبور" onClose={close}>
          <PasswordChangeForm onComplete={handlePasswordChangeComplete} />
        </Modal>
      </>
    );
  }

  const open = {
    onRegister: () => setModal('register'),
    onTrack: () => setModal('track'),
  };

  return (
    <>
      <ScrollProgress />
      <AmbientParticles />
      <CursorGlow />
      <MagneticButtons />
      <a className="skip-link" href="#main">
        پرش به محتوای اصلی
      </a>

      <Header
        page={page}
        theme={theme}
        onThemeChange={setTheme}
        onLogin={() => setModal('login')}
      />

      <main id="main" key={path} className="page-transition" tabIndex={-1}>
        {page === 'about' ? (
          <AboutPage {...open} />
        ) : page === 'contact' ? (
          <ContactPage />
        ) : page === 'reset-password' ? (
          <PasswordResetForm
            token={new URLSearchParams(window.location.search).get('token')}
            email={new URLSearchParams(window.location.search).get('email')}
            onResetComplete={handlePasswordResetComplete}
            onBackToLogin={() => { navigate('/'); setModal('login'); }}
          />
        ) : (
          <HomePage {...open} />
        )}
      </main>

      {page === 'contact' ? null : <Footer />}

      <Modal
        open={modal === 'login'}
        title="ورود به سامانه"
        onClose={close}
      >
        <LoginForm hint={loginHint} onDone={handleAuthSuccess} />
      </Modal>

      <Modal
        open={modal === 'change-password'}
        title="تغییر رمز عبور"
        onClose={close}
      >
        <PasswordChangeForm onComplete={handlePasswordChangeComplete} />
      </Modal>

      <Modal
        open={modal === 'register'}
        title="ثبت‌ نام دانشجو"
        onClose={close}
      >
        <RegisterForm onDone={handleAuthSuccess} />
      </Modal>

      <Modal
        open={modal === 'track'}
        title="پیگیری پروپوزال"
        onClose={close}
      >
        <TrackForm />
      </Modal>
    </>
  );
}
