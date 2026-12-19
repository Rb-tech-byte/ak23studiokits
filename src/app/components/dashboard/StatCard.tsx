import React from 'react';
import { motion } from 'motion/react';
import { LucideIcon } from 'lucide-react';

interface StatCardProps {
  label: string;
  value: string | number;
  icon: LucideIcon;
  color: string;
  index: number;
}

export const StatCard = ({ label, value, icon: Icon, color, index }: StatCardProps) => (
  <motion.div
    initial={{ opacity: 0, y: 20 }}
    animate={{ opacity: 1, y: 0 }}
    transition={{ duration: 0.4, delay: index * 0.1 }}
    className="p-5 rounded-3xl border border-white/5 bg-white/5 backdrop-blur-md hover:bg-white/10 hover:border-[#FBB034]/30 transition-all group relative overflow-hidden"
  >
    <div className="absolute -right-4 -top-4 w-24 h-24 bg-gradient-to-br from-[#FBB034]/10 to-transparent rounded-full blur-2xl group-hover:from-[#FBB034]/20 transition-all" />
    
    <div className="flex items-center gap-4 relative z-10">
      <div
        className="w-12 h-12 sm:w-14 sm:h-14 rounded-2xl flex items-center justify-center bg-gradient-to-br from-white/10 to-transparent border border-white/10 transition-transform group-hover:scale-110 shadow-lg"
        style={{ boxShadow: `0 8px 16px ${color}20` }}
      >
        <Icon className="h-6 w-6 sm:h-7 sm:w-7" style={{ color }} />
      </div>
      <div className="flex flex-col">
        <span className="text-2xl sm:text-3xl font-black tracking-tight" style={{ color }}>
          {value}
        </span>
        <span className="text-[10px] sm:text-xs text-muted-foreground font-black uppercase tracking-[0.15em] opacity-70 group-hover:opacity-100 transition-opacity">
          {label}
        </span>
      </div>
    </div>
  </motion.div>
);
