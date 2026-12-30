import { existsSync, readFileSync } from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import react from "@vitejs/plugin-react";
import { defineConfig, loadEnv } from "vite";

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

const certDir = path.resolve(__dirname, "./config/certs");
const keyPath = path.join(certDir, "key.pem");
const certPath = path.join(certDir, "cert.pem");
const hasCertificates = existsSync(keyPath) && existsSync(certPath);

export default defineConfig(({ mode, command }) => {
  const env = loadEnv(mode, __dirname, "");
  const host = "127.0.0.1";
  const port = env.PORT ? parseInt(env.PORT, 10) : 5173;
  const shouldGenerateSourceMaps = command === "build" && mode !== "production";

  return {
    root: __dirname,
    appType: "custom",
    plugins: [react()],
    base: command === "serve" ? "/" : "./",
    server: {
      host,
      port,
      strictPort: true,
      cors: true,
      allowedHosts: true,
      hmr: true,
      https: hasCertificates
        ? {
            key: readFileSync(keyPath),
            cert: readFileSync(certPath),
          }
        : undefined,
    },
    resolve: {
      alias: {
        "@config": path.resolve(__dirname, "./config"),
        "@editor": path.resolve(__dirname, "./src/app/pages/forms/edit"),
        "@components": path.resolve(__dirname, "./src/app/components"),
        "@form-controls": path.resolve(
          __dirname,
          "./src/app/components/form-controls",
        ),
        "@ff-icons": path.resolve(__dirname, "./src/assets/icons"),
        "@ff-client": path.resolve(__dirname, "./src"),
        "@ff-widgets": path.resolve(__dirname, "../scripts/src/lib/cp/widgets"),
        "@ff-tip-dismissal": path.resolve(
          __dirname,
          "../scripts/src/lib/cp/tip-dismissal.ts",
        ),
        "@ff-dark-mode-tip": path.resolve(
          __dirname,
          "../scripts/src/lib/cp/dark-mode-tip.ts",
        ),
        "@ff-dark-mode-tip-styles": path.resolve(
          __dirname,
          "../styles/src/shared/dark-mode-tip.css",
        ),
        "@ff-chart-styles": path.resolve(
          __dirname,
          "../styles/src/shared/chart.css",
        ),
        "@ff-empty-state-styles": path.resolve(
          __dirname,
          "../styles/src/shared/empty-state.css",
        ),
      },
    },
    build: {
      target: "es2020",
      // Appearance comes from Craft's styles, outside this CSS bundle. Keep
      // light-dark() native so CSS lowering does not lose that color scheme.
      cssTarget: ["chrome123", "firefox120", "safari17.5"],
      emptyOutDir: true,
      sourcemap: shouldGenerateSourceMaps,
      manifest: "manifest.json",
      // Never let Vite empty the directory Craft is serving. build.mjs
      // validates and publishes the completed output, with the manifest last.
      outDir: path.resolve(__dirname, ".client-build"),
      rollupOptions: {
        input: path.resolve(__dirname, "./src/index.tsx"),
        output: {
          sourcemapExcludeSources: false,
        },
      },
    },
  };
});
