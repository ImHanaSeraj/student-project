import test, { beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { localDateTimeToIso } from '../src/lib/persianDate.js';

const localStore = new Map();
Object.defineProperty(globalThis, 'localStorage', {
  configurable: true,
  value: {
    getItem: (key) => localStore.get(key) ?? null,
    setItem: (key, value) => localStore.set(key, String(value)),
    removeItem: (key) => localStore.delete(key),
    clear: () => localStore.clear(),
  },
});
Object.defineProperty(globalThis, 'window', {
  configurable: true,
  value: { dispatchEvent: () => true },
});

const api = await import('../src/services/api.js');

beforeEach(() => {
  localStorage.clear();
  localStorage.setItem('student_project_token', 'industry-liaison-session');
});

test('liaison appends an administrative follow-up through its authenticated scoped route', async () => {
  const event = {
    event_type: 'follow_up',
    action_type: 'meeting',
    title: 'Coordination meeting',
    description: 'Meeting notes',
    occurred_at: localDateTimeToIso('2026-12-16', '09:00'),
    related_party: 'Partner organization',
    outcome: 'Next meeting scheduled',
  };
  assert.match(event.occurred_at, /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/);
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/industry-liaison/proposals/41/tracking-events');
    assert.equal(options.method, 'POST');
    assert.equal(options.headers.Authorization, 'Bearer industry-liaison-session');
    assert.deepEqual(JSON.parse(options.body), event);
    return Response.json({ success: true, event: { id: 9, ...event } }, { status: 201 });
  };

  assert.deepEqual(await api.createIndustryTrackingEvent(41, event), {
    success: true,
    event: { id: 9, ...event },
  });
});

test('liaison tracking does not invent a local API host or send unrequested academic decisions', async () => {
  const statusChange = {
    event_type: 'status',
    administrative_status: 'awaiting_response',
    occurred_at: localDateTimeToIso('2026-12-16', '10:30'),
  };
  globalThis.fetch = async (url, options) => {
    assert.ok(url.startsWith('/api/'));
    assert.equal(options.method, 'POST');
    const submitted = JSON.parse(options.body);
    assert.equal(submitted.event_type, 'status');
    assert.equal('decision' in submitted, false);
    assert.equal('proposal_status' in submitted, false);
    return Response.json({ success: true, event: { id: 10, ...submitted } }, { status: 201 });
  };

  await api.createIndustryTrackingEvent(41, statusChange);
});
