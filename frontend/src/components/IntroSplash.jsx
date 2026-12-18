import { useEffect, useRef, useState } from 'react';
import logo from '../assets/logo.png';
import '../styles/intro-splash.css';

const INTRO_KEY = 'student-project-intro-seen';

export default function IntroSplash() {
  const [visible, setVisible] = useState(false);
  const [closing, setClosing] = useState(false);
  const closingRef = useRef(false);
  const hasShownRef = useRef(false);
  const autoCloseTimer = useRef(0);
  const finishTimer = useRef(0);

  const dismiss = () => {
    if (closingRef.current) return;
    closingRef.current = true;
    setClosing(true);
    finishTimer.current = window.setTimeout(() => setVisible(false), 360);
  };

  useEffect(() => {
    if (!hasShownRef.current) {
      try {
        if (window.sessionStorage.getItem(INTRO_KEY)) return undefined;
        window.sessionStorage.setItem(INTRO_KEY, '1');
      } catch {
        // Intro still runs if browser storage is unavailable.
      }
      hasShownRef.current = true;
      setVisible(true);
    }

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    autoCloseTimer.current = window.setTimeout(dismiss, reducedMotion ? 420 : 1450);

    return () => {
      window.clearTimeout(autoCloseTimer.current);
      window.clearTimeout(finishTimer.current);
    };
  }, []);

  useEffect(() => {
    if (!visible) return undefined;
    const handleKeyDown = (event) => {
      if (event.key === 'Escape' || event.key === 'Enter' || event.key === ' ') dismiss();
    };
    window.addEventListener('keydown', handleKeyDown);
    return () => window.removeEventListener('keydown', handleKeyDown);
  }, [visible]);

  if (!visible) return null;

  return (
    <div className={`system-intro${closing ? ' system-intro-exiting' : ''}`} role="dialog" aria-modal="true" aria-label="معرفی سامانه">
      <div className="system-intro-glow" aria-hidden="true" />
      <div className="system-intro-orbit system-intro-orbit-one" aria-hidden="true" />
      <div className="system-intro-orbit system-intro-orbit-two" aria-hidden="true" />
      <div className="system-intro-content">
        <div className="system-intro-logo-wrap">
          <span className="system-intro-logo-halo" aria-hidden="true" />
          <img className="system-intro-logo" src={logo} alt="نشان دانشگاه ملی مهارت" />
        </div>
        <span className="system-intro-eyebrow">دانشگاه ملی مهارت</span>
        <h1>سامانه مدیریت پروپوزال</h1>
        <p>ثبت، بررسی و پیگیری پروژه‌های دانشجویی</p>
        <span className="system-intro-progress" aria-hidden="true"><i /></span>
      </div>
      <button className="system-intro-skip" type="button" onClick={dismiss}>ورود به سامانه <span aria-hidden="true">←</span></button>
    </div>
  );
}
