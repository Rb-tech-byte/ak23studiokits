import { useState, useEffect } from 'react';
import { useParams, Link, useNavigate } from 'react-router';
import { motion } from 'motion/react';
import {
  ArrowLeft,
  Package,
  Tag,
  CheckCircle,
  Star,
  ShoppingCart,
  Play,
  Image as ImageIcon,
  Loader2,
  Heart,
  ChevronUp,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
} from 'lucide-react';
import api, { Bundle } from '../services/api';
import { useLanguage } from '../context/language-context';
import { useCurrency } from '../context/currency-context';
import { useCart } from '../context/cart-context';

export function BundleDetail() {
  const { id } = useParams<{ id: string }>();
  const navigate = useNavigate();
  const { t } = useLanguage();
  const { formatPrice } = useCurrency();
  const { addToCart } = useCart();
  const [activeTab, setActiveTab] = useState<'photos' | 'video' | 'attributes'>('photos');
  const [selectedImage, setSelectedImage] = useState(0);
  const [bundle, setBundle] = useState<Bundle | null>(null);
  const [loading, setLoading] = useState(true);
  const [isFavorited, setIsFavorited] = useState(false);

  useEffect(() => {
    const fetchBundle = async () => {
      if (!id) return;
      setLoading(true);
      try {
        const response = await api.bundles.getById(id);
        if (response.success) {
          setBundle(response.data);
        }
      } catch (error) {
        console.error('Failed to fetch bundle:', error);
      } finally {
        setLoading(false);
      }
    };
    fetchBundle();
  }, [id]);

  if (loading) {
    return (
      <div className="min-h-screen flex items-center justify-center">
        <div className="text-center">
          <Loader2 className="h-16 w-16 text-[#FBB034] animate-spin mx-auto mb-4" />
          <p className="text-muted-foreground">Loading bundle details...</p>
        </div>
      </div>
    );
  }

  if (!bundle) {
    return (
      <div className="min-h-screen flex items-center justify-center">
        <div className="text-center">
          <Package className="h-16 w-16 mx-auto mb-4 text-muted-foreground" />
          <h2 className="text-2xl font-bold mb-2">Bundle not found</h2>
          <Link
            to="/bundles"
            className="inline-flex items-center gap-2 text-[#FBB034] hover:text-[#FBB034] transition-colors"
          >
            <ArrowLeft className="h-4 w-4" />
            Back to Bundles
          </Link>
        </div>
      </div>
    );
  }

  const getCategoryColor = (category: string) => {
    const colors: Record<string, string> = {
      complete: '#FBB034',
      starter: '#FBB034',
      podcast: '#FBB034',
      dj: '#FBB034',
      voiceover: '#fbbf24',
      recording: '#ec4899',
      production: '#FBB034',
    };
    return colors[category] || '#FBB034';
  };

  const accentColor = getCategoryColor(bundle.category);
  const savings = (bundle.original_price || 0) - (bundle.bundle_price || 0);

  const handleBuyNow = () => {
    // Treat the whole bundle as a single entity in the shopping cart
    const bundleAsProduct = {
      id: bundle.id,
      name: bundle.name,
      price_usd: bundle.bundle_price,
      price_tzs: bundle.bundle_price_tzs,
      image_url: bundle.image_url,
      description: bundle.description,
      category_name: 'Bundle', // Flag this as a bundle for checkout labels
    };
    
    addToCart(bundleAsProduct as any);
    // Navigate to checkout
    navigate('/checkout');
  };

  return (
    <div className="min-h-screen py-20">
      <div className="container mx-auto px-4">
        {/* Back Button */}
        <motion.div
          initial={{ opacity: 0, x: -20 }}
          animate={{ opacity: 1, x: 0 }}
          transition={{ duration: 0.4 }}
          className="mb-8"
        >
          <Link
            to="/bundles"
            className="inline-flex items-center gap-2 text-muted-foreground hover:text-[#FBB034] transition-colors"
          >
            <ArrowLeft className="h-4 w-4" />
            {t('common.backToHome')}
          </Link>
        </motion.div>

        {/* Hero Section with Video/Gallery */}
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-12 mb-16">
          {/* Left Column - Unified Media Card */}
          <motion.div
            initial={{ opacity: 0, x: -20 }}
            animate={{ opacity: 1, x: 0 }}
            transition={{ duration: 0.6 }}
          >
            {/* Media Card */}
            <div className="relative rounded-[2rem] overflow-hidden border border-white/10 bg-black/40 backdrop-blur-xl aspect-[4/3] flex mb-8">
              {/* Vertical Thumbnails (Left side of card) */}
              <div className="w-24 border-r border-white/5 flex flex-col items-center py-4 bg-black/20 overflow-hidden">
                <button 
                  className="p-1 mb-2 text-white/40 hover:text-white transition-colors"
                  onClick={() => setSelectedImage(prev => Math.max(0, prev - 1))}
                >
                  <ChevronUp className="h-6 w-6" />
                </button>
                
                <div className="flex-1 flex flex-col gap-3 overflow-y-auto scrollbar-hide px-2 w-full items-center">
                  {bundle.gallery_images?.map((img, index) => (
                    <button
                      key={index}
                      onClick={() => {
                        setSelectedImage(index);
                        setActiveTab('photos');
                      }}
                      className={`relative w-16 h-16 rounded-xl overflow-hidden border-2 flex-shrink-0 transition-all ${
                        selectedImage === index && activeTab === 'photos'
                        ? 'border-[#FBB034] shadow-[0_0_15px_rgba(241,144,52,0.3)]'
                        : 'border-transparent hover:border-white/20'
                        }`}
                    >
                      <img
                        src={img}
                        alt={`Thumb ${index + 1}`}
                        className="w-full h-full object-cover"
                      />
                      {/* Video clip indicator for thumbnails if we want to follow screenshot exactly */}
                      {index === 4 && bundle.video_url && (
                        <div className="absolute inset-0 bg-black/40 flex items-center justify-center">
                           <Play className="h-4 w-4 text-white fill-white" />
                        </div>
                      )}
                    </button>
                  ))}
                </div>

                <button 
                  className="p-1 mt-2 text-white/40 hover:text-white transition-colors"
                  onClick={() => setSelectedImage(prev => Math.min((bundle.gallery_images?.length || 1) - 1, prev + 1))}
                >
                  <ChevronDown className="h-6 w-6" />
                </button>
              </div>

              {/* Primary Media Area */}
              <div className="flex-1 relative bg-black/10">
                {/* Heart Icon Overlay */}
                <button 
                  onClick={() => setIsFavorited(!isFavorited)}
                  className={`absolute top-6 right-6 z-10 p-3 rounded-full backdrop-blur-md transition-all ${
                    isFavorited ? 'bg-red-500 text-white' : 'bg-white/10 text-white hover:bg-white/20'
                  }`}
                >
                  <Heart className={`h-6 w-6 ${isFavorited ? 'fill-white' : ''}`} />
                </button>

                {/* Main Media Content */}
                <div className="w-full h-full">
                  {activeTab === 'photos' ? (
                    <div className="w-full h-full relative group">
                      <img
                        src={(bundle.gallery_images && bundle.gallery_images.length > 0) ? bundle.gallery_images[selectedImage] : bundle.image_url}
                        alt={bundle.name}
                        className="w-full h-full object-cover"
                      />
                      
                      {/* Nav Overlays */}
                      <button 
                        onClick={() => setSelectedImage(prev => prev > 0 ? prev - 1 : (bundle.gallery_images?.length || 1) - 1)}
                        className="absolute left-4 top-1/2 -translate-y-1/2 p-3 rounded-full bg-white/10 backdrop-blur-md text-white opacity-0 group-hover:opacity-100 transition-all hover:bg-white/20"
                      >
                        <ChevronLeft className="h-6 w-6" />
                      </button>
                      <button 
                        onClick={() => setSelectedImage(prev => prev < (bundle.gallery_images?.length || 1) - 1 ? prev + 1 : 0)}
                        className="absolute right-4 top-1/2 -translate-y-1/2 p-3 rounded-full bg-white/10 backdrop-blur-md text-white opacity-0 group-hover:opacity-100 transition-all hover:bg-white/20"
                      >
                        <ChevronRight className="h-6 w-6" />
                      </button>

                    </div>
                  ) : activeTab === 'video' ? (
                    <div className="w-full h-full bg-black relative">
                      {bundle.video_url ? (
                        <>
                          <iframe
                            src={`https://www.youtube.com/embed/${(() => {
                              const regExp = /^.*(youtu.be\/|v\/|u\/\w\/|embed\/|watch\?v=|\&v=)([^#\&\?]*).*/;
                              const match = bundle.video_url.match(regExp);
                              return (match && match[2].length === 11) ? match[2] : bundle.video_url;
                            })()}?autoplay=1&rel=0`}
                            title={bundle.name}
                            className="w-full h-full"
                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                            allowFullScreen
                          />
                          <div className="absolute bottom-0 left-0 right-0 h-1.5 bg-white/10">
                            <div className="h-full bg-[#FBB034]" style={{ width: '40%' }} />
                          </div>
                        </>
                      ) : (
                        <div className="w-full h-full flex flex-col items-center justify-center text-white/40">
                          <Play className="h-20 w-20 mb-4 opacity-20" />
                          <p>Video not available</p>
                        </div>
                      )}
                    </div>
                  ) : (
                    <div className="w-full h-full flex flex-col items-center justify-center p-12 text-center">
                       <Package className="h-24 w-24 text-[#FBB034] mb-4 opacity-50" />
                       <h3 className="text-2xl font-bold mb-4">Bundle Attributes</h3>
                       <div className="grid grid-cols-2 gap-4 text-left w-full">
                          <div className="px-4 py-3 rounded-xl bg-white/5 border border-white/10">
                             <p className="text-xs text-muted-foreground uppercase tracking-widest mb-1">Stock Status</p>
                             <p className="font-bold">{bundle.in_stock ? 'In Stock' : 'Out of Stock'}</p>
                          </div>
                          <div className="px-4 py-3 rounded-xl bg-white/5 border border-white/10">
                             <p className="text-xs text-muted-foreground uppercase tracking-widest mb-1">Category</p>
                             <p className="font-bold capitalize">{bundle.category}</p>
                          </div>
                          <div className="px-4 py-3 rounded-xl bg-white/5 border border-white/10">
                             <p className="text-xs text-muted-foreground uppercase tracking-widest mb-1">Products</p>
                             <p className="font-bold">{bundle.products?.length || 0} Professional Items</p>
                          </div>
                          <div className="px-4 py-3 rounded-xl bg-white/5 border border-white/10">
                             <p className="text-xs text-muted-foreground uppercase tracking-widest mb-1">Warranty</p>
                             <p className="font-bold">12 Months</p>
                          </div>
                       </div>
                    </div>
                  )}
                </div>
              </div>
            </div>

            {/* Bottom Pill Switcher */}
            <div className="flex justify-center">
               <div className="inline-flex p-1.5 rounded-full bg-secondary/50 border border-white/5 backdrop-blur-sm">
                  {[
                    { id: 'photos', label: 'Photos' },
                    { id: 'video', label: 'Video' },
                    { id: 'attributes', label: 'Attributes' }
                  ].map((tab) => (
                    <button
                      key={tab.id}
                      onClick={() => setActiveTab(tab.id as any)}
                      className={`px-8 py-2 rounded-full text-sm font-bold transition-all ${
                        activeTab === tab.id
                        ? 'bg-white text-black shadow-lg shadow-white/10'
                        : 'text-white/60 hover:text-white'
                      }`}
                    >
                      {tab.label}
                    </button>
                  ))}
               </div>
            </div>
          </motion.div>

          {/* Right Column - Details & CTA #1 */}
          <motion.div
            initial={{ opacity: 0, x: 20 }}
            animate={{ opacity: 1, x: 0 }}
            transition={{ duration: 0.6 }}
          >

            <h1 className="text-4xl md:text-5xl font-bold mb-4">{bundle.name}</h1>
            <p className="text-xl text-muted-foreground mb-6">{bundle.description}</p>

            {/* Pricing Card */}
            <div className="p-6 rounded-2xl border border-white/10 bg-card/50 mb-6">
              <div className="flex items-baseline gap-3 mb-2">
                <span className="text-sm text-muted-foreground">{t('bundles.originalPrice')}:</span>
                <span className="text-lg text-muted-foreground line-through">
                  {formatPrice(bundle.original_price, bundle.original_price_tzs)}
                </span>
              </div>
              <div className="flex items-baseline gap-3 mb-4">
                <span className="text-sm font-medium">{t('bundles.bundlePrice')}:</span>
                <span className="text-4xl font-bold" style={{ color: accentColor }}>
                  {formatPrice(bundle.bundle_price, bundle.bundle_price_tzs)}
                </span>
              </div>
              <div
                className="px-4 py-2 rounded-lg text-center font-bold"
                style={{
                  backgroundColor: `${accentColor}20`,
                  color: accentColor,
                }}
              >
                {t('bundles.valueForMoney')}: {t('bundles.save')} {formatPrice(savings, bundle.original_price_tzs && bundle.bundle_price_tzs ? bundle.original_price_tzs - bundle.bundle_price_tzs : undefined)}!
              </div>
            </div>

            {/* Stock Status */}
            <div className="flex items-center gap-2 mb-6">
              <div
                className={`w-2 h-2 rounded-full ${bundle.in_stock ? 'bg-[#FBB034]' : 'bg-red-500'
                  }`}
              />
              <span className={bundle.in_stock ? 'text-[#FBB034]' : 'text-red-500'}>
                {bundle.in_stock ? t('common.inStock') : t('common.outOfStock')}
              </span>
            </div>

            {/* CTA #1 - BUY NOW */}
            <button
              onClick={handleBuyNow}
              disabled={!bundle.in_stock}
              className="w-full py-4 px-6 rounded-lg font-bold text-background text-lg flex items-center justify-center gap-3 transition-all hover:shadow-[0_0_40px_rgba(241, 144, 52, 0.6)] disabled:opacity-50 disabled:cursor-not-allowed mb-4"
              style={{
                backgroundColor: accentColor,
              }}
            >
              <ShoppingCart className="h-5 w-5" />
              BUY NOW
            </button>

            {/* In Stock Note */}
            {bundle.in_stock && (
              <p className="text-sm text-muted-foreground text-center">
                ⚡ All products in this bundle are in stock and ready to ship
              </p>
            )}
          </motion.div>
        </div>


        {/* Centralized "About This Bundle" Section */}
        <motion.div
          initial={{ opacity: 0, y: 20 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.6, delay: 0.2 }}
          className="mb-24 relative"
        >
          {/* Subtle brand background effect */}
          <div className="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-full max-w-4xl h-full bg-[#FBB034]/5 blur-[120px] rounded-full -z-10" />

          <div className="max-w-4xl mx-auto px-6 text-center">
            <h2 className="text-3xl md:text-4xl font-bold mb-8 relative inline-block">
              About This Bundle
              <div className="absolute -bottom-2 left-1/2 -translate-x-1/2 w-12 h-1 bg-[#FBB034] rounded-full" />
            </h2>
            
            <div
              className="text-lg md:text-xl text-muted-foreground leading-relaxed prose prose-invert mx-auto 
                         prose-p:mb-6 prose-strong:text-white prose-ul:text-left prose-ul:inline-block prose-li:mb-2"
              dangerouslySetInnerHTML={{ __html: bundle.long_description }}
            />
          </div>
        </motion.div>

        {/* CTA #2 - BUY NOW (Mid-page) */}
        <motion.div
          initial={{ opacity: 0, y: 20 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.6, delay: 0.5 }}
          className="mb-16"
        >
          <div
            className="relative p-12 rounded-2xl overflow-hidden"
            style={{
              background: `linear-gradient(135deg, ${accentColor}20, transparent)`,
              borderColor: accentColor,
            }}
          >
            <div className="absolute inset-0 border-2 rounded-2xl" style={{ borderColor: `${accentColor}40` }} />
            <div className="relative text-center">
              <h3 className="text-3xl font-bold mb-4">
                Ready to Transform Your Studio?
              </h3>
              <p className="text-lg text-muted-foreground mb-6 max-w-2xl mx-auto">
                Get everything you need in one complete package and save {formatPrice(savings)}!
              </p>
              <button
                onClick={handleBuyNow}
                disabled={!bundle.in_stock}
                className="inline-flex items-center gap-3 px-10 py-4 rounded-lg font-bold text-background text-lg transition-all hover:shadow-[0_0_50px_rgba(241, 144, 52, 0.6)] disabled:opacity-50 disabled:cursor-not-allowed"
                style={{
                  backgroundColor: accentColor,
                }}
              >
                <ShoppingCart className="h-6 w-6" />
                BUY NOW - {formatPrice(bundle.bundle_price, bundle.bundle_price_tzs)}
              </button>
            </div>
          </div>
        </motion.div>


        {/* CTA #3 - BUY NOW (Bottom) */}
        <motion.div
          initial={{ opacity: 0, y: 20 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.6, delay: 0.8 }}
          className="text-center"
        >
          <div className="p-10 rounded-2xl border border-white/10 bg-card/50">
            <h3 className="text-3xl font-bold mb-4">
              <span className="bg-gradient-to-r from-[#FBB034] via-[#FBB034] to-[#FBB034] bg-clip-text text-transparent">
                Don't Miss This Deal!
              </span>
            </h3>
            <p className="text-lg text-muted-foreground mb-6">
              Save {bundle.discount_percentage}% when you buy this complete bundle. Limited stock available!
            </p>
            <button
              onClick={handleBuyNow}
              disabled={!bundle.in_stock}
              className="inline-flex items-center gap-3 px-12 py-5 rounded-lg font-bold text-background text-xl transition-all hover:shadow-[0_0_60px_rgba(241, 144, 52, 0.6)] disabled:opacity-50 disabled:cursor-not-allowed"
              style={{
                backgroundColor: accentColor,
              }}
            >
              <ShoppingCart className="h-6 w-6" />
              BUY NOW - Save {formatPrice(savings, bundle.original_price_tzs && bundle.bundle_price_tzs ? bundle.original_price_tzs - bundle.bundle_price_tzs : undefined)}
            </button>
            <p className="text-sm text-muted-foreground mt-4">
              ✓ Free shipping on all bundles • ✓ 1-year warranty • ✓ 30-day money-back guarantee
            </p>
          </div>
        </motion.div>
      </div>
    </div>
  );
}