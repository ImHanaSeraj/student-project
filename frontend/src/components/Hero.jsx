import React from 'react';
import { GraduationCap, PenLine, Search } from 'lucide-react';
import HeroIllustration from './HeroIllustration.jsx';

export default function Hero({ onRegister, onTrack }) {
  return (
    <section id="home" className="hero">
      <div className="container hero-grid">
        <div className="hero-text">
          <span className="chip"><GraduationCap size={18} /> سامانه دانشگاهی</span>
          <h1>
            سامانه مدیریت و پیگیری
            <span className="accent">تأییدیه پروپوزال دانشکده</span>
          </h1>
          <p className="lead">با این سامانه، فرآیند ثبت و بررسی پروپوزال خود را به‌صورت آنلاین و شفاف پیگیری کنید.</p>
          <div className="hero-cta">
            <button className="btn btn-primary btn-lg" onClick={onRegister}><PenLine size={20} /> ثبت درخواست</button>
            <button className="btn btn-outline btn-lg" onClick={onTrack}><Search size={20} /> پیگیری پروپوزال</button>
          </div>
        </div>
        <div className="hero-visual" aria-hidden="false">
          <div className="building" aria-hidden="true" />
          <HeroIllustration />
        </div>
      </div>
    </section>
  );
}
