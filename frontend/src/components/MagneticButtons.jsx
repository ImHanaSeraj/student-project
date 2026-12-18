import { useEffect } from 'react';

const BUTTON_SELECTOR = '.btn, .about-ref-button, .header-login, .workflow-start-button, .dh-guide-button, .dh-outline-button, .dh-review-button, .dh-submit-button, .supx-submit, .supx-table-review, .supx-proposal-card > button, .il-primary-button, .il-action-button, .il-logout-button, .il-refresh-button, [data-magnetic]';
const MAX_DISTANCE = 145;
const MAX_OFFSET = 8;

export default function MagneticButtons() {
  useEffect(() => {
    const supportsFinePointer = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!supportsFinePointer || reduceMotion) return undefined;

    let frame = 0;
    let pointer = null;
    let activeButton = null;

    const resetButton = (button) => {
      if (!button) return;
      button.style.removeProperty('--magnetic-x');
      button.style.removeProperty('--magnetic-y');
      button.classList.remove('magnetic-active');
    };

    const update = () => {
      frame = 0;
      if (!pointer) return;

      let nearestButton = null;
      let nearestDistance = MAX_DISTANCE;
      let offsetX = 0;
      let offsetY = 0;

      document.querySelectorAll(BUTTON_SELECTOR).forEach((button) => {
        if (button.matches(':disabled,[aria-disabled="true"]')) return;
        const rect = button.getBoundingClientRect();
        if (!rect.width || !rect.height || rect.bottom < 0 || rect.top > window.innerHeight || rect.right < 0 || rect.left > window.innerWidth) return;

        const centerX = rect.left + rect.width / 2;
        const centerY = rect.top + rect.height / 2;
        const deltaX = pointer.x - centerX;
        const deltaY = pointer.y - centerY;
        const distance = Math.hypot(deltaX, deltaY);
        if (distance >= nearestDistance) return;

        const strength = (1 - distance / MAX_DISTANCE) * .18;
        nearestButton = button;
        nearestDistance = distance;
        offsetX = Math.max(-MAX_OFFSET, Math.min(MAX_OFFSET, deltaX * strength));
        offsetY = Math.max(-MAX_OFFSET, Math.min(MAX_OFFSET, deltaY * strength));
      });

      if (activeButton !== nearestButton) resetButton(activeButton);
      activeButton = nearestButton;
      if (activeButton) {
        activeButton.style.setProperty('--magnetic-x', `${offsetX.toFixed(2)}px`);
        activeButton.style.setProperty('--magnetic-y', `${offsetY.toFixed(2)}px`);
        activeButton.classList.add('magnetic-active');
      }
    };

    const onPointerMove = (event) => {
      if (event.pointerType && event.pointerType !== 'mouse') return;
      pointer = { x: event.clientX, y: event.clientY };
      if (!frame) frame = window.requestAnimationFrame(update);
    };
    const onPointerLeave = () => {
      pointer = null;
      resetButton(activeButton);
      activeButton = null;
    };
    const onScroll = () => {
      if (activeButton) {
        resetButton(activeButton);
        activeButton = null;
      }
      pointer = null;
    };

    window.addEventListener('pointermove', onPointerMove, { passive: true });
    window.addEventListener('blur', onPointerLeave);
    window.addEventListener('scroll', onScroll, { passive: true, capture: true });
    document.addEventListener('mouseleave', onPointerLeave);
    return () => {
      window.removeEventListener('pointermove', onPointerMove);
      window.removeEventListener('blur', onPointerLeave);
      window.removeEventListener('scroll', onScroll, true);
      document.removeEventListener('mouseleave', onPointerLeave);
      if (frame) window.cancelAnimationFrame(frame);
      resetButton(activeButton);
    };
  }, []);

  return null;
}
