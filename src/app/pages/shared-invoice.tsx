import { useState, useEffect } from 'react';
import { useParams, Link } from 'react-router';
import { ArrowLeft, Music2, Download } from 'lucide-react';
import api from '../services/api';
import config from '../config';
import { Product } from '../types/product';

function SharedInvoice() {
  const { token } = useParams<{ token: string }>();
  const [products, setProducts] = useState<Product[]>([]);
  const [order, setOrder] = useState<any>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    async function fetchSharedData() {
      try {
        setLoading(true);
        const response = await api.share.get(token || '');
        if (response.success && response.data) {
          if (response.data.order) {
            setOrder(response.data.order);
            const items = response.data.products || response.data.items || [];
            setProducts(Array.isArray(items) ? items : []);
          } else {
            const prods = response.data.products || (Array.isArray(response.data) ? response.data : []);
            setProducts(Array.isArray(prods) ? prods : []);
          }
        } else {
          setError('This shared link has expired or does not exist.');
        }
      } catch (err) {
        setError(err instanceof Error ? err.message : 'Failed to load shared details.');
      } finally {
        setLoading(false);
      }
    }
    fetchSharedData();
  }, [token]);

  if (loading) {
    return (
      <div className="min-h-[60vh] flex items-center justify-center p-4">
        <div className="text-muted-foreground">Loading...</div>
      </div>
    );
  }

  if (error) {
    return (
      <div className="min-h-[60vh] flex flex-col items-center justify-center p-4 text-center">
        <div className="w-16 h-16 rounded-full bg-red-500/10 text-red-500 flex items-center justify-center mb-4">
          <Music2 className="h-8 w-8" />
        </div>
        <h2 className="text-2xl font-bold mb-2">Invoice Not Found</h2>
        <p className="text-muted-foreground max-w-md mb-8">{error}</p>
        <Link to="/products" className="px-6 py-3 bg-secondary rounded-xl font-bold hover:bg-secondary/80 transition-all inline-flex items-center gap-2">
          <ArrowLeft className="h-5 w-5" />
          Browse All Products
        </Link>
      </div>
    );
  }

  return (
    <div className="min-h-screen bg-[#0A0A0F] text-white py-12 px-4 sm:px-6 lg:px-8">
      <div className="max-w-3xl mx-auto">
        <div className="flex items-center justify-between mb-8">
          <Link to="/" className="flex items-center gap-2 text-gray-400 hover:text-[#F59E0B] transition-colors group">
            <ArrowLeft className="h-4 w-4 group-hover:-translate-x-1 transition-transform" />
            <span className="text-xs font-black uppercase tracking-widest">Back to Studio</span>
          </Link>
          <div className="flex items-center gap-2 text-[#F59E0B]">
            <Music2 className="h-6 w-6" />
            <span className="text-xl font-black tracking-tighter uppercase">AK23 STUDIO</span>
          </div>
        </div>

        <div className="bg-[#16161D] border border-white/5 rounded-3xl overflow-hidden shadow-2xl">
          {/* Header Section */}
          <div className="p-8 sm:p-12 border-b border-white/5 bg-gradient-to-br from-[#F59E0B]/5 to-transparent">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-6">
              <div>
                <h1 className="text-3xl sm:text-4xl font-black text-white uppercase tracking-tight mb-2">
                  {order ? 'OFFICIAL INVOICE' : 'SHARED SELECTION'}
                </h1>
                <p className="text-gray-500 text-sm font-medium">
                  {order ? `Invoice #${order.order_number}` : 'Boss, tafadhali bonyeza link hii kuona taarifa zaidi za bidhaa nilizokuchagulia.'}
                </p>
              </div>
              {order && (
                <div className="flex flex-col items-end">
                  <span className={`px-4 py-1.5 rounded-full text-[10px] font-black uppercase tracking-[0.2em] mb-3 ${
                    order.payment_status === 'completed' 
                      ? 'bg-green-500/10 text-green-500 border border-green-500/20' 
                      : 'bg-[#F59E0B]/10 text-[#F59E0B] border border-[#F59E0B]/20'
                  }`}>
                    {order.payment_status === 'completed' ? 'PAID / COMPLETED' : 'PENDING PAYMENT'}
                  </span>
                  <a 
                    href={`${config.apiBaseUrl}/orders/invoice.php?token=${token}&format=branded&autoprint=1`}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="flex items-center gap-2 text-[10px] font-black uppercase tracking-widest text-gray-400 hover:text-white transition-colors"
                  >
                    <Download className="h-3 w-3" />
                    Download Official PDF
                  </a>
                </div>
              )}
            </div>
          </div>

          {/* Details Section */}
          <div className="p-8 sm:p-12 space-y-12">
            {order && (
              <div className="grid grid-cols-2 sm:grid-cols-4 gap-8 pb-12 border-b border-white/5">
                <div className="space-y-1">
                  <span className="text-[9px] font-black text-gray-500 uppercase tracking-widest">Date Issued</span>
                  <p className="text-sm font-bold">{new Date(order.created_at).toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' })}</p>
                </div>
                <div className="space-y-1">
                  <span className="text-[9px] font-black text-gray-500 uppercase tracking-widest">Method</span>
                  <p className="text-sm font-bold uppercase">{order.payment_method?.replace('_', ' ') || 'Standard'}</p>
                </div>
                <div className="space-y-1">
                  <span className="text-[9px] font-black text-gray-500 uppercase tracking-widest">Currency</span>
                  <p className="text-sm font-bold">{order.currency}</p>
                </div>
                <div className="space-y-1 text-right">
                  <span className="text-[9px] font-black text-gray-500 uppercase tracking-widest">Grand Total</span>
                  <p className="text-xl font-black text-[#F59E0B]">
                    {order.currency === 'TZS' ? `TZS ${Number(order.total_tzs).toLocaleString()}` : `$${Number(order.total_usd).toLocaleString()}`}
                  </p>
                </div>
              </div>
            )}

            {order && (
              <div className="grid grid-cols-2 gap-8 mb-12">
                <div className="space-y-1">
                  <div className="text-[10px] font-black text-gray-500 uppercase tracking-widest">Billed To</div>
                  <div className="text-sm font-bold text-white">{order.billing_full_name || order.full_name || 'Guest Customer'}</div>
                  <div className="text-[10px] font-medium text-gray-500">{order.billing_email || order.email}</div>
                </div>
                <div className="space-y-1 text-right">
                  <div className="text-[10px] font-black text-gray-500 uppercase tracking-widest">Order Date</div>
                  <div className="text-sm font-bold text-white">{new Date(order.created_at).toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' })}</div>
                  <div className="text-[10px] font-medium text-gray-500">POS Transaction</div>
                </div>
              </div>
            )}

            {/* Items Table */}
            <div className="space-y-6">
              <h3 className="text-[10px] font-black text-gray-400 uppercase tracking-[0.2em]">ITEM SPECIFICATIONS</h3>
              <div className="space-y-4">
                {Array.isArray(products) && products.length > 0 ? (
                  products.map((product, idx) => {
                    const rawProd = product as any;
                    const name = product.name || rawProd.product_name || 'Selected Item';
                    const brand = product.brand || rawProd.brand || 'Premium Asset';
                    const img = product.image_url || rawProd.product_image || '/favicon.png';
                    const displayPrice = order 
                      ? (order.currency === 'TZS' 
                          ? `TZS ${Number(rawProd.product_price_tzs || product.price_tzs || rawProd.subtotal_tzs || 0).toLocaleString()}` 
                          : `$${Number(rawProd.product_price_usd || product.price_usd || rawProd.subtotal_usd || 0).toLocaleString()}`)
                      : (product.price_tzs 
                          ? `TZS ${Number(product.price_tzs).toLocaleString()}` 
                          : `$${Number(product.price_usd || 0).toLocaleString()}`);
                    const qty = rawProd.quantity || 1;

                    return (
                      <div key={idx} className="flex items-center gap-6 p-4 rounded-2xl bg-white/5 border border-white/5 group hover:border-[#F59E0B]/20 transition-all">
                        <div className="w-16 h-16 rounded-xl overflow-hidden bg-black flex-shrink-0">
                          <img 
                            src={img} 
                            alt={name} 
                            onError={(e) => { (e.target as HTMLElement).style.display = 'none'; }}
                            className="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500" 
                          />
                        </div>
                        <div className="flex-1 min-w-0">
                          <div className="text-[9px] font-black text-[#F59E0B] uppercase tracking-tight mb-0.5">{brand}</div>
                          <h4 className="text-sm font-bold text-white truncate">{name}</h4>
                        </div>
                        <div className="text-right">
                          <div className="text-[10px] font-black text-white">{displayPrice}</div>
                          {order && <div className="text-[9px] font-bold text-gray-500 uppercase">Qty: {qty}</div>}
                        </div>
                      </div>
                    );
                  })
                ) : (
                  <div className="text-center py-6 text-gray-400 text-xs uppercase tracking-widest bg-white/[0.02] border border-white/5 rounded-2xl">
                    No items found for this invoice.
                  </div>
                )}
              </div>
            </div>

            {order && (
              <>
                <div className="mt-12 pt-12 border-t border-white/5 space-y-4">
                  <div className="flex justify-between text-xs font-bold text-gray-500 uppercase tracking-widest">
                    <span>Subtotal</span>
                    <span>{order.currency === 'TZS' ? `TZS ${Number(order.subtotal_tzs).toLocaleString()}` : `$${Number(order.subtotal_usd).toLocaleString()}`}</span>
                  </div>
                  {(Number(order.currency === 'TZS' ? order.tax_tzs : order.tax_usd) > 0) && (
                    <div className="flex justify-between text-xs font-bold text-gray-500 uppercase tracking-widest">
                      <span>Tax / VAT</span>
                      <span>{order.currency === 'TZS' ? `TZS ${Number(order.tax_tzs).toLocaleString()}` : `$${Number(order.tax_usd).toLocaleString()}`}</span>
                    </div>
                  )}
                  {(Number(order.currency === 'TZS' ? order.discount_tzs : order.discount_usd) > 0) && (
                    <div className="flex justify-between text-xs font-bold text-green-500 uppercase tracking-widest">
                      <span>Discount Applied</span>
                      <span>-{order.currency === 'TZS' ? `TZS ${Number(order.discount_tzs).toLocaleString()}` : `$${Number(order.discount_usd).toLocaleString()}`}</span>
                    </div>
                  )}
                  <div className="flex justify-between items-center pt-4">
                    <span className="text-sm font-black text-white uppercase tracking-widest">Total Amount</span>
                    <span className="text-2xl font-black text-[#F59E0B]">
                      {order.currency === 'TZS' ? `TZS ${Number(order.total_tzs).toLocaleString()}` : `$${Number(order.total_usd).toLocaleString()}`}
                    </span>
                  </div>
                </div>

                {order.payment_status !== 'completed' && (
                  <div className="mt-10 p-6 rounded-2xl bg-[#F59E0B]/5 border border-[#F59E0B]/20 text-center">
                    <p className="text-xs font-bold text-gray-400 mb-6 uppercase tracking-widest">Payment is currently outstanding</p>
                    <Link 
                      to={`/checkout?order_id=${order.id}`}
                      className="inline-flex items-center justify-center px-12 py-4 bg-[#F59E0B] text-black font-black uppercase tracking-widest text-sm rounded-xl hover:bg-white transition-all shadow-[0_0_30px_rgba(245,158,11,0.2)]"
                    >
                      Complete Payment Now
                    </Link>
                  </div>
                )}
              </>
            )}
          </div>

          {/* Footer Branding */}
          <div className="p-8 bg-black/20 text-center">
            <p className="text-[10px] font-bold text-gray-600 uppercase tracking-[0.3em]">
              AK23 STUDIO KITS • OFFICIAL DIGITAL RECEIPT • {new Date().getFullYear()}
            </p>
          </div>
        </div>
      </div>
    </div>
  );
}

export { SharedInvoice };
