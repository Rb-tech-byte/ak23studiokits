import { useEffect } from 'react';
import { useLocation } from 'react-router';
import api from '../services/api';

/**
 * Hook to handle automatic analytics tracking
 */
export function useAnalytics() {
  const location = useLocation();

  useEffect(() => {
    // 1. Initial Session Tracking (Capture UTMs and Referrer)
    const trackSession = async () => {
      const searchParams = new URLSearchParams(window.location.search);
      const utm_source = searchParams.get('utm_source');
      const utm_medium = searchParams.get('utm_medium');
      const utm_campaign = searchParams.get('utm_campaign');
      const referrer = document.referrer;

      // Only track session on first load or if UTMs are present
      const hasUTMs = utm_source || utm_medium || utm_campaign;
      const isFirstLoad = !sessionStorage.getItem('session_tracked');

      if (hasUTMs || isFirstLoad) {
        try {
          await api.analytics.trackSession({
            utm_source,
            utm_medium,
            utm_campaign,
            referrer
          });
          sessionStorage.setItem('session_tracked', 'true');
        } catch (error) {
          console.error('Analytics session tracking failed:', error);
        }
      }
    };

    trackSession();
  }, []);

  useEffect(() => {
    // 2. Pageview Tracking on route change
    const trackPageview = async () => {
      try {
        await api.analytics.trackPageview({
          url: location.pathname + location.search,
          title: document.title
        });
      } catch (error) {
        console.error('Analytics pageview tracking failed:', error);
      }
    };

    trackPageview();
  }, [location.pathname, location.search]);

  // Return helper for custom event tracking
  const trackEvent = (category: string, action: string, label?: string, value?: number) => {
    api.analytics.trackEvent({ category, event_action: action, label, value })
      .catch(err => console.error('Analytics event tracking failed:', err));
  };

  return { trackEvent };
}
