import { Capacitor } from "@capacitor/core";

/**
 * Burns "where and when" onto a photo, and reads the coordinates to burn.
 *
 * The overlay has to be drawn into the pixels rather than stored as metadata:
 * every image is re-encoded through a canvas before upload, which strips EXIF
 * (GPS included), and the PDF renderer only ever draws the image itself.
 *
 * Location is best-effort. If permission is refused, the device has no fix, or
 * the lookup is slow, the photo is still kept — just without the stamp.
 */

const LOCATION_TIMEOUT_MS = 8000;

/**
 * Current position as { lat, lng }, or null if it cannot be obtained.
 * Never throws and never blocks longer than LOCATION_TIMEOUT_MS.
 */
export async function getCaptureLocation() {
  try {
    if (Capacitor.isNativePlatform()) {
      const { Geolocation } = await import("@capacitor/geolocation");
      const permission = await Geolocation.checkPermissions();
      if (permission.location !== "granted") {
        const requested = await Geolocation.requestPermissions();
        if (requested.location !== "granted") return null;
      }
      const position = await Geolocation.getCurrentPosition({
        enableHighAccuracy: true,
        timeout: LOCATION_TIMEOUT_MS,
      });
      return {
        lat: position.coords.latitude,
        lng: position.coords.longitude,
      };
    }

    if (!navigator.geolocation) return null;
    return await new Promise((resolve) => {
      navigator.geolocation.getCurrentPosition(
        (position) =>
          resolve({
            lat: position.coords.latitude,
            lng: position.coords.longitude,
          }),
        () => resolve(null),
        { enableHighAccuracy: true, timeout: LOCATION_TIMEOUT_MS },
      );
    });
  } catch {
    // No plugin, no permission, no fix — the photo is worth more than the stamp.
    return null;
  }
}

/** "37.6971° N, 122.0904° W" */
export function formatCoordinates(lat, lng) {
  const format = (value, positive, negative) =>
    `${Math.abs(value).toFixed(4)}° ${value >= 0 ? positive : negative}`;
  return `${format(lat, "N", "S")}, ${format(lng, "E", "W")}`;
}

function formatTakenAt(takenAt) {
  const date = takenAt instanceof Date ? takenAt : new Date(takenAt);
  if (Number.isNaN(date.getTime())) return null;
  return date.toLocaleString(undefined, {
    year: "numeric",
    month: "numeric",
    day: "numeric",
    hour: "numeric",
    minute: "2-digit",
  });
}

function loadImage(source) {
  return new Promise((resolve, reject) => {
    const image = new Image();
    image.onload = () => resolve(image);
    image.onerror = () => reject(new Error("image_unreadable"));
    image.src = source;
  });
}

/**
 * Draws the location/date panel onto an image.
 *
 * @param {string} dataUrl            the photo, as a data URL
 * @param {object} info
 * @param {number} [info.lat]
 * @param {number} [info.lng]
 * @param {Date|string} [info.takenAt]
 * @param {number} [info.quality]
 * @returns {Promise<string>} the stamped photo as a JPEG data URL. If there is
 *   nothing to stamp, or drawing fails, the original data URL is returned.
 */
export async function stampPhoto(dataUrl, { lat, lng, takenAt, quality = 0.9 } = {}) {
  const hasLocation = Number.isFinite(lat) && Number.isFinite(lng);
  const when = takenAt ? formatTakenAt(takenAt) : null;
  if (!hasLocation && !when) return dataUrl;

  try {
    const image = await loadImage(dataUrl);
    const canvas = document.createElement("canvas");
    canvas.width = image.naturalWidth;
    canvas.height = image.naturalHeight;
    const ctx = canvas.getContext("2d");
    ctx.drawImage(image, 0, 0);

    const lines = [];
    if (hasLocation) lines.push({ icon: "\u{1F4CD}", text: formatCoordinates(lat, lng) });
    if (when) lines.push({ icon: "\u{1F4C5}", text: when });

    // Everything scales with the image so the panel reads the same on a phone
    // photo and on a full-resolution upload.
    const unit = Math.max(canvas.width, canvas.height) / 100;
    const fontSize = Math.round(unit * 2.6);
    const padding = Math.round(unit * 1.6);
    const lineGap = Math.round(fontSize * 0.55);
    const radius = Math.round(unit * 1.2);

    ctx.font = `600 ${fontSize}px system-ui, -apple-system, "Segoe UI", sans-serif`;
    ctx.textBaseline = "top";

    const widest = Math.max(
      ...lines.map((line) => ctx.measureText(`${line.icon}  ${line.text}`).width),
    );
    const boxWidth = Math.min(canvas.width - padding * 2, widest + padding * 2);
    const boxHeight = lines.length * fontSize + (lines.length - 1) * lineGap + padding * 2;
    const boxX = padding;
    const boxY = canvas.height - boxHeight - padding;

    ctx.fillStyle = "rgba(17, 20, 24, 0.55)";
    if (typeof ctx.roundRect === "function") {
      ctx.beginPath();
      ctx.roundRect(boxX, boxY, boxWidth, boxHeight, radius);
      ctx.fill();
    } else {
      ctx.fillRect(boxX, boxY, boxWidth, boxHeight);
    }

    ctx.fillStyle = "#ffffff";
    lines.forEach((line, index) => {
      const y = boxY + padding + index * (fontSize + lineGap);
      ctx.fillText(`${line.icon}  ${line.text}`, boxX + padding, y);
    });

    return canvas.toDataURL("image/jpeg", quality);
  } catch {
    return dataUrl;
  }
}
