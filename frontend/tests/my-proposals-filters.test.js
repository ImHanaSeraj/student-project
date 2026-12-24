import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const component = await readFile(new URL('../src/components/MyProposals.jsx', import.meta.url), 'utf8');
const styles = await readFile(new URL('../src/styles/my-proposals.css', import.meta.url), 'utf8');
const controlsStart = component.indexOf('<div className="my-proposals-filters">');
const controlsEnd = component.indexOf('<p className="my-proposals-result-count"', controlsStart);
const filterControls = component.slice(controlsStart, controlsEnd);

test('student proposal search retains its controlled query and has a themed search affordance', () => {
  assert.match(filterControls, /type="search"/);
  assert.match(filterControls, /value=\{searchQuery\}/);
  assert.match(filterControls, /setSearchQuery\(event\.target\.value\)/);
  assert.match(filterControls, /my-proposals-search-icon/);
  assert.match(filterControls, /aria-label="جست‌وجوی عنوان یا کد رهگیری پروپوزال‌های من"/);
  assert.match(styles, /\.my-proposals-search-control input::placeholder\s*\{[^}]*color: var\(--mp-control-placeholder\)/s);
  assert.match(styles, /\.my-proposals-search-control:focus-within/);
  assert.match(styles, /:root\[data-theme='dark'\] \.my-proposals-search-control\s*\{\s*color-scheme: dark/s);
});

test('student status filter is a keyboard-operable listbox combobox, not a native select', () => {
  assert.doesNotMatch(filterControls, /<select\b/);
  assert.match(filterControls, /role="combobox"/);
  assert.match(filterControls, /aria-haspopup="listbox"/);
  assert.match(filterControls, /aria-expanded=\{statusMenuOpen\}/);
  assert.match(filterControls, /role="listbox"/);
  assert.match(filterControls, /role="option"/);
  assert.match(filterControls, /aria-selected=\{statusFilter === option\.value\}/);
  for (const key of ['ArrowDown', 'ArrowUp', 'Home', 'End', 'Escape', 'Enter', 'Tab']) {
    assert.ok(component.includes(`event.key === '${key}'`), `missing keyboard handling for ${key}`);
  }
  assert.match(component, /pointerdown/);
});

test('custom status menu is viewport-clamped, repositions on scroll, and has light/dark palettes', () => {
  assert.match(component, /viewportWidth - edge \* 2/);
  assert.match(component, /viewportWidth - width - edge/);
  assert.match(component, /window\.addEventListener\('resize'/);
  assert.match(component, /window\.addEventListener\('scroll', repositionMenu, true\)/);
  assert.match(component, /maxHeight/);
  assert.match(styles, /\.my-proposals-status-menu\s*\{[^}]*border-radius: 15px/s);
  assert.match(styles, /\.my-proposals-status-option:hover/);
  assert.match(styles, /\.my-proposals-status-option\.is-selected/);
  const darkThemeStyles = styles.slice(styles.indexOf(":root[data-theme='dark'] {"));
  assert.match(darkThemeStyles, /--mp-menu-bg: #102b24;/);
  assert.match(darkThemeStyles, /--mp-control-text: #effff7;/);
  assert.match(styles, /\.my-proposals-status-menu\s*\{[^}]*position: fixed/s);
  assert.match(component, /createPortal\([\s\S]*?document\.body/);
  assert.match(styles, /@media \(max-width: 700px\)[\s\S]*?\.my-proposals-status-field/);
});
