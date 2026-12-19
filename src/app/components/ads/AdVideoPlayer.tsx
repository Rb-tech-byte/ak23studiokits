import React from 'react';

interface AdVideoPlayerProps {
    videoType: 'youtube' | 'vimeo' | 'upload';
    videoUrl: string;
    thumbnail?: string;
    previewMode?: boolean;
}

export const AdVideoPlayer: React.FC<AdVideoPlayerProps> = ({ videoType, videoUrl, thumbnail, previewMode = false }) => {
    if (!videoUrl) {
        return (
            <div className="w-full aspect-video bg-black/50 rounded-xl flex items-center justify-center border border-white/10">
                {thumbnail ? (
                    <img src={thumbnail} alt="Thumbnail" className="w-full h-full object-cover rounded-xl opacity-50" />
                ) : (
                    <span className="text-white/50">No video available</span>
                )}
            </div>
        );
    }

    const getYoutubeId = (url: string) => {
        const regExp = /^.*(youtu.be\/|v\/|u\/\w\/|embed\/|watch\?v=|&v=)([^#&?]*).*/;
        const match = url.match(regExp);
        return (match && match[2].length === 11) ? match[2] : null;
    };

    const getVimeoId = (url: string) => {
        const regExp = /(?:www\.|player\.)?vimeo.com\/(?:channels\/(?:\w+\/)?|groups\/(?:[^\/]*)\/videos\/|album\/(?:\d+)\/video\/|video\/|)(\d+)(?:[a-zA-Z0-9_\-]+)?/i;
        const match = url.match(regExp);
        return match ? match[1] : null;
    };

    if (videoType === 'youtube') {
        const yId = getYoutubeId(videoUrl);
        return (
            <div className="relative w-full aspect-video rounded-xl overflow-hidden border border-white/10 bg-black">
                <iframe
                    src={previewMode 
                        ? `https://www.youtube.com/embed/${yId}?autoplay=1&mute=0&controls=0&modestbranding=1&playsinline=1&rel=0&loop=1&playlist=${yId}`
                        : `https://www.youtube.com/embed/${yId}?autoplay=1&mute=0&rel=0`}
                    title="YouTube video player"
                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                    allowFullScreen
                    className={`absolute inset-0 w-full h-full ${previewMode ? 'pointer-events-none' : ''}`}
                ></iframe>
            </div>
        );
    }

    if (videoType === 'vimeo') {
        const vId = getVimeoId(videoUrl);
        return (
            <div className="relative w-full aspect-video rounded-xl overflow-hidden border border-white/10 bg-black">
                <iframe
                    src={previewMode 
                        ? `https://player.vimeo.com/video/${vId}?background=1&autoplay=1&muted=0&loop=1`
                        : `https://player.vimeo.com/video/${vId}?autoplay=1`}
                    allow="autoplay; fullscreen; picture-in-picture"
                    allowFullScreen
                    className={`absolute inset-0 w-full h-full ${previewMode ? 'pointer-events-none' : ''}`}
                ></iframe>
            </div>
        );
    }

    // Default to MP4 upload
    return (
        <div className="relative w-full aspect-video rounded-xl overflow-hidden border border-white/10 bg-black">
            <video 
                autoPlay 
                muted={false}
                loop 
                playsInline
                controls={!previewMode}
                poster={thumbnail} 
                className={`absolute inset-0 w-full h-full ${previewMode ? 'pointer-events-none object-cover' : 'object-contain'}`}
                controlsList="nodownload"
            >
                <source src={videoUrl} type="video/mp4" />
                Your browser does not support HTML video.
            </video>
        </div>
    );
};
