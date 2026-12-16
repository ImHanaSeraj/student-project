import React from 'react';

/** تصویر‌سازی SVG: کلاه فارغ‌التحصیلی، کتاب‌ها، طومار و برگ‌ها */
export default function HeroIllustration() {
  return (
    <svg className="hero-art" viewBox="0 0 640 520" role="img" aria-label="کلاه فارغ‌التحصیلی روی کتاب‌ها و مدرک">
      <defs>
        <linearGradient id="gLeaf" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#b9f3d3" />
          <stop offset="1" stopColor="#2f9e76" />
        </linearGradient>
        <linearGradient id="gLeaf2" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#7ed9ae" />
          <stop offset="1" stopColor="#14705a" />
        </linearGradient>
        <linearGradient id="gBook1" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#1f8a62" />
          <stop offset="1" stopColor="#0c4d3a" />
        </linearGradient>
        <linearGradient id="gBook2" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#2aa89a" />
          <stop offset="1" stopColor="#0f5f5c" />
        </linearGradient>
        <linearGradient id="gBook3" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#1b7a6a" />
          <stop offset="1" stopColor="#0a4540" />
        </linearGradient>
        <linearGradient id="gCap" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#2b2f33" />
          <stop offset="1" stopColor="#0d0f11" />
        </linearGradient>
        <linearGradient id="gScroll" x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" stopColor="#e9eeea" />
          <stop offset="0.5" stopColor="#ffffff" />
          <stop offset="1" stopColor="#d3dbd6" />
        </linearGradient>
        <radialGradient id="gSeal" cx="0.4" cy="0.35" r="0.8">
          <stop offset="0" stopColor="#f3d98a" />
          <stop offset="1" stopColor="#a8741f" />
        </radialGradient>
        <radialGradient id="gGlow" cx="0.5" cy="0.5" r="0.5">
          <stop offset="0" stopColor="#5fe0b0" stopOpacity="0.35" />
          <stop offset="1" stopColor="#5fe0b0" stopOpacity="0" />
        </radialGradient>
        <filter id="shadow" x="-20%" y="-20%" width="140%" height="160%">
          <feDropShadow dx="0" dy="14" stdDeviation="12" floodColor="#000" floodOpacity="0.35" />
        </filter>
      </defs>

      <ellipse cx="330" cy="300" rx="300" ry="230" fill="url(#gGlow)" />
      <circle cx="330" cy="190" r="170" fill="none" stroke="#7ee8b8" strokeOpacity="0.28" strokeWidth="1.5" />

      {/* برگ‌ها */}
      <g filter="url(#shadow)">
        <path d="M470 330 C 430 230 470 120 560 70 C 590 170 560 280 470 330 Z" fill="url(#gLeaf)" opacity="0.95" />
        <path d="M470 330 C 505 235 530 160 560 70" stroke="#e6fff2" strokeOpacity="0.5" strokeWidth="2" fill="none" />
        <path d="M455 340 C 400 280 395 190 440 130 C 490 190 500 270 455 340 Z" fill="url(#gLeaf2)" opacity="0.9" />
        <path d="M520 350 C 540 290 590 250 630 250 C 620 310 580 350 520 350 Z" fill="url(#gLeaf2)" opacity="0.8" />
      </g>

      {/* کتاب‌ها */}
      <g filter="url(#shadow)">
        <rect x="70" y="370" width="400" height="48" rx="6" fill="url(#gBook3)" />
        <rect x="78" y="378" width="384" height="32" rx="3" fill="#f4f1e6" />
        <rect x="78" y="390" width="384" height="1.5" fill="#cfcab8" />
        <rect x="78" y="398" width="384" height="1.5" fill="#cfcab8" />
        <rect x="46" y="318" width="430" height="52" rx="6" fill="url(#gBook2)" />
        <rect x="54" y="326" width="414" height="36" rx="3" fill="#f7f4ea" />
        <rect x="54" y="338" width="414" height="1.5" fill="#d3cebb" />
        <rect x="54" y="348" width="414" height="1.5" fill="#d3cebb" />
        <rect x="90" y="262" width="400" height="56" rx="7" fill="url(#gBook1)" />
        <rect x="98" y="270" width="384" height="40" rx="3" fill="#faf8ef" />
        <rect x="98" y="282" width="384" height="1.5" fill="#d8d3c0" />
        <rect x="98" y="294" width="384" height="1.5" fill="#d8d3c0" />
        <rect x="90" y="262" width="14" height="56" rx="5" fill="#0a3d2e" opacity="0.55" />
        <rect x="108" y="268" width="4" height="44" fill="#d9b25a" opacity="0.6" />
      </g>

      {/* کلاه فارغ‌التحصیلی */}
      <g filter="url(#shadow)">
        <path d="M150 215 L150 255 C150 275 230 290 310 290 C390 290 470 275 470 255 L470 215 Z" fill="url(#gCap)" />
        <path d="M110 190 L300 105 C305 103 315 103 320 105 L520 190 C528 194 528 200 520 204 L320 280 C315 282 305 282 300 280 L110 204 C102 200 102 194 110 190 Z" fill="url(#gCap)" />
        <path d="M110 192 L305 106 L520 192 L312 270 Z" fill="#2c3136" opacity="0.55" />
        <ellipse cx="312" cy="190" rx="22" ry="9" fill="#111" />
        {/* منگوله */}
        <path d="M312 190 C 250 205 190 215 150 230" stroke="#d9a441" strokeWidth="3" fill="none" />
        <path d="M150 230 L146 290" stroke="#d9a441" strokeWidth="5" fill="none" />
        <path d="M138 285 H158 L162 335 H134 Z" fill="#d9a441" />
        <path d="M140 300 H156 M139 312 H157 M138 324 H158" stroke="#a8741f" strokeWidth="1.5" />
      </g>

      {/* طومار و مهر */}
      <g filter="url(#shadow)">
        <rect x="250" y="268" width="260" height="92" rx="46" fill="url(#gScroll)" />
        <ellipse cx="262" cy="314" rx="40" ry="46" fill="#f3f6f3" />
        <ellipse cx="262" cy="314" rx="26" ry="32" fill="#cfd7d2" />
        <ellipse cx="262" cy="314" rx="12" ry="16" fill="#e8eeea" />
        <path d="M410 262 C440 300 440 330 420 366 L450 366 C470 330 470 296 440 262 Z" fill="#14705a" />
        <path d="M425 340 L400 396 L432 380 L452 408 L462 346 Z" fill="#0f5e4b" />
        <circle cx="425" cy="332" r="30" fill="url(#gSeal)" />
        <circle cx="425" cy="332" r="22" fill="none" stroke="#fff3c9" strokeOpacity="0.7" strokeWidth="2" />
        <path d="M425 316 l5 11 12 1 -9 8 3 12 -11 -6 -11 6 3 -12 -9 -8 12 -1 Z" fill="#fff3c9" opacity="0.9" />
      </g>
    </svg>
  );
}
