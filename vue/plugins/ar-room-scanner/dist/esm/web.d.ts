import { WebPlugin } from '@capacitor/core';
import type { ARRoomScannerPlugin, ARRoomScannerSupport, RoomScanResult, StartRoomScanOptions } from './definitions.js';
/**
 * Stub used on the web and on iOS.
 *
 * There is no iOS project in this repository, so no ARKit implementation
 * exists yet. Rather than silently failing or pretending, both platforms get
 * this stub: `isSupported()` honestly answers `false` with a reason the UI can
 * show, and `startRoomScan()` rejects with the standard Capacitor
 * "unavailable" error.
 */
export declare class ARRoomScannerWeb extends WebPlugin implements ARRoomScannerPlugin {
    isSupported(): Promise<ARRoomScannerSupport>;
    startRoomScan(_options?: StartRoomScanOptions): Promise<RoomScanResult>;
    cancel(): Promise<void>;
}
