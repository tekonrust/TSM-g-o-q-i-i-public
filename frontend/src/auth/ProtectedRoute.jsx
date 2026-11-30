import { Navigate, useLocation } from 'react-router-dom';
import { useAuth } from './AuthContext.jsx';

/**
 * Redirects anonymous users to /login (remembering where they were going) and
 * non-admins away from admin pages. This is a UX guard only: the API enforces
 * the same rules with 401/403, which is what actually protects the data.
 */
export default function ProtectedRoute({ children, adminOnly = false }) {
  const { status, isAdmin } = useAuth();
  const location = useLocation();

  if (status === 'loading') {
    return <p className="page-status" role="status">Loading your workspace…</p>;
  }
  if (status !== 'authenticated') {
    return <Navigate to="/login" replace state={{ from: location.pathname }} />;
  }
  if (adminOnly && !isAdmin) {
    return <Navigate to="/" replace />;
  }
  return children;
}
