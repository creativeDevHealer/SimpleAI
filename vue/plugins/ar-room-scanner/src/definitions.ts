import type { PluginListenerHandle } from '@capacitor/core';

/**
 * One corner of the room's floor polygon.
 *
 * Coordinates are metres in the ARCore world frame, projected onto the
 * horizontal floor plane. ARCore's world frame is right-handed with +Y
 * pointing up (against gravity), so (x, z) is the floor projection and the
 * polygon's winding is whatever order the user tapped the corners in.
 */
export interface RoomCorner {
  x: number;
  z: number;
  /** Calculated from two walls (hidden corner), not seen directly. */
  computed?: boolean;
}

/**
 * A door or window marked on one of the room's walls.
 *
 * `wallIndex` is the index of the wall segment, where wall `i` runs from
 * `corners[i]` to `corners[(i + 1) % corners.length]`. `offsetM` is the
 * distance in metres from `corners[wallIndex]` to the near edge of the
 * opening, measured along that wall.
 */
export interface RoomOpening {
  wallIndex: number;
  offsetM: number;
  widthM: number;
  heightM: number;
  type: 'door' | 'window';
}

/**
 * How the returned wall height was produced.
 *
 * - `arcore_planes`: the height was measured from an ARCore vertical plane
 *   that was detected next to one of the room's walls, and the user accepted
 *   that measurement unchanged.
 * - `arcore_manual_corners`: the height came from the `wallHeightM` option or
 *   from the value the user typed/confirmed in the scanner, because no usable
 *   vertical plane was detected (or the user overrode the measured value).
 *
 * The floor corners themselves are always placed by the user tapping them, on
 * both paths.
 */
export type RoomScanMethod = 'arcore_planes' | 'arcore_manual_corners';

export interface RoomScanResult {
  /** Floor polygon in capture order. Always at least 3 entries. */
  corners: RoomCorner[];
  /** Metres. Measured, or the value the user confirmed. */
  wallHeightM: number;
  /** Empty when the user marked no doors or windows. */
  openings: RoomOpening[];
  /** Outlets and switches marked on the walls; empty when none were marked. */
  points: RoomPoint[];
  /**
   * False when the user finished the walls with an open outline (e.g. three
   * walls in a U): the last corner is not joined to the first.
   */
  closed: boolean;
  /** 'default' (the 2.80 m default, kept) or 'entered' (typed by the user). Never measured. */
  heightSource: 'default' | 'entered';
  /** True only when the user explicitly asked for the corners to be squared to 90 degrees. */
  squareRequested: boolean;
  /** 0..1, derived from tracking quality and geometry sanity checks. */
  confidence: number;
  method: RoomScanMethod;
  /** True when the ARCore session reported hardware depth support. */
  deviceSupportsDepth: boolean;
}

export interface RoomPoint {
  /** Index into `corners` of the wall's first corner. */
  wallIndex: number;
  /** Metres along the wall from that corner. */
  offsetM: number;
  /** Metres above the floor. */
  heightM: number;
  type: 'outlet' | 'switch';
}

export interface RoomScanProgress {
  cornersPlaced: number;
  planeDetected: boolean;
  /** ARCore `TrackingState` name: `TRACKING`, `PAUSED` or `STOPPED`. */
  trackingState: string;
}

export interface ARRoomScannerSupport {
  supported: boolean;
  /**
   * Present whenever there is something worth showing the user: the reason the
   * device cannot do AR, or a note that Google Play Services for AR still has
   * to be installed or updated (the scanner prompts for that itself).
   */
  reason?: string;
}

export interface StartRoomScanOptions {
  /**
   * Wall height in metres to pre-fill in the scanner's confirmation step.
   * Defaults to 2.5 when omitted.
   */
  wallHeightM?: number;
}

/**
 * Rejection codes attached to `startRoomScan()` failures, so the UI can
 * distinguish "ask the user to install ARCore" from "this phone will never
 * work".
 */
export type ARRoomScannerErrorCode =
  /** The user denied the camera permission. */
  | 'PERMISSION_DENIED'
  /** Google Play Services for AR is missing and the user declined to install it. */
  | 'ARCORE_NOT_INSTALLED'
  /** Google Play Services for AR is installed but too old. */
  | 'ARCORE_TOO_OLD'
  /** The device is not on Google's ARCore supported device list. */
  | 'DEVICE_NOT_CAPABLE'
  /** Another app holds the camera. */
  | 'CAMERA_UNAVAILABLE'
  /** ARCore never reached a TRACKING state (too dark, no texture, moving too fast). */
  | 'TRACKING_FAILED'
  /** The user backed out of the scanner, or `cancel()` was called. */
  | 'CANCELLED'
  /** Anything else that went wrong while scanning. */
  | 'SCAN_FAILED'
  /** Returned by the web/iOS stub, which has no native implementation. */
  | 'UNAVAILABLE';

export interface ARRoomScannerPlugin {
  /**
   * Reports the running device's real ARCore capability. On Android this calls
   * `ArCoreApk.checkAvailability()`; it never assumes support.
   */
  isSupported(): Promise<ARRoomScannerSupport>;

  /**
   * Opens the native AR scanner and resolves with the measured room once the
   * user finishes. Rejects (with one of `ARRoomScannerErrorCode` as the error
   * code) if the user cancels, AR is unavailable, or tracking never
   * stabilises. It never resolves with invented geometry.
   */
  startRoomScan(options?: StartRoomScanOptions): Promise<RoomScanResult>;

  /** Closes the scanner if it is open. Safe to call when it is not. */
  cancel(): Promise<void>;

  addListener(
    eventName: 'roomScanProgress',
    listenerFunc: (progress: RoomScanProgress) => void,
  ): Promise<PluginListenerHandle>;

  /**
   * Each step between startRoomScan() and a live camera: native_called,
   * permission_requested/granted/denied, launching, screen_open,
   * arcore_installing, camera_starting, tracking.
   */
  addListener(
    eventName: 'roomScanStage',
    listenerFunc: (event: { stage: string }) => void,
  ): Promise<PluginListenerHandle>;

  removeAllListeners(): Promise<void>;
}
