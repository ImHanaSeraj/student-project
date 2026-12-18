import React, { useId, useState } from 'react';
import { ChevronDown } from 'lucide-react';
import { FAQ } from '../data/content.js';

export default function Faq() {
  const [openIdx, setOpenIdx] = useState(0);
  const accordionId = useId().replace(/:/g, '');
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
                <button className="faq-q" aria-expanded={open} aria-controls={`${accordionId}-answer-${i}`} onClick={() => setOpenIdx(open ? -1 : i)}>
                  <span>{item.q}</span>
                  <ChevronDown size={20} />
                </button>
                <div className="faq-answer-motion" id={`${accordionId}-answer-${i}`} aria-hidden={!open} inert={!open}>
                  <div className="faq-answer-inner"><p className="faq-a">{item.a}</p></div>
                </div>
              </div>
            );
          })}
        </div>
      </div>
    </section>
  );
}
