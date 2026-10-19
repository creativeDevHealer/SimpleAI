package com.simpleai.arroomscanner;

import java.lang.ref.WeakReference;

/**
 * The only link between the Capacitor plugin and the AR activity, besides the
 * activity result itself.
 *
 * The activity runs in its own task-stack entry, so there is no object graph
 * shared with the plugin instance. Progress frames and the cancel request
 * travel through these statics.
 */
final class RoomScanBridge {

    interface ProgressListener {
        void onRoomScanProgress(int cornersPlaced, boolean planeDetected, String trackingState);
    }

    private static volatile ProgressListener progressListener;
    private static volatile WeakReference<ARRoomScanActivity> activeActivity;

    private RoomScanBridge() {}

    static void setProgressListener(ProgressListener listener) {
        progressListener = listener;
    }

    static void clearProgressListener(ProgressListener listener) {
        if (progressListener == listener) {
            progressListener = null;
        }
    }

    static void emitProgress(int cornersPlaced, boolean planeDetected, String trackingState) {
        ProgressListener listener = progressListener;
        if (listener != null) {
            listener.onRoomScanProgress(cornersPlaced, planeDetected, trackingState);
        }
    }

    static void setActiveActivity(ARRoomScanActivity activity) {
        activeActivity = new WeakReference<>(activity);
    }

    static void clearActiveActivity(ARRoomScanActivity activity) {
        WeakReference<ARRoomScanActivity> reference = activeActivity;
        if (reference != null && reference.get() == activity) {
            activeActivity = null;
        }
    }

    /** @return true when a running scanner was asked to close. */
    static boolean requestCancel() {
        WeakReference<ARRoomScanActivity> reference = activeActivity;
        ARRoomScanActivity activity = reference == null ? null : reference.get();
        if (activity == null || activity.isFinishing()) {
            return false;
        }
        activity.runOnUiThread(activity::cancelFromPlugin);
        return true;
    }
}
