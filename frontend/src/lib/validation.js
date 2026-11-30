// Client-side checks mirror the server rules (backend/src/Validation) so users
// get instant feedback. The server still validates everything: never trust the client.

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const DATE = /^\d{4}-\d{2}-\d{2}$/;

export function validateTask(values) {
  const errors = {};
  const title = values.title?.trim() ?? '';
  if (!title) errors.title = 'Title is required.';
  else if (title.length > 200) errors.title = 'Title must be 200 characters or fewer.';
  if ((values.description ?? '').length > 5000) errors.description = 'Description must be 5000 characters or fewer.';
  if (values.due_date && !isValidDate(values.due_date)) errors.due_date = 'Enter a valid date.';
  return errors;
}

export function validateLogin({ email, password }) {
  const errors = {};
  if (!EMAIL.test(email?.trim() ?? '')) errors.email = 'Enter a valid email address.';
  if (!password) errors.password = 'Password is required.';
  return errors;
}

export function validateRegistration({ name, email, password }) {
  const errors = validateLogin({ email, password: password || ' ' });
  if (!name?.trim()) errors.name = 'Name is required.';
  else if (name.trim().length > 100) errors.name = 'Name must be 100 characters or fewer.';
  if (!password || password.length < 8 || !/[A-Za-z]/.test(password) || !/\d/.test(password)) {
    errors.password = 'Use at least 8 characters, including a letter and a number.';
  }
  return errors;
}

export function isValidDate(value) {
  if (!DATE.test(value)) return false;
  const date = new Date(`${value}T00:00:00Z`);
  return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
}

/** True when a task's due date is before today (local time) and it isn't done. */
export function isOverdue(task, today = new Date()) {
  if (!task.due_date || task.status === 'done') return false;
  const local = new Date(today.getTime() - today.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
  return task.due_date < local;
}
