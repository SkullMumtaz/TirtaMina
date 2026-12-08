const BASE_URL = (import.meta.env.VITE_API_BASE_URL || '/api/v1').replace(/\/$/, '');
const TOKEN_KEY = 'tm_token';

let onUnauthorizedHandler = null;

export function setUnauthorizedHandler(fn) {
  onUnauthorizedHandler = fn;
}

export function getStoredToken() {
  try {
    return localStorage.getItem(TOKEN_KEY);
  } catch {
    return null;
  }
}

export function setStoredToken(token) {
  try {
    if (token) {
      localStorage.setItem(TOKEN_KEY, token);
    } else {
      localStorage.removeItem(TOKEN_KEY);
    }
  } catch {
    // ignore storage errors in restricted contexts
  }
}

export class ApiError extends Error {
  constructor(status, message, errors = null) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.errors = errors;
  }
}

export async function request(path, options = {}) {
  const { method = 'GET', body, headers = {}, skipAuthRedirect = false, signal } = options;

  const token = getStoredToken();
  const reqHeaders = {
    Accept: 'application/json',
    ...headers,
  };

  if (body !== undefined && !(body instanceof FormData)) {
    reqHeaders['Content-Type'] = 'application/json';
  }

  if (token) {
    reqHeaders.Authorization = `Bearer ${token}`;
  }

  const response = await fetch(`${BASE_URL}${path}`, {
    method,
    headers: reqHeaders,
    body: body !== undefined && !(body instanceof FormData) ? JSON.stringify(body) : body,
    signal,
  });

  if (response.status === 401) {
    setStoredToken(null);
    if (!skipAuthRedirect && typeof onUnauthorizedHandler === 'function') {
      onUnauthorizedHandler();
    }
  }

  const contentType = response.headers.get('content-type') || '';
  const isJson = contentType.includes('application/json');
  const data = isJson ? await response.json().catch(() => null) : await response.text().catch(() => '');

  if (!response.ok) {
    const message =
      (data && typeof data === 'object' && data.message) ||
      (response.status === 429
        ? 'Terlalu banyak percobaan. Silakan tunggu sebentar.'
        : 'Terjadi kesalahan pada server.');
    const errors = data && typeof data === 'object' ? data.errors || null : null;
    throw new ApiError(response.status, message, errors);
  }

  return data;
}

export function buildQuery(params = {}) {
  const qs = new URLSearchParams();
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') {
      qs.set(key, String(value));
    }
  });
  const str = qs.toString();
  return str ? `?${str}` : '';
}

function parseDownloadFilename(disposition) {
  if (!disposition) return '';
  const utfMatch = disposition.match(/filename\*=UTF-8''([^;]+)/i);
  if (utfMatch?.[1]) {
    try {
      return decodeURIComponent(utfMatch[1].trim());
    } catch {
      return utfMatch[1].trim();
    }
  }
  const plainMatch = disposition.match(/filename="?([^";]+)"?/i);
  return plainMatch?.[1]?.trim() || '';
}

export async function downloadBlob(path, options = {}) {
  const { headers = {}, skipAuthRedirect = false, signal } = options;
  const token = getStoredToken();
  const reqHeaders = {
    Accept: 'text/csv, application/json, */*',
    ...headers,
  };
  if (token) {
    reqHeaders.Authorization = `Bearer ${token}`;
  }

  const response = await fetch(`${BASE_URL}${path}`, {
    method: 'GET',
    headers: reqHeaders,
    signal,
  });

  if (response.status === 401) {
    setStoredToken(null);
    if (!skipAuthRedirect && typeof onUnauthorizedHandler === 'function') {
      onUnauthorizedHandler();
    }
  }

  if (!response.ok) {
    const contentType = response.headers.get('content-type') || '';
    const data = contentType.includes('application/json')
      ? await response.json().catch(() => null)
      : null;
    const message =
      (data && typeof data === 'object' && data.message) ||
      (response.status === 429
        ? 'Terlalu banyak percobaan. Silakan tunggu sebentar.'
        : 'Gagal mengunduh berkas dari server.');
    throw new ApiError(response.status, message, data?.errors || null);
  }

  const blob = await response.blob();
  const filename = parseDownloadFilename(response.headers.get('content-disposition'));
  return { blob, filename };
}

export const http = {
  get: (path, opts) => request(path, { ...opts, method: 'GET' }),
  post: (path, body, opts) => request(path, { ...opts, method: 'POST', body }),
  patch: (path, body, opts) => request(path, { ...opts, method: 'PATCH', body }),
  put: (path, body, opts) => request(path, { ...opts, method: 'PUT', body }),
  delete: (path, opts) => request(path, { ...opts, method: 'DELETE' }),
  downloadBlob,
  baseUrl: BASE_URL,
};
