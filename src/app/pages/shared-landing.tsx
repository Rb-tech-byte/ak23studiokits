import { useState, useEffect } from 'react';
import { useParams, Link, useNavigate } from 'react-router';
import { Loader2, Music2, ShoppingCart, ArrowLeft, Sparkles, Share2, Copy, CheckCircle2, ExternalLink } from 'lucide-react';
import { motion, AnimatePresence } from 'motion/react';
import api, { Product } from '../services/api';
import { useCurrency } from '../context/currency-context';
import { useCart } from '../context/cart-context';
import { useLanguage } from '../context/language-context';
import { getAbsoluteUrl } from '../utils/url';

export function SharedLanding() {
  const { token } = useParams();
  const navigate = useNavigate();
  const { formatPrice } = useCurrency();
  const { addToCart } = useCart();
  const { t, language } = useLanguage();
  
  const [products, setProducts] = useState<Product[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [isShareModalOpen, setIsShareModalOpen] = useState(false);
  const [shareLang, setShareLang] = useState<'sw' | 'en'>(language === 'en' ? 'en' : 'sw');
  const [copiedLink, setCopiedLink] = useState(false);
  const [copiedMessage, setCopiedMessage] = useState(false);

  useEffect(() => {
    document.title = language === 'sw' 
      ? 'Bidhaa Nilizokuchagulia | AK23 Studio Kits' 
      : 'Curated Selection | AK23 Studio Kits';

    const fetchSharedProducts = async () => {
      if (!token) return;
      setLoading(true);
      try {
        const response = await api.share.get(token);
        if (response.success && response.data) {
          // If response.data is an object with an order (from an order share)
          if (response.data.order) {
            navigate(`/shared/invoice/${token}`);
            return;
          } 
          
          const prods = Array.isArray(response.data.products)
            ? response.data.products
            : Array.isArray(response.data)
            ? response.data
            : [];

          if (prods.length > 0) {
            setProducts(prods);
          } else {
            setProducts([]);
            setError(t('sharedLanding.notFoundDesc') || 'No products found in this shared collection.');
          }
        } else {
          setError(t('sharedLanding.notFoundDesc') || 'This shared link appears to be invalid or has expired.');
        }
      } catch (err) {
        console.error('Error fetching shared products:', err);
        setError('Failed to load shared products. Please try again later.');
      } finally {
        setLoading(false);
      }
    };

    fetchSharedProducts();
  }, [token, language, navigate]);

  if (loading) {
    return (
      <div className="min-h-[60vh] flex flex-col items-center justify-center gap-3 p-4 text-center">
        <Loader2 className="h-9 w-9 sm:h-12 sm:w-12 animate-spin text-[#00d9ff]" />
        <p className="text-xs sm:text-sm text-muted-foreground animate-pulse">
          {t('sharedLanding.loading') || 'Loading shared selection...'}
        </p>
      </div>
    );
  }

  if (error) {
    return (
      <div className="min-h-[60vh] flex flex-col items-center justify-center p-4 sm:p-6 text-center">
        <div className="w-12 h-12 sm:w-16 sm:h-16 rounded-full bg-red-500/10 text-red-500 flex items-center justify-center mb-3 sm:mb-4">
          <Music2 className="h-6 w-6 sm:h-8 sm:w-8" />
        </div>
        <h2 className="text-xl sm:text-2xl font-bold mb-1.5 sm:mb-2">
          {t('sharedLanding.notFoundTitle') || 'Selection Not Found'}
        </h2>
        <p className="text-xs sm:text-sm text-muted-foreground max-w-md mb-6">{error}</p>
        <Link to="/products" className="px-5 py-2.5 sm:px-6 sm:py-3 bg-secondary rounded-xl font-bold hover:bg-secondary/80 transition-all inline-flex items-center gap-2 text-xs sm:text-sm">
          <ArrowLeft className="h-4 w-4" />
          {t('sharedLanding.browseAll') || 'Browse All Products'}
        </Link>
      </div>
    );
  }

  return (
    <div className="min-h-screen pb-16 sm:pb-20">
      {/* Compact, Textured Native Header */}
      <div className="relative overflow-hidden pt-4 pb-5 sm:pt-6 sm:pb-6 md:pt-8 md:pb-8 mb-4 sm:mb-6 md:mb-8 border-b border-border/40 bg-gradient-to-b from-secondary/30 via-background to-background">
        {/* Subtle Ambient Radial Glow & Dot Texture */}
        <div 
          className="absolute inset-0 pointer-events-none opacity-40 dark:opacity-30"
          style={{
            backgroundImage: `radial-gradient(circle at 50% 15%, rgba(251, 176, 52, 0.14), rgba(0, 217, 255, 0.06) 45%, transparent 70%)`
          }}
        />
        <div 
          className="absolute inset-0 pointer-events-none opacity-[0.03] dark:opacity-[0.05]"
          style={{
            backgroundImage: `radial-gradient(#fff 1px, transparent 1px)`,
            backgroundSize: '20px 20px'
          }}
        />

        <div className="container relative z-10 mx-auto px-3 sm:px-4 text-center max-w-2xl">
          {/* Native Top Pill Badge */}
          <motion.div
            initial={{ opacity: 0, y: -6 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.3 }}
            className="inline-flex items-center gap-1.5 px-2.5 py-0.5 sm:px-3 sm:py-1 rounded-full bg-secondary/80 dark:bg-white/[0.06] border border-border/60 dark:border-white/10 backdrop-blur-md mb-2 shadow-xs"
          >
            <Sparkles className="w-3 h-3 sm:w-3.5 sm:h-3.5 text-[#FBB034]" />
            <span className="text-[10px] sm:text-xs font-semibold uppercase tracking-wider text-muted-foreground">
              {t('sharedLanding.badge') || (language === 'sw' ? 'Mkusanyiko Maalum' : 'Handpicked For You')}
            </span>
            {products.length > 0 && (
              <>
                <span className="w-1 h-1 rounded-full bg-muted-foreground/40" />
                <span className="text-[10px] sm:text-xs font-bold text-[#FBB034]">
                  {products.length} {t('sharedLanding.itemsCount') || (language === 'sw' ? 'Bidhaa' : 'Items')}
                </span>
              </>
            )}
          </motion.div>

          {/* Compact Native Title */}
          <motion.h1
            initial={{ opacity: 0, y: 6 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.35, delay: 0.05 }}
            className="text-xl sm:text-2xl md:text-3xl lg:text-4xl font-extrabold tracking-tight text-foreground mb-1.5 sm:mb-2 font-sans px-2 text-balance"
          >
            <span className="bg-gradient-to-r from-foreground via-foreground to-foreground/85 bg-clip-text text-transparent">
              {t('sharedLanding.title') || (language === 'sw' ? 'Bidhaa Nilizokuchagulia' : 'Curated Selection')}
            </span>
          </motion.h1>

          {/* Refined Subtitle */}
          <motion.p
            initial={{ opacity: 0, y: 6 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.35, delay: 0.1 }}
            className="text-[11px] sm:text-xs md:text-sm text-muted-foreground max-w-lg mx-auto leading-relaxed font-normal px-2 text-balance mb-3"
          >
            {t('sharedLanding.subtitle') || (
              language === 'sw'
                ? 'Hizi hapa bidhaa nilizokuchagulia maalum kwa ajili yako. Bonyeza bidhaa kuona maelezo zaidi au kuagiza.'
                : 'Here are the products handpicked especially for you. Click any product to view details or place an order.'
            )}
          </motion.p>

          {/* Quick Share Action Button */}
          <motion.div
            initial={{ opacity: 0, y: 6 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.35, delay: 0.15 }}
            className="flex justify-center"
          >
            <button
              onClick={() => setIsShareModalOpen(true)}
              className="inline-flex items-center gap-2 px-4 py-2 bg-[#25D366]/15 hover:bg-[#25D366]/25 text-[#25D366] border border-[#25D366]/30 rounded-full font-bold text-xs transition-all active:scale-95 shadow-xs"
            >
              <Share2 className="w-3.5 h-3.5" />
              <span>{language === 'sw' ? 'Tuma kwa Mteja / Rafiki (WhatsApp)' : 'Share via WhatsApp / Social'}</span>
            </button>
          </motion.div>
        </div>
      </div>

      <div className="container mx-auto px-3 sm:px-4">
        <div className={`grid gap-3.5 sm:gap-5 lg:gap-6 ${
          products.length === 1 
            ? 'max-w-sm sm:max-w-md mx-auto grid-cols-1' 
            : 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4'
        }`}>
          {products.map((product, index) => (
            <motion.div
              key={product.id}
              initial={{ opacity: 0, y: 16 }}
              animate={{ opacity: 1, y: 0 }}
              transition={{ delay: index * 0.08 }}
              className="group bg-card border border-[#a855f7]/20 rounded-2xl sm:rounded-3xl overflow-hidden hover:border-[#00d9ff]/50 transition-all hover:shadow-[0_0_30px_rgba(0,217,255,0.15)] flex flex-col justify-between"
            >
              <Link to={`/products/${product.id}`} className="block relative aspect-square overflow-hidden bg-secondary/15 dark:bg-black/30 p-4 flex items-center justify-center">
                <img 
                  src={getAbsoluteUrl(product.image_url)} 
                  alt={product.name} 
                  className="w-full h-full object-contain group-hover:scale-105 transition-transform duration-500" 
                  onError={(e) => { (e.target as HTMLImageElement).src = '/placeholder-product.jpg'; }}
                />
                <div className="absolute inset-0 bg-gradient-to-t from-background/80 via-transparent to-transparent opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none" />
              </Link>
              
              <div className="p-4 sm:p-5 flex-1 flex flex-col justify-between">
                <div>
                  <Link to={`/products/${product.id}`}>
                    <h3 className="text-base sm:text-lg font-bold mb-2 line-clamp-2 hover:text-[#00d9ff] transition-colors leading-snug">
                      {product.name}
                    </h3>
                  </Link>
                  <div className="flex items-center justify-between gap-2 mb-4">
                    <div className="text-xl sm:text-2xl font-black text-[#f59e0b] tracking-tight">
                      {formatPrice(product.price_usd, product.price_tzs)}
                    </div>
                    {product.category_name && (
                      <div className="px-2.5 py-0.5 rounded-full bg-[#a855f7]/10 text-[#a855f7] text-[10px] sm:text-xs font-bold uppercase tracking-wider whitespace-nowrap">
                        {product.category_name}
                      </div>
                    )}
                  </div>
                </div>

                <button
                  onClick={() => addToCart(product)}
                  className="w-full flex items-center justify-center gap-2 py-3 sm:py-3.5 px-4 bg-gradient-to-r from-[#00d9ff] to-[#a855f7] text-white font-bold rounded-xl sm:rounded-2xl text-xs sm:text-sm shadow-md hover:shadow-[#00d9ff]/40 transition-all active:scale-98 cursor-pointer"
                >
                  <ShoppingCart className="h-4 w-4" />
                  {t('sharedLanding.addToCart') || 'Add to Cart'}
                </button>
              </div>
            </motion.div>
          ))}
        </div>

        <div className="mt-12 sm:mt-16 text-center p-6 sm:p-8 md:p-10 rounded-2xl sm:rounded-3xl bg-secondary/40 border border-[#a855f7]/10 max-w-xl mx-auto">
          <h2 className="text-lg sm:text-xl font-bold mb-2">
            {t('sharedLanding.didntFindTitle') || "Didn't find what you were looking for?"}
          </h2>
          <p className="text-xs sm:text-sm text-muted-foreground mb-5 max-w-md mx-auto">
            {t('sharedLanding.didntFindDesc') || 'Browse our full catalog of thousands of studio kits and products.'}
          </p>
          <Link to="/products" className="inline-flex items-center justify-center px-6 sm:px-8 py-3 bg-foreground text-background rounded-xl sm:rounded-2xl font-bold text-xs sm:text-sm hover:scale-102 transition-all">
            {t('sharedLanding.browseAll') || 'Browse All Products'}
          </Link>
        </div>
      </div>

      {/* Social Media & WhatsApp Share Modal */}
      <AnimatePresence>
        {isShareModalOpen && (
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
              {(() => {
                const primaryItem = products[0];
                const itemCount = products.length;
                const hasMore = itemCount > 1;

                const previewTitle = shareLang === 'sw'
                  ? `Boss, tafadhali bonyeza link hii: ${primaryItem?.name || 'Vifaa vya Studio'}${hasMore ? ' & more' : ''} | AK23 Studio Kits`
                  : `Boss click here: ${primaryItem?.name || 'Studio Gear'}${hasMore ? ' & more' : ''} | AK23 Studio Kits`;

                const previewDesc = shareLang === 'sw'
                  ? 'kuona taarifa zaidi za bidhaa nilizokuchagulia.'
                  : 'to see more details about the products I selected for you.';

                const shareUrl = `${window.location.origin}/shared/${token}${shareLang === 'en' ? '?lang=en' : ''}`;
                const fullTextMessage = `${previewTitle}\n${previewDesc}\n👉 ${shareUrl}`;

                const copyUrlOnly = () => {
                  navigator.clipboard.writeText(shareUrl);
                  setCopiedLink(true);
                  setTimeout(() => setCopiedLink(false), 2000);
                };

                const copyFullMessage = () => {
                  navigator.clipboard.writeText(fullTextMessage);
                  setCopiedMessage(true);
                  setTimeout(() => setCopiedMessage(false), 2000);
                };

                const shareToWhatsApp = () => {
                  window.open(`https://api.whatsapp.com/send?text=${encodeURIComponent(fullTextMessage)}`, '_blank');
                };

                const shareToTelegram = () => {
                  window.open(`https://t.me/share/url?url=${encodeURIComponent(shareUrl)}&text=${encodeURIComponent(previewTitle)}`, '_blank');
                };

                return (
                  <div>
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
                        value={shareUrl}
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
                      <button
                        onClick={shareToWhatsApp}
                        className="flex items-center justify-center gap-2 py-3 px-4 bg-[#25D366] hover:bg-[#20ba5a] text-black font-extrabold rounded-xl text-xs sm:text-sm transition-all shadow-md active:scale-98"
                      >
                        <svg className="w-4 h-4 fill-current" viewBox="0 0 24 24">
                          <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372s-1.04 1.016-1.04 2.479 1.065 2.876 1.213 3.074c.149.198 2.095 3.2 5.076 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/>
                        </svg>
                        WhatsApp
                      </button>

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
                      <button
                        onClick={() => setIsShareModalOpen(false)}
                        className="py-2.5 px-4 bg-secondary/50 hover:bg-secondary text-muted-foreground hover:text-foreground font-bold rounded-xl text-xs transition-all"
                      >
                        {t('common.close') || 'Close'}
                      </button>
                    </div>
                  </div>
                );
              })()}
            </motion.div>
          </div>
        )}
      </AnimatePresence>
    </div>
  );
}
