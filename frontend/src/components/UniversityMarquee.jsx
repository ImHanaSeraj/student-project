import React from 'react';
import logo from '../assets/logo.png';
import '../styles/university-marquee.css';

const marquees = Array.from({ length: 6 }, (_, index) => ({
  id: `university-${index}`,
  name: 'دانشگاه ملی مهارت',
}));

function MarqueeGroup({ duplicate = false }) {
  return (
    <ul className="university-marquee-group" aria-hidden={duplicate || undefined}>
      {marquees.map(({ id, name }) => (
        <li className="university-marquee-item" key={`${id}-${duplicate ? 'copy' : 'original'}`}>
          <img src={logo} alt="" />
          <span>{name}</span>
        </li>
      ))}
    </ul>
  );
}

export default function UniversityMarquee() {
  return (
    <section className="university-marquee" aria-label="هویت دانشگاه ملی مهارت">
      <div className="university-marquee-heading">
        <span>هویت دانشگاهی</span>
        <strong>دانشگاه ملی مهارت</strong>
      </div>
      <div className="university-marquee-viewport" dir="rtl">
        <div className="university-marquee-track">
          <MarqueeGroup />
          <MarqueeGroup duplicate />
        </div>
      </div>
    </section>
  );
}
