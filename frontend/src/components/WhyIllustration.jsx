import React from 'react';

/** کتاب‌ها و کلاه فارغ‌التحصیلی برای بنر «چرا از این سامانه استفاده کنیم؟» */
export default function WhyIllustration() {
  return (
    <svg className="why-art" viewBox="0 0 300 220" aria-hidden="true">
      <defs>
        <linearGradient id="wyBook" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#2aa08a" />
          <stop offset="1" stopColor="#0b5a4c" />
        </linearGradient>
        <linearGradient id="wyLeaf" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#8fe3b8" />
          <stop offset="1" stopColor="#1b7a5d" />
        </linearGradient>
      </defs>
      <path d="M40 190 C 10 130 25 70 75 40 C 105 95 90 155 40 190 Z" fill="url(#wyLeaf)" opacity="0.85" />
      <path d="M70 200 C 40 160 45 110 80 80 C 110 120 105 170 70 200 Z" fill="#2f9e76" opacity="0.7" />
      <g>
        <rect x="60" y="150" width="200" height="34" rx="5" fill="url(#wyBook)" />
        <rect x="68" y="184" width="184" height="6" rx="2" fill="#e8f3ee" />
        <rect x="75" y="112" width="170" height="36" rx="5" fill="#13806f" />
        <rect x="82" y="148" width="156" height="5" rx="2" fill="#e8f3ee" />
      </g>
      <g transform="translate(160 78)">
        <path d="M0 -26 L70 0 L0 26 L-70 0 Z" fill="#0f2a24" />
        <path d="M-38 12 V34 C-20 46 20 46 38 34 V12 L0 28 Z" fill="#183d34" />
        <path d="M60 4 V40" stroke="#d7b36a" strokeWidth="3" />
        <circle cx="60" cy="44" r="4" fill="#d7b36a" />
      </g>
    </svg>
  );
}
