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
import useTheme from './hooks/useTheme.js';
import { useLocation } from './lib/router.js';

import { getCurrentUser, logout } from './services/api.js';

export default function App() {
  const { theme, setTheme } = useTheme();
  const { path, hash } = useLocation();

  const [modal, setModal] = useState(null);
  const [user, setUser] = useState(null);
  const [checkingAuth, setCheckingAuth] = useState(true);

  const close = useCallback(() => setModal(null), []);

  useEffect(() => {
    const clearExpiredSession = () => setUser(null);
    window.addEventListener('student-project:auth-expired', clearExpiredSession);
    return () => window.removeEventListener('student-project:auth-expired', clearExpiredSession);
  }, []);

  const page =
    path === '/about'
      ? 'about'
      : path === '/contact'
        ? 'contact'
        : 'home';

  // بررسی وضعیت ورود کاربر هنگام بارگذاری برنامه
  useEffect(() => {
    let isMounted = true;

    const checkLogin = async () => {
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

    const tiltResetTimers = new WeakMap();
    const observer = new IntersectionObserver((entries) => {
      entries.forEach(({ isIntersecting, target }) => {
        if (!isIntersecting) return;
        target.classList.add(target.classList.contains('card-reveal-ready') ? 'card-reveal-entered' : 'section-reveal-entered');
        observer.unobserve(target);
      });
    }, { threshold: 0.08, rootMargin: '0px 0px -40px 0px' });

    const enableCardTilt = (card) => {
      if (card.classList.contains('card-tilt-enabled')) return;
      card.classList.add('card-tilt-enabled');
      card.parentElement?.classList.add('card-tilt-perspective');
      const originalTransition = card.style.transition;
      const originalRotate = card.style.rotate;

      const handlePointerMove = (event) => {
        if (!['mouse', 'pen'].includes(event.pointerType)) return;
        const pendingReset = tiltResetTimers.get(card);
        if (pendingReset) window.clearTimeout(pendingReset);
        card.style.transition = originalTransition;
        const rect = card.getBoundingClientRect();
        if (!rect.width || !rect.height) return;
        const x = ((event.clientX - rect.left) / rect.width) * 2 - 1;
        const y = ((event.clientY - rect.top) / rect.height) * 2 - 1;
        const axisX = y;
        const axisY = -x;
        const axisLength = Math.hypot(axisX, axisY);
        if (axisLength < .04) {
          card.style.rotate = 'none';
          return;
        }
        const angle = Math.min(axisLength * 4.2, 6);
        card.style.rotate = `${axisX / axisLength} ${axisY / axisLength} 0 ${angle}deg`;
      };

      const handlePointerLeave = (event) => {
        if (event.pointerType === 'touch') return;
        card.style.transition = `${originalTransition ? `${originalTransition}, ` : ''}rotate 220ms ease-out`;
        card.style.rotate = originalRotate || 'none';
        const timer = window.setTimeout(() => {
          card.style.transition = originalTransition;
          tiltResetTimers.delete(card);
        }, 230);
        tiltResetTimers.set(card, timer);
      };

      card.addEventListener('pointermove', handlePointerMove, { passive: true });
      card.addEventListener('pointerleave', handlePointerLeave, { passive: true });
    };

    const markRevealTarget = (element) => {
      const isCard = isVisualCard(element);
      if (isCard) enableCardTilt(element);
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
    try {
      await logout();
    } finally {
      setUser(null);
      setModal(null);
    }
  };

  // ورود یا ثبت‌نام موفق
  const handleAuthSuccess = (loggedInUser) => {
    setModal(null);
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
          user={user}
        />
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
        <LoginForm onDone={handleAuthSuccess} />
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
