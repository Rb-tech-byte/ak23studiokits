import { useState, useEffect, useRef } from 'react';
import { motion, AnimatePresence } from 'motion/react';
import { ShieldCheck, Lock, Mail, Eye, EyeOff, ArrowLeft, Loader2, CheckCircle, ShieldAlert, RefreshCw } from 'lucide-react';
import { Link, useNavigate, useSearchParams } from 'react-router';
import api from '../services/api';
import { getAbsoluteUrl, isAdmin } from '../utils/url';
import config from '../config';

/**
 * Safely removes admin tokens and cookies to prevent conflict and shaking loops
 */
const clearAdminTokens = () => {
  try {
    localStorage.removeItem('ak23_admin_token');
    localStorage.removeItem('ak23_admin_user');

    // Only clear general token if it belonged to an admin to avoid logging out customers
    const userStr = localStorage.getItem('ak23_user');
    if (userStr) {
      try {
        const u = JSON.parse(userStr);
        if (isAdmin(u)) {
          localStorage.removeItem('ak23_token');
          localStorage.removeItem('ak23_user');
        }
      } catch {
        localStorage.removeItem('ak23_token');
        localStorage.removeItem('ak23_user');
      }
    }

    // Expire cookies across domain paths
    const past = 'Thu, 01 Jan 1970 00:00:00 GMT';
    document.cookie = `ak23_admin_token=; path=/; expires=${past}; SameSite=Lax`;
    document.cookie = `admin_token=; path=/; expires=${past}; SameSite=Lax`;
    document.cookie = `ak23_token=; path=/; expires=${past}; SameSite=Lax`;
    document.cookie = `token=; path=/; expires=${past}; SameSite=Lax`;
  } catch {
    // Ignore browser storage exceptions
  }
};

/**
 * Normalizes destination URL and prevents recursive redirects
 */
const cleanDestination = (rawDest: string | null): string => {
  if (!rawDest) return '/dashboard/';
  try {
    let dest = decodeURIComponent(rawDest).trim();

    // Strip absolute origins if passed
    if (dest.startsWith('http://') || dest.startsWith('https://')) {
      const u = new URL(dest);
      dest = u.pathname + u.search;
    }

    // Prevent recursive loop back to admin or admin/login
    if (dest === '/admin' || dest === '/admin/' || dest.includes('/admin/login')) {
      return '/dashboard/';
    }

    // Strip dead or expired tokens from query parameters
    const [pathPart, queryPart] = dest.split('?');
    if (queryPart) {
      const params = new URLSearchParams(queryPart);
      params.delete('token');
      params.delete('auth_token');
      params.delete('session_expired');
      params.delete('logout');
      const cleanQuery = params.toString();
      dest = pathPart + (cleanQuery ? `?${cleanQuery}` : '');
    }

    return dest.startsWith('/') ? dest : `/${dest}`;
  } catch {
    return '/dashboard/';
  }
};

export function AdminLogin() {
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();

  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [loading, setLoading] = useState(false);
  const [checkingSession, setCheckingSession] = useState(true);
  const [errorMsg, setErrorMsg] = useState('');
  const [successMsg, setSuccessMsg] = useState('');

  const emailInputRef = useRef<HTMLInputElement>(null);

  /* ── 1. Initial Authentication & Redirect Loop Guard ─────────────── */
  useEffect(() => {
    let isMounted = true;

    const handleInitialAuth = async () => {
      // Check query signals
      const isLogout = searchParams.get('logout') === '1' || searchParams.get('logout') === 'true';
      const isExpired = searchParams.get('session_expired') === '1' || searchParams.get('auth_error') === '1';
      const errorParam = searchParams.get('error');

      if (isLogout) {
        clearAdminTokens();
        sessionStorage.removeItem('ak23_admin_redirect_ts');
        sessionStorage.removeItem('ak23_admin_redirect_count');
        if (isMounted) {
          setSuccessMsg('You have been securely signed out from the Control Center.');
          setCheckingSession(false);
        }
        return;
      }

      if (isExpired) {
        clearAdminTokens();
        sessionStorage.removeItem('ak23_admin_redirect_ts');
        sessionStorage.removeItem('ak23_admin_redirect_count');
        if (isMounted) {
          setErrorMsg('Administrative session expired or invalid. Please sign in again.');
          setCheckingSession(false);
        }
        return;
      }

      if (errorParam) {
        clearAdminTokens();
        if (isMounted) {
          setErrorMsg(decodeURIComponent(errorParam));
          setCheckingSession(false);
        }
        return;
      }

      // Loop Circuit Breaker: Halt rapid repeated redirections (browser shaking)
      const now = Date.now();
      const lastRedirectTs = parseInt(sessionStorage.getItem('ak23_admin_redirect_ts') || '0', 10);
      const redirectCount = parseInt(sessionStorage.getItem('ak23_admin_redirect_count') || '0', 10);

      if (now - lastRedirectTs < 4000 && redirectCount >= 2) {
        console.warn('[AdminLogin] Browser redirect loop detected and halted.');
        clearAdminTokens();
        sessionStorage.removeItem('ak23_admin_redirect_ts');
        sessionStorage.removeItem('ak23_admin_redirect_count');
        if (isMounted) {
          setErrorMsg('Authentication loop halted. Stale session tokens have been cleared.');
          setCheckingSession(false);
        }
        return;
      }

      // Read stored credentials
      const token = localStorage.getItem('ak23_admin_token') || localStorage.getItem('ak23_token');
      const userStr = localStorage.getItem('ak23_admin_user') || localStorage.getItem('ak23_user');

      if (!token || !userStr) {
        if (isMounted) setCheckingSession(false);
        return;
      }

      try {
        const localUser = JSON.parse(userStr);
        if (!localUser || !isAdmin(localUser)) {
          // Current user is a regular customer — do not bounce to admin
          if (isMounted) setCheckingSession(false);
          return;
        }

        // Verify the token live against /auth/me before deciding to redirect
        const res = await fetch(`${config.apiBaseUrl}/auth/me`, {
          headers: {
            'Authorization': `Bearer ${token}`,
            'Accept': 'application/json'
          },
          credentials: 'include'
        });

        if (!res.ok) {
          // Token is dead or rejected by backend (401/403)
          clearAdminTokens();
          if (isMounted) setCheckingSession(false);
          return;
        }

        const data = await res.json();
        const verifiedUser = data?.data?.user || data?.user;
        const isLoggedIn = data?.data?.is_logged_in ?? data?.is_logged_in;

        if (!isLoggedIn || !verifiedUser || !isAdmin(verifiedUser)) {
          // Backend did not authenticate an admin
          clearAdminTokens();
          if (isMounted) setCheckingSession(false);
          return;
        }

        // Admin session verified! Update loop breaker timestamps
        sessionStorage.setItem('ak23_admin_redirect_ts', String(now));
        sessionStorage.setItem('ak23_admin_redirect_count', String(redirectCount + 1));

        // Ensure active cookies are set
        document.cookie = `ak23_admin_token=${token}; path=/; max-age=604800; SameSite=Lax`;
        document.cookie = `ak23_token=${token}; path=/; max-age=604800; SameSite=Lax`;

        if (isMounted) {
          setSuccessMsg('Session active. Entering Admin Control Center…');
        }

        const dest = cleanDestination(searchParams.get('redirect'));
        const sep = dest.includes('?') ? '&' : '?';
        const target = getAbsoluteUrl(dest) + `${sep}token=${encodeURIComponent(token)}`;

        setTimeout(() => {
          window.location.href = target;
        }, 300);
      } catch {
        // Network error or offline
        if (isMounted) setCheckingSession(false);
      }
    };

    handleInitialAuth();

    return () => {
      isMounted = false;
    };
  }, [searchParams]);

  // Focus email input once session check completes
  useEffect(() => {
    if (!checkingSession && !loading) {
      emailInputRef.current?.focus();
    }
  }, [checkingSession, loading]);

  /* ── 2. Login Form Submission ────────────────────────────────────── */
  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!email || !password) {
      setErrorMsg('Please enter both email and password.');
      return;
    }

    setLoading(true);
    setErrorMsg('');
    setSuccessMsg('');

    try {
      const res = await api.auth.login(email.trim(), password);

      if (res && (res.success || (res as any).status === 'success')) {
        const user = res.user || (res as any).data?.user;
        const token = res.token || (res as any).access_token || (res as any).data?.access_token;

        // Verify admin authorization
        if (!user || !isAdmin(user)) {
          clearAdminTokens();
          setErrorMsg('Access Denied: This account does not possess administrator privileges.');
          setLoading(false);
          return;
        }

        // Store dedicated admin token & user
        if (token) {
          localStorage.setItem('ak23_admin_token', token);
          localStorage.setItem('ak23_token', token);
          document.cookie = `ak23_admin_token=${token}; path=/; max-age=604800; SameSite=Lax`;
          document.cookie = `ak23_token=${token}; path=/; max-age=604800; SameSite=Lax`;
        }
        if (user) {
          localStorage.setItem('ak23_admin_user', JSON.stringify(user));
          localStorage.setItem('ak23_user', JSON.stringify(user));
        }

        // Reset loop counters on intentional successful login
        sessionStorage.removeItem('ak23_admin_redirect_ts');
        sessionStorage.removeItem('ak23_admin_redirect_count');

        // Sync backend PHP session via /auth/me
        try {
          await fetch(`${config.apiBaseUrl}/auth/me`, {
            headers: token ? { 'Authorization': `Bearer ${token}` } : {},
            credentials: 'include',
          });
        } catch {
          // ignore
        }

        setSuccessMsg('Authentication successful! Launching Control Center…');

        setTimeout(() => {
          const dest = cleanDestination(searchParams.get('redirect'));
          const sep = dest.includes('?') ? '&' : '?';
          const target = getAbsoluteUrl(dest) + (token ? `${sep}token=${encodeURIComponent(token)}` : '');
          window.location.href = target;
        }, 500);
      } else {
        const msg = res?.error || res?.message || 'Invalid credentials or login failed.';
        setErrorMsg(msg);
      }
    } catch (err: any) {
      setErrorMsg(err.message || 'An error occurred during authentication. Please try again.');
    } finally {
      setLoading(false);
    }
  };

  const handleManualReset = () => {
    clearAdminTokens();
    sessionStorage.removeItem('ak23_admin_redirect_ts');
    sessionStorage.removeItem('ak23_admin_redirect_count');
    setErrorMsg('');
    setSuccessMsg('Session tokens and cookies reset. You may now log in fresh.');
    setEmail('');
    setPassword('');
  };

  return (
    <div style={{
      minHeight: '100vh',
      backgroundColor: '#07090E',
      backgroundImage: 'radial-gradient(ellipse 80% 50% at 50% -20%, rgba(245, 158, 11, 0.12), transparent 70%), radial-gradient(ellipse 50% 50% at 50% 120%, rgba(30, 41, 59, 0.4), transparent)',
      display: 'flex',
      alignItems: 'center',
      justifyContent: 'center',
      padding: '1.5rem',
      position: 'relative',
      fontFamily: "'Outfit', 'Inter', -apple-system, sans-serif",
      color: '#fff'
    }}>
      <motion.div
        initial={{ opacity: 0, y: 24 }}
        animate={{ opacity: 1, y: 0 }}
        transition={{ duration: 0.5, ease: [0.22, 1, 0.36, 1] }}
        style={{ position: 'relative', zIndex: 10, width: '100%', maxWidth: '440px' }}
      >
        {/* Return Link */}
        <Link
          to="/"
          style={{
            display: 'inline-flex',
            alignItems: 'center',
            gap: '0.5rem',
            color: '#64748b',
            textDecoration: 'none',
            fontSize: '0.8rem',
            fontWeight: 600,
            marginBottom: '1.25rem',
            letterSpacing: '0.02em',
            transition: 'color 0.2s'
          }}
          onMouseEnter={e => (e.currentTarget.style.color = '#F59E0B')}
          onMouseLeave={e => (e.currentTarget.style.color = '#64748b')}
        >
          <ArrowLeft size={14} />
          Return to Storefront
        </Link>

        {/* Login Card */}
        <div style={{
          position: 'relative',
          background: 'rgba(15, 23, 42, 0.85)',
          backdropFilter: 'blur(30px)',
          WebkitBackdropFilter: 'blur(30px)',
          borderRadius: '1.5rem',
          padding: '2.5rem 2.25rem',
          boxShadow: '0 25px 60px -15px rgba(0, 0, 0, 0.8), 0 0 40px -10px rgba(245, 158, 11, 0.1)',
          overflow: 'hidden',
          border: '1px solid rgba(245, 158, 11, 0.2)'
        }}>
          {/* Top Gold Accent Bar */}
          <div style={{
            position: 'absolute',
            top: 0,
            left: 0,
            right: 0,
            height: '3px',
            background: 'linear-gradient(90deg, #F59E0B, #FBB034, #F59E0B)',
            boxShadow: '0 0 12px rgba(245, 158, 11, 0.6)'
          }} />

          {/* Header */}
          <div style={{ textAlign: 'center', marginBottom: '1.75rem' }}>
            <motion.div
              initial={{ scale: 0.85, opacity: 0 }}
              animate={{ scale: 1, opacity: 1 }}
              transition={{ delay: 0.1, duration: 0.4 }}
              style={{
                width: 72,
                height: 72,
                margin: '0 auto 1.25rem',
                background: 'linear-gradient(135deg, rgba(245, 158, 11, 0.15), rgba(15, 23, 42, 0.9))',
                borderRadius: '20px',
                display: 'flex',
                alignItems: 'center',
                justifyContent: 'center',
                border: '1px solid rgba(245, 158, 11, 0.35)',
                boxShadow: '0 12px 24px rgba(0,0,0,0.4), inset 0 0 15px rgba(245, 158, 11, 0.1)'
              }}
            >
              <ShieldCheck size={36} color="#F59E0B" />
            </motion.div>

            <div style={{ display: 'inline-flex', alignItems: 'center', gap: '0.375rem', padding: '0.25rem 0.75rem', background: 'rgba(245, 158, 11, 0.1)', border: '1px solid rgba(245, 158, 11, 0.25)', borderRadius: '9999px', marginBottom: '0.75rem' }}>
              <span style={{ width: 6, height: 6, borderRadius: '50%', backgroundColor: '#F59E0B', display: 'inline-block' }} />
              <span style={{ fontSize: '0.65rem', fontWeight: 800, textTransform: 'uppercase', letterSpacing: '0.1em', color: '#FBB034' }}>
                Admin Portal
              </span>
            </div>

            <h1 style={{ fontSize: '1.65rem', fontWeight: 900, color: '#ffffff', margin: '0 0 0.35rem 0', letterSpacing: '-0.025em' }}>
              AK23 Control Center
            </h1>
            <p style={{ color: '#94a3b8', fontSize: '0.85rem', margin: 0, fontWeight: 500 }}>
              Authorized management authentication
            </p>
          </div>

          {/* Verification Badge */}
          {checkingSession && (
            <div style={{
              display: 'flex',
              alignItems: 'center',
              justifyContent: 'center',
              gap: '0.5rem',
              padding: '0.6rem 1rem',
              background: 'rgba(245, 158, 11, 0.08)',
              border: '1px solid rgba(245, 158, 11, 0.2)',
              borderRadius: '0.75rem',
              color: '#FBB034',
              fontSize: '0.8rem',
              fontWeight: 600,
              marginBottom: '1.25rem'
            }}>
              <Loader2 size={14} style={{ animation: 'spin 1s linear infinite' }} />
              <span>Checking administrative session…</span>
            </div>
          )}

          {/* Feedback Alerts */}
          <AnimatePresence>
            {errorMsg && (
              <motion.div
                key="err"
                initial={{ opacity: 0, y: -8, height: 0 }}
                animate={{ opacity: 1, y: 0, height: 'auto' }}
                exit={{ opacity: 0, y: -8, height: 0 }}
                style={{
                  display: 'flex',
                  alignItems: 'flex-start',
                  gap: '0.625rem',
                  background: 'rgba(239, 68, 68, 0.1)',
                  border: '1px solid rgba(239, 68, 68, 0.3)',
                  color: '#f87171',
                  padding: '0.75rem 1rem',
                  borderRadius: '0.875rem',
                  fontSize: '0.825rem',
                  marginBottom: '1.25rem',
                  lineHeight: 1.4
                }}
              >
                <ShieldAlert size={16} style={{ flexShrink: 0, marginTop: '2px' }} />
                <span>{errorMsg}</span>
              </motion.div>
            )}

            {successMsg && (
              <motion.div
                key="ok"
                initial={{ opacity: 0, y: -8, height: 0 }}
                animate={{ opacity: 1, y: 0, height: 'auto' }}
                exit={{ opacity: 0, y: -8, height: 0 }}
                style={{
                  display: 'flex',
                  alignItems: 'center',
                  gap: '0.625rem',
                  background: 'rgba(34, 197, 94, 0.1)',
                  border: '1px solid rgba(34, 197, 94, 0.3)',
                  color: '#4ade80',
                  padding: '0.75rem 1rem',
                  borderRadius: '0.875rem',
                  fontSize: '0.825rem',
                  marginBottom: '1.25rem'
                }}
              >
                <CheckCircle size={16} style={{ flexShrink: 0 }} />
                <span>{successMsg}</span>
              </motion.div>
            )}
          </AnimatePresence>

          {/* Form */}
          <form onSubmit={handleSubmit} style={{ display: 'flex', flexDirection: 'column', gap: '1.1rem' }}>
            {/* Email Field */}
            <div>
              <label style={{ display: 'block', fontSize: '0.725rem', fontWeight: 700, textTransform: 'uppercase', letterSpacing: '0.08em', color: '#94a3b8', marginBottom: '0.4rem' }}>
                Admin Email / Account
              </label>
              <div style={{ position: 'relative' }}>
                <div style={{ position: 'absolute', left: '1rem', top: '50%', transform: 'translateY(-50%)', color: '#64748b', display: 'flex', alignItems: 'center', pointerEvents: 'none' }}>
                  <Mail size={16} />
                </div>
                <input
                  ref={emailInputRef}
                  type="email"
                  required
                  placeholder="admin@ak23studiokits.com"
                  value={email}
                  onChange={e => setEmail(e.target.value)}
                  disabled={loading || checkingSession}
                  style={{
                    width: '100%',
                    boxSizing: 'border-box',
                    padding: '0.8rem 1rem 0.8rem 2.75rem',
                    background: 'rgba(5, 8, 16, 0.75)',
                    border: '1px solid rgba(255, 255, 255, 0.1)',
                    borderRadius: '0.75rem',
                    color: '#ffffff',
                    fontSize: '0.9rem',
                    outline: 'none',
                    transition: 'all 0.2s',
                    opacity: (loading || checkingSession) ? 0.7 : 1
                  }}
                  onFocus={e => {
                    e.currentTarget.style.borderColor = '#F59E0B';
                    e.currentTarget.style.boxShadow = '0 0 0 3px rgba(245, 158, 11, 0.15)';
                  }}
                  onBlur={e => {
                    e.currentTarget.style.borderColor = 'rgba(255, 255, 255, 0.1)';
                    e.currentTarget.style.boxShadow = 'none';
                  }}
                />
              </div>
            </div>

            {/* Password Field */}
            <div>
              <label style={{ display: 'block', fontSize: '0.725rem', fontWeight: 700, textTransform: 'uppercase', letterSpacing: '0.08em', color: '#94a3b8', marginBottom: '0.4rem' }}>
                Admin Password
              </label>
              <div style={{ position: 'relative' }}>
                <div style={{ position: 'absolute', left: '1rem', top: '50%', transform: 'translateY(-50%)', color: '#64748b', display: 'flex', alignItems: 'center', pointerEvents: 'none' }}>
                  <Lock size={16} />
                </div>
                <input
                  type={showPassword ? 'text' : 'password'}
                  required
                  placeholder="••••••••••••"
                  value={password}
                  onChange={e => setPassword(e.target.value)}
                  disabled={loading || checkingSession}
                  style={{
                    width: '100%',
                    boxSizing: 'border-box',
                    padding: '0.8rem 2.75rem 0.8rem 2.75rem',
                    background: 'rgba(5, 8, 16, 0.75)',
                    border: '1px solid rgba(255, 255, 255, 0.1)',
                    borderRadius: '0.75rem',
                    color: '#ffffff',
                    fontSize: '0.9rem',
                    outline: 'none',
                    transition: 'all 0.2s',
                    opacity: (loading || checkingSession) ? 0.7 : 1
                  }}
                  onFocus={e => {
                    e.currentTarget.style.borderColor = '#F59E0B';
                    e.currentTarget.style.boxShadow = '0 0 0 3px rgba(245, 158, 11, 0.15)';
                  }}
                  onBlur={e => {
                    e.currentTarget.style.borderColor = 'rgba(255, 255, 255, 0.1)';
                    e.currentTarget.style.boxShadow = 'none';
                  }}
                />
                <button
                  type="button"
                  onClick={() => setShowPassword(!showPassword)}
                  style={{
                    position: 'absolute',
                    right: '0.75rem',
                    top: '50%',
                    transform: 'translateY(-50%)',
                    background: 'none',
                    border: 'none',
                    color: '#64748b',
                    cursor: 'pointer',
                    padding: '0.25rem',
                    display: 'flex',
                    alignItems: 'center',
                    transition: 'color 0.2s'
                  }}
                  onMouseEnter={e => (e.currentTarget.style.color = '#fff')}
                  onMouseLeave={e => (e.currentTarget.style.color = '#64748b')}
                  aria-label={showPassword ? 'Hide password' : 'Show password'}
                >
                  {showPassword ? <EyeOff size={16} /> : <Eye size={16} />}
                </button>
              </div>
            </div>

            {/* Submit Button */}
            <button
              type="submit"
              disabled={loading || checkingSession}
              style={{
                marginTop: '0.5rem',
                width: '100%',
                padding: '0.85rem 1.5rem',
                background: (loading || checkingSession) ? 'rgba(245, 158, 11, 0.5)' : 'linear-gradient(135deg, #F59E0B, #D97706)',
                border: 'none',
                borderRadius: '0.75rem',
                color: '#000000',
                fontSize: '0.9rem',
                fontWeight: 800,
                letterSpacing: '0.02em',
                cursor: (loading || checkingSession) ? 'not-allowed' : 'pointer',
                display: 'flex',
                alignItems: 'center',
                justifyContent: 'center',
                gap: '0.5rem',
                boxShadow: '0 8px 20px rgba(245, 158, 11, 0.3)',
                transition: 'all 0.2s'
              }}
              onMouseEnter={e => {
                if (!loading && !checkingSession) {
                  e.currentTarget.style.background = 'linear-gradient(135deg, #FBB034, #F59E0B)';
                  e.currentTarget.style.transform = 'translateY(-1px)';
                  e.currentTarget.style.boxShadow = '0 12px 25px rgba(245, 158, 11, 0.4)';
                }
              }}
              onMouseLeave={e => {
                if (!loading && !checkingSession) {
                  e.currentTarget.style.background = 'linear-gradient(135deg, #F59E0B, #D97706)';
                  e.currentTarget.style.transform = 'translateY(0)';
                  e.currentTarget.style.boxShadow = '0 8px 20px rgba(245, 158, 11, 0.3)';
                }
              }}
            >
              {loading ? (
                <>
                  <Loader2 size={18} style={{ animation: 'spin 1s linear infinite' }} />
                  <span>Verifying Credentials…</span>
                </>
              ) : (
                <>
                  <Lock size={16} />
                  <span>Sign In to Admin Panel</span>
                </>
              )}
            </button>
          </form>

          {/* Session Reset / Troubleshoot Action */}
          <div style={{
            marginTop: '1.5rem',
            textAlign: 'center',
            display: 'flex',
            justifyContent: 'center'
          }}>
            <button
              type="button"
              onClick={handleManualReset}
              style={{
                background: 'transparent',
                border: 'none',
                color: '#64748b',
                fontSize: '0.75rem',
                cursor: 'pointer',
                display: 'inline-flex',
                alignItems: 'center',
                gap: '0.35rem',
                transition: 'color 0.2s'
              }}
              onMouseEnter={e => (e.currentTarget.style.color = '#94a3b8')}
              onMouseLeave={e => (e.currentTarget.style.color = '#64748b')}
              title="Clears all stored admin tokens and reset browser cookie state"
            >
              <RefreshCw size={12} />
              <span>Reset & Purge Admin Cache</span>
            </button>
          </div>

          {/* Security Notice Footer */}
          <div style={{
            marginTop: '1.25rem',
            paddingTop: '1.25rem',
            borderTop: '1px solid rgba(255, 255, 255, 0.06)',
            textAlign: 'center'
          }}>
            <p style={{ color: '#475569', fontSize: '0.75rem', margin: 0, fontWeight: 500 }}>
              Protected administrative area. All activities are monitored and logged.
            </p>
          </div>
        </div>
      </motion.div>

      <style>{`
        @keyframes spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
      `}</style>
    </div>
  );
}
