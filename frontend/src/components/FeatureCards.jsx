import React from 'react';
import { FEATURES } from '../data/content.js';

export default function FeatureCards() {
  return (
    <section id="features" className="features">
      <div className="container">
        <ul className="feature-grid">
          {FEATURES.map(({ icon: Icon, title, text }) => (
            <li key={title} className="feature-card">
              <span className="feature-icon"><Icon size={26} /></span>
              <div>
                <h3>{title}</h3>
                <p>{text}</p>
              </div>
            </li>
          ))}
        </ul>
      </div>
    </section>
  );
}
