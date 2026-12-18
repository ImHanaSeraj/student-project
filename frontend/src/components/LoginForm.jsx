import React, { useState } from 'react';
import { login } from '../services/api.js';

export default function LoginForm({ hint, onDone }) {
  const [email, setEmail] = useState('');
  const [pass, setPass] = useState('');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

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

  return (
    <form className="form" onSubmit={submit}>
      {hint && <p className="notice">{hint}</p>}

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
          autoComplete="username"
          required
        />
      </label>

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

      <button
        className="btn btn-primary btn-block"
        type="submit"
        disabled={loading}
      >
        {loading ? 'در حال ورود...' : 'ورود'}
      </button>
    </form>
  );
}
