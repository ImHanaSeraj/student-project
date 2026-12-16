import React from 'react';
import { STEPS } from '../data/content.js';

export default function Timeline() {
  return (
    <section id="steps" className="section">
      <div className="container">
        <header className="section-head">
          <h2>مراحل بررسی پروپوزال</h2>
          <p>مسیر تأیید پروپوزال از ثبت تا تأیید نهایی در چهار مرحله انجام می‌شود.</p>
        </header>
        <ol className="timeline">
          {STEPS.map(({ icon: Icon, title, text }, i) => (
            <li key={title} className="timeline-item">
              <span className="timeline-node"><Icon size={24} /></span>
              <span className="timeline-index">مرحله {(i + 1).toLocaleString('fa-IR')}</span>
              <h3>{title}</h3>
              <p>{text}</p>
            </li>
          ))}
        </ol>
      </div>
    </section>
  );
}
