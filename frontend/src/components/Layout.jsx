import { NavLink, Outlet } from 'react-router-dom';
import { useAuth } from '../auth/AuthContext.jsx';

export default function Layout() {
  const { user, isAdmin, logout } = useAuth();

  return (
    <div className="shell">
      <header className="topbar">
        <div className="topbar-inner">
          <span className="brand">
            <svg viewBox="0 0 32 32" aria-hidden="true">
              <rect width="32" height="32" rx="7" />
              <path d="M9 16.5l4.5 4.5L23 11" />
            </svg>
            Tasks
          </span>
          {isAdmin && (
            <nav className="nav" aria-label="Main">
              <NavLink to="/" end>
                All tasks
              </NavLink>
              <NavLink to="/team">Team</NavLink>
            </nav>
          )}
          <div className="account">
            <span className="account-name">
              {user.name}
              {isAdmin && <span className="role-tag">Admin</span>}
            </span>
            <button type="button" className="button-link" onClick={logout}>
              Log out
            </button>
          </div>
        </div>
      </header>
      <main className="content">
        <Outlet />
      </main>
    </div>
  );
}
