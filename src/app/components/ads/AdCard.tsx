import React, { useState } from 'react';
import { Link } from 'react-router';
import { Eye, ExternalLink, PlayCircle, MessageCircle } from 'lucide-react';
import { motion } from 'motion/react';
import { getAbsoluteUrl } from '../../utils/url';
import { AdVideoPlayer } from './AdVideoPlayer';

interface AdCardProps {
    ad: any;
}

export const AdCard: React.FC<AdCardProps> = ({ ad }) => {
    let thumbnailUrl = ad.thumbnail ? getAbsoluteUrl(ad.thumbnail) : null;
    
    if (!thumbnailUrl && ad.video_type === 'youtube' && ad.video_url) {
        const getYoutubeId = (url: string) => {
            const regExp = /^.*(youtu.be\/|v\/|u\/\w\/|embed\/|watch\?v=|&v=)([^#&?]*).*/;
            const match = url.match(regExp);
            return (match && match[2].length === 11) ? match[2] : null;
        };
        const yId = getYoutubeId(ad.video_url);
        if (yId) {
            thumbnailUrl = `https://img.youtube.com/vi/${yId}/maxresdefault.jpg`;
        }
    }

    const [isHovered, setIsHovered] = useState(false);

    return (
        <motion.div
            onMouseEnter={() => setIsHovered(true)}
            onMouseLeave={() => setIsHovered(false)}
            onTouchStart={() => setIsHovered(true)}
            onTouchEnd={() => setTimeout(() => setIsHovered(false), 2000)}
            initial={{ opacity: 0, y: 20 }}
            animate={{ opacity: 1, y: 0 }}
            whileHover={{ y: -5 }}
            className="group relative flex flex-col bg-[#111115] border border-white/5 hover:border-[#FBB034]/30 rounded-2xl overflow-hidden transition-all duration-300"
        >
            <Link to={`/ads/${ad.slug}`} className="relative aspect-video overflow-hidden bg-black/50 block">
                {isHovered && ad.video_url ? (
                    <AdVideoPlayer 
                        videoType={ad.video_type} 
                        videoUrl={ad.video_type === 'upload' ? getAbsoluteUrl(ad.video_url) : ad.video_url} 
                        previewMode={true} 
                    />
                ) : (
                    thumbnailUrl ? (
                        <img 
                            src={thumbnailUrl} 
                            alt={ad.title} 
                            className="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105" 
                        />
                    ) : (
                        <div className="w-full h-full flex items-center justify-center">
                            <PlayCircle className="w-12 h-12 text-white/20 group-hover:text-[#FBB034] transition-colors" />
                        </div>
                    )
                )}
                
                {/* Overlay gradient */}
                <div className="absolute inset-0 bg-gradient-to-t from-black/80 via-black/20 to-transparent opacity-60 group-hover:opacity-80 transition-opacity"></div>
                
                <div className="absolute top-3 right-3 flex gap-2">
                    {ad.platform && (
                        <span className="bg-black/60 backdrop-blur-md px-2.5 py-1 rounded-lg text-xs font-bold text-white border border-white/10 uppercase tracking-wide">
                            {ad.platform}
                        </span>
                    )}
                </div>

                <div className="absolute inset-0 flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity duration-300">
                    <div className="w-16 h-16 rounded-full bg-[#FBB034]/90 backdrop-blur-sm flex items-center justify-center shadow-lg shadow-[#FBB034]/30">
                        <PlayCircle className="w-8 h-8 text-black ml-1" />
                    </div>
                </div>
            </Link>

            <div className="p-5 flex flex-col flex-grow">
                <Link to={`/ads/${ad.slug}`} className="text-lg font-bold text-white group-hover:text-[#FBB034] transition-colors line-clamp-1 mb-2">
                    {ad.title}
                </Link>
                
                <p className="text-sm text-white/60 line-clamp-2 mb-4 flex-grow">
                    {ad.short_description || "Click to view campaign details and watch the video."}
                </p>

                <div className="flex items-center justify-between mt-auto pt-4 border-t border-white/5">
                    <div className="flex items-center gap-1.5 text-xs text-white/40 font-medium">
                        <Eye className="w-4 h-4" />
                        <span>{ad.views || 0} views</span>
                    </div>
                    
                    <div className="flex items-center gap-3">
                        {ad.whatsapp_enabled === 1 && (
                            <div className="flex items-center gap-1 text-xs font-bold text-[#25D366] uppercase tracking-wider">
                                <MessageCircle className="w-4 h-4" /> Chat
                            </div>
                        )}
                        <Link to={`/ads/${ad.slug}`} className="flex items-center gap-1 text-xs font-bold text-[#FBB034] uppercase tracking-wider">
                            Watch Now <ExternalLink className="w-3 h-3" />
                        </Link>
                    </div>
                </div>
            </div>
        </motion.div>
    );
};
