import { Link } from 'react-router';
import { ArrowRight, Star, Loader2 } from 'lucide-react';
import { motion } from 'motion/react';
import { useLanguage } from '../context/language-context';
import { useCurrency } from '../context/currency-context';
import { useSettings } from '../context/settings-context';
import { useApi } from '../hooks/useApi';
import api, { Product } from '../services/api';

export function HeroSection() {
  const { t } = useLanguage();
  const { formatPrice } = useCurrency();
  const { settings } = useSettings();

  const { data: featuredData, loading } = useApi(
    () => api.products.getFeatured(3),
    []
  );

  const heroProducts = featuredData?.data || [];

  return (
    <section className="relative overflow-hidden min-h-[95vh] flex items-center bg-gradient-to-br from-background via-secondary/30 dark:via-[#0d0d12] to-background">
      {/* Animated Equalizer Bars Background */}
      <div className="absolute inset-0 flex items-end justify-center gap-1 px-4 opacity-20">
        {Array.from({ length: 80 }).map((_, i) => {
          const colors = ['#FBB034', '#ff8000', '#ee7d32', '#ff6b35'];
          const color = colors[i % colors.length];
          const delay = i * 0.05;

          return (
            <motion.div
              key={i}
              className="w-2 rounded-t-full"
              style={{ backgroundColor: color }}
              animate={{
                height: ['20%', `${Math.random() * 80 + 20}%`, '20%'],
              }}
              transition={{
                duration: 1.5 + Math.random(),
                repeat: Infinity,
                delay: delay,
                ease: "easeInOut",
              }}
            />
          );
        })}
      </div>

      {/* Gradient Overlays */}
      <div className="absolute inset-0 bg-gradient-to-b from-transparent via-background/50 to-background" />
      <div className="absolute inset-0 bg-gradient-to-r from-background/80 via-transparent to-background/80" />

      {/* Content */}
      <div className="relative container mx-auto px-4 py-20">
        <div className="grid lg:grid-cols-2 gap-12 items-center">
          {/* Left Content */}
          <motion.div
            initial={{ opacity: 0, y: 30 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.8 }}
            className="space-y-8"
          >
            {/* Badge */}
            <motion.div
              className="inline-flex items-center gap-2 px-4 py-2 rounded-full glass-card"
              animate={{
                boxShadow: [
                  '0 0 20px rgba(241, 144, 52, 0.3)',
                  '0 0 40px rgba(241, 144, 52, 0.5)',
                  '0 0 20px rgba(241, 144, 52, 0.3)',
                ]
              }}
              transition={{ duration: 2, repeat: Infinity }}
            >
              <div className="w-2 h-2 rounded-full bg-[#FBB034] animate-pulse" />
              <span className="text-sm font-bold text-[#FBB034]">{settings?.site_name || t('home.badge')}</span>
            </motion.div>

            {/* Main Headline */}
            <div>
              <h1 className="text-5xl md:text-6xl lg:text-7xl font-bold mb-6 leading-tight">
                <motion.span
                  className="block bg-gradient-to-r from-[#FBB034] via-foreground to-[#FBB034] bg-clip-text text-transparent"
                  animate={{
                    backgroundPosition: ['200% 0', '-200% 0'],
                  }}
                  transition={{ 
                    duration: 4, 
                    repeat: Infinity,
                    ease: "linear"
                  }}
                  style={{ backgroundSize: '200% auto' }}
                >
                  {t('home.heroTitle1')}
                </motion.span>
                <span className="block mt-2">
                  {t('home.heroTitle2')}
                </span>
              </h1>

              <p className="text-xl text-muted-foreground max-w-xl">
                {settings?.site_description || t('home.heroDescription')}
              </p>
            </div>

            {/* Stats Row */}
            <div className="grid grid-cols-3 gap-4">
              {[
                { label: 'Products', value: '500+', color: '#FBB034' },
                { label: 'Customers', value: '10K+', color: '#ff6b35' },
                { label: 'Reviews', value: '4.8★', color: '#FBB034' },
              ].map((stat, i) => (
                <motion.div
                  key={i}
                  initial={{ opacity: 0, scale: 0.8 }}
                  animate={{ opacity: 1, scale: 1 }}
                  transition={{ delay: 0.3 + i * 0.1 }}
                  className="text-center p-3 rounded-lg glass-card"
                >
                  <div className="text-2xl font-bold" style={{ color: stat.color }}>
                    {stat.value}
                  </div>
                  <div className="text-xs text-muted-foreground uppercase tracking-wide">
                    {stat.label}
                  </div>
                </motion.div>
              ))}
            </div>

            {/* CTAs */}
            <div className="flex flex-col sm:flex-row gap-4">
              <Link
                to="/products"
                className="group inline-flex items-center justify-center gap-2 px-8 py-4 bg-gradient-to-r from-[#FBB034] to-[#FBB034] text-background rounded-lg hover:shadow-[0_0_40px_rgba(0,217,255,0.6)] transition-all relative overflow-hidden font-bold"
              >
                <span className="relative z-10">{t('home.browseProducts')}</span>
                <ArrowRight className="h-5 w-5 relative z-10 group-hover:translate-x-1 transition-transform" />
                <div className="absolute inset-0 bg-gradient-to-r from-[#FBB034] to-[#FBB034] opacity-0 group-hover:opacity-100 transition-opacity" />
              </Link>
              <Link
                to="/about"
                className="inline-flex items-center justify-center gap-2 px-8 py-4 border border-[#FBB034]/30 text-foreground rounded-lg hover:bg-[#FBB034]/10 hover:border-[#FBB034]/50 transition-all backdrop-blur-sm"
              >
                {t('common.learnMore')}
              </Link>
            </div>
          </motion.div>

          {/* Right Side - Product Showcase */}
          <div className="relative hidden lg:block min-h-[400px]">
            {loading ? (
              <div className="absolute inset-0 flex items-center justify-center glass-card rounded-2xl">
                <Loader2 className="h-10 w-10 animate-spin text-[#FBB034]" />
              </div>
            ) : heroProducts.length > 0 ? (
              <div className="grid grid-cols-2 gap-6">
                {/* Large Featured Product */}
                <motion.div
                  initial={{ opacity: 0, y: 20 }}
                  animate={{ opacity: 1, y: 0 }}
                  transition={{ delay: 0.2 }}
                  className="col-span-2"
                >
                  <Link to={`/products/${heroProducts[0].id}`}>
                    <div className="group relative rounded-2xl overflow-hidden glass-card hover:border-[#FBB034]/40 transition-all">
                      <div className="relative aspect-[16/9] bg-secondary overflow-hidden">
                        <img
                          src={heroProducts[0].image_url}
                          alt={heroProducts[0].name}
                          className="w-full h-full object-cover group-hover:scale-110 transition-transform duration-700"
                        />
                        <div className="absolute inset-0 bg-gradient-to-t from-background via-background/40 to-transparent opacity-60 group-hover:opacity-80 transition-opacity" />

                        {/* Product Info Overlay */}
                        <div className="absolute bottom-0 left-0 right-0 p-6">
                          <div className="flex items-end justify-between">
                            <div>
                              <h3 className="text-2xl font-bold text-white mb-1">
                                {heroProducts[0].name}
                              </h3>
                              <p className="text-sm text-white/80 line-clamp-1">
                                {heroProducts[0].description}
                              </p>
                            </div>
                            <div className="text-right">
                              <div className="text-3xl font-bold text-[#FBB034]">
                                {formatPrice(heroProducts[0].price_usd)}
                              </div>
                              <div className="flex items-center gap-1 justify-end mt-1">
                                <Star className="h-4 w-4 text-[#FBB034] fill-[#FBB034]" />
                                <span className="text-sm text-white">{Number(heroProducts[0].rating_average || 0).toFixed(1)}</span>
                              </div>
                            </div>
                          </div>
                        </div>

                        {/* Floating Badge */}
                        <div className="absolute top-4 right-4 px-3 py-1 rounded-full bg-[#FBB034] text-background text-xs font-bold">
                          FEATURED
                        </div>
                      </div>
                    </div>
                  </Link>
                </motion.div>

                {/* Two Smaller Products */}
                {heroProducts.slice(1, 3).map((product, i) => (
                  <motion.div
                    key={product.id}
                    initial={{ opacity: 0, y: 20 }}
                    animate={{ opacity: 1, y: 0 }}
                    transition={{ delay: 0.4 + i * 0.1 }}
                  >
                    <Link to={`/products/${product.id}`}>
                      <div className="group relative rounded-2xl overflow-hidden glass-card hover:border-[#ff6b35]/40 transition-all h-full">
                        <div className="relative aspect-square bg-secondary overflow-hidden">
                          <img
                            src={product.image_url}
                            alt={product.name}
                            className="w-full h-full object-cover group-hover:scale-110 transition-transform duration-700"
                          />
                          <div className="absolute inset-0 bg-gradient-to-t from-background via-background/40 to-transparent opacity-60 group-hover:opacity-80 transition-opacity" />

                          <div className="absolute bottom-0 left-0 right-0 p-4">
                            <h3 className="font-bold text-white mb-1 line-clamp-1">
                              {product.name}
                            </h3>
                            <div className="flex items-center justify-between">
                              <div className="text-xl font-bold text-[#ff6b35]">
                                {formatPrice(product.price_usd)}
                              </div>
                              <div className="flex items-center gap-1">
                                <Star className="h-3 w-3 text-[#FBB034] fill-[#FBB034]" />
                                <span className="text-xs text-white">{Number(product.rating_average || 0).toFixed(1)}</span>
                              </div>
                            </div>
                          </div>
                        </div>
                      </div>
                    </Link>
                  </motion.div>
                ))}
              </div>
            ) : null}

            {/* Floating Elements */}
            <motion.div
              className="absolute -top-10 -right-10 w-40 h-40 rounded-full bg-[#FBB034]/20 blur-3xl"
              animate={{
                scale: [1, 1.2, 1],
                opacity: [0.3, 0.5, 0.3],
              }}
              transition={{ duration: 4, repeat: Infinity }}
            />
            <motion.div
              className="absolute -bottom-10 -left-10 w-40 h-40 rounded-full bg-[#ff6b35]/20 blur-3xl"
              animate={{
                scale: [1.2, 1, 1.2],
                opacity: [0.3, 0.5, 0.3],
              }}
              transition={{ duration: 4, repeat: Infinity, delay: 2 }}
            />
          </div>
        </div>
      </div>

      {/* Scroll Indicator */}
      <motion.div
        className="absolute bottom-8 left-1/2 -translate-x-1/2"
        animate={{ y: [0, 10, 0] }}
        transition={{ duration: 2, repeat: Infinity }}
      >
        <div className="flex flex-col items-center gap-2 text-muted-foreground">
          <span className="text-xs uppercase tracking-wider">Scroll</span>
          <div className="w-6 h-10 border-2 border-[#FBB034]/30 rounded-full flex items-start justify-center p-2">
            <motion.div
              className="w-1.5 h-1.5 bg-[#FBB034] rounded-full"
              animate={{ y: [0, 12, 0] }}
              transition={{ duration: 2, repeat: Infinity }}
            />
          </div>
        </div>
      </motion.div>
    </section>
  );
}
