import { Capacitor } from "@capacitor/core";

import { makeRoomFromPolygon, newElementId, squareCorners } from "./drawingOps.js";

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

// ---- A scan that outlives the app ------------------------------------------
//
// ARCore is memory-hungry: on a low-memory phone Android may close the app
// behind the AR screen. The room the user saved then comes back through
// Capacitor's `appRestoredResult` when the app restarts, not to the promise
// that started the scan. Which quote it belongs to is remembered before the
// scan starts, and the result is kept until that quote's scan screen applies it.

const PENDING_KEY = "ar_scan_pending";
const RESTORED_KEY = "ar_scan_restored";

function storage() {
  try {
    return window.localStorage;
  } catch {
    return null;
  }
}

/** Remember which quote a scan is for, in case the app is closed during it. */
export function rememberScanFor(quoteId) {
  storage()?.setItem(PENDING_KEY, JSON.stringify({ quoteId, at: Date.now() }));
}

export function forgetPendingScan() {
  storage()?.removeItem(PENDING_KEY);
}

/**
 * Call once at app start. When a scan result is restored, it is stored for
 * its quote and `onRestored(quoteId)` is called so the app can go there.
 */
export async function listenForRestoredScan(onRestored) {
  if (!Capacitor.isNativePlatform()) return;
  const { App } = await import("@capacitor/app");
  App.addListener("appRestoredResult", (event) => {
    if (event?.pluginId !== "ARRoomScanner" || event?.methodName !== "startRoomScan" || !event?.success) return;
    let pending = null;
    try {
      pending = JSON.parse(storage()?.getItem(PENDING_KEY) || "null");
    } catch {
      pending = null;
    }
    // Only a scan started in the last few hours, for a known quote.
    if (!pending?.quoteId || Date.now() - pending.at > 6 * 3600 * 1000) return;
    storage()?.setItem(RESTORED_KEY, JSON.stringify({ quoteId: pending.quoteId, result: event.data }));
    forgetPendingScan();
    onRestored?.(pending.quoteId);
  });
}

/** The restored scan for this quote, if any - returned once, then forgotten. */
export function takeRestoredScan(quoteId) {
  try {
    const saved = JSON.parse(storage()?.getItem(RESTORED_KEY) || "null");
    if (!saved || saved.quoteId !== quoteId || !saved.result) return null;
    storage()?.removeItem(RESTORED_KEY);
    return saved.result;
  } catch {
    return null;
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
 * The scan with its outline squared up (see `squareCorners`), when the room
 * is right-angled. Doors, windows, outlets and switches follow their wall:
 * their distance along it is stretched with it. `squared` says whether
 * anything changed, and is kept with the drawing.
 */
export function squareRoomScan(result) {
  // Never assume right angles (client's spec, section 6): square up only a
  // closed outline, and only when the user explicitly asked for it.
  if (!result?.squareRequested || result?.closed === false) return { ...result, squared: false };
  const corners = (result?.corners || []).map((c) => [Number(c.x), Number(c.z)]);
  const square = squareCorners(corners);
  if (!square) return { ...result, squared: false };
  const along = (list) =>
    (list || []).map((item) => ({ ...item, offsetM: (Number(item.offsetM) || 0) * (square.scale[item.wallIndex] ?? 1) }));
  return {
    ...result,
    corners: square.corners.map(([x, z], i) => ({ ...result.corners[i], x, z })),
    openings: along(result.openings),
    points: along(result.points),
    squared: true,
  };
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
  // Native floats arrive as 2.799999952316284: keep millimetres, drop the noise.
  const mm = (value) => Math.round(Number(value) * 1000) / 1000;
  const corners = (result?.corners || []).map((c) => [mm(c.x), mm(c.z)]);
  const room = makeRoomFromPolygon(corners, {
    types,
    elements,
    defaultMaterial,
    labels,
    height: result?.wallHeightM ? mm(result.wallHeightM) : result?.wallHeightM,
    open: result?.closed === false,
    closingCompleted: result?.closed !== false && (result?.corners || []).length >= 3,
    computedPoints: (result?.corners || []).filter((c) => c.computed).map((c) => [mm(c.x), mm(c.z)]),
    heightSource: result?.heightSource || null,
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
        offset: Math.max(0, mm(op.offsetM) || 0),
        width: mm(op.widthM) || 0,
        height: mm(op.heightM) || 0,
      };
      // How high its bottom edge is above the floor (a window sill), as measured.
      if (Number.isFinite(Number(op.bottomM))) opening.meta = { elevation_m: Math.max(0, mm(op.bottomM)) };
      const materialId = typeof defaultMaterial === "function" ? defaultMaterial(type) : null;
      return materialId ? { ...opening, materialId } : opening;
    })
    .filter((op) => op && op.width > 0 && op.height > 0);

  // Outlets and switches: electrical points just inside their wall, counted
  // and priced like any electrical point drawn by hand.
  const roomEl = room.find((el) => el.type === "room");
  const byCode = Object.fromEntries(types.map((t) => [t.code, t]));
  const electricalAllowed = !types.length || (byCode.electrical && byCode.electrical.is_active !== false);
  const centre = roomEl.points.reduce((acc, p) => [acc[0] + p[0] / roomEl.points.length, acc[1] + p[1] / roomEl.points.length], [0, 0]);
  const electrical = !electricalAllowed
    ? []
    : (result?.points || [])
        .map((point) => {
          const wall = walls[point.wallIndex];
          if (!wall) return null;
          const [a, b] = wall.points;
          const length = Math.hypot(b[0] - a[0], b[1] - a[1]) || 1;
          const ux = (b[0] - a[0]) / length;
          const uy = (b[1] - a[1]) / length;
          const along = Math.max(0, Math.min(length, Number(point.offsetM) || 0));
          const onWall = [a[0] + ux * along, a[1] + uy * along];
          // Step 15 cm into the room, so the point sits inside it on the plan.
          let nx = -uy;
          let ny = ux;
          if ((centre[0] - onWall[0]) * nx + (centre[1] - onWall[1]) * ny < 0) {
            nx = -nx;
            ny = -ny;
          }
          const position = [Math.round((onWall[0] + nx * 0.15) * 10000) / 10000, Math.round((onWall[1] + ny * 0.15) * 10000) / 10000];
          const type = point.type === "switch" ? "switch" : "outlet";
          const el = {
            id: newElementId("electrical"),
            type: "electrical",
            room: roomEl.id,
            label: labels[type] || (type === "switch" ? "Switch" : "Outlet"),
            points: [position],
            count: 1,
          };
          if (Number.isFinite(Number(point.heightM))) el.meta = { elevation_m: Math.max(0, mm(point.heightM)) };
          const materialId = typeof defaultMaterial === "function" ? defaultMaterial("electrical") : null;
          return materialId ? { ...el, materialId } : el;
        })
        .filter(Boolean);

  return [...room, ...openings, ...electrical];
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
    points: (result.points || []).length,
    squared: !!result.squared,
    closed: result.closed !== false,
    computed_corners: (result.corners || []).filter((c) => c.computed).length,
    square_requested: !!result.squareRequested,
    height_source: result.heightSource === "entered" ? "entered" : "default",
    wall_height_m: Number(result.wallHeightM) || null,
    device_supports_depth: !!result.deviceSupportsDepth,
    scanned_at: new Date().toISOString(),
  };
}
