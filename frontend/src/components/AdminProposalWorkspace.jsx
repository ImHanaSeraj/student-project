import { useEffect, useMemo, useRef, useState } from 'react';
import { Clock3, Download, ExternalLink, FileText, Filter, Search, X } from 'lucide-react';
import { downloadAdminProposalFile, getAdminProposal, getAdminProposals } from '../services/api.js';
import useModalAccessibility from '../hooks/useModalAccessibility.js';
import { getEmptyListMessage } from '../lib/emptyListMessage.js';

const STATUS = {
  draft: 'پیش‌نویس', submitted: 'ثبت‌شده', supervisor_review: 'در انتظار استاد',
  revision_requested: 'نیازمند اصلاح', supervisor_approved: 'در انتظار مدیر گروه',
  department_review: 'بررسی مدیر گروه', approved: 'تأیید نهایی', rejected: 'رد نهایی',
};
const DECISION = { approved: 'تأیید شد', rejected: 'رد نهایی', revision_requested: 'درخواست اصلاح', pending: 'در انتظار بررسی' };
const faNumber = (value) => Number(value || 0).toLocaleString('fa-IR');
const dateTime = (value) => value ? new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)) : '—';

export default function AdminProposalWorkspace({ groups = [] }) {
  const [filters, setFilters] = useState({ q: '', status: '', group_id: '' });
  const [page, setPage] = useState(1);
  const [sort, setSort] = useState({ by: 'created_at', direction: 'desc' });
  const [result, setResult] = useState({ proposals: [], pagination: { current_page: 1, last_page: 1, total: 0 } });
  const [loading, setLoading] = useState(true);
  const [hasLoadedResult, setHasLoadedResult] = useState(false);
  const [retryKey, setRetryKey] = useState(0);
  const [listError, setListError] = useState('');
  const [error, setError] = useState('');
  const [selected, setSelected] = useState(null);
  const detailDialogRef = useRef(null);
  const [detail, setDetail] = useState(null);
  const [detailLoading, setDetailLoading] = useState(false);
  const [fileBusy, setFileBusy] = useState(null);

  useModalAccessibility({
    open: Boolean(selected),
    containerRef: detailDialogRef,
    onEscape: () => setSelected(null),
  });

  useEffect(() => {
    let cancelled = false;
    const timer = window.setTimeout(() => {
      setLoading(true);
      getAdminProposals({ ...filters, sort_by: sort.by, sort_direction: sort.direction, page, per_page: 15 })
        .then((data) => { if (!cancelled) { setResult(data); setHasLoadedResult(true); setListError(''); } })
        .catch((requestError) => { if (!cancelled) setListError(requestError.message || 'دریافت پروپوزال‌ها ناموفق بود.'); })
        .finally(() => { if (!cancelled) setLoading(false); });
    }, filters.q ? 220 : 0);
    return () => { cancelled = true; window.clearTimeout(timer); };
  }, [filters, page, sort, retryKey]);

  useEffect(() => {
    if (!selected) return undefined;
    let cancelled = false;
    setDetail(null);
    setDetailLoading(true);
    getAdminProposal(selected.id)
      .then((data) => { if (!cancelled) { setDetail(data); setError(''); } })
      .catch((requestError) => { if (!cancelled) setError(requestError.message || 'دریافت جزئیات پروپوزال ناموفق بود.'); })
      .finally(() => { if (!cancelled) setDetailLoading(false); });
    return () => { cancelled = true; };
  }, [selected]);

  const proposal = detail?.proposal;
  const timeline = useMemo(() => [
    ...(proposal?.approvals || []).map((item) => ({
      key: `approval-${item.id}`, date: item.reviewed_at, title: item.stage === 'supervisor' ? 'بررسی استاد راهنما' : 'بررسی مدیر گروه',
      description: `${item.reviewer?.name || 'بررسی‌کننده'} · ${DECISION[item.decision] || item.decision}${item.comments ? ` — ${item.comments}` : ''}`,
    })),
    ...(proposal?.industry_events || []).map((item) => ({
      key: `industry-${item.id}`, date: item.occurred_at, title: item.title || 'رویداد ارتباط با صنعت',
      description: [item.actor_name, item.description, item.outcome].filter(Boolean).join(' — '),
    })),
    ...(detail?.activity || []).map((item) => ({ key: `activity-${item.id}`, date: item.created_at, title: item.description, description: item.actor?.name || 'سامانه' })),
  ].sort((a, b) => new Date(a.date || 0) - new Date(b.date || 0)), [proposal, detail?.activity]);

  const changeFilter = (key, value) => { setFilters((current) => ({ ...current, [key]: value })); setPage(1); };
  const openDetails = (item) => { setSelected(item); setError(''); };
  const downloadFile = async (file) => {
    setFileBusy(file.id);
    try { await downloadAdminProposalFile(proposal.id, file.id, file.original_name); }
    catch (requestError) { setError(requestError.message || 'دریافت فایل ناموفق بود.'); }
    finally { setFileBusy(null); }
  };
  const emptyMessage = getEmptyListMessage({
    total: result.pagination.total,
    filters,
    empty: 'هنوز پروپوزالی در سامانه ثبت نشده است.',
    filtered: 'پروپوزالی با جست‌وجو یا فیلترهای انتخاب‌شده یافت نشد.',
    pageEmpty: 'در این صفحه پرونده‌ای برای نمایش وجود ندارد؛ صفحه‌بندی را بررسی کنید.',
  });

  return (
    <section className="admin-panel admin-proposal-workspace">
      <div className="admin-section-toolbar">
        <div className="admin-panel-heading"><div className="admin-panel-title"><span><FileText size={18} /></span><div><h2>پروپوزال‌ها و گردش‌کار</h2><p>{faNumber(result.pagination.total)} پرونده · فقط مشاهده، بدون تغییر تصمیم‌های علمی</p></div></div></div>
      </div>
      <div className="admin-filters admin-proposal-filters">
        <label className="admin-search"><Search size={18} /><input type="search" aria-label="جست‌وجوی پرونده‌های پروپوزال با عنوان، کد رهگیری، دانشجو یا استاد" value={filters.q} onChange={(event) => changeFilter('q', event.target.value)} placeholder="عنوان، کد رهگیری، دانشجو یا استاد..." /></label>
        <label><Filter size={15} /><select aria-label="فیلتر وضعیت پروپوزال‌ها" value={filters.status} onChange={(event) => changeFilter('status', event.target.value)}><option value="">همه وضعیت‌ها</option>{Object.entries(STATUS).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select></label>
        <select aria-label="مرتب‌سازی پروپوزال‌های سامانه بر اساس" value={sort.by} onChange={(event) => setSort((current) => ({ ...current, by: event.target.value }))}><option value="created_at">تاریخ ثبت</option><option value="submitted_at">تاریخ ارسال</option><option value="approved_at">تاریخ تأیید</option><option value="title">عنوان</option><option value="tracking_code">کد رهگیری</option><option value="student">دانشجو</option><option value="supervisor">استاد راهنما</option><option value="academic_group">گروه آموزشی</option><option value="status">وضعیت</option></select>
        <button className="admin-secondary-button" type="button" aria-label={`تغییر جهت مرتب‌سازی: اکنون ${sort.direction === 'asc' ? 'صعودی' : 'نزولی'}`} onClick={() => setSort((current) => ({ ...current, direction: current.direction === 'asc' ? 'desc' : 'asc' }))}>{sort.direction === 'asc' ? 'صعودی' : 'نزولی'}</button>
        <select aria-label="فیلتر گروه آموزشی" value={filters.group_id} onChange={(event) => changeFilter('group_id', event.target.value)}><option value="">همه گروه‌ها</option>{groups.map((group) => <option key={group.id} value={group.id}>{group.name}</option>)}</select>
      </div>
      {error && <div className="admin-inline-error" role="alert">{error}<button type="button" onClick={() => setError('')} aria-label="بستن"><X size={15} /></button></div>}
      {listError && <div className="admin-inline-error" role="alert"><span>{listError}</span><button className="admin-secondary-button" type="button" onClick={() => setRetryKey((value) => value + 1)} disabled={loading}>تلاش مجدد</button></div>}
      {loading && !hasLoadedResult ? <div className="admin-empty-state" role="status">در حال دریافت پرونده‌ها…</div> : result.proposals.length ? (
        <div className="admin-table-wrap"><table className="admin-proposal-table"><caption className="sr-only">پرونده‌های پروپوزال سامانه، صفحه {page}</caption><thead><tr><th scope="col" aria-sort={['title', 'tracking_code'].includes(sort.by) ? (sort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>پروپوزال / کد رهگیری</th><th scope="col" aria-sort={sort.by === 'student' ? (sort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>دانشجو</th><th scope="col" aria-sort={sort.by === 'supervisor' ? (sort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>استاد راهنما</th><th scope="col" aria-sort={sort.by === 'academic_group' ? (sort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>گروه آموزشی</th><th scope="col" aria-sort={sort.by === 'status' ? (sort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>وضعیت</th><th scope="col" aria-sort={['created_at', 'submitted_at', 'approved_at'].includes(sort.by) ? (sort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>ثبت</th><th scope="col">جزئیات</th></tr></thead>
          <tbody>{result.proposals.map((item) => <tr key={item.id}><td><strong>{item.title}</strong><small dir="ltr">{item.tracking_code || '—'}</small></td><td>{item.student?.name || '—'}</td><td>{item.supervisor?.name || 'تخصیص‌نیافته'}</td><td>{item.academic_group || '—'}</td><td><span className={`admin-proposal-status status-${item.status}`}>{STATUS[item.status] || item.status}</span></td><td>{dateTime(item.created_at)}</td><td><button className="admin-secondary-button" type="button" aria-label={`مشاهده جزئیات ${item.title}`} onClick={() => openDetails(item)}><ExternalLink size={15} /> مشاهده</button></td></tr>)}</tbody>
        </table></div>
      ) : loading ? <div className="admin-empty-state" role="status">در حال به‌روزرسانی پرونده‌ها…</div> : listError ? null : <div className="admin-empty-state"><span><FileText size={24} /></span><p>{emptyMessage}</p></div>}
      <div className="admin-pagination"><span>{faNumber(result.pagination.total)} پرونده · صفحهٔ {faNumber(page)} از {faNumber(result.pagination.last_page || 1)}</span><div><button type="button" disabled={page <= 1 || loading} onClick={() => setPage((value) => value - 1)} aria-label="صفحه قبل">›</button><button type="button" disabled={page >= result.pagination.last_page || loading} onClick={() => setPage((value) => value + 1)} aria-label="صفحه بعد">‹</button></div></div>
      {selected && <div className="admin-modal-backdrop" onMouseDown={(event) => { if (event.target === event.currentTarget) setSelected(null); }}><section ref={detailDialogRef} className="admin-modal admin-proposal-detail" role="dialog" aria-modal="true" aria-labelledby="admin-proposal-detail-title" tabIndex={-1}><header><div><span><FileText size={18} /></span><div><h2 id="admin-proposal-detail-title" tabIndex={-1} data-dialog-initial-focus>{proposal?.title || selected.title || 'جزئیات پروپوزال'}</h2><p><bdi dir="ltr">{proposal?.tracking_code || selected.tracking_code}</bdi> · {STATUS[proposal?.status || selected.status] || selected.status}</p></div></div><button type="button" onClick={() => setSelected(null)} aria-label="بستن جزئیات"><X size={19} /></button></header>
          {detailLoading ? <div className="admin-empty-state" role="status">در حال بارگذاری جزئیات…</div> : proposal && <div className="admin-proposal-detail-body">
            <div className="admin-proposal-facts"><span><small>دانشجو</small><strong>{proposal.student?.name || '—'}</strong><small dir="ltr">{proposal.student?.email}</small></span><span><small>استاد راهنما</small><strong>{proposal.supervisor?.name || 'تخصیص‌نیافته'}</strong></span><span><small>گروه آموزشی</small><strong>{proposal.academic_group || '—'}</strong></span><span><small>سال / نیمسال</small><strong>{[proposal.academic_year, proposal.academic_semester].filter(Boolean).join(' / ') || '—'}</strong></span></div>
            <DetailField title="شرح کوتاه" value={proposal.short_description} /><DetailField title="اهداف" value={proposal.objectives} /><DetailField title="شرح پروژه" value={proposal.project_description} /><DetailField title="روش اجرا" value={proposal.methodology} />
            <div className="admin-proposal-facts"><span><small>شروع</small><strong>{proposal.start_date || '—'}</strong></span><span><small>پایان پیش‌بینی‌شده</small><strong>{proposal.expected_end_date || '—'}</strong></span></div>
            <section><h3><Clock3 size={16} /> تاریخچهٔ گردش‌کار و فعالیت</h3>{timeline.length ? <ol className="admin-proposal-timeline">{timeline.map((item) => <li key={item.key}><time>{dateTime(item.date)}</time><strong>{item.title}</strong><p>{item.description}</p></li>)}</ol> : <p className="admin-muted">سابقه‌ای برای این پرونده ثبت نشده است.</p>}</section>
            <section><h3><FileText size={16} /> فایل‌ها و مستندات</h3>{proposal.files?.length ? <ul className="admin-proposal-files">{proposal.files.map((file) => <li key={file.id}><span>{file.original_name}<small>{file.file_type} · {faNumber(Math.ceil((file.file_size || 0) / 1024))} کیلوبایت</small></span><button type="button" className="admin-secondary-button" disabled={fileBusy === file.id} onClick={() => downloadFile(file)}><Download size={15} />{fileBusy === file.id ? 'در حال دریافت…' : 'دریافت'}</button></li>)}</ul> : <p className="admin-muted">فایلی پیوست نشده است.</p>}</section>
          </div>}
        </section></div>}
    </section>
  );
}

function DetailField({ title, value }) {
  if (!value) return null;
  return <section className="admin-proposal-text"><h3>{title}</h3><p>{value}</p></section>;
}
