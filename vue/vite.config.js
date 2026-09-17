import { defineConfig } from "vite";
import vue from "@vitejs/plugin-vue";
import vuetify from "vite-plugin-vuetify";
import fs from "fs";
import path from "path";

// ===== קביעת outDir =====
const isProduction = process.env.NODE_ENV === "production";
const isAppBuild = process.env.APP_BUILD === "true";

// זה הערך הנכון שהשתמשת בו:
let outDirSetting = "../public/dist";

if (isAppBuild) {
  outDirSetting = "./public";
}

const base = isAppBuild ? "./" : isProduction ? "/dist/" : "/";

// ===== פלאגין למניפסט =====
function generateManifestPlugin() {
  return {
    name: "generate-manifest",
    apply: "build",
    closeBundle() {
      const outDir = path.resolve(__dirname, outDirSetting);

      // .vite folder
      const viteDir = path.join(outDir, ".vite");
      if (!fs.existsSync(viteDir)) {
        fs.mkdirSync(viteDir, { recursive: true });
      }

      // תוכן המניפסט
      const manifest = {
        buildVersion: Date.now(),
        random: Math.random(),
      };

      const assetsDir = path.join(outDir, "assets");

      if (fs.existsSync(assetsDir)) {
        fs.readdirSync(assetsDir).forEach((file) => {
          if (file.endsWith(".js") || file.endsWith(".css")) {
            manifest[file] = { file };
          }
        });
      }

      const manifestPath = path.join(viteDir, "manifest.json");
      fs.writeFileSync(manifestPath, JSON.stringify(manifest, null, 2));

      console.log("[VITE] Manifest generated at:", manifestPath);
    },
  };
}

// ===== יצוא =====
export default defineConfig({
  plugins: [vue(), vuetify({ autoImport: true }), generateManifestPlugin()],
  base,
  build: {
    manifest: true,
    outDir: outDirSetting,
    emptyOutDir: true,
    rollupOptions: {
      input: "index.html",
      output: {
        manualChunks(id) {
          if (id.includes("exceljs")) return "exceljs";
          if (id.includes("pdfjs-dist")) return "pdfjs";
        },
      },
    },
    chunkSizeWarningLimit: 1000,
  },
  resolve: {
    alias: {
      "@": path.resolve(__dirname, "./src"),
    },
  },
  // Local development only: VITE_API_PROXY=http://localhost:8080 forwards API and
  // upload requests to a backend on this machine, so no CORS change is needed.
  server: process.env.VITE_API_PROXY
    ? {
        proxy: {
          "/api": { target: process.env.VITE_API_PROXY, changeOrigin: true },
          "/uploads": { target: process.env.VITE_API_PROXY, changeOrigin: true },
        },
      }
    : undefined,
});
