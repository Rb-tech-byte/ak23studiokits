import { useState, useEffect } from 'react';
import { 
  Users, 
  DollarSign, 
  TrendingUp, 
  Link as LinkIcon, 
  Trophy, 
  ArrowUpRight, 
  Copy, 
  CheckCircle,
  Clock,
  ExternalLink,
  ChevronRight,
  ShieldCheck,
  Zap,
  Target,
  AlertCircle
} from 'lucide-react';
import { motion, AnimatePresence } from 'motion/react';
import { useLanguage } from '../context/language-context';
import { useCurrency } from '../context/currency-context';
import api from '../services/api';

interface AffiliateStats {
  totalEarnings: number;
  amountPending: number;
  amountPaid: number;
  totalClicks: number;
  totalSales: number;
  conversionRate: number;
  tier: string;
  nextTier: string;
  progressToNextTier: number;
  affiliateCode: string;
}

interface SaleHistoryItem {
  id: string;
  order_number: string;
  product_name: string;
  order_amount: string;
  commission_amount: string;
  status: string;
  created_at: string;
}

interface LeaderboardItem {
  name: string;
  sales: number;
  earnings: string;
}

export function AffiliateDashboard() {
  const { formatPrice } = useCurrency();
  const { t } = useLanguage();
  const [isAffiliate, setIsAffiliate] = useState(false);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [copied, setCopied] = useState(false);
  
  const [stats, setStats] = useState<AffiliateStats | null>(null);
  const [salesHistory, setSalesHistory] = useState<SaleHistoryItem[]>([]);
  const [leaderboard, setLeaderboard] = useState<LeaderboardItem[]>([]);
  const [productUrl, setProductUrl] = useState('');
  const [generatedLink, setGeneratedLink] = useState('');
  const [genCopied, setGenCopied] = useState(false);

  const fetchAffiliateData = async () => {
    try {
      setIsLoading(true);
      const data = await api.affiliate.getStats();
      
      if (data.success) {
        if (data.data.stats) {
          setIsAffiliate(true);
          setStats(data.data.stats);
          setSalesHistory(data.data.salesHistory || []);
          setLeaderboard(data.data.leaderboard || []);
        } else {
          setIsAffiliate(false);
        }
      } else {
        setError(data.error || data.message || 'Failed to load affiliate data');
      }
    } catch (err) {
      setError('Connection error. Please try again.');
    } finally {
      setIsLoading(false);
    }
  };

  useEffect(() => {
    fetchAffiliateData();
  }, []);

  const handleActivate = async () => {
    try {
      setIsLoading(true);
      const data = await api.affiliate.activate();
      
      if (data.success) {
        await fetchAffiliateData();
      } else {
        alert(data.error || data.message || 'Activation failed');
      }
    } catch (err) {
      alert('Connection error. Please try again.');
    } finally {
      setIsLoading(false);
    }
  };

  const copyToClipboard = () => {
    if (!stats?.affiliateCode) return;
    const referralLink = `${window.location.origin}/?ref=${stats.affiliateCode}`;
    navigator.clipboard.writeText(referralLink);
    setCopied(true);
    setTimeout(() => setCopied(false), 2000);
  };

  const handleGenerateLink = () => {
    if (!productUrl || !stats?.affiliateCode) return;
    
    let url = productUrl.trim();
    if (!url) return;

    // Check if it already has parameters
    if (url.includes('ref=')) {
      // Remove existing ref if any (optional, but cleaner)
      url = url.replace(/([?&])ref=[^&]*(&|$)/, '$1').replace(/[?&]$/, '');
    }

    const separator = url.includes('?') ? '&' : '?';
    setGeneratedLink(`${url}${separator}ref=${stats.affiliateCode}`);
  };

  const copyGeneratedLink = () => {
    if (!generatedLink) return;
    navigator.clipboard.writeText(generatedLink);
    setGenCopied(true);
    setTimeout(() => setGenCopied(false), 2000);
  };

  if (isLoading) {
    return (
      <div className="min-h-[70vh] flex items-center justify-center">
        <div className="w-12 h-12 border-4 border-[#00d9ff] border-t-transparent rounded-full animate-spin"></div>
      </div>
    );
  }

  if (error) {
    return (
      <div className="py-20 text-center">
        <AlertCircle className="h-16 w-16 text-red-500 mx-auto mb-4" />
        <h2 className="text-2xl font-bold mb-4">Error</h2>
        <p className="text-muted-foreground mb-8">{error}</p>
        <button 
          onClick={fetchAffiliateData}
          className="px-8 py-3 bg-[#00d9ff] text-background font-bold rounded-xl"
        >
          Try Again
        </button>
      </div>
    );
  }

  if (!isAffiliate) {
    return (
      <div className="py-12">
        <motion.div 
          initial={{ opacity: 0, y: 20 }}
          animate={{ opacity: 1, y: 0 }}
          className="max-w-4xl mx-auto text-center"
        >
          <div className="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-[#00d9ff]/10 border border-[#00d9ff]/20 text-[#00d9ff] mb-8">
            <Zap className="h-4 w-4" />
            <span className="text-sm font-bold uppercase tracking-wider">Earn with AK23</span>
          </div>
          <h1 className="text-5xl md:text-6xl font-black mb-6 bg-gradient-to-r from-white via-white to-white/50 bg-clip-text text-transparent">
            Join the Premier <br />
            <span className="bg-gradient-to-r from-[#00d9ff] via-[#a855f7] to-[#ff6b35] bg-clip-text text-transparent">
              Affiliate Network
            </span>
          </h1>
          <p className="text-xl text-muted-foreground mb-12 max-w-2xl mx-auto">
            Partner with AK23StudioKits and earn high commissions by promoting the industry's best sound kits and courses.
          </p>

          <div className="grid md:grid-cols-3 gap-6 mb-16">
            {[
              { icon: TrendingUp, title: 'High Commission', desc: 'Starting at 20% per sale, scaling up to 30% for elite partners.' },
              { icon: Target, title: 'Smart Tracking', desc: 'Robust 30-day cookie window ensures you get paid for every lead.' },
              { icon: ShieldCheck, title: 'Real-time Stats', desc: 'Professional dashboard to track clicks, sales, and earnings live.' },
            ].map((feature, i) => (
              <div key={i} className="p-8 rounded-3xl bg-card border border-white/5 hover:border-[#00d9ff]/30 transition-all group">
                <div className="w-14 h-14 rounded-2xl bg-[#00d9ff]/10 flex items-center justify-center mb-6 group-hover:scale-110 transition-transform">
                  <feature.icon className="h-7 w-7 text-[#00d9ff]" />
                </div>
                <h3 className="text-xl font-bold mb-3">{feature.title}</h3>
                <p className="text-sm text-muted-foreground leading-relaxed">{feature.desc}</p>
              </div>
            ))}
          </div>

          <button
            onClick={handleActivate}
            className="px-12 py-5 bg-[#00d9ff] text-background font-black rounded-2xl hover:bg-[#00d9ff]/90 transition-all hover:scale-105 hover:shadow-[0_0_50px_rgba(0,217,255,0.4)]"
          >
            Activate Affiliate Account
          </button>
        </motion.div>
      </div>
    );
  }

  const referralLink = stats ? `${window.location.origin}/?ref=${stats.affiliateCode}` : '';

  return (
    <div className="w-full max-w-7xl mx-auto pb-10">
      {/* Header Section */}
      <div className="relative overflow-hidden border border-white/5 bg-card/30 rounded-3xl backdrop-blur-3xl p-8 mb-8">
        <div className="absolute top-0 right-0 w-1/2 h-full bg-gradient-to-l from-[#00d9ff]/10 to-transparent pointer-events-none" />
        <div className="absolute bottom-0 left-0 w-1/3 h-64 bg-[#a855f7]/5 blur-[120px] pointer-events-none" />
        
        <div className="relative">
          <div className="flex flex-col md:flex-row md:items-center justify-between gap-8">
            <div>
              <div className="flex items-center gap-3 mb-4">
                <div className="px-3 py-1 rounded-full bg-[#00d9ff]/20 border border-[#00d9ff]/30 text-[#00d9ff] text-xs font-bold uppercase tracking-widest">
                  Affiliate Portal
                </div>
                <div className="flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#ffb000]/20 border border-[#ffb000]/30 text-[#ffb000] text-xs font-bold">
                  <Trophy className="h-3 w-3" />
                  {stats?.tier}
                </div>
              </div>
              <p className="text-muted-foreground mt-2">
                Manage your campaigns, track earnings, and grow your music business.
              </p>
            </div>
            
            <div className="flex flex-wrap gap-4">
              <div className="p-4 rounded-2xl bg-white/5 border border-white/10 backdrop-blur-md">
                <p className="text-xs text-muted-foreground uppercase font-bold tracking-widest mb-1">Your Referral Code</p>
                <div className="flex items-center gap-3">
                  <code className="text-lg font-mono text-[#00d9ff] font-bold">{stats?.affiliateCode}</code>
                  <button 
                    onClick={copyToClipboard}
                    className="p-1.5 rounded-lg hover:bg-white/10 transition-colors"
                  >
                    {copied ? <CheckCircle className="h-5 w-5 text-green-400" /> : <Copy className="h-5 w-5" />}
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div className="space-y-12">
        {/* Quick Stats Grid */}
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-12">
          {[
            { label: 'Total Earnings', value: formatPrice(stats?.totalEarnings || 0), icon: DollarSign, color: '#00d9ff' },
            { label: 'Pending Payout', value: formatPrice(stats?.amountPending || 0), icon: Clock, color: '#ffb000' },
            { label: 'Referral Clicks', value: stats?.totalClicks.toLocaleString() || '0', icon: Users, color: '#a855f7' },
            { label: 'Conversion Rate', value: `${stats?.conversionRate}%`, icon: TrendingUp, color: '#00ff9f' },
          ].map((stat, i) => (
            <motion.div
              key={i}
              initial={{ opacity: 0, y: 20 }}
              animate={{ opacity: 1, y: 0 }}
              transition={{ delay: i * 0.1 }}
              className="group p-6 rounded-3xl bg-card border border-white/5 hover:border-white/20 transition-all hover:shadow-2xl"
            >
              <div className="flex items-center justify-between mb-4">
                <div 
                  className="w-12 h-12 rounded-2xl flex items-center justify-center transition-transform group-hover:scale-110"
                  style={{ backgroundColor: `${stat.color}15`, border: `1px solid ${stat.color}30` }}
                >
                  <stat.icon className="h-6 w-6" style={{ color: stat.color }} />
                </div>
                <ArrowUpRight className="h-5 w-5 text-muted-foreground/30 group-hover:text-muted-foreground transition-colors" />
              </div>
              <p className="text-xs font-bold text-muted-foreground uppercase tracking-widest mb-1">{stat.label}</p>
              <h3 className="text-3xl font-black">{stat.value}</h3>
            </motion.div>
          ))}
        </div>

        {/* Main Content Areas */}
        <div className="grid lg:grid-cols-3 gap-8">
          
          {/* Left Column: Tools & History */}
          <div className="lg:col-span-2 space-y-8">
            
            {/* Link Generator */}
            <section className="p-8 rounded-[40px] bg-gradient-to-br from-[#00d9ff]/10 via-transparent to-transparent border border-white/5">
              <h2 className="text-2xl font-black mb-6 flex items-center gap-3">
                <LinkIcon className="h-6 w-6 text-[#00d9ff]" />
                Referral Tools
              </h2>
              
              <div className="space-y-6">
                <div>
                  <label className="block text-sm font-bold text-muted-foreground mb-3 px-1">Main Referral Link</label>
                  <div className="flex gap-2">
                    <input 
                      readOnly 
                      value={referralLink}
                      className="flex-1 bg-background/50 border border-white/10 rounded-2xl px-5 py-4 text-sm focus:outline-none focus:border-[#00d9ff]/50 transition-colors"
                    />
                    <button 
                      onClick={copyToClipboard}
                      className="px-6 rounded-2xl bg-[#00d9ff] text-background font-bold transition-transform hover:scale-105 active:scale-95 flex items-center gap-2"
                    >
                      {copied ? <CheckCircle className="h-5 w-5" /> : <Copy className="h-5 w-5" />}
                      {copied ? 'Copied' : 'Copy'}
                    </button>
                  </div>
                </div>

                <div className="pt-6 border-t border-white/5">
                  <h3 className="text-lg font-bold mb-4">Generate Product Link</h3>
                  <div className="flex gap-2">
                    <input 
                      placeholder="Paste product page URL here..."
                      value={productUrl}
                      onChange={(e) => setProductUrl(e.target.value)}
                      className="flex-1 bg-background/50 border border-white/10 rounded-2xl px-5 py-4 text-sm focus:outline-none focus:border-[#a855f7]/50 transition-colors"
                    />
                    <button 
                      onClick={handleGenerateLink}
                      className="px-6 rounded-2xl border border-[#a855f7] text-[#a855f7] font-bold hover:bg-[#a855f7]/10 transition-all active:scale-95"
                    >
                      Generate
                    </button>
                  </div>

                  {generatedLink && (
                    <motion.div 
                      initial={{ opacity: 0, y: 10 }}
                      animate={{ opacity: 1, y: 0 }}
                      className="mt-4 p-4 rounded-2xl bg-[#a855f7]/5 border border-[#a855f7]/20 flex items-center gap-3"
                    >
                      <div className="flex-1 min-w-0">
                        <p className="text-[10px] font-black text-[#a855f7] uppercase tracking-widest mb-1">Generated Tracking Link</p>
                        <p className="text-sm font-medium truncate opacity-70">{generatedLink}</p>
                      </div>
                      <button 
                        onClick={copyGeneratedLink}
                        className="px-4 py-2 rounded-xl bg-[#a855f7] text-white text-xs font-bold hover:shadow-[0_4px_15px_rgba(168,85,247,0.3)] transition-all flex items-center gap-2 flex-shrink-0"
                      >
                        {genCopied ? <CheckCircle className="h-3 w-3" /> : <Copy className="h-3 w-3" />}
                        {genCopied ? 'Copied' : 'Copy'}
                      </button>
                    </motion.div>
                  )}
                  <p className="mt-4 text-xs text-muted-foreground flex items-center gap-2">
                    <Zap className="h-3 w-3 text-[#ffb000]" />
                    Affiliates can promote any course, pack or preset using deep links.
                  </p>
                </div>
              </div>
            </section>

            {/* Sales History */}
            <section className="p-8 rounded-[40px] bg-card border border-white/5">
              <div className="flex items-center justify-between mb-8">
                <h2 className="text-2xl font-black flex items-center gap-3">
                  <Clock className="h-6 w-6 text-[#a855f7]" />
                  Internal Sales History
                </h2>
              </div>

              <div className="overflow-x-auto">
                <table className="w-full">
                  <thead>
                    <tr className="text-left text-xs uppercase font-bold text-muted-foreground tracking-widest border-b border-white/5">
                      <th className="pb-4 pt-0">Order ID</th>
                      <th className="pb-4 pt-0">Product</th>
                      <th className="pb-4 pt-0 text-right">Amount</th>
                      <th className="pb-4 pt-0 text-right">Commission</th>
                      <th className="pb-4 pt-0 text-center">Status</th>
                    </tr>
                  </thead>
                  <tbody>
                    {salesHistory.length === 0 ? (
                      <tr>
                        <td colSpan={5} className="py-10 text-center text-muted-foreground">
                          No sales recorded yet.
                        </td>
                      </tr>
                    ) : (
                      salesHistory.map((sale) => (
                        <tr key={sale.id} className="group hover:bg-white/[0.02] transition-colors border-b border-white/5">
                          <td className="py-4 font-mono text-sm">{sale.order_number}</td>
                          <td className="py-4">
                            <p className="text-sm font-bold group-hover:text-[#00d9ff] transition-colors">{sale.product_name}</p>
                            <p className="text-[10px] text-muted-foreground">{new Date(sale.created_at).toLocaleDateString()}</p>
                          </td>
                          <td className="py-4 text-right text-sm">{formatPrice(sale.order_amount)}</td>
                          <td className="py-4 text-right text-sm font-black text-[#00ff9f]">
                            +{formatPrice(sale.commission_amount)}
                          </td>
                          <td className="py-4 px-4">
                            <div className={`mx-auto w-fit px-2.5 py-1 rounded-full text-[10px] font-black uppercase tracking-widest border ${
                              sale.status === 'paid' ? 'bg-green-500/10 text-green-400 border-green-500/20' :
                              sale.status === 'approved' ? 'bg-[#00d9ff]/10 text-[#00d9ff] border-[#00d9ff]/20' :
                              'bg-yellow-500/10 text-yellow-400 border-yellow-500/20'
                            }`}>
                              {sale.status}
                            </div>
                          </td>
                        </tr>
                      ))
                    )}
                  </tbody>
                </table>
              </div>
            </section>
          </div>

          {/* Right Column: Tiers & Leaderboard */}
          <div className="space-y-8">
            
            {/* Rewards Tiers */}
            <section className="p-8 rounded-[40px] bg-gradient-to-br from-[#a855f7]/10 via-transparent to-transparent border border-white/5">
              <h2 className="text-2xl font-black mb-6 flex items-center gap-3">
                <ShieldCheck className="h-6 w-6 text-[#a855f7]" />
                Program Tier
              </h2>
              
              <div className="mb-8">
                <div className="flex justify-between items-end mb-3">
                  <p className="text-sm font-bold">{stats?.tier}</p>
                  <p className="text-xs text-muted-foreground">{stats?.progressToNextTier}% to {stats?.nextTier}</p>
                </div>
                <div className="h-3 w-full bg-white/5 rounded-full overflow-hidden border border-white/10">
                  <motion.div 
                    initial={{ width: 0 }}
                    animate={{ width: `${stats?.progressToNextTier}%` }}
                    className="h-full bg-gradient-to-r from-[#a855f7] to-[#00d9ff]"
                  />
                </div>
              </div>

              <div className="space-y-4">
                {[
                  { name: 'Starter', rate: '20%', active: stats?.tier === 'Starter Affiliate' },
                  { name: 'Pro', rate: '25%', active: stats?.tier === 'Pro Affiliate' },
                  { name: 'Elite', rate: '30%', active: stats?.tier === 'Elite Affiliate' },
                ].map((tier, i) => (
                  <div 
                    key={i} 
                    className={`p-4 rounded-2xl flex items-center justify-between border ${
                      tier.active ? 'bg-white/5 border-[#a855f7]/50 ring-1 ring-[#a855f7]/20 shadow-lg' : 'bg-transparent border-white/5 opacity-50'
                    }`}
                  >
                    <div className="flex items-center gap-3">
                      <div className={`w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold ${
                        tier.active ? 'bg-[#a855f7] text-white' : 'bg-white/10'
                      }`}>
                        {i + 1}
                      </div>
                      <span className="font-bold">{tier.name}</span>
                    </div>
                    <span className="text-lg font-black text-[#a855f7]">{tier.rate}</span>
                  </div>
                ))}
              </div>
            </section>

            {/* Leaderboard */}
            <section className="p-8 rounded-[40px] bg-card border border-white/5">
              <h2 className="text-2xl font-black mb-8 flex items-center gap-3">
                <Trophy className="h-6 w-6 text-[#ffb000]" />
                Top Performers
              </h2>

              <div className="space-y-6">
                {leaderboard.map((user, i) => (
                  <div 
                    key={i} 
                    className="flex items-center gap-4"
                  >
                    <div className="text-xs font-bold text-muted-foreground w-4 text-center">
                      {i + 1}
                    </div>
                    <div className="w-10 h-10 rounded-xl bg-white/5 flex items-center justify-center text-xl shadow-inner">
                      {['🎧', '🎹', '💎', '🔥', '🌟'][i] || '✨'}
                    </div>
                    <div className="flex-1 min-w-0">
                      <p className="font-bold truncate">
                        {user.name} 
                      </p>
                      <p className="text-[10px] text-muted-foreground uppercase font-bold">{user.sales} Sales</p>
                    </div>
                    <div className="text-sm font-black text-right">
                      {formatPrice(user.earnings)}
                    </div>
                  </div>
                ))}
              </div>
            </section>
          </div>
        </div>
      </div>

      {/* Social Sharing Floating CTA */}
      <div className="fixed bottom-10 left-1/2 -translate-x-1/2 z-40">
        <div className="px-6 py-4 rounded-full bg-background/80 backdrop-blur-2xl border border-white/10 shadow-3xl flex items-center gap-6">
          <p className="hidden md:block text-xs font-black uppercase tracking-widest text-[#00d9ff]">Share Your Link</p>
          <div className="flex gap-4">
            <button className="w-10 h-10 rounded-full bg-[#1877F2] flex items-center justify-center hover:scale-110 transition-transform shadow-lg">
              <span className="text-white font-black text-lg">f</span>
            </button>
            <button className="w-10 h-10 rounded-full bg-[#25D366] flex items-center justify-center hover:scale-110 transition-transform shadow-lg">
              <span className="text-white">
                <ExternalLink className="h-5 w-5" />
              </span>
            </button>
            <button className="w-10 h-10 rounded-full bg-[#0088cc] flex items-center justify-center hover:scale-110 transition-transform shadow-lg">
              <span className="text-white font-black">T</span>
            </button>
            <button className="w-10 h-10 rounded-full bg-white flex items-center justify-center hover:scale-110 transition-transform shadow-lg" onClick={copyToClipboard}>
              <LinkIcon className="h-5 w-5 text-black" />
            </button>
          </div>
        </div>
      </div>
    </div>
  );
}
