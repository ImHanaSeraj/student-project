import { useEffect, useState } from 'react';

const EVENT = 'app:navigate';

/** رفتن به یک مسیر داخلی بدون بارگذاری مجدد صفحه (مثلاً '/about' یا '/#faq') */
export function navigate(to) {
  window.history.pushState(null, '', to);
  window.dispatchEvent(new Event(EVENT));
}

/** مسیر و هش فعلی را برمی‌گرداند و با تغییر آدرس به‌روز می‌شود */
export function useLocation() {
  const read = () => ({ path: window.location.pathname.replace(/\/+$/, '') || '/', hash: window.location.hash });
  const [loc, setLoc] = useState(read);
  useEffect(() => {
    const on = () => setLoc(read());
    window.addEventListener('popstate', on);
    window.addEventListener(EVENT, on);
    return () => {
      window.removeEventListener('popstate', on);
      window.removeEventListener(EVENT, on);
    };
  }, []);
  return loc;
}

/** اسکرول به یک بخش؛ اگر در صفحه‌ی اصلی نیستیم، ابتدا به صفحه‌ی اصلی می‌رود */
export function goToSection(id) {
  const onHome = (window.location.pathname.replace(/\/+$/, '') || '/') === '/';
  if (onHome) document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  else navigate(`/#${id}`);
}
