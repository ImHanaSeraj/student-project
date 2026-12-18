export default function SkeletonCards({ count = 3, layout = 'grid', className = '' }) {
  return (
    <div className={`loading-skeletons skeleton-layout-${layout} ${className}`} role="status" aria-live="polite">
      <span className="skeleton-sr-only">در حال بارگذاری اطلاعات...</span>
      <div className="skeleton-card-grid" aria-hidden="true">
        {Array.from({ length: count }, (_, index) => (
          <div className="loading-skeleton-card" key={index}>
            <div className="skeleton-card-heading">
              <span className="skeleton-shape skeleton-circle" />
              <span className="skeleton-shape skeleton-line skeleton-line-title" />
            </div>
            <span className="skeleton-shape skeleton-line skeleton-line-wide" />
            <span className="skeleton-shape skeleton-line skeleton-line-medium" />
            <span className="skeleton-shape skeleton-line skeleton-line-short" />
            <span className="skeleton-shape skeleton-action" />
          </div>
        ))}
      </div>
    </div>
  );
}
