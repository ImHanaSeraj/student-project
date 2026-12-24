import test from 'node:test';
import assert from 'node:assert/strict';
import { webcrypto } from 'node:crypto';
import {
  runOnce,
  submitProposalIdempotently,
} from '../src/lib/proposalSubmissionIdempotency.js';

function makeStorage() {
  const values = new Map();
  return {
    values,
    getItem: (key) => values.get(key) ?? null,
    setItem: (key, value) => values.set(key, String(value)),
    removeItem: (key) => values.delete(key),
  };
}

function makeCrossTabLocks() {
  const tails = new Map();
  const active = new Set();
  return {
    request(name, options, operation) {
      if (options.ifAvailable && (active.has(name) || tails.has(name))) {
        return Promise.resolve().then(() => operation(null));
      }

      const previous = tails.get(name) ?? Promise.resolve();
      let release;
      const gate = new Promise((resolve) => { release = resolve; });
      const tail = previous.then(() => gate);
      tails.set(name, tail);
      return previous.then(async () => {
        active.add(name);
        try {
          return await operation({ name });
        } finally {
          active.delete(name);
          release();
          if (tails.get(name) === tail) tails.delete(name);
        }
      });
    },
  };
}

function options(shared, tab, locks, now = () => 1000) {
  return {
    storage: shared,
    tabStorage: tab,
    locks,
    cryptoApi: webcrypto,
    now,
  };
}

function httpError(status, message = `HTTP ${status}`) {
  return Object.assign(new Error(message), { status });
}

test('same-tab network failure after server commit retries with the same key and creates only once', async () => {
  const shared = makeStorage();
  const tab = makeStorage();
  const locks = makeCrossTabLocks();
  const callOptions = options(shared, tab, locks);
  const serverResults = new Map();
  const keys = [];
  let serverCreates = 0;
  let loseFirstResponse = true;

  const send = async (key) => {
    keys.push(key);
    if (!serverResults.has(key)) {
      serverCreates += 1;
      serverResults.set(key, { proposal: { id: 51 } });
    }
    if (loseFirstResponse) {
      loseFirstResponse = false;
      throw new TypeError('connection dropped after server commit');
    }
    return { ...serverResults.get(key), replayed: true };
  };

  await assert.rejects(
    submitProposalIdempotently(23, { title: 'same payload' }, send, callOptions),
    /connection dropped/,
  );
  const replay = await submitProposalIdempotently(23, { title: 'same payload' }, send, callOptions);

  assert.equal(keys.length, 2);
  assert.equal(keys[0], keys[1]);
  assert.equal(serverCreates, 1);
  assert.equal(replay.proposal.id, 51);
});

test('two tabs hold one key for the complete request cycle and the queued tab replays success', async () => {
  const shared = makeStorage();
  const tabOne = makeStorage();
  const tabTwo = makeStorage();
  const locks = makeCrossTabLocks();
  let clock = 100;
  const firstOptions = options(shared, tabOne, locks, () => clock);
  const secondOptions = options(shared, tabTwo, locks, () => clock);
  const payload = { title: 'same operation', keywords: ['one', 'two', 'three'] };
  const serverResults = new Map();
  const observedKeys = [];
  let creates = 0;
  let finishFirst;
  let notifyFirstStarted;
  const firstResponse = new Promise((resolve) => { finishFirst = resolve; });
  const firstStarted = new Promise((resolve) => { notifyFirstStarted = resolve; });

  const first = submitProposalIdempotently(23, payload, async (key) => {
    observedKeys.push(key);
    if (!serverResults.has(key)) {
      creates += 1;
      serverResults.set(key, { proposal: { id: 70 } });
    }
    notifyFirstStarted();
    await firstResponse;
    return { ...serverResults.get(key), replayed: false };
  }, firstOptions);

  await firstStarted;
  clock = 101;
  const second = submitProposalIdempotently(23, payload, async (key) => {
    observedKeys.push(key);
    if (!serverResults.has(key)) {
      creates += 1;
      serverResults.set(key, { proposal: { id: 70 } });
    }
    return { ...serverResults.get(key), replayed: true };
  }, secondOptions);

  clock = 102;
  finishFirst();
  const [firstResult, secondResult] = await Promise.all([first, second]);

  assert.equal(firstResult.proposal.id, 70);
  assert.equal(secondResult.proposal.id, 70);
  assert.equal(observedKeys.length, 2);
  assert.equal(observedKeys[0], observedKeys[1]);
  assert.equal(creates, 1);

  // A later, new user action after both successful responses gets a fresh key.
  clock = 200;
  const next = await submitProposalIdempotently(23, payload, async (key) => {
    observedKeys.push(key);
    return { proposal: { id: 71 } };
  }, firstOptions);
  assert.equal(next.proposal.id, 71);
  assert.notEqual(observedKeys[2], observedKeys[0]);
});

test('different pending payloads keep independent operation keys while form data changes and reverts', async () => {
  const shared = makeStorage();
  const tab = makeStorage();
  const callOptions = options(shared, tab, makeCrossTabLocks());
  const keys = new Map();
  const send = async (key, label) => {
    keys.set(label, key);
    throw new TypeError('offline; outcome is unknown');
  };

  await assert.rejects(submitProposalIdempotently(23, { title: 'A' }, (key) => send(key, 'A'), callOptions));
  await assert.rejects(submitProposalIdempotently(23, { title: 'B' }, (key) => send(key, 'B'), callOptions));
  await assert.rejects(submitProposalIdempotently(23, { title: 'A' }, (key) => send(key, 'A-retry'), callOptions));

  assert.notEqual(keys.get('A'), keys.get('B'));
  assert.equal(keys.get('A'), keys.get('A-retry'));
});

test('a definitive 4xx leaves no ambiguous operation and a later independent attempt gets a new key', async () => {
  const shared = makeStorage();
  const tab = makeStorage();
  const locks = makeCrossTabLocks();
  let clock = 100;
  const callOptions = options(shared, tab, locks, () => clock);
  const keys = [];

  await assert.rejects(
    submitProposalIdempotently(23, { title: 'retry after validation fix' }, async (key) => {
      keys.push(key);
      throw httpError(422);
    }, callOptions),
    /HTTP 422/,
  );

  clock = 200;
  await submitProposalIdempotently(23, { title: 'retry after validation fix' }, async (key) => {
    keys.push(key);
    return { proposal: { id: 72 } };
  }, callOptions);

  assert.notEqual(keys[0], keys[1]);
});

test('cross-tab submission fails closed when Web Locks or shared storage is unavailable', async () => {
  const tab = makeStorage();
  const locks = makeCrossTabLocks();
  let sendCount = 0;
  const send = async () => { sendCount += 1; return {}; };

  await assert.rejects(
    submitProposalIdempotently(23, { title: 'no locks' }, send, {
      storage: makeStorage(), tabStorage: tab, locks: undefined, cryptoApi: webcrypto,
    }),
    /Web Locks/,
  );
  await assert.rejects(
    submitProposalIdempotently(23, { title: 'no local storage' }, send, {
      storage: undefined, tabStorage: tab, locks, cryptoApi: webcrypto,
    }),
    /Web Locks/,
  );

  const inaccessibleStorage = {
    getItem() { throw new Error('storage access denied'); },
    setItem() {},
    removeItem() {},
  };
  await assert.rejects(
    submitProposalIdempotently(23, { title: 'storage access denied' }, send, {
      storage: inaccessibleStorage,
      tabStorage: makeStorage(),
      locks,
      cryptoApi: webcrypto,
    }),
    /قابل خواندن نیست/,
  );
  assert.equal(sendCount, 0);
});

test('submission lock drops an overlapping form submission and releases after completion', async () => {
  const lockRef = { current: false };
  let release;
  let runCount = 0;
  const pending = new Promise((resolve) => { release = resolve; });

  const first = runOnce(lockRef, async () => {
    runCount += 1;
    await pending;
  });
  const overlapping = await runOnce(lockRef, async () => { runCount += 1; });
  assert.equal(overlapping, false);
  assert.equal(runCount, 1);

  release();
  assert.equal(await first, true);
  assert.equal(lockRef.current, false);
  assert.equal(await runOnce(lockRef, async () => { runCount += 1; }), true);
  assert.equal(runCount, 2);
});
