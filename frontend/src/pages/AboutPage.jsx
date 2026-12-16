import React, { useState } from 'react';
import { BookOpen, ChevronDown, ChevronLeft, CircleHelp, GraduationCap, PenLine, Search } from 'lucide-react';
import { ABOUT_FEATURES, ABOUT_STEPS, FAQ } from '../data/content.js';
import heroArtwork from '../assets/about-hero-art.png';
import guideArtwork from '../assets/about-guide-art.jpg';

const GUIDE_STEPS = [
  'ابتدا به سامانه وارد شوید.',
  'درخواست پروپوزال خود را ثبت کنید.',
  'وضعیت درخواست را از داشبورد پیگیری نمایید.',
];

export default function AboutPage({ onRegister, onTrack }) {
  const [openFaq, setOpenFaq] = useState(-1);

  return (
    <div className="about-reference">
      <section className="about-ref-hero" aria-labelledby="about-title">
        <img className="about-ref-hero-image" src={heroArtwork} alt="ساختمان دانشگاه، کتاب‌ها و برگه تأیید پروپوزال" />
        <div className="about-ref-container about-ref-hero-grid">
          <div className="about-ref-hero-copy">
            <span className="about-ref-chip"><GraduationCap size={18} /> سامانه دانشگاهی</span>
            <h1 id="about-title">
              سامانه مدیریت و پیگیری
              <span>تأییدیه پروپوزال دانشکده</span>
            </h1>
            <p>با این سامانه، به‌راحتی پروپوزال خود را ثبت کرده و وضعیت بررسی آن را پیگیری کنید.</p>
            <div className="about-ref-actions">
              <button className="about-ref-button primary" onClick={onRegister}><PenLine size={19} /> ثبت درخواست</button>
              <button className="about-ref-button outline" onClick={onTrack}><Search size={19} /> پیگیری پروپوزال</button>
            </div>
          </div>
        </div>
      </section>

      <section className="about-ref-features" aria-label="قابلیت‌های سامانه">
        <div className="about-ref-container">
          <ul className="about-ref-feature-grid">
            {ABOUT_FEATURES.map(({ icon: Icon, title, text }) => (
              <li className="about-ref-feature" key={title}>
                <span className="about-ref-feature-icon"><Icon size={28} /></span>
                <div><h2>{title}</h2><p>{text}</p></div>
              </li>
            ))}
          </ul>
        </div>
      </section>

      <section className="about-ref-process" aria-labelledby="about-process-title">
        <div className="about-ref-container">
          <h2 className="about-ref-section-title" id="about-process-title">مراحل ثبت تا تأیید پروپوزال</h2>
          <ol className="about-ref-steps">
            {ABOUT_STEPS.map(({ icon: Icon, title, by }, index) => (
              <React.Fragment key={`${title}-${by}`}>
                <li className="about-ref-step">
                  <div className="about-ref-step-icon">
                    <span>{(index + 1).toLocaleString('fa-IR')}</span>
                    <Icon size={30} />
                  </div>
                  <strong>{title}</strong>
                  {by && <small>{by}</small>}
                </li>
                {index < ABOUT_STEPS.length - 1 && <li className="about-ref-step-connector" aria-hidden="true"><ChevronLeft size={19} /></li>}
              </React.Fragment>
            ))}
          </ol>
        </div>
      </section>

      <section className="about-ref-panels" aria-label="راهنما و پرسش‌های متداول">
        <div className="about-ref-container about-ref-panel-grid">
          <section className="about-ref-panel about-ref-faq" id="faq" aria-labelledby="about-faq-title">
            <header className="about-ref-panel-heading"><h2 id="about-faq-title">پرسش‌های متداول</h2><CircleHelp size={24} /></header>
            <div className="about-ref-faq-list">
              {FAQ.map(({ q, a }, index) => {
                const isOpen = openFaq === index;
                return (
                  <div className={`about-ref-faq-item ${isOpen ? 'expanded' : ''}`} key={q}>
                    <button aria-expanded={isOpen} onClick={() => setOpenFaq(isOpen ? -1 : index)}>
                      <ChevronDown size={17} /> <span>{q}</span>
                    </button>
                    {isOpen && <p>{a}</p>}
                  </div>
                );
              })}
            </div>
            <a className="about-ref-more" href="/#faq">مشاهده همه سوالات <ChevronLeft size={16} /></a>
          </section>

          <section className="about-ref-panel about-ref-guide" id="guide" aria-labelledby="about-guide-title">
            <header className="about-ref-panel-heading"><h2 id="about-guide-title">راهنمای استفاده از سامانه</h2><BookOpen size={24} /></header>
            <div className="about-ref-guide-body">
              <img className="about-ref-guide-art" src={guideArtwork} alt="نمایی از راهنمای سامانه روی لپ‌تاپ" />
              <div className="about-ref-guide-copy">
                <p>برای استفاده بهینه از سامانه، مراحل زیر را دنبال کنید:</p>
                <ol>
                  {GUIDE_STEPS.map((step, index) => <li key={step}><span>{(index + 1).toLocaleString('fa-IR')}</span>{step}</li>)}
                </ol>
                <a className="about-ref-more" href="/#guide"><ChevronLeft size={16} /> مشاهده راهنما</a>
              </div>
            </div>
          </section>
        </div>
      </section>
    </div>
  );
}
