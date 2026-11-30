export default function AuthCard({ title, intro, children, footer }) {
  return (
    <main className="auth-page">
      <div className="auth-card">
        <span className="brand brand-large">
          <svg viewBox="0 0 32 32" aria-hidden="true">
            <rect width="32" height="32" rx="7" />
            <path d="M9 16.5l4.5 4.5L23 11" />
          </svg>
          Tasks
        </span>
        <h1>{title}</h1>
        {intro && <p className="muted">{intro}</p>}
        {children}
        {footer && <p className="auth-footer">{footer}</p>}
      </div>
    </main>
  );
}
