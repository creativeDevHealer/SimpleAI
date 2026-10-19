"use strict";
Object.defineProperty(exports, "__esModule", { value: true });
exports.ARRoomScannerWeb = void 0;
const core_1 = require("@capacitor/core");
/**
 * Stub used on the web and on iOS.
 *
 * There is no iOS project in this repository, so no ARKit implementation
 * exists yet. Rather than silently failing or pretending, both platforms get
 * this stub: `isSupported()` honestly answers `false` with a reason the UI can
 * show, and `startRoomScan()` rejects with the standard Capacitor
 * "unavailable" error.
 */
class ARRoomScannerWeb extends core_1.WebPlugin {
    async isSupported() {
        return {
            supported: false,
            reason: 'AR room measurement is only available in the Android app.',
        };
    }
    async startRoomScan(_options) {
        throw this.unavailable('AR room measurement is only available in the Android app.');
    }
    async cancel() {
        // Nothing can be running, so this is a no-op rather than an error.
    }
}
exports.ARRoomScannerWeb = ARRoomScannerWeb;
