import React, { useState, useEffect } from 'react';
import { User, Mail, Shield, Smartphone, Globe, Camera, Lock, CheckCircle2, AlertCircle, Sun, Moon, Monitor } from 'lucide-react';
import api from '../../services/api';
import { useCurrency, Currency } from '../../context/currency-context';
import { useTheme } from '../../context/theme-context';
import { ThemeSwitcher } from '../../components/theme-switcher';

type TabType = 'profile' | 'security' | 'preferences';

export function Settings() {
  const { currency: globalCurrency, setCurrency } = useCurrency();
  const [activeTab, setActiveTab] = useState<TabType>('profile');
  const [loading, setLoading] = useState(false);
  const [message, setMessage] = useState<{ type: 'success' | 'error', text: string } | null>(null);
  
  const user = JSON.parse(localStorage.getItem('ak23_user') || '{}');

  const [profileData, setProfileData] = useState({
    full_name: user.full_name || '',
    email: user.email || ''
  });

  const [securityData, setSecurityData] = useState({
    current_password: '',
    new_password: '',
    confirm_password: ''
  });

  const [preferencesData, setPreferencesData] = useState({
    preferred_language: user.preferred_language || 'sw',
    preferred_currency: globalCurrency as string
  });

  // Sync preferences state when global currency changes
  useEffect(() => {
    if (globalCurrency !== preferencesData.preferred_currency) {
      setPreferencesData(prev => ({ ...prev, preferred_currency: globalCurrency as string }));
    }
  }, [globalCurrency]);

  const handleUpdateProfile = async (e: React.FormEvent) => {
    e.preventDefault();
    setLoading(true);
    setMessage(null);
    try {
      const res = await api.user.update({ action: 'profile', ...profileData });
      if (res.success) {
        setMessage({ type: 'success', text: res.message });
        const updatedUser = { ...user, ...profileData };
        localStorage.setItem('ak23_user', JSON.stringify(updatedUser));
      } else {
        setMessage({ type: 'error', text: res.message });
      }
    } catch (err: any) {
      setMessage({ type: 'error', text: err.message || 'Failed to update profile' });
    } finally {
      setLoading(false);
    }
  };

  const handleUpdateSecurity = async (e: React.FormEvent) => {
    e.preventDefault();
    if (securityData.new_password !== securityData.confirm_password) {
      setMessage({ type: 'error', text: 'New passwords do not match' });
      return;
    }
    setLoading(true);
    setMessage(null);
    try {
      const res = await api.user.update({ action: 'security', ...securityData });
      if (res.success) {
        setMessage({ type: 'success', text: res.message });
        setSecurityData({ current_password: '', new_password: '', confirm_password: '' });
      } else {
        setMessage({ type: 'error', text: res.message });
      }
    } catch (err: any) {
      setMessage({ type: 'error', text: err.message || 'Failed to update password' });
    } finally {
      setLoading(false);
    }
  };

  const handleUpdatePreferences = async (e: React.FormEvent) => {
    e.preventDefault();
    setLoading(true);
    setMessage(null);
    try {
      const res = await api.user.update({ action: 'preferences', ...preferencesData });
      if (res.success) {
        setMessage({ type: 'success', text: res.message });
        const updatedUser = { ...user, ...preferencesData };
        localStorage.setItem('ak23_user', JSON.stringify(updatedUser));
        
        // Sync with global CurrencyProvider
        setCurrency(preferencesData.preferred_currency as Currency);
      } else {
        setMessage({ type: 'error', text: res.message });
      }
    } catch (err: any) {
      setMessage({ type: 'error', text: err.message || 'Failed to update preferences' });
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="max-w-5xl mx-auto space-y-8 animate-in fade-in duration-500 pb-20">
      <div className="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
          <h2 className="text-4xl font-extrabold text-white tracking-tight">Account Settings</h2>
          <p className="text-slate-400 mt-2 text-lg">Manage your personal information and security preferences.</p>
        </div>
        <div className="flex items-center gap-3">
            <span className="px-3 py-1 rounded-full bg-emerald-500/10 text-emerald-500 text-xs font-bold border border-emerald-500/20 uppercase tracking-wider">Verified Account</span>
        </div>
      </div>

      {message && (
        <div className={`p-4 rounded-2xl flex items-center gap-3 animate-in slide-in-from-top-4 duration-300 ${
          message.type === 'success' ? 'bg-emerald-500/10 text-emerald-500 border border-emerald-500/20' : 'bg-red-500/10 text-red-500 border border-red-500/20'
        }`}>
          {message.type === 'success' ? <CheckCircle2 className="w-5 h-5" /> : <AlertCircle className="w-5 h-5" />}
          <p className="font-bold">{message.text}</p>
        </div>
      )}

      <div className="grid grid-cols-1 lg:grid-cols-12 gap-8">
        {/* Left Column: Profile Card */}
        <div className="lg:col-span-4 space-y-6">
            <div className="p-8 rounded-[2rem] border border-white/5 bg-slate-900/50 backdrop-blur-xl relative overflow-hidden group">
                <div className="absolute top-0 left-0 w-full h-1 bg-[#FBB034]"></div>
                
                <div className="text-center relative">
                    <div className="relative inline-block mb-6">
                        <div className="w-32 h-32 rounded-full border-4 border-[#FBB034]/20 p-1 bg-slate-800 ring-8 ring-white/5">
                            <img 
                              src={user.avatar_url || `https://ui-avatars.com/api/?name=${encodeURIComponent(user.full_name || 'U')}&background=f19034&color=fff&size=256`} 
                              className="w-full h-full rounded-full object-cover shadow-2xl" 
                              alt="Profile" 
                            />
                        </div>
                        <button className="absolute bottom-1 right-1 p-3 rounded-2xl bg-[#FBB034] text-white shadow-xl hover:scale-110 hover:bg-[#FBB034]/90 transition-all duration-300 border-4 border-[#0a0f1d]">
                            <Camera className="w-5 h-5" />
                        </button>
                    </div>
                    
                    <h3 className="text-2xl font-black text-white mb-1 leading-tight">{user.full_name}</h3>
                    <p className="text-slate-400 font-bold opacity-60">{user.email}</p>
                    
                    <div className="mt-8 grid grid-cols-2 gap-4">
                        <div className="p-4 rounded-2xl bg-white/5 border border-white/5 text-center group-hover:bg-[#FBB034]/5 transition-colors">
                            <p className="text-[10px] text-slate-500 font-black uppercase tracking-widest mb-1">Status</p>
                            <p className="text-white font-black text-xs">ACTIVE</p>
                        </div>
                        <div className="p-4 rounded-2xl bg-white/5 border border-white/5 text-center group-hover:bg-[#FBB034]/5 transition-colors">
                            <p className="text-[10px] text-slate-500 font-black uppercase tracking-widest mb-1">Role</p>
                            <p className="text-white font-black text-xs">ADMIN</p>
                        </div>
                    </div>
                </div>
            </div>

            <div className="p-4 rounded-[2rem] border border-white/5 bg-slate-900/50 backdrop-blur-xl">
                <nav className="space-y-2">
                    <button 
                      onClick={() => setActiveTab('profile')}
                      className={`w-full flex items-center gap-4 px-6 py-4 rounded-2xl font-black transition-all ${
                        activeTab === 'profile' ? 'bg-[#FBB034] text-white shadow-[0_8px_20px_rgba(241,144,52,0.3)]' : 'text-slate-400 hover:bg-white/5 hover:text-white'
                      }`}
                    >
                        <User className="w-5 h-5" />
                        <span className="text-xs uppercase tracking-widest">Profile Info</span>
                    </button>
                    <button 
                      onClick={() => setActiveTab('security')}
                      className={`w-full flex items-center gap-4 px-6 py-4 rounded-2xl font-black transition-all ${
                        activeTab === 'security' ? 'bg-[#FBB034] text-white shadow-[0_8px_20px_rgba(241,144,52,0.3)]' : 'text-slate-400 hover:bg-white/5 hover:text-white'
                      }`}
                    >
                        <Shield className="w-5 h-5" />
                        <span className="text-xs uppercase tracking-widest">Security</span>
                    </button>
                    <button 
                      onClick={() => setActiveTab('preferences')}
                      className={`w-full flex items-center gap-4 px-6 py-4 rounded-2xl font-black transition-all ${
                        activeTab === 'preferences' ? 'bg-[#FBB034] text-white shadow-[0_8px_20px_rgba(241,144,52,0.3)]' : 'text-slate-400 hover:bg-white/5 hover:text-white'
                      }`}
                    >
                        <Globe className="w-5 h-5" />
                        <span className="text-xs uppercase tracking-widest">Preferences</span>
                    </button>
                </nav>
            </div>
        </div>

        {/* Right Column: Forms */}
        <div className="lg:col-span-8 space-y-8">
            {/* Profile Tab */}
            {activeTab === 'profile' && (
              <div className="p-8 md:p-10 rounded-[2rem] border border-white/5 bg-slate-900/50 backdrop-blur-xl relative animate-in slide-in-from-right-4 duration-500">
                  <div className="flex items-center gap-3 mb-10">
                      <div className="p-3 rounded-2xl bg-orange-600/10 text-orange-500">
                          <User className="w-6 h-6" />
                      </div>
                      <h4 className="text-xl font-bold text-white">Profile Information</h4>
                  </div>
                  
                  <form onSubmit={handleUpdateProfile} className="space-y-8">
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-8">
                        <div className="space-y-3">
                            <label className="text-xs font-bold text-slate-500 uppercase tracking-[0.2em] ml-1">Full Name</label>
                            <div className="relative group">
                                <div className="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-slate-500 group-focus-within:text-[#FBB034] transition-colors">
                                    <User className="w-5 h-5" />
                                </div>
                                <input 
                                  type="text" 
                                  value={profileData.full_name} 
                                  onChange={(e) => setProfileData({...profileData, full_name: e.target.value})}
                                  className="block w-full pl-12 pr-4 py-4 rounded-2xl bg-slate-950/50 border border-white/5 text-white placeholder-slate-600 focus:outline-none focus:ring-2 focus:ring-[#FBB034]/20 focus:border-[#FBB034]/50 transition-all text-lg font-medium"
                                  placeholder="Your full name"
                                />
                            </div>
                        </div>
                        
                        <div className="space-y-3">
                            <label className="text-xs font-bold text-slate-500 uppercase tracking-[0.2em] ml-1">Email Address</label>
                            <div className="relative group">
                                <div className="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-slate-500 group-focus-within:text-[#FBB034] transition-colors">
                                    <Mail className="w-5 h-5" />
                                </div>
                                <input 
                                  type="email" 
                                  value={profileData.email} 
                                  onChange={(e) => setProfileData({...profileData, email: e.target.value})}
                                  className="block w-full pl-12 pr-4 py-4 rounded-2xl bg-slate-950/50 border border-white/5 text-white placeholder-slate-600 focus:outline-none focus:ring-2 focus:ring-[#FBB034]/20 focus:border-[#FBB034]/50 transition-all text-lg font-medium"
                                  placeholder="your@email.com"
                                />
                            </div>
                        </div>
                    </div>

                    <div className="flex items-center gap-6">
                        <button 
                          disabled={loading}
                          type="submit"
                          className="px-10 py-5 rounded-3xl bg-[#FBB034] text-white font-black hover:scale-[1.02] hover:bg-[#FBB034]/90 active:scale-95 transition-all duration-300 text-lg uppercase tracking-wider disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            {loading ? 'Saving...' : 'Save Changes'}
                        </button>
                    </div>
                  </form>
              </div>
            )}

            {/* Security Tab */}
            {activeTab === 'security' && (
              <div className="p-8 md:p-10 rounded-[2rem] border border-white/5 bg-slate-900/50 backdrop-blur-xl relative animate-in slide-in-from-right-4 duration-500">
                  <div className="flex items-center gap-3 mb-10">
                      <div className="p-3 rounded-2xl bg-orange-600/10 text-orange-500">
                          <Lock className="w-6 h-6" />
                      </div>
                      <h4 className="text-xl font-bold text-white">Security & Password</h4>
                  </div>
                  
                  <form onSubmit={handleUpdateSecurity} className="space-y-8">
                    <div className="space-y-6">
                        <div className="space-y-3">
                            <label className="text-xs font-bold text-slate-500 uppercase tracking-[0.2em] ml-1">Current Password</label>
                            <div className="relative group">
                                <div className="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-slate-500 group-focus-within:text-[#FBB034] transition-colors">
                                    <Shield className="w-5 h-5" />
                                </div>
                                <input 
                                  type="password" 
                                  value={securityData.current_password}
                                  onChange={(e) => setSecurityData({...securityData, current_password: e.target.value})}
                                  className="block w-full pl-12 pr-4 py-4 rounded-2xl bg-slate-950/50 border border-white/5 text-white focus:outline-none focus:ring-2 focus:ring-[#FBB034]/20 focus:border-[#FBB034]/50 transition-all text-lg font-medium"
                                  placeholder="••••••••"
                                />
                            </div>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 gap-8">
                          <div className="space-y-3">
                              <label className="text-xs font-bold text-slate-500 uppercase tracking-[0.2em] ml-1">New Password</label>
                              <div className="relative group">
                                  <div className="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-slate-500 group-focus-within:text-[#FBB034] transition-colors">
                                      <Lock className="w-5 h-5" />
                                  </div>
                                  <input 
                                    type="password" 
                                    value={securityData.new_password}
                                    onChange={(e) => setSecurityData({...securityData, new_password: e.target.value})}
                                    className="block w-full pl-12 pr-4 py-4 rounded-2xl bg-slate-950/50 border border-white/5 text-white focus:outline-none focus:ring-2 focus:ring-[#FBB034]/20 focus:border-[#FBB034]/50 transition-all text-lg font-medium"
                                    placeholder="••••••••"
                                  />
                              </div>
                          </div>
                          <div className="space-y-3">
                              <label className="text-xs font-bold text-slate-500 uppercase tracking-[0.2em] ml-1">Confirm Password</label>
                              <div className="relative group">
                                  <div className="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-slate-500 group-focus-within:text-[#FBB034] transition-colors">
                                      <Lock className="w-5 h-5" />
                                  </div>
                                  <input 
                                    type="password" 
                                    value={securityData.confirm_password}
                                    onChange={(e) => setSecurityData({...securityData, confirm_password: e.target.value})}
                                    className="block w-full pl-12 pr-4 py-4 rounded-2xl bg-slate-950/50 border border-white/5 text-white focus:outline-none focus:ring-2 focus:ring-[#FBB034]/20 focus:border-[#FBB034]/50 transition-all text-lg font-medium"
                                    placeholder="••••••••"
                                  />
                              </div>
                          </div>
                        </div>
                    </div>

                    <div className="flex items-center gap-6">
                        <button 
                          disabled={loading}
                          type="submit"
                          className="px-10 py-5 rounded-3xl bg-[#FBB034] text-white font-black hover:scale-[1.02] hover:bg-[#FBB034]/90 active:scale-95 transition-all duration-300 text-lg uppercase tracking-wider disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            {loading ? 'Updating...' : 'Update Password'}
                        </button>
                    </div>
                  </form>
              </div>
            )}

            {/* Preferences Tab */}
            {activeTab === 'preferences' && (
              <div className="p-8 md:p-10 rounded-[2rem] border border-border bg-card/60 backdrop-blur-xl relative animate-in slide-in-from-right-4 duration-500 space-y-8">
                  <div className="flex items-center gap-3">
                      <div className="p-3 rounded-2xl bg-[#FBB034]/10 text-[#FBB034]">
                          <Globe className="w-6 h-6" />
                      </div>
                      <h4 className="text-xl font-black text-foreground">System Preferences</h4>
                  </div>
                  
                  {/* Theme Selector Section */}
                  <div className="p-6 rounded-2xl border border-border bg-secondary/50 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                      <h5 className="text-sm font-bold text-foreground">Appearance Theme</h5>
                      <p className="text-xs text-muted-foreground mt-0.5">Choose between Light Mode, Signature Dark Mode, or System automatic theme.</p>
                    </div>
                    <ThemeSwitcher variant="segmented" />
                  </div>

                  <form onSubmit={handleUpdatePreferences} className="space-y-8">
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-8">
                        <div className="space-y-3">
                            <label className="text-[10px] font-black text-muted-foreground uppercase tracking-[0.2em] ml-1">Preferred Language</label>
                            <div className="relative">
                                <select 
                                  value={preferencesData.preferred_language}
                                  onChange={(e) => setPreferencesData({...preferencesData, preferred_language: e.target.value})}
                                  className="block w-full px-6 py-4 rounded-2xl bg-card border border-border text-foreground focus:outline-none focus:ring-2 focus:ring-[#FBB034]/20 focus:border-[#FBB034]/50 transition-all text-sm font-black appearance-none uppercase tracking-widest"
                                >
                                    <option value="sw" className="bg-card text-foreground">Kiswahili (Default)</option>
                                    <option value="en" className="bg-card text-foreground">English</option>
                                </select>
                            </div>
                        </div>
                        
                        <div className="space-y-3">
                            <label className="text-[10px] font-black text-muted-foreground uppercase tracking-[0.2em] ml-1">Preferred Currency</label>
                            <div className="relative">
                                <select 
                                  value={preferencesData.preferred_currency}
                                  onChange={(e) => setPreferencesData({...preferencesData, preferred_currency: e.target.value})}
                                  className="block w-full px-6 py-4 rounded-2xl bg-card border border-border text-foreground focus:outline-none focus:ring-2 focus:ring-[#FBB034]/20 focus:border-[#FBB034]/50 transition-all text-sm font-black appearance-none uppercase tracking-widest"
                                >
                                    <option value="TSH" className="bg-card text-foreground">TSH - Shilling</option>
                                    <option value="USD" className="bg-card text-foreground">USD - Dollar</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div className="flex items-center gap-6">
                        <button 
                          disabled={loading}
                          type="submit"
                          className="px-10 py-5 rounded-3xl bg-[#FBB034] text-black font-black hover:scale-[1.02] hover:bg-[#FBB034]/90 active:scale-95 transition-all duration-300 text-lg uppercase tracking-wider disabled:opacity-50 disabled:cursor-not-allowed shadow-md"
                        >
                            {loading ? 'Saving...' : 'Save Preferences'}
                        </button>
                    </div>
                  </form>
              </div>
            )}

            {/* Danger Zone */}
            <div className="p-8 rounded-[2rem] border border-red-500/10 bg-red-500/5 group hover:bg-red-500/10 transition-all duration-500 cursor-pointer flex items-center justify-between">
                <div className="flex items-center gap-6">
                    <div className="p-5 rounded-3xl bg-red-500/10 text-red-500 group-hover:scale-110 transition-all duration-500">
                        <Shield className="w-8 h-8" />
                    </div>
                    <div>
                        <h4 className="text-xl font-bold text-red-500">Danger Zone</h4>
                        <p className="text-red-500/60 font-medium">Deactivate your account and delete all data.</p>
                    </div>
                </div>
                <div className="w-14 h-14 rounded-full border border-red-500/20 flex items-center justify-center group-hover:bg-red-500 group-hover:text-white group-hover:border-transparent transition-all duration-500">
                    <Smartphone className="w-6 h-6" />
                </div>
            </div>
        </div>
      </div>
    </div>
  );
}
