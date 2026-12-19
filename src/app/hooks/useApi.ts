import { useState, useEffect } from 'react';

interface UseApiOptions {
    skip?: boolean;
}

export function useApi<T>(
    apiCall: () => Promise<T>,
    dependencies: any[] = [],
    options: UseApiOptions = {}
) {
    const [data, setData] = useState<T | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<Error | null>(null);

    const [refreshCount, setRefreshCount] = useState(0);

    const refetch = () => setRefreshCount(prev => prev + 1);

    useEffect(() => {
        if (options.skip) {
            setLoading(false);
            return;
        }

        let cancelled = false;

        const fetchData = async () => {
            try {
                // Only show loading on initial fetch
                if (refreshCount === 0) setLoading(true);
                setError(null);
                const result = await apiCall();
                if (!cancelled) {
                    setData(result);
                }
            } catch (err) {
                if (!cancelled) {
                    setError(err as Error);
                }
            } finally {
                if (!cancelled) {
                    setLoading(false);
                }
            }
        };

        fetchData();

        return () => {
            cancelled = true;
        };
    }, [...dependencies, refreshCount]);

    return { data, loading, error, refetch };
}
