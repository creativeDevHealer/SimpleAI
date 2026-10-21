package com.simpleai.arroomscanner;

import android.Manifest;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.opengl.GLES20;
import android.opengl.GLSurfaceView;
import android.opengl.Matrix;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.text.InputType;
import android.util.Log;
import android.util.TypedValue;
import android.view.GestureDetector;
import android.view.Gravity;
import android.view.MotionEvent;
import android.view.View;
import android.view.ViewGroup;
import android.view.WindowManager;
import android.widget.Button;
import android.widget.EditText;
import android.widget.FrameLayout;
import android.widget.LinearLayout;
import android.widget.TextView;
import android.widget.Toast;
import androidx.appcompat.app.AlertDialog;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.content.ContextCompat;
import com.google.ar.core.Anchor;
import com.google.ar.core.ArCoreApk;
import com.google.ar.core.Camera;
import com.google.ar.core.Config;
import com.google.ar.core.DepthPoint;
import com.google.ar.core.Frame;
import com.google.ar.core.HitResult;
import com.google.ar.core.Plane;
import com.google.ar.core.Point;
import com.google.ar.core.Pose;
import com.google.ar.core.Session;
import com.google.ar.core.Trackable;
import com.google.ar.core.TrackingFailureReason;
import com.google.ar.core.TrackingState;
import com.google.ar.core.exceptions.CameraNotAvailableException;
import com.google.ar.core.exceptions.UnavailableApkTooOldException;
import com.google.ar.core.exceptions.UnavailableArcoreNotInstalledException;
import com.google.ar.core.exceptions.UnavailableDeviceNotCompatibleException;
import com.google.ar.core.exceptions.UnavailableSdkTooOldException;
import com.google.ar.core.exceptions.UnavailableUserDeclinedInstallationException;
import java.nio.FloatBuffer;
import java.util.ArrayList;
import java.util.Collection;
import java.util.List;
import java.util.Locale;
import java.util.concurrent.ArrayBlockingQueue;
import java.util.concurrent.atomic.AtomicBoolean;
import java.util.concurrent.atomic.AtomicInteger;
import javax.microedition.khronos.egl.EGLConfig;
import javax.microedition.khronos.opengles.GL10;

/**
 * The AR room scanner.
 *
 * <p>Flow:
 *
 * <ol>
 *   <li>Open an ARCore session with horizontal + vertical plane finding, and
 *       show the camera feed with the detected planes outlined.
 *   <li>The user taps each floor corner in order. Each tap is resolved with
 *       {@link Frame#hitTest} against a horizontal, upward-facing plane; if the
 *       tap lands outside the detected plane polygon but a floor plane is
 *       locked, the tap is resolved by intersecting the camera ray with that
 *       plane's infinite extension (marked as extrapolated, which lowers the
 *       reported confidence). Every corner becomes a real ARCore {@link Anchor}
 *       so it keeps its world position as tracking refines.
 *   <li>Once at least three corners exist the user closes the polygon, then
 *       optionally marks doors and windows by tapping two opposite corners of
 *       each opening on a wall.
 *   <li>Wall height is measured from a detected vertical plane next to one of
 *       the walls when one is available; the user always confirms the number.
 * </ol>
 *
 * <p>Nothing here invents geometry: if ARCore cannot be started, or tracking
 * never reaches {@link TrackingState#TRACKING}, the activity finishes with an
 * error code and the plugin rejects the call.
 */
public class ARRoomScanActivity extends AppCompatActivity implements GLSurfaceView.Renderer {

    private static final String TAG = "ARRoomScanner";

    // ---- Intent contract ---------------------------------------------------

    static final String EXTRA_IN_WALL_HEIGHT = "in_wallHeightM";

    static final String EXTRA_OUT_CORNERS_X = "out_cornersX";
    static final String EXTRA_OUT_CORNERS_Z = "out_cornersZ";
    static final String EXTRA_OUT_WALL_HEIGHT = "out_wallHeightM";
    static final String EXTRA_OUT_METHOD = "out_method";
    static final String EXTRA_OUT_CONFIDENCE = "out_confidence";
    static final String EXTRA_OUT_DEPTH = "out_deviceSupportsDepth";
    static final String EXTRA_OUT_OPENING_WALL = "out_openingWall";
    static final String EXTRA_OUT_OPENING_OFFSET = "out_openingOffset";
    static final String EXTRA_OUT_OPENING_WIDTH = "out_openingWidth";
    static final String EXTRA_OUT_OPENING_HEIGHT = "out_openingHeight";
    static final String EXTRA_OUT_OPENING_TYPE = "out_openingType";
    // Electrical points (outlets, switches) marked on a wall.
    static final String EXTRA_OUT_POINT_WALL = "out_pointWall";
    static final String EXTRA_OUT_POINT_OFFSET = "out_pointOffset";
    static final String EXTRA_OUT_POINT_HEIGHT = "out_pointHeight";
    static final String EXTRA_OUT_POINT_TYPE = "out_pointType";
    static final String EXTRA_OUT_ERROR_CODE = "out_errorCode";
    static final String EXTRA_OUT_ERROR_MESSAGE = "out_errorMessage";

    static final String METHOD_PLANES = "arcore_planes";
    static final String METHOD_MANUAL = "arcore_manual_corners";

    static final String ERR_PERMISSION_DENIED = "PERMISSION_DENIED";
    static final String ERR_ARCORE_NOT_INSTALLED = "ARCORE_NOT_INSTALLED";
    static final String ERR_ARCORE_TOO_OLD = "ARCORE_TOO_OLD";
    static final String ERR_DEVICE_NOT_CAPABLE = "DEVICE_NOT_CAPABLE";
    static final String ERR_CAMERA_UNAVAILABLE = "CAMERA_UNAVAILABLE";
    static final String ERR_TRACKING_FAILED = "TRACKING_FAILED";
    static final String ERR_SCAN_FAILED = "SCAN_FAILED";

    static final float DEFAULT_WALL_HEIGHT_M = 2.5f;

    // ---- Tuning ------------------------------------------------------------

    /** Below this a "wall" is a desk or a box, not a wall. */
    private static final float MIN_PLAUSIBLE_WALL_M = 1.8f;
    private static final float MAX_PLAUSIBLE_WALL_M = 6.0f;
    /** A vertical plane further than this from any wall segment is not this room's wall. */
    private static final float WALL_PROXIMITY_M = 1.5f;
    /** Reject corners resolved absurdly far away; ARCore's plane extension gets unreliable. */
    private static final float MAX_CORNER_DISTANCE_M = 25f;
    private static final float MIN_OPENING_WIDTH_M = 0.2f;
    private static final float MAX_OPENING_WIDTH_M = 5.0f;
    private static final float MIN_OPENING_HEIGHT_M = 0.2f;
    private static final float MAX_OPENING_HEIGHT_M = 3.5f;
    private static final int MAX_CORNERS = 24;
    /** A hit this close to the floor height counts as on the floor. */
    private static final float FLOOR_TOLERANCE_M = 0.15f;
    /** Smaller horizontal patches are ignored when choosing the floor. */
    private static final float MIN_FLOOR_AREA_M2 = 0.1f;
    /** A lower horizontal plane this far below the current one replaces it (a counter is not the floor). */
    private static final float FLOOR_SWITCH_DROP_M = 0.3f;
    private static final long TRACKING_TIMEOUT_MS = 40_000L;

    private static final int PHASE_CORNERS = 0;
    private static final int PHASE_OPENINGS = 1;

    private static final int OPENING_NONE = 0;
    private static final int OPENING_DOOR = 1;
    private static final int OPENING_WINDOW = 2;
    private static final int MARK_OUTLET = 3;
    private static final int MARK_SWITCH = 4;

    // ---- Views -------------------------------------------------------------

    private GLSurfaceView surfaceView;
    private TextView statusView;
    private TextView hintView;
    private TextView reticleView;
    private Button cancelButton;
    private Button undoButton;
    private Button primaryButton;
    private Button doorButton;
    private Button windowButton;
    private Button addPointButton;
    private LinearLayout openingRow;

    private GestureDetector gestureDetector;

    // ---- ARCore ------------------------------------------------------------

    /** Created on the main thread, consumed on the GL thread. */
    private volatile Session session;
    private DisplayRotationHelper displayRotationHelper;
    private final BackgroundRenderer backgroundRenderer = new BackgroundRenderer();
    private final LineRenderer lineRenderer = new LineRenderer();

    private boolean userRequestedArCoreInstall = true;
    private boolean glReady;
    private volatile boolean depthSupported;
    private volatile boolean everTracked;
    private boolean trackingTimeoutScheduled;

    private Float requestedWallHeightM;

    // ---- Shared (written on the GL thread, read for the UI) ----------------

    private final AtomicInteger phase = new AtomicInteger(PHASE_CORNERS);
    private final AtomicInteger cornerCount = new AtomicInteger(0);
    private final AtomicInteger openingCount = new AtomicInteger(0);
    private final AtomicInteger pendingOpeningType = new AtomicInteger(OPENING_NONE);
    private final AtomicBoolean undoRequested = new AtomicBoolean(false);
    private final AtomicBoolean finishRequested = new AtomicBoolean(false);
    private final AtomicBoolean completing = new AtomicBoolean(false);
    private final ArrayBlockingQueue<float[]> tapQueue = new ArrayBlockingQueue<>(16);

    // ---- GL-thread-only state ---------------------------------------------

    private final List<PlacedCorner> corners = new ArrayList<>();
    private final List<MarkedOpening> openings = new ArrayList<>();
    private final List<MarkedPoint> points = new ArrayList<>();
    /** What was marked, in order, so Undo removes the latest door, window or point. */
    private final List<Character> markOrder = new ArrayList<>();
    private OpeningTap pendingOpeningTap;

    private Plane floorPlane;
    private Float lockedFloorY;
    private final float[] floorPoint = new float[3];
    private final float[] floorNormal = new float[] { 0f, 1f, 0f };

    private int framesTotal;
    private int framesTracking;

    private final float[] projectionMatrix = new float[16];
    private final float[] viewMatrix = new float[16];
    private final float[] viewProjection = new float[16];
    private final float[] rayOrigin = new float[3];
    private final float[] rayDirection = new float[3];
    private final float[] scratchPoint = new float[3];
    private final float[] poseMatrix = new float[16];
    private final float[] localPoint = new float[] { 0f, 0f, 0f, 1f };
    private final float[] worldPoint = new float[4];
    private float[] vertexScratch = new float[3 * 512];
    private float[] guideScratch = new float[6 * MAX_CORNERS];

    private String lastProgressKey = "";
    private String lastStatusText = "";
    private boolean lastCentreHit;
    private long lastStatusAtMs;

    // ---- Lifecycle ---------------------------------------------------------

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);

        if (getIntent().hasExtra(EXTRA_IN_WALL_HEIGHT)) {
            float value = getIntent().getFloatExtra(EXTRA_IN_WALL_HEIGHT, DEFAULT_WALL_HEIGHT_M);
            if (value > 0.5f && value < 10f) {
                requestedWallHeightM = value;
            }
        }

        displayRotationHelper = new DisplayRotationHelper(this);
        getWindow().addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON);
        setContentView(buildUi());

        RoomScanBridge.setActiveActivity(this);
        RoomScanBridge.emitStage("screen_open");
    }

    @Override
    protected void onResume() {
        super.onResume();

        // startSession() returns false when it has already finished the
        // activity with an error, or when requestInstall() launched the ARCore
        // installer and we have to wait for the next onResume.
        if (session == null && !startSession()) {
            return;
        }

        try {
            session.resume();
        } catch (CameraNotAvailableException e) {
            Log.e(TAG, "Camera not available", e);
            session.close();
            session = null;
            failWith(ERR_CAMERA_UNAVAILABLE, "The camera is not available right now. Close any other app using it and try again.");
            return;
        }

        surfaceView.onResume();
        displayRotationHelper.onResume();
        scheduleTrackingTimeout();
    }

    @Override
    protected void onPause() {
        super.onPause();
        if (session != null) {
            displayRotationHelper.onPause();
            surfaceView.onPause();
            session.pause();
        }
    }

    @Override
    protected void onDestroy() {
        RoomScanBridge.clearActiveActivity(this);
        if (session != null) {
            session.close();
            session = null;
        }
        super.onDestroy();
    }

    /**
     * @return false when the activity has already been finished with an error,
     *     or when the ARCore installer was launched and we must wait for the
     *     next onResume.
     */
    private boolean startSession() {
        try {
            switch (ArCoreApk.getInstance().requestInstall(this, userRequestedArCoreInstall)) {
                case INSTALL_REQUESTED:
                    // Google Play is showing the ARCore install UI. Do not ask
                    // a second time if the user backs out of it.
                    RoomScanBridge.emitStage("arcore_installing");
                    userRequestedArCoreInstall = false;
                    return false;
                case INSTALLED:
                    break;
            }

            if (ContextCompat.checkSelfPermission(this, Manifest.permission.CAMERA) != PackageManager.PERMISSION_GRANTED) {
                failWith(ERR_PERMISSION_DENIED, "Camera access is needed to measure the room.");
                return false;
            }

            RoomScanBridge.emitStage("camera_starting");
            session = new Session(this);
            Config config = session.getConfig();
            config.setPlaneFindingMode(Config.PlaneFindingMode.HORIZONTAL_AND_VERTICAL);
            config.setUpdateMode(Config.UpdateMode.LATEST_CAMERA_IMAGE);
            config.setFocusMode(Config.FocusMode.AUTO);

            // Depth is a real capability query, not an assumption. It is only
            // reported back to JS; the tap-to-place flow does not need it.
            depthSupported = session.isDepthModeSupported(Config.DepthMode.AUTOMATIC);
            if (depthSupported) {
                config.setDepthMode(Config.DepthMode.AUTOMATIC);
            }
            session.configure(config);
            return true;
        } catch (UnavailableArcoreNotInstalledException | UnavailableUserDeclinedInstallationException e) {
            failWith(ERR_ARCORE_NOT_INSTALLED, "Google Play Services for AR must be installed to measure a room.");
        } catch (UnavailableApkTooOldException e) {
            failWith(ERR_ARCORE_TOO_OLD, "Google Play Services for AR is out of date. Update it and try again.");
        } catch (UnavailableSdkTooOldException e) {
            failWith(ERR_ARCORE_TOO_OLD, "This app's AR component is too old for this device.");
        } catch (UnavailableDeviceNotCompatibleException e) {
            failWith(ERR_DEVICE_NOT_CAPABLE, "This device does not support AR measurement.");
        } catch (Exception e) {
            Log.e(TAG, "Failed to create ARCore session", e);
            failWith(ERR_SCAN_FAILED, "AR could not be started: " + e.getMessage());
        }
        return false;
    }

    private void scheduleTrackingTimeout() {
        if (trackingTimeoutScheduled) {
            return;
        }
        trackingTimeoutScheduled = true;
        new Handler(Looper.getMainLooper()).postDelayed(
            () -> {
                if (isFinishing() || everTracked) {
                    return;
                }
                failWith(
                    ERR_TRACKING_FAILED,
                    "AR tracking did not stabilise. Try again in a brighter room, and move the phone slowly across the floor."
                );
            },
            TRACKING_TIMEOUT_MS
        );
    }

    // ---- UI ----------------------------------------------------------------

    private View buildUi() {
        FrameLayout root = new FrameLayout(this);
        root.setBackgroundColor(Color.BLACK);

        surfaceView = new GLSurfaceView(this);
        surfaceView.setPreserveEGLContextOnPause(true);
        surfaceView.setEGLContextClientVersion(2);
        surfaceView.setEGLConfigChooser(8, 8, 8, 8, 16, 0);
        surfaceView.setRenderer(this);
        surfaceView.setRenderMode(GLSurfaceView.RENDERMODE_CONTINUOUSLY);
        surfaceView.setWillNotDraw(false);
        root.addView(
            surfaceView,
            new FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT)
        );

        gestureDetector = new GestureDetector(
            this,
            new GestureDetector.SimpleOnGestureListener() {

                @Override
                public boolean onSingleTapUp(MotionEvent event) {
                    // A tap anywhere places the point at the "+" in the middle
                    // of the screen, not under the finger: the finger hides the
                    // spot it touches, and the "+" is what the user is aiming.
                    queueCentreTap();
                    return true;
                }

                @Override
                public boolean onDown(MotionEvent event) {
                    return true;
                }
            }
        );
        surfaceView.setOnTouchListener((view, event) -> gestureDetector.onTouchEvent(event));

        statusView = new TextView(this);
        statusView.setTextColor(Color.WHITE);
        statusView.setBackgroundColor(Color.argb(170, 0, 0, 0));
        statusView.setTextSize(TypedValue.COMPLEX_UNIT_SP, 15f);
        statusView.setPadding(dp(16), dp(14), dp(16), dp(14));
        statusView.setText("Starting AR…");
        FrameLayout.LayoutParams statusParams = new FrameLayout.LayoutParams(
            ViewGroup.LayoutParams.MATCH_PARENT,
            ViewGroup.LayoutParams.WRAP_CONTENT
        );
        statusParams.gravity = Gravity.TOP;
        root.addView(statusView, statusParams);

        hintView = new TextView(this);
        hintView.setTextColor(Color.WHITE);
        hintView.setBackgroundColor(Color.argb(140, 0, 0, 0));
        hintView.setTextSize(TypedValue.COMPLEX_UNIT_SP, 13f);
        hintView.setPadding(dp(16), dp(8), dp(16), dp(8));
        hintView.setText("Point the phone at the floor and wait for the grid to appear.");
        FrameLayout.LayoutParams hintParams = new FrameLayout.LayoutParams(
            ViewGroup.LayoutParams.MATCH_PARENT,
            ViewGroup.LayoutParams.WRAP_CONTENT
        );
        hintParams.gravity = Gravity.TOP;
        hintParams.topMargin = dp(58);
        root.addView(hintView, hintParams);

        reticleView = new TextView(this);
        reticleView.setText("+");
        reticleView.setTextSize(TypedValue.COMPLEX_UNIT_SP, 34f);
        reticleView.setTextColor(Color.argb(140, 255, 255, 255));
        FrameLayout.LayoutParams reticleParams = new FrameLayout.LayoutParams(
            ViewGroup.LayoutParams.WRAP_CONTENT,
            ViewGroup.LayoutParams.WRAP_CONTENT
        );
        reticleParams.gravity = Gravity.CENTER;
        root.addView(reticleView, reticleParams);

        LinearLayout controls = new LinearLayout(this);
        controls.setOrientation(LinearLayout.VERTICAL);
        controls.setBackgroundColor(Color.argb(170, 0, 0, 0));
        controls.setPadding(dp(8), dp(8), dp(8), dp(8));

        openingRow = new LinearLayout(this);
        openingRow.setOrientation(LinearLayout.HORIZONTAL);
        openingRow.setVisibility(View.GONE);
        doorButton = addButton(openingRow, "Door", view -> beginOpening(OPENING_DOOR));
        windowButton = addButton(openingRow, "Window", view -> beginOpening(OPENING_WINDOW));
        addButton(openingRow, "Outlet", view -> beginOpening(MARK_OUTLET));
        addButton(openingRow, "Switch", view -> beginOpening(MARK_SWITCH));
        controls.addView(
            openingRow,
            new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT)
        );

        // The main action, big and obvious: put a point where the "+" is.
        LinearLayout addRow = new LinearLayout(this);
        addRow.setOrientation(LinearLayout.HORIZONTAL);
        addPointButton = addButton(addRow, "+  Add corner here", view -> queueCentreTap());
        addPointButton.setTextSize(TypedValue.COMPLEX_UNIT_SP, 16f);
        addPointButton.setBackgroundColor(Color.rgb(34, 160, 80));
        addPointButton.setTextColor(Color.WHITE);
        controls.addView(
            addRow,
            new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT)
        );

        LinearLayout mainRow = new LinearLayout(this);
        mainRow.setOrientation(LinearLayout.HORIZONTAL);
        cancelButton = addButton(mainRow, "Cancel", view -> cancelFromUser());
        undoButton = addButton(mainRow, "Undo", view -> undoRequested.set(true));
        primaryButton = addButton(mainRow, "Done", view -> onPrimaryPressed());
        controls.addView(
            mainRow,
            new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT)
        );

        FrameLayout.LayoutParams controlParams = new FrameLayout.LayoutParams(
            ViewGroup.LayoutParams.MATCH_PARENT,
            ViewGroup.LayoutParams.WRAP_CONTENT
        );
        controlParams.gravity = Gravity.BOTTOM;
        root.addView(controls, controlParams);

        updateControls();
        return root;
    }

    private Button addButton(LinearLayout parent, String label, View.OnClickListener listener) {
        Button button = new Button(this);
        button.setText(label);
        button.setAllCaps(false);
        button.setOnClickListener(listener);
        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f);
        params.setMargins(dp(4), 0, dp(4), 0);
        parent.addView(button, params);
        return button;
    }

    private int dp(float value) {
        return Math.round(value * getResources().getDisplayMetrics().density);
    }

    private void queueTap(float x, float y) {
        tapQueue.offer(new float[] { x, y });
    }

    /** A point at the centre "+", resolved on the GL thread against the viewport. */
    private void queueCentreTap() {
        queueTap(-1f, -1f);
    }

    private void onPrimaryPressed() {
        if (phase.get() == PHASE_CORNERS) {
            if (cornerCount.get() < 3) {
                Toast.makeText(this, "Tap at least three floor corners first.", Toast.LENGTH_SHORT).show();
                return;
            }
            phase.set(PHASE_OPENINGS);
            pendingOpeningType.set(OPENING_NONE);
            updateControls();
        } else {
            finishRequested.set(true);
        }
    }

    private void beginOpening(int type) {
        pendingOpeningType.set(type);
        updateControls();
    }

    private void cancelFromUser() {
        setResult(RESULT_CANCELED);
        finish();
    }

    /** Called by the plugin's cancel() method, on the UI thread. */
    void cancelFromPlugin() {
        setResult(RESULT_CANCELED);
        finish();
    }

    private void failWith(String code, String message) {
        Intent data = new Intent();
        data.putExtra(EXTRA_OUT_ERROR_CODE, code);
        data.putExtra(EXTRA_OUT_ERROR_MESSAGE, message);
        setResult(RESULT_CANCELED, data);
        finish();
    }

    private void updateControls() {
        int currentPhase = phase.get();
        int placed = cornerCount.get();
        int marked = openingCount.get();

        if (currentPhase == PHASE_CORNERS) {
            openingRow.setVisibility(View.GONE);
            addPointButton.setVisibility(View.VISIBLE);
            addPointButton.setText(placed == 0 ? "+  Add first corner here" : "+  Add corner " + (placed + 1) + " here");
            primaryButton.setText(placed >= 3 ? "Close room (" + placed + ")" : "Close room");
            primaryButton.setEnabled(placed >= 3);
            undoButton.setEnabled(placed > 0);
            hintView.setText(
                placed == 0
                    ? "Aim the + at a corner where two walls meet, then tap. Floor level is best; "
                        + "if furniture is in the way, aim at the same corner line higher up the wall."
                    : "Corner " + placed + " placed. Go around the room in order, then Close room."
            );
        } else {
            openingRow.setVisibility(View.VISIBLE);
            primaryButton.setText("Finish");
            primaryButton.setEnabled(true);
            undoButton.setEnabled(true);
            int pending = pendingOpeningType.get();
            int pointsMarked = points.size();
            if (pending == OPENING_NONE) {
                addPointButton.setVisibility(View.GONE);
                hintView.setText(
                    "Room closed: " + placed + " corners, " + marked + " door(s)/window(s), " + pointsMarked
                        + " electrical point(s). Choose what to mark, or Finish."
                );
            } else if (pending == MARK_OUTLET || pending == MARK_SWITCH) {
                addPointButton.setVisibility(View.VISIBLE);
                addPointButton.setText(pending == MARK_OUTLET ? "+  Mark outlet here" : "+  Mark switch here");
                hintView.setText((pending == MARK_OUTLET ? "Outlet" : "Switch") + ": aim the + at it on the wall and tap.");
            } else {
                addPointButton.setVisibility(View.VISIBLE);
                boolean second = pendingOpeningTap != null;
                addPointButton.setText(second ? "+  Mark top corner here" : "+  Mark bottom corner here");
                hintView.setText(
                    (pending == OPENING_DOOR ? "Door: " : "Window: ") +
                    (second
                        ? "now aim the + at the opposite TOP corner and tap."
                        : "aim the + at one BOTTOM corner on the wall and tap.")
                );
            }
        }
    }

    private void applyStatus(String text, boolean hitAvailable) {
        statusView.setText(text);
        reticleView.setTextColor(hitAvailable ? Color.argb(230, 60, 255, 120) : Color.argb(140, 255, 255, 255));
    }

    // ---- Renderer ----------------------------------------------------------

    @Override
    public void onSurfaceCreated(GL10 gl, EGLConfig config) {
        GLES20.glClearColor(0f, 0f, 0f, 1f);
        try {
            backgroundRenderer.createOnGlThread();
            lineRenderer.createOnGlThread();
            glReady = true;
        } catch (Throwable t) {
            Log.e(TAG, "Failed to initialise GL", t);
            glReady = false;
            runOnUiThread(() -> failWith(ERR_SCAN_FAILED, "The AR view could not be initialised on this device."));
        }
    }

    @Override
    public void onSurfaceChanged(GL10 gl, int width, int height) {
        displayRotationHelper.onSurfaceChanged(width, height);
        GLES20.glViewport(0, 0, width, height);
    }

    @Override
    public void onDrawFrame(GL10 gl) {
        GLES20.glClear(GLES20.GL_COLOR_BUFFER_BIT | GLES20.GL_DEPTH_BUFFER_BIT);

        Session currentSession = session;
        if (currentSession == null || !glReady) {
            return;
        }

        try {
            displayRotationHelper.updateSessionIfNeeded(currentSession);
            currentSession.setCameraTextureName(backgroundRenderer.getTextureId());

            Frame frame = currentSession.update();
            Camera camera = frame.getCamera();

            backgroundRenderer.draw(frame);

            TrackingState trackingState = camera.getTrackingState();
            framesTotal++;
            if (trackingState == TrackingState.TRACKING) {
                framesTracking++;
                if (!everTracked) {
                    RoomScanBridge.emitStage("tracking");
                }
                everTracked = true;
            }

            refreshFloorPlane(currentSession);
            boolean planeDetected = floorPlane != null;
            publishProgress(trackingState, planeDetected);

            if (trackingState != TrackingState.TRACKING) {
                tapQueue.clear();
                reportStatus(trackingState, camera.getTrackingFailureReason(), planeDetected, false);
                return;
            }

            camera.getProjectionMatrix(projectionMatrix, 0, 0.1f, 100f);
            camera.getViewMatrix(viewMatrix, 0);
            Matrix.multiplyMM(viewProjection, 0, projectionMatrix, 0, viewMatrix, 0);

            boolean centreHit = handleInput(frame, planeDetected);
            drawDetectedPlanes(currentSession);
            drawRoom();

            reportStatus(trackingState, camera.getTrackingFailureReason(), planeDetected, centreHit);

            if (finishRequested.getAndSet(false) && completing.compareAndSet(false, true)) {
                Outcome outcome = buildOutcome(currentSession);
                runOnUiThread(() -> promptWallHeightAndFinish(outcome));
            }
        } catch (Throwable t) {
            // An exception here must not kill the GL thread silently.
            Log.e(TAG, "Error in AR frame", t);
        }
    }

    private void publishProgress(TrackingState trackingState, boolean planeDetected) {
        String key = cornerCount.get() + "|" + planeDetected + "|" + trackingState.name();
        if (!key.equals(lastProgressKey)) {
            lastProgressKey = key;
            RoomScanBridge.emitProgress(corners.size(), planeDetected, trackingState.name());
        }
    }

    private void reportStatus(
        TrackingState trackingState,
        TrackingFailureReason failureReason,
        boolean planeDetected,
        boolean centreHit
    ) {
        // The GL thread runs at display rate; posting a status update every
        // frame would just churn the main thread's message queue. Only the
        // reticle colour is allowed through immediately, because it is the
        // feedback the user is acting on when they tap.
        long now = System.currentTimeMillis();
        boolean hitChanged = centreHit != lastCentreHit;
        if (!hitChanged && now - lastStatusAtMs < 250L) {
            return;
        }

        final String text;
        if (trackingState != TrackingState.TRACKING) {
            text = describeTrackingProblem(failureReason);
        } else if (!planeDetected) {
            text = "Tracking ✓  –  looking for the floor. Move the phone slowly over the floor.";
        } else {
            double area = currentFloorArea();
            String areaText = area > 0.05 ? String.format(Locale.US, "  –  %.2f m²", area) : "";
            text = "Tracking ✓  –  floor found  –  " + corners.size() + " corner(s)" + areaText;
        }

        if (!hitChanged && text.equals(lastStatusText)) {
            lastStatusAtMs = now;
            return;
        }
        lastStatusAtMs = now;
        lastCentreHit = centreHit;
        lastStatusText = text;
        runOnUiThread(() -> applyStatus(text, centreHit));
    }

    private String describeTrackingProblem(TrackingFailureReason reason) {
        if (reason == null) {
            return "AR is starting… hold the phone still.";
        }
        switch (reason) {
            case INSUFFICIENT_LIGHT:
                return "Too dark for AR. Turn a light on.";
            case EXCESSIVE_MOTION:
                return "Moving too fast. Slow the phone down.";
            case INSUFFICIENT_FEATURES:
                // Plain white walls and tiles are the usual cause indoors.
                return "Not enough detail to track. Aim at tile joints, a skirting board or furniture edges, and move slowly.";
            case CAMERA_UNAVAILABLE:
                return "The camera is being used by another app.";
            case BAD_STATE:
                return "AR hit a bad state. Hold still while it recovers.";
            default:
                return "AR is starting… hold the phone still.";
        }
    }

    private double currentFloorArea() {
        int n = corners.size();
        if (n < 3) {
            return 0;
        }
        float[] xs = new float[n];
        float[] zs = new float[n];
        for (int i = 0; i < n; i++) {
            Pose pose = corners.get(i).anchor.getPose();
            xs[i] = pose.tx();
            zs[i] = pose.tz();
        }
        return RoomGeometry.area(xs, zs, n);
    }

    // ---- Floor plane -------------------------------------------------------

    /**
     * Keeps a reference to the plane we treat as the floor, following ARCore's
     * plane merges via {@link Plane#getSubsumedBy()}. Once a corner has been
     * placed we refuse to jump to a plane at a noticeably different height, so
     * the polygon stays on one floor.
     */
    private void refreshFloorPlane(Session currentSession) {
        Plane candidate = floorPlane;
        while (candidate != null && candidate.getSubsumedBy() != null) {
            candidate = candidate.getSubsumedBy();
        }
        Plane lowest = findFloorPlane(currentSession);
        if (candidate == null || candidate.getTrackingState() != TrackingState.TRACKING) {
            candidate = lowest;
        } else if (lowest != null && lowest.getCenterPose().ty() < candidate.getCenterPose().ty() - FLOOR_SWITCH_DROP_M) {
            // What we took for the floor was a counter or a table: the real
            // floor is lower. Corners keep their position (only x and z are
            // used); the floor height moves down with it.
            candidate = lowest;
            if (lockedFloorY != null) {
                lockedFloorY = lowest.getCenterPose().ty();
            }
        }
        floorPlane = candidate;
        if (floorPlane != null) {
            Pose pose = floorPlane.getCenterPose();
            floorPoint[0] = pose.tx();
            floorPoint[1] = lockedFloorY != null ? lockedFloorY : pose.ty();
            floorPoint[2] = pose.tz();
            float[] normal = pose.getYAxis();
            floorNormal[0] = normal[0];
            floorNormal[1] = normal[1];
            floorNormal[2] = normal[2];
        }
    }

    /**
     * The floor is the LOWEST real horizontal surface, not the largest: in a
     * kitchen the countertop is often the first and biggest plane ARCore
     * finds, and measuring on it puts every corner at the counter's edge.
     */
    private Plane findFloorPlane(Session currentSession) {
        Plane best = null;
        float bestY = Float.MAX_VALUE;
        float bestArea = 0f;
        for (Plane plane : currentSession.getAllTrackables(Plane.class)) {
            if (plane.getTrackingState() != TrackingState.TRACKING || plane.getSubsumedBy() != null) {
                continue;
            }
            if (plane.getType() != Plane.Type.HORIZONTAL_UPWARD_FACING) {
                continue;
            }
            float area = plane.getExtentX() * plane.getExtentZ();
            if (area < MIN_FLOOR_AREA_M2) {
                continue;
            }
            float y = plane.getCenterPose().ty();
            boolean lower = y < bestY - 0.05f;
            boolean sameLevelBigger = Math.abs(y - bestY) <= 0.05f && area > bestArea;
            if (best == null || lower || sameLevelBigger) {
                best = plane;
                bestY = y;
                bestArea = area;
            }
        }
        return best;
    }

    // ---- Input -------------------------------------------------------------

    /** @return true when a tap at the screen centre would land somewhere usable. */
    private boolean handleInput(Frame frame, boolean planeDetected) {
        if (undoRequested.getAndSet(false)) {
            performUndo();
        }

        float[] tap;
        while ((tap = tapQueue.poll()) != null) {
            if (tap[0] < 0f || tap[1] < 0f) {
                // Centre "+" taps are resolved here, against the viewport.
                tap[0] = displayRotationHelper.getViewportWidth() / 2f;
                tap[1] = displayRotationHelper.getViewportHeight() / 2f;
            }
            if (phase.get() == PHASE_CORNERS) {
                handleCornerTap(frame, tap[0], tap[1]);
            } else {
                handleOpeningTap(tap[0], tap[1]);
            }
        }

        if (!planeDetected) {
            return false;
        }
        int width = displayRotationHelper.getViewportWidth();
        int height = displayRotationHelper.getViewportHeight();
        if (width <= 0 || height <= 0) {
            return false;
        }
        if (phase.get() == PHASE_CORNERS) {
            return resolveFloorPoint(frame, width / 2f, height / 2f, scratchPoint) != null;
        }
        return pendingOpeningType.get() != OPENING_NONE;
    }

    private void performUndo() {
        if (phase.get() == PHASE_CORNERS) {
            if (!corners.isEmpty()) {
                corners.remove(corners.size() - 1).anchor.detach();
                cornerCount.set(corners.size());
                if (corners.isEmpty()) {
                    lockedFloorY = null;
                }
            }
        } else if (pendingOpeningTap != null || pendingOpeningType.get() != OPENING_NONE) {
            // Abandon the opening the user was part-way through marking, and
            // clear the door/window selection so the next taps are not
            // silently swallowed as opening taps.
            pendingOpeningTap = null;
            pendingOpeningType.set(OPENING_NONE);
        } else if (!markOrder.isEmpty()) {
            char last = markOrder.remove(markOrder.size() - 1);
            if (last == 'p' && !points.isEmpty()) {
                points.remove(points.size() - 1);
            } else if (!openings.isEmpty()) {
                openings.remove(openings.size() - 1);
                openingCount.set(openings.size());
            }
        } else {
            // Nothing marked yet, so let the user go back to editing corners.
            phase.set(PHASE_CORNERS);
        }
        runOnUiThread(this::updateControls);
    }

    private void handleCornerTap(Frame frame, float screenX, float screenY) {
        if (corners.size() >= MAX_CORNERS) {
            toast("That is as many corners as the scanner handles.");
            return;
        }
        FloorPoint point = resolveFloorPoint(frame, screenX, screenY, scratchPoint);
        if (point == null) {
            toast("The floor isn't found yet. Sweep the phone slowly over the floor (tile joints help), then aim again.");
            return;
        }

        Session currentSession = session;
        if (currentSession == null) {
            return;
        }
        Anchor anchor;
        try {
            // Anchoring is what makes the corner hold its real-world position
            // as ARCore refines its map, instead of drifting with the camera.
            anchor = point.hit != null
                ? point.hit.createAnchor()
                : currentSession.createAnchor(Pose.makeTranslation(point.x, point.y, point.z));
        } catch (Exception e) {
            Log.w(TAG, "Could not anchor corner", e);
            toast("Lost tracking for a moment. Try that corner again.");
            return;
        }
        corners.add(new PlacedCorner(anchor, point.extrapolated));
        cornerCount.set(corners.size());
        if (lockedFloorY == null) {
            lockedFloorY = point.y;
        }
        runOnUiThread(this::updateControls);
    }

    /**
     * Resolves a screen position (the centre "+") to a point on the floor.
     *
     * <p>The camera ray is followed through every surface ARCore reports, in
     * order of distance:
     * <ul>
     *   <li>a floor-level hit (plane, depth or feature point within
     *       {@link #FLOOR_TOLERANCE_M} of the floor) is the corner itself;</li>
     *   <li>a horizontal surface above the floor - a counter, a table - is
     *       looked past, never measured on;</li>
     *   <li>a wall (vertical plane), or a depth/feature point above the floor,
     *       is dropped straight down to the floor. A room corner is a vertical
     *       line, so aiming at it higher up - above a kitchen counter or a
     *       bathroom cabinet - gives the same floor position as at its foot.</li>
     * </ul>
     * If nothing is hit, the ray is intersected with the floor's infinite
     * plane, so a corner on a part of the floor ARCore has not meshed yet
     * (white tiles, poor light) still lands where the "+" is. Those points are
     * flagged and lower the reported confidence.
     */
    private FloorPoint resolveFloorPoint(Frame frame, float screenX, float screenY, float[] out) {
        if (floorPlane == null && lockedFloorY == null) {
            return null;
        }
        float floorY = lockedFloorY != null ? lockedFloorY : floorPoint[1];

        for (HitResult hit : frame.hitTest(screenX, screenY)) {
            if (hit.getDistance() <= 0f || hit.getDistance() > MAX_CORNER_DISTANCE_M) {
                continue;
            }
            Pose pose = hit.getHitPose();
            Trackable trackable = hit.getTrackable();
            float aboveFloor = pose.ty() - floorY;

            if (trackable instanceof Plane) {
                Plane plane = (Plane) trackable;
                if (plane.getTrackingState() != TrackingState.TRACKING || !plane.isPoseInPolygon(pose)) {
                    continue;
                }
                if (plane.getType() == Plane.Type.HORIZONTAL_UPWARD_FACING) {
                    if (Math.abs(aboveFloor) <= FLOOR_TOLERANCE_M) {
                        return new FloorPoint(pose.tx(), floorY, pose.tz(), hit, false);
                    }
                    continue; // a counter or table: look past it
                }
                if (plane.getType() == Plane.Type.VERTICAL) {
                    return new FloorPoint(pose.tx(), floorY, pose.tz(), null, false);
                }
                continue; // a ceiling
            }

            // A depth or feature point on the floor, or on a wall above it.
            if ((trackable instanceof DepthPoint || trackable instanceof Point) && aboveFloor >= -FLOOR_TOLERANCE_M) {
                return new FloorPoint(pose.tx(), floorY, pose.tz(), null, false);
            }
        }

        int width = displayRotationHelper.getViewportWidth();
        int height = displayRotationHelper.getViewportHeight();
        if (!RoomGeometry.screenPointToRay(viewProjection, screenX, screenY, width, height, rayOrigin, rayDirection)) {
            return null;
        }
        float[] planePoint = new float[] { floorPoint[0], floorY, floorPoint[2] };
        float t = RoomGeometry.rayPlaneDistance(rayOrigin, rayDirection, planePoint, floorNormal);
        if (t <= 0f || t > MAX_CORNER_DISTANCE_M) {
            return null;
        }
        RoomGeometry.pointOnRay(rayOrigin, rayDirection, t, out);
        return new FloorPoint(out[0], floorY, out[2], null, true);
    }

    // ---- Openings ----------------------------------------------------------

    private void handleOpeningTap(float screenX, float screenY) {
        int type = pendingOpeningType.get();
        if (type == OPENING_NONE) {
            toast("Choose what to mark first: Door, Window, Outlet or Switch.");
            return;
        }
        int width = displayRotationHelper.getViewportWidth();
        int height = displayRotationHelper.getViewportHeight();
        if (!RoomGeometry.screenPointToRay(viewProjection, screenX, screenY, width, height, rayOrigin, rayDirection)) {
            return;
        }

        if (type == MARK_OUTLET || type == MARK_SWITCH) {
            WallHit hit = intersectAnyWall(rayOrigin, rayDirection);
            if (hit == null) {
                toast("Aim the + at a wall of the room you just closed.");
                return;
            }
            float floorY = lockedFloorY != null ? lockedFloorY : 0f;
            float heightM = Math.max(0f, hit.y - floorY);
            points.add(new MarkedPoint(hit.wallIndex, hit.along, heightM, type == MARK_OUTLET ? "outlet" : "switch", hit.y));
            markOrder.add('p');
            pendingOpeningType.set(OPENING_NONE);
            runOnUiThread(this::updateControls);
            return;
        }

        WallHit hit = pendingOpeningTap == null
            ? intersectAnyWall(rayOrigin, rayDirection)
            : intersectWall(pendingOpeningTap.wallIndex, rayOrigin, rayDirection);

        if (hit == null) {
            toast(
                pendingOpeningTap == null
                    ? "Aim at a wall of the room you just closed."
                    : "Aim at the same wall as the first tap."
            );
            return;
        }

        if (pendingOpeningTap == null) {
            pendingOpeningTap = new OpeningTap(hit.wallIndex, hit.along, hit.y);
            runOnUiThread(this::updateControls);
            return;
        }

        float offset = Math.min(pendingOpeningTap.along, hit.along);
        float widthM = Math.abs(hit.along - pendingOpeningTap.along);
        float heightM = Math.abs(hit.y - pendingOpeningTap.y);

        if (widthM < MIN_OPENING_WIDTH_M || widthM > MAX_OPENING_WIDTH_M) {
            toast(String.format(Locale.US, "%.2f m wide is not a door or window. Try again.", widthM));
            pendingOpeningTap = null;
            runOnUiThread(this::updateControls);
            return;
        }
        if (heightM < MIN_OPENING_HEIGHT_M || heightM > MAX_OPENING_HEIGHT_M) {
            toast(String.format(Locale.US, "%.2f m tall is not a door or window. Try again.", heightM));
            pendingOpeningTap = null;
            runOnUiThread(this::updateControls);
            return;
        }

        float lowY = Math.min(pendingOpeningTap.y, hit.y);
        float highY = Math.max(pendingOpeningTap.y, hit.y);
        float[] rect = buildOpeningRect(hit.wallIndex, offset, offset + widthM, lowY, highY);

        openings.add(
            new MarkedOpening(hit.wallIndex, offset, widthM, heightM, type == OPENING_DOOR ? "door" : "window", rect)
        );
        markOrder.add('o');
        openingCount.set(openings.size());
        pendingOpeningTap = null;
        pendingOpeningType.set(OPENING_NONE);
        runOnUiThread(this::updateControls);
    }

    /**
     * Intersects the camera ray with the vertical plane through wall
     * {@code wallIndex}, which runs from corner {@code wallIndex} to the next
     * corner. The wall plane is derived from the corners the user already
     * placed, so this works even where ARCore has detected no vertical plane.
     */
    private WallHit intersectWall(int wallIndex, float[] origin, float[] direction) {
        int n = corners.size();
        if (n < 3) {
            return null;
        }
        Pose a = corners.get(wallIndex).anchor.getPose();
        Pose b = corners.get((wallIndex + 1) % n).anchor.getPose();

        float ex = b.tx() - a.tx();
        float ez = b.tz() - a.tz();
        float wallLength = (float) Math.sqrt(ex * ex + ez * ez);
        if (wallLength < 0.05f) {
            return null;
        }
        ex /= wallLength;
        ez /= wallLength;

        // Horizontal normal of the vertical plane containing the wall segment.
        float[] normal = new float[] { ez, 0f, -ex };
        float[] planePoint = new float[] { a.tx(), a.ty(), a.tz() };

        float t = RoomGeometry.rayPlaneDistance(origin, direction, planePoint, normal);
        if (t <= 0.05f || t > MAX_CORNER_DISTANCE_M) {
            return null;
        }
        float[] point = new float[3];
        RoomGeometry.pointOnRay(origin, direction, t, point);

        float along = (point[0] - a.tx()) * ex + (point[2] - a.tz()) * ez;
        // Allow a little slack at each end for taps right on a corner.
        if (along < -0.15f || along > wallLength + 0.15f) {
            return null;
        }
        along = Math.max(0f, Math.min(wallLength, along));
        return new WallHit(wallIndex, along, point[1], t);
    }

    private WallHit intersectAnyWall(float[] origin, float[] direction) {
        WallHit best = null;
        for (int i = 0; i < corners.size(); i++) {
            WallHit hit = intersectWall(i, origin, direction);
            if (hit != null && (best == null || hit.distance < best.distance)) {
                best = hit;
            }
        }
        return best;
    }

    private float[] buildOpeningRect(int wallIndex, float fromAlong, float toAlong, float lowY, float highY) {
        int n = corners.size();
        Pose a = corners.get(wallIndex).anchor.getPose();
        Pose b = corners.get((wallIndex + 1) % n).anchor.getPose();
        float ex = b.tx() - a.tx();
        float ez = b.tz() - a.tz();
        float length = (float) Math.sqrt(ex * ex + ez * ez);
        if (length < 1e-4f) {
            return new float[12];
        }
        ex /= length;
        ez /= length;
        float x1 = a.tx() + ex * fromAlong;
        float z1 = a.tz() + ez * fromAlong;
        float x2 = a.tx() + ex * toAlong;
        float z2 = a.tz() + ez * toAlong;
        return new float[] { x1, lowY, z1, x2, lowY, z2, x2, highY, z2, x1, highY, z1 };
    }

    // ---- Drawing -----------------------------------------------------------

    private void drawDetectedPlanes(Session currentSession) {
        Collection<Plane> planes = currentSession.getAllTrackables(Plane.class);
        int drawn = 0;
        for (Plane plane : planes) {
            if (drawn >= 10) {
                break;
            }
            if (plane.getTrackingState() != TrackingState.TRACKING || plane.getSubsumedBy() != null) {
                continue;
            }
            FloatBuffer polygon = plane.getPolygon();
            int vertexCount = polygon.limit() / 2;
            if (vertexCount < 3) {
                continue;
            }
            ensureScratch(vertexCount * 3);
            // One matrix per plane, then a matrix-vector product per vertex.
            // Pose.transformPoint() would allocate two float[] per vertex, and
            // this runs for every plane on every frame.
            plane.getCenterPose().toMatrix(poseMatrix, 0);
            for (int i = 0; i < vertexCount; i++) {
                transformPlaneLocal(polygon.get(i * 2), polygon.get(i * 2 + 1));
                vertexScratch[i * 3] = worldPoint[0];
                vertexScratch[i * 3 + 1] = worldPoint[1];
                vertexScratch[i * 3 + 2] = worldPoint[2];
            }
            boolean vertical = plane.getType() == Plane.Type.VERTICAL;
            lineRenderer.draw(
                viewProjection,
                vertexScratch,
                vertexCount,
                GLES20.GL_LINE_LOOP,
                vertical ? 0.85f : 0.2f,
                vertical ? 0.35f : 0.85f,
                vertical ? 0.95f : 0.95f,
                plane == floorPlane ? 0.9f : 0.35f,
                plane == floorPlane ? 4f : 2f,
                6f
            );
            drawn++;
        }
    }

    private void drawRoom() {
        int n = corners.size();
        if (n == 0) {
            return;
        }

        ensureScratch(n * 3);
        for (int i = 0; i < n; i++) {
            Pose pose = corners.get(i).anchor.getPose();
            vertexScratch[i * 3] = pose.tx();
            vertexScratch[i * 3 + 1] = pose.ty();
            vertexScratch[i * 3 + 2] = pose.tz();
        }

        boolean closed = phase.get() == PHASE_OPENINGS && n >= 3;
        if (n >= 2) {
            lineRenderer.draw(
                viewProjection,
                vertexScratch,
                n,
                closed ? GLES20.GL_LINE_LOOP : GLES20.GL_LINE_STRIP,
                0.15f,
                1f,
                0.45f,
                1f,
                8f,
                6f
            );
        }
        lineRenderer.draw(viewProjection, vertexScratch, n, GLES20.GL_POINTS, 1f, 0.85f, 0.1f, 1f, 1f, 22f);

        // Vertical guides at each corner, at the height we are about to report.
        float guideHeight = requestedWallHeightM != null ? requestedWallHeightM : DEFAULT_WALL_HEIGHT_M;
        if (guideScratch.length < n * 6) {
            guideScratch = new float[n * 6];
        }
        for (int i = 0; i < n; i++) {
            Pose pose = corners.get(i).anchor.getPose();
            guideScratch[i * 6] = pose.tx();
            guideScratch[i * 6 + 1] = pose.ty();
            guideScratch[i * 6 + 2] = pose.tz();
            guideScratch[i * 6 + 3] = pose.tx();
            guideScratch[i * 6 + 4] = pose.ty() + guideHeight;
            guideScratch[i * 6 + 5] = pose.tz();
        }
        lineRenderer.draw(viewProjection, guideScratch, n * 2, GLES20.GL_LINES, 1f, 1f, 1f, 0.35f, 2f, 6f);

        for (MarkedOpening opening : openings) {
            boolean door = "door".equals(opening.type);
            lineRenderer.draw(
                viewProjection,
                opening.rect,
                4,
                GLES20.GL_LINE_LOOP,
                door ? 1f : 0.3f,
                door ? 0.6f : 0.7f,
                door ? 0.1f : 1f,
                1f,
                6f,
                6f
            );
        }

        for (MarkedPoint point : points) {
            if (point.wallIndex >= n) {
                continue;
            }
            float[] marker = buildOpeningRect(
                point.wallIndex,
                Math.max(0f, point.along - 0.06f),
                point.along + 0.06f,
                point.worldY - 0.06f,
                point.worldY + 0.06f
            );
            lineRenderer.draw(viewProjection, marker, 4, GLES20.GL_LINE_LOOP, 1f, 0.85f, 0.1f, 1f, 6f, 6f);
        }

        if (pendingOpeningTap != null && n >= 3) {
            float[] marker = buildOpeningRect(
                pendingOpeningTap.wallIndex,
                Math.max(0f, pendingOpeningTap.along - 0.05f),
                pendingOpeningTap.along + 0.05f,
                pendingOpeningTap.y - 0.05f,
                pendingOpeningTap.y + 0.05f
            );
            lineRenderer.draw(viewProjection, marker, 4, GLES20.GL_LINE_LOOP, 1f, 1f, 0.2f, 1f, 5f, 6f);
        }
    }

    private void ensureScratch(int floatCount) {
        if (vertexScratch.length < floatCount) {
            vertexScratch = new float[Math.max(floatCount, vertexScratch.length * 2)];
        }
    }

    /**
     * Transforms a point on a plane's local XZ surface into world space using
     * {@link #poseMatrix}, leaving the result in {@link #worldPoint}. The
     * caller fills {@code poseMatrix} from the plane's centre pose first.
     */
    private void transformPlaneLocal(float localX, float localZ) {
        localPoint[0] = localX;
        localPoint[1] = 0f;
        localPoint[2] = localZ;
        localPoint[3] = 1f;
        Matrix.multiplyMV(worldPoint, 0, poseMatrix, 0, localPoint, 0);
    }

    // ---- Finishing ---------------------------------------------------------

    /** Runs on the GL thread so it can read anchors and session trackables safely. */
    private Outcome buildOutcome(Session currentSession) {
        int n = corners.size();
        Outcome outcome = new Outcome();
        outcome.xs = new float[n];
        outcome.zs = new float[n];

        float floorY = lockedFloorY != null ? lockedFloorY : 0f;
        float sumY = 0f;
        int extrapolated = 0;
        for (int i = 0; i < n; i++) {
            PlacedCorner corner = corners.get(i);
            Pose pose = corner.anchor.getPose();
            // The floor polygon is the (x, z) projection of each anchor onto
            // the horizontal plane; ARCore's world Y is gravity-aligned.
            outcome.xs[i] = pose.tx();
            outcome.zs[i] = pose.tz();
            sumY += pose.ty();
            if (corner.extrapolated) {
                extrapolated++;
            }
        }
        if (n > 0 && lockedFloorY == null) {
            floorY = sumY / n;
        }

        outcome.measuredWallHeightM = measureWallHeight(currentSession, floorY, outcome.xs, outcome.zs, n);
        outcome.deviceSupportsDepth = depthSupported;

        int count = openings.size();
        outcome.openingWalls = new int[count];
        outcome.openingOffsets = new float[count];
        outcome.openingWidths = new float[count];
        outcome.openingHeights = new float[count];
        outcome.openingTypes = new String[count];
        for (int i = 0; i < count; i++) {
            MarkedOpening opening = openings.get(i);
            outcome.openingWalls[i] = opening.wallIndex;
            outcome.openingOffsets[i] = opening.offsetM;
            outcome.openingWidths[i] = opening.widthM;
            outcome.openingHeights[i] = opening.heightM;
            outcome.openingTypes[i] = opening.type;
        }

        int pointCount = points.size();
        outcome.pointWalls = new int[pointCount];
        outcome.pointOffsets = new float[pointCount];
        outcome.pointHeights = new float[pointCount];
        outcome.pointTypes = new String[pointCount];
        for (int i = 0; i < pointCount; i++) {
            MarkedPoint point = points.get(i);
            outcome.pointWalls[i] = point.wallIndex;
            outcome.pointOffsets[i] = point.along;
            outcome.pointHeights[i] = point.heightM;
            outcome.pointTypes[i] = point.type;
        }

        // Confidence is built only from things we actually measured.
        float trackingRatio = framesTotal > 0 ? (float) framesTracking / framesTotal : 0f;
        float trackingFactor = 0.5f + 0.5f * Math.min(1f, trackingRatio);
        float extrapolationFactor = n > 0 ? 1f - 0.5f * ((float) extrapolated / n) : 0f;
        float shapeFactor = RoomGeometry.isSimple(outcome.xs, outcome.zs, n) ? 1f : 0.5f;
        double area = RoomGeometry.area(outcome.xs, outcome.zs, n);
        float areaFactor = (area >= 0.5 && area <= 400) ? 1f : 0.6f;
        outcome.confidenceBase = trackingFactor * extrapolationFactor * shapeFactor * areaFactor;

        return outcome;
    }

    /**
     * Measures wall height from a detected vertical plane.
     *
     * <p>The plane's polygon is transformed into world space and its highest
     * point is taken above the floor. The plane must sit close to one of the
     * wall segments the user traced, and the resulting height must be
     * plausible, otherwise it is discarded and the user confirms a value
     * instead. Vertical plane detection usually covers only part of a wall, so
     * this under-reports more often than it over-reports - which is why the
     * number is always shown for confirmation.
     */
    private Float measureWallHeight(Session currentSession, float floorY, float[] xs, float[] zs, int n) {
        Float best = null;
        for (Plane plane : currentSession.getAllTrackables(Plane.class)) {
            if (plane.getTrackingState() != TrackingState.TRACKING || plane.getSubsumedBy() != null) {
                continue;
            }
            if (plane.getType() != Plane.Type.VERTICAL) {
                continue;
            }
            Pose pose = plane.getCenterPose();
            if (n >= 3 && !isNearAnyWall(pose.tx(), pose.tz(), xs, zs, n)) {
                continue;
            }
            FloatBuffer polygon = plane.getPolygon();
            int vertexCount = polygon.limit() / 2;
            if (vertexCount < 3) {
                continue;
            }
            pose.toMatrix(poseMatrix, 0);
            float maxY = -Float.MAX_VALUE;
            for (int i = 0; i < vertexCount; i++) {
                transformPlaneLocal(polygon.get(i * 2), polygon.get(i * 2 + 1));
                maxY = Math.max(maxY, worldPoint[1]);
            }
            float height = maxY - floorY;
            if (height >= MIN_PLAUSIBLE_WALL_M && height <= MAX_PLAUSIBLE_WALL_M) {
                if (best == null || height > best) {
                    best = height;
                }
            }
        }
        return best;
    }

    private boolean isNearAnyWall(float px, float pz, float[] xs, float[] zs, int n) {
        for (int i = 0; i < n; i++) {
            int j = (i + 1) % n;
            if (RoomGeometry.distanceToSegment(px, pz, xs[i], zs[i], xs[j], zs[j]) <= WALL_PROXIMITY_M) {
                return true;
            }
        }
        return false;
    }

    /** UI thread. The user always sees and confirms the height that gets returned. */
    private void promptWallHeightAndFinish(Outcome outcome) {
        if (isFinishing()) {
            return;
        }
        final float suggested = outcome.measuredWallHeightM != null
            ? outcome.measuredWallHeightM
            : (requestedWallHeightM != null ? requestedWallHeightM : DEFAULT_WALL_HEIGHT_M);

        EditText input = new EditText(this);
        input.setInputType(InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        input.setText(String.format(Locale.US, "%.2f", suggested));
        input.setSelectAllOnFocus(true);
        input.setPadding(dp(20), dp(12), dp(20), dp(12));

        String message = outcome.measuredWallHeightM != null
            ? String.format(
                Locale.US,
                "Measured %.2f m from a wall ARCore detected. Vertical planes often stop short of the ceiling, so correct it if it looks low.",
                outcome.measuredWallHeightM
            )
            : "No wall surface was detected, so the height is not measured. Enter the ceiling height in metres.";

        new AlertDialog.Builder(this)
            .setTitle("Wall height")
            .setMessage(message)
            .setView(input)
            .setCancelable(false)
            .setNegativeButton(
                "Keep scanning",
                (dialog, which) -> {
                    completing.set(false);
                }
            )
            .setPositiveButton(
                "Save room",
                (dialog, which) -> {
                    float height = suggested;
                    try {
                        height = Float.parseFloat(input.getText().toString().trim().replace(',', '.'));
                    } catch (NumberFormatException ignored) {
                        // Fall back to the suggested value.
                    }
                    if (height < 1.0f || height > 8.0f) {
                        height = suggested;
                    }
                    boolean measuredAccepted =
                        outcome.measuredWallHeightM != null && Math.abs(height - outcome.measuredWallHeightM) < 0.01f;
                    deliverResult(outcome, height, measuredAccepted ? METHOD_PLANES : METHOD_MANUAL);
                }
            )
            .show();
    }

    private void deliverResult(Outcome outcome, float wallHeightM, String method) {
        float heightFactor = METHOD_PLANES.equals(method) ? 1f : 0.85f;
        float confidence = Math.max(0.05f, Math.min(0.99f, outcome.confidenceBase * heightFactor));

        Intent data = new Intent();
        data.putExtra(EXTRA_OUT_CORNERS_X, outcome.xs);
        data.putExtra(EXTRA_OUT_CORNERS_Z, outcome.zs);
        data.putExtra(EXTRA_OUT_WALL_HEIGHT, wallHeightM);
        data.putExtra(EXTRA_OUT_METHOD, method);
        data.putExtra(EXTRA_OUT_CONFIDENCE, confidence);
        data.putExtra(EXTRA_OUT_DEPTH, outcome.deviceSupportsDepth);
        data.putExtra(EXTRA_OUT_OPENING_WALL, outcome.openingWalls);
        data.putExtra(EXTRA_OUT_OPENING_OFFSET, outcome.openingOffsets);
        data.putExtra(EXTRA_OUT_OPENING_WIDTH, outcome.openingWidths);
        data.putExtra(EXTRA_OUT_OPENING_HEIGHT, outcome.openingHeights);
        data.putExtra(EXTRA_OUT_OPENING_TYPE, outcome.openingTypes);
        data.putExtra(EXTRA_OUT_POINT_WALL, outcome.pointWalls);
        data.putExtra(EXTRA_OUT_POINT_OFFSET, outcome.pointOffsets);
        data.putExtra(EXTRA_OUT_POINT_HEIGHT, outcome.pointHeights);
        data.putExtra(EXTRA_OUT_POINT_TYPE, outcome.pointTypes);
        setResult(RESULT_OK, data);
        finish();
    }

    private void toast(String message) {
        runOnUiThread(() -> Toast.makeText(ARRoomScanActivity.this, message, Toast.LENGTH_SHORT).show());
    }

    // ---- Small value types -------------------------------------------------

    private static final class PlacedCorner {

        final Anchor anchor;
        /** True when the point came from the floor plane's infinite extension. */
        final boolean extrapolated;

        PlacedCorner(Anchor anchor, boolean extrapolated) {
            this.anchor = anchor;
            this.extrapolated = extrapolated;
        }
    }

    private static final class FloorPoint {

        final float x;
        final float y;
        final float z;
        /** The floor hit to anchor on; null when the point was projected or extrapolated. */
        final HitResult hit;
        /** True when no surface was hit and the floor's infinite plane was used. */
        final boolean extrapolated;

        FloorPoint(float x, float y, float z, HitResult hit, boolean extrapolated) {
            this.x = x;
            this.y = y;
            this.z = z;
            this.hit = hit;
            this.extrapolated = extrapolated;
        }
    }

    private static final class OpeningTap {

        final int wallIndex;
        final float along;
        final float y;

        OpeningTap(int wallIndex, float along, float y) {
            this.wallIndex = wallIndex;
            this.along = along;
            this.y = y;
        }
    }

    private static final class WallHit {

        final int wallIndex;
        final float along;
        final float y;
        final float distance;

        WallHit(int wallIndex, float along, float y, float distance) {
            this.wallIndex = wallIndex;
            this.along = along;
            this.y = y;
            this.distance = distance;
        }
    }

    private static final class MarkedOpening {

        final int wallIndex;
        final float offsetM;
        final float widthM;
        final float heightM;
        final String type;
        final float[] rect;

        MarkedOpening(int wallIndex, float offsetM, float widthM, float heightM, String type, float[] rect) {
            this.wallIndex = wallIndex;
            this.offsetM = offsetM;
            this.widthM = widthM;
            this.heightM = heightM;
            this.type = type;
            this.rect = rect;
        }
    }

    private static final class Outcome {

        float[] xs = new float[0];
        float[] zs = new float[0];
        Float measuredWallHeightM;
        boolean deviceSupportsDepth;
        float confidenceBase;
        int[] openingWalls = new int[0];
        float[] openingOffsets = new float[0];
        float[] openingWidths = new float[0];
        float[] openingHeights = new float[0];
        String[] openingTypes = new String[0];
        int[] pointWalls = new int[0];
        float[] pointOffsets = new float[0];
        float[] pointHeights = new float[0];
        String[] pointTypes = new String[0];
    }

    /** An outlet or switch marked on a wall: which wall, how far along it, how high. */
    private static final class MarkedPoint {

        final int wallIndex;
        final float along;
        final float heightM;
        final String type;
        /** World height, for drawing the marker. */
        final float worldY;

        MarkedPoint(int wallIndex, float along, float heightM, String type, float worldY) {
            this.wallIndex = wallIndex;
            this.along = along;
            this.heightM = heightM;
            this.type = type;
            this.worldY = worldY;
        }
    }
}
