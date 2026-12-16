import React, { useState } from 'react';
import { ChevronDown } from 'lucide-react';
import { FAQ } from '../data/content.js';

export default function Faq() {
  const [openIdx, setOpenIdx] = useState(0);
  return (
    <section id="faq" className="section">
      <div className="container narrow">
        <header className="section-head">
          <h2>پرسش‌های متداول</h2>
        </header>
        <div className="faq">
          {FAQ.map((item, i) => {
            const open = openIdx === i;
            return (
              <div key={item.q} className={`faq-item ${open ? 'open' : ''}`}>
                <button className="faq-q" aria-expanded={open} onClick={() => setOpenIdx(open ? -1 : i)}>
                  <span>{item.q}</span>
                  <ChevronDown size={20} />
                </button>
                {open && <p className="faq-a">{item.a}</p>}
              </div>
            );
          })}
        </div>
      </div>
    </section>
  );
}
