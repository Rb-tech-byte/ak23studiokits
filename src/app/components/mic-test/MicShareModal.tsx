import { useState, useEffect } from 'react';
import { motion, AnimatePresence } from 'motion/react';
import {
  X,
  MessageCircle,
  Facebook,
  Twitter,
  Copy,
  CheckCircle,
  Send,
  Download,
  Loader2,
  Mic2,
  ShieldCheck,
  Volume2,
} from 'lucide-react';
import { getAbsoluteUrl } from '../../utils/url';

export interface MicShareInfo {
  id: string | number;
  name: string;
  slug: string;
  brand?: string;
  mic_type?: string;
  image?: string | null;
}

export interface MicShareTrack {
  id: number;
  test_type?: string;
  audio_file: string;
  duration?: number;
}

interface MicShareModalProps {
  isOpen: boolean;
  onClose: () => void;
  mic: MicShareInfo;
  track?: MicShareTrack | null;
  shareUrl: string;
  ogImageUrl: string;
}

export function formatTrackLabel(testType?: string): string {
  if (!testType) return 'Studio Sample';
  return testType.replace(/_/g, ' ').trim();
}

export function formatAudioDuration(seconds?: number): string {
  if (!seconds || !Number.isFinite(seconds) || seconds <= 0) return '--:--';
  const total = Math.round(seconds);
  const mins = Math.floor(total / 60);
  const secs = total % 60;
  return `${mins}:${secs.toString().padStart(2, '0')}`;
}

export function buildAudioFilename(micSlug: string, testType: string | undefined, audioUrl: string): string {
  const safeMic = (micSlug || 'ak23-mic').toLowerCase().replace(/[^a-z0-9-]+/g, '-').replace(/^-|-$/g, '');
  const safeTrack = formatTrackLabel(testType).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'sample';
  const cleanUrlPath = audioUrl.split('?')[0].split('#')[0];
  const extMatch = cleanUrlPath.match(/\.(mp3|wav|ogg|m4a)$/i);
  const ext = extMatch ? extMatch[1].toLowerCase() : 'mp3';
  return `${safeMic}-${safeTrack}.${ext}`;
}

export function guessAudioMime(filename: string, blobType?: string): string {
  if (blobType && blobType.startsWith('audio/')) return blobType;
  const lower = filename.toLowerCase();
  if (lower.endsWith('.wav')) return 'audio/wav';
  if (lower.endsWith('.ogg')) return 'audio/ogg';
  if (lower.endsWith('.m4a')) return 'audio/mp4';
  return 'audio/mpeg';
}

export function copyTextSafe(text: string): Promise<boolean> {
  if (navigator.clipboard && window.isSecureContext) {
    return navigator.clipboard.writeText(text).then(() => true).catch(() => fallbackCopy(text));
  }
  return Promise.resolve(fallbackCopy(text));
}

function fallbackCopy(text: string): boolean {
  try {
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.focus();
    ta.select();
    const ok = document.execCommand('copy');
    document.body.removeChild(ta);
    return ok;
  } catch {
    return false;
  }
}

export function canNativeShareFiles(): boolean {
  try {
    return typeof navigator !== 'undefined' && typeof navigator.share === 'function' && typeof navigator.canShare === 'function';
  } catch {
    return false;
  }
}

export function MicShareModal({
  isOpen,
  onClose,
  mic,
  track,
  shareUrl,
  ogImageUrl,
}: MicShareModalProps) {
  const [isCopied, setIsCopied] = useState(false);
  const [audioBusy, setAudioBusy] = useState<'share' | 'download' | null>(null);
  const [audioFeedback, setAudioFeedback] = useState<{ type: 'ok' | 'info' | 'err'; text: string } | null>(null);
  const [previewSrc, setPreviewSrc] = useState<string>(ogImageUrl);

  useEffect(() => {
    setPreviewSrc(ogImageUrl);
    setAudioFeedback(null);
    setIsCopied(false);
  }, [ogImageUrl, track?.id, isOpen]);

  useEffect(() => {
    if (!isOpen) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose();
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [isOpen, onClose]);

  const trackLabel = track ? formatTrackLabel(track.test_type) : '';
  const displayDomain = typeof window !== 'undefined' ? window.location.host : 'ak23studiokits.com';

  const previewTitle = track
    ? `🎙️ ${mic.name} — ${trackLabel} | AK23 Studio Kits`
    : `🎙️ ${mic.name} — Studio Mic Test & Audio Benchmarks | AK23 Studio Kits`;

  const previewDesc = track
    ? `Listen to the studio-recorded "${trackLabel}" vocal benchmark on ${mic.name}. Hear real audio & compare microphones live.`
    : `Listen to real in-studio audio benchmarks for ${mic.name} and compare microphones side-by-side at AK23 Studio Kits.`;

  const whatsappText = track
    ? `🎙️ Listen to *${mic.name}* — *${trackLabel}* (Studio Recording)\n\nPreview & compare live with mic specs:\n${shareUrl}`
    : `🎙️ *${mic.name}* — Studio Mic Test & Audio Benchmarks\n\nHear real recorded samples before you buy:\n${shareUrl}`;

  const socialText = track
    ? `Listen to ${mic.name} — ${trackLabel} studio benchmark at AK23 Studio Kits`
    : `Listen to ${mic.name} studio mic test & audio benchmarks at AK23 Studio Kits`;

  const handleCopy = async () => {
    const ok = await copyTextSafe(shareUrl);
    if (ok) {
      setIsCopied(true);
      setTimeout(() => setIsCopied(false), 2000);
    }
  };

  const handleSocialShare = (platform: 'whatsapp' | 'facebook' | 'twitter') => {
    let url = '';
    if (platform === 'whatsapp') {
      url = `https://api.whatsapp.com/send?text=${encodeURIComponent(whatsappText)}`;
    } else if (platform === 'facebook') {
      url = `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(shareUrl)}`;
    } else {
      url = `https://twitter.com/intent/tweet?url=${encodeURIComponent(shareUrl)}&text=${encodeURIComponent(socialText)}`;
    }
    window.open(url, '_blank', 'width=600,height=450,noopener,noreferrer');
  };

  const triggerDownload = (blob: Blob, filename: string) => {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    setTimeout(() => URL.revokeObjectURL(url), 1500);
  };

  const handleSendVoiceClip = async () => {
    if (!track?.audio_file) return;
    setAudioBusy('share');
    setAudioFeedback(null);
    try {
      const fullAudioUrl = getAbsoluteUrl(track.audio_file);
      const res = await fetch(fullAudioUrl);
      if (!res.ok) throw new Error('Audio fetch failed');
      const blob = await res.blob();
      const filename = buildAudioFilename(mic.slug, track.test_type, track.audio_file);
      const mime = guessAudioMime(filename, blob.type);
      const file = new File([blob], filename, { type: mime });

      if (canNativeShareFiles() && navigator.canShare({ files: [file] })) {
        try {
          await navigator.share({
            files: [file],
            title: `${mic.name} — ${trackLabel}`,
            text: `🎙️ ${mic.name} — ${trackLabel}\nCompare live: ${shareUrl}`,
          });
          setAudioFeedback({ type: 'ok', text: 'Voice clip shared! Recipients can play it right in chat.' });
          return;
        } catch (err: any) {
          if (err?.name === 'AbortError') return;
        }
      }

      // Desktop / non-file-share fallback: download so user can drag/attach straight into WhatsApp
      triggerDownload(blob, filename);
      setAudioFeedback({
        type: 'info',
        text: 'Audio clip downloaded! Attach it directly in WhatsApp so they can play the voice preview inside chat.',
      });
    } catch {
      setAudioFeedback({
        type: 'err',
        text: 'Could not prepare the audio clip right now. You can still share the preview link below.',
      });
    } finally {
      setAudioBusy(null);
    }
  };

  const handleDownloadClip = async () => {
    if (!track?.audio_file) return;
    setAudioBusy('download');
    setAudioFeedback(null);
    try {
      const fullAudioUrl = getAbsoluteUrl(track.audio_file);
      const res = await fetch(fullAudioUrl);
      if (!res.ok) throw new Error('Audio fetch failed');
      const blob = await res.blob();
      const filename = buildAudioFilename(mic.slug, track.test_type, track.audio_file);
      triggerDownload(blob, filename);
      setAudioFeedback({
        type: 'ok',
        text: 'Downloaded! Drop this file into WhatsApp for an instant playable voice preview.',
      });
    } catch {
      setAudioFeedback({
        type: 'err',
        text: 'Download failed. Please try again.',
      });
    } finally {
      setAudioBusy(null);
    }
  };

  return (
    <AnimatePresence>
      {isOpen && (
        <motion.div
          initial={{ opacity: 0 }}
          animate={{ opacity: 1 }}
          exit={{ opacity: 0 }}
          className="fixed inset-0 z-[150] flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm"
          onClick={(e) => e.target === e.currentTarget && onClose()}
        >
          <motion.div
            initial={{ opacity: 0, scale: 0.95, y: 12 }}
            animate={{ opacity: 1, scale: 1, y: 0 }}
            exit={{ opacity: 0, scale: 0.95, y: 12 }}
            transition={{ duration: 0.2 }}
            className="w-full max-w-lg bg-[#15151A] border border-white/10 rounded-2xl shadow-2xl overflow-hidden text-white max-h-[92vh] flex flex-col"
          >
            {/* Header */}
            <div className="flex items-center justify-between px-5 py-4 border-b border-white/10">
              <div className="flex items-center gap-2.5 min-w-0">
                <div className="w-8 h-8 rounded-lg bg-[#F59E0B]/15 border border-[#F59E0B]/30 flex items-center justify-center flex-shrink-0">
                  <Mic2 className="h-4 w-4 text-[#F59E0B]" />
                </div>
                <div className="min-w-0">
                  <h3 className="text-sm font-black uppercase tracking-wider text-white truncate">
                    {track ? 'Share Voice Sample' : 'Share Mic Test'}
                  </h3>
                  <p className="text-[11px] text-gray-400 truncate">
                    {track ? `${mic.name} • ${trackLabel}` : mic.name}
                  </p>
                </div>
              </div>
              <button
                onClick={onClose}
                className="p-1.5 rounded-lg text-gray-400 hover:text-white hover:bg-white/10 transition-colors"
                aria-label="Close share modal"
              >
                <X className="h-5 w-5" />
              </button>
            </div>

            {/* Body */}
            <div className="p-5 space-y-5 overflow-y-auto">
              {/* WhatsApp Link Preview Card */}
              <div className="space-y-2">
                <div className="flex items-center justify-between text-[10px] font-bold uppercase tracking-widest text-gray-400">
                  <span className="flex items-center gap-1.5">
                    <ShieldCheck className="h-3.5 w-3.5 text-emerald-400" />
                    Preview recipients see on WhatsApp
                  </span>
                </div>

                <div className="rounded-xl overflow-hidden border border-emerald-500/25 bg-[#0B141A] shadow-lg">
                  <div className="aspect-[1.91/1] bg-white relative overflow-hidden">
                    {previewSrc ? (
                      <img
                        src={previewSrc}
                        alt={mic.name}
                        className="w-full h-full object-contain"
                        onError={() => {
                          const fallback = mic.image ? getAbsoluteUrl(mic.image) : '';
                          if (fallback && previewSrc !== fallback) {
                            setPreviewSrc(fallback);
                          } else {
                            setPreviewSrc('');
                          }
                        }}
                      />
                    ) : (
                      <div className="w-full h-full flex items-center justify-center">
                        <Mic2 className="h-14 w-14 text-[#F59E0B]/40" />
                      </div>
                    )}
                  </div>
                  <div className="p-3 bg-[#1F2C34] space-y-1">
                    <p className="text-[10px] uppercase tracking-wider text-gray-400 truncate">
                      {displayDomain}
                    </p>
                    <p className="text-xs font-bold text-white line-clamp-1">
                      {previewTitle}
                    </p>
                    <p className="text-[11px] text-gray-300/80 line-clamp-2 leading-snug">
                      {previewDesc}
                    </p>
                  </div>
                </div>
              </div>

              {/* Direct Voice Clip Share (when sharing a specific benchmark) */}
              {track && (
                <div className="rounded-xl bg-black/30 border border-[#F59E0B]/25 p-3.5 space-y-3">
                  <div className="flex items-center justify-between gap-2">
                    <div className="flex items-center gap-2 text-[10px] font-black uppercase tracking-widest text-[#F59E0B]">
                      <Volume2 className="h-3.5 w-3.5" />
                      Playable Voice Clip for WhatsApp
                    </div>
                    <span className="text-[10px] font-bold text-gray-400 tabular-nums">
                      {formatAudioDuration(track.duration)}
                    </span>
                  </div>

                  <audio
                    controls
                    preload="metadata"
                    src={getAbsoluteUrl(track.audio_file)}
                    className="w-full h-9"
                  />

                  <div className="flex flex-col sm:flex-row gap-2">
                    <button
                      type="button"
                      onClick={handleSendVoiceClip}
                      disabled={audioBusy !== null}
                      className="flex-1 flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-[#F59E0B] hover:bg-[#D97706] text-black text-xs font-black uppercase tracking-wider transition-all disabled:opacity-60"
                    >
                      {audioBusy === 'share' ? (
                        <Loader2 className="h-4 w-4 animate-spin" />
                      ) : (
                        <Send className="h-4 w-4" />
                      )}
                      {canNativeShareFiles() ? 'Send Voice Clip' : 'Get Voice Clip'}
                    </button>
                    <button
                      type="button"
                      onClick={handleDownloadClip}
                      disabled={audioBusy !== null}
                      className="flex items-center justify-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-white/5 hover:bg-white/10 border border-white/10 text-gray-200 text-xs font-bold transition-all disabled:opacity-60"
                      title="Download audio file to attach in WhatsApp"
                    >
                      {audioBusy === 'download' ? (
                        <Loader2 className="h-3.5 w-3.5 animate-spin" />
                      ) : (
                        <Download className="h-3.5 w-3.5" />
                      )}
                      Download
                    </button>
                  </div>

                  {audioFeedback && (
                    <p
                      className={`text-[11px] leading-snug ${
                        audioFeedback.type === 'err'
                          ? 'text-red-400'
                          : audioFeedback.type === 'ok'
                          ? 'text-emerald-400'
                          : 'text-amber-300'
                      }`}
                    >
                      {audioFeedback.text}
                    </p>
                  )}
                </div>
              )}

              {/* Share Link & Social Buttons */}
              <div className="space-y-3">
                <p className="text-[10px] font-black uppercase tracking-widest text-gray-400">
                  Share Preview Link
                </p>

                <div className="grid grid-cols-4 gap-2.5">
                  <button
                    type="button"
                    onClick={() => handleSocialShare('whatsapp')}
                    className="flex flex-col items-center gap-1.5 py-2.5 px-2 rounded-xl bg-green-500/10 border border-green-500/25 text-green-400 hover:bg-green-500 hover:text-white transition-all"
                  >
                    <MessageCircle className="h-4 w-4" />
                    <span className="text-[10px] font-bold">WhatsApp</span>
                  </button>
                  <button
                    type="button"
                    onClick={() => handleSocialShare('facebook')}
                    className="flex flex-col items-center gap-1.5 py-2.5 px-2 rounded-xl bg-blue-600/10 border border-blue-600/25 text-blue-400 hover:bg-blue-600 hover:text-white transition-all"
                  >
                    <Facebook className="h-4 w-4" />
                    <span className="text-[10px] font-bold">Facebook</span>
                  </button>
                  <button
                    type="button"
                    onClick={() => handleSocialShare('twitter')}
                    className="flex flex-col items-center gap-1.5 py-2.5 px-2 rounded-xl bg-sky-400/10 border border-sky-400/25 text-sky-400 hover:bg-sky-400 hover:text-white transition-all"
                  >
                    <Twitter className="h-4 w-4" />
                    <span className="text-[10px] font-bold">Twitter</span>
                  </button>
                  <button
                    type="button"
                    onClick={handleCopy}
                    className={`flex flex-col items-center gap-1.5 py-2.5 px-2 rounded-xl border transition-all ${
                      isCopied
                        ? 'bg-emerald-500 border-emerald-500 text-white'
                        : 'bg-white/5 border-white/10 text-gray-200 hover:bg-[#F59E0B] hover:text-black hover:border-[#F59E0B]'
                    }`}
                  >
                    {isCopied ? <CheckCircle className="h-4 w-4" /> : <Copy className="h-4 w-4" />}
                    <span className="text-[10px] font-bold">{isCopied ? 'Copied!' : 'Copy'}</span>
                  </button>
                </div>

                {/* Read-only URL box */}
                <div className="flex items-center gap-2 p-2.5 rounded-xl bg-black/30 border border-white/10">
                  <input
                    type="text"
                    readOnly
                    value={shareUrl}
                    className="flex-1 bg-transparent text-[11px] font-mono text-gray-300 focus:outline-none truncate"
                  />
                  <button
                    type="button"
                    onClick={handleCopy}
                    className="px-3 py-1 rounded-lg bg-white/10 hover:bg-[#F59E0B] hover:text-black text-[10px] font-black uppercase tracking-wider transition-colors flex-shrink-0"
                  >
                    {isCopied ? 'Copied' : 'Copy'}
                  </button>
                </div>
              </div>
            </div>
          </motion.div>
        </motion.div>
      )}
    </AnimatePresence>
  );
}

