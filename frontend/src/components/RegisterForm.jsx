import React, { useEffect, useState } from 'react';
import { getAcademicGroups, register } from '../services/api.js';
export default function RegisterForm({ onDone }) {
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [passwordConfirmation, setPasswordConfirmation] = useState('');
  const [academicGroup, setAcademicGroup] = useState('');
  const [groups, setGroups] = useState([]);
  const [groupsLoading, setGroupsLoading] = useState(true);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    let mounted = true;

    getAcademicGroups()
      .then((result) => {
        if (mounted) setGroups(result.groups || []);
      })
      .catch((requestError) => {
        if (mounted) setError(requestError.message || 'دریافت گروه‌های آموزشی ممکن نشد.');
      })
      .finally(() => {
        if (mounted) setGroupsLoading(false);
      });

    return () => { mounted = false; };
  }, []);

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
        academic_group: academicGroup,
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
        گروه آموزشی
        <select
          value={academicGroup}
          onChange={(event) => setAcademicGroup(event.target.value)}
          required
          disabled={groupsLoading || groups.length === 0}
        >
          <option value="">{groupsLoading ? 'در حال دریافت گروه‌ها...' : 'انتخاب گروه آموزشی'}</option>
          {groups.filter((group) => group.is_active).map((group) => (
            <option key={group.id} value={group.name}>{group.name}</option>
          ))}
        </select>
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
        disabled={loading || groupsLoading || groups.length === 0}
      >
        {loading ? 'در حال ثبت‌نام...' : 'ایجاد حساب دانشجویی'}
      </button>
    </form>
  );
}
