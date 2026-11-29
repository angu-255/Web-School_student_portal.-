export const API_ROOT = 'http://localhost/school_student_portal_api/api';

async function apiFetch(path, options = {}) {
  const response = await fetch(`${API_ROOT}${path}`, {
    credentials: 'include',
    headers: {
      'Content-Type': 'application/json',
      ...(options.headers || {}),
    },
    ...options,
  });

  const contentType = response.headers.get('content-type') || '';
  const payload = contentType.includes('application/json')
    ? await response.json()
    : await response.text();

  if (!response.ok) {
    const error = typeof payload === 'string' ? payload : payload?.message || 'Request failed.';
    throw new Error(error);
  }

  return payload;
}

export function loginUser({ role, identifier, password }) {
  return apiFetch('/login.php', {
    method: 'POST',
    body: JSON.stringify({ role, identifier, password }),
  });
}

export function requestPasswordReset({ role, identifier }) {
  return apiFetch('/request-password-reset.php', {
    method: 'POST',
    body: JSON.stringify({ role, identifier }),
  });
}

export function resetPassword({ token, password }) {
  return apiFetch('/reset-password.php', {
    method: 'POST',
    body: JSON.stringify({ token, password }),
  });
}

export function checkSession() {
  return apiFetch('/session.php');
}

export function logoutUser() {
  return apiFetch('/logout.php');
}

export function fetchDashboard() {
  return apiFetch('/dashboard.php');
}

export function fetchStudents() {
  return apiFetch('/students.php');
}
