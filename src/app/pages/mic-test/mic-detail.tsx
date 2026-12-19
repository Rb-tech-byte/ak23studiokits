import { useEffect, useState, useRef } from 'react';
import { useParams, useSearchParams, Link } from 'react-router';
import {
  ArrowLeft,
  Mic2,
  BarChart3,
  Headphones,
  Play,
  Pause,
  Share2,
  MessageCircle,
  Facebook,
  Twitter,
  Copy,
  CheckCircle,
  Eye,
  Send,
  Loader2,
  Sparkles,
} from 'lucide-react';
import api from '../../services/api';
import { getAbsoluteUrl } from '../../utils/url';
import CompareWaveform from '../../components/mic-test/compare-waveform';
import {
  MicShareModal,
  formatTrackLabel,
  formatAudioDuration,
  buildAudioFilename,
  guessAudioMime,
  copyTextSafe,
  canNativeShareFiles,
} from '../../components/mic-test/MicShareModal';

export function MicDetail() {
  const { slug } = useParams<{ slug: string }>();
  const [searchParams] = useSearchParams();
  const sharedTrackParam = searchParams.get('track') || searchParams.get('sample');
  const sharedTrackId = sharedTrackParam ? Number(sharedTrackParam) : null;

  const [mic, setMic] = useState<any>(null);
  const [loading, setLoading] = useState(true);
  const [activeImage, setActiveImage] = useState(0);
  const [playingId, setPlayingId] = useState<number | null>(null);
  const [durations, setDurations] = useState<Record<number, number>>({});
  const [copiedKey, setCopiedKey] = useState<string | null>(null);
  const [sendingVoiceId, setSendingVoiceId] = useState<number | null>(null);
  const [shareModal, setShareModal] = useState<{ open: boolean; track: any | null }>({
    open: false,
    track: null,
  });

  const trackRefs = useRef<Record<number, HTMLDivElement | null>>({});
  const didScrollToShared = useRef(false);

  const [compareList, setCompareList] = useState<any[]>(() => {
    try {
      const saved = localStorage.getItem('mic_compare_list');
      return saved ? JSON.parse(saved) : [];
    } catch {
      return [];
    }
  });

  const toggleAudio = (test: any) => {
    const testId = Number(test.id);
    if (playingId === testId) {
      setPlayingId(null);
    } else {
      setPlayingId(testId);
    }
  };

  useEffect(() => {
    if (!slug) return;
    didScrollToShared.current = false;
    setLoading(true);
    setPlayingId(null);
    api.micTest.getBySlug(slug)
      .then(res => {
        if (res.success && res.data) {
          const mainImg = res.data.image || res.data.thumbnail;
          const images: Array<{ url: string }> = [];
          if (mainImg) {
            images.push({ url: getAbsoluteUrl(mainImg) });
          }
          if (Array.isArray(res.data.images)) {
            res.data.images.forEach((img: any) => {
              const u = typeof img === 'string' ? img : (img?.url || img?.image);
              if (u && !images.some(existing => existing.url === getAbsoluteUrl(u))) {
                images.push({ url: getAbsoluteUrl(u) });
              }
            });
          }
          if (Array.isArray(res.data.media)) {
            res.data.media.forEach((m: any) => {
              const u = m?.file_path || m?.url;
              if (u && !images.some(existing => existing.url === getAbsoluteUrl(u))) {
                images.push({ url: getAbsoluteUrl(u) });
              }
            });
          }

          // Seed durations if backend stored positive values
          const initialDurations: Record<number, number> = {};
          if (Array.isArray(res.data.audio_tests)) {
            res.data.audio_tests.forEach((t: any) => {
              const d = Number(t.duration);
              if (Number.isFinite(d) && d > 0) {
                initialDurations[Number(t.id)] = d;
              }
            });
          }
          setDurations(initialDurations);

          setMic({
            ...res.data,
            all_images: images.length > 0 ? images : [{ url: '' }]
          });
        }
      })
      .finally(() => setLoading(false));
  }, [slug]);

  // Update document title dynamically
  useEffect(() => {
    if (!mic) return;
    if (sharedTrackId && Array.isArray(mic.audio_tests)) {
      const target = mic.audio_tests.find((t: any) => Number(t.id) === sharedTrackId);
      if (target) {
        document.title = `🎙️ ${mic.name} — ${formatTrackLabel(target.test_type)} | AK23 Studio Kits`;
        return;
      }
    }
    document.title = `${mic.name} — Mic Test & Audio Benchmarks | AK23 Studio Kits`;
  }, [mic, sharedTrackId]);

  // Auto-scroll to deep-linked voice sample (?track=ID)
  useEffect(() => {
    if (!mic || !sharedTrackId || didScrollToShared.current) return;
    const targetEl = trackRefs.current[sharedTrackId];
    if (targetEl) {
      didScrollToShared.current = true;
      const timer = setTimeout(() => {
        targetEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }, 300);
      return () => clearTimeout(timer);
    }
  }, [mic, sharedTrackId]);

  const toggleCompare = () => {
    if (!mic) return;
    const micId = Number(mic.id);
    setCompareList(prev => {
      const exists = prev.find(m => Number(m.id) === micId);
      let next;
      if (exists) {
        next = prev.filter(m => Number(m.id) !== micId);
      } else if (prev.length < 3) {
        next = [...prev, { id: micId, name: mic.name, slug: mic.slug, brand: mic.brand, image: mic.thumbnail || mic.image }];
      } else {
        return prev;
      }
      localStorage.setItem('mic_compare_list', JSON.stringify(next));
      return next;
    });
  };

  // Share URL helpers
  const micShareUrl = typeof window !== 'undefined'
    ? `${window.location.origin}${window.location.pathname}`
    : '';

  const getTrackShareUrl = (trackId: number) => `${micShareUrl}?track=${trackId}`;

  const handleCopyLink = async (url: string, key: string) => {
    const ok = await copyTextSafe(url);
    if (ok) {
      setCopiedKey(key);
      setTimeout(() => setCopiedKey(prev => (prev === key ? null : prev)), 2000);
    }
  };

  const handleShare = (
    platform: 'whatsapp' | 'facebook' | 'twitter' | 'copy',
    track?: any | null
  ) => {
    if (!mic) return;
    const isTrack = !!track;
    const targetUrl = isTrack ? getTrackShareUrl(Number(track.id)) : micShareUrl;
    const trackLabel = isTrack ? formatTrackLabel(track.test_type) : '';
    const key = isTrack ? `track-${track.id}` : 'mic';

    if (platform === 'copy') {
      handleCopyLink(targetUrl, key);
      return;
    }

    const whatsappMsg = isTrack
      ? `🎙️ Listen to *${mic.name}* — *${trackLabel}* (Studio Recording)\n\nPreview & compare live with mic specs:\n${targetUrl}`
      : `🎙️ *${mic.name}* — Studio Mic Test & Audio Benchmarks\n\nHear real recorded samples before you buy:\n${targetUrl}`;

    const twitterMsg = isTrack
      ? `Listen to ${mic.name} — ${trackLabel} studio benchmark at AK23 Studio Kits`
      : `Listen to ${mic.name} studio mic test & audio benchmarks at AK23 Studio Kits`;

    let url = '';
    if (platform === 'whatsapp') {
      url = `https://api.whatsapp.com/send?text=${encodeURIComponent(whatsappMsg)}`;
    } else if (platform === 'facebook') {
      url = `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(targetUrl)}`;
    } else {
      url = `https://twitter.com/intent/tweet?url=${encodeURIComponent(targetUrl)}&text=${encodeURIComponent(twitterMsg)}`;
    }
    window.open(url, '_blank', 'width=600,height=450,noopener,noreferrer');
  };

  // Direct mobile WhatsApp audio clip sharing (falls back to preview modal on desktop)
  const handleSendVoiceDirect = async (test: any) => {
    if (!mic || !test?.audio_file) return;
    if (!canNativeShareFiles()) {
      setShareModal({ open: true, track: test });
      return;
    }

    const trackId = Number(test.id);
    const trackLabel = formatTrackLabel(test.test_type);
    const targetUrl = getTrackShareUrl(trackId);
    setSendingVoiceId(trackId);

    try {
      const res = await fetch(getAbsoluteUrl(test.audio_file));
      if (!res.ok) throw new Error('Audio fetch failed');
      const blob = await res.blob();
      const filename = buildAudioFilename(mic.slug || slug || 'mic', test.test_type, test.audio_file);
      const file = new File([blob], filename, { type: guessAudioMime(filename, blob.type) });

      if (navigator.canShare({ files: [file] })) {
        try {
          await navigator.share({
            files: [file],
            title: `${mic.name} — ${trackLabel}`,
            text: `🎙️ ${mic.name} — ${trackLabel}\nCompare live: ${targetUrl}`,
          });
          return;
        } catch (err: any) {
          if (err?.name === 'AbortError') return;
        }
      }
      // Fallback if browser declines sharing this file type
      setShareModal({ open: true, track: test });
    } catch {
      setShareModal({ open: true, track: test });
    } finally {
      setSendingVoiceId(null);
    }
  };

  const isInCompare = !!compareList.find(m => Number(m.id) === Number(mic?.id));

  if (loading) return <div className="min-h-screen bg-[#0A0A0F] flex items-center justify-center text-[#F59E0B]">Loading...</div>;
  if (!mic) return <div className="min-h-screen bg-[#0A0A0F] flex items-center justify-center text-white">Mic not found</div>;

  const specs = [
    { label: 'Type', value: mic.mic_type },
    { label: 'Polar', value: mic.polar_pattern },
    { label: 'Range', value: mic.frequency_response },
    { label: 'Impedance', value: mic.impedance },
    { label: 'Conn', value: mic.connectivity }
  ];

  const modalTrack = shareModal.track;
  const modalShareUrl = modalTrack ? getTrackShareUrl(Number(modalTrack.id)) : micShareUrl;
  // Share thumbnail = the microphone's own photo (same image WhatsApp shows)
  const modalOgImage = getAbsoluteUrl(mic.image || mic.thumbnail || mic.all_images?.[0]?.url || '');

  return (
    <div className="min-h-screen bg-[#0A0A0F] text-white py-4 sm:py-8 font-sans">
      <div className="container mx-auto px-4 max-w-5xl">
        {/* Back Navigation */}
        <Link to="/mic-test/all" className="inline-flex items-center gap-2 text-[10px] font-black text-gray-500 uppercase tracking-widest mb-6 hover:text-white transition-colors">
          <ArrowLeft className="h-3 w-3" />
          Back to all mics
        </Link>

        <div className="grid grid-cols-1 md:grid-cols-2 gap-6 sm:gap-12 mb-8">
          {/* Visuals Area */}
          <div className="space-y-4">
            <div className="aspect-square bg-[#15151A] rounded-2xl p-3 sm:p-6 flex items-center justify-center border border-white/5 shadow-2xl relative overflow-hidden group">
               {/* Decorative Gradient Background */}
               <div className="absolute inset-0 bg-[radial-gradient(circle_at_center,rgba(245,158,11,0.08)_0%,transparent_70%)]" />
               
               {mic.all_images[activeImage]?.url ? (
                 <img 
                   src={getAbsoluteUrl(mic.all_images[activeImage]?.url)} 
                   alt={mic.name} 
                   className="w-full h-full object-contain relative z-10 group-hover:scale-105 transition-transform duration-500"
                 />
               ) : (
                 <Mic2 className="h-24 w-24 text-[#F59E0B]/20 relative z-10" />
               )}
              {mic.badge && (
                <div className="absolute top-4 left-4 px-2 py-0.5 rounded bg-[#F59E0B] text-[9px] font-black text-white uppercase tracking-tighter">
                  {mic.badge}
                </div>
              )}
            </div>
            {mic.all_images.length > 1 && (
              <div className="flex gap-2 sm:gap-3 overflow-x-auto pb-2 scrollbar-hide">
                {mic.all_images.map((img: any, i: number) => (
                  <button
                    key={i}
                    onClick={() => setActiveImage(i)}
                    className={`w-14 h-14 sm:w-16 sm:h-16 rounded-xl bg-[#15151A] border p-2 flex-shrink-0 transition-all ${
                      activeImage === i ? 'border-[#F59E0B]' : 'border-white/5 opacity-40'
                    }`}
                  >
                    {img.url ? (
                      <img src={getAbsoluteUrl(img.url)} alt="" className="w-full h-full object-contain" />
                    ) : (
                      <Mic2 className="h-6 w-6 text-[#F59E0B]/20 m-auto" />
                    )}
                  </button>
                ))}
              </div>
            )}
          </div>

          {/* Core Info */}
          <div className="flex flex-col justify-center">
             <div className="space-y-1 mb-4">
                <div className="text-[10px] font-black text-[#F59E0B] uppercase tracking-[0.2em]">{mic.brand}</div>
                <h1 className="text-3xl sm:text-5xl font-black text-[#F59E0B] uppercase tracking-tight leading-none">{mic.name}</h1>
                <div className="text-[10px] font-bold text-gray-600 uppercase tracking-widest">{mic.mic_type} Studio Microphone</div>
             </div>

             <div className="mb-6">
               {(() => {
                 const rawUrl = mic.buy_url?.trim();
                 let to = `/products/${mic.slug || slug || mic.id}`;
                 let isExternal = false;

                 if (rawUrl) {
                   if (rawUrl.startsWith('http://') || rawUrl.startsWith('https://') || rawUrl.startsWith('//')) {
                     to = rawUrl;
                     isExternal = true;
                   } else if (rawUrl.startsWith('/')) {
                     to = rawUrl;
                     isExternal = false;
                   } else if (rawUrl.includes('.')) {
                     to = `https://${rawUrl}`;
                     isExternal = true;
                   } else {
                     to = `/products/${rawUrl}`;
                     isExternal = false;
                   }
                 }

                 return isExternal ? (
                   <a
                     href={to}
                     target="_blank"
                     rel="noopener noreferrer"
                     className="inline-flex items-center justify-center px-10 py-4 rounded-xl bg-[#F59E0B] text-black hover:bg-[#D97706] text-xs font-black uppercase tracking-[0.2em] transition-all shadow-xl shadow-amber-900/20 hover:scale-105"
                   >
                     BUY NOW
                   </a>
                 ) : (
                   <Link 
                     to={to}
                     className="inline-flex items-center justify-center px-10 py-4 rounded-xl bg-[#F59E0B] text-black hover:bg-[#D97706] text-xs font-black uppercase tracking-[0.2em] transition-all shadow-xl shadow-amber-900/20 hover:scale-105"
                   >
                     BUY NOW
                   </Link>
                 );
               })()}
             </div>

             {/* Share Mic Test Panel (matching ProductDetail) */}
             <div className="mb-6 bg-white/5 rounded-xl p-4 border border-white/10">
               <div className="flex flex-wrap items-center justify-between gap-2 mb-3">
                 <p className="text-[10px] font-black uppercase tracking-widest text-gray-300 flex items-center gap-2">
                   <Share2 className="h-3.5 w-3.5 text-[#F59E0B]" />
                   Share Mic Test
                 </p>
                 <span className="text-[9px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full bg-emerald-500/10 border border-emerald-500/20 text-emerald-400">
                   With Mic Thumbnail
                 </span>
               </div>
               <div className="flex flex-wrap items-center gap-2.5">
                 <button
                   type="button"
                   onClick={() => handleShare('whatsapp')}
                   className="w-9 h-9 rounded-full bg-green-500/10 border border-green-500/25 flex items-center justify-center text-green-400 hover:bg-green-500 hover:text-white transition-all"
                   title="Share on WhatsApp"
                 >
                   <MessageCircle className="h-4 w-4" />
                 </button>
                 <button
                   type="button"
                   onClick={() => handleShare('facebook')}
                   className="w-9 h-9 rounded-full bg-blue-600/10 border border-blue-600/25 flex items-center justify-center text-blue-400 hover:bg-blue-600 hover:text-white transition-all"
                   title="Share on Facebook"
                 >
                   <Facebook className="h-4 w-4" />
                 </button>
                 <button
                   type="button"
                   onClick={() => handleShare('twitter')}
                   className="w-9 h-9 rounded-full bg-sky-400/10 border border-sky-400/25 flex items-center justify-center text-sky-400 hover:bg-sky-400 hover:text-white transition-all"
                   title="Share on Twitter"
                 >
                   <Twitter className="h-4 w-4" />
                 </button>
                 <button
                   type="button"
                   onClick={() => handleShare('copy')}
                   className={`w-9 h-9 rounded-full flex items-center justify-center transition-all border ${
                     copiedKey === 'mic'
                       ? 'bg-emerald-500 border-emerald-500 text-white'
                       : 'bg-white/5 border-white/10 text-white hover:bg-[#F59E0B] hover:text-black hover:border-[#F59E0B]'
                   }`}
                   title="Copy Link"
                 >
                   {copiedKey === 'mic' ? <CheckCircle className="h-4 w-4" /> : <Copy className="h-4 w-4" />}
                 </button>
                 <button
                   type="button"
                   onClick={() => setShareModal({ open: true, track: null })}
                   className="inline-flex items-center gap-1.5 px-3 py-2 rounded-full bg-[#F59E0B]/10 border border-[#F59E0B]/30 text-[#F59E0B] hover:bg-[#F59E0B] hover:text-black text-[10px] font-black uppercase tracking-wider transition-all"
                 >
                   <Eye className="h-3.5 w-3.5" />
                   Preview Card
                 </button>
               </div>
             </div>

             <p className="text-xs sm:text-sm text-gray-400 leading-relaxed mb-6 line-clamp-3 sm:line-clamp-none">
                {mic.full_description || mic.short_description}
             </p>

             <div className="grid grid-cols-2 sm:grid-cols-3 gap-3">
                {specs.map((spec, i) => spec.value && (
                  <div key={i} className="bg-white/5 rounded-lg p-2.5 sm:p-3 border border-white/5">
                    <div className="text-[8px] font-black text-gray-500 uppercase tracking-widest mb-1">{spec.label}</div>
                    <div className="text-[10px] sm:text-xs font-bold text-gray-300 truncate">{spec.value}</div>
                  </div>
                ))}
             </div>
          </div>
        </div>

        {/* Audio Tests Section */}
        <div className="bg-[#15151A] rounded-2xl sm:rounded-3xl p-5 sm:p-8 border border-white/5 mb-8">
           <div className="flex items-center justify-between mb-6">
              <div className="flex flex-col">
                <h2 className="text-[10px] font-black text-white uppercase tracking-[0.2em]">AUDIO BENCHMARKS</h2>
                <span className="text-[8px] font-bold text-gray-600 uppercase tracking-widest">Recorded in-studio</span>
              </div>
              <Headphones className="h-5 w-5 text-[#F59E0B]" />
           </div>

            <div className="space-y-3">
               {mic.audio_tests?.map((test: any) => {
                 const testId = Number(test.id);
                 const isPlaying = playingId === testId;
                 const isHighlighted = sharedTrackId === testId;
                 const trackLabel = formatTrackLabel(test.test_type);
                 const trackCopied = copiedKey === `track-${testId}`;
                 const trackDuration = durations[testId];

                 return (
                   <div
                     key={testId}
                     ref={(el) => { trackRefs.current[testId] = el; }}
                     className={`flex flex-col gap-3 rounded-xl p-3 sm:p-4 border transition-all ${
                       isHighlighted
                         ? 'bg-[#F59E0B]/[0.06] border-[#F59E0B] shadow-[0_0_24px_rgba(245,158,11,0.18)]'
                         : 'bg-black/20 border-white/5 hover:bg-black/40'
                     }`}
                   >
                     {/* Shared deep-link callout */}
                     {isHighlighted && (
                       <div className="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-[#F59E0B]/20">
                         <div className="inline-flex items-center gap-1.5 text-[10px] font-black uppercase tracking-widest text-[#F59E0B]">
                           <Sparkles className="h-3.5 w-3.5" />
                           Shared Sample — Ready to Listen
                         </div>
                         <button
                           type="button"
                           onClick={() => toggleAudio(test)}
                           className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#F59E0B] text-black text-[10px] font-black uppercase tracking-wider hover:bg-[#D97706] transition-colors"
                         >
                           {isPlaying ? <Pause className="h-3 w-3" fill="currentColor" /> : <Play className="h-3 w-3" fill="currentColor" />}
                           {isPlaying ? 'Pause' : 'Tap to Listen'}
                         </button>
                       </div>
                     )}

                     {/* Top Row: Voice Title, Duration & Per-Voice Share Controls */}
                     <div className="flex flex-wrap items-center justify-between gap-2">
                       <div className="flex items-center gap-2 min-w-0">
                         <span className="text-[10px] sm:text-[11px] font-black text-white uppercase tracking-widest truncate">
                           {trackLabel || 'Laboratory Sample'}
                         </span>
                         <span className="text-[9px] font-bold text-gray-500 tabular-nums px-1.5 py-0.5 rounded bg-white/5 flex-shrink-0">
                           {formatAudioDuration(trackDuration)}
                         </span>
                         {isHighlighted && (
                           <span className="text-[8px] font-black uppercase tracking-wider px-1.5 py-0.5 rounded bg-[#F59E0B] text-black flex-shrink-0">
                             Shared
                           </span>
                         )}
                       </div>

                       {/* Per-Voice Share Actions */}
                       <div className="flex items-center gap-1.5 flex-shrink-0">
                         <button
                           type="button"
                           onClick={() => handleSendVoiceDirect(test)}
                           disabled={sendingVoiceId === testId}
                           className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-[#F59E0B]/15 border border-[#F59E0B]/35 text-[#F59E0B] hover:bg-[#F59E0B] hover:text-black text-[9px] font-black uppercase tracking-wider transition-all disabled:opacity-60"
                           title="Send playable voice clip or open preview card"
                         >
                           {sendingVoiceId === testId ? (
                             <Loader2 className="h-3 w-3 animate-spin" />
                           ) : (
                             <Send className="h-3 w-3" />
                           )}
                           <span className="hidden sm:inline">Send Voice</span>
                         </button>
                         <button
                           type="button"
                           onClick={() => handleShare('whatsapp', test)}
                           className="w-7 h-7 rounded-full bg-green-500/10 border border-green-500/25 flex items-center justify-center text-green-400 hover:bg-green-500 hover:text-white transition-all"
                           title={`Share ${trackLabel} on WhatsApp`}
                         >
                           <MessageCircle className="h-3.5 w-3.5" />
                         </button>
                         <button
                           type="button"
                           onClick={() => handleShare('facebook', test)}
                           className="w-7 h-7 rounded-full bg-blue-600/10 border border-blue-600/25 flex items-center justify-center text-blue-400 hover:bg-blue-600 hover:text-white transition-all"
                           title={`Share ${trackLabel} on Facebook`}
                         >
                           <Facebook className="h-3.5 w-3.5" />
                         </button>
                         <button
                           type="button"
                           onClick={() => handleShare('twitter', test)}
                           className="w-7 h-7 rounded-full bg-sky-400/10 border border-sky-400/25 flex items-center justify-center text-sky-400 hover:bg-sky-400 hover:text-white transition-all"
                           title={`Share ${trackLabel} on Twitter`}
                         >
                           <Twitter className="h-3.5 w-3.5" />
                         </button>
                         <button
                           type="button"
                           onClick={() => handleShare('copy', test)}
                           className={`w-7 h-7 rounded-full border flex items-center justify-center transition-all ${
                             trackCopied
                               ? 'bg-emerald-500 border-emerald-500 text-white'
                               : 'bg-white/5 border-white/10 text-gray-300 hover:bg-[#F59E0B] hover:text-black hover:border-[#F59E0B]'
                           }`}
                           title={`Copy link to ${trackLabel}`}
                         >
                           {trackCopied ? <CheckCircle className="h-3.5 w-3.5" /> : <Copy className="h-3.5 w-3.5" />}
                         </button>
                       </div>
                     </div>

                     {/* Play Button + Waveform Row */}
                     <div className="flex items-center gap-3 sm:gap-4">
                       <button 
                         type="button"
                         onClick={() => toggleAudio(test)}
                         className={`w-10 h-10 sm:w-12 sm:h-12 rounded-full flex items-center justify-center transition-all flex-shrink-0 ${isPlaying ? 'bg-[#F59E0B] text-black' : 'bg-white/5 text-white hover:bg-white/10'}`}
                         aria-label={isPlaying ? `Pause ${trackLabel}` : `Play ${trackLabel}`}
                       >
                         {isPlaying ? <Pause className="h-4 w-4" fill="currentColor" /> : <Play className="h-4 w-4 ml-1" fill="currentColor" />}
                       </button>
                       <div className="flex-1 h-12 min-w-0">
                          <CompareWaveform
                            audioUrl={getAbsoluteUrl(test.audio_file)}
                            isSolo={isPlaying}
                            isPlaying={isPlaying}
                            color="#F59E0B"
                            height={48}
                            onReady={(dur) => {
                              if (dur && Number.isFinite(dur) && dur > 0) {
                                setDurations(prev => ({ ...prev, [testId]: dur }));
                              }
                            }}
                            onFinish={() => setPlayingId(null)}
                          />
                       </div>
                     </div>
                   </div>
                 );
               })}
            </div>
        </div>

        {/* Action Bar */}
        <div className="flex flex-col gap-4">
            <div className="flex gap-3">
              {isInCompare ? (
                <Link 
                  to="/mic-test/compare"
                  className="flex-1 py-3.5 sm:py-5 rounded-xl bg-white text-black text-[10px] sm:text-xs font-black uppercase tracking-[0.2em] transition-all shadow-xl text-center flex items-center justify-center gap-2"
                >
                  IN COMPARE
                  <BarChart3 className="h-4 w-4" />
                </Link>
              ) : (
                <button 
                  onClick={toggleCompare}
                  className="flex-1 py-3.5 sm:py-5 rounded-xl bg-[#F59E0B] text-black hover:bg-[#D97706] text-[10px] sm:text-xs font-black uppercase tracking-[0.2em] transition-all shadow-xl"
                >
                  ADD TO COMPARE
                </button>
              )}
            </div>
            
            <Link 
              to="/mic-test/compare"
              className="w-full flex items-center justify-center py-4 rounded-xl bg-black/20 border border-white/5 text-gray-500 hover:text-white transition-all group gap-3"
            >
              <BarChart3 className="h-4 w-4 group-hover:scale-110 transition-transform" />
              <span className="text-[10px] font-bold uppercase tracking-widest">Go to Comparison Lab</span>
            </Link>
         </div>
      </div>

      {/* Rich Preview Share Modal */}
      <MicShareModal
        isOpen={shareModal.open}
        onClose={() => setShareModal({ open: false, track: null })}
        mic={{
          id: mic.id,
          name: mic.name,
          slug: mic.slug || slug || '',
          brand: mic.brand,
          mic_type: mic.mic_type,
          image: mic.thumbnail || mic.image || mic.all_images?.[0]?.url,
        }}
        track={modalTrack ? {
          id: Number(modalTrack.id),
          test_type: modalTrack.test_type,
          audio_file: modalTrack.audio_file,
          duration: durations[Number(modalTrack.id)] || Number(modalTrack.duration) || 0,
        } : null}
        shareUrl={modalShareUrl}
        ogImageUrl={modalOgImage}
      />
    </div>
  );
}
