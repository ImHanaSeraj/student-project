import { useEffect, useRef } from 'react';

export default function CursorGlow() {
  const glowRef = useRef(null);

  useEffect(() => {
    const glow = glowRef.current;
    if (!glow || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return undefined;

    let frame = 0;
    let x = 0;
    let y = 0;
    const move = (event) => {
      if (event.pointerType && !['mouse', 'pen'].includes(event.pointerType)) return;
      x = event.clientX;
      y = event.clientY;
      if (frame) return;
      frame = window.requestAnimationFrame(() => {
        glow.style.transform = `translate3d(${x}px,${y}px,0) translate(-50%,-50%)`;
        glow.classList.add('cursor-glow-visible');
        frame = 0;
      });
    };
    const hide = () => glow.classList.remove('cursor-glow-visible');
    const handlePointerDown = (event) => {
      if (event.pointerType === 'touch') hide();
    };
    const handleVisibility = () => {
      if (document.hidden) hide();
    };

    window.addEventListener('pointermove', move, { passive: true });
    window.addEventListener('pointerdown', handlePointerDown, { passive: true });
    window.addEventListener('blur', hide);
    document.addEventListener('mouseleave', hide);
    document.addEventListener('visibilitychange', handleVisibility);

    return () => {
      window.removeEventListener('pointermove', move);
      window.removeEventListener('pointerdown', handlePointerDown);
      window.removeEventListener('blur', hide);
      document.removeEventListener('mouseleave', hide);
      document.removeEventListener('visibilitychange', handleVisibility);
      if (frame) window.cancelAnimationFrame(frame);
    };
  }, []);

  return <div className="cursor-glow" ref={glowRef} aria-hidden="true" />;
}
