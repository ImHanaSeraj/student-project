import React, { useState } from 'react';

export default function LoginForm({ hint, onDone }) {
  const [user, setUser] = useState('');
  const [pass, setPass] = useState('');
  const [sent, setSent] = useState(false);

  const submit = (e) => {
    e.preventDefault();
    if (!user.trim() || !pass) return;
    setSent(true);
    setTimeout(onDone, 1400);
  };

  if (sent) return <p className="notice ok">ورود آزمایشی انجام شد. (اتصال به سرور در مرحله‌ی بعد انجام می‌شود.)</p>;

  return (
    <form className="form" onSubmit={submit}>
      {hint && <p className="notice">{hint}</p>}
      <label>
        کد دانشجویی / نام کاربری
        <input value={user} onChange={(e) => setUser(e.target.value)} autoComplete="username" required />
      </label>
      <label>
        رمز عبور
        <input type="password" value={pass} onChange={(e) => setPass(e.target.value)} autoComplete="current-password" required />
      </label>
      <button className="btn btn-primary btn-block" type="submit">ورود</button>
    </form>
  );
}
