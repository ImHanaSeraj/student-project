export default function SuccessMark({ className = '' }) {
  return (
    <svg className={`success-mark ${className}`} viewBox="0 0 48 48" fill="none" aria-hidden="true" focusable="false">
      <circle className="success-mark-ring" cx="24" cy="24" r="20" />
      <path className="success-mark-check" d="m14 24.5 7 7L34.5 18" />
    </svg>
  );
}
