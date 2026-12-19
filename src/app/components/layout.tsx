import { Outlet, Link, useLocation } from 'react-router';
import { ShoppingCart, User, Music2, Search, Menu, LayoutDashboard, Shield, Users, ChevronDown, ExternalLink, Layers, MapPin } from 'lucide-react';
import { useSettings } from '../context/settings-context';
import { useCart } from '../context/cart-context';
import { useLanguage } from '../context/language-context';
import { LanguageCurrencySwitcher } from './language-currency-switcher';
import { ThemeSwitcher } from './theme-switcher';
import { WhatsAppFloat } from './whatsapp-float';
import { SearchOverlay } from './search-overlay';
import { useState, useEffect, useRef } from 'react';
import { motion, AnimatePresence } from 'motion/react';
import api from '../services/api';
import {
  Sheet,
  SheetContent,
  SheetHeader,
  SheetTitle,
  SheetDescription,
  SheetTrigger,
} from './ui/sheet';

import { getAbsoluteUrl, isAdmin as checkIsAdmin } from '../utils/url';
import { useAnalytics } from '../hooks/useAnalytics';


export function Layout() {
  const { trackEvent } = useAnalytics();
  const { totalItems } = useCart();
  const { t } = useLanguage();
  const { settings, isLoading } = useSettings();
  const location = useLocation();
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
  const [searchOpen, setSearchOpen] = useState(false);
  const [servicesOpen, setServicesOpen] = useState(false);
  const [mobileServicesOpen, setMobileServicesOpen] = useState(false);
  const [user, setUser] = useState<any>(null);
  const servicesRef = useRef<HTMLDivElement>(null);

  // Close services dropdown when clicking outside
  useEffect(() => {
    const handler = (e: MouseEvent) => {
      if (servicesRef.current && !servicesRef.current.contains(e.target as Node)) {
        setServicesOpen(false);
      }
    };
    document.addEventListener('mousedown', handler);
    return () => document.removeEventListener('mousedown', handler);
  }, []);

  useEffect(() => {
    const userStr = localStorage.getItem('ak23_user');
    if (userStr) {
      try {
        setUser(JSON.parse(userStr));
      } catch (e) {
        localStorage.removeItem('ak23_user');
      }
    }
  }, [location.pathname]); // Re-check on navigation

  const isAdmin = checkIsAdmin(user);

  const navigation = [
    { name: t('nav.products'), path: '/products' },
    { name: 'Mic Test', path: '/mic-test' },
    { name: t('nav.bundles'), path: '/bundles' },
    { name: 'Share', path: '/share' },
    { name: t('nav.offers'), path: '/offers' },
    ...(isAdmin ? [] : [
      { name: 'Affiliate', path: '/affiliate' },
    ]),
    { name: t('nav.review'), path: '/review' },
  ];

  const serviceLinks = [
    { name: 'Ads', desc: 'Advertising Campaigns', url: '/ads', icon: '📺' },
    { name: 'Lipa Pole', desc: 'Flexible payment solutions', url: 'https://lipapole.ak23studiokits.com/', icon: '💳' },
    { name: 'Softwares', desc: 'Studio software tools', url: 'https://softwares.ak23studiokits.com/', icon: '💻' },
    { name: 'Studio Builder', desc: 'Build your dream studio', url: 'https://studiobuilder.ak23studiokits.com/', icon: '🏗️' },
    { name: 'Bongo Loops', desc: 'African music loops & samples', url: 'https://bongoloops.co.tz/', icon: '🥁' },
    { name: 'Maarifa Zone', desc: 'Knowledge & education hub', url: 'https://www.maarifazone.com/', icon: '📚' },
  ];

  // Affiliate Tracking
  useEffect(() => {
    const params = new URLSearchParams(location.search);
    const ref = params.get('ref');
    if (ref) {
      localStorage.setItem('affiliate_ref', ref);
      
      // Track click via API (POST)
      api.affiliate.trackClick(ref, window.location.href)
        .catch(err => console.error('Failed to track affiliate click:', err));
      
      // Remove ref from URL to keep it clean
      const searchParams = new URLSearchParams(location.search);
      searchParams.delete('ref');
      const newSearch = searchParams.toString();
      const newUrl = window.location.pathname + (newSearch ? '?' + newSearch : '') + window.location.hash;
      window.history.replaceState({}, '', newUrl);
    }
  }, [location]);

  const isActive = (path: string) => {
    return location.pathname === path;
  };

  const siteName = settings?.site_name || "AK23 STUDIO KITS";

  return (
    <div className="min-h-screen bg-background text-foreground">
      {/* Search Overlay */}
      <SearchOverlay isOpen={searchOpen} onClose={() => setSearchOpen(false)} />

      {/* Header */}
      <header className="sticky top-0 z-50 border-b border-[#FBB034]/20 bg-background/80 backdrop-blur-xl">
        <div className="container mx-auto px-4 py-4">
          <div className="flex items-center justify-between">
            {/* Logo */}
            <Link to="/" className="flex items-center gap-2 group">
              <div className="relative">
                <div className="absolute inset-0 bg-[#FBB034] opacity-20 blur-xl group-hover:opacity-40 transition-opacity" />
                {settings?.site_logo ? (
                  <img
                    src={getAbsoluteUrl(settings.site_logo)}
                    alt={siteName}
                    onError={(e) => {
                      (e.target as HTMLImageElement).src = getAbsoluteUrl('/logo.png');
                    }}
                    className="relative h-10 w-auto max-w-[150px] object-contain"
                  />
                ) : (
                  <Music2 className="relative h-8 w-8 text-[#FBB034]" />
                )}
              </div>
              <span className="text-xl font-bold bg-gradient-to-r from-[#FBB034] via-[#FBB034] to-[#FBB034] bg-clip-text text-transparent">
                {siteName}
              </span>
            </Link>

            {/* Desktop Navigation */}
            <nav className="hidden md:flex items-center gap-6">
              {navigation.map((item) => (
                <Link
                  key={item.path}
                  to={item.path}
                  className={`relative transition-colors text-sm ${
                    isActive(item.path)
                      ? 'text-[#FBB034]'
                      : 'text-foreground/70 hover:text-foreground'
                  }`}
                >
                  {item.name}
                  {isActive(item.path) && (
                    <motion.div
                      layoutId="navbar-indicator"
                      className="absolute -bottom-[21px] left-0 right-0 h-0.5 bg-gradient-to-r from-[#FBB034] via-[#FBB034] to-[#FBB034]"
                    />
                  )}
                </Link>
              ))}

              {/* Services Dropdown */}
              <div ref={servicesRef} className="relative">
                <button
                  onClick={() => setServicesOpen(o => !o)}
                  onMouseEnter={() => setServicesOpen(true)}
                  className={`flex items-center gap-1 text-sm transition-colors ${
                    servicesOpen ? 'text-[#FBB034]' : 'text-foreground/70 hover:text-foreground'
                  }`}
                >
                  <Layers className="h-3.5 w-3.5" />
                  Services
                  <ChevronDown className={`h-3.5 w-3.5 transition-transform duration-200 ${servicesOpen ? 'rotate-180 text-[#FBB034]' : ''}`} />
                </button>

                <AnimatePresence>
                  {servicesOpen && (
                    <motion.div
                      initial={{ opacity: 0, y: 8, scale: 0.97 }}
                      animate={{ opacity: 1, y: 0, scale: 1 }}
                      exit={{ opacity: 0, y: 8, scale: 0.97 }}
                      transition={{ duration: 0.15 }}
                      onMouseLeave={() => setServicesOpen(false)}
                      className="absolute top-full left-1/2 -translate-x-1/2 mt-3 w-72 z-[60] rounded-2xl border border-border bg-card/95 backdrop-blur-xl shadow-2xl overflow-hidden"
                    >
                      <div className="p-2">
                        <div className="px-3 py-2 text-xs font-black text-muted-foreground uppercase tracking-widest">Our Ecosystem</div>
                        {serviceLinks.map((link) => (
                          <a
                            key={link.url}
                            href={link.url}
                            target={link.url.startsWith('http') ? '_blank' : '_self'}
                            rel="noopener noreferrer"
                            onClick={() => setServicesOpen(false)}
                            className="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-[#FBB034]/10 group transition-all"
                          >
                            <span className="text-xl">{link.icon}</span>
                            <div className="flex-1 min-w-0">
                              <p className="text-sm font-bold text-foreground group-hover:text-[#FBB034] transition-colors">{link.name}</p>
                              <p className="text-xs text-muted-foreground truncate">{link.desc}</p>
                            </div>
                            <ExternalLink className="h-3 w-3 text-muted-foreground group-hover:text-[#FBB034] transition-colors flex-shrink-0" />
                          </a>
                        ))}
                      </div>
                    </motion.div>
                  )}
                </AnimatePresence>
              </div>
            </nav>

            {/* Right Actions */}
            <div className="flex items-center gap-2 sm:gap-3">
              {/* Theme Switcher (Desktop) */}
              <div className="hidden md:block">
                <ThemeSwitcher />
              </div>

              {/* Language and Currency Switcher */}
              <div className="hidden md:block">
                <LanguageCurrencySwitcher />
              </div>

              <button
                onClick={() => setSearchOpen(true)}
                className="hidden md:block p-2 text-foreground/70 hover:text-[#FBB034] transition-colors"
                title="Search products"
              >
                <Search className="h-5 w-5" />
              </button>
              <Link
                to="/cart"
                className="relative p-2 text-foreground/70 hover:text-[#FBB034] transition-colors"
              >
                <ShoppingCart className="h-5 w-5" />
                {totalItems > 0 && (
                  <motion.span
                    initial={{ scale: 0 }}
                    animate={{ scale: 1 }}
                    className="absolute -top-1 -right-1 h-5 w-5 rounded-full bg-gradient-to-r from-[#FBB034] to-[#FBB034] text-background text-xs flex items-center justify-center font-bold"
                  >
                    {totalItems}
                  </motion.span>
                )}
              </Link>

              {/* User Dashboard / Login */}
              <Link
                to={user ? "/dashboard" : "/auth"}
                className="hidden md:flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-foreground/70 hover:text-[#FBB034] hover:bg-[#FBB034]/10 transition-all font-bold"
                title={user ? "My Dashboard" : "User Login / Sign Up"}
              >
                <User className="h-4 w-4" />
                <span className="text-sm">{user ? "Dashboard" : "Login"}</span>
              </Link>

              {/* Admin Panel Link */}
              {isAdmin && (
                <a
                  href={getAbsoluteUrl('/dashboard/')}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="hidden md:flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-foreground/70 hover:text-[#FBB034] hover:bg-[#FBB034]/10 transition-all"
                  title="Admin Dashboard"
                >
                  <Shield className="h-4 w-4" />
                  <span className="text-sm font-medium">Admin</span>
                </a>
              )}

              {/* Mobile Actions */}
              <div className="flex md:hidden items-center gap-1">
                <ThemeSwitcher />
                <button
                  onClick={() => setSearchOpen(true)}
                  className="p-2 text-foreground/70 hover:text-[#FBB034] transition-colors"
                >
                  <Search className="h-5 w-5" />
                </button>
                <Sheet open={mobileMenuOpen} onOpenChange={setMobileMenuOpen}>
                  <SheetTrigger asChild>
                    <button className="p-2 text-foreground/70 hover:text-foreground transition-colors">
                      <Menu className="h-6 w-6" />
                    </button>
                  </SheetTrigger>
                  <SheetContent side="left" className="w-[85vw] sm:w-[400px] flex flex-col h-full">
                    <SheetHeader className="border-b border-[#FBB034]/20 pb-4 flex-shrink-0">
                      <SheetTitle className="sr-only">Mobile Menu</SheetTitle>
                      <SheetDescription className="sr-only">Navigational menu for mobile users</SheetDescription>
                      <div className="flex items-center justify-between">
                        <Link to="/" className="flex items-center gap-2" onClick={() => setMobileMenuOpen(false)}>
                          {settings?.site_logo ? (
                            <img 
                              src={getAbsoluteUrl(settings.site_logo)} 
                              alt={siteName} 
                              onError={(e) => {
                                (e.target as HTMLImageElement).src = getAbsoluteUrl('/logo.png');
                              }}
                              className="h-8 w-8 object-contain" 
                            />
                          ) : (
                            <Music2 className="h-8 w-8 text-[#FBB034]" />
                          ) }
                          <span className="text-xl font-bold bg-gradient-to-r from-[#FBB034] via-[#FBB034] to-[#FBB034] bg-clip-text text-transparent">
                            {siteName}
                          </span>
                        </Link>
                        <Link
                          to="/cart"
                          className="relative p-2 text-foreground/70 hover:text-[#FBB034] transition-colors"
                          onClick={() => setMobileMenuOpen(false)}
                        >
                          <ShoppingCart className="h-6 w-6" />
                          {totalItems > 0 && (
                            <span className="absolute -top-1 -right-1 h-5 w-5 rounded-full bg-gradient-to-r from-[#FBB034] to-[#FBB034] text-background text-xs flex items-center justify-center font-bold">
                              {totalItems}
                            </span>
                          )}
                        </Link>
                      </div>
                    </SheetHeader>

                    <div className="flex-1 overflow-y-auto py-8 scrollbar-hide">
                      <nav className="space-y-1">
                        {navigation.map((item) => (
                          <Link
                            key={item.path}
                            to={item.path}
                            onClick={() => setMobileMenuOpen(false)}
                            className={`flex items-center gap-3 py-3 px-4 rounded-lg transition-all ${isActive(item.path)
                              ? 'text-[#FBB034] bg-[#FBB034]/10 border-l-2 border-[#FBB034]'
                              : 'text-foreground/70 hover:text-foreground hover:bg-secondary'
                              }`}
                          >
                            {item.path === '/affiliate' && <Users className="h-4 w-4" />}
                            {item.name}
                          </Link>
                        ))}

                        {/* Services mobile section */}
                        <div>
                          <button
                            onClick={() => setMobileServicesOpen(o => !o)}
                            className="flex items-center gap-3 py-3 px-4 rounded-lg transition-all w-full text-foreground/70 hover:text-foreground hover:bg-secondary"
                          >
                            <Layers className="h-4 w-4" />
                            <span className="flex-1 text-left">Services</span>
                            <ChevronDown className={`h-4 w-4 transition-transform ${mobileServicesOpen ? 'rotate-180 text-[#FBB034]' : ''}`} />
                          </button>
                          <AnimatePresence>
                            {mobileServicesOpen && (
                              <motion.div
                                initial={{ height: 0, opacity: 0 }}
                                animate={{ height: 'auto', opacity: 1 }}
                                exit={{ height: 0, opacity: 0 }}
                                className="overflow-hidden"
                              >
                                <div className="pl-6 space-y-1 pb-2">
                                  {serviceLinks.map((link) => (
                                    <a
                                      key={link.url}
                                      href={link.url}
                                      target={link.url.startsWith('http') ? '_blank' : '_self'}
                                      rel="noopener noreferrer"
                                      onClick={() => setMobileMenuOpen(false)}
                                      className="flex items-center gap-3 py-2.5 px-3 rounded-lg text-foreground/60 hover:text-[#FBB034] hover:bg-[#FBB034]/5 transition-all"
                                    >
                                      <span>{link.icon}</span>
                                      <div className="flex-1 min-w-0">
                                        <p className="text-sm font-bold">{link.name}</p>
                                        <p className="text-xs text-foreground/30 truncate">{link.desc}</p>
                                      </div>
                                      <ExternalLink className="h-3 w-3 flex-shrink-0" />
                                    </a>
                                  ))}
                                </div>
                              </motion.div>
                            )}
                          </AnimatePresence>
                        </div>

                        {/* User Dashboard / Login - Mobile */}
                        <Link
                          to={user ? "/dashboard" : "/auth"}
                          onClick={() => setMobileMenuOpen(false)}
                          className={`flex items-center gap-3 py-3 px-4 rounded-lg transition-all ${isActive(user ? '/dashboard' : '/auth')
                              ? 'text-[#FBB034] bg-[#FBB034]/10 border-l-2 border-[#FBB034]'
                              : 'text-foreground/70 hover:text-foreground hover:bg-secondary'
                            }`}
                        >
                          <User className="h-4 w-4" />
                          {user ? "Dashboard" : "Login / Sign Up"}
                        </Link>
                        
                        {/* Admin Panel Link - Mobile */}
                        {isAdmin && (
                          <a
                            href={getAbsoluteUrl('/dashboard/')}
                            target="_blank"
                            rel="noopener noreferrer"
                            onClick={() => setMobileMenuOpen(false)}
                            className="flex items-center gap-3 py-3 px-4 rounded-lg transition-all text-foreground/70 hover:text-foreground hover:bg-secondary"
                          >
                            <Shield className="h-4 w-4" />
                            Admin Panel
                          </a>
                        )}

                      </nav>
                    </div>

                    <div className="mt-auto pt-6 pb-12 border-t border-[#FBB034]/20 space-y-4">
                      <div className="px-4 flex items-center justify-between">
                        <span className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">Theme</span>
                        <ThemeSwitcher variant="segmented" />
                      </div>
                      <div className="px-4 flex justify-center">
                        <LanguageCurrencySwitcher direction="up" align="left" />
                      </div>
                    </div>
                  </SheetContent>
                </Sheet>
              </div>
            </div>
          </div>
        </div>
      </header>

      {/* Main Content */}
      <main>
        <Outlet />
      </main>

      {/* Footer */}
      {!['/dashboard', '/affiliate', '/admin'].some(path => location.pathname.startsWith(path)) && (
        <footer className="border-t border-[#FBB034]/20 bg-card mt-20">
          <div className="container mx-auto px-4 py-12">
            <div className="grid grid-cols-1 md:grid-cols-4 gap-8">
              <div>
                <div className="flex items-center gap-2 mb-4">
                  {settings?.site_logo ? (
                    <img src={settings.site_logo} alt={siteName} className="h-6 w-auto max-w-[100px] object-contain" />
                  ) : (
                    <Music2 className="h-6 w-6 text-[#FBB034]" />
                  )}
                  <span className="font-bold bg-gradient-to-r from-[#FBB034] via-[#FBB034] to-[#FBB034] bg-clip-text text-transparent">
                    {siteName}
                  </span>
                </div>
                <p className="text-sm text-muted-foreground mb-4">
                  {t('footer.description')}
                </p>
                <a
                  href="https://maps.google.com/?q=Kinondoni+Biafra,+opposite+Morocco+Bus+Terminal,+Kinondoni,+Dar+es+Salaam+14110,+Tanzania"
                  target="_blank"
                  rel="noopener noreferrer"
                  className="inline-flex items-start gap-2.5 text-xs text-muted-foreground hover:text-[#FBB034] transition-colors group"
                >
                  <MapPin className="h-4 w-4 text-[#FBB034] shrink-0 mt-0.5 group-hover:scale-110 transition-transform" />
                  <span className="leading-relaxed">
                    {t('footer.address') || 'Kinondoni Biafra, opposite Morocco Bus Terminal, Kinondoni, Dar es Salaam 14110, Tanzania.'}
                  </span>
                </a>
              </div>
              <div>
                <h3 className="mb-4 text-[#FBB034]">{t('nav.products')}</h3>
                <ul className="space-y-2 text-sm text-muted-foreground">
                  <li><Link to="/products" className="hover:text-[#FBB034] transition-colors">{t('common.browseAll')}</Link></li>
                  <li><Link to="/products?category=microphones" className="hover:text-[#FBB034] transition-colors">{t('home.microphones')}</Link></li>
                  <li><Link to="/products?category=speakers" className="hover:text-[#FBB034] transition-colors">{t('home.speakers')}</Link></li>
                  <li><Link to="/products?category=headphones" className="hover:text-[#FBB034] transition-colors">{t('home.headphones')}</Link></li>
                </ul>
              </div>
              <div>
                <h3 className="mb-4 text-[#FBB034]">{t('footer.company')}</h3>
                <ul className="space-y-2 text-sm text-muted-foreground">
                  <li><Link to="/about" className="hover:text-[#FBB034] transition-colors">{t('nav.about')}</Link></li>
                  <li><Link to="/about" className="hover:text-[#FBB034] transition-colors">{t('footer.community')}</Link></li>
                  <li><Link to="/terms" className="hover:text-[#FBB034] transition-colors">{t('footer.terms')}</Link></li>
                  <li><Link to="/privacy" className="hover:text-[#FBB034] transition-colors">{t('footer.privacy')}</Link></li>
                  <li><Link to="/refund-policy" className="hover:text-[#FBB034] transition-colors">{t('footer.refund')}</Link></li>
                </ul>
              </div>
              <div>
                <h3 className="mb-4 text-[#FBB034]">{t('footer.support')}</h3>
                <ul className="space-y-2 text-sm text-muted-foreground">
                  <li><Link to="/refund-policy" className="hover:text-[#FBB034] transition-colors">{t('footer.refund')}</Link></li>
                  <li><Link to="/about" className="hover:text-[#FBB034] transition-colors">{t('footer.helpCenter')}</Link></li>
                  <li><Link to="/about" className="hover:text-[#FBB034] transition-colors">{t('footer.contact')}</Link></li>
                  <li><Link to="/terms" className="hover:text-[#FBB034] transition-colors">{t('footer.terms')}</Link></li>
                </ul>
              </div>
            </div>
            <div className="mt-12 pt-8 border-t border-[#FBB034]/20 text-center text-sm text-muted-foreground">
              <p>{t('footer.copyright')}</p>
            </div>
          </div>
        </footer>
      )}
      <WhatsAppFloat />
    </div>
  );
}