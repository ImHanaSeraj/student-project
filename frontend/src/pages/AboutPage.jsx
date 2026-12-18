import React, { useId, useMemo, useState } from 'react';
import {
  BookOpen,
  CheckCircle2,
  ChevronDown,
  ChevronLeft,
  CircleHelp,
  Download,
  FileText,
  GraduationCap,
  Search,
  Send,
  Sparkles,
  UserRound,
  Users,
} from 'lucide-react';
import { ABOUT_FEATURES, FAQ } from '../data/content.js';
import aboutArtwork from '../assets/about-hero-banner.png';
import guideHeroArtwork from '../assets/guide-hero-art.png';
import guideStepArtwork from '../assets/guide-step-art.jpg';
import guideSupportArtwork from '../assets/guide-support-art.jpg';
import studentGuideArtwork from '../assets/guide-role-student.jpg';
import supervisorGuideArtwork from '../assets/guide-role-supervisor.jpg';
import managerGuideArtwork from '../assets/guide-role-manager.jpg';
import campusArtwork from '../assets/guide-campus-art.jpg';

const GUIDE_ROLES = [
  { title: 'دانشجو', description: 'ارسال، پیگیری و ویرایش پروپوزال', image: studentGuideArtwork, tone: 'student', icon: GraduationCap },
  { title: 'استاد راهنما', description: 'بررسی و تأیید پروپوزال‌ها', image: supervisorGuideArtwork, tone: 'supervisor', icon: UserRound },
  { title: 'مدیر گروه', description: 'مدیریت و بررسی پروپوزال‌ها و تنظیمات گروه', image: managerGuideArtwork, tone: 'manager', icon: Users },
];

const GUIDE_STEPS = [
  { icon: Download, title: 'دریافت قالب پروپوزال', detail: 'قالب آماده را از سامانه دریافت کنید.' },
  { icon: FileText, title: 'تکمیل و بارگذاری', detail: 'فرم و فایل تکمیل‌شده را ثبت کنید.' },
  { icon: Send, title: 'ارسال به استاد راهنما', detail: 'درخواست برای بررسی ارسال می‌شود.' },
  { icon: CheckCircle2, title: 'پیگیری و مشاهده نتیجه', detail: 'وضعیت و نتیجه را در داشبورد ببینید.' },
];

export default function AboutPage({ onRegister, onTrack }) {
  const [openFaq, setOpenFaq] = useState(-1);
  const accordionId = useId().replace(/:/g, '');
  const [search, setSearch] = useState('');
  const visibleFaq = useMemo(() => {
    const query = search.trim().toLocaleLowerCase();
    if (!query) return FAQ;
    return FAQ.filter(({ q, a }) => `${q} ${a}`.toLocaleLowerCase().includes(query));
  }, [search]);

  const jumpToGuide = () => document.getElementById('guide-steps')?.scrollIntoView({ behavior: 'smooth', block: 'start' });

  return (
    <div className="about-reference">
      <section className="about-ref-hero" aria-labelledby="about-title">
        <img className="about-ref-hero-image" src={aboutArtwork} alt="ساختمان دانشگاه، کتاب‌ها و برگه تأیید پروپوزال" />
        <div className="about-ref-container about-ref-hero-grid">
          <div className="about-ref-hero-copy">
            <span className="about-ref-chip"><GraduationCap size={18} /> سامانه دانشگاهی</span>
            <h1 id="about-title">
              سامانه مدیریت و پیگیری
              <span>تأییدیه پروپوزال دانشکده</span>
            </h1>
            <p>با این سامانه، به‌راحتی پروپوزال خود را ثبت کرده و وضعیت بررسی آن را پیگیری کنید.</p>
            <div className="about-ref-actions">
              <button className="about-ref-button primary" onClick={onRegister}><FileText size={19} /> ثبت درخواست</button>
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

      <section className="about-guide-reference" id="guide" aria-labelledby="guide-reference-title">
        <div className="about-guide-container">
          <div className="about-guide-hero">
            <img src={guideHeroArtwork} alt="کتاب‌ها و کلاه فارغ‌التحصیلی، همراه با نشانه‌های راهنما" />
            <div className="about-guide-hero-copy">
              <h2 id="guide-reference-title">همراه شما در تمام مراحل</h2>
              <p>راهنمای گام‌به‌گام و پاسخ به پرسش‌های شما همیشه در دسترس است.</p>
              <form className="about-guide-search" onSubmit={(event) => event.preventDefault()}>
                <Search size={21} aria-hidden="true" />
                <input aria-label="جستجو در راهنماها" value={search} onChange={(event) => setSearch(event.target.value)} placeholder="جستجو در راهنماها ..." />
                <button type="submit">جستجو</button>
              </form>
            </div>
          </div>

          <section className="about-guide-roles" aria-labelledby="guide-roles-title">
            <h2 className="about-guide-heading" id="guide-roles-title"><Sparkles size={20} /> راهنمای مخصوص شما</h2>
            <div className="about-guide-role-grid">
              {GUIDE_ROLES.map(({ title, description, image, tone, icon: Icon }) => (
                <article className={`about-guide-role ${tone}`} key={title}>
                  <img src={image} alt="" />
                  <div className="about-guide-role-copy">
                    <h3><Icon size={25} /> {title}</h3>
                    <p>{description}</p>
                    <button onClick={jumpToGuide}>مشاهده راهنما <ChevronLeft size={15} /></button>
                  </div>
                </article>
              ))}
            </div>
          </section>

          <section className="about-guide-tutorial" id="guide-steps" aria-labelledby="guide-tutorial-title">
            <header className="about-guide-tutorial-heading">
              <div><h2 id="guide-tutorial-title">آموزش مرحله‌به‌مرحله</h2><p>برای انجام هر مرحله، روی آن کلیک کنید و راهنمای مربوطه را مشاهده نمایید.</p></div>
              <BookOpen size={23} />
            </header>
            <div className="about-guide-tutorial-body">
              <img className="about-guide-step-art" src={guideStepArtwork} alt="راهنمای پروپوزال روی لپ‌تاپ" />
              <ol className="about-guide-step-grid">
                {GUIDE_STEPS.map(({ icon: Icon, title, detail }, index) => (
                  <li key={title}>
                    <span className="about-guide-step-number">{(index + 1).toLocaleString('fa-IR')}</span>
                    <Icon className="about-guide-step-icon" size={34} />
                    <h3>{title}</h3>
                    <p>{detail}</p>
                  </li>
                ))}
              </ol>
            </div>
          </section>

          <div className="about-guide-help-grid">
            <section className="about-guide-faq" id="faq" aria-labelledby="guide-faq-title">
              <header className="about-guide-panel-heading"><h2 id="guide-faq-title">سوالات پرتکرار</h2><CircleHelp size={22} /></header>
              <div className="about-guide-faq-list">
                {visibleFaq.length ? visibleFaq.map(({ q, a }) => {
                  const index = FAQ.findIndex((item) => item.q === q);
                  const expanded = openFaq === index;
                  return (
                    <div className={`about-guide-faq-item ${expanded ? 'expanded' : ''}`} key={q}>
                      <button aria-expanded={expanded} aria-controls={`${accordionId}-guide-answer-${index}`} onClick={() => setOpenFaq(expanded ? -1 : index)}>
                        <ChevronDown size={16} /><span>{q}</span>
                      </button>
                      <div className="about-guide-faq-answer" id={`${accordionId}-guide-answer-${index}`} aria-hidden={!expanded} inert={!expanded}>
                        <div className="about-guide-faq-answer-inner"><p>{a}</p></div>
                      </div>
                    </div>
                  );
                }) : <p className="about-guide-no-results">موردی برای این جستجو پیدا نشد.</p>}
              </div>
            </section>

            <aside className="about-guide-support">
              <div className="about-guide-support-copy">
                <h2>نیاز به کمک بیشتری دارید؟</h2>
                <p>در صورت بروز هرگونه مشکل یا سوال، با پشتیبانی در ارتباط باشید.</p>
                <a href="mailto:info@university.ac.ir">ارتباط با پشتیبانی <ChevronLeft size={15} /></a>
              </div>
              <img src={guideSupportArtwork} alt="دستیار هوشمند پشتیبانی" />
            </aside>
          </div>

          <aside className="about-guide-finish">
            <div className="about-guide-finish-copy"><CheckCircle2 size={34} /><div><h2>با خیال راحت از سامانه استفاده کنید!</h2><p>ما در کنار شما هستیم تا مسیر علمی شما آسان‌تر و مطمئن‌تر شود.</p></div></div>
            <img src={campusArtwork} alt="ساختمان دانشکده" />
          </aside>
        </div>
      </section>
    </div>
  );
}
