import React, { useEffect, useState } from 'react';
import { History, CheckCircle, Clock, XCircle, ExternalLink, Package } from 'lucide-react';
import api from '../../services/api';
import config from '../../config';
import { useCurrency } from '../../context/currency-context';
import { ChevronLeft, ChevronRight } from 'lucide-react';

export function Orders() {
  const { formatPrice, currency, exchangeRate } = useCurrency();
  const [orders, setOrders] = useState<any[]>([]);
  const [loading, setLoading] = useState(true);
  const [currentPage, setCurrentPage] = useState(1);
  const itemsPerPage = 5;

  const fetchOrders = async (silent = false) => {
    try {
      if (!silent) setLoading(true);
      const res = await api.orders.getHistory();
      if (res.success) {
        setOrders(res.data);
      }
    } catch (err) {
      console.error('Failed to fetch orders:', err);
    } finally {
      if (!silent) setLoading(false);
    }
  };

  useEffect(() => {
    fetchOrders();
    const interval = setInterval(() => fetchOrders(true), 5000);
    return () => clearInterval(interval);
  }, []);

  // Pagination Logic
  const indexOfLastItem = currentPage * itemsPerPage;
  const indexOfFirstItem = indexOfLastItem - itemsPerPage;
  const currentOrders = orders.slice(indexOfFirstItem, indexOfLastItem);
  const totalPages = Math.ceil(orders.length / itemsPerPage);

  const paginate = (pageNumber: number) => setCurrentPage(pageNumber);

  const getStatusBadge = (status: string) => {
    const s = status.toLowerCase();
    switch (s) {
      case 'completed':
      case 'paid':
      case 'approved':
        return <span className="px-3 py-1 bg-green-500/10 text-green-400 rounded-lg text-[10px] font-black uppercase flex items-center gap-1.5 w-fit border border-green-500/20 shadow-[0_0_15px_rgba(34,197,94,0.1)]"><CheckCircle className="w-3 h-3" /> Paid</span>;
      case 'shipped':
        return <span className="px-3 py-1 bg-[#FBB034]/10 text-[#FBB034] rounded-lg text-[10px] font-black uppercase flex items-center gap-1.5 w-fit border border-[#FBB034]/20 shadow-[0_0_15px_rgba(241,144,52,0.1)]"><Package className="w-3 h-3" /> Shipped</span>;
      case 'pending':
        return <span className="px-3 py-1 bg-yellow-500/10 text-yellow-400 rounded-lg text-[10px] font-black uppercase flex items-center gap-1.5 w-fit border border-yellow-500/20 shadow-[0_0_15px_rgba(234,179,8,0.1)]"><Clock className="w-3 h-3" /> Pending</span>;
      case 'cancelled':
      case 'rejected':
      case 'failed':
        return <span className="px-3 py-1 bg-red-500/10 text-red-400 rounded-lg text-[10px] font-black uppercase flex items-center gap-1.5 w-fit border border-red-500/20 shadow-[0_0_15px_rgba(239,68,68,0.1)]"><XCircle className="w-3 h-3" /> Failed</span>;
      default:
        return <span className="px-3 py-1 bg-white/5 text-white/50 rounded-lg text-[10px] font-black uppercase w-fit border border-white/5">{status}</span>;
    }
  };

  return (
    <div className="space-y-8">
      <div>
        <h2 className="text-3xl font-black text-white">Order History</h2>
        <p className="text-muted-foreground mt-1">Manage your receipts and purchase logs</p>
      </div>

      <div className="rounded-[2rem] border border-white/5 bg-white/5 overflow-hidden shadow-2xl backdrop-blur-md">
        <div className="overflow-x-auto">
          <table className="w-full text-left border-collapse">
            <thead>
              <tr className="border-b border-white/5 bg-white/5">
                <th className="p-6 text-[10px] font-black text-muted-foreground uppercase tracking-widest">Order ID</th>
                <th className="p-6 text-[10px] font-black text-muted-foreground uppercase tracking-widest">Date</th>
                <th className="p-6 text-[10px] font-black text-muted-foreground uppercase tracking-widest">Status</th>
                <th className="p-6 text-[10px] font-black text-muted-foreground uppercase tracking-widest">Amount</th>
                <th className="p-6 text-center text-[10px] font-black text-muted-foreground uppercase tracking-widest">Action</th>
              </tr>
            </thead>
            <tbody>
              {loading ? (
                <tr>
                  <td colSpan={5} className="py-24 text-center">
                    <div className="flex flex-col items-center justify-center space-y-4">
                      <div className="w-12 h-12 border-4 border-[#FBB034]/20 border-t-[#a855f7] rounded-full animate-spin" />
                      <p className="text-[10px] font-black uppercase tracking-[0.2em] text-[#FBB034] animate-pulse">Retrieving History...</p>
                    </div>
                  </td>
                </tr>
              ) : orders.length === 0 ? (
                <tr>
                  <td colSpan={5} className="p-32 text-center">
                    <div className="w-20 h-20 bg-white/5 rounded-full flex items-center justify-center mx-auto mb-6">
                      <History className="w-10 h-10 text-muted-foreground opacity-20" />
                    </div>
                    <p className="text-muted-foreground font-black text-lg">No orders found</p>
                    <p className="text-sm text-muted-foreground/60 mt-1">Your purchase history will appear here</p>
                  </td>
                </tr>
              ) : (
                currentOrders.map((order) => (
                  <tr key={order.id} className="border-b border-white/5 hover:bg-white/[0.04] transition-all group/row">
                    <td className="p-6">
                      <span className="font-mono text-xs font-black text-[#FBB034] bg-[#FBB034]/5 px-3 py-1 rounded-lg border border-[#FBB034]/10">{order.order_number}</span>
                    </td>
                    <td className="p-6">
                      <p className="text-sm font-black text-white group-hover/row:text-[#FBB034] transition-colors">{new Date(order.created_at).toLocaleDateString(undefined, { month: 'long', day: 'numeric', year: 'numeric' })}</p>
                      <p className="text-[10px] text-muted-foreground uppercase font-black tracking-widest mt-0.5 opacity-60">{new Date(order.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}</p>
                    </td>
                    <td className="p-6">
                      {getStatusBadge(order.status)}
                    </td>
                    <td className="p-6">
                      <p className={`text-lg font-black ${currency === 'USD' ? 'text-[#FBB034]' : 'text-white'}`}>
                        {formatPrice(order.total_usd, order.total_tzs)}
                      </p>
                      <p className="text-[10px] text-muted-foreground uppercase opacity-40 font-black tracking-[0.1em] mt-0.5">
                        {currency === 'USD' 
                          ? `TZS ${Number(order.total_tzs).toLocaleString()}` 
                          : `$${(Number(order.total_tzs) / exchangeRate).toFixed(2)} USD`}
                      </p>
                    </td>
                    <td className="p-6 text-center">
                      <div className="flex items-center justify-center gap-3">
                        <a 
                          href={`${config.apiBaseUrl}/orders/${order.id}/invoice?format=branded`}
                          target="_blank"
                          rel="noreferrer"
                          title="View Branded Invoice"
                          className="w-10 h-10 rounded-xl bg-white/5 text-muted-foreground hover:bg-[#FBB034] hover:text-white border border-white/5 hover:border-[#FBB034] hover:shadow-[0_5px_15px_rgba(168,85,247,0.3)] transition-all flex items-center justify-center group/btn"
                        >
                          <ExternalLink className="w-4 h-4 group-hover/btn:scale-110 transition-transform" />
                        </a>
                        <a 
                          href={`${config.apiBaseUrl}/orders/${order.id}/invoice?format=thermal`}
                          target="_blank"
                          rel="noreferrer"
                          title="View Thermal Receipt"
                          className="w-10 h-10 rounded-xl bg-white/5 text-[#FBB034] hover:bg-[#FBB034] hover:text-black border border-white/5 hover:border-[#FBB034] hover:shadow-[0_5px_15px_rgba(241,144,52,0.3)] transition-all flex items-center justify-center group/btn"
                        >
                          <Package className="w-4 h-4 group-hover/btn:scale-110 transition-transform" />
                        </a>
                      </div>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>

        {/* Pagination UI */}
        {orders.length > itemsPerPage && (
          <div className="p-8 bg-white/[0.02] backdrop-blur-md flex flex-col sm:flex-row items-center justify-between gap-6 border-t border-white/5">
            <p className="text-[10px] font-black text-muted-foreground uppercase tracking-[0.2em] opacity-60">
              Showing <span className="text-white">{indexOfFirstItem + 1}</span> to <span className="text-white">{Math.min(indexOfLastItem, orders.length)}</span> of <span className="text-white">{orders.length}</span> items
            </p>
            
            <div className="flex items-center gap-3">
              <button
                onClick={() => paginate(Math.max(1, currentPage - 1))}
                disabled={currentPage === 1}
                className="w-12 h-12 rounded-2xl bg-white/5 border border-white/5 flex items-center justify-center text-white hover:bg-[#FBB034] hover:border-[#FBB034] hover:shadow-[0_8px_20px_rgba(168,85,247,0.3)] disabled:opacity-20 disabled:hover:bg-white/5 disabled:hover:border-white/5 transition-all"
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
                        : 'bg-white/5 border border-white/5 text-muted-foreground hover:bg-white/10 hover:text-white'
                    }`}
                  >
                    {String(number).padStart(2, '0')}
                  </button>
                )).slice(Math.max(0, currentPage - 3), Math.min(totalPages, currentPage + 2))}
              </div>

              <button
                onClick={() => paginate(Math.min(totalPages, currentPage + 1))}
                disabled={currentPage === totalPages}
                className="w-12 h-12 rounded-2xl bg-white/5 border border-white/5 flex items-center justify-center text-white hover:bg-[#FBB034] hover:border-[#FBB034] hover:shadow-[0_8px_20px_rgba(168,85,247,0.3)] disabled:opacity-20 disabled:hover:bg-white/5 disabled:hover:border-white/5 transition-all"
              >
                <ChevronRight className="w-5 h-5" />
              </button>
            </div>
          </div>
        )}
      </div>
    </div>
  );
}
