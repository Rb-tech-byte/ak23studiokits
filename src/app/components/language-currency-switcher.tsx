import { Globe, DollarSign } from 'lucide-react';
import { useLanguage } from '../context/language-context';
import { useCurrency } from '../context/currency-context';
import { motion, AnimatePresence } from 'motion/react';
import { useState, useRef, useEffect } from 'react';

export function LanguageCurrencySwitcher({ 
  direction = 'down', 
  align = 'right' 
}: { 
  direction?: 'up' | 'down',
  align?: 'left' | 'right'
}) {
  const { language, setLanguage } = useLanguage();
  const { currency, setCurrency } = useCurrency();
  const [showLanguageMenu, setShowLanguageMenu] = useState(false);
  const [showCurrencyMenu, setShowCurrencyMenu] = useState(false);
  const languageRef = useRef<HTMLDivElement>(null);
  const currencyRef = useRef<HTMLDivElement>(null);

  const menuBaseClasses = `absolute w-36 rounded-lg bg-card border border-[#FBB034]/20 shadow-lg overflow-hidden z-50 ${
    align === 'left' ? 'left-0' : 'right-0'
  }`;
  
  const menuClasses = direction === 'up' 
    ? `${menuBaseClasses} bottom-full mb-2`
    : `${menuBaseClasses} mt-2`;

  // Close menus when clicking outside
  useEffect(() => {
    const handleClickOutside = (event: MouseEvent) => {
      if (languageRef.current && !languageRef.current.contains(event.target as Node)) {
        setShowLanguageMenu(false);
      }
      if (currencyRef.current && !currencyRef.current.contains(event.target as Node)) {
        setShowCurrencyMenu(false);
      }
    };

    document.addEventListener('mousedown', handleClickOutside);
    return () => document.removeEventListener('mousedown', handleClickOutside);
  }, []);

  return (
    <div className="flex items-center gap-2">
      {/* Language Switcher */}
      <div className="relative" ref={languageRef}>
        <button
          onClick={() => {
            setShowLanguageMenu(!showLanguageMenu);
            setShowCurrencyMenu(false);
          }}
          className="flex items-center gap-2 px-3 py-2 text-sm text-foreground/70 hover:text-foreground transition-colors rounded-lg hover:bg-[#FBB034]/10"
        >
          <Globe className="h-4 w-4" />
          <span className="text-sm font-medium">{language === 'sw' ? 'SW' : 'EN'}</span>
        </button>

        <AnimatePresence>
          {showLanguageMenu && (
            <motion.div
              initial={{ opacity: 0, y: -10 }}
              animate={{ opacity: 1, y: 0 }}
              exit={{ opacity: 0, y: -10 }}
              className={menuClasses}
            >
              <button
                onClick={() => {
                  setLanguage('sw');
                  setShowLanguageMenu(false);
                }}
                className={`w-full px-4 py-2 text-left text-sm transition-colors ${
                  language === 'sw'
                    ? 'bg-[#FBB034]/20 text-[#FBB034]'
                    : 'text-foreground/70 hover:bg-[#FBB034]/10 hover:text-foreground'
                }`}
              >
                🇹🇿 Kiswahili
              </button>
              <button
                onClick={() => {
                  setLanguage('en');
                  setShowLanguageMenu(false);
                }}
                className={`w-full px-4 py-2 text-left text-sm transition-colors ${
                  language === 'en'
                    ? 'bg-[#FBB034]/20 text-[#FBB034]'
                    : 'text-foreground/70 hover:bg-[#FBB034]/10 hover:text-foreground'
                }`}
              >
                🇬🇧 English
              </button>
            </motion.div>
          )}
        </AnimatePresence>
      </div>

      {/* Currency Switcher */}
      <div className="relative" ref={currencyRef}>
        <button
          onClick={() => {
            setShowCurrencyMenu(!showCurrencyMenu);
            setShowLanguageMenu(false);
          }}
          className="flex items-center gap-2 px-3 py-2 text-sm text-foreground/70 hover:text-foreground transition-colors rounded-lg hover:bg-[#FBB034]/10"
        >
          <DollarSign className="h-4 w-4" />
          <span className="text-sm font-medium">{currency}</span>
        </button>

        <AnimatePresence>
          {showCurrencyMenu && (
            <motion.div
              initial={{ opacity: 0, y: -10 }}
              animate={{ opacity: 1, y: 0 }}
              exit={{ opacity: 0, y: -10 }}
              className={menuClasses}
            >
              <button
                onClick={() => {
                  setCurrency('TSH');
                  setShowCurrencyMenu(false);
                }}
                className={`w-full px-4 py-2 text-left text-sm transition-colors ${
                  currency === 'TSH'
                    ? 'bg-[#FBB034]/20 text-[#FBB034]'
                    : 'text-foreground/70 hover:bg-[#FBB034]/10 hover:text-foreground'
                }`}
              >
                TSH - Shilingi
              </button>
              <button
                onClick={() => {
                  setCurrency('USD');
                  setShowCurrencyMenu(false);
                }}
                className={`w-full px-4 py-2 text-left text-sm transition-colors ${
                  currency === 'USD'
                    ? 'bg-[#FBB034]/20 text-[#FBB034]'
                    : 'text-foreground/70 hover:bg-[#FBB034]/10 hover:text-foreground'
                }`}
              >
                USD - Dollar
              </button>
            </motion.div>
          )}
        </AnimatePresence>
      </div>
    </div>
  );
}
