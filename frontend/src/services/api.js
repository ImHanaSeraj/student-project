const API_BASE_URL = '/api';

function clearStoredAuth() {
  localStorage.removeItem('student_project_token');
  localStorage.removeItem('student_project_user');
  window.dispatchEvent(new Event('student-project:auth-expired'));
}

// =====================================================
// درخواست اصلی ارتباط با سرور
// =====================================================

async function request(endpoint, options = {}) {
  const { publicRequest = false, ...fetchOptions } = options;
  const token = localStorage.getItem('student_project_token');

  const headers = {
    Accept: 'application/json',
    ...options.headers,
  };

  const hasBody = options.body !== undefined && options.body !== null;

  const isFormData =
    typeof FormData !== 'undefined' &&
    options.body instanceof FormData;

  if (hasBody && !isFormData) {
    headers['Content-Type'] = 'application/json';
  }

  if (token && !publicRequest) {
    headers.Authorization = `Bearer ${token}`;
  }

  let response;

  try {
    response = await fetch(`${API_BASE_URL}${endpoint}`, {
      ...fetchOptions,
      headers,
    });
  } catch {
    throw new Error(
      'ارتباط با سرور برقرار نشد. اجرای بک‌اند و اتصال شبکه را بررسی کنید.'
    );
  }

  let data = {};

  try {
    const responseText = await response.text();

    if (responseText) {
      try {
        data = JSON.parse(responseText);
      } catch {
        data = { message: responseText };
      }
    }
  } catch {
    throw new Error('دریافت پاسخ از سرور با مشکل مواجه شد.');
  }

  if (!response.ok) {
    if (response.status === 401 || data.code === 'account_inactive') {
      clearStoredAuth();
    }

    const error = new Error(
      data.message || 'درخواست با خطا مواجه شد.'
    );

    error.status = response.status;
    error.errors = data.errors || {};
    error.data = data;

    throw error;
  }

  return data;
}

// =====================================================
// اعلان‌های داخلی
// =====================================================
export async function getInternalNotifications() {
  return request('/notifications', { method: 'GET', cache: 'no-store' });
}

export async function markInternalNotificationRead(id) {
  return request(`/notifications/${encodeURIComponent(id)}/read`, { method: 'POST' });
}

// =====================================================
// احراز هویت
// =====================================================

export async function register(data) {
  const result = await request('/register', {
    method: 'POST',
    body: JSON.stringify({
      name: data.name,
      email: data.email,
      password: data.password,
      password_confirmation: data.password_confirmation,
      academic_group: data.academic_group,
    }),
  });

  if (result.token) {
    localStorage.setItem('student_project_token', result.token);
    localStorage.setItem(
      'student_project_user',
      JSON.stringify(result.user)
    );
  }

  return result;
}

export async function login(email, password) {
  const result = await request('/login', {
    method: 'POST',
    body: JSON.stringify({ email: email.trim().toLowerCase(), password }),
  });

  if (result.token) {
    localStorage.setItem('student_project_token', result.token);
    localStorage.setItem(
      'student_project_user',
      JSON.stringify(result.user)
    );
  }

  return result;
}

export async function getCurrentUser() {
  return request('/user', {
    method: 'GET',
    cache: 'no-store',
  });
}

export async function requestPasswordReset(email) {
  return request('/forgot-password', {
    method: 'POST',
    body: JSON.stringify({ email: email.trim().toLowerCase() }),
  });
}

export async function resetPassword(data) {
  return request('/reset-password', {
    method: 'POST',
    body: JSON.stringify({
      token: data.token,
      email: data.email.trim().toLowerCase(),
      password: data.password,
      password_confirmation: data.password_confirmation,
    }),
  });
}

export async function changePassword(data) {
  return request('/change-password', {
    method: 'PUT',
    body: JSON.stringify({
      current_password: data.current_password,
      password: data.password,
      password_confirmation: data.password_confirmation,
    }),
  });
}

export function clearAuthSession() {
  clearStoredAuth();
}

export async function logout() {
  try {
    return await request('/logout', {
      method: 'POST',
    });
  } finally {
    clearStoredAuth();
  }
}

// =====================================================
// پروفایل تحصیلی دانشجو
// =====================================================

export async function getStudentProfile() {
  return request('/student-profile', {
    method: 'GET',
  });
}

export async function updateStudentProfile(profileData) {
  return request('/student-profile', {
    method: 'PUT',
    body: JSON.stringify(profileData),
  });
}

// =====================================================
// پروپوزال‌های دانشجو
// =====================================================

export async function createProposal(proposalData) {
  return request('/proposals', {
    method: 'POST',
    body: JSON.stringify(proposalData),
  });
}

export async function getProposalTracking(trackingCode) {
  const code = String(trackingCode || '').trim().toUpperCase();
  if (!/^SP-[A-Z0-9]{12}$/.test(code)) {
    throw new Error('کد رهگیری معتبر نیست.');
  }
  return request(`/proposals/track/${encodeURIComponent(code)}`, {
    method: 'GET',
    cache: 'no-store',
    publicRequest: true,
  });
}

export async function getProposals() {
  return request('/proposals', {
    method: 'GET',
  });
}

export async function getProposal(id) {
  if (!id) {
    throw new Error('شناسه پروپوزال معتبر نیست.');
  }

  return request(`/proposals/${encodeURIComponent(id)}`, {
    method: 'GET',
  });
}

export async function deleteProposal(id) {
  if (!id) {
    throw new Error('شناسه پروپوزال معتبر نیست.');
  }

  return request(`/proposals/${encodeURIComponent(id)}`, {
    method: 'DELETE',
  });
}

export async function getStudentProposalFiles(proposalId) {
  return request(`/proposals/${encodeURIComponent(proposalId)}/files`, {
    method: 'GET',
    cache: 'no-store',
  });
}

export async function uploadStudentProposalFile(proposalId, file) {
  const body = new FormData();
  body.append('file', file);
  body.append('file_type', 'attachment');

  return request(`/proposals/${encodeURIComponent(proposalId)}/files`, {
    method: 'POST',
    body,
  });
}

export async function downloadStudentProposalFile(proposalId, fileId, filename) {
  return downloadAuthenticatedFile(
    `/proposals/${encodeURIComponent(proposalId)}/files/${encodeURIComponent(fileId)}/download`,
    filename,
  );
}

export async function viewStudentProposalFile(proposalId, fileId) {
  const token = localStorage.getItem('student_project_token');
  const response = await fetch(`${API_BASE_URL}/proposals/${encodeURIComponent(proposalId)}/files/${encodeURIComponent(fileId)}/view`, {
    headers: { Accept: 'application/octet-stream, application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
  });
  if (!response.ok) {
    let data = {};
    try { data = await response.json(); } catch { /* use fallback below */ }
    if (response.status === 401 || data.code === 'account_inactive') clearStoredAuth();
    throw new Error(data.message || 'نمایش فایل انجام نشد.');
  }
  const url = URL.createObjectURL(await response.blob());
  const opened = window.open(url, '_blank', 'noopener,noreferrer');
  if (!opened) {
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.target = '_blank';
    anchor.rel = 'noopener noreferrer';
    document.body.appendChild(anchor);
    anchor.click();
    anchor.remove();
  }
  window.setTimeout(() => URL.revokeObjectURL(url), 60_000);
}

async function downloadAuthenticatedFile(endpoint, filename) {
  const token = localStorage.getItem('student_project_token');
  let response;

  try {
    response = await fetch(`${API_BASE_URL}${endpoint}`, {
      method: 'GET',
      headers: {
        Accept: 'application/octet-stream, application/zip, application/json',
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
      },
    });
  } catch {
    throw new Error('ارتباط با سرور برقرار نشد.');
  }

  if (!response.ok) {
    let message = 'دریافت فایل انجام نشد.';
    let data = {};
    try {
      data = await response.json();
      message = data.message || message;
    } catch {
      // Keep the user-facing fallback when the response is not JSON.
    }
    if (response.status === 401 || data.code === 'account_inactive') {
      clearStoredAuth();
    }
    const error = new Error(message);
    error.status = response.status;
    throw error;
  }

  const blob = await response.blob();
  const objectUrl = URL.createObjectURL(blob);
  const anchor = document.createElement('a');
  anchor.href = objectUrl;
  anchor.download = filename;
  document.body.appendChild(anchor);
  anchor.click();
  anchor.remove();
  window.setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
}

export async function getIndustryProposalFiles(proposalId) {
  return request(`/industry-liaison/proposals/${encodeURIComponent(proposalId)}/files`, {
    method: 'GET',
    cache: 'no-store',
  });
}

export async function createIndustryTrackingEvent(proposalId, eventData) {
  return request(`/industry-liaison/proposals/${encodeURIComponent(proposalId)}/tracking-events`, {
    method: 'POST',
    body: JSON.stringify(eventData),
  });
}

export async function downloadIndustryProposalFile(proposalId, fileId, filename) {
  return downloadAuthenticatedFile(
    `/industry-liaison/proposals/${encodeURIComponent(proposalId)}/files/${encodeURIComponent(fileId)}/download`,
    filename,
  );
}

export async function downloadIndustryProposalArchive(proposalId, filename) {
  return downloadAuthenticatedFile(
    `/industry-liaison/proposals/${encodeURIComponent(proposalId)}/files/archive`,
    filename,
  );
}

// ویرایش پروپوزال برگشت‌خورده برای اصلاح
export async function updateProposal(id, proposalData) {
  if (!id) {
    throw new Error('شناسه پروپوزال معتبر نیست.');
  }

  return request(`/proposals/${encodeURIComponent(id)}`, {
    method: 'PUT',
    body: JSON.stringify(proposalData),
  });
}

// =====================================================
// استادان راهنما
// =====================================================

export async function getAvailableSupervisors() {
  return request('/available-supervisors', {
    method: 'GET',
  });
}

// =====================================================
// پنل استاد راهنما
// =====================================================

// دریافت پروپوزال‌های ارجاع‌شده به استاد
export async function getSupervisorProposals() {
  return request('/supervisor/proposals', {
    method: 'GET',
    cache: 'no-store',
  });
}

export async function downloadSupervisorProposalFile(proposalId, fileId) {
  const token = localStorage.getItem('student_project_token');
  const response = await fetch(`${API_BASE_URL}/proposals/${encodeURIComponent(proposalId)}/files/${encodeURIComponent(fileId)}/download`, {
    headers: {
      Accept: 'application/octet-stream',
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
  });

  if (!response.ok) {
    let data = {};
    try { data = await response.json(); } catch { /* non-JSON error response */ }
    if (response.status === 401 || data.code === 'account_inactive') clearStoredAuth();
    throw new Error(data.message || 'دریافت فایل پروپوزال ناموفق بود.');
  }

  return response.blob();
}

export const downloadDepartmentProposalFile = downloadSupervisorProposalFile;

// ثبت نتیجه بررسی استاد راهنما
export async function reviewProposalBySupervisor(id, reviewData) {
  if (!id) {
    throw new Error('شناسه پروپوزال معتبر نیست.');
  }

  return request(
    `/proposals/${encodeURIComponent(id)}/supervisor-review`,
    {
      method: 'POST',
      body: JSON.stringify(reviewData),
    }
  );
}

// =====================================================
// پنل مدیر گروه
// =====================================================

// دریافت پروپوزال‌های ارجاع‌شده به مدیر گروه
export async function getDepartmentHeadProposals() {
  return request('/department-head/proposals', {
    method: 'GET',
  });
}

// ثبت نتیجه بررسی مدیر گروه
export async function reviewProposalByDepartmentHead(id, reviewData) {
  if (!id) {
    throw new Error('شناسه پروپوزال معتبر نیست.');
  }

  return request(
    `/proposals/${encodeURIComponent(id)}/department-review`,
    {
      method: 'POST',
      body: JSON.stringify(reviewData),
    }
  );
}

// =====================================================
// مدیریت گروه‌های آموزشی
// =====================================================

// دریافت تمام گروه‌های آموزشی فعال
export async function getAcademicGroups() {
  return request('/academic-groups', {
    method: 'GET',
  });
}

// افزودن گروه آموزشی جدید
export async function createAcademicGroup(name) {
  const groupName = String(name || '').trim();

  if (!groupName) {
    throw new Error('لطفاً نام گروه آموزشی را وارد کنید.');
  }

  return request('/academic-groups', {
    method: 'POST',
    body: JSON.stringify({
      name: groupName,
    }),
  });
}

// دریافت گروه‌های تحت مدیریت مسئول ارتباط با صنعت
export async function getManagedAcademicGroups() {
  return request('/industry-liaison/academic-groups', {
    method: 'GET',
  });
}

// ذخیره گروه‌های انتخاب‌شده توسط مسئول ارتباط با صنعت
export async function updateManagedAcademicGroups(groupIds) {
  if (!Array.isArray(groupIds)) {
    throw new Error('فهرست گروه‌های آموزشی معتبر نیست.');
  }

  return request('/industry-liaison/academic-groups', {
    method: 'PUT',
    body: JSON.stringify({
      group_ids: groupIds.map(Number),
    }),
  });
}

// =====================================================
// مدیریت استادان و مدیران گروه
// =====================================================

// دریافت فهرست استادان و مدیران گروه
export async function getAcademicStaff(filters = {}) {
  const params = new URLSearchParams();

  if (filters.role) {
    params.append('role', filters.role);
  }

  if (filters.academic_group) {
    params.append('academic_group', filters.academic_group);
  }

  const query = params.toString();

  return request(
    `/academic-staff${query ? `?${query}` : ''}`,
    { method: 'GET' }
  );
}

// ایجاد حساب استاد یا مدیر گروه
export async function createAcademicStaff(data) {
  return request('/academic-staff', {
    method: 'POST',
    body: JSON.stringify(data),
  });
}

// ویرایش اطلاعات استاد یا مدیر گروه
export async function updateAcademicStaff(id, data) {
  return request(`/academic-staff/${id}`, {
    method: 'PUT',
    body: JSON.stringify(data),
  });
}

// فعال یا غیرفعال‌کردن حساب
export async function updateAcademicStaffStatus(id, isActive) {
  return request(`/academic-staff/${id}/status`, {
    method: 'PATCH',
    body: JSON.stringify({
      is_active: isActive,
    }),
  });
}

// دریافت پروپوزال‌های تأییدشده
export async function getApprovedProposals() {
  return request('/academic-staff/approved-proposals', {
    method: 'GET',
  });
}

// =====================================================
// پنل مدیر سامانه
// =====================================================

export async function getAdminOverview() {
  return request('/admin/overview', { method: 'GET', cache: 'no-store' });
}

export async function resetAdminProposals() {
  return request('/admin/reset/proposals', {
    method: 'POST',
    body: JSON.stringify({ confirmation: 'RESET NON-REJECTED PROPOSALS' }),
  });
}

export async function getAdminProposals(filters = {}) {
  const params = new URLSearchParams();
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') params.set(key, String(value));
  });
  const query = params.toString();
  return request(`/admin/proposals${query ? `?${query}` : ''}`, { method: 'GET', cache: 'no-store' });
}

export async function getAdminProposal(id) {
  return request(`/admin/proposals/${encodeURIComponent(id)}`, { method: 'GET', cache: 'no-store' });
}

export async function downloadAdminProposalFile(proposalId, fileId, filename) {
  return downloadAuthenticatedFile(
    `/admin/proposals/${encodeURIComponent(proposalId)}/files/${encodeURIComponent(fileId)}/download`,
    filename,
  );
}

export async function getAdminReport(filters = {}) {
  const params = new URLSearchParams();
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') params.set(key, String(value));
  });
  const query = params.toString();
  return request(`/admin/reports${query ? `?${query}` : ''}`, { method: 'GET', cache: 'no-store' });
}

export async function exportAdminReport(filters = {}) {
  const params = new URLSearchParams();
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') params.set(key, String(value));
  });
  const query = params.toString();
  const token = localStorage.getItem('student_project_token');
  const response = await fetch(`${API_BASE_URL}/admin/reports/export${query ? `?${query}` : ''}`, {
    method: 'GET',
    headers: { Accept: 'text/csv', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
    cache: 'no-store',
  });
  if (!response.ok) {
    let data = {};
    try { data = await response.json(); } catch { /* use fallback */ }
    if (response.status === 401 || data.code === 'account_inactive') clearStoredAuth();
    const error = new Error(data.message || 'دریافت خروجی گزارش انجام نشد.');
    error.status = response.status;
    error.data = data;
    throw error;
  }
  return response.blob();
}

export async function getAdminSettings() {
  return request('/admin/settings', { method: 'GET', cache: 'no-store' });
}

export async function updateAdminSettings(settings) {
  return request('/admin/settings', { method: 'PUT', body: JSON.stringify(settings) });
}

export async function getAdminUsers(filters = {}) {
  const params = new URLSearchParams();
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') params.set(key, String(value));
  });
  const query = params.toString();
  return request(`/admin/users${query ? `?${query}` : ''}`, { method: 'GET', cache: 'no-store' });
}

export async function createAdminUser(data) {
  return request('/admin/users', { method: 'POST', body: JSON.stringify(data) });
}

export async function updateAdminUser(id, data) {
  return request(`/admin/users/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(data) });
}

export async function deleteAdminUser(id) {
  return request(`/admin/users/${encodeURIComponent(id)}`, { method: 'DELETE' });
}

export async function getAdminGroups() {
  return request('/admin/groups', { method: 'GET', cache: 'no-store' });
}

export async function createAdminGroup(name) {
  return request('/admin/groups', { method: 'POST', body: JSON.stringify({ name }) });
}

export async function updateAdminGroup(id, data) {
  return request(`/admin/groups/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(data) });
}

export async function deleteAdminGroup(id) {
  return request(`/admin/groups/${encodeURIComponent(id)}`, { method: 'DELETE' });
}

export async function getAdminActivity(filters = {}) {
  const params = new URLSearchParams();
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') params.set(key, String(value));
  });
  const query = params.toString();
  return request(`/admin/activity${query ? `?${query}` : ''}`, { method: 'GET', cache: 'no-store' });
}
