import React from 'react';
import { GUIDE } from '../data/content.js';

export default function Guide() {
  return (
    <section id="guide" className="section section-alt">
      <div className="container">
        <header className="section-head">
          <h2>راهنمای استفاده</h2>
          <p>چند قدم ساده تا ثبت و پیگیری پروپوزال شما.</p>
        </header>
        <ol className="guide-list">
          {GUIDE.map((g, i) => (
            <li key={g} className="guide-item">
              <span className="guide-num">{(i + 1).toLocaleString('fa-IR')}</span>
              <span>{g}</span>
            </li>
          ))}
        </ol>
      </div>
    </section>
  );
}
