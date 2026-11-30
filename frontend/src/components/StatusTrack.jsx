import { STATUSES } from '../lib/constants.js';

/**
 * The task's status as a three-step track. Steps up to the current one are
 * filled; clicking any step moves the task there.
 */
export default function StatusTrack({ status, onChange, disabled, taskTitle }) {
  const currentIndex = STATUSES.findIndex((s) => s.value === status);

  return (
    <div className="track" role="group" aria-label={`Status of ${taskTitle}`}>
      {STATUSES.map((step, index) => {
        const isCurrent = step.value === status;
        return (
          <button
            key={step.value}
            type="button"
            className={`track-step${index <= currentIndex ? ' is-reached' : ''}${isCurrent ? ' is-current' : ''}`}
            aria-pressed={isCurrent}
            disabled={disabled}
            onClick={() => !isCurrent && onChange(step.value)}
          >
            {step.label}
          </button>
        );
      })}
    </div>
  );
}
