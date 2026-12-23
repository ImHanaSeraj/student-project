import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../src');
const read = (file) => readFileSync(path.join(root, file), 'utf8');

test('public pages, authenticated dashboard, and infrequent auth forms are loaded through React.lazy', () => {
  const app = read('App.jsx');
  for (const module of [
    './pages/HomePage.jsx',
    './pages/AboutPage.jsx',
    './pages/ContactPage.jsx',
    './components/Dashboard.jsx',
    './components/LoginForm.jsx',
    './components/RegisterForm.jsx',
    './components/TrackForm.jsx',
    './components/PasswordChangeForm.jsx',
    './components/PasswordResetForm.jsx',
  ]) {
    assert.ok(app.includes(`lazy(() => import('${module}'))`), `${module} should be lazy-loaded`);
  }
  assert.match(app, /<Suspense fallback=\{<LoadingFallback/);
});

test('role dashboards and infrequent student workspace sections are loaded on demand', () => {
  const dashboard = read('components/Dashboard.jsx');
  for (const module of [
    './IndustryLiaisonDashboard.jsx',
    './SupervisorDashboard.jsx',
    './DepartmentHeadDashboard.jsx',
    './AdminDashboard.jsx',
    './MyProposals.jsx',
    './StudentProfile.jsx',
    './ProposalForm.jsx',
  ]) {
    assert.ok(dashboard.includes(`lazy(() => import('${module}'))`), `${module} should be lazy-loaded`);
  }
  assert.match(dashboard, /<Suspense fallback=\{<PanelLoading \/>\}>/);
});

test('lazy boundaries provide a themed, accessible loading state instead of a blank screen', () => {
  const app = read('App.jsx');
  const styles = read('styles/global.css');
  assert.match(app, /role="status" aria-live="polite"/);
  assert.match(app, /app-loading-spinner/);
  assert.match(styles, /\.app-loading\s*\{[^}]*min-height/);
  assert.match(styles, /\.app-loading-spinner\s*\{[^}]*animation/);
});
