interface ImportMetaEnv {
    VITE_API_BASE_URL?: string;
    VITE_SITE_NAME?: string;
    VITE_SITE_URL?: string;
    DEV?: boolean;
    PROD?: boolean;
}

export const getApiBaseUrl = (): string => {
    // 1. Injected configuration from PHP wrapper (if present)
    if (typeof window !== 'undefined' && (window as any).__AK23_CONFIG__?.apiBaseUrl) {
        return (window as any).__AK23_CONFIG__.apiBaseUrl;
    }

    // 2. Vite dev server running on dev port (e.g. 5173, 3000)
    if (typeof window !== 'undefined' && (window.location.port === '5173' || window.location.port === '3000')) {
        return '/api/v1';
    }

    // 3. Check document base tag if defined with a path
    if (typeof document !== 'undefined') {
        const baseHref = document.querySelector('base')?.getAttribute('href');
        if (baseHref && baseHref !== '/' && baseHref.startsWith('/')) {
            return `${baseHref.replace(/\/$/, '')}/api/v1`;
        }
    }

    // 4. Subdirectory detection from current URL path (e.g. http://localhost/ak23studikit/...)
    if (typeof window !== 'undefined') {
        const pathSegments = window.location.pathname.split('/').filter(Boolean);
        if (pathSegments.length > 0 && (window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1')) {
            const firstSeg = pathSegments[0];
            if (firstSeg === 'ak23studikit') {
                return `/${firstSeg}/api/v1`;
            }
        }
    }

    // 5. Explicit Vite env variable
    const env = (import.meta as any).env as ImportMetaEnv;
    if (env?.VITE_API_BASE_URL) {
        return env.VITE_API_BASE_URL;
    }

    return '/api/v1';
};

export const API_BASE_URL = getApiBaseUrl();

const env = (import.meta as any).env as ImportMetaEnv;

export const config = {
    get apiBaseUrl() {
        return getApiBaseUrl();
    },
    siteName: env?.VITE_SITE_NAME || 'AK23 Studio Kits',
    siteUrl: env?.VITE_SITE_URL || (typeof window !== 'undefined' ? window.location.origin : ''),
    isDevelopment: env?.DEV || false,
    isProduction: env?.PROD || false,
    googleClientId: '689451243598-pfpp0384omt30as3lcrrte69ksgb36b3.apps.googleusercontent.com',
};

export default config;

