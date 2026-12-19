import { createRoot } from "react-dom/client";
import App from "./app/App";
import "./styles/index.css";

// Suppress noisy third-party browser extension logs (e.g. MetaMask, web3 content scripts)
if (typeof window !== "undefined") {
  const originalWarn = console.warn;
  const originalError = console.error;

  console.warn = (...args: any[]) => {
    const msg = typeof args[0] === "string" ? args[0] : "";
    if (
      msg.includes("MaxListenersExceededWarning") ||
      msg.includes("EventEmitter memory leak") ||
      msg.includes("contentscript.js")
    ) {
      return;
    }
    originalWarn.apply(console, args);
  };

  console.error = (...args: any[]) => {
    const msg = typeof args[0] === "string" ? args[0] : "";
    if (
      msg.includes("MetaMask") ||
      msg.includes("Receiving end does not exist") ||
      msg.includes("Resetting the streams") ||
      msg.includes("contentscript.js")
    ) {
      return;
    }
    originalError.apply(console, args);
  };
}

createRoot(document.getElementById("root")!).render(<App />);