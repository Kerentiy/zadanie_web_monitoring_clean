import {
  BrowserRouter,
  Link,
  Navigate,
  Outlet,
  Route,
  Routes,
  useLocation,
  useNavigate,
} from 'react-router-dom';
import { PanelsTopLeft, RefreshCw } from 'lucide-react';
import { AuthPage } from '../pages/auth';
import { BoardPage } from '../pages/board';
import { DashboardPage } from '../pages/dashboard';
import { NotFoundPage } from '../pages/not-found';
import { Button, LoadingState } from '../shared/ui';
import { WorkspaceShell } from '../widgets/workspace-shell';
import { AuthProvider, useAuth } from './auth';
import type { AuthMode } from '../features/auth-form';

function ConnectionProblem() {
  const { error, retry } = useAuth();
  return (
    <main className="connection-page">
      <div className="connection-card">
        <span className="brand-mark">
          <PanelsTopLeft size={20} />
        </span>
        <span className="eyebrow">СВЯЗЬ С СЕРВЕРОМ</span>
        <h1>Не удаётся открыть пространство</h1>
        <p>{error ?? 'Проверьте, что приложение запущено, и повторите попытку.'}</p>
        <div className="connection-actions">
          <Button icon={<RefreshCw size={16} />} onClick={() => void retry()}>
            Попробовать ещё раз
          </Button>
          <Link className="button button--secondary" to="/login">
            Открыть страницу входа
          </Link>
        </div>
      </div>
    </main>
  );
}

function ProtectedWorkspace() {
  const { user, isLoading, error, logout } = useAuth();
  const location = useLocation();

  if (isLoading)
    return (
      <main className="connection-page">
        <LoadingState label="Проверяем сессию…" />
      </main>
    );
  if (error) return <ConnectionProblem />;
  if (!user) return <Navigate replace state={{ from: location }} to="/login" />;

  return <WorkspaceShell onLogout={logout} user={user} />;
}

function GuestOnly() {
  const { user, isLoading } = useAuth();
  if (isLoading)
    return (
      <main className="connection-page">
        <LoadingState label="Проверяем сессию…" />
      </main>
    );
  return user ? <Navigate replace to="/" /> : <Outlet />;
}

function AuthPageRoute({ mode }: { mode: AuthMode }) {
  const auth = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const returnTo =
    (location.state as { from?: { pathname?: string } } | null)?.from?.pathname ?? '/';
  const handleSubmit = async (email: string, password: string, confirmation: string) => {
    if (mode === 'register') {
      await auth.register(email, password, confirmation);
    } else {
      await auth.login(email, password);
    }
    navigate(returnTo, { replace: true });
  };

  return <AuthPage mode={mode} onSubmit={handleSubmit} />;
}

function AppRoutes() {
  return (
    <Routes>
      <Route element={<ProtectedWorkspace />} path="/">
        <Route element={<DashboardPage />} index />
        <Route element={<BoardPage />} path="boards/:boardId" />
      </Route>
      <Route element={<GuestOnly />}>
        <Route element={<AuthPageRoute mode="login" />} path="/login" />
        <Route element={<AuthPageRoute mode="register" />} path="/register" />
      </Route>
      <Route element={<NotFoundPage />} path="*" />
    </Routes>
  );
}

export function App() {
  return (
    <BrowserRouter>
      <AuthProvider>
        <AppRoutes />
      </AuthProvider>
    </BrowserRouter>
  );
}
