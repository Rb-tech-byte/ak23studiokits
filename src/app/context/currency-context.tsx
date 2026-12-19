import React, { createContext, useContext, useState, useEffect } from 'react';
import api from '../services/api';

export type Currency = 'TSH' | 'USD';

interface CurrencyContextType {
  currency: Currency;
  setCurrency: (curr: Currency) => void;
  formatPrice: (priceUSD: any, priceTZS?: any) => string;
  convertPrice: (priceUSD: any, priceTZS?: any) => number;
  exchangeRate: number;
}

const CurrencyContext = createContext<CurrencyContextType | undefined>(undefined);

export function CurrencyProvider({ children }: { children: React.ReactNode }) {
  const [currency, setCurrencyState] = useState<Currency>(() => {
    const saved = localStorage.getItem('currency');
    return (saved as Currency) || 'TSH'; // Default correctly to TSH
  });

  const [exchangeRate, setExchangeRate] = useState<number>(() => {
    const cached = localStorage.getItem('exchange_rate');
    const parsed = cached ? Number(cached) : 0;
    return parsed > 0 ? parsed : 0;
  });

  useEffect(() => {
    // Fetch dynamic exchange rate from settings
    const fetchSettings = async () => {
      try {
        const response = await api.settings.get();
        if (response.success && response.data.exchange_rate) {
          const latestRate = Number(response.data.exchange_rate);
          if (latestRate > 0) {
            setExchangeRate(latestRate);
            localStorage.setItem('exchange_rate', String(latestRate));
          }
        }
      } catch (err) {
        console.error('Failed to fetch exchange rate settings:', err);
      }
    };
    fetchSettings();
  }, []);

  useEffect(() => {
    localStorage.setItem('currency', currency);
    // Sync with PHP backend
    document.cookie = `currency=${currency}; path=/; max-age=${60 * 60 * 24 * 30}; SameSite=Lax`;
  }, [currency]);

  const setCurrency = (curr: Currency) => {
    setCurrencyState(curr);
  };

  const convertPrice = (priceUSD: any, priceTZS?: any): number => {
    const numericUSD = Number(priceUSD) || 0;
    const numericTZS = Number(priceTZS) || 0;
    const rate = Number(exchangeRate) || 1;

    if (currency === 'USD') {
      // If TZS price exists, calculate USD dynamically to reflect current exchange rate
      if (numericTZS > 0) {
        return numericTZS / rate;
      }
      return numericUSD;
    }
    
    // If currency is TSH (or other non-USD)
    if (numericTZS > 0) {
      return numericTZS;
    }
    
    return numericUSD * rate;
  };
 
  const formatPrice = (priceUSD: any, priceTZS?: any): string => {
    const convertedPrice = convertPrice(priceUSD, priceTZS);
 
    if (currency === 'USD') {
      return `$${Number(convertedPrice).toFixed(2)}`;
    }
 
    // Format TSH with thousands separator
    return `TSH ${Number(convertedPrice).toLocaleString('en-US', { maximumFractionDigits: 0 })}`;
  };

  return (
    <CurrencyContext.Provider value={{ currency, setCurrency, formatPrice, convertPrice, exchangeRate }}>
      {children}
    </CurrencyContext.Provider>
  );
}

export function useCurrency() {
  const context = useContext(CurrencyContext);
  if (!context) {
    throw new Error('useCurrency must be used within CurrencyProvider');
  }
  return context;
}
