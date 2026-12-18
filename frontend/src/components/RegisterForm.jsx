import React, { useState } from 'react';
import { register } from '../services/api.js';
export default function RegisterForm({ onDone }) {
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [passwordConfirmation, setPasswordConfirmation] = useState('');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  const submit = async (e) => {
    e.preventDefault();
    setError('');

    if (password !== passwordConfirmation) {
      setError('تکرار رمز عبور با رمز اصلی مطابقت ندارد.');
      return;
    }

    setLoading(true);

    try {
      const result = await register({
        name,
        email,
        password,
        password_confirmation: passwordConfirmation,
      });

      if (result.success) {
        onDone(result.user);
      }
    } catch (err) {
      setError(
        Object.values(err.errors || {}).flat()[0] ||
        err.message ||
        'ثبت‌نام انجام نشد.'
      );
    } finally {
      setLoading(false);
    }
  };

  return (
    <form className="form" onSubmit={submit}>
      {error && (
        <p className="notice" role="alert">
          {error}
        </p>
      )}

      <label>
        نام و نام خانوادگی
        <input
          type="text"
          value={name}
          onChange={(e) => setName(e.target.value)}
          autoComplete="name"
          required
        />
      </label>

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

      <label>
        رمز عبور
        <input
          type="password"
          value={password}
          onChange={(e) => setPassword(e.target.value)}
          autoComplete="new-password"
          minLength={8}
          required
        />
      </label>

      <label>
        تکرار رمز عبور
        <input
          type="password"
          value={passwordConfirmation}
          onChange={(e) => setPasswordConfirmation(e.target.value)}
          autoComplete="new-password"
          minLength={8}
          required
        />
      </label>

      <button
        className="btn btn-primary btn-block"
        type="submit"
        disabled={loading}
      >
        {loading ? 'در حال ثبت‌نام...' : 'ایجاد حساب دانشجویی'}
      </button>
    </form>
  );
}
