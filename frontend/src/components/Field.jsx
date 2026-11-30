import { useId } from 'react';

/** Label + control + error message, wired together for screen readers. */
export default function Field({ label, error, hint, children }) {
  const id = useId();
  const errorId = `${id}-error`;
  const control = children({ id, 'aria-invalid': error ? true : undefined, 'aria-describedby': error ? errorId : undefined });

  return (
    <div className={`field${error ? ' field-error' : ''}`}>
      <label htmlFor={id}>{label}</label>
      {control}
      {hint && !error && <span className="hint">{hint}</span>}
      {error && (
        <span className="error-text" id={errorId}>
          {error}
        </span>
      )}
    </div>
  );
}
