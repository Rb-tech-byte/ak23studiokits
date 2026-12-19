import { Link } from 'react-router';
import { motion } from 'motion/react';
import { Play, Eye, BarChart3, Mic2 } from 'lucide-react';
import { getAbsoluteUrl } from '../../utils/url';

interface MicCardProps {
  mic: {
    id: number;
    name: string;
    slug: string;
    brand: string;
    mic_type: string;
    price: number;
    price_formatted: string;
    short_description: string;
    image: string | null;
    featured?: number;
    badge?: string;
    in_stock?: number;
    buy_url?: string | null;
  };
  onCompare?: (mic: any) => void;
  isInCompare?: boolean;
}

export function MicCard({ mic, onCompare, isInCompare }: MicCardProps) {
  const badgeColor = mic.badge === 'NEW' ? 'bg-purple-600' : 
                     mic.badge === 'BEST SELLER' ? 'bg-green-600' : 
                     mic.badge === 'POPULAR' ? 'bg-orange-500' : 'bg-purple-600';

  return (
    <Link to={`/mic-test/${mic.slug}`} className="block h-full">
      <motion.div
        initial={{ opacity: 0, y: 20 }}
        whileInView={{ opacity: 1, y: 0 }}
        viewport={{ once: true }}
        className="group rounded-2xl bg-[#15151A] border border-white/5 hover:border-[#F59E0B]/30 transition-all duration-300 overflow-hidden flex flex-col h-full hover:shadow-2xl hover:shadow-[#F59E0B]/5"
      >
        {/* Image Container */}
        <div className="relative aspect-square overflow-hidden bg-[#0A0A0F] p-3 flex items-center justify-center">
          {/* Decorative Gradient Background */}
          <div className="absolute inset-0 bg-[radial-gradient(circle_at_center,rgba(245,158,11,0.05)_0%,transparent_70%)]" />
          
          {mic.badge && (
            <div className={`absolute top-4 left-4 z-10 px-2 py-0.5 rounded text-[10px] font-bold text-white uppercase tracking-tighter ${mic.badge === 'BEST SELLER' ? 'bg-green-600' : 'bg-[#F59E0B]'}`}>
              {mic.badge}
            </div>
          )}
          
          {mic.image ? (
            <img
              src={getAbsoluteUrl(mic.image)}
              alt={mic.name}
              className="w-full h-full object-contain relative z-0 group-hover:scale-110 transition-transform duration-700"
            />
          ) : (
            <Mic2 className="h-16 w-16 text-[#F59E0B]/10" />
          )}
        </div>

        <div className="p-5 flex flex-col flex-1">
          <div className="text-[10px] font-black text-[#F59E0B] mb-1 uppercase tracking-[0.2em]">{mic.brand}</div>
          <h3 className="text-lg font-black text-white mb-0.5 uppercase tracking-tight group-hover:text-[#F59E0B] transition-colors">{mic.name}</h3>
          <div className="text-[10px] font-bold text-gray-500 uppercase tracking-widest mb-6">{mic.mic_type} Studio Microphone</div>
          
          <div className="mt-auto">
             <div className="w-full py-3 rounded-xl bg-white/5 border border-white/10 text-white text-[10px] font-black uppercase tracking-[0.2em] flex items-center justify-center gap-2 group-hover:bg-[#F59E0B] group-hover:text-black group-hover:border-[#F59E0B] transition-all">
                PLAY TO TEST
                <Play className="h-3 w-3" fill="currentColor" />
             </div>
          </div>
        </div>
      </motion.div>
    </Link>
  );
}
