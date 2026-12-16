import React from 'react';
import { Moon, Sun } from 'lucide-react';

export default function ThemeToggle({ theme, onChange }) {
  return (
    <div className="theme-toggle" role="group" aria-label="حالت نمایش">
      <button className={theme === 'light' ? 'active' : ''} onClick={() => onChange('light')} aria-label="حالت روشن" aria-pressed={theme === 'light'}>
        <Sun size={18} />
      </button>
      <button className={theme === 'dark' ? 'active' : ''} onClick={() => onChange('dark')} aria-label="حالت تیره" aria-pressed={theme === 'dark'}>
        <Moon size={18} />
      </button>
    </div>
  );
}
