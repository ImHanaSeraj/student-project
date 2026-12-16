import React, { useState } from 'react';
import {
  CheckCircle2,
  Clock3,
  Headset,
  Mail,
  MapPin,
  MessageCircle,
  Phone,
  Send,
  Sparkles,
  UserRound,
} from 'lucide-react';
import { UNIVERSITY } from '../data/content.js';
import { InstagramIcon, LinkedinIcon, TelegramIcon } from '../components/SocialIcons.jsx';
import contactHeroArt from '../assets/contact-hero-wide.png';

const CONTACT_DETAILS = [
  { icon: MapPin, title: 'آدرس دفتر', lines: ['تهران', UNIVERSITY], className: 'address' },
  { icon: Mail, title: 'ایمیل پشتیبانی', lines: ['info@example.ac.ir'], className: 'email', dir: 'ltr' },
  { icon: Clock3, title: 'ساعات پاسخگویی', lines: ['شنبه تا پنجشنبه', '۸ صبح تا ۸ شب'], className: 'hours' },
  { icon: Phone, title: 'شماره تماس', lines: ['۰۲۱-۰۰۰۰۰۰۰۰'], className: 'phone', dir: 'ltr' },
];

export default function ContactPage() {
  const [notice, setNotice] = useState('');

  const submitMessage = (event) => {
    event.preventDefault();
    setNotice('این فرم در نسخهٔ نمایشی ارسال نمی‌شود؛ برای ارتباط مستقیم از ایمیل پشتیبانی استفاده کنید.');
  };

  return (
    <div className="contact-reference">
      <section className="contact-hero" aria-labelledby="contact-title">
        <img className="contact-hero-art" src={contactHeroArt} alt="رایانه و هدست پشتیبانی با نشانه‌های ارتباطی نئونی" />
        <div className="contact-hero-shade" aria-hidden="true" />
        <div className="contact-hero-inner">
          <div className="contact-hero-copy">
            <span className="contact-eyebrow"><Sparkles size={17} /> پشتیبانی دانشکده ملی مهارت</span>
            <h1 id="contact-title">با ما در <span>ارتباط باشید</span></h1>
            <p>هر پرسش، پیشنهاد یا مشکلی دارید، از راه‌های ارتباطی زیر با ما در تماس باشید.</p>
            <div className="contact-title-flourish" aria-hidden="true"><i /><i /></div>
          </div>
        </div>
      </section>

      <div className="contact-main">
        <div className="contact-panels">
          <section className="contact-panel contact-info-panel" aria-labelledby="contact-info-title">
            <header className="contact-panel-heading">
              <h2 id="contact-info-title">اطلاعات تماس</h2>
              <Headset size={24} aria-hidden="true" />
            </header>
            <div className="contact-detail-grid">
              {CONTACT_DETAILS.map(({ icon: Icon, title, lines, className, dir }) => (
                <article className={`contact-detail-card ${className}`} key={title}>
                  <span className="contact-detail-icon"><Icon size={34} strokeWidth={1.8} /></span>
                  <div className="contact-detail-copy">
                    <h3>{title}</h3>
                    {lines.map((line) => <p dir={dir} key={line}>{line}</p>)}
                  </div>
                </article>
              ))}
            </div>
          </section>

          <section className="contact-panel contact-form-panel" aria-labelledby="contact-form-title">
            <header className="contact-panel-heading">
              <h2 id="contact-form-title">فرم تماس با ما</h2>
              <MessageCircle size={24} aria-hidden="true" />
            </header>
            <form className="contact-form" onSubmit={submitMessage}>
              <label className="contact-field">
                <span>نام و نام خانوادگی <b aria-hidden="true">*</b></span>
                <span className="contact-input-wrap"><UserRound size={19} /><input name="name" required autoComplete="name" placeholder="نام شما" /></span>
              </label>
              <label className="contact-field">
                <span>ایمیل شما <b aria-hidden="true">*</b></span>
                <span className="contact-input-wrap"><Mail size={19} /><input name="email" type="email" required autoComplete="email" dir="ltr" placeholder="name@example.com" /></span>
              </label>
              <label className="contact-field full">
                <span>موضوع پیام <b aria-hidden="true">*</b></span>
                <span className="contact-input-wrap select-wrap"><MessageCircle size={19} /><select name="subject" required defaultValue=""><option value="" disabled>موضوع پیام را انتخاب کنید</option><option>پشتیبانی سامانه</option><option>پیگیری پروپوزال</option><option>پیشنهاد یا انتقاد</option><option>سایر موارد</option></select></span>
              </label>
              <label className="contact-field full">
                <span>پیام شما <b aria-hidden="true">*</b></span>
                <span className="contact-input-wrap textarea-wrap"><MessageCircle size={19} /><textarea name="message" required rows="3" placeholder="پیام خود را اینجا بنویسید ..." /></span>
              </label>
              <div className="contact-form-actions">
                <button type="submit" className="contact-submit"><span>ارسال پیام</span><Send size={19} /></button>
              </div>
              <p className="contact-form-notice" aria-live="polite">{notice || 'برای پاسخ‌گویی سریع‌تر، ایمیل خود را با دقت وارد کنید.'}</p>
            </form>
          </section>
        </div>

        <section className="contact-signoff" aria-label="راه‌های دیگر ارتباط">
          <div className="contact-social-block">
            <h2>ما را در شبکه‌های اجتماعی دنبال کنید</h2>
            <div className="contact-social-links">
              <a href="mailto:info@example.ac.ir" aria-label="ایمیل"><Mail size={20} /></a>
              <a href="https://t.me/" aria-label="تلگرام"><TelegramIcon /></a>
              <a href="https://instagram.com/" aria-label="اینستاگرام"><InstagramIcon /></a>
              <a href="https://linkedin.com/" aria-label="لینکدین"><LinkedinIcon /></a>
            </div>
          </div>
          <div className="contact-signoff-quote">
            <span aria-hidden="true">“</span>
            <div><strong>ما همیشه در کنار شما هستیم</strong><small>با آرزوی موفقیت، {UNIVERSITY}</small></div>
            <CheckCircle2 size={28} aria-hidden="true" />
          </div>
        </section>
      </div>
    </div>
  );
}
