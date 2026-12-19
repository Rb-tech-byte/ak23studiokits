/**
 * Centralized utility for handling application and backend URLs
 */

/**
 * Builds an absolute URL for PHP/Backend pages, handling cross-origin dev environments
 * @param path The path relative to the project root (e.g., '/dashboard/')
 * @returns The absolute URL
 */
export const getAbsoluteUrl = (path: string | null | undefined): string => {
  if (!path) return '';
  if (typeof window === 'undefined') return path;
  
  const origin = window.location.origin;

  // Handle any path containing uploads/ (both absolute and relative, with or without leading slash)
  const uploadsIndex = path.indexOf('uploads/');
  if (uploadsIndex !== -1) {
    let rawUploads = path.substring(uploadsIndex); // e.g. uploads/...
    if (!rawUploads.startsWith('/')) {
      rawUploads = '/' + rawUploads;
    }
    try {
      rawUploads = encodeURI(decodeURI(rawUploads));
    } catch {
      rawUploads = encodeURI(rawUploads);
    }

    // In local development (port 5173), serve through Vite dev proxy on same-origin
    if (origin.includes(':517')) {
      return `${origin}${rawUploads}`;
    }
    // In production or local Apache deployment
    const pathname = window.location.pathname;
    let subDir = '';
    if (pathname.startsWith('/ak23studikit')) {
      subDir = '/ak23studikit';
    } else if (pathname.startsWith('/studio')) {
      subDir = '/studio';
    }
    return `${origin}${subDir}${rawUploads}`;
  }

  // If it's already an external absolute URL (e.g. Amazon, CDN), return it as-is
  if (path.startsWith('http://') || path.startsWith('https://')) {
    return path;
  }

  const normalizedPath = path.startsWith('/') ? path : `/${path}`;
  const pathname = typeof window !== 'undefined' ? window.location.pathname : '';
  
  // Auto-detect project subdirectory on Apache (e.g. /ak23studikit or /studio)
  let subDir = '';
  if (pathname.startsWith('/ak23studikit')) {
    subDir = '/ak23studikit';
  } else if (pathname.startsWith('/studio')) {
    subDir = '/studio';
  } else {
    const baseSubdir = (import.meta as any).env?.VITE_BASE_PATH || '';
    subDir = baseSubdir === '/' ? '' : baseSubdir.replace(/\/+$/, '');
  }

  // Strip duplicate subDir prefix from normalizedPath if already present
  let cleanPath = normalizedPath;
  if (subDir && (cleanPath === subDir || cleanPath.startsWith(subDir + '/'))) {
    cleanPath = cleanPath.slice(subDir.length);
    if (!cleanPath.startsWith('/')) {
      cleanPath = '/' + cleanPath;
    }
  }
  
  // Local development case (Vite port -> Apache port)
  if (origin.includes(':517')) {
    const isDashboard = cleanPath.toLowerCase().startsWith('/dashboard');
    if (isDashboard) {
      // Direct dashboard pages straight to the Apache backend (port 80)
      const base = (import.meta as any).env?.VITE_SITE_URL || origin.replace(/:\d+$/, "");
      const baseClean = base.replace(/\/+$/, "");
      if (subDir && baseClean.endsWith(subDir)) {
        return `${baseClean}${cleanPath}`;
      }
      return `${baseClean}${subDir}${cleanPath}`;
    } else {
      return `${origin}${cleanPath}`;
    }
  }
  
  // Standard production or local Apache deployment
  return `${origin.replace(/\/+$/, "")}${subDir}${cleanPath}`;
};

/**
 * Checks if a user is an admin based on their role
 */
export const isAdmin = (user: any): boolean => {
  if (!user) return false;
  const role = (typeof user === 'string' ? user : user?.role || '').toLowerCase();
  return role === 'admin' || role === 'super_admin' || role === 'superadmin';
};
