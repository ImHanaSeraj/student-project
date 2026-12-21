import React, { useState } from 'react';
import { login, requestPasswordReset } from '../services/api.js';

export default function LoginForm({ hint, onDone }) {
  const [email, setEmail] = useState('');
  const [pass, setPass] = useState('');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [recoveryMode, setRecoveryMode] = useState(false);
  const [notice, setNotice] = useState('');

  const submit = async (e) => {
    e.preventDefault();

    if (!email.trim() || !pass) return;

    setLoading(true);
    setError('');

    try {
      const result = await login(email.trim(), pass);

      if (result.success) {
        onDone(result.user);
      }
    } catch (err) {
      setError(
        err.errors?.email?.[0] ||
        err.message ||
        'ورود انجام نشد. دوباره تلاش کنید.'
      );
    } finally {
      setLoading(false);
    }
  };

  const sendRecoveryLink = async (event) => {
    event.preventDefault();
    if (!email.trim()) return;
    setLoading(true);
    setError('');
    setNotice('');
    try {
      const result = await requestPasswordReset(email);
      setNotice(result.message);
    } catch (requestError) {
      setError(requestError.errors?.email?.[0] || requestError.message || 'درخواست ارسال نشد. دوباره تلاش کنید.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <form className="form" onSubmit={recoveryMode ? sendRecoveryLink : submit}>
      {hint && <p className="notice" role="status">{hint}</p>}
      {recoveryMode && <p className="account-password-hint">اگر حسابی با این ایمیل وجود داشته باشد، راهنمای بازیابی برای آن ارسال می‌شود.</p>}
      {notice && <p className="notice" role="status">{notice}</p>}

      {error && (
        <p className="notice" role="alert">
          {error}
        </p>
      )}

      <label>
        ایمیل
        <input
          type="email"
          value={email}
          onChange={(e) => setEmail(e.target.value)}
          autoComplete="email"
          required
        />
      </label>

      {!recoveryMode && (
        <>
          <label>
            رمز عبور
            <input
              type="password"
              value={pass}
              onChange={(e) => setPass(e.target.value)}
              autoComplete="current-password"
              required
            />
          </label>
          <button className="btn btn-primary btn-block" type="submit" disabled={loading}>
            {loading ? 'در حال ورود...' : 'ورود'}
          </button>
          <button className="auth-text-button" type="button" onClick={() => { setRecoveryMode(true); setError(''); setNotice(''); }}>
            رمز عبور را فراموش کرده‌اید؟
          </button>
        </>
      )}
      {recoveryMode && (
        <>
          <button className="btn btn-primary btn-block" type="submit" disabled={loading}>
            {loading ? 'در حال ارسال...' : 'ارسال راهنمای بازیابی'}
          </button>
          <button className="auth-text-button" type="button" onClick={() => { setRecoveryMode(false); setError(''); setNotice(''); }}>
            بازگشت به ورود
          </button>
        </>
      )}
    </form>
  );
}
