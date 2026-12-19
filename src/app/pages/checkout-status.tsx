import React, { useEffect, useState } from 'react';
import { useSearchParams, useNavigate, Link } from 'react-router';
import { motion } from 'motion/react';
import { CheckCircle2, XCircle, Loader2, Home, ShoppingBag, ArrowLeft, ShieldCheck } from 'lucide-react';
import api from '../services/api';
import { useCart } from '../context/cart-context';

export const CheckoutStatus = () => {
    const [searchParams] = useSearchParams();
    const navigate = useNavigate();
    const { clearCart } = useCart();
    
    const [status, setStatus] = useState<'verifying' | 'success' | 'error'>('verifying');
    const [message, setMessage] = useState('Verifying your payment status...');
    
    const orderId = searchParams.get('order_id') || searchParams.get('reference');
    const isCancelled = searchParams.get('cancelled') === '1';

    useEffect(() => {
        const originalBg = document.body.style.backgroundColor;
        document.body.style.backgroundColor = '#f8fafc';
        document.body.style.color = '#0f172a';

        if (isCancelled) {
            setStatus('error');
            setMessage('Payment was cancelled. You can try again from the checkout page.');
        } else if (!orderId) {
            setStatus('error');
            setMessage('Invalid session. No order reference found.');
        } else {
            let attempts = 0;
            const maxAttempts = 10;
            const verify = async () => {
                try {
                    const res = await api.payments.selcomQuery(orderId);
                    if (res.data?.payment_status === 'completed') {
                        setStatus('success');
                        setMessage('Payment confirmed! Your items are now available in your library.');
                        clearCart();
                    } else if (res.data?.payment_status === 'failed') {
                        setStatus('error');
                        setMessage('The transaction failed. Please check your card or contact your bank.');
                    } else if (attempts < maxAttempts) {
                        attempts++;
                        setTimeout(verify, 3000);
                    } else {
                        setStatus('error');
                        setMessage('Verification is taking longer than expected. Check your dashboard in a few minutes.');
                    }
                } catch (err) {
                    setStatus('error');
                    setMessage('An error occurred during verification.');
                }
            };
            verify();
        }

        return () => {
            document.body.style.backgroundColor = originalBg;
            document.body.style.color = '';
        };
    }, [orderId, isCancelled, clearCart]);

    return (
        <div className="fixed inset-0 bg-[#f8fafc] flex flex-col font-sans overflow-hidden">
             <header className="h-16 bg-white border-b border-slate-200 flex items-center justify-between px-6 z-50">
                <button onClick={() => navigate('/')} className="flex items-center gap-2 text-[10px] font-black uppercase tracking-widest text-slate-500 hover:text-slate-900 transition-colors">
                    <ArrowLeft className="w-4 h-4" /> Home
                </button>
                <span className="text-sm font-black italic uppercase tracking-tighter text-slate-900">Payment Status</span>
                <div className="w-10 h-10 bg-slate-50 rounded-full flex items-center justify-center border border-slate-200 shadow-sm"><ShieldCheck className="w-5 h-5 text-emerald-600" /></div>
            </header>

            <main className="flex-1 flex items-center justify-center p-6">
                <motion.div 
                    initial={{ opacity: 0, scale: 0.95 }}
                    animate={{ opacity: 1, scale: 1 }}
                    className="max-w-md w-full"
                >
                    <div className="p-10 bg-white border border-slate-200 rounded-[2.5rem] shadow-2xl text-center">
                        {status === 'verifying' && (
                            <div className="flex flex-col items-center py-4">
                                <Loader2 className="w-16 h-16 text-[#FBB034] animate-spin mb-6" />
                                <h2 className="text-2xl font-black uppercase italic tracking-tighter mb-2 text-slate-900">Connecting...</h2>
                                <p className="text-slate-600 text-sm font-medium">{message}</p>
                            </div>
                        )}

                        {status === 'success' && (
                            <div className="flex flex-col items-center">
                                <div className="w-20 h-20 bg-emerald-50 rounded-full flex items-center justify-center mb-6 border-2 border-emerald-100">
                                    <CheckCircle2 className="w-12 h-12 text-emerald-500" />
                                </div>
                                <h2 className="text-3xl font-black uppercase italic tracking-tighter mb-4 text-slate-900">Success!</h2>
                                <p className="text-slate-600 font-medium mb-10 text-sm px-4">{message}</p>
                                <div className="grid gap-3 w-full">
                                    <button onClick={() => navigate('/dashboard/library')} className="w-full py-4 bg-slate-900 text-white font-black uppercase italic tracking-tighter rounded-2xl shadow-xl shadow-slate-900/20 hover:bg-black transition-all">
                                        Access Library
                                    </button>
                                    <button onClick={() => navigate('/')} className="w-full py-4 bg-slate-100 text-slate-600 font-black uppercase italic tracking-tighter rounded-2xl hover:bg-slate-200 transition-colors">
                                        Back Home
                                    </button>
                                </div>
                            </div>
                        )}

                        {status === 'error' && (
                            <div className="flex flex-col items-center">
                                <div className="w-20 h-20 bg-red-50 rounded-full flex items-center justify-center mb-6 border-2 border-red-100">
                                    <XCircle className="w-12 h-12 text-red-500" />
                                </div>
                                <h2 className="text-3xl font-black uppercase italic tracking-tighter mb-4 text-slate-900">Stopped</h2>
                                <p className="text-slate-600 font-medium mb-10 text-sm px-4">{message}</p>
                                <div className="grid gap-3 w-full">
                                    <button onClick={() => navigate('/checkout')} className="w-full py-4 bg-slate-900 text-white font-black uppercase italic tracking-tighter rounded-2xl shadow-xl shadow-slate-900/20 hover:bg-black transition-all">
                                        Try Checkout Again
                                    </button>
                                    <button onClick={() => navigate('/')} className="w-full py-4 bg-slate-100 text-slate-600 font-black uppercase italic tracking-tighter rounded-2xl hover:bg-slate-200 transition-colors">
                                        Back Home
                                    </button>
                                </div>
                            </div>
                        )}
                    </div>
                </motion.div>
            </main>
        </div>
    );
};
