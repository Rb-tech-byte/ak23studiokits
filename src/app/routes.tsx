import { lazy, Suspense, type ReactNode } from "react";
import { createBrowserRouter } from "react-router";
import { RootLayout } from "./root-layout";
import { Home } from "./pages/home";
import { ProtectedRoute } from "./components/ProtectedRoute";
import { RouteErrorBoundary } from "./components/RouteErrorBoundary";

// Route-level code splitting: lazy-load non-home pages to reduce initial bundle size
const Products = lazy(() => import("./pages/products").then((m) => ({ default: m.Products })));
const ProductDetail = lazy(() => import("./pages/product-detail").then((m) => ({ default: m.ProductDetail })));
const Bundles = lazy(() => import("./pages/bundles").then((m) => ({ default: m.Bundles })));
const BundleDetail = lazy(() => import("./pages/bundle-detail").then((m) => ({ default: m.BundleDetail })));
const Cart = lazy(() => import("./pages/cart").then((m) => ({ default: m.Cart })));
const Checkout = lazy(() => import("./pages/checkout").then((m) => ({ default: m.Checkout })));
const CheckoutStatus = lazy(() => import("./pages/checkout-status").then((m) => ({ default: m.CheckoutStatus })));
const About = lazy(() => import("./pages/about").then((m) => ({ default: m.About })));
const Terms = lazy(() => import("./pages/terms").then((m) => ({ default: m.Terms })));
const Privacy = lazy(() => import("./pages/privacy").then((m) => ({ default: m.Privacy })));
const RefundPolicy = lazy(() => import("./pages/refund-policy").then((m) => ({ default: m.RefundPolicy })));
const Review = lazy(() => import("./pages/review").then((m) => ({ default: m.Review })));
const AdminReviews = lazy(() => import("./pages/dashboard/Reviews").then((m) => ({ default: m.AdminReviews })));
const Auth = lazy(() => import("./pages/auth").then((m) => ({ default: m.Auth })));
const AdminLogin = lazy(() => import("./pages/admin-login").then((m) => ({ default: m.AdminLogin })));
const UserDashboard = lazy(() => import("./pages/dashboard/UserDashboard").then((m) => ({ default: m.UserDashboard })));
const Overview = lazy(() => import("./pages/dashboard/Overview").then((m) => ({ default: m.Overview })));
const Library = lazy(() => import("./pages/dashboard/Library").then((m) => ({ default: m.Library })));
const Orders = lazy(() => import("./pages/dashboard/Orders").then((m) => ({ default: m.Orders })));
const Settings = lazy(() => import("./pages/dashboard/Settings").then((m) => ({ default: m.Settings })));
const NotFound = lazy(() => import("./pages/not-found").then((m) => ({ default: m.NotFound })));
const Share = lazy(() => import("./pages/share").then((m) => ({ default: m.Share })));
const Offers = lazy(() => import("./pages/offers").then((m) => ({ default: m.Offers })));
const SharedLanding = lazy(() => import("./pages/shared-landing").then((m) => ({ default: m.SharedLanding })));
const AffiliateDashboard = lazy(() => import("./pages/affiliate-dashboard").then((m) => ({ default: m.AffiliateDashboard })));
const SharedInvoice = lazy(() => import("./pages/shared-invoice").then((m) => ({ default: m.SharedInvoice })));
const AllMics = lazy(() => import("./pages/mic-test/all-mics").then((m) => ({ default: m.AllMics })));
const MicDetail = lazy(() => import("./pages/mic-test/mic-detail").then((m) => ({ default: m.MicDetail })));
const MicCompare = lazy(() => import("./pages/mic-test/compare").then((m) => ({ default: m.MicCompare })));
const AdsLanding = lazy(() => import("./pages/ads/AdsLanding").then((m) => ({ default: m.AdsLanding })));
const AdDetail = lazy(() => import("./pages/ads/AdDetail").then((m) => ({ default: m.AdDetail })));

const RouteLoader = () => (
  <div className="min-h-[50vh] flex items-center justify-center">
    <div className="h-8 w-8 rounded-full border-2 border-[#F59E0B]/30 border-t-[#F59E0B] animate-spin" aria-label="Loading" />
  </div>
);

const withSuspense = (node: ReactNode) => (
  <Suspense fallback={<RouteLoader />}>{node}</Suspense>
);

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
      { path: "products", element: withSuspense(<Products />) },
      { path: "products/:id", element: withSuspense(<ProductDetail />) },
      { path: "bundles", element: withSuspense(<Bundles />) },
      { path: "bundles/:id", element: withSuspense(<BundleDetail />) },
      { path: "share", element: withSuspense(<Share />) },
      { path: "offers", element: withSuspense(<Offers />) },
      { path: "shared/:token", element: withSuspense(<SharedLanding />) },
      { path: "shared/invoice/:token", element: withSuspense(<SharedInvoice />) },
      { path: "cart", element: withSuspense(<Cart />) },
      { path: "checkout", element: <ProtectedRoute>{withSuspense(<Checkout />)}</ProtectedRoute> },
      { path: "checkout/status", element: <ProtectedRoute>{withSuspense(<CheckoutStatus />)}</ProtectedRoute> },
      {
        element: <ProtectedRoute>{withSuspense(<UserDashboard />)}</ProtectedRoute>,
        children: [
          {
            path: "dashboard",
            children: [
              { index: true, element: withSuspense(<Overview />) },
              { path: "library", element: withSuspense(<Library />) },
              { path: "orders", element: withSuspense(<Orders />) },
              { path: "settings", element: withSuspense(<Settings />) },
              { path: "reviews", element: withSuspense(<AdminReviews />) },
            ],
          },
          { path: "affiliate", element: withSuspense(<AffiliateDashboard />) },
        ],
      },
      { path: "mic-test", element: withSuspense(<AllMics />) },
      { path: "mic-test/all", element: withSuspense(<AllMics />) },
      { path: "mic-test/all-mics", element: withSuspense(<AllMics />) },
      { path: "mic-test/compare", element: withSuspense(<MicCompare />) },
      { path: "mic-test/:slug", element: withSuspense(<MicDetail />) },
      { path: "ads", element: withSuspense(<AdsLanding />) },
      { path: "ads/:slug", element: withSuspense(<AdDetail />) },
      { path: "about", element: withSuspense(<About />) },
      { path: "terms", element: withSuspense(<Terms />) },
      { path: "privacy", element: withSuspense(<Privacy />) },
      { path: "refund-policy", element: withSuspense(<RefundPolicy />) },
      { path: "refund", element: withSuspense(<RefundPolicy />) },
      { path: "review", element: withSuspense(<Review />) },
      { path: "auth", element: withSuspense(<Auth />) },
      { path: "admin/login", element: withSuspense(<AdminLogin />) },
      { path: "admin", element: withSuspense(<AdminLogin />) },
      { path: "*", element: withSuspense(<NotFound />) },
    ],
  },
], {
  basename: getBasename(),
});
