import React, { useMemo } from 'react';
import { NavLink, useNavigate, useLocation } from 'react-router';
import { 
  LayoutDashboard, 
  Package, 
  History, 
  Settings, 
  Gem, 
  LogOut,
  X,
  User,
  Shield,
  CreditCard,
  Home,
  Share2,
  MessageSquare
} from 'lucide-react';
import { motion, AnimatePresence } from 'motion/react';
import { getAbsoluteUrl, isAdmin as checkIsAdmin } from '../../utils/url';

interface SidebarProps {
  isOpen: boolean;
  onClose: () => void;
}

export const Sidebar = ({ isOpen, onClose }: SidebarProps) => {
  const navigate = useNavigate();
  const user = useMemo(() => {
    const userStr = localStorage.getItem('ak23_user');
    return userStr ? JSON.parse(userStr) : null;
  }, []);

  const isAdmin = checkIsAdmin(user);

  const navItems = [
    { icon: LayoutDashboard, label: 'Overview', to: '/dashboard', end: true },
    { icon: Package, label: 'Purchased Kits', to: '/dashboard/library' },
    { icon: History, label: 'Order History', to: '/dashboard/orders' },
    { icon: Gem, label: 'Affiliate Dashboard', to: '/affiliate' },
    { icon: Settings, label: 'Account Settings', to: '/dashboard/settings' },
  ];

  const adminItems = [
    { icon: MessageSquare, label: 'Review Manager', to: '/dashboard/reviews', internal: true },
    { icon: CreditCard, label: 'Cash Payments', to: '/dashboard/pos.php?tab=cashlog' },
    { icon: Share2, label: 'Shared Links', to: '/dashboard/shared-links.php' },
    { icon: Shield, label: 'Admin Affiliates', to: '/dashboard/affiliates.php' },
  ];

  const handleLogout = () => {
    localStorage.removeItem('ak23_user');
    localStorage.removeItem('ak23_token');
    document.cookie = 'ak23_session=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/;';
    navigate('/auth');
  };

  const location = useLocation();

  const isNavItemActive = (to: string, end?: boolean) => {
    if (end) return location.pathname === to;
    return location.pathname.startsWith(to);
  };

  return (
    <>
      {/* Mobile Backdrop */}
      <AnimatePresence>
        {isOpen && (
          <motion.div
            initial={{ opacity: 0 }}
            animate={{ opacity: 1 }}
            exit={{ opacity: 0 }}
            onClick={onClose}
            className="fixed inset-0 bg-black/60 backdrop-blur-sm z-40 lg:hidden"
          />
        )}
      </AnimatePresence>

      <motion.aside
        initial={false}
        animate={{ 
          x: isOpen ? 0 : -300,
          transition: { type: 'spring', damping: 25, stiffness: 200 }
        }}
        className={`fixed inset-y-0 left-0 w-72 bg-card border-r border-white/5 z-50 flex flex-col pt-20 lg:pt-0 lg:static lg:translate-x-0 transition-all ${!isOpen && 'lg:-ml-72'}`}
      >
        <div className="flex items-center justify-between p-8">
          <div className="flex flex-col">
            <span className="text-2xl font-black text-white tracking-tighter">
              STUDIO
            </span>
            <span className="text-[10px] font-black tracking-[0.4em] text-[#FBB034] -mt-1 uppercase">Dashboard</span>
          </div>
          <button onClick={onClose} className="p-2 hover:bg-white/5 rounded-xl transition-all lg:hidden active:scale-90">
            <X className="w-5 h-5 text-muted-foreground" />
          </button>
        </div>

        <div className="flex-1 px-4 py-2 space-y-2 overflow-y-auto custom-scrollbar">
          <div className="text-[10px] font-black tracking-[0.2em] text-muted-foreground/40 mb-4 uppercase pl-4">Navigation</div>
          {navItems.map((item) => {
            const active = isNavItemActive(item.to, item.end);
            return (
              <NavLink
                key={item.to}
                to={item.to}
                end={item.end}
                onClick={() => { if(window.innerWidth < 1024) onClose(); }}
                className={`
                  flex items-center gap-4 px-4 py-3.5 rounded-2xl font-black transition-all group relative overflow-hidden
                  ${active 
                    ? 'text-white bg-white/5 shadow-[0_4px_20px_rgba(0,0,0,0.1)]' 
                    : 'text-muted-foreground hover:text-white hover:bg-white/5'}
                `}
              >
                <item.icon className="w-5 h-5 transition-all group-hover:scale-110" />
                <span className="text-sm tracking-tight">{item.label}</span>
                {active && (
                  <motion.div 
                    layoutId="active-pill"
                    className="absolute left-0 w-1.5 h-6 bg-[#FBB034] rounded-r-full" 
                  />
                )}
              </NavLink>
            );
          })}

          {isAdmin && (
            <>
              <div className="text-[10px] font-black tracking-[0.2em] text-[#FBB034]/60 mt-8 mb-4 uppercase pl-4">Admin</div>
              {adminItems.map((item) => {
                const isInternal = (item as any).internal;
                if (isInternal) {
                  const active = isNavItemActive(item.to);
                  return (
                    <NavLink
                      key={item.to}
                      to={item.to}
                      onClick={() => { if(window.innerWidth < 1024) onClose(); }}
                      className={`
                        flex items-center gap-4 px-4 py-3.5 rounded-2xl font-black transition-all group relative overflow-hidden
                        ${active
                          ? 'text-white bg-white/5 shadow-[0_4px_20px_rgba(0,0,0,0.1)]'
                          : 'text-muted-foreground hover:text-[#FBB034] hover:bg-white/5'}
                      `}
                    >
                      <item.icon className="w-5 h-5 transition-all group-hover:scale-110" />
                      <span className="text-sm tracking-tight">{item.label}</span>
                      {active && (
                        <motion.div layoutId="active-pill-admin" className="absolute left-0 w-1.5 h-6 bg-[#FBB034] rounded-r-full" />
                      )}
                    </NavLink>
                  );
                }
                const href = getAbsoluteUrl(item.to);
                return (
                  <a
                    key={item.to}
                    href={href}
                    target="_blank"
                    rel="noopener noreferrer"
                    onClick={() => { if(window.innerWidth < 1024) onClose(); }}
                    className={`
                      flex items-center gap-4 px-4 py-3.5 rounded-2xl font-black transition-all group relative overflow-hidden
                      text-muted-foreground hover:text-[#FBB034] hover:bg-white/5
                    `}
                  >
                    <item.icon className="w-5 h-5 transition-all group-hover:scale-110" />
                    <span className="text-sm tracking-tight">{item.label}</span>
                  </a>
                );
              })}
            </>
          )}

          <div className="mt-8 pt-8 border-t border-white/5">
            <NavLink
              to="/"
              className="flex items-center gap-4 px-4 py-3.5 rounded-2xl font-black text-muted-foreground hover:text-white hover:bg-white/5 transition-all group"
            >
              <Home className="w-5 h-5" />
              <span className="text-sm tracking-tight">Return to Store</span>
            </NavLink>
          </div>
        </div>

        <div className="p-6">
          <button 
            onClick={handleLogout}
            className="flex items-center gap-4 w-full px-5 py-4 rounded-2xl text-red-400 bg-red-400/5 font-black hover:bg-red-400/10 transition-all group active:scale-95"
          >
            <LogOut className="w-5 h-5 group-hover:-translate-x-1 transition-transform" />
            <span className="text-sm">Sign Out</span>
          </button>
        </div>
      </motion.aside>
    </>
  );
};
