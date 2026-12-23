import React, { useState } from 'react';
import { AlertCircle, Check, LoaderCircle, X } from 'lucide-react';
import { getProposalTracking } from '../services/api.js';

const formatDate = (value) => {
  if (!value) return null;
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? null : date.toLocaleString('fa-IR');
};

const stateIcon = (state, index) => {
  if (state === 'done') return <Check size={14} />;
  if (state === 'rejected') return <X size={14} />;
  return index + 1;
};

export default function TrackForm() {
  const [code, setCode] = useState('');
  const [result, setResult] = useState(null);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  const submit = async (event) => {
    event.preventDefault();
    setError('');
    setResult(null);
    setLoading(true);
    try {
      const response = await getProposalTracking(code);
      setResult(response.tracking);
    } catch (requestError) {
      setError(requestError.status === 404
        ? 'پروپوزالی با این کد رهگیری پیدا نشد.'
        : requestError.message || 'پیگیری پروپوزال انجام نشد.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <form className="form" onSubmit={submit}>
      <label>
        کد رهگیری پروپوزال
        <input
          value={code}
          onChange={(event) => setCode(event.target.value.toUpperCase())}
          inputMode="text"
          dir="ltr"
          autoComplete="off"
          maxLength={15}
          pattern="SP-[A-Z0-9]{12}"
          title="کد رهگیری با SP- و ۱۲ حرف یا رقم وارد شود"
          placeholder="SP-XXXXXXXXXXXX"
          required
        />
      </label>
      <button className="btn btn-primary btn-block" type="submit" disabled={loading}>
        {loading ? <><LoaderCircle size={17} className="proposal-loading-icon" /> در حال پیگیری...</> : 'پیگیری'}
      </button>
      {error && <p className="notice" role="alert"><AlertCircle size={17} /> {error}</p>}
      {result && (
        <section className="track-result" aria-live="polite" aria-label="نتیجهٔ پیگیری پروپوزال">
          <p className="notice">
            وضعیت <b dir="ltr">{result.tracking_code}</b>: <strong>{result.status_label}</strong>
          </p>
          <h3>مراحل گردش‌کار</h3>
          <ol className="track-workflow">
            {result.workflow.map((step, index) => (
              <li key={step.stage} className={step.state}>
                <span aria-hidden="true">{stateIcon(step.state, index)}</span>
                <span>{step.label}</span>
              </li>
            ))}
          </ol>
          <h3>تاریخچهٔ ثبت‌شده</h3>
          {result.history.length ? (
            <ol className="track-history">
              {result.history.map((event, index) => (
                <li key={`${event.type}-${event.stage}-${event.occurred_at}-${index}`}>
                  <strong>{event.label}</strong>
                  {formatDate(event.occurred_at) && <time dateTime={event.occurred_at}>{formatDate(event.occurred_at)}</time>}
                </li>
              ))}
            </ol>
          ) : <p className="track-history-empty">هنوز رویداد تاریخی دیگری ثبت نشده است.</p>}
        </section>
      )}
    </form>
  );
}
