import { useState, useEffect } from 'react';
import { useNavigate, useSearchParams } from 'react-router';
import { 
  CreditCard, Smartphone, Banknote, ShieldCheck, 
  CheckCircle, AlertCircle, QrCode, Info, Loader2, Check, Wallet
} from 'lucide-react';
import { motion, AnimatePresence } from 'motion/react';
import { useCart } from '../context/cart-context';
import { useCurrency } from '../context/currency-context';
import api from '../services/api';

// Logos from local assets (using stable public paths for production reliability)
const mpesaLogo = "/assets/branding/M-pesa.png";
const airtelLogo = "/assets/branding/airtel.png";
const halopesaLogo = "/assets/branding/halopesa.png";
const mixxLogo = "/assets/branding/mixx.png";
const visaLogo = "/assets/branding/visa.png";
const mastercardLogo = "/assets/branding/mastercard.png";

type PaymentMethod = 'mobile_money' | 'card' | 'scan';

function getAffiliateRef(): string | null {
  const match = document.cookie.match(/(?:^|;\s*)affiliate_id=([^;]*)/);
  if (match) return decodeURIComponent(match[1]);
  return localStorage.getItem('affiliate_ref');
}

export function Checkout() {
  const navigate = useNavigate();
  const { cart, totalPriceTZS, clearCart, addToPurchased } = useCart();
  const { currency } = useCurrency();
  const [isProcessing, setIsProcessing] = useState(false);
  const [step, setStep] = useState<'details' | 'processing' | 'polling' | 'success' | 'error'>('details');
  const [errorMessage, setErrorMessage] = useState('');
  const [paymentMethod, setPaymentMethod] = useState<PaymentMethod>('mobile_money');
  const [pollingOrderId, setPollingOrderId] = useState<string | null>(null);
  const [formData, setFormData] = useState({ email: '', fullName: '', phone: '' });

  const [searchParams] = useSearchParams();
  const existingOrderId = searchParams.get('order_id');
  
  const [existingOrder, setExistingOrder] = useState<any>(null);
  const [existingItems, setExistingItems] = useState<any[]>([]);
  const [orderNumber, setOrderNumber] = useState<string | number>(0);

  useEffect(() => {
    // Generate a random order display number if not existing
    if (!existingOrderId) {
      setOrderNumber(Math.floor(Math.random() * 899 + 100));
    }

    const originalBg = document.body.style.backgroundColor;
    document.body.style.backgroundColor = '#f8f9fa';
    document.body.style.color = '';
    
    // Auth check
    const userStr = localStorage.getItem('ak23_user');
    if (!userStr) { 
      const currentPath = window.location.pathname + window.location.search;
      navigate(`/auth?redirect=${encodeURIComponent(currentPath)}`); 
      return; 
    }

    try {
      const user = JSON.parse(userStr) as { id: string; name?: string; full_name?: string; email?: string; phone?: string };
      
      // If we have an existing order, fetch it
      if (existingOrderId) {
        const fetchOrder = async () => {
          setIsProcessing(true);
          const res = await api.orders.getById(existingOrderId!);
          if (res.success && res.data?.order) {
            const order = res.data.order;
            setExistingOrder(order);
            setExistingItems(res.data.items || []);
            setOrderNumber(order.order_number);
            setFormData(prev => ({ 
              ...prev, 
              email: order.billing_email || order.email || user.email || '', 
              fullName: order.billing_full_name || order.full_name || user.name || user.full_name || '', 
              phone: order.billing_phone || order.phone || user.phone || '' 
            }));
          } else {
            setErrorMessage(res.message || 'Could not load existing order.');
            setStep('error');
          }
          setIsProcessing(false);
        };
        fetchOrder();
      } else {
        // Load saved form data from previous attempt if it exists
        const savedFormData = localStorage.getItem('ak23_checkout_form');
        if (savedFormData) {
          setFormData(JSON.parse(savedFormData));
        } else {
          setFormData(prev => ({ 
            ...prev, 
            email: user.email || '', 
            fullName: user.name || user.full_name || '', 
            phone: user.phone || '' 
          }));
        }
      }
    } catch (_) { 
      const currentPath = window.location.pathname + window.location.search;
      navigate(`/auth?redirect=${encodeURIComponent(currentPath)}`); 
    }
    return () => { document.body.style.backgroundColor = originalBg; };
  }, [navigate, existingOrderId]);

  // Persist form data to handle session interruptions
  useEffect(() => {
    if (formData.email || formData.fullName || formData.phone) {
      localStorage.setItem('ak23_checkout_form', JSON.stringify(formData));
    }
  }, [formData]);

  if (!existingOrderId && cart.length === 0 && step === 'details') { 
    return (
      <div className="min-h-screen flex items-center justify-center bg-white">
        <div className="text-center">
          <h2 className="text-2xl font-black mb-4">Cart is empty</h2>
          <button onClick={() => navigate('/products')} className="px-8 py-3 bg-slate-900 text-white rounded-xl font-bold">Go Shopping</button>
        </div>
      </div>
    ); 
  }

  const subtotalTZS = existingOrder ? Number(existingOrder.total_tzs) : totalPriceTZS;
  const finalTzs = Math.max(0, subtotalTZS);

  const handlePlaceOrder = async () => {
    setIsProcessing(true); setStep('processing');
    try {
      const uStr = localStorage.getItem('ak23_user');
      const user = uStr ? JSON.parse(uStr) : null;
      const orderCurrency = currency === 'USD' ? 'USD' : 'TZS';
      
      let orderId = existingOrderId;
      let serverTotalTzs = finalTzs;

      if (!orderId) {
        const orderPayload = {
          user_id: user?.id, email: formData.email, full_name: formData.fullName,
          items: cart.map(i => ({ product_id: i.id, quantity: i.quantity })),
          currency: orderCurrency, payment_method: paymentMethod, coupon_code: '',
          affiliate_ref: getAffiliateRef(), phone: formData.phone
        };
        
        const res = await api.orders.create(orderPayload);
        if (!res.success && !res.order_id) throw new Error(res.error || 'Order failed');
        orderId = res.data?.order_id || res.order_id;
        serverTotalTzs = Number(res.data?.total_tzs ?? (res as any).total_tzs ?? finalTzs);
      }

      if (paymentMethod === 'mobile_money') {
        const p = await api.payments.selcomPush(orderId!, formData.phone, serverTotalTzs, 'wallet', formData.email, formData.fullName);
        if (p.success) {
          setPollingOrderId(orderId!); setStep('polling'); setIsProcessing(false);
          let attempts = 0;
          const interval = setInterval(async () => {
            attempts++;
            try {
              const s = await api.payments.selcomQuery(orderId!);
              if (s.data?.payment_status === 'completed') {
                clearInterval(interval); 
                if (!existingOrderId) clearCart(); 
                localStorage.removeItem('ak23_checkout_form');
                if (user) {
                  const itemIds = existingItems.length > 0 ? existingItems.map(i => i.product_id) : cart.map(i => i.id);
                  addToPurchased(itemIds); 
                }
                setStep('success');
              } else if (s.data?.payment_status === 'failed') { clearInterval(interval); setErrorMessage('Declined'); setStep('error'); }
              else if (attempts > 40) { clearInterval(interval); setErrorMessage('Timed out'); setStep('error'); }
            } catch(e){}
          }, 6000);
        } else throw new Error(p.error || 'Push failed');
      } else if (paymentMethod === 'card') {
        const c = await api.payments.selcomCheckout({ order_id: orderId!, amount: serverTotalTzs, buyer_email: formData.email, buyer_name: formData.fullName, buyer_phone: formData.phone || '', payment_methods: 'ALL', no_of_items: cart.length });
        if (c.success && c.data?.payment_gateway_url) { window.location.href = c.data.payment_gateway_url; return; }
        else throw new Error(c.error || 'Gateway error');
      } else {
         // Mock scan to pay logic or fallback
         throw new Error("Scan to pay not fully integrated yet.");
      }
      document.cookie = 'affiliate_id=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/;';
    } catch (err: any) { setErrorMessage(err.message); setStep('error'); }
    finally { setIsProcessing(false); }
  };

  if (step === 'success') {
    return (
      <div className="fixed inset-0 bg-white z-[100] flex items-center justify-center p-6">
        <motion.div initial={{opacity:0, scale:0.9}} animate={{opacity:1, scale:1}} className="max-w-md w-full text-center">
          <CheckCircle className="w-20 h-20 text-emerald-500 mx-auto mb-6" />
          <h1 className="text-3xl font-black text-[#FBB034] uppercase italic tracking-tighter mb-4">Confirmed!</h1>
          <p className="text-[#FBB034]/60 mb-10">Your digital assets are ready in your dashboard.</p>
          <button onClick={() => navigate('/dashboard/library')} className="w-full py-4 bg-[#FBB034] text-white rounded-2xl font-black uppercase italic tracking-tighter shadow-lg">Go to Dashboard</button>
        </motion.div>
      </div>
    );
  }

  if (step === 'polling') {
    return (
      <div className="fixed inset-0 bg-white z-[100] flex items-center justify-center p-6">
        <div className="max-w-md w-full text-center">
          <Smartphone className="w-16 h-16 text-[#FBB034] mx-auto mb-6" />
          <h2 className="text-2xl font-black text-[#FBB034] uppercase italic tracking-tighter mb-2">Check Phone</h2>
          <p className="text-[#FBB034]/60 mb-8 font-medium">Authorizing TZS {finalTzs.toLocaleString()}...</p>
          <div className="flex flex-col items-center gap-4">
            <Loader2 className="w-6 h-6 animate-spin text-[#FBB034]/30" />
          </div>
        </div>
      </div>
    );
  }

  return (
    <div className="min-h-screen bg-[#f8f9fa] text-black font-sans py-8 lg:py-16 px-4">
      <div className="max-w-6xl mx-auto flex flex-col lg:flex-row gap-8 lg:gap-12">
        
        {/* Left Column */}
        <div className="flex-1 space-y-6">
          
          {/* Header Card */}
          <div className="bg-[#fff7ed] border border-[#FBB034]/20 rounded-2xl p-5 flex items-center justify-between">
            <div className="flex gap-4 items-center">
              <div className="px-3 py-1.5 border border-[#FBB034]/30 bg-white rounded-full text-[10px] font-black text-[#FBB034] tracking-wider uppercase shadow-sm">
                Verified Gateway
              </div>
              <div className="flex flex-col">
                <span className="text-[#FBB034] font-black text-xs uppercase tracking-widest">AK23 TECHNOLOGY</span>
                <span className="text-black font-black text-sm uppercase tracking-tight">SECURE CHECKOUT</span>
              </div>
            </div>
            <div className="bg-[#ea580c] text-white px-3 py-1 rounded-full text-xs font-black">
              #{orderNumber}
            </div>
          </div>

          <AnimatePresence mode="wait">
             {step === 'details' && (
                <motion.div key="details" initial={{ opacity: 0, y: 10 }} animate={{ opacity: 1, y: 0 }} className="space-y-4">
                    
                    {/* Method: Mobile Money */}
                    <div 
                      className={`border-2 transition-all p-5 shadow-sm overflow-hidden cursor-pointer ${paymentMethod === 'mobile_money' ? 'border-[#FBB034] rounded-[2rem] bg-white' : 'border-white bg-white hover:border-slate-200 rounded-[1.5rem]'}`}
                      onClick={() => setPaymentMethod('mobile_money')}
                    >
                      <div className="flex items-center justify-between">
                         <div className="flex items-center gap-4">
                           <div className={`w-12 h-12 rounded-xl flex flex-col items-center justify-center ${paymentMethod === 'mobile_money' ? 'bg-[#fff7ed] text-[#ea580c]' : 'bg-slate-50 text-slate-400'}`}>
                              <Smartphone className="w-5 h-5" />
                           </div>
                           <div className="flex flex-col">
                              <span className="text-sm font-black text-black">Mobile Money</span>
                              <span className="text-xs text-slate-500">Bofya kulipa kwa mitandao ya simu:</span>
                           </div>
                         </div>
                         <div className="flex items-center gap-3">
                            <span className="px-3 py-1 bg-emerald-50 text-emerald-600 rounded-full text-[10px] font-black tracking-widest uppercase">Push USSD</span>
                            <div className="w-2 h-2 rounded-full bg-black"></div>
                         </div>
                      </div>

                      {/* Expanded Mobile Money Section */}
                      {paymentMethod === 'mobile_money' && (
                         <motion.div initial={{ opacity: 0, height: 0 }} animate={{ opacity: 1, height: 'auto' }} className="mt-6 pt-6 border-t border-slate-100">
                            <div className="flex gap-4 sm:gap-6 mb-6">
                               <img src={mpesaLogo} alt="M-Pesa" className="h-16 md:h-18 w-auto object-contain bg-white rounded-xl shadow-md p-2 border border-slate-100" />
                               <img src={mixxLogo} alt="Mixx" className="h-16 md:h-18 w-auto object-contain bg-white rounded-xl shadow-md p-2 border border-slate-100" />
                               <img src={airtelLogo} alt="Airtel Money" className="h-16 md:h-18 w-auto object-contain bg-white rounded-xl shadow-md p-2 border border-slate-100" />
                               <img src={halopesaLogo} alt="HaloPesa" className="h-16 md:h-18 w-auto object-contain bg-white rounded-xl shadow-md p-2 border border-slate-100" />
                            </div>
                            <div className="space-y-2 mb-6">
                               <label className="text-xs font-black text-black">Phone Number</label>
                               <input 
                                 type="tel" 
                                 value={formData.phone} 
                                 onChange={e => setFormData({...formData, phone: e.target.value})} 
                                 className="w-full bg-[#f8f9fa] border-none rounded-xl p-4 text-sm font-bold text-slate-600 focus:ring-2 focus:ring-[#FBB034]/50 outline-none placeholder:text-slate-400" 
                                 placeholder="0XX XXX XXX XXX" 
                               />
                            </div>
                            <button onClick={handlePlaceOrder} className="w-full py-4 bg-[#ea580c] text-white rounded-xl font-black text-lg shadow-lg shadow-orange-500/20 active:scale-95 transition-all flex items-center justify-center gap-3">
                               <Wallet className="w-5 h-5" /> Pay TZS {finalTzs.toLocaleString()}
                            </button>
                         </motion.div>
                      )}
                    </div>

                    {/* Method: Card */}
                    <div 
                      className={`border-2 transition-all p-5 shadow-sm overflow-hidden cursor-pointer ${paymentMethod === 'card' ? 'border-[#FBB034] rounded-[2rem] bg-white' : 'border-white bg-white hover:border-slate-200 rounded-[1.5rem]'}`}
                      onClick={() => setPaymentMethod('card')}
                    >
                      <div className="flex items-center justify-between">
                         <div className="flex items-center gap-4">
                           <div className={`w-12 h-12 rounded-xl flex flex-col items-center justify-center ${paymentMethod === 'card' ? 'bg-[#fff7ed] text-[#ea580c]' : 'bg-slate-50 text-blue-500'}`}>
                              <CreditCard className="w-5 h-5" />
                           </div>
                           <div className="flex flex-col">
                              <span className="text-sm font-black text-black">Credit / Debit Card</span>
                              <span className="text-xs text-slate-500">Visa & Mastercard</span>
                           </div>
                         </div>
                         {paymentMethod === 'card' && <div className="w-2 h-2 rounded-full bg-black"></div>}
                      </div>

                      {/* Expanded Card Section */}
                      {paymentMethod === 'card' && step === 'details' && (
                          <motion.div initial={{ opacity: 0, height: 0 }} animate={{ opacity: 1, height: 'auto' }} className="mt-6 pt-6 border-t border-slate-100">
                              <div className="flex gap-4 sm:gap-6 mb-6">
                                 <img src={visaLogo} alt="Visa / Mastercard" className="h-16 md:h-18 w-auto object-contain bg-white rounded-xl shadow-md p-2 border border-slate-100" />
                              </div>
                              <button onClick={handlePlaceOrder} className="w-full py-4 bg-[#ea580c] text-white rounded-xl font-black text-lg shadow-lg shadow-orange-500/20 active:scale-95 transition-all flex items-center justify-center gap-3">
                                 <Wallet className="w-5 h-5" /> Pay via Gateway
                              </button>
                          </motion.div>
                      )}
                    </div>


                    {/* Method: Scan */}
                    <div 
                      className={`border-2 transition-all p-5 shadow-sm overflow-hidden cursor-pointer flex items-center justify-between relative ${paymentMethod === 'scan' ? 'border-[#FBB034] rounded-[2rem] bg-white' : 'border-white bg-white hover:border-slate-200 rounded-[1.5rem]'}`}
                      onClick={() => setPaymentMethod('scan')}
                    >
                         <div className="flex items-center gap-4">
                           <div className={`w-12 h-12 rounded-xl flex flex-col items-center justify-center ${paymentMethod === 'scan' ? 'bg-[#fff7ed] text-[#ea580c]' : 'bg-slate-50 text-purple-500'}`}>
                              <QrCode className="w-5 h-5" />
                           </div>
                           <div className="flex flex-col items-start gap-1">
                              <span className="text-sm font-black text-black leading-none">Scan to Pay</span>
                              <span className="text-xs text-slate-500 mb-1">Safcom Pay / Gift Code</span>
                              <span className="px-2 py-0.5 bg-orange-100 text-orange-600 rounded-[4px] text-[8px] font-black tracking-widest uppercase">New Tip</span>
                           </div>
                         </div>
                         {paymentMethod === 'scan' && <div className="w-2 h-2 rounded-full bg-black"></div>}
                    </div>

                 </motion.div>
             )}

             {step === 'processing' && (
                 <div className="flex flex-col items-center justify-center h-48 py-20 text-center bg-white rounded-3xl mt-4 border border-slate-100">
                    <Loader2 className="w-12 h-12 text-[#ea580c] animate-spin mb-4" />
                    <h2 className="text-xl font-black uppercase tracking-tighter">Connecting Gateway...</h2>
                 </div>
             )}

             {step === 'error' && (
                 <div className="text-center py-10 bg-white rounded-3xl mt-4 border border-red-100">
                    <AlertCircle className="w-16 h-16 text-red-500 mx-auto mb-4" />
                    <h2 className="text-xl font-black uppercase tracking-tighter mb-2 text-black">Transaction Error</h2>
                    <p className="text-slate-500 text-sm font-bold mb-8">{errorMessage}</p>
                    <button onClick={() => setStep('details')} className="px-10 py-4 bg-slate-900 text-white rounded-xl font-black uppercase tracking-tighter">Try Again</button>
                 </div>
             )}
          </AnimatePresence>

          {/* Footer Label */}
          <div className="flex items-center gap-2 pt-6 pl-4 opacity-60">
             <ShieldCheck className="w-4 h-4 text-emerald-600" />
             <span className="text-[10px] font-black text-slate-600 tracking-wider">PCI-DSS COMPLIANT GATEWAY</span>
          </div>

        </div>

        {/* Right Column: Order Summary */}
        <div className="lg:w-[400px]">
           <div className="bg-white rounded-[2rem] p-8 shadow-sm">
             <div className="flex items-center justify-between mb-8">
               <h3 className="text-2xl font-black text-black">Order Summary</h3>
               <span className="text-sm font-black text-[#ea580c]">#{orderNumber}</span>
             </div>

             {/* Items */}
              <div className="space-y-6 mb-8 border-b border-slate-100 pb-8">
                {(existingItems.length > 0 ? existingItems : cart).map((item, i) => (
                  <div key={i} className="flex gap-4 items-center relative">
                    <div className="relative">
                       <div className="w-14 h-14 bg-black rounded-lg overflow-hidden border border-slate-100">
                          <img src={item.image_url} alt={item.name} className="w-full h-full object-cover opacity-90" />
                       </div>
                       <div className="absolute -top-2 -right-2 w-5 h-5 bg-[#ea580c] text-white rounded-full flex items-center justify-center text-[10px] font-black border border-white">
                          {item.quantity || 1}
                       </div>
                    </div>
                    <div className="flex-1 min-w-0">
                       <h4 className="text-sm font-black text-black leading-tight line-clamp-2">{item.name}</h4>
                       <p className="text-xs text-slate-500 mb-1">{item.category_name || 'Digital Asset'}</p>
                       <p className="text-xs text-slate-400">TZS {Number(item.product_price_tzs || item.price_tzs || 0).toLocaleString()}</p>
                    </div>
                    <div className="text-lg font-black text-black shadow-sm bg-slate-50 px-3 py-1 rounded-lg border border-slate-100">
                       {item.quantity || 1}
                    </div>
                  </div>
                ))}
              </div>

             {/* Total Amount Only */}
             <div className="flex items-end justify-between mb-8 mt-2">
                <div className="flex flex-col">
                   <span className="text-xl font-black text-black">Total <br />Amount</span>
                   <span className="text-xs text-slate-400 mt-2 font-medium">Local taxes<br />included</span>
                </div>
                <div className="flex flex-col items-end pt-5">
                   <span className="text-3xl font-black text-[#ea580c]">TZS</span>
                   <span className="text-3xl font-black text-[#ea580c]">{finalTzs.toLocaleString()}</span>
                </div>
             </div>

             {/* Security Badge */}
             <div className="bg-emerald-50 rounded-2xl p-4 flex gap-3 text-emerald-800 border border-emerald-100">
                <Info className="w-5 h-5 shrink-0" />
                <div className="flex flex-col">
                   <span className="text-xs font-black">Authorized by Selcom.</span>
                   <span className="text-xs font-medium text-emerald-600/80">Your sensitive data is never stored.</span>
                </div>
             </div>

           </div>
        </div>
      </div>
    </div>
  );
}
