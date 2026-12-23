import React, { useEffect, useRef } from 'react';
import { X } from 'lucide-react';
import useModalAccessibility from '../hooks/useModalAccessibility.js';

export default function Modal({ open, title, onClose, children }) {
  const ref = useRef(null);

  useModalAccessibility({ open, containerRef: ref, onEscape: onClose });

  useEffect(() => {
    if (!open) return undefined;
    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    return () => {
      document.body.style.overflow = previousOverflow;
    };
  }, [open]);

  if (!open) return null;
  return (
    <div className="modal-backdrop" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div className="modal" role="dialog" aria-modal="true" aria-label={title} ref={ref} tabIndex={-1}>
        <div className="modal-head">
          <h3>{title}</h3>
          <button className="icon-btn" data-dialog-close onClick={onClose} aria-label="بستن">
            <X size={20} />
          </button>
        </div>
        {children}
      </div>
    </div>
  );
}
