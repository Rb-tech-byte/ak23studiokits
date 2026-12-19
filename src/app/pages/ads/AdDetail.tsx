import { useEffect, useState } from 'react';
import { useParams, Link } from 'react-router';
import { motion } from 'motion/react';
import { ArrowLeft, Play, ExternalLink, Calendar, MessageCircle, AlertCircle } from 'lucide-react';
import { api } from '../../services/api';
import { AdVideoPlayer } from '../../components/ads/AdVideoPlayer';
import { AdCard } from '../../components/ads/AdCard';
import { getAbsoluteUrl } from '../../utils/url';

export function AdDetail() {
    const { slug } = useParams();
    const [ad, setAd] = useState<any>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        if (!slug) return;
        
        window.scrollTo(0, 0);
        const fetchDetail = async () => {
            setLoading(true);
            try {
                const res = await api.ads.getBySlug(slug);
                if (res.success && res.data) {
                    setAd(res.data);
                    document.title = `${res.data.title} | AK23 Studio Kits`;
                    // Track view
                    api.ads.track(res.data.id, 'view').catch(() => {});
                } else {
                    setError('Campaign not found.');
                }
            } catch (err) {
                setError('Failed to load campaign.');
            } finally {
                setLoading(false);
            }
        };
        fetchDetail();
    }, [slug]);

    const handleCtaClick = () => {
        if (ad) api.ads.track(ad.id, 'click').catch(() => {});
    };

    const handleWhatsappClick = () => {
        if (ad) api.ads.track(ad.id, 'whatsapp_click').catch(() => {});
    };

    if (loading) {
        return (
            <div className="min-h-screen flex items-center justify-center bg-background">
                <div className="animate-spin rounded-full h-12 w-12 border-b-2 border-[#FBB034]"></div>
            </div>
        );
    }

    if (error || !ad) {
        return (
            <div className="min-h-screen flex flex-col items-center justify-center bg-background px-4">
                <AlertCircle className="w-16 h-16 text-red-500 mb-4" />
                <h2 className="text-2xl font-bold mb-4">{error}</h2>
                <Link to="/ads" className="px-6 py-3 bg-white/10 hover:bg-white/20 rounded-xl transition-colors font-bold">
                    Back to Campaigns
                </Link>
            </div>
        );
    }

    const whatsappUrl = ad.whatsapp_enabled && ad.whatsapp_number
        ? `https://wa.me/${ad.whatsapp_number}?text=${encodeURIComponent(ad.whatsapp_message || 'Hello')}`
        : null;

    return (
        <div className="min-h-screen bg-background pb-20">
            <div className="container mx-auto px-4 pt-12">
                <Link to="/ads" className="inline-flex items-center gap-2 text-white/50 hover:text-white mb-8 transition-colors">
                    <ArrowLeft className="w-4 h-4" /> Back to Campaigns
                </Link>

                <div className="grid grid-cols-1 lg:grid-cols-3 gap-10">
                    {/* Main Content Column */}
                    <div className="lg:col-span-2 space-y-8">
                        {/* Video Player */}
                        <motion.div 
                            initial={{ opacity: 0, y: 20 }}
                            animate={{ opacity: 1, y: 0 }}
                            className="bg-[#111115] rounded-3xl overflow-hidden border border-white/5 shadow-2xl p-1"
                        >
                            <AdVideoPlayer 
                                videoType={ad.video_type} 
                                videoUrl={ad.video_type === 'upload' ? getAbsoluteUrl(ad.video_url) : ad.video_url} 
                                thumbnail={ad.thumbnail ? getAbsoluteUrl(ad.thumbnail) : undefined}
                            />
                        </motion.div>

                        {/* Title & Meta */}
                        <motion.div 
                            initial={{ opacity: 0 }}
                            animate={{ opacity: 1 }}
                            transition={{ delay: 0.2 }}
                            className="space-y-4"
                        >
                            <div className="flex flex-wrap items-center gap-3">
                                <span className="px-3 py-1 bg-[#FBB034]/10 text-[#FBB034] text-xs font-black uppercase tracking-widest rounded-lg border border-[#FBB034]/20">
                                    {ad.platform}
                                </span>
                                {ad.featured === 1 && (
                                    <span className="px-3 py-1 bg-white/10 text-white text-xs font-black uppercase tracking-widest rounded-lg border border-white/20">
                                        Featured
                                    </span>
                                )}
                                <span className="text-white/40 text-sm flex items-center gap-1.5 ml-auto">
                                    <Calendar className="w-4 h-4" /> 
                                    {new Date(ad.created_at).toLocaleDateString()}
                                </span>
                            </div>
                            
                            <h1 className="text-3xl md:text-4xl font-black">{ad.title}</h1>
                            
                            {ad.short_description && (
                                <p className="text-xl text-white/70 leading-relaxed font-light">
                                    {ad.short_description}
                                </p>
                            )}
                        </motion.div>

                        {/* Full Description */}
                        {ad.full_description && (
                            <div className="prose prose-invert prose-p:text-white/60 prose-headings:text-white max-w-none mt-8 pt-8 border-t border-white/5">
                                <div dangerouslySetInnerHTML={{ __html: ad.full_description }} />
                            </div>
                        )}

                        {/* Gallery */}
                        {ad.gallery && ad.gallery.length > 0 && (
                            <div className="mt-12 pt-8 border-t border-white/5">
                                <h3 className="text-xl font-bold mb-6">Gallery</h3>
                                <div className="grid grid-cols-2 sm:grid-cols-3 gap-4">
                                    {ad.gallery.map((img: any) => (
                                        <div key={img.id} className="aspect-square rounded-2xl overflow-hidden border border-white/10">
                                            <img src={getAbsoluteUrl(img.image_url)} alt="Gallery Item" className="w-full h-full object-cover hover:scale-110 transition-transform duration-500" />
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>

                    {/* Sidebar / CTA Column */}
                    <motion.div 
                        initial={{ opacity: 0, x: 20 }}
                        animate={{ opacity: 1, x: 0 }}
                        className="lg:col-span-1 space-y-6"
                    >
                        <div className="sticky top-28 bg-[#111115] rounded-3xl p-6 md:p-8 border border-white/5 shadow-2xl">
                            <h3 className="text-lg font-bold mb-6 flex items-center gap-2">
                                <Play className="w-5 h-5 text-[#FBB034]" />
                                Take Action
                            </h3>
                            
                            <div className="space-y-4">
                                {ad.cta_url && (
                                    <a 
                                        href={ad.cta_url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        onClick={handleCtaClick}
                                        className="w-full py-4 bg-[#FBB034] hover:bg-[#F59E0B] text-black font-black text-center rounded-xl transition-colors flex items-center justify-center gap-2 shadow-lg shadow-[#FBB034]/20"
                                    >
                                        {ad.cta_text || 'Visit Link'} <ExternalLink className="w-5 h-5" />
                                    </a>
                                )}

                                {whatsappUrl && (
                                    <a
                                        href={whatsappUrl}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        onClick={handleWhatsappClick}
                                        className="w-full py-4 bg-[#25D366] hover:bg-[#20bd5a] text-white font-black text-center rounded-xl transition-colors flex items-center justify-center gap-2 shadow-lg shadow-[#25D366]/20"
                                    >
                                        <MessageCircle className="w-5 h-5" /> 
                                        {ad.seller_name ? `Chat with ${ad.seller_name}` : 'Chat on WhatsApp'}
                                    </a>
                                )}

                                {!ad.cta_url && !whatsappUrl && (
                                    <div className="p-4 bg-white/5 rounded-xl border border-white/10 text-center text-sm text-white/50">
                                        No active links for this campaign.
                                    </div>
                                )}
                            </div>

                            <div className="mt-8 pt-6 border-t border-white/5">
                                <p className="text-xs text-center text-white/40">
                                    Promoted by AK23 Studio Kits on {ad.platform}
                                </p>
                            </div>
                        </div>
                    </motion.div>
                </div>

                {/* Related Campaigns */}
                {ad.related && ad.related.length > 0 && (
                    <div className="mt-24 pt-12 border-t border-white/10">
                        <h2 className="text-2xl font-black uppercase mb-8 tracking-tight">You Might Also Like</h2>
                        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                            {ad.related.map((relAd: any) => (
                                <AdCard key={relAd.id} ad={relAd} />
                            ))}
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
}
