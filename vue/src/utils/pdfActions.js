// src/utils/pdfActions.js
// Cross-platform helpers to open (view) and download a report PDF.
// Uses only already-installed Capacitor plugins: @capacitor/browser + @capacitor/filesystem.

import { Capacitor } from "@capacitor/core";
import { Browser } from "@capacitor/browser";

/**
 * Open a PDF for viewing.
 * - Native (Android/iOS): opens in the in-app system browser (native PDF viewer).
 * - Web: opens in a new browser tab.
 *
 * @param {string} url Absolute URL to the PDF.
 */
export async function openPdf(url) {
  if (!url) throw new Error("openPdf: missing url");
  if (Capacitor.isNativePlatform()) {
    await Browser.open({ url });
  } else {
    window.open(url, "_blank");
  }
}

/**
 * Download a PDF to the device.
 * - Native: saves into the Documents directory and returns the file URI.
 * - Web: triggers a real browser download via a blob object URL.
 *
 * @param {string} url      Absolute URL to the PDF.
 * @param {string} filename Suggested file name (with or without .pdf).
 * @returns {Promise<{native: boolean, uri?: string}>}
 */
export async function downloadPdf(url, filename = "report") {
  if (!url) throw new Error("downloadPdf: missing url");

  const safeName = String(filename).toLowerCase().endsWith(".pdf")
    ? filename
    : `${filename}.pdf`;

  const response = await fetch(url);
  if (!response.ok) {
    throw new Error(`downloadPdf: fetch failed (${response.status})`);
  }
  const blob = await response.blob();

  if (Capacitor.isNativePlatform()) {
    const { Filesystem, Directory } = await import("@capacitor/filesystem");
    const base64 = await blobToBase64(blob);
    const result = await Filesystem.writeFile({
      path: safeName,
      data: base64,
      directory: Directory.Documents,
      recursive: true,
    });
    return { native: true, uri: result.uri };
  }

  // Web: blob → object URL → anchor download (works cross-origin).
  const objectUrl = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = objectUrl;
  a.download = safeName;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
  return { native: false };
}

/**
 * Convert a Blob to a bare base64 string (no data: prefix), for Filesystem.writeFile.
 * @param {Blob} blob
 * @returns {Promise<string>}
 */
function blobToBase64(blob) {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onloadend = () => {
      const result = reader.result;
      const base64 =
        typeof result === "string" && result.includes(",")
          ? result.split(",")[1]
          : "";
      resolve(base64);
    };
    reader.onerror = reject;
    reader.readAsDataURL(blob);
  });
}
