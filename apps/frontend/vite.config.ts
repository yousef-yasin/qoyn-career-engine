/// <reference types="vitest/config" />
import { defineConfig, loadEnv } from "vite";

// In development the API is reached through Vite's proxy (same origin, so no CORS setup needed).
// QOYN_API_URL (process env or apps/frontend/.env.local) points the proxy at another backend.
export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, ".", "QOYN_"); // .env files + QOYN_* process variables
  const target = env.QOYN_API_URL || "http://127.0.0.1:8000";
  return {
    server: {
      port: 5173,
      strictPort: true,
      proxy: { "/v1": target, "/health": target },
    },
    build: {
      rollupOptions: { input: { console: "index.html", portal: "portal.html", allocation: "allocation.html" } },
    },
    test: {
      environment: "jsdom",
      include: ["tests/**/*.test.ts"],
    },
  };
});
