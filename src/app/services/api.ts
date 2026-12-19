import { API_BASE_URL, getApiBaseUrl } from '../config';
import { Product } from '../types/product';
import { Bundle } from '../types/bundle';

// ─── Generic API Request Handler ─────────────────────────────────────────────
async function apiRequest<T>(endpoint: string, options?: RequestInit): Promise<T> {
    const cleanEndpoint = endpoint.startsWith('/') ? endpoint : `/${endpoint}`;
    const dynamicBaseUrl = getApiBaseUrl();
    const baseUrlClean = dynamicBaseUrl.endsWith('/') ? dynamicBaseUrl.slice(0, -1) : dynamicBaseUrl;
    const url = `${baseUrlClean}${cleanEndpoint}`;


    // Determine HTTP method: explicit > body-implies-POST > GET
    const hasBody = options?.body !== undefined;
    const method: string = options?.method || (hasBody ? 'POST' : 'GET');

    const fetchOptions: RequestInit = {
        credentials: 'include',
        ...options,
        method,
        headers: { ...(options?.headers as Record<string, string> | undefined) },
    };

    // Auto-set Content-Type for JSON string bodies (never for FormData)
    const bodyIsString = typeof fetchOptions.body === 'string';
    if (bodyIsString && !(fetchOptions.headers as any)['Content-Type']) {
        (fetchOptions.headers as any)['Content-Type'] = 'application/json';
    }

    // Attach JWT and user identity from localStorage if present
    if (typeof window !== 'undefined') {
        const token = localStorage.getItem('ak23_token') || localStorage.getItem('token');
        if (token) {
            (fetchOptions.headers as any)['Authorization'] = `Bearer ${token}`;
        }
        try {
            const storedUser = localStorage.getItem('ak23_user');
            if (storedUser) {
                const parsed = JSON.parse(storedUser);
                if (parsed?.email) {
                    (fetchOptions.headers as any)['X-Authenticated-User-Email'] = parsed.email;
                }
                if (parsed?.id) {
                    (fetchOptions.headers as any)['X-Authenticated-User-Id'] = parsed.id;
                }
            }
        } catch (e) {}
    }

    // Silent-fail analytics when offline
    if (typeof window !== 'undefined' && !navigator.onLine && endpoint.includes('analytics')) {
        return { success: false, message: 'Offline' } as any;
    }

    try {
        const response = await fetch(url, fetchOptions);

        // Handle 401 — clear stale tokens across storage and cookies
        if (response.status === 401) {
            if (typeof window !== 'undefined') {
                localStorage.removeItem('ak23_token');
                localStorage.removeItem('token');
                localStorage.removeItem('ak23_admin_token');
                localStorage.removeItem('ak23_admin_user');
                try {
                    const uStr = localStorage.getItem('ak23_user');
                    if (uStr) {
                        const parsed = JSON.parse(uStr);
                        const r = (parsed?.role || '').toLowerCase();
                        if (r === 'admin' || r === 'super_admin' || r === 'superadmin') {
                            localStorage.removeItem('ak23_user');
                        }
                    }
                } catch {
                    localStorage.removeItem('ak23_user');
                }
                const past = 'Thu, 01 Jan 1970 00:00:00 GMT';
                document.cookie = `ak23_admin_token=; path=/; expires=${past}; SameSite=Lax`;
                document.cookie = `ak23_token=; path=/; expires=${past}; SameSite=Lax`;
            }
            return { success: false, message: 'Unauthorized', error: 'Unauthorized' } as any;
        }

        // Handle non-OK responses
        if (!response.ok) {
            const errorText = await response.text();
            // HTML error page (PHP fatal, 502, etc.)
            if (errorText.trimStart().startsWith('<')) {
                throw new Error(`Server error (${response.status})`);
            }
            let parsedMessage = `API Error: ${response.status}`;
            try {
                const json = JSON.parse(errorText);
                parsedMessage = json.message || json.error || parsedMessage;
            } catch { /* not JSON */ }
            throw new Error(parsedMessage);
        }

        const result = await response.json();

        if (result && typeof result === 'object') {
            // Normalise status:'success' → success:true  (PHP Response class uses status key)
            if (result.status === 'success' && result.success === undefined) result.success = true;
            if (result.status === 'error'   && result.success === undefined) result.success = false;

            // Mirror metadata ↔ pagination
            if (result.metadata && !result.pagination) result.pagination = result.metadata;
            else if (result.pagination && !result.metadata) result.metadata = result.pagination;

            // Hoist pagination fields to root (only if not already set by server)
            if (result.pagination) {
                if (result.total === undefined) {
                    if (result.pagination.total !== undefined) result.total = Number(result.pagination.total);
                    else if (result.pagination.total_records !== undefined) result.total = Number(result.pagination.total_records);
                }
                if (result.limit === undefined) {
                    if (result.pagination.limit !== undefined) result.limit = Number(result.pagination.limit);
                    else if (result.pagination.per_page !== undefined) result.limit = Number(result.pagination.per_page);
                }
                if (result.offset === undefined) {
                    if (result.pagination.offset !== undefined) result.offset = Number(result.pagination.offset);
                    else if (result.pagination.page !== undefined || result.pagination.current_page !== undefined) {
                        const page = Number(result.pagination.page || result.pagination.current_page || 1);
                        const perPage = Number(result.pagination.per_page || result.pagination.limit || 20);
                        result.offset = (page - 1) * perPage;
                    }
                }
            }
            // Hoist counts object if present in metadata or pagination
            if (result.counts === undefined) {
                if (result.metadata?.counts && typeof result.metadata.counts === 'object') {
                    result.counts = result.metadata.counts;
                } else if (result.pagination?.counts && typeof result.pagination.counts === 'object') {
                    result.counts = result.pagination.counts;
                }
            }

            // Fallback count (never overwrite a real total from the server)
            if (result.count === undefined) {
                result.count = Array.isArray(result.data) ? result.data.length : (result.total || 0);
            }
        }

        return result;
    } catch (error) {
        // Silent fail for analytics
        if (endpoint.includes('analytics')) {
            return { success: false, message: 'Analytics failed' } as any;
        }

        let errorMessage = 'Network request failed';
        if (error instanceof TypeError && error.message === 'Failed to fetch') {
            errorMessage = 'Connection refused or blocked';
        } else if (error instanceof Error) {
            errorMessage = error.message;
        } else if (typeof error === 'string') {
            errorMessage = error;
        }

        console.groupCollapsed('❌ API Request Failed');
        console.error('URL:', url);
        console.error('Error:', errorMessage);
        if (typeof window !== 'undefined' && !navigator.onLine) console.warn('⚠️ Browser is OFFLINE.');
        console.groupEnd();

        return { success: false, message: errorMessage, error: errorMessage } as any;
    }
}

export type { Product, Bundle };

// ─── Shared Interfaces ────────────────────────────────────────────────────────
export interface SiteSettings {
    site_name: string;
    site_logo: string;
    site_description: string;
    contact_email: string;
    contact_phone: string;
    social_facebook: string;
    social_twitter: string;
    social_instagram: string;
    exchange_rate?: number;
}

export interface Category {
    id: string;
    name: string;
    slug: string;
    description: string;
    icon_name: string;
    is_active: boolean;
    display_order: number;
    subcategories?: Subcategory[];
}

export interface Subcategory {
    id: string;
    category_id: string;
    name: string;
    slug: string;
    description: string;
    is_active: boolean;
    display_order: number;
}

export interface ProductsResponse {
    success: boolean;
    count: number;
    total: number;
    limit: number;
    offset: number;
    data: Product[];
}

export interface CategoriesResponse {
    success: boolean;
    data: Category[];
}

export interface ProductDetailResponse {
    success: boolean;
    data: Product;
    related_products?: Product[];
    recent_reviews?: any[];
}

export interface OffersResponse {
    success: boolean;
    count: number;
    has_active_offers: boolean;
    data: Product[];
}

// ─── API Service ──────────────────────────────────────────────────────────────
export const api = {

    // ── Auth ──────────────────────────────────────────────────────────────────
    auth: {
        login: async (email: string, password: string) => {
            return apiRequest<{ success: boolean; token?: string; user?: any; message?: string; error?: string }>('/auth/login', {
                method: 'POST',
                body: JSON.stringify({ email, password }),
            });
        },
        register: async (payload: { name: string; email: string; password: string; [key: string]: any }) => {
            return apiRequest<{ success: boolean; token?: string; user?: any; message?: string; error?: string }>('/auth/register', {
                method: 'POST',
                body: JSON.stringify(payload),
            });
        },
        logout: async () => {
            return apiRequest<{ success: boolean; message?: string }>('/auth/logout', {
                method: 'POST',
                body: JSON.stringify({}),
            });
        },
        me: async () => {
            return apiRequest<{ success: boolean; is_logged_in: boolean; user?: any }>('/auth/me');
        },
        googleCallback: async (code: string) => {
            return apiRequest<{ success: boolean; token?: string; user?: any; message?: string }>('/auth/google/callback', {
                method: 'POST',
                body: JSON.stringify({ code }),
            });
        },
    },

    // ── Products ──────────────────────────────────────────────────────────────
    products: {
        getAll: async (params?: {
            category?: string;
            subcategory?: string;
            min_price?: number;
            max_price?: number;
            search?: string;
            sort?: 'popular' | 'price_low' | 'price_high' | 'rating' | 'newest';
            limit?: number;
            offset?: number;
            page?: number;
        }): Promise<ProductsResponse> => {
            const q = new URLSearchParams();
            if (params) {
                Object.entries(params).forEach(([key, value]) => {
                    if (value !== undefined) q.append(key, String(value));
                });
            }
            return apiRequest<ProductsResponse>(`/products?${q.toString()}`);
        },

        getById: async (id: string): Promise<ProductDetailResponse> => {
            return apiRequest<ProductDetailResponse>(`/products/${id}`);
        },

        getFeatured: async (limit = 12): Promise<ProductsResponse> => {
            return apiRequest<ProductsResponse>(`/products?featured=1&limit=${limit}`);
        },

        search: async (q = '', limit?: number): Promise<{ success: boolean; data: Product[] }> => {
            const params = new URLSearchParams();
            if (q) params.append('q', q);
            if (limit) params.append('limit', String(limit));
            return apiRequest<{ success: boolean; data: Product[] }>(`/products/search?${params.toString()}`);
        },
    },

    // ── Categories ────────────────────────────────────────────────────────────
    categories: {
        getAll: async (): Promise<CategoriesResponse> => {
            return apiRequest<CategoriesResponse>('/categories');
        },
        getById: async (id: string): Promise<Category> => {
            return apiRequest<Category>(`/categories/${id}`);
        },
        create: async (payload: { name: string; description?: string; display_order?: number; is_active?: boolean }) => {
            return apiRequest<{ success: boolean; data: any; message: string }>('/categories', {
                method: 'POST',
                body: JSON.stringify(payload),
            });
        },
        update: async (id: string, payload: any) => {
            return apiRequest<{ success: boolean; data: any; message: string }>(`/categories/${id}`, {
                method: 'PATCH',
                body: JSON.stringify(payload),
            });
        },
        delete: async (id: string) => {
            return apiRequest<{ success: boolean; message: string }>(`/categories/${id}`, {
                method: 'DELETE',
            });
        },
        getSubcategories: async (categoryId?: string) => {
            const q = categoryId ? `?category_id=${encodeURIComponent(categoryId)}` : '';
            return apiRequest<{ success: boolean; data: Subcategory[] }>(`/subcategories${q}`);
        },
        createSubcategory: async (payload: { category_id: string; name: string; description?: string; display_order?: number }) => {
            return apiRequest<{ success: boolean; data: any; message: string }>('/subcategories', {
                method: 'POST',
                body: JSON.stringify(payload),
            });
        },
        updateSubcategory: async (id: string, payload: any) => {
            return apiRequest<{ success: boolean; data: any; message: string }>(`/subcategories/${id}`, {
                method: 'PATCH',
                body: JSON.stringify(payload),
            });
        },
        deleteSubcategory: async (id: string) => {
            return apiRequest<{ success: boolean; message: string }>(`/subcategories/${id}`, {
                method: 'DELETE',
            });
        },
    },

    // ── Settings ──────────────────────────────────────────────────────────────
    settings: {
        get: async () => {
            return apiRequest<{ success: boolean; data: SiteSettings }>('/site/settings');
        },
        update: async (payload: Partial<SiteSettings>) => {
            return apiRequest<{ success: boolean; data: SiteSettings; message: string }>('/site/settings', {
                method: 'PUT',
                body: JSON.stringify(payload),
            });
        },
    },

    // ── Orders ────────────────────────────────────────────────────────────────
    orders: {
        getAll: async (params?: { status?: string; payment_status?: string; user_id?: string; search?: string; page?: number; per_page?: number }) => {
            const q = new URLSearchParams();
            if (params) {
                Object.entries(params).forEach(([key, val]) => {
                    if (val !== undefined) q.append(key, String(val));
                });
            }
            return apiRequest<{ success: boolean; data: any[]; pagination: any }>(`/orders?${q.toString()}`);
        },
        create: async (payload: any) => {
            return apiRequest<{ success: boolean; data?: any; order_id?: string; message?: string; error?: string }>('/orders/checkout', {
                method: 'POST',
                body: JSON.stringify(payload),
            });
        },
        validateCoupon: async (code: string) => {
            return apiRequest<{ success: boolean; data?: any; error?: string }>('/orders/validate-coupon', {
                method: 'POST',
                body: JSON.stringify({ code }),
            });
        },
        getHistory: async () => {
            return apiRequest<{ success: boolean; data: any[] }>('/dashboard/orders');
        },
        getById: async (id: string) => {
            return apiRequest<{ success: boolean; data?: any; message?: string; error?: string }>(`/orders/${id}`);
        },
        updateStatus: async (id: string, status: string) => {
            return apiRequest<{ success: boolean; message: string; data: any }>(`/orders/${id}/status`, {
                method: 'PATCH',
                body: JSON.stringify({ status }),
            });
        },
        cancel: async (id: string) => {
            return apiRequest<{ success: boolean; message: string }>(`/orders/${id}`, {
                method: 'DELETE',
            });
        },
    },

    // ── Payments ──────────────────────────────────────────────────────────────
    payments: {
        recordCash: async (orderId: string, amount?: number, currency?: 'TZS' | 'USD') => {
            return apiRequest<{ success: boolean; error?: string }>('/payments/cash', {
                method: 'POST',
                body: JSON.stringify({ order_id: orderId, amount, currency }),
            });
        },
        selcomPush: async (
            orderId: string,
            phone: string,
            amount: number,
            paymentType: 'wallet' | 'selcompesa' = 'wallet',
            buyerEmail?: string,
            buyerName?: string
        ) => {
            return apiRequest<{
                success: boolean;
                data?: { message: string; payment_token: string; selcom_order_id: string; trans_id: string };
                error?: string;
            }>('/payments/selcom/push', {
                method: 'POST',
                body: JSON.stringify({ order_id: orderId, phone, amount, payment_type: paymentType, buyer_email: buyerEmail, buyer_name: buyerName }),
            });
        },
        selcomQuery: async (orderId: string) => {
            return apiRequest<{
                success: boolean;
                data?: { payment_status: 'pending' | 'processing' | 'completed' | 'failed' | 'cancelled'; selcom_status?: string; from_cache?: boolean };
                error?: string;
            }>(`/payments/selcom/query/${orderId}`);
        },
        selcomCheckout: async (payload: {
            order_id: string; amount: number; buyer_email: string; buyer_name: string; buyer_phone: string;
            payment_methods?: string; billing_firstname?: string; billing_lastname?: string;
            billing_address1?: string; billing_city?: string; billing_region?: string;
            billing_postcode?: string; billing_country?: string; no_of_items?: number;
        }) => {
            return apiRequest<{
                success: boolean;
                data?: { payment_gateway_url: string; payment_token: string; selcom_order_id: string; gateway_buyer_uuid?: string };
                error?: string;
            }>('/payments/selcom/checkout', {
                method: 'POST',
                body: JSON.stringify(payload),
            });
        },
    },

    // ── User (authenticated) ──────────────────────────────────────────────────
    user: {
        session: async (): Promise<{ success: boolean; is_logged_in: boolean; user_id?: string; role?: string; user?: any }> => {
            return apiRequest('/auth/me');
        },
        me: async () => {
            return apiRequest<{ success: boolean; is_logged_in: boolean; user?: any }>('/auth/me');
        },
        logout: async (): Promise<{ success: boolean; message?: string }> => {
            return apiRequest<{ success: boolean; message?: string }>('/auth/logout', {
                method: 'POST',
                body: JSON.stringify({}),
            });
        },
        getLibrary: async (): Promise<{ success: boolean; data: Product[] }> => {
            return apiRequest<{ success: boolean; data: Product[] }>('/dashboard/library');
        },
        getFavorites: async (): Promise<{ success: boolean; data: Product[] }> => {
            return apiRequest<{ success: boolean; data: Product[] }>('/user/favorites');
        },
        toggleFavorite: async (productId: string): Promise<{ success: boolean; is_favorited: boolean; data: Product[] }> => {
            return apiRequest<{ success: boolean; is_favorited: boolean; data: Product[] }>('/user/favorites/toggle', {
                method: 'POST',
                body: JSON.stringify({ product_id: productId }),
            });
        },
        getCart: async () => {
            return apiRequest('/user/cart');
        },
        addToCart: async (productId: string, quantity = 1) => {
            return apiRequest('/user/cart', {
                method: 'POST',
                body: JSON.stringify({ product_id: productId, quantity }),
            });
        },
        updateCartItem: async (productId: string, quantity: number) => {
            return apiRequest(`/user/cart/${productId}`, {
                method: 'PUT',
                body: JSON.stringify({ quantity }),
            });
        },
        removeFromCart: async (productId: string) => {
            return apiRequest(`/user/cart/${productId}`, { method: 'DELETE' });
        },
        clearCart: async () => {
            return apiRequest('/user/cart', { method: 'DELETE' });
        },
        update: async (payload: { action: 'profile' | 'security' | 'preferences' } & any) => {
            return apiRequest<{ success: boolean; message: string }>('/user/profile', {
                method: 'PATCH',
                body: JSON.stringify(payload),
            });
        },
    },

    // ── Notifications ─────────────────────────────────────────────────────────
    notifications: {
        getAll: async (unreadOnly = false) => {
            return apiRequest<{ success: boolean; data: any[]; unread_count: number; pagination: any }>(`/user/notifications?unread_only=${unreadOnly ? 1 : 0}`);
        },
        markRead: async (id: string | 'all') => {
            return apiRequest<{ success: boolean; message: string }>(`/user/notifications/${id}/read`, {
                method: 'PATCH',
            });
        },
        delete: async (id: string) => {
            return apiRequest<{ success: boolean; message: string }>(`/user/notifications/${id}`, {
                method: 'DELETE',
            });
        },
    },

    // ── Bundles ───────────────────────────────────────────────────────────────
    bundles: {
        getAll: async (params?: { category?: string; search?: string; in_stock?: number; page?: number; per_page?: number }): Promise<{ success: boolean; data: Bundle[]; pagination?: any }> => {
            const q = new URLSearchParams();
            if (params) {
                Object.entries(params).forEach(([key, val]) => {
                    if (val !== undefined) q.append(key, String(val));
                });
            }
            return apiRequest<{ success: boolean; data: Bundle[]; pagination?: any }>(`/bundles?${q.toString()}`);
        },
        getById: async (id: string): Promise<{ success: boolean; data: Bundle }> => {
            return apiRequest<{ success: boolean; data: Bundle }>(`/bundles/${id}`);
        },
        create: async (payload: any) => {
            return apiRequest<{ success: boolean; data: Bundle; message: string }>('/bundles', {
                method: 'POST',
                body: JSON.stringify(payload),
            });
        },
        update: async (id: string, payload: any) => {
            return apiRequest<{ success: boolean; data: Bundle; message: string }>(`/bundles/${id}`, {
                method: 'PATCH',
                body: JSON.stringify(payload),
            });
        },
        delete: async (id: string) => {
            return apiRequest<{ success: boolean; message: string }>(`/bundles/${id}`, {
                method: 'DELETE',
            });
        },
    },

    // ── Discounts & Coupons ───────────────────────────────────────────────────
    discounts: {
        getAll: async (params?: { is_active?: number; search?: string; page?: number; limit?: number }) => {
            const q = new URLSearchParams();
            if (params) {
                Object.entries(params).forEach(([key, val]) => {
                    if (val !== undefined) q.append(key, String(val));
                });
            }
            return apiRequest<{ success: boolean; data: any[]; pagination: any }>(`/discounts?${q.toString()}`);
        },
        getById: async (idOrCode: string) => {
            return apiRequest<{ success: boolean; data: any }>(`/discounts/${idOrCode}`);
        },
        create: async (payload: any) => {
            return apiRequest<{ success: boolean; data: any; message: string }>('/discounts', {
                method: 'POST',
                body: JSON.stringify(payload),
            });
        },
        update: async (id: string, payload: any) => {
            return apiRequest<{ success: boolean; data: any; message: string }>(`/discounts/${id}`, {
                method: 'PATCH',
                body: JSON.stringify(payload),
            });
        },
        delete: async (id: string) => {
            return apiRequest<{ success: boolean; message: string }>(`/discounts/${id}`, {
                method: 'DELETE',
            });
        },
    },

    // ── Content ───────────────────────────────────────────────────────────────
    content: {
        get: async (): Promise<{ success: boolean; data: any }> => {
            return apiRequest<{ success: boolean; data: any }>('/site/content');
        },
        update: async (payload: any): Promise<{ success: boolean; message: string }> => {
            return apiRequest<{ success: boolean; message: string }>('/site/content', {
                method: 'PUT',
                body: JSON.stringify(payload),
            });
        },
    },

    // ── Affiliate ─────────────────────────────────────────────────────────────
    affiliate: {
        getStats: async () => {
            return apiRequest<{
                success: boolean;
                data: { stats?: any; salesHistory?: any[]; leaderboard?: any[]; isAffiliate?: boolean };
                error?: string;
                message?: string;
            }>('/affiliate');
        },
        activate: async () => {
            return apiRequest<{ success: boolean; error?: string; message?: string }>('/affiliate', {
                method: 'POST',
                body: JSON.stringify({}),
            });
        },
        trackClick: async (ref: string, url: string) => {
            return apiRequest<{ success: boolean }>('/ecosystem/affiliate/register-click', {
                method: 'POST',
                body: JSON.stringify({ ref, url }),
            });
        },
    },

    // ── Share (Ecosystem) ─────────────────────────────────────────────────────
    share: {
        create: async (productIds: string[]) => {
            return apiRequest<{ success: boolean; data: { token: string; share_token: string; share_url: string; url: string } }>('/ecosystem/share/track', {
                method: 'POST',
                body: JSON.stringify({ product_ids: productIds }),
            });
        },
        get: async (token: string) => {
            return apiRequest<{ success: boolean; data: any }>(`/share/${token}`);
        },
    },

    // ── Analytics ─────────────────────────────────────────────────────────────
    analytics: {
        trackSession: async (data: any) => {
            return apiRequest('/analytics/track', {
                method: 'POST',
                body: JSON.stringify({ action: 'session', ...data }),
            });
        },
        trackPageview: async (data: any) => {
            return apiRequest('/analytics/track', {
                method: 'POST',
                body: JSON.stringify({ action: 'pageview', ...data }),
            });
        },
        trackEvent: async (data: any) => {
            return apiRequest('/analytics/track', {
                method: 'POST',
                body: JSON.stringify({ action: 'event', ...data }),
            });
        },
        getStats: async (days = 30): Promise<{
            success: boolean;
            data: { sources: any[]; mediums: any[]; daily: any[]; top_pages: any[]; devices: any[] };
        }> => {
            return apiRequest(`/analytics/stats?days=${days}`);
        },
    },

    // ── Offers ────────────────────────────────────────────────────────────────
    offers: {
        getAll: async (all = false): Promise<{ success: boolean; data: any[] }> => {
            return apiRequest<{ success: boolean; data: any[] }>(`/offers?all=${all ? 1 : 0}`);
        },
        getById: async (id: string): Promise<{ success: boolean; data: any }> => {
            return apiRequest<{ success: boolean; data: any }>(`/offers/${id}`);
        },
        getActive: async (): Promise<OffersResponse> => {
            const res = await apiRequest<any>('/user/offers');
            if (res && res.data) {
                if (Array.isArray(res.data)) return res;
                // Unwrap nested promotions shape
                const products: any[] = [];
                if (Array.isArray(res.data.promotions)) {
                    res.data.promotions.forEach((promo: any) => {
                        if (Array.isArray(promo.items)) {
                            promo.items.forEach((item: any) => {
                                products.push({
                                    id: item.product_id,
                                    name: item.product_name,
                                    slug: item.product_slug,
                                    image_url: item.product_image,
                                    price_usd: item.discount_price_usd || item.original_price_usd,
                                    price_tzs: item.discount_price_tzs,
                                    original_price_usd: item.original_price_usd,
                                    offer_badge: promo.badge_label || 'OFFER',
                                    ends_at: promo.ends_at,
                                });
                            });
                        }
                    });
                }
                return { success: true, count: products.length, has_active_offers: products.length > 0, data: products } as any;
            }
            return res;
        },
        create: async (payload: any) => {
            return apiRequest<{ success: boolean; data: any; message: string }>('/offers', {
                method: 'POST',
                body: JSON.stringify(payload),
            });
        },
        update: async (id: string, payload: any) => {
            return apiRequest<{ success: boolean; data: any; message: string }>(`/offers/${id}`, {
                method: 'PATCH',
                body: JSON.stringify(payload),
            });
        },
        delete: async (id: string) => {
            return apiRequest<{ success: boolean; message: string }>(`/offers/${id}`, {
                method: 'DELETE',
            });
        },
    },

    // ── Reviews ───────────────────────────────────────────────────────────────
    reviews: {
        getAll: async (params?: {
            limit?: number;
            offset?: number;
            page?: number;
            per_page?: number;
            filter?: string;
            tag?: string;
            variation?: string;
            country?: string;
            rating?: number;
            search?: string;
            product_id?: string | number;
            sort?: string;
            status?: string;
        }): Promise<import('../types/review').ReviewsResponse> => {
            const q = new URLSearchParams();
            if (params?.limit)      q.append('limit',      String(params.limit));
            if (params?.offset)     q.append('offset',     String(params.offset));
            if (params?.page)       q.append('page',       String(params.page));
            if (params?.per_page)   q.append('per_page',   String(params.per_page));
            if (params?.filter)     q.append('filter',     params.filter);
            if (params?.tag)        q.append('tag',        params.tag);
            if (params?.variation)  q.append('variation',  params.variation);
            if (params?.country)    q.append('country',    params.country);
            if (params?.rating)     q.append('rating',     String(params.rating));
            if (params?.search)     q.append('search',     params.search);
            if (params?.product_id) q.append('product_id', String(params.product_id));
            if (params?.sort)       q.append('sort',       params.sort);
            if (params?.status)     q.append('status',     params.status);
            return apiRequest<import('../types/review').ReviewsResponse>(`/reviews?${q.toString()}`);
        },

        getApproved: async (params?: {
            limit?: number;
            offset?: number;
            page?: number;
            per_page?: number;
            filter?: string;
            tag?: string;
            variation?: string;
            country?: string;
            rating?: number;
            search?: string;
            product_id?: string | number;
            sort?: string;
        }): Promise<import('../types/review').ReviewsResponse> => {
            return api.reviews.getAll(params);
        },

        getById: async (id: number): Promise<{ success: boolean; data?: import('../types/review').ReviewItem; error?: string }> => {
            return apiRequest<{ success: boolean; data: import('../types/review').ReviewItem }>(`/reviews/${id}`);
        },

        getAttributes: async (productId?: string | number): Promise<{
            success: boolean;
            data: {
                total_reviews: number;
                average_rating: number;
                verified_purchases_count: number;
                with_media_count: number;
                rating_breakdown: Record<string, number>;
                popular_tags: Array<{ tag: string; count: number }>;
                countries: Array<{ code: string; name: string; flag: string; count: number }>;
                variations: Array<{ variation: string; count: number }>;
            };
        }> => {
            const q = productId ? `?product_id=${encodeURIComponent(String(productId))}` : '';
            return apiRequest(`/reviews/attributes${q}`);
        },

        submit: async (payload: FormData | Record<string, any>): Promise<{ success: boolean; message: string; review_id?: number; id?: number; data?: any; error?: string }> => {
            try {
                const token = typeof window !== 'undefined'
                    ? (localStorage.getItem('ak23_token') || localStorage.getItem('token'))
                    : null;
                const headers: Record<string, string> = {};
                if (token) headers['Authorization'] = `Bearer ${token}`;

                let body: any;
                if (typeof FormData !== 'undefined' && payload instanceof FormData) {
                    body = payload;
                } else {
                    headers['Content-Type'] = 'application/json';
                    body = JSON.stringify(payload);
                }

                const response = await fetch(`${getApiBaseUrl()}/reviews`, {
                    method: 'POST',
                    credentials: 'include',
                    headers,
                    body,
                });
                const json = await response.json().catch(() => ({ status: 'error', error: `Server error (${response.status})` }));
                const isOk = json.success === true || json.status === 'success';
                if (isOk) {
                    const reviewId = json.data?.id ?? json.data?.review_id ?? json.review_id;
                    return {
                        success: true,
                        message: json.metadata?.message || json.data?.message || 'Review submitted successfully.',
                        review_id: reviewId,
                        id: reviewId,
                        data: json.data,
                    };
                }
                return { success: false, message: json.message || json.error || json.data?.message || 'Failed to submit review.', error: json.error };
            } catch (err: any) {
                return { success: false, message: err.message || 'Network error. Please try again.', error: err.message };
            }
        },

        update: async (id: number, payload: any): Promise<{ success: boolean; message: string; data?: any }> => {
            return apiRequest(`/reviews/${id}`, { method: 'PATCH', body: JSON.stringify(payload) });
        },

        reply: async (id: number, reply: string): Promise<{ success: boolean; message: string }> => {
            return apiRequest(`/reviews/${id}/reply`, { method: 'POST', body: JSON.stringify({ supplier_reply: reply }) });
        },

        vote: async (review_id: number): Promise<{ success: boolean; voted: boolean; helpful_count: number }> => {
            return apiRequest<{ success: boolean; voted: boolean; helpful_count: number }>(`/reviews/${review_id}/vote`, {
                method: 'POST',
            });
        },

        delete: async (id: number): Promise<{ success: boolean; message: string }> => {
            return apiRequest(`/reviews/${id}`, { method: 'DELETE' });
        },

        admin: {
            getAll: async (status = 'all', search = '', limit = 50, offset = 0): Promise<{ success: boolean; data: any[]; total: number; counts: Record<string, number> }> => {
                const q = new URLSearchParams();
                if (status) q.append('status', status);
                if (search) q.append('search', search);
                if (limit)  q.append('limit', String(limit));
                if (offset) q.append('offset', String(offset));
                const res = await apiRequest<any>(`/reviews/admin?${q.toString()}`);
                const data = Array.isArray(res?.data) ? res.data : [];
                const total = Number(res?.total ?? res?.metadata?.total ?? data.length ?? 0);
                const counts = (res?.counts && typeof res.counts === 'object')
                    ? res.counts
                    : ((res?.metadata?.counts && typeof res.metadata.counts === 'object')
                        ? res.metadata.counts
                        : { all: total, pending: 0, approved: 0, hidden: 0, rejected: 0 });
                return {
                    ...res,
                    success: res?.success ?? (res?.status === 'success'),
                    data,
                    total,
                    counts,
                };
            },
            update: async (id: number, payload: any): Promise<{ success: boolean; message: string; data?: any }> => {
                return apiRequest(`/reviews/${id}`, { method: 'PATCH', body: JSON.stringify(payload) });
            },
            reply: async (id: number, reply: string): Promise<{ success: boolean; message: string }> => {
                return apiRequest(`/reviews/${id}/reply`, { method: 'POST', body: JSON.stringify({ supplier_reply: reply }) });
            },
            create: async (payload: any): Promise<{ success: boolean; message: string; id?: number }> => {
                return apiRequest('/reviews', { method: 'POST', body: JSON.stringify(payload) });
            },
            delete: async (id: number): Promise<{ success: boolean; message: string }> => {
                return apiRequest(`/reviews/${id}`, { method: 'DELETE' });
            },
            generateLink: async (label?: string): Promise<{ success: boolean; token: string; share_url: string; label: string }> => {
                return apiRequest('/ecosystem/share/track', {
                    method: 'POST',
                    body: JSON.stringify({ label: label || 'Customer Review Link' }),
                });
            },
        },
    },

    // ── Mic Test ──────────────────────────────────────────────────────────────
    micTest: {
        getAll: async (params?: {
            brand?: string; mic_type?: string; search?: string;
            min_price?: string; max_price?: string;
            page?: number; per_page?: number;
            sort_by?: string; sort_order?: string;
        }) => {
            const q = new URLSearchParams();
            if (params?.brand)       q.append('brand',       params.brand);
            if (params?.mic_type)    q.append('mic_type',    params.mic_type);
            if (params?.search)      q.append('search',      params.search);
            if (params?.min_price)   q.append('min_price',   params.min_price);
            if (params?.max_price)   q.append('max_price',   params.max_price);
            if (params?.page)        q.append('page',        String(params.page));
            if (params?.per_page)    q.append('per_page',    String(params.per_page));
            if (params?.sort_by)     q.append('sort_by',     params.sort_by);
            if (params?.sort_order)  q.append('sort_order',  params.sort_order);
            return apiRequest<{ success: boolean; data: any[]; pagination: any }>(`/mic-test/mics?${q.toString()}`);
        },
        getBySlug:    async (slug: string)   => apiRequest<{ success: boolean; data: any }>(`/mic-test/mics/${slug}`),
        getById:      async (id: number | string) => apiRequest<{ success: boolean; data: any }>(`/mic-test/mics/${id}`),
        compare:      async (ids: number[])  => apiRequest<{ success: boolean; data: any[] }>(`/mic-test/compare?ids=${ids.join(',')}`),
        getBrands:    async () => apiRequest<{ success: boolean; data: any[] }>('/mic-test/brands'),
        getTypes:     async () => apiRequest<{ success: boolean; data: any[] }>('/mic-test/types'),
        getStats:     async () => apiRequest<{ success: boolean; data: any[] }>('/mic-test/stats'),
        getTestTypes: async () => apiRequest<{ success: boolean; data: any[] }>('/mic-test/test-types'),
        createAudio:  async (payload: { mic_id: string; test_type: string; name: string; audio_file: string; duration?: number; waveform_data?: any }) => {
            return apiRequest<{ success: boolean; data: any; message: string }>('/mic-test/audio', {
                method: 'POST',
                body: JSON.stringify(payload),
            });
        },
        updateAudio:  async (id: number | string, payload: any) => {
            return apiRequest<{ success: boolean; data: any; message: string }>(`/mic-test/audio/${id}`, {
                method: 'PATCH',
                body: JSON.stringify(payload),
            });
        },
        deleteAudio:  async (id: number | string) => {
            return apiRequest<{ success: boolean; message: string }>(`/mic-test/audio/${id}`, {
                method: 'DELETE',
            });
        },
    },

    // ── Ads ───────────────────────────────────────────────────────────────────
    ads: {
        getAll: async (params?: { status?: string; limit?: number; offset?: number; featured?: boolean }) => {
            const q = new URLSearchParams();
            if (params?.status)              q.append('status',   params.status);
            if (params?.limit)               q.append('limit',    String(params.limit));
            if (params?.offset)              q.append('offset',   String(params.offset));
            if (params?.featured !== undefined) q.append('featured', String(params.featured));
            return apiRequest<{ success: boolean; data: any[]; total: number }>(`/ecosystem/ads/campaigns?${q.toString()}`);
        },
        getBySlug: async (slug: string) => apiRequest<{ success: boolean; data: any }>(`/ads/campaigns/${slug}`),
        getById:   async (id: string | number) => apiRequest<{ success: boolean; data: any }>(`/ads/campaigns/${id}`),
        track: async (id: number, action: 'view' | 'click' | 'whatsapp_click') => {
            return apiRequest<{ success: boolean }>('/ads/track', {
                method: 'POST',
                body: JSON.stringify({ id, action }),
            });
        },
        create: async (payload: any) => {
            return apiRequest<{ success: boolean; data: any; message: string }>('/ads/campaigns', {
                method: 'POST',
                body: JSON.stringify(payload),
            });
        },
        update: async (id: string | number, payload: any) => {
            return apiRequest<{ success: boolean; data: any; message: string }>(`/ads/campaigns/${id}`, {
                method: 'PUT',
                body: JSON.stringify(payload),
            });
        },
        delete: async (id: string | number) => {
            return apiRequest<{ success: boolean; message: string }>(`/ads/campaigns/${id}`, {
                method: 'DELETE',
            });
        },
    },
};

export default api;

