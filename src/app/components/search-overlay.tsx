import { useState, useEffect, useRef } from 'react';
import { motion, AnimatePresence } from 'motion/react';
import { Search, X, Music2, ShoppingBag } from 'lucide-react';
import { Link } from 'react-router';
import { useLanguage } from '../context/language-context';
import { useCurrency } from '../context/currency-context';
import api from '../services/api';

import { Product } from '../types/product';

interface SearchOverlayProps {
    isOpen: boolean;
    onClose: () => void;
}

export function SearchOverlay({ isOpen, onClose }: SearchOverlayProps) {
    const { t } = useLanguage();
    const { formatPrice } = useCurrency();
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<Product[]>([]);
    const [isSearching, setIsSearching] = useState(false);
    const inputRef = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (isOpen && inputRef.current) {
            inputRef.current.focus();
        }
        if (!isOpen) {
            setQuery('');
            setResults([]);
        }
    }, [isOpen]);

    useEffect(() => {
        const delayDebounceFn = setTimeout(() => {
            if (query.length >= 2) {
                performSearch();
            } else {
                setResults([]);
            }
        }, 300);

        return () => clearTimeout(delayDebounceFn);
    }, [query]);

    const performSearch = async () => {
        setIsSearching(true);
        try {
            const data = await api.products.search(query);
            if (data.success && Array.isArray(data.data)) {
                setResults(data.data as any);
            } else {
                setResults([]);
            }
        } catch (error) {
            console.error('Search failed:', error);
            setResults([]);
        } finally {
            setIsSearching(false);
        }
    };

    return (
        <AnimatePresence>
            {isOpen && (
                <motion.div
                    initial={{ opacity: 0 }}
                    animate={{ opacity: 1 }}
                    exit={{ opacity: 0 }}
                    className="fixed inset-0 z-[100] bg-background/95 backdrop-blur-3xl flex flex-col"
                >
                    {/* Header */}
                    <div className="container mx-auto px-4 py-8">
                        <div className="flex items-center justify-between gap-4">
                            <div className="relative flex-1 max-w-2xl mx-auto">
                                <Search className="absolute left-4 top-1/2 -translate-y-1/2 w-6 h-6 text-[#FBB034]" />
                                <input
                                    ref={inputRef}
                                    type="text"
                                    value={query}
                                    onChange={(e) => setQuery(e.target.value)}
                                    placeholder={t('common.search')}
                                    className="w-full bg-card border border-border rounded-2xl py-4 pl-14 pr-6 text-xl text-foreground outline-none focus:ring-4 focus:ring-[#FBB034]/20 focus:border-[#FBB034] transition-all placeholder:text-muted-foreground shadow-sm"
                                />
                                <AnimatePresence>
                                    {isSearching && (
                                        <motion.div
                                            initial={{ opacity: 0 }}
                                            animate={{ opacity: 1 }}
                                            exit={{ opacity: 0 }}
                                            className="absolute right-4 top-1/2 -translate-y-1/2"
                                        >
                                            <div className="w-5 h-5 border-2 border-[#FBB034] border-t-transparent rounded-full animate-spin" />
                                        </motion.div>
                                    )}
                                </AnimatePresence>
                            </div>
                            <button
                                onClick={onClose}
                                className="p-3 rounded-full bg-secondary text-foreground hover:bg-[#FBB034] hover:text-black transition-colors"
                                title="Close search"
                            >
                                <X className="w-6 h-6" />
                            </button>
                        </div>
                    </div>

                    {/* Results Area */}
                    <div className="flex-1 overflow-y-auto">
                        <div className="container mx-auto px-4 py-8 max-w-4xl">
                            {query.length < 2 ? (
                                <div className="text-center py-20">
                                    <Music2 className="w-20 h-20 text-[#FBB034]/20 mx-auto mb-6" />
                                    <p className="text-muted-foreground text-lg">Type at least 2 characters to search...</p>
                                </div>
                            ) : results.length > 0 ? (
                                <div className="grid grid-cols-1 gap-4">
                                    <p className="text-sm font-bold uppercase tracking-widest text-[#FBB034] mb-4">
                                        {results.length} Results Found
                                    </p>
                                    {results.map((product) => (
                                        <Link
                                            key={product.id}
                                            to={`/products/${product.id}`}
                                            onClick={onClose}
                                            className="group flex items-center gap-4 p-4 bg-card border border-border rounded-2xl hover:border-[#FBB034]/40 hover:bg-secondary/40 transition-all shadow-xs"
                                        >
                                            <div className="w-20 h-20 rounded-xl bg-secondary flex-shrink-0 overflow-hidden flex items-center justify-center p-1">
                                                <img
                                                    src={product.image_url || '/placeholder-product.png'}
                                                    alt={product.name}
                                                    className="w-full h-full object-contain group-hover:scale-110 transition-transform"
                                                />
                                            </div>
                                            <div className="flex-1 min-w-0">
                                                <h4 className="text-foreground font-bold truncate group-hover:text-[#FBB034] transition-colors">
                                                    {product.name}
                                                </h4>
                                                <p className="text-muted-foreground text-sm truncate uppercase tracking-tighter">
                                                    {product.category_name}
                                                </p>
                                            </div>
                                            <div className="text-right">
                                                <p className="text-[#FBB034] font-bold text-lg">
                                                    {formatPrice(product.price_usd || product.price, product.price_tzs)}
                                                </p>
                                                <div className="flex items-center gap-1 text-[10px] text-muted-foreground font-bold uppercase">
                                                    <ShoppingBag className="w-3 h-3" />
                                                    View Item
                                                </div>
                                            </div>
                                        </Link>
                                    ))}
                                </div>
                            ) : !isSearching && query.length >= 2 ? (
                                <div className="text-center py-20">
                                    <div className="text-4xl mb-4">😕</div>
                                    <h3 className="text-xl font-bold text-foreground mb-2">No products found</h3>
                                    <p className="text-muted-foreground">Try searching for something else like "Microphone" or "Speaker"</p>
                                </div>
                            ) : null}
                        </div>
                    </div>
                </motion.div>
            )}
        </AnimatePresence>
    );
}
