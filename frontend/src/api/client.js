// Fetch wrapper that attaches the access token and transparently refreshes it.
//
// Token storage: the short-lived access token lives only in memory (this
// module), never localStorage, so an XSS bug can't persist it. The long-lived
// refresh token is an HttpOnly cookie the browser sends to /api/auth only.

const BASE = import.meta.env.VITE_API_BASE_URL ?? '/api';

let accessToken = null;
let refreshPromise = null;
let onSessionExpired = () => {};

export class ApiError extends Error {
  constructor(status, message, fields = {}) {
    super(message);
    this.status = status;
    this.fields = fields;
  }
}

export function setAccessToken(token) {
  accessToken = token;
}

export function setSessionExpiredHandler(handler) {
  onSessionExpired = handler;
}

async function send(path, { method = 'GET', body, auth = true } = {}) {
  const headers = { Accept: 'application/json' };
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  if (auth && accessToken) headers.Authorization = `Bearer ${accessToken}`;

  let res;
  try {
    res = await fetch(`${BASE}${path}`, {
      method,
      headers,
      body: body === undefined ? undefined : JSON.stringify(body),
      credentials: 'include',
    });
  } catch {
    throw new ApiError(0, 'Could not reach the server. Check your connection and try again.');
  }
  const data = res.status === 204 ? null : await res.json().catch(() => null);
  return { res, data };
}

function toError(res, data) {
  return new ApiError(res.status, data?.error?.message ?? `Request failed (${res.status}).`, data?.error?.fields ?? {});
}

/**
 * Exchanges the refresh cookie for a new access token. Concurrent callers share
 * one request: the refresh token rotates on use, so two parallel refreshes
 * would make the second look like token reuse and end the session.
 */
export function refreshSession() {
  refreshPromise ??= send('/auth/refresh', { method: 'POST', auth: false })
    .then(({ res, data }) => {
      if (!res.ok) throw toError(res, data);
      accessToken = data.access_token;
      return data;
    })
    .finally(() => {
      refreshPromise = null;
    });
  return refreshPromise;
}

/** Calls the API; on 401 refreshes once and retries, else signals session expiry. */
export async function api(path, options = {}) {
  let { res, data } = await send(path, options);

  if (res.status === 401 && options.auth !== false) {
    try {
      await refreshSession();
    } catch {
      accessToken = null;
      onSessionExpired();
      throw toError(res, data);
    }
    ({ res, data } = await send(path, options));
  }

  if (!res.ok) throw toError(res, data);
  return data;
}
