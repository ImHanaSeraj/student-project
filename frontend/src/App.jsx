import React, { useCallback, useEffect, useState } from 'react';
import Header from './components/Header.jsx';
import Footer from './components/Footer.jsx';
import Modal from './components/Modal.jsx';
import LoginForm from './components/LoginForm.jsx';
import TrackForm from './components/TrackForm.jsx';
import HomePage from './pages/HomePage.jsx';
import AboutPage from './pages/AboutPage.jsx';
import ContactPage from './pages/ContactPage.jsx';
import Dashboard from './components/Dashboard.jsx';
import useTheme from './hooks/useTheme.js';
import { useLocation } from './lib/router.js';

export default function App() {
  const { theme, setTheme } = useTheme();
  const { path, hash } = useLocation();
  const [modal, setModal] = useState(null);
  const [signedIn, setSignedIn] = useState(false);
  const close = useCallback(() => setModal(null), []);
  const page = path === '/about' ? 'about' : path === '/contact' ? 'contact' : 'home';

  useEffect(() => {
    if (signedIn) return;
    const el = hash ? document.getElementById(hash.slice(1)) : null;
    if (el) el.scrollIntoView({ block: 'start' });
    else window.scrollTo({ top: 0, behavior: 'instant' });
  }, [path, hash, signedIn]);

  if (signedIn) {
    return <Dashboard theme={theme} onThemeChange={setTheme} onLogout={() => setSignedIn(false)} />;
  }

  const open = { onRegister: () => setModal('register'), onTrack: () => setModal('track') };

  return (
    <>
      <a className="skip-link" href="#main">پرش به محتوای اصلی</a>
      <Header page={page} theme={theme} onThemeChange={setTheme} onLogin={() => setModal('login')} />
      <main id="main" tabIndex={-1}>
        {page === 'about' ? <AboutPage {...open} /> : page === 'contact' ? <ContactPage /> : <HomePage {...open} />}
      </main>
      {page === 'contact' ? null : <Footer />}
      <Modal open={modal === 'login'} title="ورود به سامانه" onClose={close}>
        <LoginForm onDone={() => { close(); setSignedIn(true); }} />
      </Modal>
      <Modal open={modal === 'register'} title="ثبت درخواست" onClose={close}>
        <LoginForm hint="برای ثبت درخواست ابتدا وارد سامانه شوید." onDone={() => { close(); setSignedIn(true); }} />
      </Modal>
      <Modal open={modal === 'track'} title="پیگیری پروپوزال" onClose={close}>
        <TrackForm />
      </Modal>
    </>
  );
}
