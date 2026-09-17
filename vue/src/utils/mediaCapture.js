import { Capacitor } from "@capacitor/core";

/**
 * Photo and video helpers for the AI scan (simpleai.pdf chapter 4).
 * Everything is resized to at most `maxSize` pixels and sent as JPEG.
 */

export async function compressToBlob(source, { maxSize = 1600, quality = 0.8 } = {}) {
  const url = typeof source === "string" ? source : URL.createObjectURL(source);
  try {
    const img = await new Promise((resolve, reject) => {
      const image = new Image();
      image.onload = () => resolve(image);
      image.onerror = () => reject(new Error("image_unreadable"));
      image.src = url;
    });
    const scale = Math.min(1, maxSize / Math.max(img.naturalWidth, img.naturalHeight));
    const canvas = document.createElement("canvas");
    canvas.width = Math.max(1, Math.round(img.naturalWidth * scale));
    canvas.height = Math.max(1, Math.round(img.naturalHeight * scale));
    const ctx = canvas.getContext("2d");
    ctx.fillStyle = "#fff";
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
    return await new Promise((resolve) => canvas.toBlob(resolve, "image/jpeg", quality));
  } finally {
    if (typeof source !== "string") URL.revokeObjectURL(url);
  }
}

/** Take a photo with the device camera (native) or the browser's file picker. */
export async function takePhoto() {
  if (Capacitor.isNativePlatform()) {
    const { Camera, CameraResultType, CameraSource, CameraDirection } = await import("@capacitor/camera");
    const photo = await Camera.getPhoto({
      quality: 80,
      width: 1600,
      height: 1600,
      resultType: CameraResultType.DataUrl,
      source: CameraSource.Camera,
      direction: CameraDirection.Rear,
      correctOrientation: true,
    });
    return compressToBlob(photo.dataUrl);
  }
  const file = await pickFile("image/*", "environment");
  return file ? compressToBlob(file) : null;
}

/** Open the file picker; resolves with the chosen File or null. */
export function pickFile(accept, capture = null) {
  return new Promise((resolve) => {
    const input = document.createElement("input");
    input.type = "file";
    input.accept = accept;
    if (capture) input.capture = capture;
    input.onchange = () => resolve(input.files?.[0] || null);
    input.oncancel = () => resolve(null);
    input.click();
  });
}

function seek(video, time) {
  return new Promise((resolve) => {
    const done = () => {
      video.removeEventListener("seeked", done);
      resolve();
    };
    video.addEventListener("seeked", done);
    video.currentTime = time;
    setTimeout(done, 4000);
  });
}

/**
 * Pull evenly spaced frames out of a walk-through video so the AI can read the
 * space from a single recording.
 */
export async function extractVideoFrames(file, { count = 8, maxSize = 1600, quality = 0.8 } = {}) {
  const url = URL.createObjectURL(file);
  try {
    const video = document.createElement("video");
    video.muted = true;
    video.playsInline = true;
    video.preload = "auto";
    video.src = url;
    await new Promise((resolve, reject) => {
      video.onloadedmetadata = resolve;
      video.onerror = () => reject(new Error("video_unreadable"));
      setTimeout(() => reject(new Error("video_unreadable")), 20000);
    });
    const duration = video.duration;
    if (!Number.isFinite(duration) || duration <= 0 || !video.videoWidth) throw new Error("video_unreadable");

    const frames = [];
    const scale = Math.min(1, maxSize / Math.max(video.videoWidth, video.videoHeight));
    const canvas = document.createElement("canvas");
    canvas.width = Math.round(video.videoWidth * scale);
    canvas.height = Math.round(video.videoHeight * scale);
    const ctx = canvas.getContext("2d");
    for (let i = 0; i < count; i++) {
      await seek(video, (duration * (i + 0.5)) / count);
      ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
      const blob = await new Promise((resolve) => canvas.toBlob(resolve, "image/jpeg", quality));
      if (blob) frames.push(blob);
    }
    return frames;
  } finally {
    URL.revokeObjectURL(url);
  }
}
