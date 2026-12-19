import React, { createContext, useContext, useEffect, useState } from 'react';
import { api, SiteSettings } from '../services/api';

interface SettingsContextType {
    settings: SiteSettings | null;
    isLoading: boolean;
    error: string | null;
}

const SettingsContext = createContext<SettingsContextType | undefined>(undefined);

export function SettingsProvider({ children }: { children: React.ReactNode }) {
    const [settings, setSettings] = useState<SiteSettings | null>(null);
    const [isLoading, setIsLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        const fetchSettings = async () => {
            try {
                const response = await api.settings.get();
                if (response.success && response.data) {
                    setSettings(response.data);
                    // Update document title if needed
                    if (response.data.site_name) {
                        document.title = response.data.site_name;
                    }
                } else {
                    setError('Failed to load settings');
                }
            } catch (err) {
                console.error('Failed to fetch settings:', err);
                setError('Failed to fetch settings');
            } finally {
                setIsLoading(false);
            }
        };

        fetchSettings();
    }, []);

    return (
        <SettingsContext.Provider value={{ settings, isLoading, error }}>
            {children}
        </SettingsContext.Provider>
    );
}

export function useSettings() {
    const context = useContext(SettingsContext);
    if (context === undefined) {
        throw new Error('useSettings must be used within a SettingsProvider');
    }
    return context;
}
