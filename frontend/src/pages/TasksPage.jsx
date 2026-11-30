import { useEffect, useState } from 'react';
import { adminApi, tasksApi } from '../api/endpoints.js';
import { useAuth } from '../auth/AuthContext.jsx';
import Pagination from '../components/Pagination.jsx';
import TaskFormDialog from '../components/TaskFormDialog.jsx';
import TaskList from '../components/TaskList.jsx';
import { useAsync } from '../hooks/useAsync.js';
import { STATUSES } from '../lib/constants.js';

const FILTERS = [{ value: '', label: 'All' }, ...STATUSES];
const PER_PAGE = 10;

export default function TasksPage() {
  const { user, isAdmin } = useAuth();
  const [status, setStatus] = useState('');
  const [ownerId, setOwnerId] = useState('');
  const [page, setPage] = useState(1);
  const [editing, setEditing] = useState(null); // null = closed, {} = new, task = edit
  const [busyId, setBusyId] = useState(null);
  const [actionError, setActionError] = useState('');

  const tasks = useAsync(() => tasksApi.list({ status, page, per_page: PER_PAGE, user_id: ownerId }), [status, page, ownerId]);
  const users = useAsync(() => (isAdmin ? adminApi.users().then((r) => r.data) : Promise.resolve(null)), [isAdmin]);

  // Deleting the last task on a page leaves it empty: step back a page.
  useEffect(() => {
    if (!tasks.loading && tasks.data && tasks.data.data.length === 0 && page > 1) setPage((p) => p - 1);
  }, [tasks.loading, tasks.data, page]);

  const changeFilter = (setter) => (value) => {
    setter(value);
    setPage(1);
  };

  async function runAction(taskId, action) {
    setBusyId(taskId);
    setActionError('');
    try {
      await action();
      tasks.reload();
    } catch (error) {
      setActionError(error.message);
    } finally {
      setBusyId(null);
    }
  }

  const handleStatusChange = (task, newStatus) => runAction(task.id, () => tasksApi.update(task.id, { status: newStatus }));

  const handleDelete = (task) => {
    if (window.confirm(`Delete “${task.title}”? This can’t be undone.`)) {
      runAction(task.id, () => tasksApi.remove(task.id));
    }
  };

  async function handleSave(payload) {
    if (editing?.id) await tasksApi.update(editing.id, payload);
    else await tasksApi.create(payload);
    setEditing(null);
    tasks.reload();
    if (isAdmin) users.reload();
  }

  const list = tasks.data?.data ?? [];
  const total = tasks.data?.meta.total;

  return (
    <section>
      <div className="page-head">
        <div>
          <h1>{isAdmin ? 'All tasks' : 'My tasks'}</h1>
          {total !== undefined && (
            <p className="muted">
              {total} {total === 1 ? 'task' : 'tasks'}
              {status && ` ${STATUSES.find((s) => s.value === status).label.toLowerCase()}`}
            </p>
          )}
        </div>
        <button type="button" className="button button-primary" onClick={() => setEditing({})}>
          New task
        </button>
      </div>

      <div className="toolbar">
        <div className="filter" role="group" aria-label="Filter by status">
          {FILTERS.map((f) => (
            <button key={f.value || 'all'} type="button" aria-pressed={status === f.value} onClick={() => changeFilter(setStatus)(f.value)}>
              {f.label}
            </button>
          ))}
        </div>
        {isAdmin && users.data && (
          <label className="owner-filter">
            <span>Owner</span>
            <select value={ownerId} onChange={(e) => changeFilter(setOwnerId)(e.target.value)}>
              <option value="">Everyone</option>
              {users.data.map((u) => (
                <option key={u.id} value={u.id}>
                  {u.name}
                </option>
              ))}
            </select>
          </label>
        )}
      </div>

      {actionError && (
        <p className="banner banner-error" role="alert">
          {actionError}
        </p>
      )}

      {tasks.error ? (
        <div className="banner banner-error" role="alert">
          <p>Tasks didn’t load: {tasks.error}</p>
          <button type="button" className="button" onClick={tasks.reload}>
            Try again
          </button>
        </div>
      ) : tasks.loading && !tasks.data ? (
        <p className="page-status" role="status">
          Loading tasks…
        </p>
      ) : list.length === 0 ? (
        <div className="empty">
          <p>{status || ownerId ? 'No tasks match this filter.' : 'Nothing here yet. Add your first task to start tracking it.'}</p>
          {!status && !ownerId && (
            <button type="button" className="button button-primary" onClick={() => setEditing({})}>
              New task
            </button>
          )}
        </div>
      ) : (
        <div className={tasks.loading ? 'is-refreshing' : undefined} aria-busy={tasks.loading}>
          <TaskList
            tasks={list}
            showOwner={isAdmin}
            busyId={busyId}
            onStatusChange={handleStatusChange}
            onEdit={setEditing}
            onDelete={handleDelete}
          />
          <Pagination meta={tasks.data.meta} onPageChange={setPage} />
        </div>
      )}

      {editing && (
        <TaskFormDialog
          task={editing.id ? editing : null}
          users={isAdmin ? users.data : null}
          currentUserId={user.id}
          onSave={handleSave}
          onClose={() => setEditing(null)}
        />
      )}
    </section>
  );
}
