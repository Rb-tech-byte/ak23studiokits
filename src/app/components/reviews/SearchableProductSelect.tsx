import React, { useState, useEffect, useRef, useCallback, useMemo } from 'react';
import { Search, X, Check, Package, Loader2, Edit2 } from 'lucide-react';
import api from '../../services/api';
import { getAbsoluteUrl } from '../../utils/url';
import { useCurrency } from '../../context/currency-context';
import { useLanguage } from '../../context/language-context';

export interface ProductItem {
    id: string | number;
    name: string;
    image_url?: string | null;
    price_usd?: number;
    price_tzs?: number;
    price?: number;
    category_name?: string | null;
}

interface SearchableProductSelectProps {
    selectedProductId: string | number | undefined;
    onSelectProduct: (product: ProductItem | null) => void;
}

export function SearchableProductSelect({
    selectedProductId,
    onSelectProduct,
}: SearchableProductSelectProps) {
    const { t } = useLanguage();
    const { formatPrice } = useCurrency();

    // Whether the search input & dropdown list are active
    const [isSearching, setIsSearching] = useState(false);
    const [searchQuery, setSearchQuery] = useState('');
    const [productsList, setProductsList] = useState<ProductItem[]>([]);
    const [loading, setLoading] = useState(false);
    const [selectedProduct, setSelectedProduct] = useState<ProductItem | null>(null);

    const containerRef = useRef<HTMLDivElement | null>(null);
    const inputRef = useRef<HTMLInputElement | null>(null);

    // Instant real-time in-memory filtering responding to every single keystroke (0ms latency)
    const displayedProducts = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        if (!q) return productsList;
        const tokens = q.split(/\s+/).filter(Boolean);
        return productsList.filter((p) => {
            const name = (p.name || '').toLowerCase();
            const cat = (p.category_name || '').toLowerCase();
            return tokens.every((token) => name.includes(token) || cat.includes(token));
        });
    }, [searchQuery, productsList]);

    // Backend fetch: syncs or searches products from the server
    const fetchProducts = useCallback(async (q: string) => {
        setLoading(true);
        try {
            const res = await api.products.search(q.trim(), q.trim() ? 50 : 100);
            if (res.success && Array.isArray(res.data)) {
                if (!q.trim()) {
                    setProductsList(res.data);
                } else {
                    // Merge new search results with existing products list
                    setProductsList((prev) => {
                        const map = new Map<string, ProductItem>();
                        res.data.forEach((item) => map.set(String(item.id), item));
                        prev.forEach((item) => {
                            if (!map.has(String(item.id))) {
                                map.set(String(item.id), item);
                            }
                        });
                        return Array.from(map.values());
                    });
                }
            }
        } catch {
            // Keep current productsList on error
        } finally {
            setLoading(false);
        }
    }, []);

    // Debounced server search when typing
    useEffect(() => {
        if (!isSearching || !searchQuery.trim()) return;
        const delay = 150;
        const timer = setTimeout(() => fetchProducts(searchQuery), delay);
        return () => clearTimeout(timer);
    }, [searchQuery, isSearching, fetchProducts]);

    // Initial mount: load full catalog of products
    useEffect(() => {
        let active = true;
        api.products.search('', 100).then((res) => {
            if (active && res.success && Array.isArray(res.data)) {
                setProductsList(res.data);
                if (selectedProductId) {
                    const match = res.data.find((p) => String(p.id) === String(selectedProductId));
                    if (match) {
                        setSelectedProduct(match);
                        onSelectProduct(match);
                    }
                } else if (!selectedProduct && res.data.length > 0) {
                    setSelectedProduct(res.data[0]);
                    onSelectProduct(res.data[0]);
                }
            }
        }).catch(() => {});
        return () => { active = false; };
    }, [selectedProductId, selectedProduct, onSelectProduct]);

    // Close search dropdown on click outside
    useEffect(() => {
        const handleClickOutside = (e: MouseEvent) => {
            if (containerRef.current && !containerRef.current.contains(e.target as Node)) {
                if (selectedProduct) {
                    setIsSearching(false);
                }
            }
        };
        if (isSearching) {
            document.addEventListener('mousedown', handleClickOutside);
        }
        return () => document.removeEventListener('mousedown', handleClickOutside);
    }, [isSearching, selectedProduct]);

    const handleOpenSearch = () => {
        setIsSearching(true);
        setSearchQuery('');
        setTimeout(() => inputRef.current?.focus(), 50);
    };

    const handleSelect = (product: ProductItem) => {
        setSelectedProduct(product);
        onSelectProduct(product);
        setIsSearching(false);
        setSearchQuery('');
    };

    const handleClearSelected = (e: React.MouseEvent) => {
        e.stopPropagation();
        setSelectedProduct(null);
        onSelectProduct(null);
        setIsSearching(true);
        setSearchQuery('');
        setTimeout(() => inputRef.current?.focus(), 50);
    };

    return (
        <div className="relative" ref={containerRef}>
            <label className="text-xs font-bold text-muted-foreground uppercase tracking-wider block mb-2 flex items-center justify-between">
                <span>{t('reviews.selectProduct')}</span>
                {selectedProduct && !isSearching && (
                    <button
                        type="button"
                        onClick={handleOpenSearch}
                        className="text-[11px] text-[#FBB034] hover:underline font-bold flex items-center gap-1"
                    >
                        <Edit2 className="w-3 h-3" /> {t('reviews.changeItem')}
                    </button>
                )}
            </label>

            {/* ── CASE 1: Selected Product Card (When not searching) ── */}
            {selectedProduct && !isSearching ? (
                <div
                    onClick={handleOpenSearch}
                    className="flex items-center justify-between p-3.5 rounded-2xl bg-secondary/40 border border-border hover:border-[#FBB034]/50 hover:bg-secondary/70 transition-all cursor-pointer group"
                >
                    <div className="flex items-center gap-3 min-w-0">
                        <div className="w-12 h-12 rounded-xl bg-secondary overflow-hidden flex-shrink-0 border border-border flex items-center justify-center p-1">
                            {selectedProduct.image_url ? (
                                <img
                                    src={getAbsoluteUrl(selectedProduct.image_url)}
                                    alt={selectedProduct.name}
                                    className="w-full h-full object-contain group-hover:scale-105 transition-transform"
                                />
                            ) : (
                                <Package className="w-6 h-6 text-muted-foreground" />
                            )}
                        </div>
                        <div className="min-w-0">
                            <p className="text-xs sm:text-sm font-bold text-foreground truncate group-hover:text-[#FBB034] transition-colors">
                                {selectedProduct.name}
                            </p>
                            <p className="text-xs font-black text-[#FBB034]">
                                {formatPrice(selectedProduct.price_usd, selectedProduct.price_tzs)}
                            </p>
                        </div>
                    </div>

                    <div className="flex items-center gap-2 flex-shrink-0 pl-2">
                        <span className="text-xs px-3 py-1.5 rounded-xl bg-secondary border border-border text-muted-foreground font-semibold group-hover:border-[#FBB034]/40 group-hover:text-foreground transition-all">
                            {t('reviews.change')}
                        </span>
                        <button
                            type="button"
                            onClick={handleClearSelected}
                            title="Clear selection"
                            className="p-1.5 rounded-lg text-muted-foreground hover:text-red-500 hover:bg-secondary transition-all"
                        >
                            <X className="w-4 h-4" />
                        </button>
                    </div>
                </div>
            ) : (
                /* ── CASE 2: Single Search Input & Live Results Dropdown ── */
                <div className="space-y-2">
                    {/* Single Search Input Bar */}
                    <div className="relative">
                        <Search className="w-4 h-4 text-[#FBB034] absolute left-3.5 top-1/2 -translate-y-1/2" />
                        <input
                            ref={inputRef}
                            type="text"
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            placeholder={t('reviews.searchProductPlaceholder')}
                            className="w-full pl-10 pr-20 py-3 rounded-2xl bg-secondary/40 border border-[#FBB034]/60 text-foreground placeholder:text-muted-foreground text-xs sm:text-sm focus:outline-none focus:border-[#FBB034] focus:ring-1 focus:ring-[#FBB034] transition-all shadow-[0_0_15px_rgba(251,176,52,0.15)]"
                        />
                        <div className="absolute right-2.5 top-1/2 -translate-y-1/2 flex items-center gap-1.5">
                            {searchQuery && (
                                <button
                                    type="button"
                                    onClick={() => setSearchQuery('')}
                                    className="p-1 rounded-md text-muted-foreground hover:text-foreground"
                                >
                                    <X className="w-3.5 h-3.5" />
                                </button>
                            )}
                            {selectedProduct && (
                                <button
                                    type="button"
                                    onClick={() => setIsSearching(false)}
                                    className="text-[11px] px-2 py-1 rounded-lg bg-secondary border border-border text-foreground hover:border-[#FBB034]/40 font-bold"
                                >
                                    {t('reviews.cancel')}
                                </button>
                            )}
                        </div>
                    </div>

                    {/* Results Dropdown */}
                    <div className="bg-card border border-border rounded-2xl shadow-2xl overflow-hidden divide-y divide-border animate-in fade-in zoom-in-95 duration-150">
                        <div className="px-3.5 py-2 flex items-center justify-between text-[11px] font-bold text-muted-foreground uppercase tracking-wider bg-secondary/30">
                            <span>
                                {searchQuery.trim()
                                    ? `${t('reviews.searchResults')} (${displayedProducts.length})`
                                    : t('reviews.topProducts')}
                            </span>
                            {loading && (
                                <span className="flex items-center gap-1 text-[#FBB034] lowercase font-normal">
                                    <Loader2 className="w-3 h-3 animate-spin" /> searching...
                                </span>
                            )}
                        </div>

                        <div className="max-h-80 overflow-y-auto p-1.5 space-y-1 scrollbar-thin">
                            {displayedProducts.length === 0 ? (
                                <div className="py-6 text-center text-xs text-muted-foreground flex flex-col items-center justify-center gap-2">
                                    {loading ? (
                                        <>
                                            <Loader2 className="w-5 h-5 text-[#FBB034] animate-spin" />
                                            <span>Searching real-time products...</span>
                                        </>
                                    ) : (
                                        <span>
                                            {t('reviews.noReviews')} "{searchQuery}"
                                        </span>
                                    )}
                                </div>
                            ) : (
                                displayedProducts.map((p) => {
                                    const isSelected = String(selectedProduct?.id) === String(p.id);
                                    return (
                                        <div
                                            key={p.id}
                                            onClick={() => handleSelect(p)}
                                            className={`flex items-center justify-between p-2.5 rounded-xl transition-all cursor-pointer group ${
                                                isSelected
                                                    ? 'bg-[#FBB034]/15 border border-[#FBB034]/40 text-foreground'
                                                    : 'hover:bg-secondary/60 text-foreground/80 hover:text-foreground'
                                            }`}
                                        >
                                            <div className="flex items-center gap-3 min-w-0">
                                                <div className="w-10 h-10 rounded-lg bg-secondary overflow-hidden flex-shrink-0 border border-border flex items-center justify-center p-1">
                                                    {p.image_url ? (
                                                        <img
                                                            src={getAbsoluteUrl(p.image_url)}
                                                            alt={p.name}
                                                            className="w-full h-full object-contain"
                                                        />
                                                    ) : (
                                                        <Package className="w-4 h-4 text-muted-foreground" />
                                                    )}
                                                </div>
                                                <div className="min-w-0">
                                                    <p className="text-xs font-bold truncate group-hover:text-[#FBB034] transition-colors">
                                                        {p.name}
                                                    </p>
                                                    <p className="text-[11px] font-bold text-[#FBB034]">
                                                        {formatPrice(p.price_usd, p.price_tzs)}
                                                    </p>
                                                </div>
                                            </div>

                                            {isSelected && (
                                                <span className="w-5 h-5 rounded-full bg-[#FBB034] text-black flex items-center justify-center flex-shrink-0 ml-2">
                                                    <Check className="w-3 h-3 stroke-[3]" />
                                                </span>
                                            )}
                                        </div>
                                    );
                                })
                            )}
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
