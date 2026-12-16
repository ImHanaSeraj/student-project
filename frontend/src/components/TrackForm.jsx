import React, { useState } from 'react';
import { Check } from 'lucide-react';
import { STEPS } from '../data/content.js';

export default function TrackForm() {
  const [code, setCode] = useState('');
  const [result, setResult] = useState(null);

  const submit = (e) => {
    e.preventDefault();
    const c = code.trim();
    if (!c) return;
    // نمایش آزمایشی؛ در مرحله‌ی بعد به API وصل می‌شود
    setResult({ code: c, done: 2 });
  };

  return (
    <form className="form" onSubmit={submit}>
      <label>
        کد رهگیری پروپوزال
        <input value={code} onChange={(e) => setCode(e.target.value)} inputMode="text" dir="ltr" placeholder="مثال: P-1405-0123" required />
      </label>
      <button className="btn btn-primary btn-block" type="submit">پیگیری</button>
      {result && (
        <div className="track-result">
          <p className="notice">نتیجه‌ی نمایشی برای کد <b dir="ltr">{result.code}</b></p>
          <ul>
            {STEPS.map((s, i) => (
              <li key={s.title} className={i < result.done ? 'done' : i === result.done ? 'current' : ''}>
                <span>{i < result.done ? <Check size={14} /> : i + 1}</span>
                {s.title}
              </li>
            ))}
          </ul>
        </div>
      )}
    </form>
  );
}
