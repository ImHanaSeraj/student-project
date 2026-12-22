import React, { useState } from 'react';
import { Check, LoaderCircle, AlertCircle } from 'lucide-react';
import { STEPS } from '../data/content.js';
import { getProposalTracking } from '../services/api.js';

const stageIndex = (tracking) => {
  switch (tracking.status) {
    case 'draft': return 0;
    case 'submitted':
    case 'supervisor_review': return 1;
    case 'revision_requested': return tracking.revision_stage === 'department_head' ? 2 : 1;
    case 'supervisor_approved':
    case 'department_review': return 2;
    case 'approved':
    case 'rejected': return 3;
    default: return 0;
  }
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

  const activeStep = result ? stageIndex(result) : -1;

  return (
    <form className="form" onSubmit={submit}>
      <label>
        کد رهگیری پروپوزال
        <input value={code} onChange={(event) => setCode(event.target.value)} inputMode="text" dir="ltr" placeholder="کد درج‌شده پس از ثبت" required />
      </label>
      <button className="btn btn-primary btn-block" type="submit" disabled={loading}>
        {loading ? <><LoaderCircle size={17} className="proposal-loading-icon" /> در حال پیگیری...</> : 'پیگیری'}
      </button>
      {error && <p className="notice" role="alert"><AlertCircle size={17} /> {error}</p>}
      {result && (
        <div className="track-result" aria-live="polite">
          <p className="notice">وضعیت <b dir="ltr">{result.tracking_code}</b>: <strong>{result.status_label}</strong></p>
          <p>{result.title}</p>
          <ul>
            {STEPS.map((step, index) => (
              <li key={step.title} className={index < activeStep ? 'done' : index === activeStep ? 'current' : ''}>
                <span>{index < activeStep ? <Check size={14} /> : index + 1}</span>
                {result.status === 'rejected' && index === 3 ? 'نتیجه نهایی (رد)' : step.title}
              </li>
            ))}
          </ul>
          {result.submitted_at && <small>تاریخ ثبت: {new Date(result.submitted_at).toLocaleDateString('fa-IR')}</small>}
        </div>
      )}
    </form>
  );
}
