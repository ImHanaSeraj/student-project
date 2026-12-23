export function calculateFloatingMenuPosition({ anchor, menu, viewport, margin = 12, gap = 10, maxWidth = 260 }) {
  const width = Math.max(0, Math.min(maxWidth, viewport.width - margin * 2));
  const height = Math.max(0, Math.min(menu.height, viewport.height - margin * 2));
  const maxLeft = Math.max(margin, viewport.width - width - margin);
  const left = Math.min(maxLeft, Math.max(margin, anchor.right - width));
  const below = anchor.bottom + gap;
  const above = anchor.top - height - gap;
  const top = below + height <= viewport.height - margin
    ? below
    : above >= margin
      ? above
      : Math.min(Math.max(margin, below), viewport.height - height - margin);

  return { left, top, width, maxHeight: Math.max(0, viewport.height - margin * 2) };
}
