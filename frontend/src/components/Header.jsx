import React, { useEffect, useState } from 'react';
import { Menu, UserRound, X } from 'lucide-react';
import logo from '../assets/logo.png';
import ThemeToggle from './ThemeToggle.jsx';
import { NAV_ITEMS, UNIVERSITY } from '../data/content.js';
import { goToSection, navigate } from '../lib/router.js';

export default function Header({ page, theme, onThemeChange, onLogin }) {
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState('home');

  useEffect(() => {
    if (page !== 'home') return undefined;
    setActive('home');
    const els = NAV_ITEMS.map((n) => document.getElementById(n.id)).filter(Boolean);
    const io = new IntersectionObserver(
      (entries) => entries.forEach((e) => e.isIntersecting && setActive(e.target.id)),
      { rootMargin: '-40% 0px -55% 0px' },
    );
    els.forEach((el) => io.observe(el));
    return () => io.disconnect();
  }, [page]);

  const current = page === 'about' ? 'about' : active;

  const go = (n) => (e) => {
    e.preventDefault();
    setOpen(false);
    if (n.to) navigate(n.to);
    else if (page === 'about' && document.getElementById(n.id)) {
      document.getElementById(n.id).scrollIntoView({ behavior: 'smooth', block: 'start' });
    } else goToSection(n.id);
  };

  return (
    <header className={`header ${page === 'about' ? 'about-header' : ''}`}>
      <div className="container header-inner">
        <a className="brand" href="/" onClick={go({ id: 'home' })}>
          <span className="brand-logo"><img src={logo} alt={`لوگوی ${UNIVERSITY}`} /></span>
          <span className="brand-name">{UNIVERSITY}</span>
        </a>

        <nav className={`nav ${open ? 'open' : ''}`} aria-label="منوی اصلی">
          {NAV_ITEMS.map((n) => (
            <a key={n.id} href={n.to ?? `/#${n.id}`} className={current === n.id ? 'active' : ''} aria-current={current === n.id ? 'page' : undefined} onClick={go(n)}>
              {n.label}
            </a>
          ))}
          <button className="btn btn-primary nav-login-mobile" onClick={() => { setOpen(false); onLogin(); }}>
            <UserRound size={18} /> ورود به سامانه
          </button>
        </nav>

        <div className="header-actions">
          <button className="btn btn-primary header-login" onClick={onLogin}>
            <UserRound size={18} /> ورود به سامانه
          </button>
          <ThemeToggle theme={theme} onChange={onThemeChange} />
          <button className="icon-btn menu-btn" onClick={() => setOpen((o) => !o)} aria-label="منو" aria-expanded={open}>
            {open ? <X size={22} /> : <Menu size={22} />}
          </button>
        </div>
      </div>
    </header>
  );
}
