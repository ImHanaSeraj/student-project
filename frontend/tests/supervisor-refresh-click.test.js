import test from 'node:test';
import assert from 'node:assert/strict';
import { Window } from 'happy-dom';
import { createServer } from 'vite';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const frontendRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const tick = () => new Promise((resolve) => setTimeout(resolve, 0));
const jsonResponse = (body, status = 200) => new Response(JSON.stringify(body), {
  status,
  headers: { 'Content-Type': 'application/json' },
});

function supervisorData(version) {
  const total = version === 1 ? 2 : 8;
  return {
    proposals: [{
      id: version,
      title: `عنوان نسخه ${version}`,
      status: 'supervisor_review',
      submitted_at: '2026-12-16T10:00:00Z',
      student: { id: 27, name: 'دانشجوی آزمون' },
      approvals: [],
      files: [],
    }],
    students: [{ id: 27, name: 'دانشجوی آزمون' }],
    activity: [{ id: version, title: `فعالیت نسخه ${version}`, updated_at: '2026-12-16T10:00:00Z' }],
    reviewHistory: [],
    revisionRequests: [],
    statistics: {
      total,
      inReview: total,
      approved: 0,
      revisionRequests: 0,
      rejected: 0,
      activeStudents: version,
    },
  };
}

test('clicking supervisor Refresh refetches API data and notifications, updates rendered state, and shows loading', async (t) => {
  const browser = new Window({ url: 'http://localhost/' });
  const previousGlobals = new Map();
  const globalNames = [
    'window', 'document', 'navigator', 'HTMLElement', 'Node', 'Event', 'MouseEvent',
    'MutationObserver', 'getComputedStyle', 'requestAnimationFrame', 'cancelAnimationFrame',
    'localStorage', 'FormData',
  ];
  for (const name of globalNames) previousGlobals.set(name, Object.getOwnPropertyDescriptor(globalThis, name));

  Object.assign(globalThis, {
    window: browser,
    document: browser.document,
    HTMLElement: browser.HTMLElement,
    Node: browser.Node,
    Event: browser.Event,
    MouseEvent: browser.MouseEvent,
    MutationObserver: browser.MutationObserver,
    getComputedStyle: browser.getComputedStyle.bind(browser),
    requestAnimationFrame: browser.requestAnimationFrame.bind(browser),
    cancelAnimationFrame: browser.cancelAnimationFrame.bind(browser),
    localStorage: browser.localStorage,
    FormData: browser.FormData,
  });
  Object.defineProperty(globalThis, 'navigator', { configurable: true, value: browser.navigator });
  globalThis.IS_REACT_ACT_ENVIRONMENT = true;

  browser.localStorage.setItem('student_project_token', 'integration-test-token');
  const supervisorCalls = [];
  const notificationCalls = [];
  let resolveManualRefresh;
  let React;
  let createRoot;
  let vite;
  let root;
  let container;
  const originalFetch = globalThis.fetch;

  globalThis.fetch = async (input, options = {}) => {
    const url = String(input);
    if (url.includes('/supervisor/proposals')) {
      supervisorCalls.push({ url, options });
      if (supervisorCalls.length === 1) return jsonResponse(supervisorData(1));
      if (supervisorCalls.length === 2) {
        return new Promise((resolve) => { resolveManualRefresh = () => resolve(jsonResponse(supervisorData(2))); });
      }
      if (supervisorCalls.length === 3) {
        return jsonResponse({ message: 'خطای آزمایشی دریافت داشبورد' }, 503);
      }
      return jsonResponse(supervisorData(2));
    }
    if (url.includes('/notifications')) {
      notificationCalls.push({ url, options });
      const version = notificationCalls.length;
      return jsonResponse({
        notifications: [{ id: version, title: `اعلان نسخه ${version}`, message: 'اعلان آزمایشی', created_at: '2026-12-16T10:00:00Z', read_at: null }],
        unread_count: 1,
      });
    }
    throw new Error(`Unexpected API call in refresh integration: ${url}`);
  };

  t.after(async () => {
    try {
      if (root && React) await React.act(async () => root.unmount());
    } finally {
      if (vite) await vite.close();
      browser.happyDOM.abort();
      globalThis.fetch = originalFetch;
      delete globalThis.IS_REACT_ACT_ENVIRONMENT;
      for (const [name, descriptor] of previousGlobals) {
        if (descriptor) Object.defineProperty(globalThis, name, descriptor);
        else delete globalThis[name];
      }
    }
  });

  vite = await createServer({
    root: frontendRoot,
    configFile: path.join(frontendRoot, 'vite.config.js'),
    server: { middlewareMode: true },
    appType: 'custom',
  });
  const { default: SupervisorDashboard } = await vite.ssrLoadModule('/src/components/SupervisorDashboard.jsx');
  React = await import('react');
  ({ createRoot } = await import('react-dom/client'));
  container = document.createElement('div');
  document.body.appendChild(container);
  root = createRoot(container);

  await React.act(async () => {
    root.render(React.createElement(React.StrictMode, null, React.createElement(SupervisorDashboard, {
      user: { id: 99, name: 'استاد آزمون', email: 'teacher@example.test', roles: ['supervisor'] },
      theme: 'light',
    })));
    await tick();
    await tick();
  });

  assert.equal(supervisorCalls.length, 1, 'mount fetches supervisor dashboard data once');
  assert.equal(notificationCalls.length, 1, 'mount fetches internal notifications once');
  assert.equal(supervisorCalls[0].options.cache, 'no-store');
  assert.equal(document.querySelector('.supx-title-cell')?.textContent, 'فعالیت نسخه 1');
  const totalValue = () => document.querySelector('.supx-status-content .supx-donut strong')?.textContent;
  assert.equal(totalValue(), '۲');

  const refreshButton = document.querySelector('[aria-label="به‌روزرسانی اطلاعات"]');
  assert.ok(refreshButton, 'the supervisor topbar refresh control is rendered');
  assert.equal(refreshButton.disabled, false);
  await React.act(async () => {
    refreshButton.click();
    await tick();
  });

  assert.equal(supervisorCalls.length, 2, 'the actual button click issues a second supervisor API request');
  assert.equal(notificationCalls.length, 2, 'the same click also refreshes supervisor notifications');
  assert.equal(refreshButton.disabled, true, 'refresh is disabled while its request is in flight');
  assert.equal(refreshButton.getAttribute('aria-busy'), 'true');
  assert.ok(refreshButton.querySelector('.supx-spin'), 'the refresh icon shows its loading animation');
  await React.act(async () => refreshButton.click());
  assert.equal(supervisorCalls.length, 2, 'a disabled in-flight refresh cannot create duplicate API requests');
  assert.equal(notificationCalls.length, 2, 'a disabled refresh does not duplicate notification requests');

  await React.act(async () => {
    resolveManualRefresh();
    await tick();
    await tick();
  });

  assert.equal(refreshButton.disabled, false, 'refresh becomes available after completion');
  assert.equal(refreshButton.getAttribute('aria-busy'), 'false');
  assert.equal(document.querySelector('.supx-title-cell')?.textContent, 'فعالیت نسخه 2');
  assert.equal(totalValue(), '۸', 'new API statistics are rendered into the dashboard');

  const proposalsNav = [...document.querySelectorAll('.supx-nav-item')].find((button) => button.textContent.includes('پروپوزال‌ها'));
  await React.act(async () => proposalsNav.click());
  assert.equal(document.querySelector('.supx-title-cell')?.textContent, 'عنوان نسخه 2', 'the proposal list uses refreshed API state');
  assert.equal(document.querySelectorAll('.supx-refresh-top').length, 1, 'the supervisor panel has one refresh control');
  assert.equal(document.querySelectorAll('.supx-page-heading button').length, 0, 'proposal page does not add a second refresh button');

  const notificationButton = document.querySelector('.internal-notifications-trigger');
  await React.act(async () => notificationButton.click());
  assert.ok(document.body.textContent.includes('اعلان نسخه 2'), 'the refreshed notification appears in the inbox');

  await React.act(async () => {
    refreshButton.click();
    await tick();
    await tick();
  });
  assert.equal(supervisorCalls.length, 3);
  assert.ok(document.body.textContent.includes('خطای آزمایشی دریافت داشبورد'), 'the API error is presented in the dashboard');
  assert.equal(refreshButton.disabled, false, 'refresh is re-enabled after a failed request');
  assert.equal(refreshButton.getAttribute('aria-busy'), 'false');

  const retryButton = [...document.querySelectorAll('.supx-error button')].find((button) => button.textContent.includes('تلاش دوباره'));
  assert.ok(retryButton, 'the error state offers a retry action');
  await React.act(async () => {
    retryButton.click();
    await tick();
    await tick();
  });
  assert.equal(supervisorCalls.length, 4, 'retry starts another API request');
  assert.equal(document.body.textContent.includes('خطای آزمایشی دریافت داشبورد'), false, 'successful retry clears the error');
});
