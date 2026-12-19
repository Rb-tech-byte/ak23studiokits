import { Link } from 'react-router';
import { Star, Sparkles } from 'lucide-react';
import { Product } from '../types/product';
import { useCart } from '../context/cart-context';
import { useLanguage } from '../context/language-context';
import { useCurrency } from '../context/currency-context';
import { motion } from 'motion/react';

interface ProductCardProps {
  product: Product;
  index?: number;
}

export function ProductCard({ product, index = 0 }: ProductCardProps) {
  const { addToCart } = useCart();
  const { t } = useLanguage();
  const { formatPrice } = useCurrency();

  return (
    <motion.div
      initial={{ opacity: 0, y: 20 }}
      whileInView={{ opacity: 1, y: 0 }}
      transition={{ duration: 0.4, delay: index * 0.1 }}
      viewport={{ once: true }}
      className="group"
    >
      <div className="rounded-2xl border border-border bg-card overflow-hidden hover:border-[#FBB034]/50 transition-all duration-300 hover:shadow-[0_0_30px_rgba(251,176,52,0.2)] flex flex-col h-full">
        <Link to={`/products/${product.id}`} className="block overflow-hidden">
          <div className="relative aspect-square w-full overflow-hidden bg-secondary/30 dark:bg-secondary/15 flex items-center justify-center p-4 border-b border-border/50">
            {/* Primary Product Image with Smooth Enlarge / Zoom on Hover */}
            <img
              src={product.image_url || '/assets/images/placeholder.png'}
              alt={product.name}
              className="w-full h-full object-contain transition-transform duration-500 ease-out group-hover:scale-110"
              loading="lazy"
            />

            {/* Subtle Quick View / Category Badge if available */}
            {product.category_name && (
              <div className="absolute top-2.5 left-2.5 px-2 py-0.5 rounded-md bg-black/60 backdrop-blur-md text-[10px] font-bold text-white uppercase tracking-wider opacity-0 group-hover:opacity-100 transition-opacity duration-300 pointer-events-none">
                {product.category_name}
              </div>
            )}
          </div>
        </Link>
        <div className="p-4">
          <div className="flex items-start justify-between mb-2">
            <Link to={`/products/${product.id}`}>
              <h3 className="font-bold group-hover:text-[#FBB034] transition-colors">
                {product.name}
              </h3>
            </Link>
          </div>
          <p className="text-sm text-muted-foreground mb-1 line-clamp-2">
            {product.description}
          </p>
          <Link to={`/products/${product.id}`} className="inline-block text-[10px] font-bold text-[#FBB034] uppercase tracking-widest mb-3 hover:underline">
            Read More
          </Link>
          <div className="flex items-center gap-2 mb-3">
            <Star className="h-4 w-4 text-[#FBB034] fill-[#FBB034]" />
            <span className="text-sm font-bold">{product.rating_average}</span>
            <span className="text-sm text-muted-foreground">
              ({product.reviews_count})
            </span>
          </div>
          <div className="flex items-center justify-between">
            <span className="text-2xl font-bold text-[#FBB034]">
              {formatPrice(product.price_usd || product.price, product.price_tzs)}
            </span>
            <button
              onClick={() => addToCart(product as any)}
              className="px-4 py-2 bg-[#FBB034]/10 text-[#FBB034] rounded-lg hover:bg-[#FBB034] hover:text-black font-semibold transition-all text-sm"
            >
              {t('common.addToCart')}
            </button>
          </div>

          {product.offer_id && (product.offer_stock || 0) > 0 && (
            <div className="mt-4 pt-3 border-t border-[#FBB034]/10">
              <div className="flex justify-between text-[10px] mb-1.5 font-bold uppercase tracking-wider">
                <span className="text-muted-foreground flex items-center gap-1">
                  <Sparkles className="h-3 w-3" />
                  Limited Offer Stock
                </span>
                <span className="text-[#FBB034]">{Math.max(0, (product.offer_stock || 0) - (product.sold_count || 0))} Left</span>
              </div>
              <div className="h-1.5 bg-[#FBB034]/10 rounded-full overflow-hidden">
                <div 
                  className="h-full bg-[#FBB034] transition-all duration-1000 shadow-[0_0_10px_rgba(241,144,52,0.5)]"
                  style={{ width: `${Math.min(100, Math.max(0, (((product.offer_stock || 0) - (product.sold_count || 0)) / (product.offer_stock || 1)) * 100))}%` }}
                />
              </div>
            </div>
          )}
        </div>
      </div>
    </motion.div>
  );
}
