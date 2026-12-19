import { useState, useEffect } from 'react';
import { motion, AnimatePresence } from 'motion/react';
import {
  Music2, Heart, ShoppingBag, Download,
  ArrowLeft, Loader2, AlertCircle, CheckCircle,
} from 'lucide-react';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { useLanguage } from '../context/language-context';
import api from '../services/api';
import { getAbsoluteUrl, isAdmin } from '../utils/url';
import config from '../config';

export function Auth() {
  const { t } = useLanguage();
  const navigate = useNavigate();
  const [googleLoading, setGoogleLoading] = useState(false);
  const [errorMsg, setErrorMsg] = useState('');
  const [successMsg, setSuccessMsg] = useState('');
  const [searchParams] = useSearchParams();

  /* ── Auto-redirect if already authenticated ─────────── */
  useEffect(() => {
    const checkExistingSession = async () => {
      const userStr = localStorage.getItem('ak23_user');
      const token = localStorage.getItem('ak23_token');
      if (!userStr && !token) return;

      try {
        const localUser = userStr ? JSON.parse(userStr) : null;
        if (localUser) {
          const redirectParam = searchParams.get('redirect');
          if (isAdmin(localUser)) {
            const dest = redirectParam ? decodeURIComponent(redirectParam) : '/dashboard/';
            if (dest.startsWith('/dashboard') || dest.includes('.php')) {
              const sep = dest.includes('?') ? '&' : '?';
              const target = getAbsoluteUrl(dest) + (token ? `${sep}token=${encodeURIComponent(token)}` : '');
              window.location.href = target;
              return;
            }
          }
          const dest = redirectParam ? decodeURIComponent(redirectParam) : '/';
          navigate(dest);
        }
      } catch (e) {
        // ignore
      }
    };

    checkExistingSession();
  }, [searchParams, navigate]);

  /* ── Handle Google OAuth callback ───────────────────────────── */
  useEffect(() => {
    // 1. Initialize Google Identity Services
    const initGoogle = () => {
      const google = (window as any).google;
      if (!google) return;

      google.accounts.id.initialize({
        client_id: config.googleClientId,
        callback: handleGoogleV3Response,
        auto_select: false,
        cancel_on_tap_outside: true,
      });

      // Render the button into the container
      const buttonDiv = document.getElementById('google-button-container');
      if (buttonDiv) {
        google.accounts.id.renderButton(buttonDiv, {
          type: 'standard',
          theme: 'outline',
          size: 'large',
          text: 'continue_with',
          shape: 'pill',
          logo_alignment: 'left',
          width: buttonDiv.offsetWidth || 400
        });
      }
    };

    // Load Google script if not already present
    if (!(window as any).google) {
      const script = document.createElement('script');
      script.src = 'https://accounts.google.com/gsi/client';
      script.async = true;
      script.defer = true;
      script.onload = initGoogle;
      document.body.appendChild(script);
    } else {
      initGoogle();
    }

    // Handle existing callback logic (if any)
    const error = searchParams.get('error');
    if (error) {
      setErrorMsg(decodeURIComponent(error));
      window.history.replaceState({}, '', window.location.pathname);
    }
  }, [searchParams]);

  const handleGoogleV3Response = async (response: any) => {
    setGoogleLoading(true);
    setErrorMsg('');
    try {
      const res = await fetch(`${config.apiBaseUrl}/auth/google`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ credential: response.credential }),
        credentials: 'include',
      });
      const result = await res.json();
      const user = result.data?.user || result.user;
      const token = result.data?.access_token || result.access_token;

      if (result.status === 'success' || result.success) {
        if (token) {
          localStorage.setItem('ak23_token', token);
          document.cookie = `ak23_token=${token}; path=/; max-age=604800; SameSite=Lax`;
        }
        if (user) localStorage.setItem('ak23_user', JSON.stringify(user));
        setSuccessMsg('Signed in with Google! Redirecting…');
        setTimeout(() => {
          const redirectParam = searchParams.get('redirect');
          if (isAdmin(user)) {
            const dest = redirectParam ? decodeURIComponent(redirectParam) : '/dashboard/';
            if (dest.startsWith('/dashboard') || dest.includes('.php')) {
              const sep = dest.includes('?') ? '&' : '?';
              const target = getAbsoluteUrl(dest) + (token ? `${sep}token=${encodeURIComponent(token)}` : '');
              window.location.href = target;
            } else {
              navigate(dest);
            }
          } else {
            const redirectTo = redirectParam ? decodeURIComponent(redirectParam) : '/';
            navigate(redirectTo);
          }
        }, 800);
      } else {
        setErrorMsg(result.message || 'Google sign-in failed.');
      }
    } catch (err) {
      setErrorMsg('Could not verify Google sign-in. Please try again.');
    } finally {
      setGoogleLoading(false);
    }
  };


  return (
    <div style={{ minHeight: '100vh', backgroundColor: '#0f172a', display: 'flex', alignItems: 'center', justifyContent: 'center', padding: '1rem', position: 'relative', overflow: 'hidden', fontFamily: "'Inter', sans-serif" }}>

      <motion.div initial={{ opacity: 0, y: 30 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: 0.7, ease: [0.22, 1, 0.36, 1] }}
        style={{ position: 'relative', zIndex: 10, width: '100%', maxWidth: '460px' }}>

        {/* Back link */}
        <Link to="/" style={{ display: 'inline-flex', alignItems: 'center', gap: '0.5rem', color: '#64748b', textDecoration: 'none', fontSize: '0.8rem', fontWeight: 500, marginBottom: '1rem', transition: 'color 0.2s' }}
          onMouseEnter={e => (e.currentTarget.style.color = '#f1f5f9')} onMouseLeave={e => (e.currentTarget.style.color = '#64748b')}>
          <ArrowLeft size={14} />
          {t('common.backToHome')}
        </Link>

        {/* Card */}
        <div style={{ 
          position: 'relative',
          background: 'rgba(15, 23, 42, 0.9)', 
          backdropFilter: 'blur(24px)', 
          WebkitBackdropFilter: 'blur(24px)', 
          borderRadius: '1.5rem', 
          padding: '2.5rem 2rem', 
          boxShadow: '0 25px 50px -12px rgba(0,0,0,0.5)',
          overflow: 'hidden',
          border: '1px solid rgba(255,255,255,0.05)'
        }}>
          {/* Branded Edge (Top Gradient) */}
          <div style={{ 
            position: 'absolute', 
            top: 0, 
            left: 0, 
            right: 0, 
            height: '4px', 
            background: 'linear-gradient(90deg, #FBB034, #e07020, #FBB034)',
            opacity: 0.8
          }} />

          {/* Header */}
          <div style={{ textAlign: 'center', marginBottom: '2rem' }}>
            <motion.div 
              initial={{ scale: 0.9, opacity: 0 }}
              animate={{ scale: 1, opacity: 1 }}
              transition={{ delay: 0.2 }}
              style={{ 
                width: 80, 
                height: 80, 
                margin: '0 auto 1.5rem',
                background: 'rgba(255,255,255,0.03)',
                borderRadius: '20px', 
                display: 'flex', 
                alignItems: 'center', 
                justifyContent: 'center', 
                border: '1px solid rgba(251,176,52,0.2)',
                boxShadow: '0 15px 30px rgba(0,0,0,0.2)'
              }}>
              <img src="/favicon.png" alt="AK23 Logo" style={{ width: 50, height: 50, objectFit: 'contain' }} />
            </motion.div>
            
            <h1 style={{ fontSize: '1.75rem', fontWeight: 900, color: '#ffffff', margin: '0 0 0.5rem 0', letterSpacing: '-0.025em' }}>
              Join AK23 Studio Kits
            </h1>
            <p style={{ color: '#94a3b8', fontSize: '0.9rem', margin: 0, fontWeight: 500, maxWidth: '280px', marginInline: 'auto' }}>
              The premium destination for pro studio sounds and kits.
            </p>
          </div>

          {/* Alerts */}
          <AnimatePresence>
            {errorMsg && (
              <motion.div key="err" initial={{ opacity: 0, y: -10, height: 0 }} animate={{ opacity: 1, y: 0, height: 'auto' }} exit={{ opacity: 0, y: -10, height: 0 }}
                style={{ display: 'flex', alignItems: 'center', gap: '0.625rem', background: 'rgba(239,68,68,0.08)', border: '1px solid rgba(239,68,68,0.25)', color: '#f87171', padding: '0.75rem 1rem', borderRadius: '0.875rem', fontSize: '0.85rem', marginBottom: '1.25rem' }}>
                <AlertCircle size={16} style={{ flexShrink: 0 }} /> {errorMsg}
              </motion.div>
            )}
            {successMsg && (
              <motion.div key="ok" initial={{ opacity: 0, y: -10, height: 0 }} animate={{ opacity: 1, y: 0, height: 'auto' }} exit={{ opacity: 0, y: -10, height: 0 }}
                style={{ display: 'flex', alignItems: 'center', gap: '0.625rem', background: 'rgba(34,197,94,0.08)', border: '1px solid rgba(34,197,94,0.25)', color: '#4ade80', padding: '0.75rem 1rem', borderRadius: '0.875rem', fontSize: '0.85rem', marginBottom: '1.25rem' }}>
                <CheckCircle size={16} style={{ flexShrink: 0 }} /> {successMsg}
              </motion.div>
            )}
          </AnimatePresence>

          {/* Google button */}
          <div style={{ padding: '1rem 0', minHeight: '60px' }}>
            {googleLoading && (
              <div style={{ display: 'flex', justifyContent: 'center', marginBottom: '0.5rem' }}>
                <Loader2 size={24} style={{ animation: 'spin 1s linear infinite', color: '#FBB034' }} />
              </div>
            )}
            <div 
              id="google-button-container" 
              style={{ width: '100%', display: googleLoading ? 'none' : 'block' }}
            ></div>
          </div>

          <div style={{ borderTop: '1px solid rgba(255,255,255,0.08)', marginTop: '2.5rem', paddingTop: '2rem', textAlign: 'center' }}>
            <p style={{ color: '#64748b', fontSize: '0.9rem', margin: 0 }}>
              By signing in, you agree to our{' '}
              <Link to="/terms" style={{ color: '#FBB034', textDecoration: 'none', fontWeight: 600 }}>Terms & Conditions</Link>
              {' '}and{' '}
              <Link to="/privacy" style={{ color: '#FBB034', textDecoration: 'none', fontWeight: 600 }}>Privacy Policy</Link>.
            </p>
          </div>
        </div>

        {/* Features footer */}
        <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr 1fr', gap: '0.5rem', marginTop: '1rem' }}>
          {[
            { Icon: Download, label: 'Downloads' },
            { Icon: Heart, label: 'Favorites' },
            { Icon: ShoppingBag, label: 'Secure' },
          ].map(({ Icon, label }) => (
            <div key={label} style={{ display: 'flex', alignItems: 'center', gap: '0.375rem', justifyContent: 'center' }}>
              <div style={{ width: 24, height: 24, borderRadius: '6px', background: 'rgba(241,144,52,0.08)', border: '1px solid rgba(241,144,52,0.15)', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                <Icon size={12} color="#FBB034" />
              </div>
              <span style={{ fontSize: '0.6rem', fontWeight: 700, textTransform: 'uppercase', letterSpacing: '0.05em', color: '#475569' }}>{label}</span>
            </div>
          ))}
        </div>
      </motion.div>

      <style>{`
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');
        @keyframes spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
        * { box-sizing: border-box; }
      `}</style>
    </div>
  );
}
