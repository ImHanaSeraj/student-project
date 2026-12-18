import React from 'react';
import { GraduationCap, PenLine, Search } from 'lucide-react';
import heroArt from '../assets/home-hero-neon.png';
import '../styles/hero-geometry.css';

export default function Hero({ onRegister, onTrack }) {
  return (
    <section id="home" className="hero">
      <div className="hero-photo" aria-hidden="true">
        <img src={heroArt} alt="" />
      </div>
      <div className="container hero-grid">
        <div className="hero-text">
          <div className="hero-geometry" aria-hidden="true">
            <div className="geometry-orbit-path" />
            <div className="geometry-float geometry-cube-position">
              <div className="geometry-cube">
                <span className="geometry-face geometry-face-front" />
                <span className="geometry-face geometry-face-back" />
                <span className="geometry-face geometry-face-right" />
                <span className="geometry-face geometry-face-left" />
                <span className="geometry-face geometry-face-top" />
                <span className="geometry-face geometry-face-bottom" />
              </div>
            </div>
            <div className="geometry-float geometry-sphere-position"><span className="geometry-sphere" /></div>
            <div className="geometry-float geometry-ring-position"><span className="geometry-ring" /></div>
            <div className="geometry-float geometry-gem-position"><span className="geometry-gem" /></div>
          </div>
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
      </div>
    </section>
  );
}
