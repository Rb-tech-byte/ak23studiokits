import React, { useState, useEffect } from 'react';
import { Package, Truck, Clock, DollarSign, Trophy, TrendingUp, ChevronRight } from 'lucide-react';
import { motion } from 'motion/react';
import { StatCard } from '../../components/dashboard/StatCard';
import { useCart } from '../../context/cart-context';
import { Link } from 'react-router';
import api from '../../services/api';

import { useCurrency } from '../../context/currency-context';
import { useLanguage } from '../../context/language-context';

export function Overview() {
  const { formatPrice } = useCurrency();
  const { purchasedItems: localPurchased } = useCart();
  const [orderCount, setOrderCount] = useState(0);
  const [purchasedProducts, setPurchasedProducts] = useState<any[]>([]);
  const [affiliateStats, setAffiliateStats] = useState<any>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    const fetchData = async () => {
      try {
        setLoading(true);
        const [ordersRes, libraryRes, affRes] = await Promise.all([
          api.orders.getHistory().catch(() => ({ success: false, data: [] })),
          api.user.getLibrary().catch(() => ({ success: false, data: [] })),
          api.affiliate.getStats().catch(() => ({ success: false, data: { stats: null } }))
        ]);
        
        if (ordersRes && ordersRes.success && Array.isArray(ordersRes.data)) {
          setOrderCount(ordersRes.data.length);
        }
        
        if (libraryRes && libraryRes.success && Array.isArray(libraryRes.data)) {
          setPurchasedProducts(libraryRes.data);
        }

        if (affRes && affRes.success && affRes.data?.stats) {
          setAffiliateStats(affRes.data.stats);
        }
      } catch (err) {
        console.error('Overview data fetch failed:', err);
      } finally {
        setLoading(false);
      }
    };
    fetchData();
  }, []);

  const stats = [
    { label: 'Total Orders', value: orderCount, icon: Package, color: '#FBB034' },
    { label: 'Purchased Kits', value: purchasedProducts.length, icon: Truck, color: '#ff6b35' },
    { label: 'Affiliate Earnings', value: formatPrice(affiliateStats?.totalEarnings || 0), icon: DollarSign, color: '#FBB034' },
    { label: 'Tier Status', value: affiliateStats?.tier?.split(' ')[0] || 'Starter', icon: Trophy, color: '#ff6b35' },
  ];

  return (
    <div className="space-y-12">
      {/* Stats Grid */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
        {stats.map((stat, i) => (
          <StatCard key={stat.label} {...stat} index={i} />
        ))}
      </div>

      <div className="grid grid-cols-1 xl:grid-cols-3 gap-8 sm:gap-12">
        {/* Recent Activity */}
        <div className="xl:col-span-2 space-y-6">
          <div className="flex items-center justify-between px-2">
            <h2 className="text-xl sm:text-2xl font-black flex items-center gap-3">
              <div className="w-10 h-10 rounded-xl bg-[#FBB034]/10 flex items-center justify-center">
                <Clock className="w-5 h-5 text-[#FBB034]" />
              </div>
              Recent Purchases
            </h2>
            <Link to="/dashboard/library" className="group flex items-center gap-2 text-sm font-black text-[#FBB034] hover:bg-[#FBB034]/10 px-4 py-2 rounded-xl transition-all">
              View All
              <Package className="w-4 h-4 group-hover:translate-x-1 transition-transform" />
            </Link>
          </div>

          <div className="grid grid-cols-1 gap-4">
            {purchasedProducts.slice(0, 4).map((product, i) => (
              <motion.div
                key={product.item_id || product.id}
                initial={{ opacity: 0, y: 10 }}
                animate={{ opacity: 1, y: 0 }}
                transition={{ delay: i * 0.1 }}
                className="p-4 rounded-3xl border border-white/5 bg-white/5 hover:bg-white/10 hover:border-[#FBB034]/30 flex items-center justify-between group transition-all"
              >
                <div className="flex items-center gap-4">
                  <div className="w-16 h-16 sm:w-20 sm:h-20 rounded-2xl overflow-hidden bg-secondary/50 p-1">
                    <img src={product.image_url} alt="" className="w-full h-full object-cover rounded-xl" />
                  </div>
                  <div>
                    <h3 className="font-black text-lg group-hover:text-[#FBB034] transition-colors line-clamp-1">{product.name}</h3>
                    <div className="flex items-center gap-2 mt-1">
                      <span className="text-[10px] bg-[#FBB034]/10 text-[#FBB034] px-2 py-0.5 rounded-full font-black uppercase tracking-wider">{product.category_name || product.category || 'Studio Kit'}</span>
                      <span className="text-[10px] text-muted-foreground font-bold">#{product.order_number}</span>
                    </div>
                  </div>
                </div>
                <Link to="/dashboard/orders" className="w-12 h-12 rounded-2xl bg-white/5 text-white hover:bg-[#FBB034] hover:shadow-[0_8px_20px_rgba(241, 144, 52, 0.4)] transition-all flex items-center justify-center group/btn">
                  <ChevronRight className="w-5 h-5 group-hover/btn:translate-x-0.5 transition-transform" />
                </Link>
              </motion.div>
            ))}
            {purchasedProducts.length === 0 && (
              <div className="py-20 text-center border-2 border-dashed border-white/5 rounded-[2rem] bg-white/5">
                <div className="w-20 h-20 bg-white/5 rounded-full flex items-center justify-center mx-auto mb-4">
                  <Package className="w-10 h-10 text-muted-foreground opacity-30" />
                </div>
                <p className="text-muted-foreground font-black text-lg">No purchases yet</p>
                <Link to="/products" className="mt-4 inline-block text-[#FBB034] font-black hover:underline">Start exploring items</Link>
              </div>
            )}
          </div>
        </div>

        {/* Affiliate Quick Stats */}
        <div className="space-y-6">
          <h2 className="text-xl sm:text-2xl font-black flex items-center gap-3 px-2">
            <div className="w-10 h-10 rounded-xl bg-[#FBB034]/10 flex items-center justify-center">
              <TrendingUp className="w-5 h-5 text-[#FBB034]" />
            </div>
            Affiliate Status
          </h2>
          <div className="p-8 rounded-[2rem] bg-white/5 border border-white/10 relative overflow-hidden group">
            <div className="relative z-10">
              <div className="space-y-6">
                <div>
                   <p className="text-xs text-muted-foreground font-black uppercase tracking-widest mb-1 opacity-60">Total Earnings</p>
                   <p className="text-4xl font-black text-white">{formatPrice(affiliateStats?.totalEarnings || 0)}</p>
                </div>
                
                <div className="flex items-center justify-between p-4 rounded-2xl bg-white/5 border border-white/5">
                   <div>
                      <p className="text-[10px] text-muted-foreground font-black uppercase tracking-widest mb-1 opacity-60">Commission</p>
                      <p className="text-xl font-black text-[#FBB034]">{affiliateStats?.commission_rate || '10'}%</p>
                   </div>
                   <div className="text-right">
                      <p className="text-[10px] text-muted-foreground font-black uppercase tracking-widest mb-1 opacity-60">Total Sales</p>
                      <p className="text-xl font-black text-white">{affiliateStats?.totalSales || 0}</p>
                   </div>
                </div>

                <Link 
                  to="/affiliate" 
                  className="block text-center py-4 rounded-2xl bg-[#FBB034] text-white font-black hover:bg-[#FBB034]/90 transition-all active:scale-95 shadow-lg shadow-[#FBB034]/10"
                >
                  Affiliate Hub
                </Link>
              </div>
            </div>
            {/* Decoration */}
            <div className="absolute -right-10 -bottom-10 w-48 h-48 bg-[#FBB034]/20 rounded-full blur-[80px] group-hover:bg-[#FBB034]/30 transition-all" />
            <div className="absolute -left-10 -top-10 w-48 h-48 bg-[#FBB034]/10 rounded-full blur-[80px] group-hover:bg-[#FBB034]/20 transition-all" />
          </div>

          {/* Quick Help Card */}
          <div className="p-6 rounded-3xl border border-white/5 bg-white/5 flex items-center gap-4 group hover:border-white/10 transition-all">
            <div className="w-12 h-12 rounded-2xl bg-[#FBB034]/10 flex items-center justify-center">
              <Trophy className="w-6 h-6 text-[#FBB034]" />
            </div>
            <div>
              <p className="font-black text-white">Starter Tier</p>
              <p className="text-xs text-muted-foreground font-medium">Earn more with higher tiers</p>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
