import { Link } from 'react-router';
import { Trash2, Plus, Minus, ShoppingBag, ArrowRight } from 'lucide-react';
import { motion } from 'motion/react';
import { useCart } from '../context/cart-context';
import { useLanguage } from '../context/language-context';
import { useCurrency } from '../context/currency-context';

export function Cart() {
  const { cart, removeFromCart, updateQuantity, totalPrice, totalPriceTZS } = useCart();
  const { t } = useLanguage();
  const { formatPrice } = useCurrency();
 
  if (cart.length === 0) {
    return (
      <div className="container mx-auto px-4 py-20">
        <div className="max-w-md mx-auto text-center">
          <div className="w-24 h-24 mx-auto mb-6 rounded-full bg-[#FBB034]/10 flex items-center justify-center">
            <ShoppingBag className="h-12 w-12 text-[#FBB034]" />
          </div>
          <h2 className="text-3xl font-bold mb-4">{t('cart.emptyCart')}</h2>
          <p className="text-muted-foreground mb-8">
            {t('cart.emptyDescription')}
          </p>
          <Link
            to="/products"
            className="inline-flex items-center gap-2 px-6 py-3 bg-[#FBB034] text-white rounded-lg hover:bg-[#FBB034] transition-all hover:shadow-[0_0_30px_rgba(241, 144, 52, 0.5)]"
          >
            {t('home.browseProducts')}
            <ArrowRight className="h-5 w-5" />
          </Link>
        </div>
      </div>
    );
  }
 
  return (
    <div className="min-h-screen">
      {/* Header */}
      <div className="border-b border-[#FBB034]/20 bg-card/30">
        <div className="container mx-auto px-4 py-8">
          <h1 className="text-4xl font-bold mb-2">{t('cart.title')}</h1>
          <p className="text-muted-foreground">
            {cart.length} {t('cart.items').toLowerCase()}
          </p>
        </div>
      </div>
 
      <div className="container mx-auto px-4 py-8">
        <div className="grid lg:grid-cols-3 gap-8">
          {/* Cart Items */}
          <div className="lg:col-span-2 space-y-4">
            {cart.map((item, index) => (
              <motion.div
                key={item.id}
                initial={{ opacity: 0, y: 20 }}
                animate={{ opacity: 1, y: 0 }}
                transition={{ duration: 0.3, delay: index * 0.05 }}
                className="p-6 rounded-2xl border border-[#FBB034]/20 bg-card"
              >
                <div className="flex gap-6">
                  <Link to={`/products/${item.id}`} className="flex-shrink-0">
                    <img
                      src={item.image_url}
                      alt={item.name}
                      className="w-24 h-24 rounded-lg object-cover border border-[#FBB034]/20"
                    />
                  </Link>
                  <div className="flex-1 min-w-0">
                    <div className="flex items-start justify-between mb-2">
                      <div>
                        <Link
                          to={`/products/${item.id}`}
                          className="font-bold hover:text-[#FBB034] transition-colors"
                        >
                          {item.name}
                        </Link>
                        <p className="text-sm text-muted-foreground capitalize">
                          {item.category_name || 'Product'}
                        </p>
                      </div>
                      <button
                        onClick={() => removeFromCart(item.id)}
                        className="p-2 text-muted-foreground hover:text-red-500 transition-colors"
                        title={t('cart.remove')}
                      >
                        <Trash2 className="h-5 w-5" />
                      </button>
                    </div>
                    <p className="text-sm text-muted-foreground mb-4 line-clamp-2">
                       {item.description}
                    </p>
                    <div className="flex items-center justify-between">
                      <div className="flex items-center gap-3">
                        <button
                          onClick={() => updateQuantity(item.id, item.quantity - 1)}
                          className="w-8 h-8 rounded-lg bg-secondary hover:bg-[#FBB034]/20 flex items-center justify-center transition-colors"
                        >
                          <Minus className="h-4 w-4" />
                        </button>
                        <span className="w-8 text-center font-bold">{item.quantity}</span>
                        <button
                          onClick={() => updateQuantity(item.id, item.quantity + 1)}
                          className="w-8 h-8 rounded-lg bg-secondary hover:bg-[#FBB034]/20 flex items-center justify-center transition-colors"
                        >
                          <Plus className="h-4 w-4" />
                        </button>
                      </div>
                      <div className="text-right">
                        <p className="text-2xl font-bold text-[#FBB034]">
                          {formatPrice((item.price_usd ?? 0) * item.quantity, item.price_tzs ? item.price_tzs * item.quantity : undefined)}
                        </p>
                        {item.quantity > 1 && (
                          <p className="text-sm text-muted-foreground">
                            {formatPrice(item.price_usd, item.price_tzs)} each
                          </p>
                        )}
                      </div>
                    </div>
                  </div>
                </div>
              </motion.div>
            ))}
          </div>
 
          {/* Order Summary */}
          <div className="lg:col-span-1">
            <div className="sticky top-24 p-6 rounded-2xl border border-[#FBB034]/20 bg-card">
              <h2 className="text-2xl font-bold mb-6">{t('cart.orderSummary')}</h2>
              <div className="space-y-4 mb-6">
                <div className="flex justify-between">
                  <span className="text-muted-foreground">{t('common.subtotal')}</span>
                  <span className="font-bold">{formatPrice(totalPrice, totalPriceTZS)}</span>
                </div>
                <div className="flex justify-between">
                  <span className="text-muted-foreground">Tax</span>
                  <span className="font-bold">{t('common.included') || 'Included'}</span>
                </div>
                <div className="pt-4 border-t border-[#FBB034]/20">
                  <div className="flex justify-between items-center">
                    <span className="text-xl font-bold">{t('common.total')}</span>
                    <span className="text-3xl font-bold text-[#FBB034]">
                      {formatPrice(totalPrice, totalPriceTZS)}
                    </span>
                  </div>
                </div>
              </div>
              <Link
                to="/checkout"
                className="block w-full text-center px-6 py-4 bg-[#FBB034] text-white rounded-lg hover:bg-[#FBB034] transition-all hover:shadow-[0_0_30px_rgba(241, 144, 52, 0.5)] font-bold"
              >
                {t('common.proceedToCheckout')}
              </Link>
              <Link
                to="/products"
                className="block text-center mt-4 text-[#FBB034] hover:underline"
              >
                {t('common.continueShopping')}
              </Link>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}