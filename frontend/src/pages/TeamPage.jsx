import { adminApi } from '../api/endpoints.js';
import { useAsync } from '../hooks/useAsync.js';

const timeFormat = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' });
const ACTIONS = { 'task.created': 'created', 'task.updated': 'updated', 'task.deleted': 'deleted' };

export default function TeamPage() {
  const users = useAsync(() => adminApi.users().then((r) => r.data), []);
  const logs = useAsync(() => adminApi.auditLogs(30).then((r) => r.data), []);

  return (
    <section>
      <div className="page-head">
        <div>
          <h1>Team</h1>
          <p className="muted">Workload per person and a record of admin changes.</p>
        </div>
      </div>

      <h2>Workload</h2>
      {users.error && <p className="banner banner-error">{users.error}</p>}
      {users.loading && !users.data && <p className="page-status">Loading team…</p>}
      {users.data && (
        <div className="table-wrap">
          <table>
            <thead>
              <tr>
                <th scope="col">Person</th>
                <th scope="col">Role</th>
                <th scope="col" className="num">To do</th>
                <th scope="col" className="num">In progress</th>
                <th scope="col" className="num">Done</th>
                <th scope="col" className="num">Total</th>
              </tr>
            </thead>
            <tbody>
              {users.data.map((u) => (
                <tr key={u.id}>
                  <td>
                    <strong>{u.name}</strong>
                    <span className="cell-sub">{u.email}</span>
                  </td>
                  <td>{u.role === 'admin' ? 'Admin' : 'Member'}</td>
                  <td className="num">{u.task_counts.todo}</td>
                  <td className="num">{u.task_counts['in-progress']}</td>
                  <td className="num">{u.task_counts.done}</td>
                  <td className="num">{u.task_counts.total}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      <h2>Admin activity</h2>
      {logs.error && <p className="banner banner-error">{logs.error}</p>}
      {logs.data && logs.data.length === 0 && <p className="muted">No admin changes yet. Edits admins make to tasks appear here.</p>}
      {logs.data && logs.data.length > 0 && (
        <ol className="activity">
          {logs.data.map((entry) => (
            <li key={entry.id}>
              <span>
                <strong>{entry.actor.name}</strong> {ACTIONS[entry.action] ?? entry.action} task #{entry.entity_id}
                {entry.details?.title && <> “{entry.details.title}”</>}
                {entry.details?.changed?.length > 0 && <> ({entry.details.changed.join(', ')})</>}
              </span>
              <time className="muted" dateTime={entry.created_at}>
                {timeFormat.format(new Date(entry.created_at))}
              </time>
            </li>
          ))}
        </ol>
      )}
    </section>
  );
}
