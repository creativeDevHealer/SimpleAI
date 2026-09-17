/**
 * PdfRendererService — המרת PDF לתמונות בצד הלקוח
 *
 * משתמש ב-pdfjs-dist לרנדור עמודי PDF ל-canvas → JPEG base64.
 * משמש במצב אופליין (native) כחלופה ל-Imagick בשרת.
 * בהתאמה לאיכות השרת: 150 DPI, JPEG quality 85%.
 */

let pdfjsLib = null;

const PDF_DPI = 150;
const PDF_DEFAULT_DPI = 72;
const SCALE = PDF_DPI / PDF_DEFAULT_DPI; // ~2.08
const JPEG_QUALITY = 0.85;

/**
 * טעינה עצלה של pdfjs-dist (רק כשנדרש)
 */
async function ensurePdfJs() {
  if (pdfjsLib) return pdfjsLib;

  pdfjsLib = await import("pdfjs-dist");

  // Configure worker — use URL import for Vite compatibility
  pdfjsLib.GlobalWorkerOptions.workerSrc = new URL(
    "pdfjs-dist/build/pdf.worker.mjs",
    import.meta.url,
  ).toString();

  return pdfjsLib;
}

/**
 * המרת PDF לתמונות JPEG
 *
 * @param {File|Blob|string} pdfSource - File object, Blob, או base64 data URI
 * @returns {Promise<string[]>} מערך של base64 data URIs (data:image/jpeg;base64,...)
 */
export async function renderPdfToImages(pdfSource) {
  const pdfjs = await ensurePdfJs();

  // Convert source to ArrayBuffer
  let data;
  if (pdfSource instanceof File || pdfSource instanceof Blob) {
    data = await pdfSource.arrayBuffer();
  } else if (typeof pdfSource === "string" && pdfSource.startsWith("data:")) {
    // base64 data URI → ArrayBuffer
    const base64 = pdfSource.split(",")[1];
    const binary = atob(base64);
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i++) {
      bytes[i] = binary.charCodeAt(i);
    }
    data = bytes.buffer;
  } else {
    throw new Error("Unsupported PDF source type");
  }

  const pdf = await pdfjs.getDocument({ data }).promise;
  const totalPages = pdf.numPages;
  const images = [];

  for (let pageNum = 1; pageNum <= totalPages; pageNum++) {
    const page = await pdf.getPage(pageNum);
    const viewport = page.getViewport({ scale: SCALE });

    // Create offscreen canvas
    const canvas = document.createElement("canvas");
    canvas.width = viewport.width;
    canvas.height = viewport.height;
    const ctx = canvas.getContext("2d");

    await page.render({ canvasContext: ctx, viewport }).promise;

    const base64 = canvas.toDataURL("image/jpeg", JPEG_QUALITY);
    images.push(base64);

    // Cleanup
    page.cleanup();
  }

  pdf.destroy();
  return images;
}
