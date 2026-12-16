import React from 'react';
import { ChevronLeft, Mail, MapPin, Phone } from 'lucide-react';
import logo from '../assets/logo.png';
import { NAV_ITEMS, UNIVERSITY } from '../data/content.js';
import { goToSection } from '../lib/router.js';
import { InstagramIcon, LinkedinIcon, TelegramIcon } from './SocialIcons.jsx';

const USEFUL = ['guide', 'faq', 'contact'];

export default function Footer() {
  const go = (id) => (e) => {
    e.preventDefault();
    if (id === 'contact') document.getElementById('contact')?.scrollIntoView({ behavior: 'smooth' });
    else goToSection(id);
  };
  const year = new Intl.DateTimeFormat('fa-IR', { year: 'numeric' }).format(new Date());

  return (
    <footer id="contact" className="footer">
      <div className="container footer-grid">
        <div className="footer-about">
          <p>سامانه مدیریت و پیگیری تأییدیه پروپوزال دانشکده با هدف تسهیل فرآیند بررسی پروپوزال‌ها طراحی شده است.</p>
          <ul className="social" aria-label="شبکه‌های اجتماعی">
            <li><a href="#" aria-label="تلگرام"><TelegramIcon /></a></li>
            <li><a href="#" aria-label="اینستاگرام"><InstagramIcon /></a></li>
            <li><a href="#" aria-label="لینکدین"><LinkedinIcon /></a></li>
          </ul>
        </div>
        <div>
          <h4>ارتباط با ما</h4>
          <ul className="contact-list">
            <li><Mail size={18} /> <span dir="ltr">info@example.ac.ir</span></li>
            <li><Phone size={18} /> <span dir="ltr">۰۲۱-۰۰۰۰۰۰۰۰</span></li>
            <li><MapPin size={18} /> تهران، {UNIVERSITY}</li>
          </ul>
        </div>
        <div>
          <h4>لینک‌های مفید</h4>
          <ul className="useful-links">
            {NAV_ITEMS.filter((n) => USEFUL.includes(n.id)).map((n) => (
              <li key={n.id}>
                <a href={`/#${n.id}`} onClick={go(n.id)}><ChevronLeft size={14} /> {n.label}</a>
              </li>
            ))}
          </ul>
        </div>
        <div className="footer-brand">
          <span className="brand-logo"><img src={logo} alt={`لوگوی ${UNIVERSITY}`} /></span>
          <strong>{UNIVERSITY}</strong>
        </div>
      </div>
      <div className="container copyright">© {year} - کلیه حقوق مادی و معنوی متعلق به {UNIVERSITY} است.</div>
    </footer>
  );
}
