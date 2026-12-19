import { useState, useEffect } from 'react';
import { useSearchParams } from 'react-router';
import { Filter, Search, Loader2, Share2, CheckCircle2, Copy, Package, ExternalLink, ArrowLeft } from 'lucide-react';
import { motion, AnimatePresence } from 'motion/react';
import api, { Product, Category } from '../services/api';
import { getAbsoluteUrl } from '../utils/url';
import { useCurrency } from '../context/currency-context';
import { useLanguage } from '../context/language-context';
import {
  Sheet,
  SheetContent,
  SheetTrigger,
} from '../components/ui/sheet';

// ─── VIEW MODE ───────────────────────────────────────────────────────────────
function SharedProductsView({ token }: { token: string }) {
  const { formatPrice } = useCurrency();
  const { t } = useLanguage();
  const [products, setProducts] = useState<Product[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const fetchShared = async () => {
      setLoading(true);
      try {
        const res = await api.share.get(token);
        if (res.success && res.data) {
          const prods = Array.isArray(res.data.products)
            ? res.data.products
            : Array.isArray(res.data)
            ? res.data
            : [];
          setProducts(prods);
        } else {
          setError(t('sharedLanding.notFoundDesc'));
        }
      } catch {
        setError(t('sharedLanding.notFoundDesc'));
      } finally {
        setLoading(false);
      }
    };
    fetchShared();
  }, [token]);

  if (loading) {
    return (
      <div className="min-h-screen flex flex-col items-center justify-center gap-4">
        <Loader2 className="h-12 w-12 animate-spin text-[#a855f7]" />
        <p className="text-muted-foreground animate-pulse">{t('sharedLanding.loading')}</p>
      </div>
    );
  }

  if (error) {
    return (
      <div className="min-h-screen flex flex-col items-center justify-center gap-6 px-4">
        <div className="w-20 h-20 rounded-full bg-red-500/10 flex items-center justify-center">
          <Package className="h-10 w-10 text-red-400" />
        </div>
        <div className="text-center">
          <h2 className="text-2xl font-bold mb-2">{t('sharedLanding.notFoundTitle')}</h2>
          <p className="text-muted-foreground max-w-sm">{t('sharedLanding.notFoundDesc')}</p>
        </div>
        <a
          href="/"
          className="flex items-center gap-2 px-6 py-3 bg-gradient-to-r from-[#00d9ff] to-[#a855f7] text-white rounded-xl font-bold hover:shadow-[0_0_20px_rgba(0,217,255,0.3)] transition-all"
        >
          <ArrowLeft className="h-5 w-5" />
          {t('sharedLanding.browseAll')}
        </a>
      </div>
    );
  }

  return (
    <div className="min-h-screen">
      <div className="container mx-auto px-4 py-10">
        {/* Header */}
        <div className="mb-10 text-center">
          {/* Pill badge */}
          <div className="inline-flex items-center gap-2 px-4 py-1.5 rounded-full bg-gradient-to-r from-[#00d9ff]/10 to-[#a855f7]/10 border border-[#00d9ff]/30 text-[#00d9ff] text-xs font-semibold tracking-widest uppercase mb-5">
            <span className="text-[#f59e0b]">✦</span>
            {t('sharedLanding.badge')}
            <span className="mx-1 text-white/20">•</span>
            <span className="text-[#a855f7]">{products.length} {t('sharedLanding.itemsCount')}</span>
          </div>

          {/* Main heading */}
          <h1 className="text-4xl md:text-5xl font-bold text-white mb-4 tracking-tight">
            {t('sharedLanding.title')}
          </h1>

          {/* Subtitle */}
          <p className="text-muted-foreground max-w-md mx-auto text-sm leading-relaxed">
            {t('sharedLanding.subtitle')}
          </p>
        </div>

        {/* Products Grid */}
        {products.length === 0 ? (
          <div className="text-center py-20 text-muted-foreground">
            <Package className="h-16 w-16 mx-auto mb-4 opacity-30" />
            <p>{t('sharedLanding.notFoundDesc')}</p>
          </div>
        ) : (
          <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-6">
            {products.map((product, idx) => (
              <motion.div
                key={product.id}
                initial={{ opacity: 0, y: 20 }}
                animate={{ opacity: 1, y: 0 }}
                transition={{ delay: idx * 0.06 }}
                className="group rounded-2xl border border-[#a855f7]/20 bg-card overflow-hidden hover:border-[#a855f7]/50 hover:shadow-[0_0_20px_rgba(168,85,247,0.1)] transition-all"
              >
                <div className="aspect-[4/3] bg-secondary overflow-hidden">
                  <img
                    src={getAbsoluteUrl(product.image_url)}
                    alt={product.name}
                    className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                    onError={(e) => {
                      (e.target as HTMLImageElement).src = '/placeholder-product.jpg';
                    }}
                  />
                </div>
                <div className="p-4">
                  <h3 className="font-bold line-clamp-2 mb-1 text-sm leading-snug">{product.name}</h3>
                  {product.brand && (
                    <p className="text-xs text-muted-foreground mb-2">{product.brand}</p>
                  )}
                  <div className="flex items-center justify-between mt-3">
                    <span className="text-lg font-bold text-[#f59e0b]">
                      {formatPrice(product.price_usd, product.price_tzs)}
                    </span>
                    <a
                      href={`/products/${product.slug || product.id}`}
                      className="flex items-center gap-1 text-xs text-[#00d9ff] hover:text-[#a855f7] transition-colors font-medium"
                      onClick={(e) => e.stopPropagation()}
                    >
                      View <ExternalLink className="h-3 w-3" />
                    </a>
                  </div>
                </div>
              </motion.div>
            ))}
          </div>
        )}

        {/* Footer CTA */}
        <div className="mt-16 text-center">
          <div className="inline-block p-px rounded-2xl bg-gradient-to-r from-[#00d9ff] to-[#a855f7]">
            <div className="bg-card rounded-2xl px-8 py-6">
              <p className="text-muted-foreground mb-2 font-bold">{t('sharedLanding.didntFindTitle')}</p>
              <p className="text-muted-foreground text-sm mb-4">{t('sharedLanding.didntFindDesc')}</p>
              <a
                href="/"
                className="inline-flex items-center gap-2 px-6 py-3 bg-gradient-to-r from-[#00d9ff] to-[#a855f7] text-white rounded-xl font-bold hover:shadow-[0_0_20px_rgba(0,217,255,0.3)] transition-all"
              >
                {t('sharedLanding.browseAll')}
              </a>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}

// ─── GENERATE MODE ────────────────────────────────────────────────────────────
function GenerateShareLink() {
  const { t, language } = useLanguage();
  const { formatPrice } = useCurrency();
  const [isFilterOpen, setIsFilterOpen] = useState(false);

  // Data State
  const [products, setProducts] = useState<Product[]>([]);
  const [categories, setCategories] = useState<Category[]>([]);
  const [loading, setLoading] = useState(true);
  const [totalItems, setTotalItems] = useState(0);

  // Filter State
  const [searchQuery, setSearchQuery] = useState('');
  const [selectedCategory, setSelectedCategory] = useState<string>('all');
  const [currentPage, setCurrentPage] = useState(1);
  const [priceRange, setPriceRange] = useState<string>('all');
  const [sortBy, setSortBy] = useState<string>('popular');
  const productsPerPage = 6;
  const totalPages = Math.ceil(totalItems / productsPerPage);

  // Selection & Link State
  const [selectedProductIds, setSelectedProductIds] = useState<string[]>([]);
  const [generatingLink, setGeneratingLink] = useState(false);
  const [generatedLink, setGeneratedLink] = useState<{ 
    token: string; 
    url: string; 
    selectedItems: Product[];
  } | null>(null);
  const [shareLang, setShareLang] = useState<'sw' | 'en'>(language === 'en' ? 'en' : 'sw');
  const [copiedLink, setCopiedLink] = useState(false);
  const [copiedMessage, setCopiedMessage] = useState(false);

  // Fetch Categories
  useEffect(() => {
    api.categories.getAll().then((res) => {
      if (res.success) setCategories(res.data);
    }).catch(console.error);
  }, []);

  // Fetch Products
  useEffect(() => {
    const controller = new AbortController();
    const fetchProducts = async () => {
      setLoading(true);
      try {
        let apiSort: 'popular' | 'price_low' | 'price_high' | 'rating' | 'newest' = 'popular';
        if (sortBy === 'price-low') apiSort = 'price_low';
        else if (sortBy === 'price-high') apiSort = 'price_high';
        else if (sortBy === 'rating') apiSort = 'rating';

        let minPrice: number | undefined, maxPrice: number | undefined;
        if (priceRange === 'under50') maxPrice = 50;
        else if (priceRange === '50to100') { minPrice = 50; maxPrice = 100; }
        else if (priceRange === 'over100') minPrice = 100;

        const response = await api.products.getAll({
          category: selectedCategory !== 'all' ? selectedCategory : undefined,
          search: searchQuery || undefined,
          min_price: minPrice,
          max_price: maxPrice,
          sort: apiSort,
          limit: productsPerPage,
          offset: (currentPage - 1) * productsPerPage,
        });

        if (response.success) {
          setProducts(response.data);
          setTotalItems(response.total ?? 0);
        }
      } catch (error: any) {
        if (error?.name !== 'AbortError') console.error('Failed to fetch products:', error);
      } finally {
        setLoading(false);
      }
    };

    const timer = setTimeout(fetchProducts, 300);
    return () => { clearTimeout(timer); controller.abort(); };
  }, [selectedCategory, searchQuery, priceRange, sortBy, currentPage]);

  const toggleProduct = (id: string) => {
    setSelectedProductIds((prev) =>
      prev.includes(id) ? prev.filter((p) => p !== id) : [...prev, id]
    );
  };

  const handleGenerateLink = async () => {
    if (selectedProductIds.length === 0) return;
    setGeneratingLink(true);
    try {
      const response = await api.share.create(selectedProductIds);
      if (response?.success && response.data) {
        const token = response.data.token || (response.data as any).share_token;
        const origin = window.location.origin;
        const shareUrl = `${origin}/shared/${token}`;
        
        // Find selected products
        const chosen = products.filter(p => selectedProductIds.includes(p.id));
        setGeneratedLink({ 
          token, 
          url: shareUrl,
          selectedItems: chosen.length > 0 ? chosen : products.slice(0, 1)
        });
      }
    } catch (error) {
      console.error('Failed to generate sharing link:', error);
    } finally {
      setGeneratingLink(false);
    }
  };

  // Preview computations
  const primaryItem = generatedLink?.selectedItems?.[0];
  const itemCount = generatedLink?.selectedItems?.length || 0;
  const hasMore = itemCount > 1;

  const previewTitle = shareLang === 'sw'
    ? `Boss, tafadhali bonyeza link hii: ${primaryItem?.name || 'Vifaa vya Studio'}${hasMore ? ' & more' : ''} | AK23 Studio Kits`
    : `Boss click here: ${primaryItem?.name || 'Studio Gear'}${hasMore ? ' & more' : ''} | AK23 Studio Kits`;

  const previewDesc = shareLang === 'sw'
    ? 'kuona taarifa zaidi za bidhaa nilizokuchagulia.'
    : 'to see more details about the products I selected for you.';

  const fullShareUrl = generatedLink 
    ? `${generatedLink.url}${shareLang === 'en' ? '?lang=en' : ''}`
    : '';

  const fullTextMessage = `${previewTitle}\n${previewDesc}\n👉 ${fullShareUrl}`;

  const copyUrlOnly = () => {
    if (fullShareUrl) {
      navigator.clipboard.writeText(fullShareUrl);
      setCopiedLink(true);
      setTimeout(() => setCopiedLink(false), 2000);
    }
  };

  const copyFullMessage = () => {
    if (fullTextMessage) {
      navigator.clipboard.writeText(fullTextMessage);
      setCopiedMessage(true);
      setTimeout(() => setCopiedMessage(false), 2000);
    }
  };

  const shareToWhatsApp = () => {
    if (fullTextMessage) {
      window.open(`https://api.whatsapp.com/send?text=${encodeURIComponent(fullTextMessage)}`, '_blank');
    }
  };

  const shareToTelegram = () => {
    if (fullShareUrl) {
      window.open(`https://t.me/share/url?url=${encodeURIComponent(fullShareUrl)}&text=${encodeURIComponent(previewTitle)}`, '_blank');
    }
  };

  const filterContent = (
    <div className="space-y-6">
      <div>
        <label className="block mb-2 font-bold">{t('common.search')}</label>
        <div className="relative">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-5 w-5 text-muted-foreground" />
          <input
            type="text"
            placeholder={`${t('common.search')}...`}
            value={searchQuery}
            onChange={(e) => { setSearchQuery(e.target.value); setCurrentPage(1); }}
            className="w-full pl-10 pr-4 py-2 bg-secondary border border-[#a855f7]/20 rounded-lg focus:outline-none focus:border-[#a855f7] transition-colors"
          />
        </div>
      </div>

      <div>
        <div className="flex items-center gap-2 mb-3">
          <Filter className="h-5 w-5 text-[#a855f7]" />
          <label className="font-bold">{t('products.category')}</label>
        </div>
        <div className="space-y-1">
          <button
            onClick={() => { setSelectedCategory('all'); setCurrentPage(1); }}
            className={`w-full text-left px-4 py-2 rounded-lg transition-all ${selectedCategory === 'all' ? 'bg-[#a855f7] text-white' : 'bg-secondary hover:bg-secondary/80 text-foreground'}`}
          >
            {t('products.all')}
          </button>
          {categories.map((cat) => (
            <button
              key={cat.id}
              onClick={() => { setSelectedCategory(cat.slug); setCurrentPage(1); }}
              className={`w-full text-left px-4 py-2 rounded-lg transition-all ${selectedCategory === cat.slug ? 'bg-[#a855f7] text-white' : 'bg-secondary hover:bg-secondary/80 text-foreground'}`}
            >
              {cat.name}
            </button>
          ))}
        </div>
      </div>

      <div>
        <label className="block mb-2 font-bold">Price Range</label>
        <div className="space-y-1">
          {[
            { value: 'all', label: 'All Prices' },
            { value: 'under50', label: 'Under $50' },
            { value: '50to100', label: '$50 – $100' },
            { value: 'over100', label: 'Over $100' },
          ].map((opt) => (
            <button
              key={opt.value}
              onClick={() => { setPriceRange(opt.value); setCurrentPage(1); }}
              className={`w-full text-left px-4 py-2 rounded-lg transition-all ${priceRange === opt.value ? 'bg-[#a855f7] text-white' : 'bg-secondary hover:bg-secondary/80 text-foreground'}`}
            >
              {opt.label}
            </button>
          ))}
        </div>
      </div>
    </div>
  );

  return (
    <div className="min-h-screen">
      <div className="container mx-auto px-4 py-8">
        {/* Header */}
        <div className="mb-8 flex flex-col md:flex-row md:items-center justify-between gap-4">
          <div>
            <h1 className="text-3xl font-bold bg-gradient-to-r from-[#00d9ff] to-[#a855f7] bg-clip-text text-transparent">
              {t('nav.share') || 'Share Selected Products'}
            </h1>
            <p className="text-muted-foreground mt-1">Select products to create a WhatsApp / Social preview link for your clients.</p>
          </div>

          <div className="flex items-center gap-4">
            <div className="text-right hidden sm:block">
              <span className="text-sm text-muted-foreground">Selected</span>
              <p className="font-bold text-[#a855f7]">{selectedProductIds.length} items</p>
            </div>
            <button
              onClick={handleGenerateLink}
              disabled={selectedProductIds.length === 0 || generatingLink}
              className="flex items-center gap-2 px-6 py-3 bg-gradient-to-r from-[#00d9ff] to-[#a855f7] text-white rounded-xl font-bold hover:shadow-[0_0_20px_rgba(0,217,255,0.4)] transition-all disabled:opacity-50 disabled:cursor-not-allowed"
            >
              {generatingLink ? <Loader2 className="h-5 w-5 animate-spin" /> : <Share2 className="h-5 w-5" />}
              Generate Sharing Link
            </button>
          </div>
        </div>

        <div className="grid lg:grid-cols-4 gap-8">
          {/* Sidebar – desktop */}
          <aside className="hidden lg:block lg:col-span-1">
            <div className="sticky top-24">{filterContent}</div>
          </aside>

          <div className="lg:col-span-3">
            {/* Mobile filter button */}
            <div className="lg:hidden mb-6">
              <Sheet open={isFilterOpen} onOpenChange={setIsFilterOpen}>
                <SheetTrigger asChild>
                  <button className="w-full flex items-center justify-center gap-2 px-4 py-3 bg-[#a855f7] text-white rounded-lg hover:bg-[#9333ea] transition-all">
                    <Filter className="h-5 w-5" />
                    Filters &amp; Search
                  </button>
                </SheetTrigger>
                <SheetContent side="left" className="w-[85vw] sm:w-[400px] overflow-y-auto">
                  <div className="mt-6">{filterContent}</div>
                </SheetContent>
              </Sheet>
            </div>

            {loading ? (
              <div className="flex justify-center items-center py-20">
                <Loader2 className="h-10 w-10 animate-spin text-[#a855f7]" />
              </div>
            ) : products.length === 0 ? (
              <div className="text-center py-20 text-muted-foreground">No products found.</div>
            ) : (
              <>
                <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
                  {products.map((product) => {
                    const isSelected = selectedProductIds.includes(product.id);
                    return (
                      <motion.div
                        key={product.id}
                        whileHover={{ y: -2 }}
                        onClick={() => toggleProduct(product.id)}
                        className={`relative cursor-pointer rounded-2xl border transition-all overflow-hidden ${
                          isSelected
                            ? 'border-[#00d9ff] bg-[#00d9ff]/5 shadow-[0_0_20px_rgba(0,217,255,0.15)] scale-[1.02]'
                            : 'border-[#a855f7]/20 bg-card hover:border-[#a855f7]/40'
                        }`}
                      >
                        <div className="aspect-[4/3] bg-secondary overflow-hidden">
                          <img
                            src={getAbsoluteUrl(product.image_url)}
                            alt={product.name}
                            className="w-full h-full object-cover"
                            onError={(e) => { (e.target as HTMLImageElement).src = '/placeholder-product.jpg'; }}
                          />
                        </div>
                        <div className="p-4">
                          <h3 className="font-bold line-clamp-1 mb-2">{product.name}</h3>
                          <div className="text-xl font-bold text-[#f59e0b]">
                            {formatPrice(product.price_usd, product.price_tzs)}
                          </div>
                        </div>
                        <div
                          className={`absolute top-3 right-3 p-1 rounded-full transition-all ${
                            isSelected ? 'bg-[#00d9ff] text-background scale-110' : 'bg-black/30 text-white/40'
                          }`}
                        >
                          <CheckCircle2 className="h-6 w-6" />
                        </div>
                      </motion.div>
                    );
                  })}
                </div>

                {/* Pagination */}
                {totalPages > 1 && (
                  <div className="mt-12 flex justify-center items-center gap-4">
                    <button
                      onClick={() => setCurrentPage((p) => Math.max(1, p - 1))}
                      disabled={currentPage === 1}
                      className="px-4 py-2 bg-secondary border border-white/10 rounded-lg disabled:opacity-50 hover:bg-secondary/80 transition-colors"
                    >
                      Previous
                    </button>
                    <div className="flex gap-2">
                      {[...Array(totalPages)].map((_, i) => (
                        <button
                          key={i}
                          onClick={() => setCurrentPage(i + 1)}
                          className={`w-10 h-10 rounded-lg border transition-all ${
                            currentPage === i + 1
                              ? 'bg-[#a855f7] border-[#a855f7] text-white'
                              : 'bg-secondary border-white/10 hover:border-[#a855f7]/50'
                          }`}
                        >
                          {i + 1}
                        </button>
                      ))}
                    </div>
                    <button
                      onClick={() => setCurrentPage((p) => Math.min(totalPages, p + 1))}
                      disabled={currentPage === totalPages}
                      className="px-4 py-2 bg-secondary border border-white/10 rounded-lg disabled:opacity-50 hover:bg-secondary/80 transition-colors"
                    >
                      Next
                    </button>
                  </div>
                )}
              </>
            )}
          </div>
        </div>
      </div>

      {/* Generated Link & Social Media Preview Modal */}
      <AnimatePresence>
        {generatedLink && (
          <div className="fixed inset-0 z-[100] flex items-center justify-center p-3 sm:p-4 bg-background/85 backdrop-blur-md overflow-y-auto">
            <motion.div
              initial={{ opacity: 0, scale: 0.95, y: 15 }}
              animate={{ opacity: 1, scale: 1, y: 0 }}
              exit={{ opacity: 0, scale: 0.95, y: 15 }}
              className="w-full max-w-lg bg-card border border-[#00d9ff]/30 rounded-3xl p-5 sm:p-7 shadow-[0_0_50px_rgba(0,217,255,0.2)] my-auto"
            >
              {/* Modal Top Heading */}
              <div className="flex items-center justify-between pb-4 mb-4 border-b border-white/10">
                <div className="flex items-center gap-2.5">
                  <div className="w-10 h-10 rounded-full bg-[#25D366]/15 flex items-center justify-center text-[#25D366]">
                    <Share2 className="h-5 w-5" />
                  </div>
                  <div>
                    <h2 className="text-lg sm:text-xl font-extrabold text-foreground">
                      {shareLang === 'sw' ? 'Muonekano wa WhatsApp & Social' : 'WhatsApp & Social Preview'}
                    </h2>
                    <p className="text-xs text-muted-foreground">
                      {shareLang === 'sw' ? 'Jinsi kiungo kitakavyoonekana kikitumwa' : 'How this link appears when shared'}
                    </p>
                  </div>
                </div>

                {/* Language Toggle */}
                <div className="flex bg-secondary/80 p-1 rounded-xl border border-white/10">
                  <button
                    onClick={() => setShareLang('sw')}
                    className={`px-2.5 py-1 text-xs font-bold rounded-lg transition-all ${
                      shareLang === 'sw' ? 'bg-[#FBB034] text-black shadow-xs' : 'text-muted-foreground hover:text-foreground'
                    }`}
                  >
                    SW
                  </button>
                  <button
                    onClick={() => setShareLang('en')}
                    className={`px-2.5 py-1 text-xs font-bold rounded-lg transition-all ${
                      shareLang === 'en' ? 'bg-[#FBB034] text-black shadow-xs' : 'text-muted-foreground hover:text-foreground'
                    }`}
                  >
                    EN
                  </button>
                </div>
              </div>

              {/* ── Realistic WhatsApp / Social Card Preview ── */}
              <div className="mb-6">
                <p className="text-[11px] font-bold uppercase tracking-wider text-muted-foreground mb-2 flex items-center gap-1.5">
                  <span className="w-2 h-2 rounded-full bg-[#25D366] animate-pulse" />
                  {shareLang === 'sw' ? 'Mfano wa WhatsApp Card' : 'Live WhatsApp Card Preview'}
                </p>

                <div className="rounded-2xl overflow-hidden border border-[#1b4332] bg-[#0c1f17] shadow-xl text-left">
                  {/* Product Image preview */}
                  <div className="relative aspect-[16/10] sm:aspect-[16/9] bg-[#081510] flex items-center justify-center overflow-hidden">
                    <img
                      src={getAbsoluteUrl(primaryItem?.image_url)}
                      alt={primaryItem?.name || 'Shared Product'}
                      className="w-full h-full object-contain p-2 sm:p-4"
                      onError={(e) => { (e.target as HTMLImageElement).src = '/placeholder-product.jpg'; }}
                    />
                    {hasMore && (
                      <div className="absolute top-2.5 right-2.5 px-2.5 py-1 rounded-full bg-black/75 backdrop-blur-md border border-white/20 text-[10px] font-bold text-white">
                        +{itemCount - 1} {shareLang === 'sw' ? 'bidhaa nyingine' : 'more items'}
                      </div>
                    )}
                  </div>

                  {/* Dark Green WhatsApp Style Meta Box */}
                  <div className="p-3.5 sm:p-4 bg-[#0e3427] border-t border-[#1a533f]">
                    <h4 className="text-sm sm:text-base font-bold text-white leading-snug mb-1">
                      {previewTitle}
                    </h4>
                    <p className="text-xs text-[#a3c4b5] leading-relaxed mb-2.5">
                      {previewDesc}
                    </p>
                    <div className="flex items-center gap-1.5 text-[11px] font-medium text-[#7fa393]">
                      <svg className="w-3.5 h-3.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                      </svg>
                      <span>ak23studiokits.com</span>
                    </div>
                  </div>
                </div>
              </div>

              {/* Link Input & Copy Bar */}
              <div className="relative mb-5">
                <input
                  type="text"
                  readOnly
                  value={fullShareUrl}
                  className="w-full px-3.5 py-2.5 bg-secondary border border-white/10 rounded-xl text-xs font-medium text-muted-foreground focus:outline-none pr-10 select-all"
                />
                <button
                  onClick={copyUrlOnly}
                  className="absolute right-1.5 top-1/2 -translate-y-1/2 p-1.5 hover:bg-white/10 text-foreground rounded-lg transition-colors"
                  title="Copy link"
                >
                  {copiedLink ? <CheckCircle2 className="h-4 w-4 text-[#22c55e]" /> : <Copy className="h-4 w-4" />}
                </button>
              </div>

              {/* Action Buttons */}
              <div className="grid grid-cols-2 gap-2.5 mb-3">
                {/* WhatsApp Share */}
                <button
                  onClick={shareToWhatsApp}
                  className="flex items-center justify-center gap-2 py-3 px-4 bg-[#25D366] hover:bg-[#20ba5a] text-black font-extrabold rounded-xl text-xs sm:text-sm transition-all shadow-md active:scale-98"
                >
                  <svg className="w-4 h-4 fill-current" viewBox="0 0 24 24">
                    <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372s-1.04 1.016-1.04 2.479 1.065 2.876 1.213 3.074c.149.198 2.095 3.2 5.076 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/>
                  </svg>
                  WhatsApp
                </button>

                {/* Telegram Share */}
                <button
                  onClick={shareToTelegram}
                  className="flex items-center justify-center gap-2 py-3 px-4 bg-[#0088cc] hover:bg-[#0077b5] text-white font-extrabold rounded-xl text-xs sm:text-sm transition-all shadow-md active:scale-98"
                >
                  <svg className="w-4 h-4 fill-current" viewBox="0 0 24 24">
                    <path d="M12 0C5.373 0 0 5.373 0 12s5.373 12 12 12 12-5.373 12-12S18.627 0 12 0zm5.894 8.221l-1.97 9.28c-.145.658-.537.818-1.084.508l-3-2.21-1.446 1.394c-.16.16-.295.295-.605.295l.213-3.053 5.56-5.023c.242-.213-.054-.333-.373-.121l-6.871 4.326-2.962-.924c-.643-.204-.657-.643.136-.953l11.57-4.461c.537-.197 1.006.128.832.942z"/>
                  </svg>
                  Telegram
                </button>
              </div>

              {/* Copy Full Message & Open */}
              <div className="flex gap-2.5">
                <button
                  onClick={copyFullMessage}
                  className="flex-1 flex items-center justify-center gap-1.5 py-2.5 px-3 bg-secondary hover:bg-secondary/80 text-foreground font-bold rounded-xl text-xs transition-all border border-white/10"
                >
                  {copiedMessage ? <CheckCircle2 className="h-4 w-4 text-[#22c55e]" /> : <Copy className="h-4 w-4 text-[#FBB034]" />}
                  {copiedMessage 
                    ? (shareLang === 'sw' ? 'Imenakiliwa!' : 'Copied!') 
                    : (shareLang === 'sw' ? 'Nakili Ujumbe Kamili' : 'Copy Full Message')}
                </button>
                <a
                  href={fullShareUrl}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="flex items-center justify-center gap-1.5 py-2.5 px-3 bg-secondary hover:bg-secondary/80 text-foreground font-bold rounded-xl text-xs transition-all border border-white/10"
                  title="Open live link in new tab"
                >
                  <ExternalLink className="h-4 w-4 text-[#00d9ff]" />
                  <span>Preview</span>
                </a>
                <button
                  onClick={() => setGeneratedLink(null)}
                  className="py-2.5 px-4 bg-secondary/50 hover:bg-secondary text-muted-foreground hover:text-foreground font-bold rounded-xl text-xs transition-all"
                >
                  {t('common.close') || 'Close'}
                </button>
              </div>
            </motion.div>
          </div>
        )}
      </AnimatePresence>
    </div>
  );
}

// ─── ROOT COMPONENT ───────────────────────────────────────────────────────────
export function Share() {
  const [searchParams] = useSearchParams();
  const sharedToken = searchParams.get('token');

  // If a token is present → render the read-only shared products view
  if (sharedToken) {
    return <SharedProductsView token={sharedToken} />;
  }

  // Otherwise → render the product selection / link generation interface
  return <GenerateShareLink />;
}
