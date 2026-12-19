import { useRouteError, isRouteErrorResponse, Link } from "react-router";
import { AlertCircle, RefreshCw, Home } from "lucide-react";

export function RouteErrorBoundary() {
  const error = useRouteError();
  
  let errorMessage = "An unexpected error occurred.";
  let errorStatus: number | string = 500;

  if (isRouteErrorResponse(error)) {
    errorStatus = error.status;
    errorMessage = error.statusText || (typeof error.data === 'string' ? error.data : error.data?.message || errorMessage);
  } else if (error instanceof Error) {
    errorMessage = error.message;
  } else if (typeof error === 'string') {
    errorMessage = error;
  } else if (error && typeof error === 'object' && 'message' in (error as any)) {
    errorMessage = String((error as any).message);
  }

  return (
    <div className="min-h-[60vh] flex items-center justify-center p-6 bg-background text-foreground">
      <div className="max-w-md w-full text-center bg-card border border-border/40 rounded-2xl p-8 shadow-2xl">
        <div className="w-14 h-14 rounded-full bg-amber-500/10 text-amber-500 flex items-center justify-center mx-auto mb-4 border border-amber-500/20">
          <AlertCircle className="w-7 h-7" />
        </div>
        <h2 className="text-2xl font-black uppercase tracking-tight mb-2">Notice</h2>
        <p className="text-xs sm:text-sm text-muted-foreground mb-6 font-mono bg-muted/40 p-4 rounded-xl border border-white/5 break-words">
          {errorMessage}
        </p>
        <div className="flex gap-3 justify-center">
          <button
            onClick={() => window.location.reload()}
            className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-[#F59E0B] text-black text-xs font-black uppercase tracking-widest hover:bg-[#D97706] transition-all"
          >
            <RefreshCw className="w-4 h-4" /> Try Again
          </button>
          <Link
            to="/"
            className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl border border-white/10 text-xs font-black uppercase tracking-widest hover:bg-white/5 transition-colors"
          >
            <Home className="w-4 h-4" /> Home
          </Link>
        </div>
      </div>
    </div>
  );
}
