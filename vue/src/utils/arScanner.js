import { Capacitor } from "@capacitor/core";

import { makeRoomFromPolygon, newElementId } from "./drawingOps.js";

/**
 * AR room measurement, backed by the ar-room-scanner plugin (ARCore on
 * Android). The user walks the room and taps each floor corner; the plugin
 * returns the corners in metres, a confirmed wall height and any doors or
 * windows marked on the walls. That converts straight into the app's own
 * drawing format, so the result lands on the drawing screen like a room drawn
 * by hand, and quantities are calculated from it exactly as from any drawing.
 *
 * Only Android has an implementation today. Everywhere else `isSupported`
 * says so plainly rather than offering a scan that cannot run.
 */

async function getPlugin() {
  const { ARRoomScanner } = await import("ar-room-scanner");
  return ARRoomScanner;
}

/** { supported, reason } — the device's real ARCore capability. */
export async function checkRoomScanSupport() {
  if (!Capacitor.isNativePlatform()) {
    return { supported: false, reason: "web" };
  }
  try {
    const plugin = await getPlugin();
    return await plugin.isSupported();
  } catch (error) {
    return { supported: false, reason: error?.message || "unavailable" };
  }
}

/**
 * Opens the native AR scan and resolves with the measured room.
 * Rejects with the plugin's error code (CANCELLED, TRACKING_FAILED, …) — a
 * failed scan never resolves with invented geometry.
 */
export async function scanRoom({ wallHeightM, onProgress } = {}) {
  const plugin = await getPlugin();
  let handle = null;
  try {
    if (onProgress) {
      handle = await plugin.addListener("roomScanProgress", onProgress);
    }
    return await plugin.startRoomScan(wallHeightM ? { wallHeightM } : {});
  } finally {
    if (handle) await handle.remove().catch(() => {});
  }
}

export async function cancelRoomScan() {
  try {
    const plugin = await getPlugin();
    await plugin.cancel();
  } catch {
    // Nothing is running, or the platform has no scanner — either way, done.
  }
}

/**
 * The scanned room as drawing elements: the room, one wall per traced edge,
 * floor, ceiling, and the doors and windows attached to their walls.
 *
 * Every element takes the same default material a hand-drawn one would, so a
 * scanned door starts as the catalogue's first door. A scan knows where a door
 * is, not which door it is, so that is a starting point the user reviews on
 * the drawing screen — not a claim about what is installed.
 */
export function roomScanToElements(result, { types = [], elements = [], defaultMaterial = null, labels = {} } = {}) {
  const corners = (result?.corners || []).map((c) => [Number(c.x), Number(c.z)]);
  const room = makeRoomFromPolygon(corners, {
    types,
    elements,
    defaultMaterial,
    labels,
    height: result?.wallHeightM,
  });
  if (!room.length) return [];

  const walls = room.filter((el) => el.type === "wall");
  const openings = (result?.openings || [])
    .map((op) => {
      const wall = walls[op.wallIndex];
      if (!wall) return null;
      const type = op.type === "window" ? "window" : "door";
      const opening = {
        id: newElementId(type),
        type,
        wallId: wall.id,
        offset: Math.max(0, Number(op.offsetM) || 0),
        width: Number(op.widthM) || 0,
        height: Number(op.heightM) || 0,
      };
      const materialId = typeof defaultMaterial === "function" ? defaultMaterial(type) : null;
      return materialId ? { ...opening, materialId } : opening;
    })
    .filter((op) => op && op.width > 0 && op.height > 0);

  return [...room, ...openings];
}

/** What the scan measured, kept with the drawing so the source stays auditable. */
export function roomScanMeta(result) {
  if (!result) return null;
  return {
    source: "ar_room_scan",
    method: result.method || null,
    confidence: Number.isFinite(Number(result.confidence)) ? Number(result.confidence) : null,
    corners: (result.corners || []).length,
    openings: (result.openings || []).length,
    wall_height_m: Number(result.wallHeightM) || null,
    device_supports_depth: !!result.deviceSupportsDepth,
    scanned_at: new Date().toISOString(),
  };
}
