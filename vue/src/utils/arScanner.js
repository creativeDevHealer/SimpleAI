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

let scannerModule = null;

/**
 * Run `fn` with the plugin.
 *
 * Never `return` the plugin from an async function (or `await` it): on a
 * device, Capacitor's plugin proxy answers every property — including `then`
 * — so the promise machinery treats it as a thenable and calls a native
 * "then" method that does not exist. The promise then never settles: that is
 * what left "Start scan" spinning on the client's phone, and what silently
 * hid the AR button before it. The browser stub has no `then`, which is why
 * it only ever happened in the app.
 */
async function withPlugin(fn) {
  scannerModule ||= import("ar-room-scanner");
  const { ARRoomScanner } = await scannerModule;
  return fn(ARRoomScanner);
}

/** { supported, reason } — the device's real ARCore capability. */
export async function checkRoomScanSupport() {
  if (!Capacitor.isNativePlatform()) {
    return { supported: false, reason: "web" };
  }
  try {
    return await withPlugin((plugin) => plugin.isSupported());
  } catch (error) {
    return { supported: false, reason: error?.message || "unavailable" };
  }
}

// Stages after which the AR screen is on top and the user is in control (or
// installing ARCore from Google Play): from there on, no time limit applies.
const SCREEN_STAGES = new Set(["screen_open", "arcore_installing", "camera_starting", "tracking"]);

/**
 * Opens the native AR scan and resolves with the measured room.
 * Rejects with the plugin's error code (CANCELLED, TRACKING_FAILED, …) — a
 * failed scan never resolves with invented geometry.
 *
 * A scan that never reaches the AR screen rejects with AR_DID_NOT_OPEN after
 * `openTimeoutMs`, carrying the last stage it reached (`error.stage`), so the
 * app never sits on a spinner and the failure can be reported precisely. A
 * camera-permission prompt waiting for the user does not count against it.
 */
export function scanRoom(options = {}) {
  return withPlugin((plugin) => runScan(plugin, options));
}

async function runScan(plugin, { wallHeightM, onProgress, onStage, openTimeoutMs = 20000 } = {}) {
  const handles = [];
  let stage = "js_called";
  let timer = null;
  try {
    if (onProgress) handles.push(await plugin.addListener("roomScanProgress", onProgress));
    handles.push(
      await plugin.addListener("roomScanStage", (event) => {
        stage = event?.stage || stage;
        onStage?.(stage);
      }),
    );

    const scan = plugin.startRoomScan(wallHeightM ? { wallHeightM: Number(wallHeightM) } : {});
    const watchdog = new Promise((_, reject) => {
      const check = () => {
        if (SCREEN_STAGES.has(stage)) return;
        if (stage === "permission_requested") {
          timer = setTimeout(check, openTimeoutMs);
          return;
        }
        const error = new Error("AR_DID_NOT_OPEN");
        error.code = "AR_DID_NOT_OPEN";
        error.stage = stage;
        reject(error);
      };
      timer = setTimeout(check, openTimeoutMs);
    });
    return await Promise.race([scan, watchdog]);
  } catch (error) {
    if (error && typeof error === "object" && !error.stage) error.stage = stage;
    throw error;
  } finally {
    clearTimeout(timer);
    for (const handle of handles) await handle.remove().catch(() => {});
  }
}

export async function cancelRoomScan() {
  try {
    await withPlugin((plugin) => plugin.cancel());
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
