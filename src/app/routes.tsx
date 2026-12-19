import { createBrowserRouter } from "react-router";
import { RootLayout } from "./root-layout";
import { Home } from "./pages/home";
import { Products } from "./pages/products";
import { ProductDetail } from "./pages/product-detail";
import { Bundles } from "./pages/bundles";
import { BundleDetail } from "./pages/bundle-detail";
import { Cart } from "./pages/cart";
import { Checkout } from "./pages/checkout";
import { CheckoutStatus } from "./pages/checkout-status";
import { About } from "./pages/about";
import { Terms } from "./pages/terms";
import { Privacy } from "./pages/privacy";
import { RefundPolicy } from "./pages/refund-policy";
import { Review } from "./pages/review";
import { AdminReviews } from "./pages/dashboard/Reviews";
import { Auth } from "./pages/auth";
import { AdminLogin } from "./pages/admin-login";
import { UserDashboard } from "./pages/dashboard/UserDashboard";
import { Overview } from "./pages/dashboard/Overview";
import { Library } from "./pages/dashboard/Library";
import { Orders } from "./pages/dashboard/Orders";
import { Settings } from "./pages/dashboard/Settings";
import { NotFound } from "./pages/not-found";
import { Share } from "./pages/share";
import { Offers } from "./pages/offers";
import { SharedLanding } from "./pages/shared-landing";
import { AffiliateDashboard } from "./pages/affiliate-dashboard";
import { ProtectedRoute } from "./components/ProtectedRoute";
import { SharedInvoice } from './pages/shared-invoice';
import { MicTestLanding } from './pages/mic-test/landing';
import { AllMics } from './pages/mic-test/all-mics';
import { MicDetail } from './pages/mic-test/mic-detail';
import { MicCompare } from './pages/mic-test/compare';
import { AdsLanding } from './pages/ads/AdsLanding';
import { AdDetail } from './pages/ads/AdDetail';
import { RouteErrorBoundary } from './components/RouteErrorBoundary';

const getBasename = (): string => {
  if (typeof window === 'undefined') return '/';
  const pathname = window.location.pathname;
  if (pathname.startsWith('/studio/') || pathname === '/studio') {
    return '/studio';
  }
  if (pathname.startsWith('/ak23studikit/') || pathname === '/ak23studikit') {
    return '/ak23studikit';
  }
  const envBase = (import.meta as any).env.VITE_BASE_PATH || '/';
  return envBase === '/' ? '/' : envBase.replace(/\/+$/, '');
};

// Router configuration for AK23 STUDIO KITS
export const router = createBrowserRouter([
  {
    path: "/",
    element: <RootLayout />,
    errorElement: <RouteErrorBoundary />,
    children: [
      { index: true, element: <Home /> },
      { path: "products", element: <Products /> },
      { path: "products/:id", element: <ProductDetail /> },
      { path: "bundles", element: <Bundles /> },
      { path: "bundles/:id", element: <BundleDetail /> },
      { path: "share", element: <Share /> },
      { path: "offers", element: <Offers /> },
      { path: "shared/:token", element: <SharedLanding /> },
      { path: "shared/invoice/:token", element: <SharedInvoice /> },
      { path: "cart", element: <Cart /> },
      { path: "checkout", element: <ProtectedRoute><Checkout /></ProtectedRoute> },
      { path: "checkout/status", element: <ProtectedRoute><CheckoutStatus /></ProtectedRoute> },
      { 
        element: <ProtectedRoute><UserDashboard /></ProtectedRoute>,
        children: [
          { 
            path: "dashboard", 
            children: [
              { index: true, element: <Overview /> },
              { path: "library", element: <Library /> },
              { path: "orders", element: <Orders /> },
              { path: "settings", element: <Settings /> },
            { path: "reviews", element: <AdminReviews /> },
            ]
          },
          { path: "affiliate", element: <AffiliateDashboard /> },
        ]
      },
      { path: "mic-test", element: <MicTestLanding /> },
      { path: "mic-test/all", element: <AllMics /> },
      { path: "mic-test/all-mics", element: <AllMics /> },
      { path: "mic-test/compare", element: <MicCompare /> },
      { path: "mic-test/:slug", element: <MicDetail /> },
      { path: "ads", element: <AdsLanding /> },
      { path: "ads/:slug", element: <AdDetail /> },
      { path: "about", element: <About /> },
      { path: "terms", element: <Terms /> },
      { path: "privacy", element: <Privacy /> },
      { path: "refund-policy", element: <RefundPolicy /> },
      { path: "refund", element: <RefundPolicy /> },
      { path: "review", element: <Review /> },
      { path: "auth", element: <Auth /> },
      { path: "admin/login", element: <AdminLogin /> },
      { path: "admin", element: <AdminLogin /> },
      { path: "*", element: <NotFound /> },
    ],
  },
], {
  basename: getBasename()
});