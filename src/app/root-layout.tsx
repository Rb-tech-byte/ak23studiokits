import { Layout } from "./components/layout";
import { ThemeProvider } from './context/theme-context';
import { LanguageProvider } from './context/language-context';
import { CurrencyProvider } from './context/currency-context';
import { CartProvider } from './context/cart-context';
import { SettingsProvider } from './context/settings-context';
import { Outlet } from "react-router";

// Root component with all providers
export function RootLayout() {
    return (
        <ThemeProvider>
            <SettingsProvider>
                <LanguageProvider>
                    <CurrencyProvider>
                        <CartProvider>
                            <Layout />
                        </CartProvider>
                    </CurrencyProvider>
                </LanguageProvider>
            </SettingsProvider>
        </ThemeProvider>
    );
}
