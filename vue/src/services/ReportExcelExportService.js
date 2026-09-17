import { Capacitor } from "@capacitor/core";
import api from "@/plugins/axios";

const XLSX_MIME =
  "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet";

export async function exportReportsToExcel(reportUuids, suggestedFileName) {
  if (!Array.isArray(reportUuids) || reportUuids.length === 0) {
    throw new Error("No reports selected");
  }

  try {
    const response = await api.post(
      "api/report-exports/excel",
      { report_uuids: reportUuids },
      { responseType: "blob" },
    );
    const blob = new Blob([response.data], { type: XLSX_MIME });
    const fileName = normalizeFileName(
      suggestedFileName ||
        getResponseFileName(response.headers?.["content-disposition"]),
    );

    if (Capacitor.isNativePlatform()) {
      const { Directory, Filesystem } = await import("@capacitor/filesystem");
      const result = await Filesystem.writeFile({
        path: fileName,
        data: await blobToBase64(blob),
        directory: Directory.Documents,
        recursive: true,
      });
      return { native: true, fileName, uri: result.uri };
    }

    const objectUrl = URL.createObjectURL(blob);
    const anchor = document.createElement("a");
    anchor.href = objectUrl;
    anchor.download = fileName;
    document.body.appendChild(anchor);
    anchor.click();
    anchor.remove();
    setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
    return { native: false, fileName };
  } catch (error) {
    const message = await readApiError(error);
    throw new Error(message || error.message || "Excel export failed");
  }
}

function getResponseFileName(contentDisposition) {
  if (!contentDisposition) return "";

  const encodedMatch = contentDisposition.match(/filename\*=UTF-8''([^;]+)/i);
  if (encodedMatch?.[1]) {
    try {
      return decodeURIComponent(encodedMatch[1]);
    } catch {
      return encodedMatch[1];
    }
  }

  const basicMatch = contentDisposition.match(/filename="?([^";]+)"?/i);
  return basicMatch?.[1] || "";
}

function normalizeFileName(value) {
  const baseName = String(value || "reports_export")
    .replace(/\.xlsx$/i, "")
    .replace(/[<>:"/\\|?*\u0000-\u001F]/g, "_")
    .trim()
    .slice(0, 100);
  return `${baseName || "reports_export"}.xlsx`;
}

async function readApiError(error) {
  const data = error?.response?.data;
  if (data instanceof Blob) {
    try {
      const payload = JSON.parse(await data.text());
      return payload?.message || "";
    } catch {
      return "";
    }
  }
  return data?.message || "";
}

function blobToBase64(blob) {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onloadend = () => {
      const result = typeof reader.result === "string" ? reader.result : "";
      resolve(result.includes(",") ? result.split(",")[1] : result);
    };
    reader.onerror = reject;
    reader.readAsDataURL(blob);
  });
}