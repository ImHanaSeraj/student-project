import { useLayoutEffect, useRef } from 'react';

const activeModals = [];
const FOCUSABLE_SELECTOR = [
  'a[href]',
  'area[href]',
  'button:not([disabled])',
  'input:not([disabled]):not([type="hidden"])',
  'select:not([disabled])',
  'textarea:not([disabled])',
  '[tabindex]:not([tabindex="-1"])',
  '[contenteditable="true"]',
].join(',');

function isFocusable(element) {
  if (element.matches(':disabled') || element.tabIndex < 0) return false;
  if (element.closest('[hidden], [inert], [aria-hidden="true"]')) return false;
  const style = window.getComputedStyle(element);
  if (style.display === 'none' || style.visibility === 'hidden') return false;
  return typeof element.getClientRects !== 'function' || element.getClientRects().length > 0;
}

function getFocusableElements(container) {
  return Array.from(container.querySelectorAll(FOCUSABLE_SELECTOR)).filter(isFocusable);
}

function getInitialFocusTarget(container) {
  const preferred = container.querySelector('[data-dialog-initial-focus]');
  if (preferred && !preferred.closest('[hidden], [inert], [aria-hidden="true"]')) return preferred;

  const formControl = container.querySelector(
    'input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), [contenteditable="true"]',
  );
  if (formControl && isFocusable(formControl)) return formControl;

  return getFocusableElements(container).find((element) => !element.hasAttribute('data-dialog-close')) || container;
}

export default function useModalAccessibility({ open, containerRef, onEscape }) {
  const onEscapeRef = useRef(onEscape);
  onEscapeRef.current = onEscape;

  useLayoutEffect(() => {
    if (!open) return undefined;
    const container = containerRef.current;
    if (!container) return undefined;

    const opener = document.activeElement;
    const modalEntry = { container, opener };
    activeModals.push(modalEntry);

    const focusInitialTarget = () => {
      const target = getInitialFocusTarget(container);
      target.focus({ preventScroll: true });
    };

    focusInitialTarget();

    const observer = typeof MutationObserver === 'undefined'
      ? null
      : new MutationObserver(() => {
        if (document.activeElement === container) focusInitialTarget();
      });
    observer?.observe(container, { childList: true, subtree: true });

    const isTopModal = () => activeModals[activeModals.length - 1] === modalEntry;
    const onKeyDown = (event) => {
      if (!isTopModal()) return;

      if (event.key === 'Escape' && onEscapeRef.current) {
        event.preventDefault();
        event.stopPropagation();
        onEscapeRef.current();
        return;
      }

      if (event.key !== 'Tab') return;
      const focusable = getFocusableElements(container);
      if (focusable.length === 0) {
        event.preventDefault();
        container.focus({ preventScroll: true });
        return;
      }

      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      const currentIndex = focusable.indexOf(document.activeElement);

      if (event.shiftKey && currentIndex <= 0) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && (currentIndex === focusable.length - 1 || currentIndex === -1)) {
        event.preventDefault();
        first.focus();
      }
    };

    document.addEventListener('keydown', onKeyDown, true);
    return () => {
      observer?.disconnect();
      document.removeEventListener('keydown', onKeyDown, true);
      const entryIndex = activeModals.indexOf(modalEntry);
      if (entryIndex !== -1) activeModals.splice(entryIndex, 1);

      const nextActiveModal = activeModals[activeModals.length - 1];
      if (opener?.isConnected && (!nextActiveModal || nextActiveModal.container.contains(opener))) {
        opener.focus({ preventScroll: true });
      } else if (nextActiveModal && !nextActiveModal.container.contains(document.activeElement)) {
        getInitialFocusTarget(nextActiveModal.container).focus({ preventScroll: true });
      }
    };
  }, [open, containerRef]);
}
