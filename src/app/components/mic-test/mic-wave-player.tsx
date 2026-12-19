import { useEffect, useRef, useState, useCallback } from 'react';
import WaveSurfer from 'wavesurfer.js';
import { Play, Pause, Volume2, VolumeX } from 'lucide-react';

interface MicWavePlayerProps {
  audioUrl: string;
  label: string;
  duration?: number;
  syncRef?: React.MutableRefObject<(() => void) | null>;
  isSyncMode?: boolean;
  onPlayStateChange?: (isPlaying: boolean) => void;
  height?: number;
}

export function MicWavePlayer({
  audioUrl,
  label,
  duration = 0,
  syncRef,
  isSyncMode = false,
  onPlayStateChange,
  height = 60,
}: MicWavePlayerProps) {
  const waveformRef = useRef<HTMLDivElement>(null);
  const wavesurferRef = useRef<WaveSurfer | null>(null);
  const [isPlaying, setIsPlaying] = useState(false);
  const [isReady, setIsReady] = useState(false);
  const [currentTime, setCurrentTime] = useState(0);
  const [volume, setVolume] = useState(1);
  const [isMuted, setIsMuted] = useState(false);

  useEffect(() => {
    if (!waveformRef.current) return;

    const ws = WaveSurfer.create({
      container: waveformRef.current,
      waveColor: '#7C3AED',
      progressColor: '#C084FC',
      cursorColor: '#A855F7',
      barWidth: 3,
      barGap: 2,
      barRadius: 4,
      height,
      normalize: true,
      backend: 'WebAudio',
    });

    ws.load(audioUrl);

    ws.on('ready', () => {
      setIsReady(true);
    });

    ws.on('play', () => {
      setIsPlaying(true);
      onPlayStateChange?.(true);
    });

    ws.on('pause', () => {
      setIsPlaying(false);
      onPlayStateChange?.(false);
    });

    ws.on('finish', () => {
      setIsPlaying(false);
      onPlayStateChange?.(false);
    });

    ws.on('audioprocess', () => {
      setCurrentTime(ws.getCurrentTime());
    });

    wavesurferRef.current = ws;

    return () => {
      ws.destroy();
    };
  }, [audioUrl, height]);

  // Sync play handler
  useEffect(() => {
    if (syncRef) {
      syncRef.current = () => {
        const ws = wavesurferRef.current;
        if (!ws || !isReady) return;
        if (isSyncMode) {
          ws.seekTo(0);
          ws.play();
        }
      };
    }
  }, [syncRef, isSyncMode, isReady]);

  const togglePlay = useCallback(() => {
    const ws = wavesurferRef.current;
    if (!ws || !isReady) return;

    if (isSyncMode && isPlaying) {
      ws.pause();
    } else if (isSyncMode) {
      ws.seekTo(0);
      ws.play();
    } else {
      ws.playPause();
    }
  }, [isReady, isPlaying, isSyncMode]);

  const toggleMute = useCallback(() => {
    const ws = wavesurferRef.current;
    if (!ws) return;
    const newMuted = !isMuted;
    ws.setMuted(newMuted);
    setIsMuted(newMuted);
  }, [isMuted]);

  const formatTime = (seconds: number) => {
    const mins = Math.floor(seconds / 60);
    const secs = Math.floor(seconds % 60);
    return `${mins}:${secs.toString().padStart(2, '0')}`;
  };

  const totalDuration = wavesurferRef.current?.getDuration() || duration;

  return (
    <div className="rounded-xl bg-[#1A1A22] border border-white/5 p-4">
      <div className="flex items-center justify-between mb-3">
        <span className="text-sm font-medium text-gray-300">{label}</span>
        <span className="text-xs text-gray-500">
          {formatTime(currentTime)} / {formatTime(totalDuration)}
        </span>
      </div>

      <div ref={waveformRef} className="w-full" />

      <div className="flex items-center gap-3 mt-3">
        <button
          onClick={togglePlay}
          disabled={!isReady}
          className="w-10 h-10 rounded-full bg-purple-600 hover:bg-purple-500 disabled:opacity-50 flex items-center justify-center text-white transition-all"
        >
          {isPlaying ? <Pause className="h-4 w-4" /> : <Play className="h-4 w-4 ml-0.5" />}
        </button>

        <button
          onClick={toggleMute}
          className="w-8 h-8 rounded-lg hover:bg-white/5 flex items-center justify-center text-gray-400 hover:text-white transition-all"
        >
          {isMuted ? <VolumeX className="h-4 w-4" /> : <Volume2 className="h-4 w-4" />}
        </button>

        <input
          type="range"
          min="0"
          max="1"
          step="0.01"
          value={isMuted ? 0 : volume}
          onChange={(e) => {
            const vol = parseFloat(e.target.value);
            setVolume(vol);
            wavesurferRef.current?.setVolume(vol);
            if (vol > 0 && isMuted) {
              setIsMuted(false);
              wavesurferRef.current?.setMuted(false);
            }
          }}
          className="flex-1 h-1 bg-white/10 rounded-full appearance-none cursor-pointer accent-purple-500"
        />
      </div>
    </div>
  );
}
