import React from 'react';

/** تصویرسازی هیرو: ساختمان دانشگاه، لپ‌تاپ با کلاه فارغ‌التحصیلی، برگه‌ی تأیید و گیاه */
export default function AboutIllustration() {
  const windows = [];
  for (let r = 0; r < 4; r += 1) for (let c = 0; c < 5; c += 1) windows.push([34 + c * 40, 70 + r * 46]);
  return (
    <svg className="about-art" viewBox="0 0 620 340" role="img" aria-label="لپ‌تاپ نمایش‌دهنده‌ی فهرست تأییدها در برابر ساختمان دانشگاه">
      <defs>
        <linearGradient id="abBuilding" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#e7efe9" />
          <stop offset="1" stopColor="#9fbcae" />
        </linearGradient>
        <linearGradient id="abScreen" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#f6fbf8" />
          <stop offset="1" stopColor="#dcebe3" />
        </linearGradient>
        <linearGradient id="abBase" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#d9dedb" />
          <stop offset="1" stopColor="#8b9490" />
        </linearGradient>
        <linearGradient id="abLeaf" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#8fe3b8" />
          <stop offset="1" stopColor="#1f7a5c" />
        </linearGradient>
        <filter id="abShadow" x="-20%" y="-20%" width="140%" height="160%">
          <feDropShadow dx="0" dy="12" stdDeviation="10" floodColor="#000" floodOpacity="0.35" />
        </filter>
      </defs>

      {/* ساختمان */}
      <g opacity="0.92">
        <rect x="10" y="40" width="230" height="230" rx="6" fill="url(#abBuilding)" />
        <rect x="0" y="52" width="26" height="218" rx="4" fill="#bcd3c6" />
        {windows.map(([x, y]) => (
          <rect key={`${x}-${y}`} x={x} y={y} width="20" height="30" rx="2" fill="#5d8f7a" opacity="0.75" />
        ))}
        <rect x="100" y="232" width="40" height="38" rx="3" fill="#4a7c68" />
      </g>
      <path d="M0 270 H260" stroke="#0b3b2f" strokeWidth="2" opacity="0.4" />

      {/* برگ‌ها */}
      <g filter="url(#abShadow)">
        <path d="M455 250 C 420 190 440 110 505 70 C 535 140 520 210 455 250 Z" fill="url(#abLeaf)" />
        <path d="M455 250 C 480 190 495 130 505 70" stroke="#e6fff2" strokeOpacity="0.55" strokeWidth="2" fill="none" />
        <path d="M440 255 C 395 215 385 150 420 100 C 465 140 480 205 440 255 Z" fill="#37a37c" opacity="0.9" />
      </g>

      {/* لپ‌تاپ */}
      <g filter="url(#abShadow)">
        <path d="M150 62 H400 a10 10 0 0 1 10 10 V228 a8 8 0 0 1 -8 8 H148 a8 8 0 0 1 -8 -8 V72 a10 10 0 0 1 10 -10 Z" fill="#1c2a26" />
        <rect x="152" y="74" width="246" height="150" rx="3" fill="url(#abScreen)" />
        {/* کلاه */}
        <g transform="translate(275 108)">
          <path d="M0 -22 L46 -4 L0 14 L-46 -4 Z" fill="#14342b" />
          <path d="M-26 6 V24 C-12 34 12 34 26 24 V6 L0 17 Z" fill="#1d4d3f" />
          <path d="M46 -4 V22" stroke="#d7b36a" strokeWidth="2.5" />
        </g>
        {/* فهرست تیک‌ها */}
        {[0, 1, 2].map((i) => (
          <g key={i} transform={`translate(170 ${150 + i * 22})`}>
            <rect width="14" height="14" rx="3" fill="#1f9a73" />
            <path d="M3.500 7.500 L6 10 L10.500 4.500" stroke="#fff" strokeWidth="2" fill="none" strokeLinecap="round" strokeLinejoin="round" />
            <rect x="26" y="2" width={150 - i * 22} height="4" rx="2" fill="#a9c2b6" />
            <rect x="26" y="9" width={100 - i * 10} height="3" rx="1.500" fill="#cddcd3" />
          </g>
        ))}
        {/* پایه */}
        <path d="M110 236 H440 L458 262 a6 6 0 0 1 -5 8 H97 a6 6 0 0 1 -5 -8 Z" fill="url(#abBase)" />
        <rect x="235" y="238" width="80" height="6" rx="3" fill="#6f7a76" opacity="0.6" />
      </g>

      {/* برگه‌ی تأیید */}
      <g filter="url(#abShadow)" transform="rotate(5 470 190)">
        <rect x="425" y="120" width="120" height="150" rx="10" fill="#f4f8f5" />
        {[0, 1, 2].map((i) => (
          <g key={i} transform={`translate(441 ${142 + i * 30})`}>
            <rect width="13" height="13" rx="3" fill="none" stroke="#2fa57f" strokeWidth="1.800" />
            <rect x="22" y="1" width="64" height="4" rx="2" fill="#b9cbc2" />
            <rect x="22" y="8" width="44" height="3" rx="1.500" fill="#d5e0da" />
          </g>
        ))}
      </g>
      <g filter="url(#abShadow)">
        <circle cx="520" cy="248" r="30" fill="#2fbf90" />
        <circle cx="520" cy="248" r="30" fill="none" stroke="#c6f6e1" strokeWidth="3" opacity="0.8" />
        <path d="M506 248 L516 258 L536 237" stroke="#fff" strokeWidth="6" fill="none" strokeLinecap="round" strokeLinejoin="round" />
      </g>
    </svg>
  );
}
