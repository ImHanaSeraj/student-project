import React, { useState } from 'react';
import { changePassword } from '../services/api.js';

const getFieldError = (error, field) => error.errors?.[field]?.[0];

export default function PasswordChangeForm({ onComplete }) {
  const [currentPassword, setCurrentPassword] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  const submit = async (event) => {
    event.preventDefault();
    setError('');
    if (password !== confirmation) {
      setError('تکرار رمز عبور جدید با آن مطابقت ندارد.');
      return;
    }

    setLoading(true);
    try {
      const result = await changePassword({
        current_password: currentPassword,
        password,
        password_confirmation: confirmation,
      });
      onComplete?.(result);
    } catch (requestError) {
      setError(
        getFieldError(requestError, 'current_password')
          || getFieldError(requestError, 'password')
          || requestError.message
          || 'تغییر رمز عبور انجام نشد.',
      );
    } finally {
      setLoading(false);
    }
  };

  return (
    <form className="form account-password-form" onSubmit={submit}>
      <p className="account-password-hint">رمز جدید باید دست‌کم ۱۲ نویسه و شامل حروف کوچک و بزرگ، عدد و نماد باشد. پس از تغییر، نشست‌های قبلی بسته می‌شوند و باید دوباره وارد شوید.</p>
      {error && <p className="notice" role="alert">{error}</p>}
      <label>
        رمز عبور فعلی
        <input type="password" autoComplete="current-password" value={currentPassword} onChange={(event) => setCurrentPassword(event.target.value)} required />
      </label>
      <label>
        رمز عبور جدید
        <input type="password" autoComplete="new-password" minLength={12} value={password} onChange={(event) => setPassword(event.target.value)} required />
      </label>
      <label>
        تکرار رمز عبور جدید
        <input type="password" autoComplete="new-password" minLength={12} value={confirmation} onChange={(event) => setConfirmation(event.target.value)} required />
      </label>
      <button className="btn btn-primary btn-block" type="submit" disabled={loading}>
        {loading ? 'در حال تغییر رمز...' : 'تغییر رمز عبور'}
      </button>
    </form>
  );
}
