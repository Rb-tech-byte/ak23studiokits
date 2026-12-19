import { Link } from 'react-router';
import { ArrowRight, Mic, Monitor, Headphones, Usb, Guitar, Music, Sofa, Cable, Volume2, Package, Loader2 } from 'lucide-react';
import { motion, AnimatePresence } from 'motion/react';
import { useState } from 'react';
import { useLanguage } from '../context/language-context';
import { useApi } from '../hooks/useApi';
import api from '../services/api';

export function CategoryShowcase() {
  const { t } = useLanguage();
  const [hoveredCategory, setHoveredCategory] = useState<string | null>(null);

  const { data: categoriesData, loading, error } = useApi(
    () => api.categories.getAll(),
    []
  );

  const getAutoIcon = (category: any) => {
    const str = `${category.id || ''} ${category.name || ''} ${category.slug || ''}`.toLowerCase();
    if (str.includes('mic')) return Mic;
    if (str.includes('speaker') || str.includes('spika') || str.includes('monitor')) return Monitor;
    if (str.includes('headphone')) return Headphones;
    if (str.includes('interface') || str.includes('usb')) return Usb;
    if (str.includes('instrument') || str.includes('vyombo') || str.includes('guitar')) return Guitar;
    if (str.includes('controller') || str.includes('midi') || str.includes('music')) return Music;
    if (str.includes('acoustic') || str.includes('matibabu') || str.includes('sauti')) return Volume2;
    if (str.includes('furniture') || str.includes('samani') || str.includes('desk')) return Sofa;
    if (str.includes('cable') || str.includes('nyaya') || str.includes('accessor')) return Cable;
    return Package;
  };

  const categoryColors: Record<string, string> = {
    microphones: '#FBB034',
    speakers: '#FBB034',
    headphones: '#ec4899',
    'audio-interfaces': '#22d3ee',
    acoustics: '#10b981',
    instruments: '#8b5cf6',
    'midi-controllers': '#FBB034',
    'studio-furniture': '#14b8a6',
    'cables-accessories': '#ef4444',
    others: '#6366f1',
  };

  const categories = categoriesData?.data || [];

  if (loading) {
    return (
      <div className="flex justify-center py-20">
        <Loader2 className="animate-spin h-10 w-10 text-[#FBB034]" />
      </div>
    );
  }

  if (error || categories.length === 0) return null;

  return (
    <section className="py-20 bg-gradient-to-b from-transparent to-card/30">
      <div className="container mx-auto px-4">
        <div className="text-center mb-12">
          <h2 className="text-4xl font-bold mb-4">{t('home.categories')}</h2>
          <p className="text-muted-foreground">{t('products.subtitle')}</p>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-6">
          {categories.map((category: any, index: number) => {
            const Icon = getAutoIcon(category);
            const color = categoryColors[category.id] || '#FBB034';
            const count = category.products_count + '+';
            const isHovered = hoveredCategory === category.id;

            return (
              <motion.div
                key={category.id}
                initial={{ opacity: 0, y: 20 }}
                whileInView={{ opacity: 1, y: 0 }}
                transition={{ duration: 0.4, delay: index * 0.1 }}
                viewport={{ once: true }}
                onMouseEnter={() => setHoveredCategory(category.id)}
                onMouseLeave={() => setHoveredCategory(null)}
                className="relative"
              >
                <Link
                  to={`/products?category=${category.id}`}
                  className="group block p-6 rounded-2xl border border-[#FBB034]/20 bg-card/50 hover:bg-card hover:border-[#FBB034]/40 transition-all hover:shadow-[0_0_30px_rgba(241, 144, 52, 0.2)] h-full"
                >
                  <div
                    className="w-14 h-14 rounded-xl mb-4 flex items-center justify-center bg-gradient-to-br from-[#FBB034]/20 to-transparent border border-[#FBB034]/30 group-hover:scale-110 transition-transform"
                    style={{
                      boxShadow: `0 0 20px ${color}40`,
                    }}
                  >
                    <Icon className="h-7 w-7" style={{ color }} />
                  </div>
                  <h3 className="text-xl font-bold mb-2">
                    {category.name}
                  </h3>
                  <p className="text-muted-foreground text-sm mb-4">
                    {count} {t('home.stats.products').toLowerCase()}
                  </p>
                  <div className="flex items-center gap-2 text-sm" style={{ color }}>
                    {t('common.browseAll')}
                    <ArrowRight className="h-4 w-4 group-hover:translate-x-1 transition-transform" />
                  </div>
                </Link>

                {/* Subcategory Dropdown on Hover */}
                {isHovered && category.subcategories && category.subcategories.length > 0 && (
                  <motion.div
                    initial={{ opacity: 0, y: -10 }}
                    animate={{ opacity: 1, y: 0 }}
                    exit={{ opacity: 0, y: -10 }}
                    className="absolute top-full left-0 right-0 mt-2 z-50 bg-card border border-[#FBB034]/30 rounded-xl p-4 shadow-[0_0_30px_rgba(241, 144, 52, 0.3)] backdrop-blur-sm"
                  >
                    <p className="text-xs text-muted-foreground mb-2 uppercase tracking-wider">
                      {t('products.subcategory')}
                    </p>
                    <div className="space-y-1">
                      {category.subcategories.map((subcat: any) => (
                        <Link
                          key={subcat.id}
                          to={`/products?category=${category.id}&subcategory=${subcat.id}`}
                          className="block px-3 py-2 text-sm rounded-lg hover:bg-[#FBB034]/10 transition-colors"
                          style={{ color }}
                          onClick={(e) => e.stopPropagation()}
                        >
                          <span className="hover:underline">
                            {subcat.name}
                          </span>
                        </Link>
                      ))}
                    </div>
                  </motion.div>
                )}
              </motion.div>
            );
          })}
        </div>
      </div>
    </section>
  );
}