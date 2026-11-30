import { PRIORITIES, labelFor } from '../lib/constants.js';
import { isOverdue } from '../lib/validation.js';
import StatusTrack from './StatusTrack.jsx';

const dateFormat = new Intl.DateTimeFormat(undefined, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
const formatDate = (isoDate) => dateFormat.format(new Date(`${isoDate}T00:00:00Z`));

export default function TaskList({ tasks, showOwner, busyId, onStatusChange, onEdit, onDelete }) {
  return (
    <ul className="task-list">
      {tasks.map((task) => {
        const overdue = isOverdue(task);
        return (
          <li key={task.id} className={`task priority-${task.priority}${task.status === 'done' ? ' is-done' : ''}`}>
            <div className="task-main">
              <h3 className="task-title">{task.title}</h3>
              {task.description && <p className="task-description">{task.description}</p>}
              <p className="task-meta">
                <span className={`priority-label priority-label-${task.priority}`}>{labelFor(PRIORITIES, task.priority)} priority</span>
                {task.due_date && (
                  <span className={overdue ? 'overdue' : undefined}>
                    {overdue ? 'Overdue, was due ' : 'Due '}
                    {formatDate(task.due_date)}
                  </span>
                )}
                {showOwner && <span>Owner: {task.owner.name}</span>}
              </p>
            </div>
            <div className="task-side">
              <StatusTrack
                status={task.status}
                taskTitle={task.title}
                disabled={busyId === task.id}
                onChange={(status) => onStatusChange(task, status)}
              />
              <div className="task-actions">
                <button type="button" className="button-link" onClick={() => onEdit(task)}>
                  Edit
                </button>
                <button type="button" className="button-link button-link-danger" onClick={() => onDelete(task)} disabled={busyId === task.id}>
                  Delete
                </button>
              </div>
            </div>
          </li>
        );
      })}
    </ul>
  );
}
