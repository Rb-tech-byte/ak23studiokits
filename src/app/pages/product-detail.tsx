import { useParams, Link } from 'react-router';
import { ArrowLeft, Star, ShoppingCart, Heart, Download, Shield, CheckCircle, Share2, Facebook, Twitter, MessageCircle, Copy, Play, Image as ImageIcon } from 'lucide-react';
import { motion } from 'motion/react';
import { useLanguage } from '../context/language-context';
import { useCurrency } from '../context/currency-context';
import { useCart } from '../context/cart-context';
import { useApi } from '../hooks/useApi';
import api, { ProductDetailResponse } from '../services/api';
import { useState, useRef, useEffect } from 'react';

export function ProductDetail() {
  const { id } = useParams<{ id: string }>();
  const { t } = useLanguage();
  const { formatPrice } = useCurrency();
  const { addToCart } = useCart();
  const [isAdded, setIsAdded] = useState(false);
  const [selectedImage, setSelectedImage] = useState<string | null>(null);
  const [isDescriptionExpanded, setIsDescriptionExpanded] = useState(false);
  const [activeTab, setActiveTab] = useState<'photos' | 'video'>('photos');
  const [isCopied, setIsCopied] = useState(false);
  const galleryRef = useRef<HTMLDivElement>(null);
  const [activeIndex, setActiveIndex] = useState(0);

  // Fetch product details
  const { data, loading, error } = useApi<ProductDetailResponse>(
    () => api.products.getById(id!),
    [id]
  );

  if (loading) {
    return (
      <div className="min-h-screen flex items-center justify-center">
        <div className="text-center">
          <div className="w-16 h-16 border-4 border-[#FBB034] border-t-transparent rounded-full animate-spin mx-auto mb-4" />
          <p className="text-muted-foreground">Loading product...</p>
        </div>
      </div>
    );
  }

  if (error || !data?.success) {
    return (
      <div className="min-h-screen flex items-center justify-center">
        <div className="text-center">
          <p className="text-red-500 mb-4">Failed to load product</p>
          <Link to="/" className="text-[#FBB034] hover:underline">
            Return to home
          </Link>
        </div>
      </div>
    );
  }

  const product = data?.data;
  const relatedProducts = data?.related_products || [];

  if (!product) {
    return (
      <div className="min-h-screen flex items-center justify-center">
        <div className="text-center">
          <p className="text-muted-foreground mb-4">Product details not available.</p>
          <Link to="/" className="text-[#FBB034] hover:underline">
            Back to Home
          </Link>
        </div>
      </div>
    );
  }

  // Handle adding to cart
  const handleAddToCart = () => {
    if (!product) return;
    addToCart(product);
    setIsAdded(true);
    setTimeout(() => setIsAdded(false), 2000);
  };

  // Synchronize scroll position with selected image
  const scrollToImage = (index: number) => {
    if (galleryRef.current) {
      const container = galleryRef.current;
      const scrollAmount = container.clientWidth * index;
      container.scrollTo({ left: scrollAmount, behavior: 'smooth' });
    }
    setActiveIndex(index);
    if (product?.gallery && product.gallery[index]) {
      setSelectedImage(product.gallery[index]);
    }
  };

  const handleScroll = () => {
    if (galleryRef.current) {
      const container = galleryRef.current;
      const index = Math.round(container.scrollLeft / container.clientWidth);
      if (index !== activeIndex && product?.gallery?.[index]) {
        setActiveIndex(index);
        setSelectedImage(product.gallery[index]);
      }
    }
  };

  // Handle Share
  const shareUrl = window.location.href;
  const shareTitle = product?.name || 'Check out this product!';

  const handleShare = (platform: 'facebook' | 'twitter' | 'whatsapp' | 'copy') => {
    let url = '';
    switch (platform) {
      case 'facebook':
        url = `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(shareUrl)}`;
        break;
      case 'twitter':
        url = `https://twitter.com/intent/tweet?url=${encodeURIComponent(shareUrl)}&text=${encodeURIComponent(shareTitle)}`;
        break;
      case 'whatsapp':
        url = `https://api.whatsapp.com/send?text=${encodeURIComponent(shareTitle + ' ' + shareUrl)}`;
        break;
      case 'copy':
        navigator.clipboard.writeText(shareUrl);
        setIsCopied(true);
        setTimeout(() => setIsCopied(false), 2000);
        return;
    }
    window.open(url, '_blank', 'width=600,height=400');
  };

  const getYoutubeId = (url: string) => {
    const regExp = /^.*(youtu.be\/|v\/|u\/\w\/|embed\/|watch\?v=|\&v=)([^#\&\?]*).*/;
    const match = url.match(regExp);
    return (match && match[2].length === 11) ? match[2] : null;
  };

  return (
    <div className="min-h-screen py-12">
      <div className="max-w-5xl mx-auto px-4">
        {/* Back Button */}
        <Link
          to="/"
          className="inline-flex items-center gap-2 text-muted-foreground hover:text-[#FBB034] transition-colors mb-10"
        >
          <ArrowLeft className="h-5 w-5" />
          Back to products
        </Link>
 
        {/* Product Details Grid */}
        <div className="flex flex-col lg:flex-row gap-12 mb-20 items-start">
          {/* Left Column: Focused Product Image */}
          <motion.div
            initial={{ opacity: 0, y: 20 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.6 }}
            className="w-full lg:w-[45%] space-y-6"
          >
            <div className="relative group">
              <div className="absolute -inset-1 bg-gradient-to-r from-[#FBB034] to-[#FBB034] rounded-3xl blur opacity-25 group-hover:opacity-50 transition duration-1000 group-hover:duration-200"></div>
              <div className="relative rounded-2xl overflow-hidden border border-white/10 bg-[#0f111a] shadow-2xl p-2">
                {activeTab === 'photos' ? (
                  <div 
                    ref={galleryRef}
                    onScroll={handleScroll}
                    className="aspect-square flex overflow-x-auto snap-x snap-mandatory scrollbar-hide bg-black/20"
                  >
                    {product.gallery && product.gallery.length > 0 ? (
                      product.gallery.map((img, idx) => (
                        <div key={idx} className="min-w-full h-full snap-center flex items-center justify-center p-4">
                          <img
                            src={img}
                            alt={`${product.name} - View ${idx + 1}`}
                            className="max-w-full max-h-full object-contain pointer-events-none"
                          />
                        </div>
                      ))
                    ) : (
                      <div className="min-w-full h-full snap-center flex items-center justify-center p-4">
                        <img
                          src={product.image_url}
                          alt={product.name}
                          className="max-w-full max-h-full object-contain"
                        />
                      </div>
                    )}
                  </div>
                ) : (
                  <div className="aspect-square flex items-center justify-center bg-black/20">
                    <div className="w-full h-full">
                      {product.video_url ? (
                        <iframe
                          src={`https://www.youtube.com/embed/${getYoutubeId(product.video_url)}?autoplay=1&rel=0`}
                          title={product.name}
                          className="w-full h-full"
                          allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                          allowFullScreen
                        />
                      ) : (
                        <div className="w-full h-full flex items-center justify-center">
                          <Play className="h-12 w-12 text-muted-foreground opacity-20" />
                        </div>
                      )}
                    </div>
                  </div>
                )}

                {/* Video/Photo Toggle Pill */}
                {product.video_url && (
                  <div className="absolute bottom-4 left-1/2 -translate-x-1/2 flex p-1 rounded-full bg-black/60 backdrop-blur-md border border-white/10">
                    <button
                      onClick={() => setActiveTab('photos')}
                      className={`flex items-center gap-2 px-4 py-1.5 rounded-full text-[10px] font-bold transition-all ${
                        activeTab === 'photos' ? 'bg-[#FBB034] text-black' : 'text-white/60 hover:text-white'
                      }`}
                    >
                      <ImageIcon className="h-3 w-3" />
                      PHOTOS
                    </button>
                    <button
                      onClick={() => setActiveTab('video')}
                      className={`flex items-center gap-2 px-4 py-1.5 rounded-full text-[10px] font-bold transition-all ${
                        activeTab === 'video' ? 'bg-[#FBB034] text-black' : 'text-white/60 hover:text-white'
                      }`}
                    >
                      <Play className="h-3 w-3" />
                      VIDEO
                    </button>
                  </div>
                )}
              </div>
            </div>

            {/* Gallery Thumbnails - Minimized and Clean */}
            <div className="flex gap-3 overflow-x-auto py-2 scrollbar-hide justify-center lg:justify-start">
              {product.gallery && product.gallery.map((img, index) => (
                <button
                  key={index}
                  onClick={() => {
                    scrollToImage(index);
                    setActiveTab('photos');
                  }}
                  className={`relative w-16 h-16 rounded-lg overflow-hidden border-2 transition-all flex-shrink-0 ${
                    activeTab === 'photos' && activeIndex === index
                      ? 'border-[#FBB034] ring-2 ring-[#FBB034]/20'
                      : 'border-white/5 hover:border-white/20'
                  }`}
                >
                  <img
                    src={img}
                    alt={`${product.name} thumbnail ${index + 1}`}
                    className="w-full h-full object-cover"
                  />
                </button>
              ))}
              
              {/* Video Thumbnail if present */}
              {product.video_url && (
                <button
                  onClick={() => setActiveTab('video')}
                  className={`relative w-16 h-16 rounded-lg overflow-hidden border-2 transition-all flex-shrink-0 bg-black/40 flex items-center justify-center ${
                    activeTab === 'video'
                      ? 'border-[#FBB034] ring-2 ring-[#FBB034]/20'
                      : 'border-white/5 hover:border-white/20'
                  }`}
                >
                  <div className="text-center">
                    <Play className="h-5 w-5 text-[#FBB034] mx-auto mb-0.5" />
                    <span className="text-[8px] font-bold text-white/60">VIDEO</span>
                  </div>
                </button>
              )}
            </div>
          </motion.div>

          {/* Right Column: Condensed Info */}
          <motion.div
            initial={{ opacity: 0, y: 20 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.6, delay: 0.2 }}
            className="w-full lg:w-[55%] space-y-8"
          >
            <div className="space-y-4">
              {/* Category & Rating Row */}
              <div className="flex items-center justify-between">
                <span className="px-3 py-1 rounded-full bg-[#FBB034]/10 border border-[#FBB034]/20 text-xs font-bold text-[#FBB034] uppercase tracking-wider">
                  {product.category_name}
                </span>
                <div className="flex items-center gap-2">
                  <div className="flex items-center gap-0.5">
                    {[...Array(5)].map((_, i) => (
                      <Star
                        key={i}
                        className={`h-4 w-4 ${i < Math.floor(product.rating_average || 0)
                          ? 'fill-[#FBB034] text-[#FBB034]'
                          : 'text-gray-700'
                          }`}
                      />
                    ))}
                  </div>
                  <span className="text-sm font-bold text-[#FBB034]">{(product.rating_average || 0).toFixed(1)}</span>
                </div>
              </div>

              {/* Product Name */}
              <h1 className="text-4xl font-extrabold tracking-tight leading-tight">
                {product.name}
              </h1>

              {/* Short Description - Professional and Catchy */}
              {product.description && (
                <div className="space-y-2">
                  <p className="text-lg text-muted-foreground leading-relaxed border-l-2 border-[#FBB034] pl-6 py-1">
                    {isDescriptionExpanded || product.description.length <= 150
                      ? product.description
                      : `${product.description.substring(0, 150)}...`}
                  </p>
                  {product.description.length > 150 && (
                    <button
                      onClick={() => setIsDescriptionExpanded(!isDescriptionExpanded)}
                      className="text-[#FBB034] hover:text-[#00b8d9] text-sm font-bold flex items-center gap-1 transition-colors pl-6"
                    >
                      {isDescriptionExpanded ? (
                        <>Read Less <ArrowLeft className="h-3 w-3 rotate-90" /></>
                      ) : (
                        <>Read More <ArrowLeft className="h-3 w-3 -rotate-90" /></>
                      )}
                    </button>
                  )}
                </div>
              )}
            </div>

            {/* Price & Purchase Section */}
            <div className="bg-white/5 rounded-2xl p-6 border border-white/10 space-y-6">
              <div className="flex items-baseline gap-2">
                <span className="text-4xl font-black text-[#FBB034]">
                  {formatPrice(product.price_usd || 0, product.price_tzs)}
                </span>
                {(product.original_price_usd || product.original_price_tzs) ? (
                  <span className="text-sm text-muted-foreground line-through opacity-50">
                    Was {formatPrice(product.original_price_usd || 0, product.original_price_tzs)}
                  </span>
                ) : null}
              </div>

              <div className="flex gap-3">
                <button 
                  onClick={handleAddToCart}
                  disabled={isAdded}
                  className={`flex-1 flex items-center justify-center gap-2 px-6 py-4 rounded-xl font-bold transition-all ${
                    isAdded 
                      ? 'bg-green-500/20 text-green-400 border border-green-500/30'
                      : 'bg-[#FBB034] text-[#0f111a] hover:bg-[#00b8d9] hover:shadow-[0_0_25px_rgba(241, 144, 52, 0.4)]'
                  }`}
                >
                  {isAdded ? (
                    <>
                      <CheckCircle className="h-5 w-5" />
                      Added to Cart
                    </>
                  ) : (
                    <>
                      <ShoppingCart className="h-5 w-5" />
                      Add to Cart
                    </>
                  )}
                </button>
                <button className="p-4 rounded-xl border border-white/10 hover:bg-white/5 hover:border-[#FBB034] transition-all group">
                  <Heart className="h-5 w-5 group-hover:fill-[#FBB034] group-hover:text-[#FBB034]" />
                </button>
              </div>

              {/* Share Section */}
              <div className="pt-4 border-t border-white/5">
                <p className="text-[10px] font-black uppercase tracking-widest text-muted-foreground mb-4 flex items-center gap-2">
                  <Share2 className="h-3 w-3" />
                  Share with friends
                </p>
                <div className="flex items-center gap-3">
                  <button 
                    onClick={() => handleShare('whatsapp')}
                    className="w-10 h-10 rounded-full bg-green-500/10 border border-green-500/20 flex items-center justify-center text-green-500 hover:bg-green-500 hover:text-white transition-all shadow-lg shadow-green-500/10"
                    title="Share on WhatsApp"
                  >
                    <MessageCircle className="h-5 w-5" />
                  </button>
                  <button 
                    onClick={() => handleShare('facebook')}
                    className="w-10 h-10 rounded-full bg-blue-600/10 border border-blue-600/20 flex items-center justify-center text-blue-600 hover:bg-blue-600 hover:text-white transition-all shadow-lg shadow-blue-600/10"
                    title="Share on Facebook"
                  >
                    <Facebook className="h-5 w-5" />
                  </button>
                  <button 
                    onClick={() => handleShare('twitter')}
                    className="w-10 h-10 rounded-full bg-sky-400/10 border border-sky-400/20 flex items-center justify-center text-sky-400 hover:bg-sky-400 hover:text-white transition-all shadow-lg shadow-sky-400/10"
                    title="Share on Twitter"
                  >
                    <Twitter className="h-5 w-5" />
                  </button>
                  <button 
                    onClick={() => handleShare('copy')}
                    className={`w-10 h-10 rounded-full flex items-center justify-center transition-all shadow-lg ${
                      isCopied 
                        ? 'bg-green-500 text-white' 
                        : 'bg-white/5 border border-white/10 text-white hover:bg-[#FBB034] hover:text-black hover:border-[#FBB034]'
                    }`}
                    title="Copy Link"
                  >
                    {isCopied ? <CheckCircle className="h-5 w-5" /> : <Copy className="h-5 w-5" />}
                  </button>
                </div>
              </div>

              {/* Security Badges */}
              <div className="grid grid-cols-2 gap-y-3 pt-2">
                <div className="flex items-center gap-2 text-xs text-muted-foreground">
                  <Shield className="h-4 w-4 text-[#FBB034]" />
                  Secure Transaction
                </div>
                <div className="flex items-center gap-2 text-xs text-muted-foreground">
                  <Download className="h-4 w-4 text-[#FBB034]" />
                  Instant Access
                </div>
              </div>
            </div>

            {/* Full Description / Overview - Highly Readable */}
            <div className="space-y-4">
              <h3 className="text-xl font-bold flex items-center gap-2">
                <div className="w-8 h-[2px] bg-[#FBB034]"></div>
                Product Overview
              </h3>
              <div className="prose prose-invert max-w-none text-muted-foreground leading-relaxed text-sm lg:text-base">
                {product.full_description ? (
                  <div className="space-y-4" dangerouslySetInnerHTML={{ __html: product.full_description }} />
                ) : (
                  <p className="italic text-muted-foreground/50">Detailed specifications are being prepared for this item.</p>
                )}
              </div>
            </div>
          </motion.div>
        </div>


        {/* Related Products */}
        {relatedProducts.length > 0 && (
          <section className="mt-16">
            <h2 className="text-3xl font-bold mb-8">
              <span className="bg-gradient-to-r from-[#FBB034] to-[#FBB034] bg-clip-text text-transparent">
                Related Products
              </span>
            </h2>
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
              {relatedProducts.map((relatedProduct: any) => (
                <Link
                  key={relatedProduct.id}
                  to={`/products/${relatedProduct.id}`}
                  className="group block"
                >
                  <div className="rounded-2xl border border-border bg-card overflow-hidden hover:border-[#FBB034]/40 transition-all hover:shadow-[0_0_40px_rgba(241, 144, 52, 0.2)]">
                    <div className="relative aspect-square overflow-hidden bg-secondary/30 dark:bg-secondary/15 flex items-center justify-center p-4 border-b border-border/50">
                      <img
                        src={relatedProduct.image_url}
                        alt={relatedProduct.name}
                        className="w-full h-full object-contain group-hover:scale-110 transition-transform duration-500 ease-out"
                      />
                    </div>
                    <div className="p-4">
                      <h3 className="font-bold mb-2 group-hover:text-[#FBB034] transition-colors line-clamp-1">
                        {relatedProduct.name}
                      </h3>
                      <div className="flex items-center justify-between">
                        <span className="text-lg font-bold text-[#FBB034]">
                          {formatPrice(relatedProduct.price_usd, relatedProduct.price_tzs)}
                        </span>
                        <div className="flex items-center gap-1">
                          <Star className="h-4 w-4 fill-[#fbbf24] text-[#fbbf24]" />
                          <span className="text-sm">{(relatedProduct.rating_average || 0).toFixed(1)}</span>
                        </div>
                      </div>
                    </div>
                  </div>
                </Link>
              ))}
            </div>
          </section>
        )}
      </div>
    </div>
  );
}