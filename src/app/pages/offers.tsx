import { useEffect } from 'react';
import { Link } from 'react-router';
import { Clock, Tag, Sparkles } from 'lucide-react';
import { useApi } from '../hooks/useApi';
import api, { Product } from '../services/api';
import { useCurrency } from '../context/currency-context';
import { ProductCard } from '../components/product-card';

function formatRemainingTime(endAt?: string) {
  if (!endAt) return 'Ending soon';
  const diff = new Date(endAt).getTime() - Date.now();
  if (diff <= 0) return 'Offer ended';
  const hours = Math.floor(diff / (1000 * 60 * 60));
  const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
  if (hours >= 24) {
    const days = Math.floor(hours / 24);
    return `${days}d ${hours % 24}h left`;
  }
  return `${hours}h ${minutes}m left`;
}

export function Offers() {
  const { formatPrice } = useCurrency();
  const { data, loading, error, refetch } = useApi(() => api.offers.getActive(), []);
  const { data: trendingData, loading: trendingLoading } = useApi(
    () => api.products.getAll({ sort: 'popular', limit: 6 }),
    []
  );

  // Poll for real-time stock updates every 30 seconds
  useEffect(() => {
    const interval = setInterval(() => {
      refetch();
    }, 30000);
    return () => clearInterval(interval);
  }, [refetch]);

  const offers = data?.data || [];
  const trendingProducts = trendingData?.data || [];

  const showEmptyState = !loading && offers.length === 0;

  return (
    <div className="min-h-screen bg-gradient-to-b from-background to-background/50">
      <div className="container mx-auto px-4 py-12 md:py-16">
        <div className="mb-12 flex flex-col md:flex-row md:items-end justify-between gap-6">
          <div className="max-w-2xl">
            <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-[#FBB034]/10 text-[#FBB034] text-xs font-bold uppercase tracking-wider mb-4 border border-[#FBB034]/20">
              <Sparkles className="h-3.5 w-3.5" />
              Limited Time Deals
            </div>
            <h1 className="text-4xl md:text-5xl lg:text-6xl font-black text-foreground tracking-tight">
              Exclusive <span className="text-[#FBB034]">Offers</span>
            </h1>
            <p className="text-muted-foreground mt-4 text-lg md:text-xl leading-relaxed">
              Premium studio gear and digital assets at unbeatable prices. Hand-picked for professional creators.
            </p>
          </div>
          <Link to="/products" className="group inline-flex items-center gap-2 text-sm font-semibold text-[#FBB034] hover:opacity-80 transition-all">
            Browse all products
            <span className="w-8 h-[2px] bg-[#FBB034] transition-all group-hover:w-12"></span>
          </Link>
        </div>

        {loading ? (
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
            {[...Array(6)].map((_, i) => (
              <div key={i} className="rounded-3xl border border-border bg-card/50 h-[450px] animate-pulse" />
            ))}
          </div>
        ) : error ? (
          <div className="relative overflow-hidden rounded-3xl border border-red-500/30 bg-red-500/10 p-8 md:p-12 text-center">
            <h2 className="text-2xl md:text-3xl font-bold text-red-300 mb-3">Unable to load offers right now.</h2>
            <p className="text-red-100/90 mb-8">Please refresh this page. If the issue continues, check API connectivity.</p>
            <Link to="/products" className="px-6 py-3 rounded-xl bg-[#FBB034] text-black font-bold hover:opacity-90 transition">
              Browse All Products
            </Link>
          </div>
        ) : showEmptyState ? (
          <div className="space-y-16">
            <div className="relative overflow-hidden rounded-3xl border border-[#FBB034]/20 bg-card p-8 md:p-20 text-center shadow-2xl">
              <div className="absolute top-0 left-0 w-full h-1 bg-gradient-to-r from-transparent via-[#FBB034] to-transparent opacity-50"></div>
              <div className="relative z-10">
                <Tag className="h-16 w-16 text-[#FBB034]/20 mx-auto mb-6" />
                <h2 className="text-3xl md:text-4xl font-bold text-foreground mb-4">No Active Offers</h2>
                <p className="text-muted-foreground max-w-md mx-auto mb-10 text-lg">
                  We're currently preparing our next batch of exclusive deals. Check back soon or browse our full catalog.
                </p>
                <div className="flex flex-wrap items-center justify-center gap-4">
                  <Link to="/products" className="px-8 py-4 rounded-2xl bg-[#FBB034] text-black font-bold hover:scale-105 active:scale-95 transition-all shadow-lg shadow-[#FBB034]/20">
                    Explore Catalog
                  </Link>
                  <Link to="/products" className="px-8 py-4 rounded-2xl border border-border bg-background/50 font-bold hover:bg-card transition-all">
                    Latest Arrivals
                  </Link>
                </div>
              </div>
            </div>

            <div>
              <div className="mb-8 flex items-center justify-between">
                <div>
                  <h3 className="text-2xl font-bold text-foreground">Trending Now</h3>
                  <p className="text-muted-foreground mt-1">Most popular items among our community.</p>
                </div>
              </div>
              {trendingLoading ? (
                <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                  {[...Array(3)].map((_, i) => (
                    <div key={i} className="rounded-3xl border border-border bg-card/50 h-[400px] animate-pulse" />
                  ))}
                </div>
              ) : (
                <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                  {trendingProducts.slice(0, 6).map((product: Product, index: number) => (
                    <ProductCard key={product.id} product={product} index={index} />
                  ))}
                </div>
              )}
            </div>
          </div>
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8 md:gap-10">
            {offers.map((product: Product, index: number) => (
              <div key={product.id} className="group relative flex flex-col">
                <div className="absolute z-20 top-4 left-4 inline-flex items-center gap-1.5 rounded-full bg-[#FBB034] px-4 py-1.5 text-xs font-black text-black shadow-lg">
                  <Tag className="h-3.5 w-3.5" />
                  {product.offer_badge || 'OFFER'}
                </div>
                <div className="absolute z-20 top-4 right-4 flex flex-col items-end gap-2">
                  <div className="inline-flex items-center gap-1.5 rounded-full bg-black/80 backdrop-blur-md px-4 py-1.5 text-xs font-bold text-white border border-white/10">
                    <Clock className="h-3.5 w-3.5 text-[#FBB034]" />
                    {formatRemainingTime(product.offer_ends_at)}
                  </div>
                  {(product.offer_stock || 0) > 0 && (
                    <div className="inline-flex items-center gap-1.5 rounded-full bg-[#FBB034] px-4 py-1.5 text-xs font-black text-black shadow-lg">
                      <Sparkles className="h-3.5 w-3.5" />
                      {Math.max(0, (product.offer_stock || 0) - (product.sold_count || 0))} REMAINING
                    </div>
                  )}
                </div>
                
                <div className="relative transform transition-all duration-500 group-hover:-translate-y-2">
                  <ProductCard product={product} index={index} />
                </div>
                
                <div className="mt-4 px-2">
                  <div className="flex items-baseline gap-3">
                    <span className="text-xl md:text-2xl font-black text-[#FBB034]">
                      {formatPrice(product.discount_price_usd || product.price_usd || 0, product.discount_price_tzs || product.price_tzs)}
                    </span>
                    <span className="text-sm md:text-base text-muted-foreground line-through opacity-60">
                      {formatPrice(product.original_price_usd || 0, product.original_price_tzs)}
                    </span>
                  </div>
                  {product.banner_text && (
                    <p className="mt-2 text-xs font-medium text-muted-foreground uppercase tracking-widest bg-card inline-block px-2 py-0.5 rounded border border-border/50">
                      {product.banner_text}
                    </p>
                  )}
                </div>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}
