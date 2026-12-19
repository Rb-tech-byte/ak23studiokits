import React, { useEffect, useState } from 'react';
import { Package, Search, Truck, ChevronLeft, ChevronRight } from 'lucide-react';
import { motion } from 'motion/react';
import { Link } from 'react-router';
import api from '../../services/api';
import { useCurrency } from '../../context/currency-context';

export function Library() {
  const { formatPrice } = useCurrency();
  const [purchasedProducts, setPurchasedProducts] = useState<any[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState('');

  useEffect(() => {
    const fetchLibrary = async () => {
      try {
        setLoading(true);
        const res = await api.user.getLibrary();
        if (res.success) {
          setPurchasedProducts(res.data);
        }
      } catch (err) {
        console.error('Library fetch failed:', err);
      } finally {
        setLoading(false);
      }
    };
    fetchLibrary();
  }, []);

  const filteredProducts = purchasedProducts.filter(p => 
    p.name.toLowerCase().includes(search.toLowerCase()) ||
    p.category_name?.toLowerCase().includes(search.toLowerCase())
  );

  // Pagination Logic
  const [currentPage, setCurrentPage] = useState(1);
  const itemsPerPage = 5;
  const indexOfLastItem = currentPage * itemsPerPage;
  const indexOfFirstItem = indexOfLastItem - itemsPerPage;
  const currentProducts = filteredProducts.slice(indexOfFirstItem, indexOfLastItem);
  const totalPages = Math.ceil(filteredProducts.length / itemsPerPage);

  const paginate = (pageNumber: number) => {
    setCurrentPage(pageNumber);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  // Reset to first page when search changes
  useEffect(() => {
    setCurrentPage(1);
  }, [search]);

  return (
    <div className="space-y-8">
      <div className="flex flex-col md:flex-row md:items-center justify-between gap-6">
        <div>
          <h2 className="text-3xl font-black">Purchased Kits</h2>
          <p className="text-muted-foreground mt-1">Found {filteredProducts.length} items from your orders</p>
        </div>
        
        <div className="relative group min-w-[300px]">
          <Search className="absolute left-4 top-1/2 -translate-y-1/2 w-5 h-5 text-muted-foreground group-focus-within:text-[#FBB034] transition-colors" />
          <input 
            type="text" 
            placeholder="Search products..." 
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            className="w-full pl-12 pr-6 py-3.5 rounded-2xl bg-card border border-[#FBB034]/20 focus:border-[#FBB034] outline-none transition-all shadow-lg focus:shadow-[#FBB034]/10 text-white"
          />
        </div>
      </div>

      {/* Delivery Note */}
      <div className="p-6 rounded-[2rem] bg-white/5 border border-white/5 flex flex-col md:flex-row items-center gap-6">
        <div className="w-16 h-16 rounded-2xl bg-white/5 flex items-center justify-center shrink-0">
          <Truck className="w-8 h-8 text-[#FBB034]" />
        </div>
        <div className="flex-1 text-center md:text-left">
          <h3 className="text-lg font-black text-white">How Delivery Works</h3>
          <p className="text-sm text-muted-foreground font-medium mt-1 leading-relaxed">
            All kits are physical studio equipment. Once your payment is confirmed (card/mobile or cash on arrival), we'll contact you via your phone number to coordinate the delivery within 24-48 hours.
          </p>
        </div>
        <button className="px-6 py-3 bg-white/5 hover:bg-white/10 rounded-xl text-xs font-black transition-all border border-white/5">
          NEED HELP?
        </button>
      </div>

      {loading ? (
        <div className="py-20 flex flex-col items-center justify-center space-y-4">
          <div className="w-12 h-12 border-4 border-[#FBB034]/20 border-t-[#a855f7] rounded-full animate-spin" />
          <p className="text-[10px] font-black uppercase tracking-[0.2em] text-[#FBB034] animate-pulse">Syncing Library...</p>
        </div>
      ) : filteredProducts.length === 0 ? (
        <motion.div 
          initial={{ opacity: 0, scale: 0.95 }}
          animate={{ opacity: 1, scale: 1 }}
          className="text-center py-24 border border-white/5 rounded-[2.5rem] bg-white/[0.02] backdrop-blur-sm relative overflow-hidden group"
        >
          <div className="relative z-10">
            <div className="w-24 h-24 bg-white/5 rounded-full flex items-center justify-center mx-auto mb-6 group-hover:scale-110 transition-transform duration-500">
              <Package className="w-10 h-10 text-muted-foreground opacity-30" />
            </div>
            <h3 className="text-2xl font-black mb-2 text-white">Your library is empty</h3>
            <p className="text-muted-foreground mb-8 font-medium max-w-xs mx-auto">Start building your production setup with our premium studio kits.</p>
            <Link
              to="/products"
              className="inline-flex items-center gap-3 px-10 py-4 bg-[#FBB034] text-white rounded-2xl font-black hover:bg-[#FBB034]/90 hover:-translate-y-1 transition-all active:scale-95"
            >
              EXPLORE KITS
              <ChevronRight className="w-5 h-5" />
            </Link>
          </div>
        </motion.div>
      ) : (
        <div className="space-y-8">
          <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-6 sm:gap-8">
            {currentProducts.map((product, index) => {
              const isPaid = ['paid', 'completed', 'approved'].includes(product.payment_status?.toLowerCase());
              const isCash = product.payment_method?.toLowerCase().includes('cash');
              
              return (
                <motion.div
                  key={product.item_id || product.id}
                  initial={{ opacity: 0, y: 20 }}
                  animate={{ opacity: 1, y: 0 }}
                  transition={{ duration: 0.4, delay: index * 0.05 }}
                  className="group rounded-[2rem] border border-white/5 bg-white/5 overflow-hidden hover:border-[#FBB034]/30 hover:bg-white/10 transition-all hover:shadow-[0_20px_50px_rgba(0,0,0,0.3)] flex flex-col h-full"
                >
                  <div className="relative aspect-[16/10] overflow-hidden p-2">
                    <img
                      src={product.image_url}
                      alt={product.name}
                      className="w-full h-full object-cover rounded-2xl group-hover:scale-105 transition-transform duration-700"
                    />
                    <div className="absolute top-4 right-4 translate-y-2 opacity-0 group-hover:translate-y-0 group-hover:opacity-100 transition-all duration-300">
                      <span className="px-4 py-2 text-[10px] font-black rounded-xl bg-black/60 text-[#FBB034] backdrop-blur-md border border-white/10 flex items-center gap-2">
                        <Package className="h-3 w-3" />
                        QTY: {product.quantity || 1}
                      </span>
                    </div>
                  </div>
                  
                  <div className="p-6 pt-2 flex flex-col flex-1">
                    <div className="mb-6 flex-1">
                      <span className="text-[10px] text-[#FBB034] font-black uppercase tracking-[0.2em] opacity-80">{product.category_name || 'Studio Kit'}</span>
                      <h3 className="text-xl font-black leading-tight group-hover:text-[#FBB034] transition-colors mt-1 mb-4">
                        {product.name}
                      </h3>

                      <div className="space-y-3">
                        <div className="flex items-center justify-between p-3 rounded-xl bg-white/5 border border-white/5 group-hover:border-[#FBB034]/20 transition-all">
                          <div className="flex flex-col">
                            <span className="text-[10px] text-muted-foreground uppercase font-black tracking-widest mb-0.5 opacity-60">Value</span>
                            <span className="text-sm font-black text-white">{formatPrice(product.price_usd || 0, product.price_tzs)}</span>
                          </div>
                          <div className="flex flex-col items-end">
                            <span className="text-[10px] text-muted-foreground uppercase font-black tracking-widest mb-0.5 opacity-60">Status</span>
                            <span className={`text-[10px] font-black uppercase px-2 py-0.5 rounded-md ${isPaid ? 'bg-green-500/10 text-green-400' : 'bg-yellow-500/10 text-yellow-400'}`}>
                              {isPaid ? 'Paid' : isCash ? 'COD' : 'Pending'}
                            </span>
                          </div>
                        </div>

                        <div className="flex items-center gap-3 p-3 rounded-xl bg-[#FBB034]/5 border border-[#FBB034]/10 group-hover:bg-[#FBB034]/10 transition-all">
                          <div className="w-8 h-8 rounded-lg bg-[#FBB034]/10 flex items-center justify-center shrink-0">
                            <Truck className={`w-4 h-4 ${product.payment_status === 'shipped' ? 'text-[#00d9ff]' : isPaid ? 'text-green-400' : 'text-[#FBB034]'}`} />
                          </div>
                          <div className="flex flex-col">
                            <span className="text-[10px] text-muted-foreground uppercase font-black tracking-widest opacity-60">Delivery</span>
                            <span className="text-[11px] font-black uppercase text-white">
                              {product.payment_status?.toLowerCase() === 'shipped' 
                                ? 'Out for Delivery' 
                                : isPaid 
                                  ? 'Processing Shipment' 
                                  : 'Awaiting Confirmation'}
                            </span>
                          </div>
                        </div>
                      </div>
                    </div>
                    
                    <Link 
                      to="/dashboard/orders"
                      className="w-full flex items-center justify-center gap-3 px-6 py-4 bg-white/5 border border-white/5 text-white font-black rounded-2xl hover:bg-white/10 hover:border-white/20 transition-all group/btn active:scale-95"
                    >
                      TRACK PACKAGE
                    </Link>
                  </div>
                </motion.div>
              );
            })}
          </div>

          {/* Pagination Controls */}
          {totalPages > 1 && (
            <div className="flex flex-col sm:flex-row items-center justify-between bg-white/[0.02] backdrop-blur-md p-6 rounded-[2.5rem] border border-white/5 gap-4">
              <p className="text-[10px] font-black text-muted-foreground uppercase tracking-[0.2em] opacity-60">
                Page <span className="text-white">{currentPage}</span> of <span className="text-white">{totalPages}</span>
              </p>
              
              <div className="flex items-center gap-3">
                <button
                  onClick={() => paginate(Math.max(1, currentPage - 1))}
                  disabled={currentPage === 1}
                  className="w-12 h-12 rounded-2xl bg-white/5 border border-white/5 flex items-center justify-center text-white hover:bg-[#FBB034] hover:border-[#FBB034] hover:shadow-[0_8px_20px_rgba(168,85,247,0.3)] disabled:opacity-20 disabled:hover:bg-white/5 disabled:hover:border-white/5 disabled:hover:shadow-none transition-all"
                >
                  <ChevronLeft className="w-5 h-5" />
                </button>

                <div className="flex items-center gap-2">
                  {Array.from({ length: totalPages }, (_, i) => i + 1).map((number) => (
                    <button
                      key={number}
                      onClick={() => paginate(number)}
                      className={`w-12 h-12 rounded-2xl font-black text-[10px] transition-all ${
                        currentPage === number 
                          ? 'bg-[#FBB034] text-white shadow-[0_8px_25px_rgba(168,85,247,0.4)] border border-[#FBB034]' 
                          : 'bg-white/5 border border-white/5 text-muted-foreground hover:bg-white/10 hover:text-white hover:border-white/10'
                      }`}
                    >
                      {String(number).padStart(2, '0')}
                    </button>
                  ))}
                </div>

                <button
                  onClick={() => paginate(Math.min(totalPages, currentPage + 1))}
                  disabled={currentPage === totalPages}
                  className="w-12 h-12 rounded-2xl bg-white/5 border border-white/5 flex items-center justify-center text-white hover:bg-[#FBB034] hover:border-[#FBB034] hover:shadow-[0_8px_20px_rgba(168,85,247,0.3)] disabled:opacity-20 disabled:hover:bg-white/5 disabled:hover:border-white/5 disabled:hover:shadow-none transition-all"
                >
                  <ChevronRight className="w-5 h-5" />
                </button>
              </div>
            </div>
          )}
        </div>
      )}
    </div>
  );
}
