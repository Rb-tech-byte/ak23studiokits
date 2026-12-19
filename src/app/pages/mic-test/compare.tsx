import { useEffect, useState, useCallback, useRef } from 'react';
import { Link } from 'react-router';
import { motion, AnimatePresence } from 'motion/react';
import { Play, Pause, Headphones, ChevronDown, Volume2, VolumeX, RotateCcw, Search } from 'lucide-react';
import api from '../../services/api';
import { getAbsoluteUrl } from '../../utils/url';
import CompareWaveform, { CompareWaveformHandle } from '../../components/mic-test/compare-waveform';

function MicSelector({ 
  value, 
  onChange, 
  currentMic 
}: { 
  value: string | null, 
  onChange: (id: string) => void, 
  currentMic: any 
}) {
  const [search, setSearch] = useState('');
  const [isOpen, setIsOpen] = useState(false);
  const [results, setResults] = useState<any[]>([]);
  const [loading, setLoading] = useState(false);
  const dropdownRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const handleClickOutside = (event: MouseEvent) => {
      if (dropdownRef.current && !dropdownRef.current.contains(event.target as Node)) {
        setIsOpen(false);
      }
    };
    document.addEventListener("mousedown", handleClickOutside);
    return () => document.removeEventListener("mousedown", handleClickOutside);
  }, []);

  useEffect(() => {
    if (!isOpen) return;
    
    const timer = setTimeout(() => {
      setLoading(true);
      api.micTest.getAll({ search: search || undefined, per_page: 10 }).then(res => {
        if (res.success) setResults(res.data);
        setLoading(false);
      });
    }, 300);

    return () => clearTimeout(timer);
  }, [search, isOpen]);

  return (
    <div className="relative" ref={dropdownRef}>
       <div 
         className={`flex items-center justify-between w-full bg-[#0A0A0F] border rounded-lg px-3 py-2.5 sm:px-4 sm:py-3.5 cursor-text transition-all ${value ? 'border-purple-600/50' : 'border-white/5'}`}
         onClick={() => setIsOpen(true)}
       >
          {isOpen ? (
            <div className="flex items-center gap-2 w-full">
              <Search className="h-3.5 w-3.5 text-[#F59E0B]" />
              <input 
                type="text"
                className="bg-transparent border-none outline-none text-xs sm:text-sm text-white w-full placeholder-gray-600"
                placeholder="Search mics..."
                value={search}
                onChange={e => setSearch(e.target.value)}
                autoFocus
              />
            </div>
          ) : (
             <div className="text-xs sm:text-sm text-white truncate pr-6">
                {currentMic ? `${currentMic.brand} ${currentMic.name}` : <span className="text-gray-500">Empty Slot...</span>}
             </div>
          )}
          {!isOpen && <ChevronDown className="absolute right-3 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-gray-600 pointer-events-none" />}
       </div>

       {isOpen && (
         <div className="absolute top-full left-0 w-full mt-2 bg-[#16161D] border border-white/10 rounded-lg shadow-2xl z-50 max-h-60 overflow-y-auto">
            {loading ? (
               <div className="p-4 text-xs font-bold text-gray-500 text-center uppercase tracking-widest">Searching...</div>
            ) : results.length > 0 ? (
               results.map(mic => (
                 <div 
                   key={mic.id}
                   className="p-3 hover:bg-white/5 cursor-pointer flex items-center gap-3 border-b border-white/5 last:border-0 transition-colors"
                   onClick={() => {
                     onChange(mic.id.toString());
                     setIsOpen(false);
                     setSearch('');
                   }}
                 >
                   <img src={getAbsoluteUrl(mic.thumbnail || mic.image)} alt="" className="w-10 h-10 object-contain bg-black/40 rounded-lg border border-white/5" />
                   <div>
                     <div className="text-[10px] text-[#F59E0B] font-black uppercase tracking-[0.2em] leading-none mb-1">{mic.brand}</div>
                     <div className="text-xs text-white font-bold truncate leading-tight">{mic.name}</div>
                   </div>
                 </div>
               ))
            ) : (
               <div className="p-4 text-xs font-bold text-gray-500 text-center uppercase tracking-widest">No microphones found</div>
            )}
         </div>
       )}
    </div>
  );
}

export function MicCompare() {
  const [selectedIds, setSelectedIds] = useState<(string | null)[]>([null, null, null]);
  const [compareData, setCompareData] = useState<any[]>([null, null, null]);
  const [loading, setLoading] = useState(false);
  const [testTypes, setTestTypes] = useState<{ key: string, label: string }[]>([]);
  
  // Audition State
  const [playingTestType, setPlayingTestType] = useState<string | null>(null);
  const [isGlobalPlaying, setIsGlobalPlaying] = useState(false);
  const [soloIndex, setSoloIndex] = useState<number>(0);
  
  // Waveform refs for synchronization (Map by "testType-micIndex")
  const waveformRefs = useRef<Record<string, CompareWaveformHandle | null>>({});

  const slotColors = ['#F59E0B', '#D97706', '#B45309'];
  const slotTextColors = ['text-[#F59E0B]', 'text-[#D97706]', 'text-[#B45309]'];

  useEffect(() => {
    const saved = localStorage.getItem('mic_compare_list');
    if (saved) {
      try {
        const list = JSON.parse(saved);
        const ids: (string | null)[] = [null, null, null];
        list.slice(0, 3).forEach((m: any, i: number) => { 
            ids[i] = m.id ? String(m.id) : null; 
        });
        setSelectedIds(ids);
      } catch (e) {
        localStorage.removeItem('mic_compare_list');
      }
    }
  }, []);

  useEffect(() => {
    api.micTest.getTestTypes().then(res => {
      if (res.success) setTestTypes(res.data);
    });
  }, []);

  useEffect(() => {
    const ids = selectedIds.filter(id => id !== null) as string[];
    if (ids.length === 0) {
      setCompareData([null, null, null]);
      return;
    }
    setLoading(true);
    api.micTest.compare(ids as any).then(res => {
      if (res.success) {
        const ordered = selectedIds.map(id => res.data.find((m: any) => String(m.id) === id) || null);
        setCompareData(ordered);
      }
      setLoading(false);
    });
  }, [selectedIds]);

  const stopAudition = () => {
    setPlayingTestType(null);
    setIsGlobalPlaying(false);
  };

  const toggleAudition = (testType: string, index?: number) => {
    if (playingTestType === testType) {
      if (index !== undefined && soloIndex !== index) {
        const prevRef = waveformRefs.current[`${testType}-${soloIndex}`];
        const currentTime = prevRef ? prevRef.getCurrentTime() : 0;
        
        setSoloIndex(index);
        setIsGlobalPlaying(true);
        
        setTimeout(() => {
          const newRef = waveformRefs.current[`${testType}-${index}`];
          if (newRef) newRef.seekTo(currentTime);
        }, 10);
      } else {
        setIsGlobalPlaying(!isGlobalPlaying);
      }
    } else {
      setPlayingTestType(testType);
      setIsGlobalPlaying(true);
      if (index !== undefined) {
        setSoloIndex(index);
      } else {
        const firstActive = selectedIds.findIndex(id => id !== null);
        if (firstActive !== -1) setSoloIndex(firstActive);
      }
    }
  };

  const handleSeek = (time: number) => {
    if (!playingTestType) return;
    [0, 1, 2].forEach(i => {
      const ref = waveformRefs.current[`${playingTestType}-${i}`];
      if (ref) ref.seekTo(time);
    });
  };

  const updateSlot = (index: number, id: string) => {
    stopAudition();
    const next = [...selectedIds];
    next[index] = id ? id : null;
    setSelectedIds(next);
    
    const list = next.filter(i => i !== null).map(i => ({ id: i }));
    localStorage.setItem('mic_compare_list', JSON.stringify(list));
  };

  return (
    <div className="min-h-screen bg-[#0A0A0F] text-white py-6 sm:py-12 font-sans">
      <div className="w-full px-4 sm:px-8 xl:px-12">
        <div className="mb-6 sm:mb-12">
          <h1 className="text-3xl sm:text-5xl font-black text-white uppercase tracking-tight mb-1 sm:mb-2">COMPARE MICS</h1>
          <nav className="flex items-center gap-2 text-[9px] sm:text-[11px] font-bold text-gray-600 uppercase tracking-widest">
            <Link to="/" className="hover:text-[#F59E0B] transition-colors">Home</Link>
            <span className="text-gray-800">/</span>
            <Link to="/mic-test" className="hover:text-[#F59E0B] transition-colors">Mic Test Lab</Link>
            <span className="text-gray-800">/</span>
            <span className="text-gray-400">Compare</span>
          </nav>
        </div>

        <div className="flex flex-col xl:flex-row gap-6 sm:gap-12 items-start">
          <aside className="xl:w-80 w-full flex-shrink-0 sticky top-20 z-10">
            <div className="bg-[#16161D] rounded-xl sm:rounded-2xl p-5 sm:p-8 border border-white/5 space-y-6 sm:space-y-8 shadow-2xl">
              <h3 className="text-[9px] sm:text-[11px] font-black text-gray-400 uppercase tracking-[0.2em]">LAB SELECTION</h3>
              
              <div className="space-y-4 sm:space-y-6">
                {selectedIds.map((id, i) => (
                  <div key={i} className="space-y-1.5 sm:space-y-2">
                    <div className="flex items-center justify-between">
                      <div className="text-[8px] sm:text-[10px] font-bold text-gray-500 uppercase tracking-widest">Slot {String.fromCharCode(65 + i)}</div>
                      {id !== null && <button onClick={() => updateSlot(i, '')} className="text-[8px] text-gray-600 hover:text-red-500 uppercase font-black">Clear</button>}
                    </div>
                    <MicSelector 
                      value={id}
                      onChange={(newId) => updateSlot(i, newId)}
                      currentMic={compareData[i]}
                    />
                  </div>
                ))}
              </div>
            </div>
          </aside>

          <div className="flex-1 w-full overflow-x-auto pb-8 scrollbar-hide">
            <div className="min-w-[900px] sm:min-w-[1000px] grid grid-cols-3 gap-4 sm:gap-8">
              {compareData.map((mic, i) => (
                <div key={i} className="space-y-4 sm:space-y-8">
                  {mic ? (
                    <motion.div 
                      initial={{ opacity: 0, scale: 0.95 }}
                      animate={{ opacity: 1, scale: 1 }}
                      className={`bg-[#16161D] rounded-2xl border overflow-hidden flex flex-col group shadow-2xl transition-all duration-500 ${soloIndex === i && playingTestType ? 'ring-2 ring-purple-500 border-purple-500/50 scale-[1.02]' : 'border-white/5'}`}
                    >
                      <div className="relative w-full aspect-[4/3] bg-black/40 p-4 flex items-center justify-center">
                        <img 
                          src={getAbsoluteUrl(mic.thumbnail || mic.image)} 
                          alt="" 
                          className="max-w-[85%] max-h-[85%] object-contain group-hover:scale-110 transition-transform duration-700" 
                        />
                        {playingTestType && (
                          <button 
                            onClick={() => setSoloIndex(i)}
                            className={`absolute bottom-3 right-3 px-3 py-1.5 rounded-full text-[9px] font-black uppercase tracking-widest transition-all ${soloIndex === i ? 'bg-[#F59E0B] text-black' : 'bg-black/60 text-gray-400 hover:bg-black/80'}`}
                          >
                            {soloIndex === i ? 'AUDITIONING' : 'SOLO'}
                          </button>
                        )}
                      </div>
                      <div className="p-5 sm:p-7">
                        <div className={`text-[9px] font-black uppercase tracking-widest mb-1 transition-colors ${soloIndex === i && playingTestType ? 'text-[#F59E0B]' : 'text-gray-500'}`}>
                          {mic.brand}
                        </div>
                        <h4 className="text-sm sm:text-base font-black text-[#F59E0B] uppercase tracking-tight line-clamp-1">
                           {mic.name}
                        </h4>
                      </div>
                    </motion.div>
                  ) : (
                    <div className="bg-[#16161D] rounded-2xl border border-dashed border-white/10 aspect-[4/3] flex items-center justify-center flex-col gap-4">
                       <div className="w-10 h-10 sm:w-14 sm:h-14 rounded-full bg-white/5 flex items-center justify-center text-sm sm:text-xl font-black text-gray-700">
                          {String.fromCharCode(65 + i)}
                       </div>
                       <span className="text-[8px] sm:text-[10px] font-bold text-gray-800 uppercase tracking-[0.3em]">Empty Lab Asset</span>
                    </div>
                  )}

                  {mic && (
                    <div className="space-y-6 sm:space-y-10">
                      {testTypes.map((tt, ti) => {
                        const test = mic?.audio_tests?.find((t: any) => t.test_type === tt.key);
                        const isActiveTest = playingTestType === tt.key;

                        // Skip cards with no audio wave data
                        if (!test) return null;

                        return (
                          <div key={ti} className={`space-y-3 p-4 rounded-xl border transition-all ${isActiveTest ? 'bg-purple-600/5 border-purple-600/20' : 'bg-white/5 border-white/5'}`}>
                            <div className="flex items-center justify-between">
                              <div className={`text-[8px] sm:text-[10px] font-black uppercase tracking-[0.2em] ${isActiveTest && soloIndex === i ? slotTextColors[i] : 'text-gray-400'}`}>
                                {tt.label}
                              </div>
                              {isActiveTest && (
                                <div className="flex items-center gap-2">
                                  {soloIndex === i ? <Volume2 className="h-3 w-3 text-[#F59E0B]" /> : <VolumeX className="h-3 w-3 text-gray-600" />}
                                </div>
                              )}
                            </div>
                            <div className="flex items-center gap-3 sm:gap-4 h-12">
                               <button 
                                 onClick={() => toggleAudition(tt.key, i)}
                                 className={`w-9 h-9 sm:w-10 sm:h-10 rounded-full flex items-center justify-center transition-all flex-shrink-0 ${isActiveTest && soloIndex === i ? 'bg-[#F59E0B] shadow-lg shadow-amber-900/40 text-black' : 'bg-[#2A2A35] border border-white/5 text-gray-400 hover:text-white hover:bg-white/10'}`}
                               >
                                  {isActiveTest && soloIndex === i && isGlobalPlaying ? <Pause className="h-4 w-4" fill="currentColor" /> : <Play className="h-4 w-4 ml-1" fill="currentColor" />}
                               </button>
                               
                               <CompareWaveform
                                 ref={el => { waveformRefs.current[`${tt.key}-${i}`] = el; }}
                                 audioUrl={getAbsoluteUrl(test.audio_file)}
                                 isSolo={isActiveTest && soloIndex === i}
                                 isPlaying={isActiveTest && isGlobalPlaying && soloIndex === i}
                                 color={slotColors[i]}
                                 height={40}
                                 onSeek={handleSeek}
                                 onFinish={() => i === soloIndex && stopAudition()}
                               />
                            </div>
                          </div>
                        );
                      })}
                    </div>
                  )}
                </div>
              ))}
            </div>
          </div>
        </div>

        <div className="mt-12 sm:mt-20 bg-[#16161D] rounded-3xl p-6 sm:p-10 border border-white/5 flex flex-col sm:flex-row items-center justify-between gap-8 shadow-2xl relative overflow-hidden">
          <div className="absolute top-0 left-0 w-1 h-full bg-[#F59E0B]" />
          
          <div className="flex items-center gap-6 sm:gap-12">
            <button 
              onClick={stopAudition}
              className={`px-8 py-4 rounded-xl border border-white/10 text-white text-[9px] sm:text-xs font-black uppercase tracking-[0.2em] transition-all active:scale-95 shadow-xl ${playingTestType ? 'bg-red-600 border-red-600' : 'hover:bg-white/5'}`}
            >
              {playingTestType ? 'STOP AUDITION' : 'SYSTEM IDLE'}
            </button>
            
            {playingTestType && (
              <div className="flex items-center gap-6">
                <div className="flex flex-col">
                  <span className="text-[10px] font-black text-purple-400 uppercase tracking-widest">ACTIVE AUDITION</span>
                  <span className="text-[9px] font-bold text-gray-500 uppercase tracking-widest">{playingTestType.replace('_', ' ')}</span>
                </div>
                <button 
                  onClick={() => setIsGlobalPlaying(!isGlobalPlaying)}
                  className="w-12 h-12 rounded-full bg-white/5 flex items-center justify-center hover:bg-white/10 transition-all"
                >
                  {isGlobalPlaying ? <Pause className="h-5 w-5" /> : <Play className="h-5 w-5 ml-1" />}
                </button>
              </div>
            )}
          </div>
          
          <div className="flex items-center gap-4 sm:gap-6 text-gray-500">
            <Headphones className="h-6 w-6 sm:h-8 sm:w-8 text-purple-500" />
            <div className="flex flex-col">
              <span className="text-[10px] sm:text-xs font-black uppercase tracking-[0.2em] text-white">STUDIO CALIBRATION</span>
              <span className="text-[8px] sm:text-[10px] font-bold uppercase tracking-widest text-gray-600">Side-by-side comparison mode active</span>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}

function numberWithCommas(x: number) {
  if (!x) return "0";
  return x.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
}

