import { motion } from 'motion/react';
import { Play } from 'lucide-react';
import { useLanguage } from '../context/language-context';
import { useState } from 'react';
import { useApi } from '../hooks/useApi';
import api from '../services/api';

export function VideoSection() {
  const { t } = useLanguage();
  const [isPlaying, setIsPlaying] = useState(false);

  // Fetch dynamic content
  const { data: contentData } = useApi(() => api.content.get(), []);

  const videoContent = contentData?.data?.video_section || {};

  // Helper to get YouTube ID from URL or return the ID itself
  const getYouTubeId = (urlOrId: string) => {
    if (!urlOrId) return 'dQw4w9WgXcQ';
    const regExp = /^.*(youtu.be\/|v\/|u\/\w\/|embed\/|watch\?v=|\&v=)([^#\&\?]*).*/;
    const match = urlOrId.match(regExp);
    return (match && match[2].length === 11) ? match[2] : urlOrId;
  };

  const videoId = getYouTubeId(videoContent.video_id);
  const sectionTitle = videoContent.title || t('home.video.title');
  const sectionSubtitle = videoContent.subtitle || t('home.video.subtitle');
  const videoTitle = videoContent.video_title || t('home.video.videoTitle');

  const handlePlay = () => {
    setIsPlaying(true);
  };

  return (
    <section className="py-20 relative overflow-hidden">
      {/* Background Gradient */}
      <div className="absolute inset-0 bg-gradient-to-b from-transparent via-[#a855f7]/5 to-transparent" />

      <div className="container mx-auto px-4 relative">
        {/* Section Header */}
        <motion.div
          initial={{ opacity: 0, y: 20 }}
          whileInView={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.6 }}
          viewport={{ once: true }}
          className="text-center mb-12"
        >
          <h2 className="text-4xl md:text-5xl font-bold mb-4">
            <span className="bg-gradient-to-r from-[#00d9ff] via-[#a855f7] to-[#ff6b35] bg-clip-text text-transparent">
              {sectionTitle}
            </span>
          </h2>
          <div
            className="text-xl text-muted-foreground max-w-2xl mx-auto rich-content prose prose-invert"
            dangerouslySetInnerHTML={{ __html: sectionSubtitle }}
          />
        </motion.div>

        {/* Video Container */}
        <motion.div
          initial={{ opacity: 0, scale: 0.95 }}
          whileInView={{ opacity: 1, scale: 1 }}
          transition={{ duration: 0.7 }}
          viewport={{ once: true }}
          className="max-w-5xl mx-auto"
        >
          <div className="relative group">
            {/* Glow Effect */}
            <div className="absolute -inset-4 bg-gradient-to-r from-[#00d9ff] via-[#a855f7] to-[#ff6b35] rounded-2xl opacity-20 blur-2xl group-hover:opacity-40 transition-opacity" />

            {/* Video Frame */}
            <div className="relative aspect-video rounded-xl overflow-hidden border border-[#00d9ff]/30 bg-card shadow-2xl">
              {!isPlaying ? (
                <>
                  {/* Thumbnail */}
                  <img
                    src={`https://img.youtube.com/vi/${videoId}/maxresdefault.jpg`}
                    alt="Video Thumbnail"
                    onError={(e) => {
                      (e.target as HTMLImageElement).src = `https://img.youtube.com/vi/${videoId}/hqdefault.jpg`;
                    }}
                    className="w-full h-full object-cover"
                  />

                  {/* Overlay Gradient */}
                  <div className="absolute inset-0 bg-gradient-to-t from-black/60 via-black/20 to-transparent" />

                  {/* Play Button */}
                  <button
                    onClick={handlePlay}
                    className="absolute inset-0 flex items-center justify-center group/play"
                    aria-label="Play Video"
                  >
                    <div className="relative">
                      {/* Pulsing Ring */}
                      <div className="absolute inset-0 w-24 h-24 bg-[#00d9ff] rounded-full animate-ping opacity-20" />

                      {/* Glow */}
                      <div className="absolute inset-0 w-24 h-24 bg-[#00d9ff] rounded-full blur-2xl opacity-40 group-hover/play:opacity-60 transition-opacity" />

                      {/* Button */}
                      <div className="relative w-24 h-24 bg-gradient-to-br from-[#00d9ff] to-[#a855f7] rounded-full flex items-center justify-center shadow-2xl group-hover/play:scale-110 transition-transform">
                        <Play className="h-10 w-10 text-white ml-1" fill="white" />
                      </div>
                    </div>
                  </button>

                  {/* Video Title Overlay */}
                  <div className="absolute bottom-0 left-0 right-0 p-6">
                    <p className="text-white text-lg md:text-xl font-semibold drop-shadow-lg">
                      {videoTitle}
                    </p>
                  </div>
                </>
              ) : (
                // YouTube Embed
                <iframe
                  src={`https://www.youtube.com/embed/${videoId}?autoplay=1&rel=0`}
                  title="AK23 Studio Kits Video"
                  allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                  allowFullScreen
                  className="w-full h-full"
                />
              )}
            </div>
          </div>
        </motion.div>

        {/* Optional: Video Stats or Features Below */}
        <motion.div
          initial={{ opacity: 0, y: 20 }}
          whileInView={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.6, delay: 0.3 }}
          viewport={{ once: true }}
          className="mt-12 grid grid-cols-1 md:grid-cols-3 gap-6 max-w-4xl mx-auto"
        >
          {[
            { label: t('home.video.stat1'), value: '50K+', color: '#00d9ff' },
            { label: t('home.video.stat2'), value: '15+', color: '#a855f7' },
            { label: t('home.video.stat3'), value: '100%', color: '#ff6b35' },
          ].map((stat, index) => (
            <div
              key={index}
              className="text-center p-6 rounded-xl border border-white/10 bg-card/50 backdrop-blur-sm"
            >
              <div
                className="text-4xl font-bold mb-2"
                style={{ color: stat.color }}
              >
                {stat.value}
              </div>
              <div className="text-muted-foreground">{stat.label}</div>
            </div>
          ))}
        </motion.div>
      </div>
    </section>
  );
}
