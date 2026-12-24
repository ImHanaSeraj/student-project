function getStorage(name) {
  try {
    return globalThis[name];
  } catch {
    return undefined;
  }
}

function getCrossTabLocks() {
  try {
    return globalThis.navigator?.locks;
  } catch {
    return undefined;
  }
}

function storageKeys(fingerprint) {
  return {
    shared: `student-project:proposal-idempotency:${fingerprint}`,
    tab: `student-project:proposal-idempotency-intent:${fingerprint}`,
  };
}

function createUuid(cryptoApi = globalThis.crypto) {
  if (typeof cryptoApi?.randomUUID === 'function') return cryptoApi.randomUUID();
  if (typeof cryptoApi?.getRandomValues !== 'function') {
    throw new Error('ساخت شناسه امن برای ارسال پروپوزال امکان‌پذیر نیست.');
  }

  const bytes = cryptoApi.getRandomValues(new Uint8Array(16));
  bytes[6] = (bytes[6] & 0x0f) | 0x40;
  bytes[8] = (bytes[8] & 0x3f) | 0x80;
  const hex = [...bytes].map((value) => value.toString(16).padStart(2, '0')).join('');
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

async function fingerprintPayload(studentId, payload, cryptoApi = globalThis.crypto) {
  if (!cryptoApi?.subtle || typeof TextEncoder === 'undefined') {
    throw new Error('بررسی امن تکرار درخواست در این مرورگر پشتیبانی نمی‌شود.');
  }

  // Storage contains only this digest and operation metadata, never proposal text.
  const bytes = new TextEncoder().encode(JSON.stringify({ studentId: String(studentId), payload }));
  const digest = await cryptoApi.subtle.digest('SHA-256', bytes);
  return [...new Uint8Array(digest)].map((value) => value.toString(16).padStart(2, '0')).join('');
}

function readRecord(storage, key, fingerprint) {
  let raw;
  try {
    raw = storage.getItem(key);
  } catch {
    throw new Error('وضعیت امن ارسال در مرورگر قابل خواندن نیست؛ برای جلوگیری از ثبت تکراری، ارسال متوقف شد.');
  }
  if (!raw) return null;

  try {
    const value = JSON.parse(raw);
    if (value?.fingerprint !== fingerprint || typeof value?.key !== 'string') {
      throw new Error('invalid record');
    }
    // Older builds stored only key+fingerprint while a request was pending.
    // Treat that state as ambiguous/pending rather than risking a new Proposal.
    if (value.status === undefined) {
      return { ...value, status: 'pending', startedAt: 0, completedAt: 0 };
    }
    if (!['pending', 'succeeded', 'rejected'].includes(value.status)
      || !Number.isFinite(value.startedAt)
      || !Number.isFinite(value.completedAt)) {
      throw new Error('invalid record');
    }
    return value;
  } catch {
    throw new Error('وضعیت ذخیره‌شدهٔ ارسال معتبر نیست؛ برای جلوگیری از ثبت تکراری، ارسال متوقف شد.');
  }
}

function writeRecord(storage, key, record) {
  try {
    storage.setItem(key, JSON.stringify(record));
  } catch {
    throw new Error('وضعیت امن ارسال در مرورگر ذخیره نشد؛ درخواست برای جلوگیری از ثبت تکراری ارسال نشد.');
  }
}

function readTabIntent(storage, key, fingerprint, startedAt) {
  let raw;
  try {
    raw = storage.getItem(key);
  } catch {
    throw new Error('وضعیت retry این تب قابل خواندن نیست؛ برای جلوگیری از ثبت تکراری، ارسال متوقف شد.');
  }
  if (!raw) return { fingerprint, startedAt, key: null };

  try {
    const intent = JSON.parse(raw);
    if (intent?.fingerprint !== fingerprint || !Number.isFinite(intent.startedAt)) {
      throw new Error('invalid intent');
    }
    return intent;
  } catch {
    throw new Error('وضعیت retry این تب معتبر نیست؛ برای جلوگیری از ثبت تکراری، ارسال متوقف شد.');
  }
}

function writeTabIntent(storage, key, intent) {
  try {
    storage.setItem(key, JSON.stringify(intent));
  } catch {
    throw new Error('شناسهٔ retry در این تب ذخیره نشد؛ درخواست ارسال نشد.');
  }
}

function clearTabIntent(storage, key) {
  try {
    storage.removeItem(key);
  } catch {
    throw new Error('وضعیت retry پاک نشد؛ برای جلوگیری از ثبت تکراری، ارسال بعدی متوقف شد.');
  }
}

function requireCrossTabCapabilities(storage, tabStorage, locks) {
  if (!storage || typeof storage.getItem !== 'function'
    || typeof storage.setItem !== 'function' || typeof storage.removeItem !== 'function'
    || !tabStorage || typeof tabStorage.getItem !== 'function'
    || typeof tabStorage.setItem !== 'function' || typeof tabStorage.removeItem !== 'function'
    || typeof locks?.request !== 'function') {
    throw new Error('ارسال امن میان تب‌ها در این مرورگر پشتیبانی نمی‌شود؛ برای جلوگیری از ثبت تکراری، فرم در دسترس نیست. از مرورگر به‌روز با Web Locks و ذخیره‌سازی فعال استفاده کنید.');
  }
}

function isDefinitiveClientRejection(error) {
  return Number.isInteger(error?.status) && error.status >= 400 && error.status < 500;
}

function preciseNow() {
  try {
    const performanceApi = globalThis.performance;
    if (Number.isFinite(performanceApi?.timeOrigin) && typeof performanceApi?.now === 'function') {
      return performanceApi.timeOrigin + performanceApi.now();
    }
  } catch {
    // Fall back to wall-clock milliseconds when high-resolution time is unavailable.
  }
  return Date.now();
}

/**
 * Holds a Web Lock from operation lookup through the full HTTP request and
 * state update. Other tabs that collide with the lock wait and reuse the same
 * key; independent submissions after a successful response get a new key.
 */
function hasOwnOption(options, name) {
  return Object.prototype.hasOwnProperty.call(options, name);
}

export async function submitProposalIdempotently(studentId, payload, sendRequest, options = {}) {
  const suppliedOptions = options ?? {};
  // Preserve explicit undefined overrides so tests and callers can reliably
  // represent unavailable browser capabilities instead of falling back to a
  // different global environment via destructuring defaults.
  const storage = hasOwnOption(suppliedOptions, 'storage')
    ? suppliedOptions.storage
    : getStorage('localStorage');
  const tabStorage = hasOwnOption(suppliedOptions, 'tabStorage')
    ? suppliedOptions.tabStorage
    : getStorage('sessionStorage');
  const locks = hasOwnOption(suppliedOptions, 'locks')
    ? suppliedOptions.locks
    : getCrossTabLocks();
  const cryptoApi = hasOwnOption(suppliedOptions, 'cryptoApi')
    ? suppliedOptions.cryptoApi
    : globalThis.crypto;
  const now = suppliedOptions.now ?? preciseNow;

  requireCrossTabCapabilities(storage, tabStorage, locks);
  if (typeof sendRequest !== 'function') throw new TypeError('sendRequest must be a function');

  // Record when this tab's intent began before awaiting WebCrypto. A tab that
  // started during another request can then recognize the winner even if its
  // digest completes only after that request has returned.
  const intentStartedAt = now();
  const fingerprint = await fingerprintPayload(studentId, payload, cryptoApi);
  const { shared: sharedKey, tab: tabKey } = storageKeys(fingerprint);
  const intent = readTabIntent(tabStorage, tabKey, fingerprint, intentStartedAt);
  if (!Number.isFinite(intent.startedAt)) intent.startedAt = intentStartedAt;
  writeTabIntent(tabStorage, tabKey, intent);

  let waitedOnAnotherSubmission = false;
  const immediateResult = await locks.request(
    sharedKey,
    { mode: 'exclusive', ifAvailable: true },
    async (lock) => {
      if (!lock) {
        waitedOnAnotherSubmission = true;
        return undefined;
      }
      return executeSubmission(false);
    },
  );

  if (!waitedOnAnotherSubmission) return immediateResult;
  return locks.request(sharedKey, { mode: 'exclusive' }, () => executeSubmission(true));

  async function executeSubmission(joinInFlightOperation) {
    const existing = readRecord(storage, sharedKey, fingerprint);
    let key;
    let operationStartedAt;

    if (joinInFlightOperation) {
      if (!existing) {
        throw new Error('عملیات هم‌زمان وضعیت مشترک ندارد؛ درخواست برای جلوگیری از ثبت تکراری ارسال نشد.');
      }
      key = existing.key;
      operationStartedAt = existing.startedAt;
    } else if (intent.key) {
      // This tab is retrying an operation whose response may have been lost.
      key = intent.key;
      operationStartedAt = existing?.key === key ? existing.startedAt : intent.startedAt;
    } else if (existing?.status === 'pending'
      || (existing && intent.startedAt <= existing.completedAt)) {
      // A pending/ambiguous operation or a tab intent that began before the
      // prior tab completed must join the same server-side idempotency key.
      key = existing.key;
      operationStartedAt = existing.startedAt;
    } else {
      // A fresh deliberate action after success/rejection is a new operation.
      key = createUuid(cryptoApi);
      operationStartedAt = intent.startedAt;
    }

    const pendingRecord = {
      fingerprint,
      key,
      status: 'pending',
      startedAt: operationStartedAt,
      completedAt: 0,
    };
    writeRecord(storage, sharedKey, pendingRecord);
    intent.key = key;
    writeTabIntent(tabStorage, tabKey, intent);

    let result;
    try {
      result = await sendRequest(key);
    } catch (error) {
      if (isDefinitiveClientRejection(error)) {
        writeRecord(storage, sharedKey, {
          ...pendingRecord,
          status: 'rejected',
          completedAt: now(),
        });
        clearTabIntent(tabStorage, tabKey);
      }
      // Network errors and server errors are ambiguous: retain the pending key.
      throw error;
    }

    // Keep the succeeded record as a tombstone until a later deliberate intent
    // replaces it. A queued tab can still replay this key after the first
    // request returns; it never invents a fresh key for that same operation.
    writeRecord(storage, sharedKey, {
      ...pendingRecord,
      status: 'succeeded',
      completedAt: now(),
    });
    clearTabIntent(tabStorage, tabKey);
    return result;
  }
}

export async function runOnce(lockRef, operation) {
  if (lockRef.current) return false;
  lockRef.current = true;
  try {
    await operation();
    return true;
  } finally {
    lockRef.current = false;
  }
}
