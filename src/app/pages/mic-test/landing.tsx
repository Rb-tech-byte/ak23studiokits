import { useState, useEffect } from 'react';
import { Link } from 'react-router';
import { motion } from 'motion/react';
import { Mic, Headphones, BarChart3, Volume2, ArrowRight, Play, CheckCircle2, LayoutGrid, Users, Award } from 'lucide-react';
import api from '../../services/api';

export function MicTestLanding() {
  const [stats, setStats] = useState([
    { value: '48+', label: 'Microphones', icon: Mic },
    { value: '250+', label: 'Sound Tests', icon: LayoutGrid },
    { value: '10K+', label: 'Users', icon: Users },
    { value: '99%', label: 'Satisfaction', icon: Award },
  ]);

  useEffect(() => {
    api.micTest.getStats().then(res => {
      if (res.success && res.data.length > 0) {
        // Map icons back to stats if they exist in response
        const mapped = res.data.map((s: any, i: number) => ({
          ...s,
          icon: stats[i]?.icon || Mic
        }));
        setStats(mapped);
      }
    });
  }, []);

  const features = [
    { icon: Mic, title: 'Real Studio Tests', desc: 'Recorded in treated room' },
    { icon: Volume2, title: 'High Quality Audio', desc: '24Bit / 48kHz WAV' },
    { icon: BarChart3, title: 'Compare Side by Side', desc: 'A/B mic comparison' },
    { icon: Headphones, title: 'Use Headphones', desc: 'For best experience' },
  ];

  return (
    <div className="min-h-screen bg-[#050507] text-white selection:bg-purple-500/30">
      {/* Hero Section */}
      <section className="relative pt-12 md:pt-20 pb-12 overflow-hidden">
        <div className="container mx-auto px-4 md:px-12">
          <div className="flex flex-col lg:flex-row items-center gap-12 lg:gap-0">
            {/* Left Content */}
            <div className="flex-1 text-center lg:text-left relative z-20">
              <motion.div
                initial={{ opacity: 0, x: -20 }}
                animate={{ opacity: 1, x: 0 }}
                transition={{ duration: 0.6 }}
              >
                <h1 className="text-5xl md:text-7xl lg:text-[5.5rem] font-black leading-tight mb-6 uppercase">
                  MIC TEST <span className="text-[#F59E0B]">LAB</span>
                </h1>
                <p className="text-xl md:text-2xl text-gray-300 font-medium mb-8 max-w-xl mx-auto lg:mx-0">
                  Listen to recorded sound tests and <span className="text-[#F59E0B]">compare microphones.</span>
                </p>

                {/* Checklist */}
                <div className="flex flex-wrap justify-center lg:justify-start gap-4 md:gap-8 mb-10">
                  {[
                    'Real Recordings',
                    'Same Source',
                    'Fair Comparison'
                  ].map((item, i) => (
                    <div key={i} className="flex items-center gap-2">
                      <CheckCircle2 className="h-4 w-4 text-[#F59E0B]" />
                      <span className="text-[10px] md:text-xs font-black text-gray-400 uppercase tracking-widest">{item}</span>
                    </div>
                  ))}
                </div>

                {/* Buttons */}
                <div className="flex flex-col sm:flex-row items-center justify-center lg:justify-start gap-4 relative z-30">
                  <Link
                    to="/mic-test/all"
                    className="w-full sm:w-auto px-10 py-4 rounded-xl bg-[#F59E0B] hover:bg-[#D97706] text-black font-black text-sm uppercase tracking-widest transition-all hover:scale-105 shadow-lg shadow-amber-900/20"
                  >
                    All Mics
                  </Link>
                  <Link
                    to="/mic-test/compare"
                    className="w-full sm:w-auto px-10 py-4 rounded-xl border-2 border-white/10 hover:border-white/30 text-white font-black text-sm uppercase tracking-widest transition-all"
                  >
                    Compare Mics
                  </Link>
                </div>
              </motion.div>
            </div>

            {/* Right Image */}
            <div className="flex-1 relative">
              <motion.div
                initial={{ opacity: 0, scale: 0.8, rotate: 5 }}
                animate={{ opacity: 1, scale: 1, rotate: 0 }}
                transition={{ duration: 1, ease: "easeOut" }}
                className="relative z-10"
              >
                {/* Background Pulse Effects */}
                <div className="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[120%] h-[120%] z-0 pointer-events-none">
                  <div className="absolute inset-0 border border-[#F59E0B]/20 rounded-full animate-ping opacity-20" />
                  <div className="absolute inset-0 border border-[#F59E0B]/10 rounded-full scale-75 opacity-20" />
                </div>
                
                <img 
                  src="/assets/img/hero-mic.png" 
                  alt="Laboratory Mic" 
                  className="w-full max-w-[600px] mx-auto drop-shadow-[0_0_50px_rgba(245,158,11,0.3)]"
                />
              </motion.div>
            </div>
          </div>
        </div>
      </section>

      {/* Stats Bar */}
      <section className="py-6 mb-4">
        <div className="container mx-auto px-4 md:px-12">
          <div className="bg-[#111115] border border-white/5 rounded-2xl md:rounded-3xl p-6 md:p-10">
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-8 lg:gap-4 items-center">
              {stats.map((stat, i) => (
                <div key={i} className="flex flex-col items-center justify-center text-center px-4 group">
                  <stat.icon className="h-6 w-6 text-gray-400 group-hover:text-[#F59E0B] mb-3 transition-colors" />
                  <div className="text-2xl md:text-3xl font-black text-white mb-1 uppercase tracking-tighter">{stat.value}</div>
                  <div className="text-[9px] font-black text-gray-500 uppercase tracking-widest">{stat.label}</div>
                </div>
              ))}
            </div>
          </div>
        </div>
      </section>

      {/* Features Bar */}
      <section className="py-6 pb-20">
        <div className="container mx-auto px-4 md:px-12">
          <div className="bg-[#111115] border border-white/5 rounded-2xl md:rounded-3xl p-6 md:p-10">
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-10 lg:gap-6">
              {features.map((feature, i) => (
                <div key={i} className="flex items-center gap-4 group">
                  <div className="w-12 h-12 rounded-xl bg-white/5 flex items-center justify-center flex-shrink-0 group-hover:bg-[#F59E0B]/20 transition-all">
                    <feature.icon className="h-6 w-6 text-[#F59E0B]" />
                  </div>
                  <div>
                    <h3 className="text-xs font-black text-white uppercase tracking-widest mb-1">{feature.title}</h3>
                    <p className="text-[10px] font-bold text-gray-500 uppercase tracking-tight">{feature.desc}</p>
                  </div>
                </div>
              ))}
            </div>
          </div>
        </div>
      </section>
    </div>
  );
}

function numberWithCommas(x: number) {
  if (!x) return "0";
  return x.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
}
