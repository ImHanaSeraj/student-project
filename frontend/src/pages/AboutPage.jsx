import React from 'react';
import { ChevronLeft, CircleCheck } from 'lucide-react';
import AboutIllustration from '../components/AboutIllustration.jsx';
import WhyIllustration from '../components/WhyIllustration.jsx';
import { ABOUT_FEATURES, ABOUT_STEPS, WHY_POINTS } from '../data/content.js';

function Wave() {
  return (
    <svg className="about-wave" viewBox="0 0 1440 120" preserveAspectRatio="none" aria-hidden="true">
      <path d="M0 70 C 240 10 420 20 700 62 C 980 104 1180 90 1440 30 V120 H0 Z" fill="#2fbf90" opacity="0.35" />
      <path d="M0 90 C 260 40 480 50 740 84 C 1000 118 1200 104 1440 56 V120 H0 Z" fill="var(--bg)" />
    </svg>
  );
}

export default function AboutPage() {
  return (
    <div className="about">
      <section className="about-hero" aria-labelledby="about-title">
        <div className="container about-hero-grid">
          <div className="about-hero-text">
            <span className="chip about-chip">معرفی سامانه</span>
            <h1 id="about-title">
              سامانه مدیریت و پیگیری
              <span className="accent">تأییدیه پروپوزال دانشکده</span>
            </h1>
            <p>
              سامانه مدیریت و پیگیری تأییدیه پروپوزال، بستری هوشمند برای ثبت، بررسی و پیگیری وضعیت پروپوزال‌های
              دانشجویان است. این سامانه با هدف تسهیل فرآیند اداری و افزایش شفافیت در روند بررسی طراحی شده است.
            </p>
          </div>
          <div className="about-hero-visual">
            <AboutIllustration />
          </div>
        </div>
        <Wave />
      </section>

      <section className="about-section" aria-labelledby="about-features">
        <div className="container">
          <h2 id="about-features" className="about-title"><span>قابلیت‌های سامانه</span></h2>
          <ul className="about-features">
            {ABOUT_FEATURES.map(({ icon: Icon, title, text }) => (
              <li key={title} className="about-feature">
                <span className="about-feature-icon"><Icon size={28} /></span>
                <div>
                  <h3>{title}</h3>
                  <p>{text}</p>
                </div>
              </li>
            ))}
          </ul>
        </div>
      </section>

      <section className="about-section" aria-labelledby="about-steps">
        <div className="container">
          <h2 id="about-steps" className="about-title"><span>مراحل ثبت تا تأیید پروپوزال</span></h2>
          <ol className="about-steps">
            {ABOUT_STEPS.map(({ icon: Icon, title, by }, i) => (
              <React.Fragment key={`${title}-${by}`}>
                <li className="about-step">
                  <span className="about-step-node"><Icon size={30} /></span>
                  <span className="about-step-label">
                    {title}
                    {by && <small>{by}</small>}
                  </span>
                </li>
                {i < ABOUT_STEPS.length - 1 && (
                  <li className="about-step-link" aria-hidden="true"><ChevronLeft size={22} /></li>
                )}
              </React.Fragment>
            ))}
          </ol>
        </div>
      </section>

      <section className="container about-why-wrap" aria-labelledby="about-why">
        <div className="about-why">
          <div className="about-why-text">
            <h2 id="about-why">چرا از این سامانه استفاده کنیم؟</h2>
            <p>
              این سامانه با بهره‌گیری از فناوری‌های نوین، فرآیند تأیید پروپوزال را سریع‌تر، شفاف‌تر و مطمئن‌تر
              می‌کند و به شما کمک می‌کند در هر مرحله، از وضعیت درخواست خود مطلع باشید.
            </p>
            <ul className="about-why-points">
              {WHY_POINTS.map((p) => (
                <li key={p}><CircleCheck size={22} /> {p}</li>
              ))}
            </ul>
          </div>
          <WhyIllustration />
        </div>
      </section>
    </div>
  );
}
