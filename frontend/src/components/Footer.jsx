import React from 'react';
import { ArrowUpLeft, ChevronLeft, ExternalLink, Globe2, MapPin, Phone } from 'lucide-react';
import logo from '../assets/logo.png';
import { UNIVERSITY } from '../data/content.js';
import { goToSection, navigate } from '../lib/router.js';

const QUICK_LINKS = [
  { label: 'خانه', href: '/' },
  { label: 'معرفی سامانه', href: '/about' },
  { label: 'راهنمای استفاده', href: '/#guide', section: 'guide' },
  { label: 'پرسش‌های متداول', href: '/#faq', section: 'faq' },
];

export default function Footer() {
  const year = new Intl.DateTimeFormat('fa-IR', { year: 'numeric' }).format(new Date());
  const handleInternalLink = (event, link) => {
    event.preventDefault();
    if (link.section && document.getElementById(link.section)) {
      document.getElementById(link.section).scrollIntoView({ behavior: 'smooth', block: 'start' });
      return;
    }
    if (link.section) goToSection(link.section);
    else navigate(link.href);
  };
  const backToTop = () => window.scrollTo({ top: 0, behavior: 'smooth' });

  return (
    <footer id="contact" className="footer site-footer">
      <div className="footer-container">
        <div className="footer-main">
          <section className="footer-brand-block" aria-label="درباره سامانه">
            <div className="footer-brand-heading">
              <span className="footer-logo-wrap"><img src={logo} alt={`نشان ${UNIVERSITY}`} /></span>
              <div>
                <span className="footer-brand-kicker">دانشکده ملی مهارت دختران سمنان</span>
                <h2>سامانه مدیریت پروپوزال</h2>
              </div>
            </div>
            <p>ثبت و پیگیری پروپوزال‌های دانشجویی، در یک مسیر روشن و منظم.</p>
            <span className="footer-campus-tag"><span /> دانشکده ملی مهارت دختران سمنان</span>
          </section>

          <nav className="footer-navigation" aria-label="پیوندهای دسترسی سریع">
            <h3>دسترسی سریع</h3>
            <ul className="footer-nav-list">
              {QUICK_LINKS.map((link) => (
                <li key={link.label}>
                  <a href={link.href} onClick={(event) => handleInternalLink(event, link)}>
                    <ChevronLeft size={15} /> {link.label}
                  </a>
                </li>
              ))}
              <li><a href="/contact" onClick={(event) => handleInternalLink(event, { href: '/contact' })}><ChevronLeft size={15} /> تماس با ما</a></li>
            </ul>
          </nav>

          <address className="footer-contact-card">
            <h3>راه‌های ارتباطی</h3>
            <a className="footer-contact-row" href="tel:+982333465490">
              <span className="footer-contact-icon"><Phone size={18} /></span>
              <span><small>شماره تماس</small><strong dir="ltr">۰۲۳۳ ۳۴۶ ۵۴۹۰</strong></span>
              <ArrowUpLeft className="footer-contact-arrow" size={16} />
            </a>
            <div className="footer-contact-row footer-address-row">
              <span className="footer-contact-icon"><MapPin size={18} /></span>
              <span><small>نشانی</small><strong>سمنان، میدان کوثر، دانشکده ملی مهارت دختران سمنان</strong></span>
            </div>
            <a className="footer-contact-row" href="https://semnan.tvu.ac.ir" target="_blank" rel="noreferrer">
              <span className="footer-contact-icon"><Globe2 size={18} /></span>
              <span><small>وب‌سایت</small><strong dir="ltr">semnan.tvu.ac.ir</strong></span>
              <ExternalLink className="footer-contact-arrow" size={15} />
            </a>
          </address>
        </div>

        <div className="footer-bottom">
          <p>© {year} {UNIVERSITY} · کلیه حقوق محفوظ است.</p>
          <button className="footer-top-button" type="button" onClick={backToTop}>بازگشت به بالا <ArrowUpLeft size={16} /></button>
        </div>
      </div>
    </footer>
  );
}
