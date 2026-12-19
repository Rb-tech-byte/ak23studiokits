import React from 'react';
import { Menu, User, Bell } from 'lucide-react';

interface DashboardHeaderProps {
  onMenuClick: () => void;
  title: string;
}

export const DashboardHeader = ({ onMenuClick, title }: DashboardHeaderProps) => {
  const user = JSON.parse(localStorage.getItem('ak23_user') || '{}');

  return (
    <header className="h-20 border-b border-white/5 bg-background/50 backdrop-blur-xl sticky top-0 z-30">
      <div className="mx-auto h-full px-4 sm:px-6 lg:px-10 flex items-center justify-between">
        <div className="flex items-center gap-4">
          <button 
            onClick={onMenuClick}
            className="p-2.5 hover:bg-white/5 rounded-xl transition-all active:scale-90"
          >
            <Menu className="w-5 h-5 text-[#FBB034]" />
          </button>
          <h1 className="text-xl sm:text-2xl font-black text-white tracking-tight">
            {title}
          </h1>
        </div>

        <div className="flex items-center gap-2 sm:gap-6">
          <button className="relative p-2.5 hover:bg-white/5 rounded-xl transition-all group active:scale-90">
            <Bell className="w-5 h-5 text-muted-foreground group-hover:text-white transition-colors" />
            <span className="absolute top-3 right-3 w-1.5 h-1.5 bg-[#FBB034] rounded-full shadow-[0_0_10px_#FBB034]" />
          </button>
          
          <div className="flex items-center gap-3 pl-2 sm:pl-6 sm:border-l border-white/10">
            <div className="text-right hidden sm:block">
              <p className="text-sm font-black text-white">{user.full_name || 'User'}</p>
              <p className="text-[10px] text-muted-foreground font-black uppercase tracking-widest opacity-60">{user.role || 'Member'}</p>
            </div>
            <div className="w-10 h-10 sm:w-11 sm:h-11 rounded-2xl border border-white/10 p-0.5 overflow-hidden group hover:border-[#FBB034]/50 transition-all cursor-pointer">
                <img 
                  src={user.avatar_url || `https://ui-avatars.com/api/?name=${encodeURIComponent(user.full_name || 'U')}&background=f19034&color=fff`} 
                  alt="Avatar" 
                  className="w-full h-full rounded-[14px] object-cover"
                />
            </div>
          </div>
        </div>
      </div>
    </header>
  );
};
