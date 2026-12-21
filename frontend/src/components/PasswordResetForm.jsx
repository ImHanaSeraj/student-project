import React, { useState } from 'react';
import { resetPassword } from '../services/api.js';

export default function PasswordResetForm({ token, email, onResetComplete, onBackToLogin }) {
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');
  const [loading, setLoading] = useState(false);

  const submit = async (event) => {
    event.preventDefault();
    setError('');
    setSuccess('');
    if (password !== confirmation) {
      setError('تکرار رمز عبور با آن مطابقت ندارد.');
      return;
    }
    if (!token || !email) {
      setError('پیوند بازیابی ناقص است. از صفحه ورود درخواست پیوند تازه کنید.');
      return;
    }

    setLoading(true);
    try {
      const result = await resetPassword({
        token,
        email,
        password,
        password_confirmation: confirmation,
      });
      setSuccess(result.message || 'رمز عبور بازنشانی شد.');
      onResetComplete?.(result);
      setPassword('');
      setConfirmation('');
    } catch (requestError) {
      setError(
        requestError.errors?.email?.[0]
          || requestError.errors?.password?.[0]
          || requestError.message
          || 'بازنشانی رمز عبور انجام نشد.',
      );
    } finally {
      setLoading(false);
    }
  };

  return (
    <section className="password-reset-page" dir="rtl">
      <div className="password-reset-card">
        <span className="password-reset-eyebrow">امنیت حساب کاربری</span>
        <h1>تنظیم رمز عبور جدید</h1>
        <p>یک رمز تازه انتخاب کنید. پس از بازنشانی، نشست‌های قبلی حساب باطل می‌شوند.</p>
        {error && <p className="notice" role="alert">{error}</p>}
        {success ? (
          <>
            <p className="notice password-reset-success" role="status">{success}</p>
            <button className="btn btn-primary btn-block" type="button" onClick={onBackToLogin}>رفتن به ورود</button>
          </>
        ) : (
          <form className="form" onSubmit={submit}>
            <label>ایمیل حساب<input type="email" value={email || ''} readOnly autoComplete="email" dir="ltr" /></label>
            <label>رمز عبور جدید<input type="password" value={password} onChange={(event) => setPassword(event.target.value)} minLength={12} autoComplete="new-password" required /></label>
            <label>تکرار رمز عبور جدید<input type="password" value={confirmation} onChange={(event) => setConfirmation(event.target.value)} minLength={12} autoComplete="new-password" required /></label>
            <small className="account-password-hint">حداقل ۱۲ نویسه، همراه با حروف کوچک و بزرگ، عدد و نماد.</small>
            <button className="btn btn-primary btn-block" type="submit" disabled={loading}>{loading ? 'در حال ذخیره...' : 'ذخیره رمز جدید'}</button>
            <button className="auth-text-button" type="button" onClick={onBackToLogin}>بازگشت به ورود و درخواست پیوند تازه</button>
          </form>
        )}
      </div>
    </section>
  );
}
