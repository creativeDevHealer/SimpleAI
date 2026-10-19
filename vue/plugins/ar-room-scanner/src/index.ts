import { registerPlugin } from '@capacitor/core';

import type { ARRoomScannerPlugin } from './definitions.js';
import { ARRoomScannerWeb } from './web.js';

const ARRoomScanner = registerPlugin<ARRoomScannerPlugin>('ARRoomScanner', {
  web: new ARRoomScannerWeb(),
  // No ARKit implementation exists yet (this repo has no iOS project), so iOS
  // gets the same honest stub as the browser instead of a half-working path.
  ios: new ARRoomScannerWeb(),
});

export * from './definitions.js';
export { ARRoomScanner, ARRoomScannerWeb };
