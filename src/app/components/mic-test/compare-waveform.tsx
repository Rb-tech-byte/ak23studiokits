import { useEffect, useRef, useState, forwardRef, useImperativeHandle } from 'react';
import WaveSurfer from 'wavesurfer.js';

interface CompareWaveformProps {
  audioUrl: string;
  isSolo: boolean;
  isPlaying: boolean;
  onReady?: (duration?: number) => void;
  onSeek?: (time: number) => void;
  onFinish?: () => void;
  color?: string;
  height?: number;
}

export interface CompareWaveformHandle {
  seekTo: (time: number) => void;
  getCurrentTime: () => number;
  getDuration: () => number;
}

const CompareWaveform = forwardRef<CompareWaveformHandle, CompareWaveformProps>(({
  audioUrl,
  isSolo,
  isPlaying,
  onReady,
  onSeek,
  onFinish,
  color = '#7C3AED',
  height = 40
}, ref) => {
  const containerRef = useRef<HTMLDivElement>(null);
  const wavesurferRef = useRef<WaveSurfer | null>(null);
  const [isReady, setIsReady] = useState(false);

  useEffect(() => {
    if (!containerRef.current) return;

    const ctx = document.createElement('canvas').getContext('2d');
    const gradient = ctx?.createLinearGradient(0, 0, 0, height);
    if (gradient) {
      gradient.addColorStop(0, '#F59E0B'); // Top (Amber)
      gradient.addColorStop(0.5, '#ffffff'); // Center (White)
      gradient.addColorStop(1, '#D97706'); // Bottom (Darker Orange)
    }

    const ws = WaveSurfer.create({
      container: containerRef.current,
      waveColor: '#3A3A45',
      progressColor: gradient || color,
      cursorColor: color,
      barWidth: 2,
      barGap: 1,
      barRadius: 2,
      height,
      normalize: true,
      interact: true,
      hideScrollbar: true,
    });

    ws.load(audioUrl);

    ws.on('ready', () => {
      setIsReady(true);
      onReady?.(ws.getDuration());
    });

    ws.on('interaction', () => {
      onSeek?.(ws.getCurrentTime());
    });

    ws.on('finish', () => {
      onFinish?.();
    });

    wavesurferRef.current = ws;

    return () => {
      ws.destroy();
    };
  }, [audioUrl, color, height]);

  useEffect(() => {
    const ws = wavesurferRef.current;
    if (!ws || !isReady) return;

    if (isPlaying) {
      ws.play().catch(err => console.error("Play failed", err));
    } else {
      ws.pause();
    }
  }, [isPlaying, isReady]);

  useEffect(() => {
    const ws = wavesurferRef.current;
    if (!ws) return;
    ws.setVolume(isSolo ? 1 : 0);
  }, [isSolo]);

  useImperativeHandle(ref, () => ({
    seekTo: (time: number) => {
      if (wavesurferRef.current) {
        const duration = wavesurferRef.current.getDuration();
        if (duration > 0) {
          wavesurferRef.current.setTime(time);
        }
      }
    },
    getCurrentTime: () => wavesurferRef.current?.getCurrentTime() || 0,
    getDuration: () => wavesurferRef.current?.getDuration() || 0,
  }));

  return (
    <div className="flex-1 h-full flex items-center relative group">
      {!isReady && (
        <div className="absolute inset-0 flex items-center gap-[2px] opacity-20">
          {[...Array(40)].map((_, i) => (
            <div 
              key={i} 
              className="flex-1 bg-gray-500 rounded-full" 
              style={{ 
                height: `${20 + (Math.sin(i * 0.5) * 15) + (Math.random() * 10)}%`,
                animation: 'pulse 2s infinite ease-in-out',
                animationDelay: `${i * 0.05}s`
              }} 
            />
          ))}
        </div>
      )}
      <div 
        ref={containerRef} 
        className={`w-full transition-opacity duration-500 ${isReady ? 'opacity-100' : 'opacity-0'}`} 
      />
      <style>{`
        @keyframes pulse {
          0%, 100% { opacity: 0.3; }
          50% { opacity: 0.7; }
        }
      `}</style>
    </div>
  );
});

CompareWaveform.displayName = 'CompareWaveform';

export default CompareWaveform;
