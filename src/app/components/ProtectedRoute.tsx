import { ReactNode, useEffect, useState } from 'react';
import { useNavigate } from 'react-router';
import { isAdmin } from '../utils/url';

interface ProtectedRouteProps {
  children: ReactNode;
  requireAdmin?: boolean;
}

export function ProtectedRoute({ children, requireAdmin = false }: ProtectedRouteProps) {
  const navigate = useNavigate();
  const [isAuthorized, setIsAuthorized] = useState<boolean | null>(null);

  useEffect(() => {
    const checkAuth = () => {
      const userStr = localStorage.getItem('ak23_user');
      if (!userStr) {
        setIsAuthorized(false);
        const redirectPath = encodeURIComponent(window.location.pathname + window.location.search);
        navigate(`/auth?redirect=${redirectPath}`);
        return;
      }

      try {
        const user = JSON.parse(userStr);
        if (requireAdmin && !isAdmin(user)) {
          setIsAuthorized(false);
          navigate('/'); // Redirect non-admins to home
          return;
        }
        setIsAuthorized(true);
      } catch (e) {
        localStorage.removeItem('ak23_user');
        localStorage.removeItem('ak23_token');
        setIsAuthorized(false);
        navigate('/auth');
      }
    };

    checkAuth();
  }, [navigate, requireAdmin]);

  if (isAuthorized === null) {
    return (
      <div className="min-h-screen flex items-center justify-center">
        <div className="w-12 h-12 border-4 border-primary border-t-transparent rounded-full animate-spin"></div>
      </div>
    );
  }

  return isAuthorized ? <>{children}</> : null;
}
