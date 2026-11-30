import { render, screen } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { AuthContext } from './AuthContext.jsx';
import ProtectedRoute from './ProtectedRoute.jsx';

function renderAt(path, auth) {
  return render(
    <AuthContext.Provider value={auth}>
      <MemoryRouter initialEntries={[path]} future={{ v7_startTransition: true, v7_relativeSplatPath: true }}>
        <Routes>
          <Route path="/login" element={<p>Login page</p>} />
          <Route path="/" element={<ProtectedRoute><p>Tasks page</p></ProtectedRoute>} />
          <Route path="/team" element={<ProtectedRoute adminOnly><p>Team page</p></ProtectedRoute>} />
        </Routes>
      </MemoryRouter>
    </AuthContext.Provider>,
  );
}

describe('ProtectedRoute', () => {
  it('redirects anonymous users to login', () => {
    renderAt('/', { status: 'anonymous', isAdmin: false });
    expect(screen.getByText('Login page')).toBeInTheDocument();
  });

  it('shows a loading state while the session is being restored', () => {
    renderAt('/', { status: 'loading', isAdmin: false });
    expect(screen.getByRole('status')).toHaveTextContent('Loading');
  });

  it('keeps regular users out of admin pages', () => {
    renderAt('/team', { status: 'authenticated', isAdmin: false });
    expect(screen.getByText('Tasks page')).toBeInTheDocument();
  });

  it('lets admins into admin pages', () => {
    renderAt('/team', { status: 'authenticated', isAdmin: true });
    expect(screen.getByText('Team page')).toBeInTheDocument();
  });
});
