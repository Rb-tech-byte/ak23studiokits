import { useState, useEffect } from 'react';
import { Link } from 'react-router';
import { motion } from 'motion/react';
import { Package, ArrowRight, Tag, Loader2 } from 'lucide-react';
import api, { Bundle } from '../services/api';
import { useLanguage } from '../context/language-context';
import { useCurrency } from '../context/currency-context';

export function Bundles() {
  const { t } = useLanguage();
  const { formatPrice } = useCurrency();
  const [selectedCategory, setSelectedCategory] = useState<string>('all');
  const [bundles, setBundles] = useState<Bundle[]>([]);
  const [loading, setLoading] = useState(true);

  const categories = [
    { id: 'all', label: t('bundles.categories.all') },
    { id: 'complete', label: t('bundles.categories.complete') },
    { id: 'starter', label: t('bundles.categories.starter') },
    { id: 'podcast', label: t('bundles.categories.podcast') },
    { id: 'dj', label: t('bundles.categories.dj') },
    { id: 'voiceover', label: t('bundles.categories.voiceover') },
    { id: 'recording', label: t('bundles.categories.recording') },
    { id: 'production', label: t('bundles.categories.production') },
  ];

  useEffect(() => {
    const fetchBundles = async () => {
      setLoading(true);
      try {
        const response = await api.bundles.getAll({
          category: selectedCategory === 'all' ? undefined : selectedCategory
        });
        if (response.success) {
          setBundles(response.data);
        }
      } catch (error) {
        console.error('Failed to fetch bundles:', error);
      } finally {
        setLoading(false);
      }
    };
    fetchBundles();
  }, [selectedCategory]);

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

  return (
    <div className="min-h-screen py-20">
      <div className="container mx-auto px-4">
        {/* Header */}
        <motion.div
          initial={{ opacity: 0, y: 20 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.6 }}
          className="text-center mb-16"
        >
          <div className="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-[#FBB034]/10 border border-[#FBB034]/20 mb-6">
            <Package className="h-4 w-4 text-[#FBB034]" />
            <span className="text-sm text-[#FBB034] font-medium">{t('bundles.allBundles')}</span>
          </div>
          <h1 className="text-5xl md:text-6xl font-bold mb-6">
            <span className="bg-gradient-to-r from-[#FBB034] via-[#FBB034] to-[#FBB034] bg-clip-text text-transparent">
              {t('bundles.title')}
            </span>
          </h1>
          <p className="text-xl text-muted-foreground max-w-2xl mx-auto">
            {t('bundles.subtitle')}
          </p>
        </motion.div>

        {/* Category Filter */}
        <motion.div
          initial={{ opacity: 0, y: 20 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.6, delay: 0.1 }}
          className="mb-12"
        >
          <div className="flex flex-wrap gap-3 justify-center">
            {categories.map((category) => (
              <button
                key={category.id}
                onClick={() => setSelectedCategory(category.id)}
                className={`px-6 py-3 rounded-lg font-medium transition-all ${selectedCategory === category.id
                  ? 'bg-[#FBB034] text-background shadow-[0_0_20px_rgba(241, 144, 52, 0.4)]'
                  : 'bg-card border border-white/10 text-muted-foreground hover:border-[#FBB034]/30 hover:text-foreground'
                  }`}
              >
                {category.label}
              </button>
            ))}
          </div>
        </motion.div>

        {/* Bundles Grid */}
        {loading ? (
          <div className="flex flex-col items-center justify-center py-20">
            <Loader2 className="h-12 w-12 text-[#FBB034] animate-spin mb-4" />
            <p className="text-muted-foreground">Loading bundles...</p>
          </div>
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
            {bundles.map((bundle, index) => {
              const accentColor = getCategoryColor(bundle.category);
              const savings = (bundle.original_price || 0) - (bundle.bundle_price || 0);

              return (
                <motion.div
                  key={bundle.id}
                  initial={{ opacity: 0, y: 20 }}
                  animate={{ opacity: 1, y: 0 }}
                  transition={{ duration: 0.4, delay: index * 0.1 }}
                  className="group"
                >
                  <Link to={`/bundles/${bundle.id}`}>
                    <div className="rounded-2xl border border-white/10 bg-card overflow-hidden hover:border-white/20 transition-all hover:shadow-[0_0_30px_rgba(255,255,255,0.1)] h-full flex flex-col">
                      {/* Image */}
                      <div className="relative aspect-video overflow-hidden bg-secondary">
                        <img
                          src={bundle.image_url}
                          alt={bundle.name}
                          className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                        />
                        <div className="absolute inset-0 bg-gradient-to-t from-background via-background/50 to-transparent" />

                        {/* Discount Badge */}
                        <div
                          className="absolute top-4 right-4 px-4 py-2 rounded-lg font-bold text-background flex items-center gap-2"
                          style={{ backgroundColor: accentColor }}
                        >
                          <Tag className="h-4 w-4" />
                          {t('bundles.save')} {bundle.discount_percentage}%
                        </div>

                        {/* Products Count */}
                        <div className="absolute bottom-4 left-4 px-3 py-1 rounded-lg bg-background/80 backdrop-blur-sm border border-white/20">
                          <span className="text-sm font-medium">
                            {bundle.products?.length || 0} {t('bundles.productsInBundle')}
                          </span>
                        </div>
                      </div>

                      {/* Content */}
                      <div className="p-6 flex-1 flex flex-col">
                        <h3 className="text-2xl font-bold mb-2 group-hover:text-[#FBB034] transition-colors">
                          {bundle.name}
                        </h3>
                        <p className="text-muted-foreground mb-4 line-clamp-2 flex-1">
                          {bundle.description}
                        </p>

                         {/* Pricing */}
                         <div className="mb-4">
                           <div className="flex items-center gap-2 mb-1">
                             <span className="text-sm text-muted-foreground line-through">
                               {formatPrice(bundle.original_price, bundle.original_price_tzs)}
                             </span>
                             <span
                               className="text-xs font-bold px-2 py-1 rounded"
                               style={{
                                 backgroundColor: `${accentColor}20`,
                                 color: accentColor,
                               }}
                             >
                               -{formatPrice(savings, bundle.original_price_tzs && bundle.bundle_price_tzs ? bundle.original_price_tzs - bundle.bundle_price_tzs : undefined)}
                             </span>
                           </div>
                           <div className="text-3xl font-bold" style={{ color: accentColor }}>
                             {formatPrice(bundle.bundle_price, bundle.bundle_price_tzs)}
                           </div>
                         </div>

                        {/* CTA */}
                        <div
                          className="w-full py-3 px-4 rounded-lg font-medium flex items-center justify-center gap-2 transition-all group-hover:gap-3"
                          style={{
                            backgroundColor: `${accentColor}15`,
                            color: accentColor,
                          }}
                        >
                          {t('common.viewDetails')}
                          <ArrowRight className="h-4 w-4" />
                        </div>
                      </div>
                    </div>
                  </Link>
                </motion.div>
              );
            })}
          </div>
        )}

        {/* Empty State */}
        {!loading && bundles.length === 0 && (
          <div className="text-center py-20">
            <Package className="h-16 w-16 mx-auto mb-4 text-muted-foreground" />
            <h3 className="text-xl font-bold mb-2">No bundles found</h3>
            <p className="text-muted-foreground">Try selecting a different category</p>
          </div>
        )}
      </div>
    </div>
  );
}
