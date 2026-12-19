import { useEffect, useState } from 'react';
import { motion } from 'motion/react';
import { Tv, TrendingUp, Sparkles, AlertCircle } from 'lucide-react';
import { api } from '../../services/api';
import { AdCard } from '../../components/ads/AdCard';

export function AdsLanding() {
    const [campaigns, setCampaigns] = useState<any[]>([]);
    const [featured, setFeatured] = useState<any[]>([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        document.title = "Advertising Campaigns | AK23 Studio Kits";
        const fetchAds = async () => {
            try {
                const res = await api.ads.getAll({ status: 'published', limit: 50 });
                if (res.success && res.data) {
                    setCampaigns(res.data.filter((ad: any) => !ad.featured));
                    setFeatured(res.data.filter((ad: any) => ad.featured));
                } else {
                    setError('Failed to load campaigns.');
                }
            } catch (err) {
                setError('A network error occurred.');
            } finally {
                setLoading(false);
            }
        };
        fetchAds();
    }, []);

    if (loading) {
        return (
            <div className="min-h-[60vh] flex items-center justify-center">
                <div className="animate-spin rounded-full h-12 w-12 border-b-2 border-[#FBB034]"></div>
            </div>
        );
    }

    if (error) {
        return (
            <div className="min-h-[60vh] flex flex-col items-center justify-center text-center px-4">
                <AlertCircle className="w-16 h-16 text-red-500 mb-4" />
                <h2 className="text-2xl font-bold mb-2">Oops! Something went wrong</h2>
                <p className="text-white/60">{error}</p>
            </div>
        );
    }

    return (
        <div className="min-h-screen bg-background">
            {/* Hero Section */}
            <section className="relative overflow-hidden py-8 md:py-12 bg-[#0a0a0c]">
                <div className="absolute inset-0 bg-[url('/assets/images/grid-pattern.svg')] opacity-5"></div>
                <div className="absolute top-0 right-0 w-full md:w-1/2 h-full bg-[#FBB034]/10 blur-[100px] md:blur-[120px] rounded-full pointer-events-none"></div>
                
                <div className="container mx-auto px-4 relative z-10">
                    <motion.div
                        initial={{ opacity: 0, y: 20 }}
                        animate={{ opacity: 1, y: 0 }}
                        className="max-w-3xl text-center mx-auto"
                    >
                        <div className="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-[#FBB034]/10 text-[#FBB034] text-xs font-bold mb-4 border border-[#FBB034]/20">
                            <Tv className="w-4 h-4" />
                            Ads Manager
                        </div>
                        <h1 className="text-3xl md:text-4xl lg:text-5xl font-black tracking-tight">
                            Latest <span className="text-[#FBB034]">Campaigns</span>
                        </h1>
                    </motion.div>
                </div>
            </section>

            <div className="container mx-auto px-4 py-8">
                {/* Featured Ads */}
                {featured.length > 0 && (
                    <div className="mb-16 md:mb-20">
                        <div className="flex items-center gap-3 mb-6 md:mb-8">
                            <Sparkles className="w-6 h-6 text-[#FBB034]" />
                            <h2 className="text-2xl md:text-3xl font-black uppercase tracking-tight">Featured</h2>
                        </div>
                        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
                            {featured.map((ad, idx) => (
                                <AdCard key={ad.id || idx} ad={ad} />
                            ))}
                        </div>
                    </div>
                )}

                {/* All Campaigns */}
                <div>
                    <div className="flex items-center gap-3 mb-6 md:mb-8">
                        <TrendingUp className="w-6 h-6 text-white/60" />
                        <h2 className="text-2xl md:text-3xl font-black uppercase tracking-tight">All Campaigns</h2>
                    </div>
                    
                    {campaigns.length === 0 && featured.length === 0 ? (
                        <div className="text-center py-20 bg-[#111115] rounded-2xl border border-white/5">
                            <Tv className="w-12 h-12 text-white/20 mx-auto mb-4" />
                            <h3 className="text-xl font-bold mb-2">No Campaigns Found</h3>
                            <p className="text-white/50">Check back later for new promotional content.</p>
                        </div>
                    ) : (
                        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
                            {campaigns.map((ad, idx) => (
                                <AdCard key={ad.id || idx} ad={ad} />
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}
