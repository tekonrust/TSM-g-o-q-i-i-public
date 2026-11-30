import { api } from './client.js';

const query = (params) => {
  const search = new URLSearchParams();
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') search.set(key, value);
  });
  const text = search.toString();
  return text ? `?${text}` : '';
};

export const authApi = {
  login: (credentials) => api('/auth/login', { method: 'POST', body: credentials, auth: false }),
  register: (details) => api('/auth/register', { method: 'POST', body: details, auth: false }),
  logout: () => api('/auth/logout', { method: 'POST', auth: false }),
};

export const tasksApi = {
  list: (params) => api(`/tasks${query(params)}`),
  create: (task) => api('/tasks', { method: 'POST', body: task }),
  update: (id, changes) => api(`/tasks/${id}`, { method: 'PATCH', body: changes }),
  remove: (id) => api(`/tasks/${id}`, { method: 'DELETE' }),
};

export const adminApi = {
  users: () => api('/admin/users'),
  auditLogs: (limit = 50) => api(`/admin/audit-logs${query({ limit })}`),
};

export const aiApi = {
  suggestPriority: (task) => api('/ai/suggest-priority', { method: 'POST', body: task }),
};
