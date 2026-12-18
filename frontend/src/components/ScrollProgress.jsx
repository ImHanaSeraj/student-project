import { useEffect, useState } from 'react';

export default function ScrollProgress() {
  const [progress, setProgress] = useState(0);

  useEffect(() => {
    let frame = 0;
    const update = () => {
      if (frame) return;
      frame = window.requestAnimationFrame(() => {
        const root = document.documentElement;
        const scrollableHeight = Math.max(root.scrollHeight, document.body?.scrollHeight || 0) - window.innerHeight;
        const scrollTop = window.scrollY || root.scrollTop || 0;
        const nextProgress = scrollableHeight > 0
          ? Math.min(100, Math.max(0, (scrollTop / scrollableHeight) * 100))
          : 0;
        setProgress(nextProgress);
        frame = 0;
      });
    };

    window.addEventListener('scroll', update, { passive: true });
    window.addEventListener('resize', update, { passive: true });
    const resizeObserver = typeof ResizeObserver !== 'undefined'
      ? new ResizeObserver(update)
      : null;
    resizeObserver?.observe(document.documentElement);
    const appRoot = document.getElementById('root');
    if (appRoot) resizeObserver?.observe(appRoot);
    update();

    return () => {
      window.removeEventListener('scroll', update);
      window.removeEventListener('resize', update);
      resizeObserver?.disconnect();
      if (frame) window.cancelAnimationFrame(frame);
    };
  }, []);

  return (
    <div className="scroll-progress-track" aria-hidden="true">
      <span className="scroll-progress-value" style={{ transform: `scaleX(${progress / 100})` }} />
    </div>
  );
}
