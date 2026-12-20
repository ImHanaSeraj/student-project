
import React from 'react';
import { createRoot } from 'react-dom/client';

import '@fontsource/vazirmatn/300.css';
import '@fontsource/vazirmatn/400.css';
import '@fontsource/vazirmatn/500.css';
import '@fontsource/vazirmatn/700.css';

import './styles/global.css';
import './styles/home-reference.css';
import './styles/about-reference.css';
import './styles/guide-reference.css';
import './styles/contact-reference.css';
import './styles/dashboard-reference.css';
import './styles/industry-liaison-dashboard.css';
import './styles/admin-dashboard.css';
import './styles/sidebar-logout.css';
import './styles/sidebar-compact.css';
import './styles/ambient-particles.css';
import './styles/section-reveal.css';
import './styles/scroll-progress.css';
import './styles/page-effects.css';
import './styles/interactive-effects.css';
import './styles/loading-feedback.css';
import './styles/footer-design.css';

import App from './App.jsx';

createRoot(document.getElementById('root')).render(
  <React.StrictMode>
    <App />
  </React.StrictMode>
);
