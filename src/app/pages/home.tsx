import { Link } from 'react-router';
import { ArrowRight, Star, Shield, Truck, Headphones, Award, Zap, CheckCircle, ChevronLeft, ChevronRight } from 'lucide-react';
import { motion } from 'motion/react';
import { useLanguage } from '../context/language-context';
import { useCurrency } from '../context/currency-context';
import { CategoryShowcase } from '../components/category-showcase';
import { HeroSection } from '../components/hero-section';
import { VideoSection } from '../components/video-section';
import { useApi } from '../hooks/useApi';
import api, { Product } from '../services/api';
import { useState } from 'react';
import { ProductCard } from '../components/product-card';

export function Home() {
  const { t } = useLanguage();
  const { formatPrice } = useCurrency();

  // Pagination state
  const [currentPage, setCurrentPage] = useState(1);
  const productsPerPage = 4;

  // Fetch featured products from API
  const { data: productsData, loading, error } = useApi(
    () => api.products.getFeatured(100), // Fetch more to enable pagination
    []
  );

  const allProducts = productsData?.data || [];

  // Calculate pagination
  const totalPages = Math.ceil(allProducts.length / productsPerPage);
  const startIndex = (currentPage - 1) * productsPerPage;
  const endIndex = startIndex + productsPerPage;
  const currentProducts = allProducts.slice(startIndex, endIndex);

  // Pagination handlers
  const goToNextPage = () => {
    if (currentPage < totalPages) {
      setCurrentPage(currentPage + 1);
      window.scrollTo({ top: 600, behavior: 'smooth' });
    }
  };

  const goToPreviousPage = () => {
    if (currentPage > 1) {
      setCurrentPage(currentPage - 1);
      window.scrollTo({ top: 600, behavior: 'smooth' });
    }
  };

  return (
    <div>
      {/* Hero Section */}
      <HeroSection />

      {/* Categories Section */}
      <CategoryShowcase />

      {/* Featured Products Section */}
      <section className="py-20 bg-gradient-to-b from-transparent via-card/20 to-transparent">
        <div className="container mx-auto px-4">
          <div className="flex items-center justify-between mb-12">
            <motion.div
              initial={{ opacity: 0, x: -20 }}
              whileInView={{ opacity: 1, x: 0 }}
              transition={{ duration: 0.6 }}
              viewport={{ once: true }}
            >
              <h2 className="text-4xl font-bold mb-4">
                <span className="bg-gradient-to-r from-[#FBB034] via-[#FBB034] to-[#FBB034] bg-clip-text text-transparent">
                  Featured Products
                </span>
              </h2>
              <p className="text-muted-foreground">
                Premium digital products for your studio
              </p>
            </motion.div>
            <Link
              to="/products"
              className="hidden md:inline-flex items-center gap-2 text-[#FBB034] hover:gap-3 transition-all hover:text-[#FBB034]"
            >
              {t('common.browseAll')}
              <ArrowRight className="h-5 w-5" />
            </Link>
          </div>

          {loading && (
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
              {[...Array(4)].map((_, i) => (
                <div key={i} className="rounded-2xl border border-white/10 bg-card overflow-hidden animate-pulse">
                  <div className="aspect-square bg-secondary" />
                  <div className="p-6 space-y-3">
                    <div className="h-4 bg-secondary rounded w-3/4" />
                    <div className="h-6 bg-secondary rounded w-1/2" />
                    <div className="h-4 bg-secondary rounded w-full" />
                  </div>
                </div>
              ))}
            </div>
          )}

          {error && (
            <div className="text-center py-12">
              <p className="text-red-500">Failed to load products. Please try again later.</p>
            </div>
          )}

          {!loading && !error && (
            <>
              <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                {currentProducts.map((product: Product, index: number) => (
                  <ProductCard key={product.id} product={product} index={index} />
                ))}
              </div>

              {/* Pagination Controls */}
              {totalPages > 1 && (
                <div className="flex items-center justify-center gap-4 mt-12">
                  <button
                    onClick={goToPreviousPage}
                    disabled={currentPage === 1}
                    className="flex items-center gap-2 px-6 py-3 rounded-lg bg-card border border-white/10 hover:border-[#FBB034] transition-all disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:border-white/10"
                  >
                    <ChevronLeft className="h-5 w-5" />
                    <span className="font-medium">Previous</span>
                  </button>

                  <div className="flex items-center gap-2">
                    <span className="text-muted-foreground">Page</span>
                    <span className="font-bold text-[#FBB034]">{currentPage}</span>
                    <span className="text-muted-foreground">of</span>
                    <span className="font-bold">{totalPages}</span>
                  </div>

                  <button
                    onClick={goToNextPage}
                    disabled={currentPage === totalPages}
                    className="flex items-center gap-2 px-6 py-3 rounded-lg bg-card border border-white/10 hover:border-[#FBB034] transition-all disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:border-white/10"
                  >
                    <span className="font-medium">Next</span>
                    <ChevronRight className="h-5 w-5" />
                  </button>
                </div>
              )}
            </>
          )}

          <div className="mt-8 text-center md:hidden">
            <Link
              to="/products"
              className="inline-flex items-center gap-2 text-[#FBB034] hover:gap-3 transition-all hover:text-[#FBB034]"
            >
              {t('common.browseAll')}
              <ArrowRight className="h-5 w-5" />
            </Link>
          </div>
        </div>
      </section>

      {/* Video Section */}
      <VideoSection />

      {/* Why Choose Us Section */}
      <section className="py-20 bg-gradient-to-b from-transparent via-card/30 to-transparent">
        <div className="container mx-auto px-4">
          <motion.div
            initial={{ opacity: 0, y: 20 }}
            whileInView={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.6 }}
            viewport={{ once: true }}
            className="text-center mb-16"
          >
            <h2 className="text-4xl md:text-5xl font-bold mb-4">
              <span className="bg-gradient-to-r from-[#FBB034] via-[#FBB034] to-[#FBB034] bg-clip-text text-transparent">
                {t('home.whyChooseUs.title')}
              </span>
            </h2>
            <p className="text-xl text-muted-foreground max-w-2xl mx-auto">
              {t('home.whyChooseUs.subtitle')}
            </p>
          </motion.div>

          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            {[
              {
                icon: Shield,
                title: t('home.whyChooseUs.authenticity'),
                description: t('home.whyChooseUs.authenticityDesc'),
                color: '#FBB034',
              },
              {
                icon: Truck,
                title: t('home.whyChooseUs.fastShipping'),
                description: t('home.whyChooseUs.fastShippingDesc'),
                color: '#FBB034',
              },
              {
                icon: Headphones,
                title: t('home.whyChooseUs.support'),
                description: t('home.whyChooseUs.supportDesc'),
                color: '#FBB034',
              },
              {
                icon: Award,
                title: t('home.whyChooseUs.warranty'),
                description: t('home.whyChooseUs.warrantyDesc'),
                color: '#FBB034',
              },
              {
                icon: Zap,
                title: t('home.whyChooseUs.bestPrice'),
                description: t('home.whyChooseUs.bestPriceDesc'),
                color: '#fbbf24',
              },
              {
                icon: CheckCircle,
                title: t('home.whyChooseUs.quality'),
                description: t('home.whyChooseUs.qualityDesc'),
                color: '#ec4899',
              },
            ].map((feature, index) => (
              <motion.div
                key={index}
                initial={{ opacity: 0, y: 20 }}
                whileInView={{ opacity: 1, y: 0 }}
                transition={{ duration: 0.4, delay: index * 0.1 }}
                viewport={{ once: true }}
                className="group relative p-6 rounded-2xl border border-white/10 bg-card/50 hover:bg-card transition-all hover:border-white/20 hover:shadow-[0_0_30px_rgba(255,255,255,0.1)]"
              >
                <div
                  className="w-14 h-14 rounded-xl mb-4 flex items-center justify-center bg-gradient-to-br from-white/10 to-transparent border border-white/20 group-hover:scale-110 transition-transform"
                  style={{
                    boxShadow: `0 0 20px ${feature.color}40`,
                  }}
                >
                  <feature.icon className="h-7 w-7" style={{ color: feature.color }} />
                </div>
                <h3 className="text-xl font-bold mb-2" style={{ color: feature.color }}>
                  {feature.title}
                </h3>
                <p className="text-muted-foreground text-sm leading-relaxed">
                  {feature.description}
                </p>
              </motion.div>
            ))}
          </div>
        </div>
      </section>

      {/* Start Your Journey Section */}
      <section className="relative py-24 overflow-hidden">
        <div className="absolute inset-0">
          <div className="absolute inset-0 bg-gradient-to-r from-[#FBB034]/20 via-[#FBB034]/20 to-[#FBB034]/20" />
        </div>
        <div className="relative container mx-auto px-4 text-center">
          <motion.div
            initial={{ opacity: 0, y: 20 }}
            whileInView={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.6 }}
            viewport={{ once: true }}
          >
            <h2 className="text-4xl md:text-5xl font-bold mb-6">
              {t('about.joinCommunity')}
            </h2>
            <p className="text-xl text-muted-foreground mb-8 max-w-2xl mx-auto">
              {t('about.communityText')}
            </p>
            <Link
              to="/products"
              className="inline-flex items-center gap-2 px-8 py-4 bg-gradient-to-r from-[#FBB034] to-[#FBB03400] text-background rounded-lg transition-all hover:shadow-[0_0_30px_rgba(241, 144, 52, 0.6)] hover:from-[#FBB034] hover:to-[#e65a2f] font-bold"
            >
              {t('about.startSelling')}
              <ArrowRight className="h-5 w-5" />
            </Link>
          </motion.div>
        </div>
      </section>
    </div>
  );
}