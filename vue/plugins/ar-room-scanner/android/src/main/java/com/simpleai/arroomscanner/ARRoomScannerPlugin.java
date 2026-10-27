package com.simpleai.arroomscanner;

import android.Manifest;
import android.content.Intent;
import android.os.Build;
import android.os.Handler;
import android.os.Looper;
import androidx.activity.result.ActivityResult;
import com.getcapacitor.JSArray;
import com.getcapacitor.JSObject;
import com.getcapacitor.PermissionState;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.ActivityCallback;
import com.getcapacitor.annotation.CapacitorPlugin;
import com.getcapacitor.annotation.Permission;
import com.getcapacitor.annotation.PermissionCallback;
import com.google.ar.core.ArCoreApk;

/**
 * Capacitor bridge for the ARCore room scanner.
 *
 * <p>{@link #isSupported} answers from {@code ArCoreApk.checkAvailability()},
 * which is a real query against Google Play Services for AR on the device it is
 * running on. There is no hardcoded {@code true} anywhere in this class.
 */
@CapacitorPlugin(
    name = "ARRoomScanner",
    permissions = { @Permission(alias = ARRoomScannerPlugin.CAMERA, strings = { Manifest.permission.CAMERA }) }
)
public class ARRoomScannerPlugin extends Plugin implements RoomScanBridge.ProgressListener {

    static final String CAMERA = "camera";

    private static final String EVENT_PROGRESS = "roomScanProgress";
    /**
     * Each step between "Start scan" and a live camera, so the app can tell a
     * scan that is still opening from one that never will, and say where it
     * stopped.
     */
    private static final String EVENT_STAGE = "roomScanStage";

    private static final String ERR_PERMISSION_DENIED = "PERMISSION_DENIED";
    private static final String ERR_CANCELLED = "CANCELLED";
    private static final String ERR_SCAN_FAILED = "SCAN_FAILED";

    /**
     * {@code checkAvailability()} can answer "still checking" while it queries
     * Play Services, so it gets re-polled for a bounded time rather than being
     * treated as a failure. On a first run it can need several seconds to fetch
     * the supported-device list, so the window is 10 s, not 3.
     */
    private static final int MAX_AVAILABILITY_POLLS = 40;
    private static final long AVAILABILITY_POLL_MS = 250L;

    @Override
    public void load() {
        super.load();
        RoomScanBridge.setProgressListener(this);
    }

    @Override
    protected void handleOnDestroy() {
        RoomScanBridge.clearProgressListener(this);
        super.handleOnDestroy();
    }

    // ---- isSupported -------------------------------------------------------

    @PluginMethod
    public void isSupported(PluginCall call) {
        // ARCore itself requires API 24, which is also this plugin's minSdk.
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.N) {
            resolveSupport(call, false, "AR measurement needs Android 7.0 or newer.");
            return;
        }
        // checkAvailability() talks to Play Services and is documented to be
        // called from the main thread.
        getActivity().runOnUiThread(() -> pollAvailability(call, 0));
    }

    private void pollAvailability(PluginCall call, int attempt) {
        ArCoreApk.Availability availability;
        try {
            availability = ArCoreApk.getInstance().checkAvailability(getContext());
        } catch (Throwable t) {
            // A missing or broken Play Services install can throw here. That is
            // a genuine "not supported", not something to paper over.
            resolveSupport(call, false, "ARCore availability could not be determined: " + t.getMessage());
            return;
        }

        if (availability.isTransient()) {
            if (attempt >= MAX_AVAILABILITY_POLLS) {
                resolveSupport(call, false, "Timed out asking Google Play Services for AR whether this device is supported.");
                return;
            }
            new Handler(Looper.getMainLooper()).postDelayed(() -> pollAvailability(call, attempt + 1), AVAILABILITY_POLL_MS);
            return;
        }

        switch (availability) {
            case SUPPORTED_INSTALLED:
                resolveSupport(call, true, null);
                break;
            case SUPPORTED_NOT_INSTALLED:
                // The device is AR capable; startRoomScan() runs ARCore's own
                // install flow, so the feature should stay offered.
                resolveSupport(call, true, "Google Play Services for AR is not installed yet. Starting a scan will offer to install it.");
                break;
            case SUPPORTED_APK_TOO_OLD:
                resolveSupport(call, true, "Google Play Services for AR needs updating. Starting a scan will offer to update it.");
                break;
            case UNSUPPORTED_DEVICE_NOT_CAPABLE:
                resolveSupport(call, false, "This device is not on Google's ARCore supported device list, so a room cannot be measured with AR.");
                break;
            case UNKNOWN_ERROR:
                resolveSupport(call, false, "Google Play Services for AR reported an error on this device.");
                break;
            case UNKNOWN_TIMED_OUT:
                resolveSupport(call, false, "Google Play Services for AR did not respond. Check the network connection and try again.");
                break;
            default:
                resolveSupport(call, false, "ARCore availability is unknown on this device (" + availability.name() + ").");
                break;
        }
    }

    private void resolveSupport(PluginCall call, boolean supported, String reason) {
        JSObject result = new JSObject();
        result.put("supported", supported);
        if (reason != null) {
            result.put("reason", reason);
        }
        call.resolve(result);
    }

    // ---- startRoomScan -----------------------------------------------------

    @PluginMethod
    public void startRoomScan(PluginCall call) {
        onRoomScanStage("native_called");
        if (getPermissionState(CAMERA) != PermissionState.GRANTED) {
            onRoomScanStage("permission_requested");
            requestPermissionForAlias(CAMERA, call, "cameraPermissionCallback");
            return;
        }
        launchScanner(call);
    }

    @PermissionCallback
    private void cameraPermissionCallback(PluginCall call) {
        if (getPermissionState(CAMERA) == PermissionState.GRANTED) {
            onRoomScanStage("permission_granted");
            launchScanner(call);
        } else {
            onRoomScanStage("permission_denied");
            call.reject("Camera access is needed to measure the room.", ERR_PERMISSION_DENIED);
        }
    }

    private void launchScanner(PluginCall call) {
        Intent intent = new Intent(getContext(), ARRoomScanActivity.class);
        Double wallHeight = call.getDouble("wallHeightM");
        if (wallHeight != null) {
            intent.putExtra(ARRoomScanActivity.EXTRA_IN_WALL_HEIGHT, wallHeight.floatValue());
        }
        onRoomScanStage("launching");
        startActivityForResult(call, intent, "handleScanResult");
    }

    @ActivityCallback
    private void handleScanResult(PluginCall call, ActivityResult result) {
        if (call == null) {
            return;
        }

        Intent data = result.getData();

        if (result.getResultCode() != android.app.Activity.RESULT_OK) {
            String code = data == null ? null : data.getStringExtra(ARRoomScanActivity.EXTRA_OUT_ERROR_CODE);
            String message = data == null ? null : data.getStringExtra(ARRoomScanActivity.EXTRA_OUT_ERROR_MESSAGE);
            if (code != null) {
                call.reject(message != null ? message : "The room scan failed.", code);
            } else {
                call.reject("The room scan was cancelled.", ERR_CANCELLED);
            }
            return;
        }

        if (data == null) {
            call.reject("The room scan returned no data.", ERR_SCAN_FAILED);
            return;
        }

        float[] xs = data.getFloatArrayExtra(ARRoomScanActivity.EXTRA_OUT_CORNERS_X);
        float[] zs = data.getFloatArrayExtra(ARRoomScanActivity.EXTRA_OUT_CORNERS_Z);
        // An open outline may be a single wall (two corners); a closed one needs three.
        boolean closedOutline = data.getBooleanExtra(ARRoomScanActivity.EXTRA_OUT_CLOSED, true);
        if (xs == null || zs == null || xs.length != zs.length || xs.length < (closedOutline ? 3 : 2)) {
            // Never hand JavaScript a polygon that is not a polygon.
            call.reject("The scan did not produce a usable floor outline.", ERR_SCAN_FAILED);
            return;
        }

        boolean[] computed = data.getBooleanArrayExtra(ARRoomScanActivity.EXTRA_OUT_CORNER_COMPUTED);
        JSArray corners = new JSArray();
        for (int i = 0; i < xs.length; i++) {
            JSObject corner = new JSObject();
            corner.put("x", (double) xs[i]);
            corner.put("z", (double) zs[i]);
            // Calculated from two walls (hidden corner) rather than seen.
            corner.put("computed", computed != null && i < computed.length && computed[i]);
            corners.put(corner);
        }

        JSArray openings = new JSArray();
        int[] walls = data.getIntArrayExtra(ARRoomScanActivity.EXTRA_OUT_OPENING_WALL);
        float[] offsets = data.getFloatArrayExtra(ARRoomScanActivity.EXTRA_OUT_OPENING_OFFSET);
        float[] widths = data.getFloatArrayExtra(ARRoomScanActivity.EXTRA_OUT_OPENING_WIDTH);
        float[] heights = data.getFloatArrayExtra(ARRoomScanActivity.EXTRA_OUT_OPENING_HEIGHT);
        String[] types = data.getStringArrayExtra(ARRoomScanActivity.EXTRA_OUT_OPENING_TYPE);
        float[] bottoms = data.getFloatArrayExtra(ARRoomScanActivity.EXTRA_OUT_OPENING_BOTTOM);
        if (walls != null && offsets != null && widths != null && heights != null && types != null) {
            int count = Math.min(walls.length, Math.min(offsets.length, Math.min(widths.length, Math.min(heights.length, types.length))));
            for (int i = 0; i < count; i++) {
                JSObject opening = new JSObject();
                opening.put("wallIndex", walls[i]);
                opening.put("offsetM", (double) offsets[i]);
                opening.put("widthM", (double) widths[i]);
                opening.put("heightM", (double) heights[i]);
                opening.put("type", types[i]);
                if (bottoms != null && i < bottoms.length) {
                    opening.put("bottomM", (double) bottoms[i]);
                }
                openings.put(opening);
            }
        }

        // Outlets and switches marked on the walls.
        JSArray points = new JSArray();
        int[] pointWalls = data.getIntArrayExtra(ARRoomScanActivity.EXTRA_OUT_POINT_WALL);
        float[] pointOffsets = data.getFloatArrayExtra(ARRoomScanActivity.EXTRA_OUT_POINT_OFFSET);
        float[] pointHeights = data.getFloatArrayExtra(ARRoomScanActivity.EXTRA_OUT_POINT_HEIGHT);
        String[] pointTypes = data.getStringArrayExtra(ARRoomScanActivity.EXTRA_OUT_POINT_TYPE);
        if (pointWalls != null && pointOffsets != null && pointHeights != null && pointTypes != null) {
            int count = Math.min(pointWalls.length, Math.min(pointOffsets.length, Math.min(pointHeights.length, pointTypes.length)));
            for (int i = 0; i < count; i++) {
                JSObject point = new JSObject();
                point.put("wallIndex", pointWalls[i]);
                point.put("offsetM", (double) pointOffsets[i]);
                point.put("heightM", (double) pointHeights[i]);
                point.put("type", pointTypes[i]);
                points.put(point);
            }
        }

        String method = data.getStringExtra(ARRoomScanActivity.EXTRA_OUT_METHOD);
        if (method == null) {
            method = ARRoomScanActivity.METHOD_MANUAL;
        }

        JSObject response = new JSObject();
        response.put("corners", corners);
        response.put("wallHeightM", (double) data.getFloatExtra(ARRoomScanActivity.EXTRA_OUT_WALL_HEIGHT, ARRoomScanActivity.DEFAULT_WALL_HEIGHT_M));
        response.put("openings", openings);
        response.put("points", points);
        // An open outline (e.g. three walls in a U) is a finished measurement too.
        response.put("closed", data.getBooleanExtra(ARRoomScanActivity.EXTRA_OUT_CLOSED, true));
        String heightSource = data.getStringExtra(ARRoomScanActivity.EXTRA_OUT_HEIGHT_SOURCE);
        response.put("heightSource", heightSource != null ? heightSource : "default");
        // Squaring to 90 degrees happens only when the user asked for it.
        response.put("squareRequested", data.getBooleanExtra(ARRoomScanActivity.EXTRA_OUT_SQUARE, false));
        response.put("confidence", (double) data.getFloatExtra(ARRoomScanActivity.EXTRA_OUT_CONFIDENCE, 0f));
        response.put("method", method);
        response.put("deviceSupportsDepth", data.getBooleanExtra(ARRoomScanActivity.EXTRA_OUT_DEPTH, false));
        call.resolve(response);
    }

    // ---- cancel ------------------------------------------------------------

    @PluginMethod
    public void cancel(PluginCall call) {
        RoomScanBridge.requestCancel();
        // Resolving either way: "there was nothing to cancel" is not an error.
        call.resolve();
    }

    // ---- progress ----------------------------------------------------------

    @Override
    public void onRoomScanProgress(int cornersPlaced, boolean planeDetected, String trackingState) {
        if (!hasListeners(EVENT_PROGRESS)) {
            return;
        }
        JSObject progress = new JSObject();
        progress.put("cornersPlaced", cornersPlaced);
        progress.put("planeDetected", planeDetected);
        progress.put("trackingState", trackingState);
        notifyListeners(EVENT_PROGRESS, progress);
    }

    @Override
    public void onRoomScanStage(String stage) {
        JSObject event = new JSObject();
        event.put("stage", stage);
        notifyListeners(EVENT_STAGE, event);
    }
}
