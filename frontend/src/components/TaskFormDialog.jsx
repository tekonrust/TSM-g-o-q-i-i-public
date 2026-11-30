import { useEffect, useRef, useState } from 'react';
import { aiApi } from '../api/endpoints.js';
import { PRIORITIES, STATUSES, labelFor } from '../lib/constants.js';
import { validateTask } from '../lib/validation.js';
import Field from './Field.jsx';

const EMPTY = { title: '', description: '', status: 'todo', priority: 'medium', due_date: '', user_id: '' };

/** Create/edit form in a modal <dialog>. `task` is null when creating. */
export default function TaskFormDialog({ task, users, currentUserId, onSave, onClose }) {
  const dialogRef = useRef(null);
  const [values, setValues] = useState(() =>
    task
      ? { ...EMPTY, ...task, description: task.description ?? '', due_date: task.due_date ?? '', user_id: String(task.user_id) }
      : { ...EMPTY, user_id: String(currentUserId) },
  );
  const [errors, setErrors] = useState({});
  const [formError, setFormError] = useState('');
  const [saving, setSaving] = useState(false);
  const [suggestion, setSuggestion] = useState(null);
  const [suggesting, setSuggesting] = useState(false);

  useEffect(() => {
    const dialog = dialogRef.current;
    if (typeof dialog?.showModal === 'function' && !dialog.open) dialog.showModal();
    else dialog?.setAttribute('open', '');
  }, []);

  const update = (field) => (event) => setValues((v) => ({ ...v, [field]: event.target.value }));

  async function suggestPriority() {
    setSuggesting(true);
    setSuggestion(null);
    try {
      const result = await aiApi.suggestPriority({
        title: values.title,
        description: values.description || null,
        due_date: values.due_date || null,
      });
      setValues((v) => ({ ...v, priority: result.priority }));
      setSuggestion(result);
    } catch (error) {
      setSuggestion({ error: error.message });
    } finally {
      setSuggesting(false);
    }
  }

  async function handleSubmit(event) {
    event.preventDefault();
    const found = validateTask(values);
    setErrors(found);
    setFormError('');
    if (Object.keys(found).length) return;

    const payload = {
      title: values.title.trim(),
      description: values.description.trim() || null,
      status: values.status,
      priority: values.priority,
      due_date: values.due_date || null,
    };
    if (users) payload.user_id = Number(values.user_id);

    setSaving(true);
    try {
      await onSave(payload);
    } catch (error) {
      setErrors(error.fields ?? {});
      setFormError(error.message);
      setSaving(false);
    }
  }

  return (
    <dialog ref={dialogRef} className="dialog" aria-labelledby="task-dialog-title" onCancel={onClose}>
      <form onSubmit={handleSubmit} noValidate>
        <h2 id="task-dialog-title">{task ? 'Edit task' : 'New task'}</h2>
        {formError && (
          <p className="banner banner-error" role="alert">
            {formError}
          </p>
        )}

        <Field label="Title" error={errors.title}>
          {(props) => <input {...props} value={values.title} onChange={update('title')} maxLength={200} autoFocus />}
        </Field>
        <Field label="Description" error={errors.description} hint="Optional">
          {(props) => <textarea {...props} rows={3} value={values.description} onChange={update('description')} />}
        </Field>

        <div className="field-row">
          <Field label="Priority" error={errors.priority}>
            {(props) => (
              <select {...props} value={values.priority} onChange={update('priority')}>
                {PRIORITIES.map((p) => (
                  <option key={p.value} value={p.value}>
                    {p.label}
                  </option>
                ))}
              </select>
            )}
          </Field>
          <Field label="Status" error={errors.status}>
            {(props) => (
              <select {...props} value={values.status} onChange={update('status')}>
                {STATUSES.map((s) => (
                  <option key={s.value} value={s.value}>
                    {s.label}
                  </option>
                ))}
              </select>
            )}
          </Field>
          <Field label="Due date" error={errors.due_date}>
            {(props) => <input {...props} type="date" value={values.due_date} onChange={update('due_date')} />}
          </Field>
        </div>

        <div className="suggest">
          <button type="button" className="button" onClick={suggestPriority} disabled={suggesting || !values.title.trim()}>
            {suggesting ? 'Thinking…' : 'Suggest priority'}
          </button>
          <p className="suggest-result" aria-live="polite">
            {suggestion?.error && <span className="error-text">{suggestion.error}</span>}
            {suggestion?.priority && (
              <>
                Set to {labelFor(PRIORITIES, suggestion.priority).toLowerCase()}: {suggestion.reason}{' '}
                <span className="muted">({suggestion.source === 'claude' ? 'suggested by Claude' : 'from keyword rules'})</span>
              </>
            )}
          </p>
        </div>

        {users && (
          <Field label="Owner" error={errors.user_id}>
            {(props) => (
              <select {...props} value={values.user_id} onChange={update('user_id')}>
                {users.map((u) => (
                  <option key={u.id} value={u.id}>
                    {u.name} ({u.email})
                  </option>
                ))}
              </select>
            )}
          </Field>
        )}

        <div className="dialog-actions">
          <button type="button" className="button" onClick={onClose}>
            Cancel
          </button>
          <button type="submit" className="button button-primary" disabled={saving}>
            {saving ? 'Saving…' : task ? 'Save changes' : 'Create task'}
          </button>
        </div>
      </form>
    </dialog>
  );
}
