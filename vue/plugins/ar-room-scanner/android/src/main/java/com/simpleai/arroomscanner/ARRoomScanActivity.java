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
import android.widget.CheckBox;
import android.widget.EditText;
import android.widget.FrameLayout;
import android.widget.LinearLayout;
import android.widget.TextView;
import android.widget.Toast;
import androidx.activity.OnBackPressedCallback;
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
import java.util.concurrent.CopyOnWriteArrayList;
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
    /** Height of the opening's bottom edge above the floor (a window sill; 0 for a door). */
    static final String EXTRA_OUT_OPENING_BOTTOM = "out_openingBottom";
    // Electrical points (outlets, switches) marked on a wall.
    static final String EXTRA_OUT_POINT_WALL = "out_pointWall";
    static final String EXTRA_OUT_POINT_OFFSET = "out_pointOffset";
    static final String EXTRA_OUT_POINT_HEIGHT = "out_pointHeight";
    static final String EXTRA_OUT_POINT_TYPE = "out_pointType";
    /** False when the user finished with an open outline (e.g. three walls in a U). */
    static final String EXTRA_OUT_CLOSED = "out_closed";
    /** "default" or "entered": the wall height is never claimed as measured. */
    static final String EXTRA_OUT_HEIGHT_SOURCE = "out_heightSource";
    /** Per corner: true when it was calculated from two walls (hidden corner), not seen. */
    static final String EXTRA_OUT_CORNER_COMPUTED = "out_cornerComputed";
    /** True only when the user explicitly asked for the corners to be squared to 90 degrees. */
    static final String EXTRA_OUT_SQUARE = "out_squareRequested";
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

    /** The client's default room height. Shown as a default, never as measured. */
    static final float DEFAULT_WALL_HEIGHT_M = 2.8f;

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
    /** How far below a hand-held phone the floor can plausibly be. */
    private static final float MIN_FLOOR_BELOW_PHONE_M = 0.4f;
    private static final float MAX_FLOOR_BELOW_PHONE_M = 2.3f;
    /** Smaller horizontal patches are ignored when choosing the floor. */
    private static final float MIN_FLOOR_AREA_M2 = 0.1f;
    /** A floor candidate this far above another horizontal surface is probably a counter or a table. */
    private static final float FLOOR_SWITCH_DROP_M = 0.3f;
    private static final long TRACKING_TIMEOUT_MS = 40_000L;
    /** A wall surface must stay under the "+" this long before it can be confirmed. */
    private static final long WALL_STABLE_MS = 600L;
    /** A calculated corner further than this from the walls that define it is not plausible. */
    private static final float MAX_HIDDEN_CORNER_REACH_M = 10f;
    /** A "wall" surface ending this low is probably furniture (a cabinet or a counter). */
    private static final float LOW_SURFACE_TOP_M = 1.3f;
    /** The floor's extension is only trusted for a ray aimed this far down (sin of ~20 degrees)... */
    private static final float MIN_EXTENDED_FLOOR_SLOPE = 0.34f;
    /** ...and this close. */
    private static final float MAX_EXTENDED_FLOOR_M = 6f;

    private static final String AIM_FLOOR = "floor";
    private static final String AIM_COUNTER = "counter";
    private static final String AIM_WALL = "wall";
    private static final String AIM_LOW_SURFACE = "low_surface";
    private static final String AIM_SURFACE = "surface";
    private static final String AIM_EXTENDED = "extended";

    private static final int PHASE_CORNERS = 0;
    private static final int PHASE_OPENINGS = 1;
    /** First step: the user confirms which surface is the floor. */
    private static final int PHASE_FLOOR = 2;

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
    private Button closeButton;
    private Button doorButton;
    private Button windowButton;
    private Button addPointButton;
    private Button hiddenCornerButton;
    private final List<Button> accessoryButtons = new ArrayList<>();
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
    /**
     * The outline state, kept apart from the measurement state (client's spec
     * section 11): it is closed only by the explicit "Close outline" action;
     * "Finish walls" never closes it.
     */
    private volatile boolean closedOutline = false;
    /** The user confirmed which surface is the floor. */
    private volatile boolean floorConfirmed;
    /** Camera tracking right now; nothing is placed while it is lost. */
    private volatile boolean tracking;
    /** Square the corners to 90 degrees - only when the user explicitly asks. */
    private volatile boolean squareRequested;

    // Hidden corner (spec sections 4-7): choose wall 1, choose wall 2, check the corner.
    /** 0: off, 1: choosing the first wall, 2: choosing the second wall, 3: checking the corner. */
    private volatile int hiddenStep;
    private volatile WallLine hiddenWall1;
    private volatile WallLine hiddenWall2;
    /** The wall surface under the "+", and since when it has been the same one. */
    private volatile WallLine hoverWall;
    private Plane hoverPlane;
    private long hoverSince;
    /** Points tapped on a wall where no wall surface was detected (white walls). */
    private final List<float[]> fallbackWallPoints = new CopyOnWriteArrayList<>();
    /** The corner being proposed, shown in the camera while the user checks it. */
    private volatile float[] proposedCorner;
    /** Floor candidate under the "+" while confirming the floor. */
    private Plane floorCandidate;
    private long floorCandidateAt;
    /** Where the "+" meets the floor candidate (drawn as a green dot), or null. */
    private volatile float[] floorAim;
    /** The candidate sits clearly above another surface: probably a table or a counter. */
    private volatile boolean floorCandidateHigh;
    /** Where a corner would land if the user tapped now (live preview). */
    private volatile FloorPoint aimPreview;
    /** The wall under the "+" while marking items (-1: none). */
    private volatile int aimedWall = -1;
    /** Live size of the door/window being marked, shown in the status line. */
    private volatile String liveSize;
    private final float[] previewRect = new float[12];
    private volatile boolean previewValid;
    private boolean trackingTimeoutScheduled;

    private Float requestedWallHeightM;

    // ---- Shared (written on the GL thread, read for the UI) ----------------

    private final AtomicInteger phase = new AtomicInteger(PHASE_FLOOR);
    /** UI thread: when the big button was last pressed. */
    private long lastActionAt;
    private final AtomicInteger cornerCount = new AtomicInteger(0);
    private final AtomicInteger openingCount = new AtomicInteger(0);
    private final AtomicInteger pendingOpeningType = new AtomicInteger(OPENING_NONE);
    private final AtomicBoolean undoRequested = new AtomicBoolean(false);
    private final AtomicBoolean finishRequested = new AtomicBoolean(false);
    private final AtomicBoolean completing = new AtomicBoolean(false);
    private final ArrayBlockingQueue<float[]> tapQueue = new ArrayBlockingQueue<>(16);

    // ---- GL-thread-only state ---------------------------------------------

    private final List<PlacedCorner> corners = new ArrayList<>();
    private final List<MarkedOpening> openings = new CopyOnWriteArrayList<>();
    private final List<MarkedPoint> points = new CopyOnWriteArrayList<>();
    /** What was marked, in order, so Undo removes the latest door, window or point. */
    private final List<Character> markOrder = new ArrayList<>();
    private volatile OpeningTap pendingOpeningTap;

    private Plane floorPlane;
    private Float lockedFloorY;
    /** The phone's height in the AR world, updated every tracked frame. */
    private volatile float cameraY;
    private float cameraX;
    private float cameraZ;
    /** When the confirmed floor stopped being tracked (0 = it is tracked). */
    private long floorLostSince;
    private boolean floorLostReported;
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
        // A back swipe (easy to do by accident while walking) asks first, like Cancel.
        getOnBackPressedDispatcher().addCallback(this, new OnBackPressedCallback(true) {
            @Override
            public void handleOnBackPressed() {
                cancelFromUser();
            }
        });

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
                    // Same double-press guard as the button.
                    long now = System.currentTimeMillis();
                    if (now - lastActionAt >= 400L) {
                        lastActionAt = now;
                        queueCentreTap();
                    }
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
        // Status and step hint stacked, so a status that wraps to three lines
        // pushes the hint down instead of being drawn over it.
        LinearLayout header = new LinearLayout(this);
        header.setOrientation(LinearLayout.VERTICAL);
        header.addView(statusView, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT));

        hintView = new TextView(this);
        hintView.setTextColor(Color.WHITE);
        hintView.setBackgroundColor(Color.argb(140, 0, 0, 0));
        hintView.setTextSize(TypedValue.COMPLEX_UNIT_SP, 13f);
        hintView.setPadding(dp(16), dp(8), dp(16), dp(8));
        hintView.setText("Point the phone at the floor and wait for the grid to appear.");
        header.addView(hintView, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT));
        FrameLayout.LayoutParams headerParams = new FrameLayout.LayoutParams(
            ViewGroup.LayoutParams.MATCH_PARENT,
            ViewGroup.LayoutParams.WRAP_CONTENT
        );
        headerParams.gravity = Gravity.TOP;
        root.addView(header, headerParams);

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
        // Shown from the start so the user knows they exist, but blocked until
        // the walls are finished: their sizes are measured against the walls.
        doorButton = addButton(openingRow, "Door", view -> beginOpening(OPENING_DOOR));
        windowButton = addButton(openingRow, "Window", view -> beginOpening(OPENING_WINDOW));
        accessoryButtons.add(doorButton);
        accessoryButtons.add(windowButton);
        accessoryButtons.add(addButton(openingRow, "Outlet", view -> beginOpening(MARK_OUTLET)));
        accessoryButtons.add(addButton(openingRow, "Switch", view -> beginOpening(MARK_SWITCH)));
        controls.addView(
            openingRow,
            new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT)
        );

        // The main action, big and obvious: put a point where the "+" is.
        LinearLayout addRow = new LinearLayout(this);
        addRow.setOrientation(LinearLayout.HORIZONTAL);
        addPointButton = addButton(addRow, "+  Add corner here", view -> onActionPressed());
        addPointButton.setTextSize(TypedValue.COMPLEX_UNIT_SP, 16f);
        addPointButton.setBackgroundColor(Color.rgb(34, 160, 80));
        addPointButton.setTextColor(Color.WHITE);
        ((LinearLayout.LayoutParams) addPointButton.getLayoutParams()).weight = 2.2f;
        hiddenCornerButton = addButton(addRow, "Hidden corner", view -> onSecondaryPressed());
        controls.addView(
            addRow,
            new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT)
        );

        LinearLayout mainRow = new LinearLayout(this);
        mainRow.setOrientation(LinearLayout.HORIZONTAL);
        cancelButton = addButton(mainRow, "Cancel", view -> cancelFromUser());
        undoButton = addButton(mainRow, "Undo", view -> undoRequested.set(true));
        // Two separate actions (spec section 9): closing the outline is not
        // finishing the measurement, and finishing never closes the outline.
        closeButton = addButton(mainRow, "Close outline", view -> onClosePressed());
        primaryButton = addButton(mainRow, "Finish walls", view -> onFinishPressed());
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

    // ---- Buttons (UI thread) -----------------------------------------------

    /** The big green button: confirm the floor, confirm a wall, or place a point at the "+". */
    private void onActionPressed() {
        // A double press would confirm wall 1 and then fail wall 2, or place two corners.
        long now = System.currentTimeMillis();
        if (now - lastActionAt < 400L) {
            return;
        }
        lastActionAt = now;
        int current = phase.get();
        if (current == PHASE_FLOOR) {
            surfaceView.queueEvent(this::confirmFloor);
        } else if (current == PHASE_CORNERS && (hiddenStep == 1 || hiddenStep == 2)) {
            surfaceView.queueEvent(this::confirmHiddenWall);
        } else {
            queueCentreTap();
        }
    }

    /** "Hidden corner", or within it "Use last measured wall" / "Stop hidden corner". */
    private void onSecondaryPressed() {
        if (phase.get() != PHASE_CORNERS || closedOutline) {
            return;
        }
        if (hiddenStep == 0) {
            surfaceView.queueEvent(() -> {
                fallbackWallPoints.clear();
                hiddenWall1 = null;
                hiddenWall2 = null;
                hiddenStep = 1;
                runOnUiThread(this::updateControls);
            });
        } else if (hiddenStep == 1 && cornerCount.get() >= 2) {
            surfaceView.queueEvent(this::useLastWallAsFirst);
        } else {
            surfaceView.queueEvent(this::stopHiddenCorner);
        }
    }

    /** "Close outline": show the closing segment first, block shapes that cannot be a room. */
    private void onClosePressed() {
        if (phase.get() == PHASE_CORNERS && (hiddenStep == 1 || hiddenStep == 2)) {
            surfaceView.queueEvent(this::stopHiddenCorner);
            return;
        }
        if (phase.get() != PHASE_CORNERS || hiddenStep != 0 || closedOutline) {
            return;
        }
        if (cornerCount.get() < 3) {
            Toast.makeText(this, "Closing the outline needs at least three corners.", Toast.LENGTH_SHORT).show();
            return;
        }
        withOutline(outline -> {
            String problem = closingProblem(outline.xs, outline.zs);
            if (problem != null) {
                new AlertDialog.Builder(this).setTitle("Can't close the outline").setMessage(problem).setPositiveButton("OK", null).show();
                return;
            }
            new AlertDialog.Builder(this)
                .setTitle("Close outline")
                .setMessage(
                    "The dashed orange segment joins the last corner to the first. It is completed geometrically, "
                        + "so it is saved as completed - not as measured."
                )
                .setView(new OutlinePreviewView(this, outline.xs, outline.zs, outline.computed, true, null, null))
                .setPositiveButton("Close outline", (dialog, which) -> {
                    closedOutline = true;
                    updateControls();
                })
                .setNegativeButton("Back", null)
                .show();
        });
    }

    /** "Finish walls": a confirmation with the shape and every wall length; open stays open. */
    private void onFinishPressed() {
        int current = phase.get();
        if (current == PHASE_OPENINGS) {
            if (pendingOpeningTap != null) {
                // Saving now would silently drop the door/window being marked.
                new AlertDialog.Builder(this)
                    .setMessage("A door or window is half marked - only its first corner is set. Save without it?")
                    .setPositiveButton("Finish marking it", null)
                    .setNegativeButton("Save without it", (dialog, which) -> finishRequested.set(true))
                    .show();
                return;
            }
            finishRequested.set(true);
            return;
        }
        if (current != PHASE_CORNERS || hiddenStep != 0) {
            return;
        }
        if (cornerCount.get() < 2) {
            Toast.makeText(this, "Measure at least one wall (two corners) first.", Toast.LENGTH_SHORT).show();
            return;
        }
        withOutline(outline -> {
            boolean closed = closedOutline && outline.xs.length >= 3;
            LinearLayout content = new LinearLayout(this);
            content.setOrientation(LinearLayout.VERTICAL);
            content.setPadding(dp(16), dp(4), dp(16), 0);
            content.addView(new OutlinePreviewView(this, outline.xs, outline.zs, outline.computed, closed, null, null));
            TextView lengths = new TextView(this);
            lengths.setText(wallLengthsText(outline.xs, outline.zs, closed));
            lengths.setPadding(0, dp(8), 0, dp(4));
            content.addView(lengths);
            CheckBox square = new CheckBox(this);
            square.setText("Square the corners to 90° (only if the room really has right angles)");
            square.setChecked(false);
            if (closed && outline.xs.length >= 4) {
                content.addView(square);
            }
            new AlertDialog.Builder(this)
                .setTitle("Finish wall measurement")
                .setMessage(
                    closed
                        ? "The outline is closed. The closing wall (dashed) is completed, not measured."
                        : "The drawing is open. You can finish the measurement and add items to the measured walls."
                )
                .setView(content)
                .setPositiveButton("Confirm", (dialog, which) -> {
                    squareRequested = closed && square.isChecked();
                    phase.set(PHASE_OPENINGS);
                    pendingOpeningType.set(OPENING_NONE);
                    updateControls();
                })
                .setNegativeButton("Back to measuring", null)
                .show();
        });
    }

    private String wallLengthsText(float[] xs, float[] zs, boolean closed) {
        StringBuilder text = new StringBuilder();
        int n = xs.length;
        int walls = closed ? n : n - 1;
        for (int i = 0; i < walls; i++) {
            int j = (i + 1) % n;
            text.append(String.format(Locale.US, "Wall %s: %.2f m", wallLetter(i), Math.hypot(xs[j] - xs[i], zs[j] - zs[i])));
            if (closed && i == n - 1) {
                text.append("  (completed, not measured)");
            }
            text.append('\n');
        }
        if (!closed) {
            text.append("Floor area: not calculated - the outline is open.");
        } else {
            text.append(String.format(Locale.US, "Floor area: %.2f m²", RoomGeometry.area(xs, zs, n)));
        }
        return text.toString();
    }

    /**
     * Why the closing segment cannot be accepted, or null: it may not cross
     * another wall, and the closed shape must have an area.
     */
    private static String closingProblem(float[] xs, float[] zs) {
        int n = xs.length;
        float ax = xs[n - 1];
        float az = zs[n - 1];
        float bx = xs[0];
        float bz = zs[0];
        for (int i = 1; i <= n - 3; i++) {
            if (segmentsCross(ax, az, bx, bz, xs[i], zs[i], xs[i + 1], zs[i + 1])) {
                return "Joining the last corner to the first would cross wall " + wallLetter(i)
                    + ". Add the missing corners, or Undo the last one.";
            }
        }
        double area = RoomGeometry.area(xs, zs, n);
        if (area < 0.05) {
            return String.format(Locale.US,
                "Closed like this, the room would be only %.2f m² - the corners are too close together or in a line. Add corners around the room first.",
                area);
        }
        return null;
    }

    private static boolean segmentsCross(float ax, float az, float bx, float bz, float cx, float cz, float dx, float dz) {
        float d1 = side(cx, cz, dx, dz, ax, az);
        float d2 = side(cx, cz, dx, dz, bx, bz);
        float d3 = side(ax, az, bx, bz, cx, cz);
        float d4 = side(ax, az, bx, bz, dx, dz);
        return d1 * d2 < 0 && d3 * d4 < 0;
    }

    private static float side(float ax, float az, float bx, float bz, float px, float pz) {
        return (bx - ax) * (pz - az) - (bz - az) * (px - ax);
    }

    /** The calculated corner, in a top view and in the camera, to confirm, re-choose or cancel. */
    private void showHiddenCornerPreview(OutlineSnapshot outline, float[] corner, float[][] extensions) {
        if (isFinishing()) {
            return;
        }
        new AlertDialog.Builder(this)
            .setTitle("Corner calculated from the wall extensions")
            .setMessage("The purple point is where the two walls meet when they are extended. It is saved as a calculated corner.")
            .setView(new OutlinePreviewView(this, outline.xs, outline.zs, outline.computed, false, corner, extensions))
            .setCancelable(false)
            .setPositiveButton("Confirm corner", (dialog, which) -> surfaceView.queueEvent(() -> addComputedCorner(corner)))
            .setNeutralButton("Choose walls again", (dialog, which) -> surfaceView.queueEvent(() -> {
                proposedCorner = null;
                hiddenWall1 = null;
                hiddenWall2 = null;
                fallbackWallPoints.clear();
                hiddenStep = 1;
                runOnUiThread(this::updateControls);
            }))
            .setNegativeButton("Cancel", (dialog, which) -> surfaceView.queueEvent(this::stopHiddenCorner))
            .show();
    }

    private void showMessage(String title, String message) {
        runOnUiThread(() -> {
            if (!isFinishing()) {
                new AlertDialog.Builder(this).setTitle(title).setMessage(message).setPositiveButton("OK", null).show();
            }
        });
    }

    private void beginOpening(int type) {
        if (phase.get() != PHASE_OPENINGS) {
            // The client's rule: items are measured against the walls, so the
            // walls come first. Nothing already measured is touched.
            new AlertDialog.Builder(this)
                .setMessage("Finish the wall measurements first. Then you can add accessories - windows, doors, outlets and switches.")
                .setPositiveButton("OK", null)
                .show();
            return;
        }
        pendingOpeningType.set(type);
        surfaceView.queueEvent(() -> {
            pendingOpeningTap = null;
            previewValid = false;
            liveSize = null;
            // Only now is the half-marked opening gone: refresh the labels
            // ("Set first corner", not "opposite corner").
            runOnUiThread(this::updateControls);
        });
        updateControls();
    }

    /** Cancel button and the back gesture: never throw measured corners away without asking. */
    private void cancelFromUser() {
        if (cornerCount.get() == 0 && phase.get() != PHASE_OPENINGS) {
            setResult(RESULT_CANCELED);
            finish();
            return;
        }
        new AlertDialog.Builder(this)
            .setTitle("Discard this measurement?")
            .setMessage("The corners measured so far will be lost. To remove only the last step, use Undo.")
            .setPositiveButton("Keep measuring", null)
            .setNegativeButton("Discard", (dialog, which) -> {
                setResult(RESULT_CANCELED);
                finish();
            })
            .show();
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
        int current = phase.get();
        int placed = cornerCount.get();
        int marked = openingCount.get();
        boolean wallsDone = current == PHASE_OPENINGS;

        for (Button button : accessoryButtons) {
            button.setAlpha(wallsDone ? 1f : 0.45f);
        }
        openingRow.setVisibility(View.VISIBLE);

        if (current == PHASE_FLOOR) {
            addPointButton.setVisibility(View.VISIBLE);
            addPointButton.setText("✓  Confirm floor");
            hiddenCornerButton.setVisibility(View.GONE);
            closeButton.setVisibility(View.VISIBLE);
            closeButton.setEnabled(false);
            primaryButton.setText("Finish walls");
            primaryButton.setEnabled(false);
            undoButton.setEnabled(false);
            hintView.setText(
                "Step 1 - the floor: point at an open part of the floor. When the green outline lies on the floor "
                    + "(not on a table or a counter), press Confirm floor."
            );
            return;
        }

        if (current == PHASE_CORNERS) {
            closeButton.setVisibility(View.VISIBLE);
            closeButton.setText(closedOutline ? "Outline closed" : "Close outline");
            closeButton.setEnabled(!closedOutline && placed >= 3 && hiddenStep == 0);
            int walls = placed < 2 ? 0 : (closedOutline ? placed : placed - 1);
            primaryButton.setText(walls > 0 ? "Finish walls (" + walls + ")" : "Finish walls");
            primaryButton.setEnabled(placed >= 2 && hiddenStep == 0);
            undoButton.setEnabled(hiddenStep != 3);

            if (hiddenStep == 1 || hiddenStep == 2) {
                // Always a visible way out: the (otherwise idle) Close button stops it.
                closeButton.setText("Stop hidden corner");
                closeButton.setEnabled(true);
                boolean canReuse = hiddenStep == 1 && placed >= 2;
                addPointButton.setVisibility(View.VISIBLE);
                addPointButton.setText(hiddenStep == 1 ? "✓  Confirm wall 1" : "✓  Confirm wall 2");
                hiddenCornerButton.setVisibility(canReuse ? View.VISIBLE : View.GONE);
                hiddenCornerButton.setText("Use last measured wall");
                hintView.setText(
                    hiddenStep == 1
                        ? "Hidden corner - wall 1: aim the + at a visible part of the first wall (above the cabinets or "
                            + "beside the furniture). When it is marked, press Confirm wall 1."
                            + (canReuse ? " Or use the wall you just measured." : "")
                        : "Hidden corner - wall 2: aim at a visible part of the second wall, the one that meets the first "
                            + "at the hidden corner, and press Confirm wall 2."
                );
                return;
            }
            if (hiddenStep == 3) {
                addPointButton.setVisibility(View.GONE);
                hiddenCornerButton.setVisibility(View.GONE);
                hintView.setText("Check the calculated corner (purple).");
                return;
            }

            hiddenCornerButton.setVisibility(closedOutline ? View.GONE : View.VISIBLE);
            hiddenCornerButton.setText("Hidden corner");
            if (closedOutline) {
                addPointButton.setVisibility(View.GONE);
                hintView.setText("Outline closed - the orange wall is completed, not measured. Finish walls, or Undo to reopen it.");
            } else {
                addPointButton.setVisibility(View.VISIBLE);
                addPointButton.setText(placed == 0 ? "+  Add first corner here" : "+  Add corner " + (placed + 1) + " here");
                hintView.setText(
                    placed == 0
                        ? "Step 2 - the walls: aim the + at a corner where two walls meet and tap. The dot shows where "
                            + "it will land. In a kitchen, aim where the countertop meets the wall, or use Hidden corner."
                        : "Corner " + placed + " placed. Keep going around the room. Finish walls when done - the "
                            + "outline can stay open - or Close outline first."
                );
            }
            return;
        }

        closeButton.setVisibility(View.GONE);
        hiddenCornerButton.setVisibility(View.GONE);
        primaryButton.setText("Save room");
        primaryButton.setEnabled(true);
        undoButton.setEnabled(true);
        int pending = pendingOpeningType.get();
        int pointsMarked = points.size();
        String wallName = aimedWall >= 0 ? "wall " + wallLetter(aimedWall) : "no wall";
        if (pending == OPENING_NONE) {
            addPointButton.setVisibility(View.GONE);
            hintView.setText(
                (closedOutline ? "Walls finished (closed outline). " : "Walls finished (open outline). ")
                    + marked + " door(s)/window(s), " + pointsMarked + " outlet(s)/switch(es). "
                    + "Aim at a wall and choose what to add, or Save room. Undo with nothing marked goes back to the walls."
            );
        } else if (pending == MARK_OUTLET || pending == MARK_SWITCH) {
            addPointButton.setVisibility(View.VISIBLE);
            addPointButton.setText(pending == MARK_OUTLET ? "+  Mark outlet here" : "+  Mark switch here");
            hintView.setText((pending == MARK_OUTLET ? "Outlet" : "Switch") + " on " + wallName + ": aim the + at it and tap.");
        } else {
            addPointButton.setVisibility(View.VISIBLE);
            boolean second = pendingOpeningTap != null;
            String what = pending == OPENING_DOOR ? "Door" : "Window";
            addPointButton.setText(second ? "+  Set opposite corner here" : "+  Set first corner here");
            hintView.setText(
                what + " on " + wallName + ": " +
                (second
                    ? "move the + to the opposite corner - the frame follows with its size - then tap."
                    : "aim the + at one corner of the " + what.toLowerCase(Locale.US) + " (or of its frame / curtain edge) and tap.")
            );
        }
    }

    /** A, B, … Z, AA … — the same letters the drawing gives the walls. */
    private static String wallLetter(int index) {
        StringBuilder label = new StringBuilder();
        int n = index;
        do {
            label.insert(0, (char) ('A' + (n % 26)));
            n = n / 26 - 1;
        } while (n >= 0);
        return label.toString();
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
            tracking = trackingState == TrackingState.TRACKING;
            framesTotal++;
            if (trackingState == TrackingState.TRACKING) {
                framesTracking++;
                if (!everTracked) {
                    RoomScanBridge.emitStage("tracking");
                }
                everTracked = true;
            }

            if (trackingState == TrackingState.TRACKING) {
                Pose cameraPose = camera.getPose();
                cameraX = cameraPose.tx();
                cameraY = cameraPose.ty();
                cameraZ = cameraPose.tz();
            }
            refreshFloorPlane(currentSession);
            if (trackingState == TrackingState.TRACKING) {
                checkFloorLost();
            }
            logPlanes(currentSession);
            boolean planeDetected = floorPlane != null;
            publishProgress(trackingState, planeDetected);

            // Undo and Save do not need tracking: run them now, not when the
            // phone happens to track again (which made Save pop up later).
            if (undoRequested.getAndSet(false)) {
                performUndo();
            }
            if (finishRequested.getAndSet(false) && completing.compareAndSet(false, true)) {
                Outcome outcome = buildOutcome(currentSession);
                runOnUiThread(() -> promptWallHeightAndFinish(outcome));
            }

            if (trackingState != TrackingState.TRACKING) {
                if (!tapQueue.isEmpty()) {
                    // Never swallow a press silently: say why nothing was placed.
                    tapQueue.clear();
                    toast("Not placed - AR is not tracking right now. " + describeTrackingProblem(camera.getTrackingFailureReason()));
                }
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
        int current = phase.get();
        if (trackingState != TrackingState.TRACKING) {
            text = describeTrackingProblem(failureReason);
        } else if (current == PHASE_FLOOR) {
            if (!centreHit) {
                text = "No floor under the + yet. Aim the + at the floor and move the phone slowly – a GREEN outline appears on the floor.";
            } else if (floorCandidateHigh) {
                text = "The ORANGE surface is higher than another one found – probably a table or a counter, not the floor. Aim lower.";
            } else {
                text = "The GREEN outline and dot are the floor under the +. If they lie on the floor, press Confirm floor.";
            }
        } else if (current == PHASE_CORNERS && (hiddenStep == 1 || hiddenStep == 2)) {
            if (centreHit) {
                text = "Wall surface marked in yellow  –  press Confirm wall " + hiddenStep + ".";
            } else if (hoverWall != null) {
                text = "Wall surface found  –  hold steady…";
            } else if (!fallbackWallPoints.isEmpty()) {
                text = fallbackWallPoints.size() + " point(s) tapped on this wall.";
            } else {
                text = "No wall surface under the + yet  –  move slowly along the wall, or tap two points on it.";
            }
        } else if (current == PHASE_CORNERS && floorConfirmed && hiddenStep == 0 && !closedOutline) {
            // No area while the outline is open: it would count a closing wall
            // that does not exist, and shrink or grow as corners are added.
            // The phone's height above the floor, so the user can see the floor is right.
            String height = lockedFloorY != null ? String.format(Locale.US, " (%.2f m below the phone)", cameraY - lockedFloorY) : "";
            if (floorHeightImplausible()) {
                // Never a ✓ on a floor that cannot be right: corners would land in the wrong place.
                text = "Floor ✗" + height + "  –  AR is losing its position. Hold still, then point the phone at the floor.";
            } else {
                text = "Floor ✓" + height + "  –  " + corners.size() + " corner(s)" + "\n+ on: " + describeAim(aimPreview);
            }
        } else if (!planeDetected && !floorConfirmed) {
            text = "Tracking ✓  –  looking for the floor. Move the phone slowly over the floor.";
        } else if (liveSize != null) {
            text = "Measuring:  " + liveSize;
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

    // ---- Outline snapshots ---------------------------------------------------

    /** The corners as they are now, for the UI thread's dialogs. */
    private static final class OutlineSnapshot {

        float[] xs = new float[0];
        float[] zs = new float[0];
        boolean[] computed = new boolean[0];
    }

    /** GL thread only. */
    private OutlineSnapshot snapshotOutline() {
        OutlineSnapshot outline = new OutlineSnapshot();
        int n = corners.size();
        outline.xs = new float[n];
        outline.zs = new float[n];
        outline.computed = new boolean[n];
        for (int i = 0; i < n; i++) {
            PlacedCorner corner = corners.get(i);
            Pose pose = corner.anchor.getPose();
            outline.xs[i] = pose.tx();
            outline.zs[i] = pose.tz();
            outline.computed[i] = corner.computed;
        }
        return outline;
    }

    /** Take a snapshot on the GL thread and hand it to the UI thread. */
    private void withOutline(java.util.function.Consumer<OutlineSnapshot> use) {
        surfaceView.queueEvent(() -> {
            OutlineSnapshot outline = snapshotOutline();
            runOnUiThread(() -> {
                if (!isFinishing()) {
                    use.accept(outline);
                }
            });
        });
    }

    /** Walls measured so far: one per pair of consecutive corners, plus the closing one when closed. */
    private int wallCount() {
        int n = corners.size();
        if (n < 2) {
            return 0;
        }
        return closedOutline && n >= 3 ? n : n - 1;
    }

    // ---- Floor plane -------------------------------------------------------

    /**
     * Before the floor is confirmed, the plane shown is the candidate under the
     * "+" (or the lowest one). After, the confirmed floor is kept: it is only
     * followed through ARCore's plane merges, never swapped for another plane.
     */
    private void refreshFloorPlane(Session currentSession) {
        Plane candidate;
        if (!floorConfirmed) {
            candidate = floorCandidate != null ? followMerges(floorCandidate) : null;
        } else {
            candidate = followMerges(floorPlane);
            if (candidate == null || candidate.getTrackingState() != TrackingState.TRACKING) {
                candidate = findPlaneNear(currentSession, lockedFloorY);
            }
            if (candidate != null && candidate.getTrackingState() == TrackingState.TRACKING) {
                // ARCore keeps refining its map; the confirmed floor moves with
                // it, so it is still found (and still under the corners) later.
                lockedFloorY = candidate.getCenterPose().ty();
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
     * After a tracking loss ARCore can start a new map: the confirmed floor
     * (and anything anchored to the old map) is paused for good, and every aim
     * would read "nothing to measure". Instead of leaving the user stuck, go
     * back to choosing the floor - straight away when nothing was measured yet,
     * otherwise say what happened and how to get out of it.
     */
    private void checkFloorLost() {
        // A floor that is still "tracked" but at an impossible height under
        // the phone is lost too: AR has drifted (seen: the phone 18 m "below"
        // the floor while ARCore still reported tracking).
        boolean implausible = floorHeightImplausible();
        if (!floorConfirmed || (floorPlane != null && !implausible)) {
            floorLostSince = 0;
            floorLostReported = false;
            return;
        }
        long now = System.currentTimeMillis();
        if (floorLostSince == 0) {
            floorLostSince = now;
            return;
        }
        if (now - floorLostSince < 2000L) {
            return;
        }
        if (corners.isEmpty() && phase.get() == PHASE_CORNERS) {
            if (hiddenStep == 3) {
                return; // the corner dialog is open; it decides first
            }
            hiddenStep = 0;
            hiddenWall1 = null;
            hiddenWall2 = null;
            fallbackWallPoints.clear();
            hoverPlane = null;
            hoverWall = null;
            phase.set(PHASE_FLOOR);
            floorConfirmed = false;
            lockedFloorY = null;
            floorCandidate = null;
            floorLostSince = 0;
            floorLostReported = false;
            runOnUiThread(this::updateControls);
            showMessage("Confirm the floor again", "AR lost its position for a moment and has lost the floor. Aim at an open part of the floor and press Confirm floor again.");
            return;
        }
        if (floorLostReported) {
            return;
        }
        floorLostReported = true;
        boolean cornersTracked = false;
        for (PlacedCorner corner : corners) {
            if (corner.anchor.getTrackingState() == TrackingState.TRACKING) {
                cornersTracked = true;
                break;
            }
        }
        if (!cornersTracked || implausible) {
            showMessage(
                "AR lost its position",
                "AR lost track of the room for a moment, together with the floor and the corners placed so far. "
                    + "Point the phone back at the area where you started and move slowly so it can find its place again. "
                    + "If it does not recover, press Undo to remove the corners and measure the walls again."
            );
        }
    }

    /** The confirmed floor is at a height no hand-held phone can be above: AR has drifted. */
    private boolean floorHeightImplausible() {
        Float floorY = lockedFloorY;
        return floorConfirmed && floorY != null
            && (cameraY - floorY < 0.15f || cameraY - floorY > 3.0f);
    }

    private long lastPlaneLogAt;
    private long lastFloorAimLogAt;

    /** Every 2 s in the log: what ARCore has found - the first thing to look at when the floor is not found. */
    private void logPlanes(Session currentSession) {
        long now = System.currentTimeMillis();
        if (now - lastPlaneLogAt < 2000L) {
            return;
        }
        lastPlaneLogAt = now;
        StringBuilder line = new StringBuilder("planes:");
        for (Plane plane : currentSession.getAllTrackables(Plane.class)) {
            if (plane.getSubsumedBy() != null) {
                continue;
            }
            line.append(String.format(
                Locale.US,
                " [%s %s y=%.2f %.1fx%.1f]",
                plane.getType().name().substring(0, 5),
                plane.getTrackingState().name().substring(0, 4),
                plane.getCenterPose().ty(),
                plane.getExtentX(),
                plane.getExtentZ()
            ));
        }
        line.append(" floor=").append(floorPlane == null ? "none" : String.format(Locale.US, "y=%.2f", floorPlane.getCenterPose().ty()));
        line.append(" phase=").append(phase.get()).append(" corners=").append(corners.size());
        line.append(String.format(Locale.US, " cam=(%.3f,%.3f,%.3f)", cameraX, cameraY, cameraZ));
        Log.d(TAG, line.toString());
    }

    private static Plane followMerges(Plane plane) {
        Plane current = plane;
        while (current != null && current.getSubsumedBy() != null) {
            current = current.getSubsumedBy();
        }
        return current;
    }

    /** The biggest horizontal plane at the confirmed floor height. */
    private Plane findPlaneNear(Session currentSession, Float y) {
        if (y == null) {
            return null;
        }
        Plane best = null;
        float bestArea = 0f;
        for (Plane plane : currentSession.getAllTrackables(Plane.class)) {
            if (plane.getTrackingState() != TrackingState.TRACKING || plane.getSubsumedBy() != null) {
                continue;
            }
            if (plane.getType() != Plane.Type.HORIZONTAL_UPWARD_FACING || Math.abs(plane.getCenterPose().ty() - y) > 0.2f) {
                continue;
            }
            float area = plane.getExtentX() * plane.getExtentZ();
            if (area > bestArea) {
                bestArea = area;
                best = plane;
            }
        }
        return best;
    }

    /**
     * The floor candidate: only the horizontal surface under the "+". A plane
     * elsewhere (or off screen) is never offered - the client could not tell
     * which outline the app meant. It is flagged when a clearly lower surface
     * exists: then it is probably a table or a counter.
     */
    private Plane pickFloorCandidate(Frame frame, float screenX, float screenY) {
        for (HitResult hit : frame.hitTest(screenX, screenY)) {
            if (!(hit.getTrackable() instanceof Plane)) {
                continue;
            }
            Plane plane = (Plane) hit.getTrackable();
            // In the plane's detected rectangle, not only its exact polygon:
            // on white glossy tiles the polygon is ragged and full of gaps.
            if (plane.getType() == Plane.Type.HORIZONTAL_UPWARD_FACING
                && plane.getTrackingState() == TrackingState.TRACKING
                && (plane.isPoseInPolygon(hit.getHitPose()) || plane.isPoseInExtents(hit.getHitPose()))) {
                Pose pose = hit.getHitPose();
                floorAim = new float[] { pose.tx(), pose.ty(), pose.tz() };
                floorCandidateHigh = looksLikeCounter(frame.getCamera().getPose().ty(), plane.getCenterPose().ty());
                return followMerges(plane);
            }
        }
        // The "+" just past the edge of the detected patch, on the same flat
        // surface. On plain or glossy tiles ARCore outlines only small patches
        // of the floor at first, and the "+" is often just beyond them.
        for (HitResult hit : frame.hitTest(screenX, screenY)) {
            if (!(hit.getTrackable() instanceof Plane) || hit.getDistance() > 4f) {
                continue;
            }
            Plane plane = (Plane) hit.getTrackable();
            if (plane.getType() != Plane.Type.HORIZONTAL_UPWARD_FACING
                || plane.getTrackingState() != TrackingState.TRACKING
                || plane.getExtentX() * plane.getExtentZ() < MIN_FLOOR_AREA_M2) {
                continue;
            }
            Pose pose = hit.getHitPose();
            if (nearPatch(plane, pose)) {
                floorAim = new float[] { pose.tx(), pose.ty(), pose.tz() };
                floorCandidateHigh = looksLikeCounter(frame.getCamera().getPose().ty(), plane.getCenterPose().ty());
                return followMerges(plane);
            }
        }
        floorAim = null;
        floorCandidateHigh = false;
        return null;
    }

    /** A point on a plane's surface within 1 m of its detected patch (ARCore outlines floors in small patches). */
    private static boolean nearPatch(Plane plane, Pose pose) {
        Pose centre = plane.getCenterPose();
        float reach = Math.max(plane.getExtentX(), plane.getExtentZ()) / 2f + 1.0f;
        return Math.hypot(pose.tx() - centre.tx(), pose.tz() - centre.tz()) <= reach;
    }

    /**
     * A surface at counter/table height, with a plausible floor further down.
     * Only "lower than the candidate" is not enough: on glossy tiles ARCore
     * finds mirror surfaces in the reflections, well below the real floor, and
     * the real floor must not be called a counter because of them. A phone in
     * hand is about 1-1.8 m above the floor and 0.2-0.9 m above a counter.
     */
    private boolean looksLikeCounter(float cameraY, float candidateY) {
        float candidateBelow = cameraY - candidateY;
        if (candidateBelow > 0.8f || session == null) {
            return false; // far enough below the phone to be the floor
        }
        for (Plane plane : session.getAllTrackables(Plane.class)) {
            if (plane.getTrackingState() != TrackingState.TRACKING || plane.getSubsumedBy() != null
                || plane.getType() != Plane.Type.HORIZONTAL_UPWARD_FACING
                || plane.getExtentX() * plane.getExtentZ() < MIN_FLOOR_AREA_M2) {
                continue;
            }
            float below = cameraY - plane.getCenterPose().ty();
            if (below >= 0.8f && below <= 2.2f && candidateY - plane.getCenterPose().ty() > FLOOR_SWITCH_DROP_M) {
                return true;
            }
        }
        return false;
    }

    /** "Confirm floor" (spec section 3): the measurement base, chosen by the user. */
    private void confirmFloor() {
        if (!tracking) {
            toast("Tracking is lost - hold still until it recovers.");
            return;
        }
        Plane candidate = floorCandidate;
        if (candidate == null) {
            showMessage("No floor yet", "No floor has been found under the + yet. Move the phone slowly over an open part of the floor.");
            return;
        }
        // A phone in hand is roughly 0.4-2.3 m above the floor. Outside that,
        // the surface is a table/counter (too close) or AR has drifted.
        float below = cameraY - candidate.getCenterPose().ty();
        if (below < MIN_FLOOR_BELOW_PHONE_M || below > MAX_FLOOR_BELOW_PHONE_M) {
            showMessage(
                "This is not the floor",
                String.format(Locale.US,
                    below < MIN_FLOOR_BELOW_PHONE_M
                        ? "This surface is only %.2f m below the phone - it is a table, a counter or a bed, not the floor. Aim at the floor itself."
                        : "This surface is %.2f m below the phone - that cannot be the floor; AR has lost its position. Point the phone at the floor and move it slowly until a new green outline appears.",
                    below)
            );
            return;
        }
        if (floorCandidateHigh) {
            // Orange: there is a lower surface - this is probably a counter.
            float shownBelow = below;
            runOnUiThread(() -> {
                if (isFinishing()) {
                    return;
                }
                new AlertDialog.Builder(this)
                    .setTitle("A table or a counter?")
                    .setMessage(String.format(Locale.US,
                        "The orange surface is %.2f m below the phone, and a lower surface was found - it is probably a "
                            + "table or a counter. All measurements are taken from the floor, so aim at the floor itself.", shownBelow))
                    .setPositiveButton("Aim at the floor", null)
                    .setNegativeButton("It is the floor", (dialog, which) -> surfaceView.queueEvent(() -> acceptFloor(candidate)))
                    .show();
            });
            return;
        }
        acceptFloor(candidate);
    }

    /** GL thread: the measurement base, from now on. */
    private void acceptFloor(Plane candidate) {
        if (phase.get() != PHASE_FLOOR) {
            return;
        }
        floorPlane = candidate;
        lockedFloorY = candidate.getCenterPose().ty();
        floorConfirmed = true;
        phase.set(PHASE_CORNERS);
        runOnUiThread(this::updateControls);
    }

    // ---- Input -------------------------------------------------------------

    /** @return true when the "+" is on something usable for the current step. */
    private boolean handleInput(Frame frame, boolean planeDetected) {
        int width = displayRotationHelper.getViewportWidth();
        int height = displayRotationHelper.getViewportHeight();
        float centreX = width / 2f;
        float centreY = height / 2f;

        float[] tap;
        while ((tap = tapQueue.poll()) != null) {
            if (tap[0] < 0f || tap[1] < 0f) {
                // Centre "+" taps are resolved here, against the viewport.
                tap[0] = centreX;
                tap[1] = centreY;
            }
            int current = phase.get();
            if (current == PHASE_FLOOR) {
                toast("First confirm the floor: aim at an open part of the floor and press Confirm floor.");
            } else if (current == PHASE_CORNERS) {
                if (hiddenStep == 1 || hiddenStep == 2) {
                    addFallbackWallPoint(frame, tap[0], tap[1]);
                } else if (hiddenStep == 0) {
                    if (closedOutline) {
                        toast("The outline is closed. Undo to reopen it, or Finish walls.");
                    } else {
                        handleCornerTap(frame, tap[0], tap[1]);
                    }
                }
            } else {
                handleOpeningTap(tap[0], tap[1]);
            }
        }

        if (width <= 0 || height <= 0) {
            return false;
        }
        if (phase.get() == PHASE_FLOOR) {
            Plane picked = pickFloorCandidate(frame, centreX, centreY);
            long now = System.currentTimeMillis();
            if (picked != null) {
                floorCandidate = picked;
                floorCandidateAt = now;
            } else if (now - floorCandidateAt > 1000L) {
                // Held for a second: a hand-held phone wobbles the "+" off the
                // edge of the floor, and Confirm floor must not miss it then.
                floorCandidate = null;
            }
            if (floorCandidate == null && now - lastFloorAimLogAt > 2000L) {
                lastFloorAimLogAt = now;
                logRefusedAim(frame, centreX, centreY);
            }
            return floorCandidate != null;
        }
        if (!planeDetected && lockedFloorY == null) {
            return false;
        }
        if (phase.get() == PHASE_CORNERS) {
            if (hiddenStep == 1 || hiddenStep == 2) {
                updateHoverWall(frame, centreX, centreY);
                return hoverWallStable();
            }
            hoverPlane = null;
            hoverWall = null;
            if (hiddenStep != 0 || closedOutline) {
                aimPreview = null;
                return false;
            }
            FloorPoint preview = resolveFloorPoint(frame, centreX, centreY, new float[3]);
            aimPreview = preview;
            return preview != null;
        }

        // Marking items: the wall under the "+" is the selected wall, and a
        // door/window frame stretches from its first corner to the "+".
        if (!RoomGeometry.screenPointToRay(viewProjection, centreX, centreY, width, height, rayOrigin, rayDirection)) {
            return false;
        }
        OpeningTap first = pendingOpeningTap;
        WallHit aim = first == null ? intersectAnyWall(rayOrigin, rayDirection) : intersectWall(first.wallIndex, rayOrigin, rayDirection);
        int aimed = aim == null ? -1 : aim.wallIndex;
        if (aimed != aimedWall) {
            aimedWall = aimed;
            runOnUiThread(this::updateControls);
        }
        if (first != null && aim != null) {
            float from = Math.min(first.along, aim.along);
            float to = Math.max(first.along, aim.along);
            float low = Math.min(first.y, aim.y);
            float high = Math.max(first.y, aim.y);
            System.arraycopy(buildOpeningRect(first.wallIndex, from, to, low, high), 0, previewRect, 0, 12);
            previewValid = true;
            liveSize = String.format(Locale.US, "%.2f m wide  x  %.2f m high", to - from, high - low);
        } else {
            previewValid = false;
            liveSize = null;
        }
        return aim != null && pendingOpeningType.get() != OPENING_NONE;
    }

    private void performUndo() {
        int current = phase.get();
        if (current == PHASE_FLOOR) {
            return;
        }
        if (current == PHASE_CORNERS) {
            if (hiddenStep == 3) {
                return; // the corner dialog decides
            }
            if (hiddenStep > 0) {
                if (!fallbackWallPoints.isEmpty()) {
                    fallbackWallPoints.remove(fallbackWallPoints.size() - 1);
                } else if (hiddenStep == 2) {
                    hiddenStep = 1;
                    hiddenWall1 = null;
                } else {
                    stopHiddenCorner();
                }
            } else if (closedOutline) {
                // Reopen: the closing segment was the last action.
                closedOutline = false;
            } else if (!corners.isEmpty()) {
                corners.remove(corners.size() - 1).anchor.detach();
                cornerCount.set(corners.size());
            } else {
                // Nothing measured yet: back to choosing the floor.
                phase.set(PHASE_FLOOR);
                floorConfirmed = false;
                lockedFloorY = null;
                floorCandidate = null;
            }
        } else if (pendingOpeningTap != null || pendingOpeningType.get() != OPENING_NONE) {
            // Abandon the opening the user was part-way through marking, and
            // clear the door/window selection so the next taps are not
            // silently swallowed as opening taps.
            pendingOpeningTap = null;
            previewValid = false;
            liveSize = null;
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
            // Back to editing the walls; items are blocked again until the
            // walls are finished and confirmed again (spec section 14).
            phase.set(PHASE_CORNERS);
            aimedWall = -1;
        }
        runOnUiThread(this::updateControls);
    }

    private void handleCornerTap(Frame frame, float screenX, float screenY) {
        if (corners.size() >= MAX_CORNERS) {
            toast("That is as many corners as the scanner handles.");
            return;
        }
        if (floorHeightImplausible()) {
            toast("Not placed - AR is losing its position, so this corner would be wrong. Hold still, then point the phone at the floor.");
            return;
        }
        FloorPoint point = resolveFloorPoint(frame, screenX, screenY, scratchPoint);
        if (point == null) {
            logRefusedAim(frame, screenX, screenY);
            toast("Nothing to measure under the + . Aim at the floor, a wall, or where the counter meets the wall - or use Hidden corner.");
            return;
        }
        if (AIM_LOW_SURFACE.equals(point.kind)) {
            // Spec section 7: a cabinet front is not the wall behind it.
            float x = point.x;
            float z = point.z;
            runOnUiThread(() -> {
                if (isFinishing()) {
                    return;
                }
                new AlertDialog.Builder(this)
                    .setTitle("A cabinet front?")
                    .setMessage(
                        "The + is on a surface that ends low - probably a cabinet or counter front, not the wall. "
                            + "The room would be measured to the front of the furniture. To measure the wall behind it, "
                            + "aim where the countertop meets the wall, or use Hidden corner."
                    )
                    .setPositiveButton("Use Hidden corner", (dialog, which) -> surfaceView.queueEvent(() -> {
                        fallbackWallPoints.clear();
                        hiddenWall1 = null;
                        hiddenWall2 = null;
                        hiddenStep = 1;
                        runOnUiThread(this::updateControls);
                    }))
                    .setNeutralButton("Add anyway", (dialog, which) -> surfaceView.queueEvent(() -> addCornerAt(x, z)))
                    .setNegativeButton("Cancel", null)
                    .show();
            });
            return;
        }

        if (tooCloseToLastCorner(point.x, point.z)) {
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
        Log.d(TAG, String.format(Locale.US, "corner %d at x=%.3f z=%.3f on %s (aim y=%.2f, floor y=%.2f)",
            corners.size(), point.x, point.z, point.kind, point.aimY, point.y));
        runOnUiThread(this::updateControls);
    }

    /**
     * A double tap (screen + button) must not put two corners on one spot:
     * that makes a 0.00 m wall nothing can be marked on.
     */
    private boolean tooCloseToLastCorner(float x, float z) {
        if (corners.isEmpty()) {
            return false;
        }
        Pose last = corners.get(corners.size() - 1).anchor.getPose();
        if (Math.hypot(x - last.tx(), z - last.tz()) >= 0.1) {
            return false;
        }
        toast("That is where the last corner already is. Move the + to the next corner.");
        return true;
    }

    /** A corner at a floor position the user chose to keep (e.g. "Add anyway"). */
    private void addCornerAt(float x, float z) {
        Session currentSession = session;
        // The dialog that led here may have stayed open while the step changed.
        if (currentSession == null || corners.size() >= MAX_CORNERS || phase.get() != PHASE_CORNERS
            || hiddenStep != 0 || closedOutline || tooCloseToLastCorner(x, z)) {
            return;
        }
        float floorY = lockedFloorY != null ? lockedFloorY : floorPoint[1];
        try {
            corners.add(new PlacedCorner(currentSession.createAnchor(Pose.makeTranslation(x, floorY, z)), false));
            cornerCount.set(corners.size());
        } catch (Exception e) {
            Log.w(TAG, "Could not anchor corner", e);
            toast("Lost tracking for a moment. Try that corner again.");
        }
        runOnUiThread(this::updateControls);
    }

    // ---- Hidden corner (spec sections 4-7) ------------------------------------

    /** Follow the wall surface under the "+": which plane, its direction, how high it reaches. */
    private void updateHoverWall(Frame frame, float screenX, float screenY) {
        float floorY = lockedFloorY != null ? lockedFloorY : floorPoint[1];
        Plane found = null;
        Pose hitPose = null;
        for (HitResult hit : frame.hitTest(screenX, screenY)) {
            if (!(hit.getTrackable() instanceof Plane)) {
                continue;
            }
            Plane plane = (Plane) hit.getTrackable();
            if (plane.getTrackingState() != TrackingState.TRACKING || !plane.isPoseInPolygon(hit.getHitPose())) {
                continue;
            }
            if (plane.getType() == Plane.Type.VERTICAL) {
                found = followMerges(plane);
                hitPose = hit.getHitPose();
                break;
            }
            if (plane.getType() == Plane.Type.HORIZONTAL_UPWARD_FACING && hit.getHitPose().ty() - floorY > FLOOR_TOLERANCE_M) {
                continue; // a counter or table in front of the wall: look past it
            }
        }
        if (found == null) {
            hoverPlane = null;
            hoverWall = null;
            return;
        }
        // equals(), not !=: ARCore returns a new Plane object every frame, so
        // != was always true, the timer restarted every frame and the wall
        // never became "steady" - Confirm wall could never accept it.
        if (!found.equals(hoverPlane)) {
            hoverSince = System.currentTimeMillis();
        }
        hoverPlane = found;
        float[] normal = found.getCenterPose().getYAxis();
        float top = planeTop(found) - floorY;
        hoverWall = new WallLine(hitPose.tx(), hitPose.tz(), -normal[2], normal[0], top, "surface");
    }

    private boolean hoverWallStable() {
        return hoverWall != null && System.currentTimeMillis() - hoverSince >= WALL_STABLE_MS;
    }

    /** World height of the highest point of a plane's polygon. */
    private float planeTop(Plane plane) {
        FloatBuffer polygon = plane.getPolygon();
        int count = polygon.limit() / 2;
        plane.getCenterPose().toMatrix(poseMatrix, 0);
        float top = -Float.MAX_VALUE;
        for (int i = 0; i < count; i++) {
            transformPlaneLocal(polygon.get(i * 2), polygon.get(i * 2 + 1));
            top = Math.max(top, worldPoint[1]);
        }
        return top;
    }

    /** On a wall ARCore has no surface for (plain white), two tapped points give its line. */
    private void addFallbackWallPoint(Frame frame, float screenX, float screenY) {
        FloorPoint point = resolveFloorPoint(frame, screenX, screenY, scratchPoint);
        if (point == null) {
            toast("Aim the + at the wall itself.");
            return;
        }
        if (fallbackWallPoints.size() >= 2) {
            fallbackWallPoints.remove(1);
        }
        fallbackWallPoints.add(new float[] { point.x, point.z });
        toast(fallbackWallPoints.size() == 1 ? "Point 1 on this wall. Tap a second point along it, then Confirm." : "Two points on this wall. Press Confirm.");
    }

    /** "Confirm wall": the marked surface (or two tapped points) becomes the wall. */
    private void confirmHiddenWall() {
        if (!tracking) {
            toast("Tracking is lost - hold still until it recovers.");
            return;
        }
        WallLine wall = null;
        if (hoverWallStable()) {
            wall = hoverWall;
        } else if (fallbackWallPoints.size() >= 2) {
            float[] a = fallbackWallPoints.get(0);
            float[] b = fallbackWallPoints.get(1);
            if (Math.hypot(b[0] - a[0], b[1] - a[1]) < 0.2) {
                toast("The two points on the wall must be at least 20 cm apart.");
                return;
            }
            wall = new WallLine(a[0], a[1], b[0] - a[0], b[1] - a[1], Float.NaN, "points");
        }
        if (wall == null) {
            // Spec section 7: never invent a position.
            showMessage(
                "Wall not found",
                "Can't determine the wall's position from the current scan. Try another visible part of the wall, "
                    + "tap two points along it, or complete it with a manual measurement."
            );
            return;
        }
        if (!Float.isNaN(wall.topAboveFloor) && wall.topAboveFloor < LOW_SURFACE_TOP_M) {
            // Spec section 7: a cabinet front is not the wall behind it.
            WallLine candidate = wall;
            runOnUiThread(() -> {
                if (isFinishing()) {
                    return;
                }
                new AlertDialog.Builder(this)
                    .setTitle("Is this the wall?")
                    .setMessage(String.format(
                        Locale.US,
                        "This surface ends %.2f m above the floor - it may be furniture (a cabinet or a counter), not the "
                            + "wall. Aim at the wall itself, above or beside the furniture.",
                        candidate.topAboveFloor
                    ))
                    .setPositiveButton("Choose again", null)
                    .setNegativeButton("It is the wall", (dialog, which) -> surfaceView.queueEvent(() -> acceptHiddenWall(candidate)))
                    .show();
            });
            return;
        }
        acceptHiddenWall(wall);
    }

    private void acceptHiddenWall(WallLine wall) {
        fallbackWallPoints.clear();
        hoverPlane = null;
        hoverWall = null;
        if (hiddenStep == 1) {
            hiddenWall1 = wall;
            hiddenStep = 2;
            runOnUiThread(this::updateControls);
        } else if (hiddenStep == 2) {
            hiddenWall2 = wall;
            computeHiddenCorner();
        }
    }

    /** Wall 1 = the wall just measured (spec section 5: no need to scan it again). */
    private void useLastWallAsFirst() {
        int n = corners.size();
        if (n < 2) {
            return;
        }
        Pose a = corners.get(n - 2).anchor.getPose();
        Pose b = corners.get(n - 1).anchor.getPose();
        hiddenWall1 = new WallLine(a.tx(), a.tz(), b.tx() - a.tx(), b.tz() - a.tz(), Float.NaN, "measured");
        fallbackWallPoints.clear();
        hiddenStep = 2;
        runOnUiThread(this::updateControls);
    }

    private void stopHiddenCorner() {
        hiddenStep = 0;
        hiddenWall1 = null;
        hiddenWall2 = null;
        proposedCorner = null;
        hoverPlane = null;
        hoverWall = null;
        fallbackWallPoints.clear();
        runOnUiThread(this::updateControls);
    }

    /**
     * Where the two walls meet (spec section 6). Both are vertical, so the line
     * where their planes cross is vertical too, and its foot on the floor is
     * where the two wall lines cross on the floor. No right angle is assumed.
     */
    private void computeHiddenCorner() {
        WallLine w1 = hiddenWall1;
        WallLine w2 = hiddenWall2;
        if (w1 == null || w2 == null) {
            return;
        }
        float cross = w1.dx * w2.dz - w1.dz * w2.dx;
        if (Math.abs(cross) < 0.26f) {
            // Less than ~15 degrees apart: they never meet cleanly.
            hiddenWall2 = null;
            hiddenStep = 1;
            hiddenWall1 = null;
            runOnUiThread(this::updateControls);
            showMessage("Choose the walls again", "Those two walls are almost parallel, so they don't meet in a corner. Choose the two walls that meet at the hidden corner.");
            return;
        }
        float t = ((w2.px - w1.px) * w2.dz - (w2.pz - w1.pz) * w2.dx) / cross;
        float cx = w1.px + t * w1.dx;
        float cz = w1.pz + t * w1.dz;
        float reach1 = (float) Math.hypot(cx - w1.px, cz - w1.pz);
        float reach2 = (float) Math.hypot(cx - w2.px, cz - w2.pz);
        if (reach1 > MAX_HIDDEN_CORNER_REACH_M || reach2 > MAX_HIDDEN_CORNER_REACH_M) {
            hiddenWall1 = null;
            hiddenWall2 = null;
            hiddenStep = 1;
            runOnUiThread(this::updateControls);
            showMessage(
                "Choose the walls again",
                String.format(Locale.US, "The two walls would meet %.1f m away from where you aimed - that is not a "
                    + "sensible corner. Aim at visible parts of the two walls, closer to the hidden corner.", Math.max(reach1, reach2))
            );
            return;
        }
        float[] corner = new float[] { cx, cz };
        float[][] extensions = new float[][] { { w1.px, w1.pz, cx, cz }, { w2.px, w2.pz, cx, cz } };
        proposedCorner = corner;
        hiddenStep = 3;
        OutlineSnapshot outline = snapshotOutline();
        runOnUiThread(() -> {
            updateControls();
            showHiddenCornerPreview(outline, corner, extensions);
        });
    }

    /** "Confirm corner": the calculated corner joins the outline, marked as calculated. */
    private void addComputedCorner(float[] corner) {
        float floorY = lockedFloorY != null ? lockedFloorY : floorPoint[1];
        Session currentSession = session;
        if (currentSession == null || phase.get() != PHASE_CORNERS) {
            return;
        }
        if (corners.size() >= MAX_CORNERS) {
            toast("That is as many corners as the scanner handles.");
        } else if (!tooCloseToLastCorner(corner[0], corner[1])) {
            try {
                Anchor anchor = currentSession.createAnchor(Pose.makeTranslation(corner[0], floorY, corner[1]));
                corners.add(new PlacedCorner(anchor, false, true));
                cornerCount.set(corners.size());
                toast("Calculated corner added.");
            } catch (Exception e) {
                Log.w(TAG, "Could not anchor the calculated corner", e);
                toast("Lost tracking for a moment. Try the hidden corner again.");
            }
        }
        hiddenStep = 0;
        hiddenWall1 = null;
        hiddenWall2 = null;
        proposedCorner = null;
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

        // The first real surface the "+" is on, dropped straight down to the
        // floor. A corner is a vertical line, so its foot on the floor is the
        // same wherever along that line the user aims: at the floor, on the
        // wall, or where the countertop meets the wall.
        for (HitResult hit : frame.hitTest(screenX, screenY)) {
            if (hit.getDistance() <= 0f || hit.getDistance() > MAX_CORNER_DISTANCE_M) {
                continue;
            }
            Pose pose = hit.getHitPose();
            Trackable trackable = hit.getTrackable();
            float aboveFloor = pose.ty() - floorY;
            if (aboveFloor < -FLOOR_TOLERANCE_M) {
                continue;
            }

            if (trackable instanceof Plane) {
                Plane plane = (Plane) trackable;
                if (plane.getTrackingState() != TrackingState.TRACKING) {
                    continue;
                }
                if (!plane.isPoseInPolygon(pose)) {
                    // Just past the edge of a detected floor patch is still the
                    // floor - the same rule as when choosing the floor.
                    boolean floorLevel = plane.getType() == Plane.Type.HORIZONTAL_UPWARD_FACING
                        && Math.abs(aboveFloor) <= FLOOR_TOLERANCE_M;
                    if (floorLevel && nearPatch(plane, pose)) {
                        return new FloorPoint(pose.tx(), floorY, pose.tz(), hit, false, AIM_FLOOR, pose.ty());
                    }
                    continue;
                }
                if (plane.getType() == Plane.Type.HORIZONTAL_UPWARD_FACING) {
                    if (Math.abs(aboveFloor) <= FLOOR_TOLERANCE_M) {
                        return new FloorPoint(pose.tx(), floorY, pose.tz(), hit, false, AIM_FLOOR, pose.ty());
                    }
                    // A countertop or a table. Aimed where it meets the wall,
                    // it gives the wall's exact position (spec section 5:
                    // "photograph the wall junction above it").
                    return new FloorPoint(pose.tx(), floorY, pose.tz(), null, false, AIM_COUNTER, pose.ty());
                }
                if (plane.getType() == Plane.Type.VERTICAL) {
                    float top = planeTop(plane) - floorY;
                    String kind = top < LOW_SURFACE_TOP_M ? AIM_LOW_SURFACE : AIM_WALL;
                    return new FloorPoint(pose.tx(), floorY, pose.tz(), null, false, kind, pose.ty());
                }
                continue; // a ceiling
            }

            if (trackable instanceof DepthPoint || trackable instanceof Point) {
                String kind = Math.abs(aboveFloor) <= FLOOR_TOLERANCE_M ? AIM_FLOOR : AIM_SURFACE;
                return new FloorPoint(pose.tx(), floorY, pose.tz(), null, false, kind, pose.ty());
            }
        }

        // Nothing detected under the "+": the floor's extension, but only for
        // a ray aimed clearly down and not far away. A flat ray over a counter
        // meets the floor behind or under the cabinets - a wrong guess, so it
        // is refused instead.
        int width = displayRotationHelper.getViewportWidth();
        int height = displayRotationHelper.getViewportHeight();
        if (!RoomGeometry.screenPointToRay(viewProjection, screenX, screenY, width, height, rayOrigin, rayDirection)) {
            return null;
        }
        if (rayDirection[1] > -MIN_EXTENDED_FLOOR_SLOPE) {
            return null;
        }
        float[] planePoint = new float[] { floorPoint[0], floorY, floorPoint[2] };
        float t = RoomGeometry.rayPlaneDistance(rayOrigin, rayDirection, planePoint, floorNormal);
        if (t <= 0f || t > MAX_EXTENDED_FLOOR_M) {
            return null;
        }
        RoomGeometry.pointOnRay(rayOrigin, rayDirection, t, out);
        return new FloorPoint(out[0], floorY, out[2], null, true, AIM_EXTENDED, floorY);
    }

    /** In the log: why a tap found nothing to measure - every hit, and the floor ray. */
    private void logRefusedAim(Frame frame, float screenX, float screenY) {
        float floorY = lockedFloorY != null ? lockedFloorY : floorPoint[1];
        StringBuilder line = new StringBuilder(String.format(Locale.US, "refused aim: floorY=%.2f hits:", floorY));
        for (HitResult hit : frame.hitTest(screenX, screenY)) {
            Trackable trackable = hit.getTrackable();
            String what = trackable instanceof Plane ? "plane-" + ((Plane) trackable).getType().name().substring(0, 5)
                + (((Plane) trackable).isPoseInPolygon(hit.getHitPose()) ? "-in" : "-out") : trackable.getClass().getSimpleName();
            line.append(String.format(Locale.US, " [%s y=%.2f d=%.2f]", what, hit.getHitPose().ty(), hit.getDistance()));
        }
        int width = displayRotationHelper.getViewportWidth();
        int height = displayRotationHelper.getViewportHeight();
        if (RoomGeometry.screenPointToRay(viewProjection, screenX, screenY, width, height, rayOrigin, rayDirection)) {
            float[] planePoint = new float[] { floorPoint[0], floorY, floorPoint[2] };
            float t = RoomGeometry.rayPlaneDistance(rayOrigin, rayDirection, planePoint, floorNormal);
            line.append(String.format(
                Locale.US,
                " ray o=(%.2f,%.2f,%.2f) d=(%.2f,%.2f,%.2f) t=%.2f normal=(%.2f,%.2f,%.2f)",
                rayOrigin[0], rayOrigin[1], rayOrigin[2], rayDirection[0], rayDirection[1], rayDirection[2], t,
                floorNormal[0], floorNormal[1], floorNormal[2]
            ));
        }
        Log.d(TAG, line.toString());
    }

    /** What the "+" is on, in words, for the status line. */
    private static String describeAim(FloorPoint point) {
        if (point == null) {
            return "nothing to measure - aim at the floor, a wall, or where the counter meets the wall";
        }
        switch (point.kind) {
            case AIM_FLOOR:
                return "the floor";
            case AIM_COUNTER:
                return "a counter/table - dropped to the floor";
            case AIM_WALL:
                return "a wall - dropped to the floor";
            case AIM_LOW_SURFACE:
                return "a LOW surface - a cabinet front? (not the wall)";
            case AIM_EXTENDED:
                return "the floor (estimated beyond what is detected)";
            default:
                return "a surface - dropped to the floor";
        }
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
                toast("Aim the + at one of the walls you measured.");
                return;
            }
            toast((type == MARK_OUTLET ? "Outlet" : "Switch") + " marked on wall " + wallLetter(hit.wallIndex) + ".");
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
                    ? "Aim the + at one of the walls you measured."
                    : "Keep the + on the same wall as the first corner."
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
        float lowY = Math.min(pendingOpeningTap.y, hit.y);
        int wallIndex = hit.wallIndex;
        String kind = type == OPENING_DOOR ? "door" : "window";
        pendingOpeningTap = null;
        previewValid = false;
        liveSize = null;
        // The size comes from the wall's own geometry (the camera ray meets
        // the wall plane, so the viewing angle is accounted for); the user
        // confirms it or corrects it before it is saved.
        float floorY = lockedFloorY != null ? lockedFloorY : lowY;
        runOnUiThread(() -> confirmOpening(wallIndex, offset, widthM, heightM, lowY, floorY, kind));
    }

    /** "Approve or correct": the measured size, editable, before it is saved. */
    private void confirmOpening(int wallIndex, float offset, float widthM, float heightM, float lowY, float floorY, String kind) {
        if (isFinishing()) {
            return;
        }
        LinearLayout form = new LinearLayout(this);
        form.setOrientation(LinearLayout.VERTICAL);
        form.setPadding(dp(20), dp(8), dp(20), 0);
        EditText widthInput = metresField(form, "Width (m)", widthM);
        EditText heightInput = metresField(form, "Height (m)", heightM);
        // A door starts at the floor; a window's sill height is measured too.
        float measuredBottom = Math.max(0f, lowY - floorY);
        EditText bottomInput = metresField(form, "Above the floor (m)", "door".equals(kind) && measuredBottom < 0.15f ? 0f : measuredBottom);

        String title = ("door".equals(kind) ? "Door" : "Window") + " on wall " + wallLetter(wallIndex);
        new AlertDialog.Builder(this)
            .setTitle(title)
            .setMessage("Measured from the wall. Correct the numbers if they are off.")
            .setView(form)
            .setCancelable(false)
            .setNegativeButton("Redo", (dialog, which) -> updateControls())
            .setPositiveButton(
                "Save",
                (dialog, which) -> {
                    float w = parseMetres(widthInput, widthM);
                    float h = parseMetres(heightInput, heightM);
                    float bottom = Math.max(0f, parseMetres(bottomInput, measuredBottom));
                    if (w < MIN_OPENING_WIDTH_M || w > MAX_OPENING_WIDTH_M || h < MIN_OPENING_HEIGHT_M || h > MAX_OPENING_HEIGHT_M) {
                        Toast.makeText(this, "That size is not a door or window. Mark it again.", Toast.LENGTH_SHORT).show();
                        updateControls();
                        return;
                    }
                    surfaceView.queueEvent(() -> {
                        float[] rect = buildOpeningRect(wallIndex, offset, offset + w, floorY + bottom, floorY + bottom + h);
                        openings.add(new MarkedOpening(wallIndex, offset, w, h, bottom, kind, rect));
                        markOrder.add('o');
                        openingCount.set(openings.size());
                        pendingOpeningType.set(OPENING_NONE);
                        runOnUiThread(this::updateControls);
                    });
                }
            )
            .show();
    }

    private EditText metresField(LinearLayout parent, String label, float value) {
        TextView caption = new TextView(this);
        caption.setText(label);
        parent.addView(caption);
        EditText input = new EditText(this);
        input.setInputType(InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        input.setText(String.format(Locale.US, "%.2f", value));
        input.setSelectAllOnFocus(true);
        parent.addView(input);
        return input;
    }

    private static float parseMetres(EditText input, float fallback) {
        try {
            return Float.parseFloat(input.getText().toString().trim().replace(',', '.'));
        } catch (NumberFormatException e) {
            return fallback;
        }
    }

    /**
     * Intersects the camera ray with the vertical plane through wall
     * {@code wallIndex}, which runs from corner {@code wallIndex} to the next
     * corner. The wall plane is derived from the corners the user already
     * placed, so this works even where ARCore has detected no vertical plane.
     */
    private WallHit intersectWall(int wallIndex, float[] origin, float[] direction) {
        int n = corners.size();
        if (n < 2) { // one measured wall (two corners) can take doors, windows and outlets too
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
        int walls = wallCount();
        for (int i = 0; i < walls; i++) {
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
        // Choosing the floor: the candidate under the "+" in green, other
        // horizontal surfaces faint (so the user sees where to aim), and no
        // walls, chairs or doors at all.
        boolean choosingFloor = phase.get() == PHASE_FLOOR;
        int drawn = 0;
        for (Plane plane : planes) {
            if (plane.getTrackingState() != TrackingState.TRACKING || plane.getSubsumedBy() != null) {
                continue;
            }
            // ARCore hands out a new Plane object on every call: compare with
            // equals(), never ==, or the floor and the wall are never matched.
            boolean isHover = plane.equals(hoverPlane);
            boolean isFloor = plane.equals(floorPlane);
            if (drawn >= 10 && !isHover && !isFloor) {
                continue; // the highlighted floor and wall are always drawn
            }
            if (choosingFloor && !isFloor && plane.getType() != Plane.Type.HORIZONTAL_UPWARD_FACING) {
                continue; // walls, doors, chair backs: never the floor, only confusing here
            }
            Float floorY = lockedFloorY;
            if (!choosingFloor && !isFloor && !isHover && floorY != null
                && plane.getType() == Plane.Type.HORIZONTAL_UPWARD_FACING
                && plane.getCenterPose().ty() < floorY + FLOOR_TOLERANCE_M) {
                // More pieces of the same floor, or "floors" under it that AR
                // made up while drifting: outlines that look like rooms but are not.
                // Tables and counters (above the floor) stay.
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
            if (isHover) {
                boolean stable = hoverWallStable();
                lineRenderer.draw(viewProjection, vertexScratch, vertexCount, GLES20.GL_LINE_LOOP, 1f, stable ? 0.9f : 1f, stable ? 0.15f : 1f, 1f, 7f, 6f);
                drawn++;
                continue;
            }
            if (isFloor) {
                // Green: the on-screen instructions call the floor "the green outline".
                if (choosingFloor && floorCandidateHigh) {
                    // Orange: probably a table or a counter (the status line says so).
                    lineRenderer.draw(viewProjection, vertexScratch, vertexCount, GLES20.GL_LINE_LOOP, 1f, 0.55f, 0.1f, 0.95f, 5f, 6f);
                } else if (choosingFloor) {
                    lineRenderer.draw(viewProjection, vertexScratch, vertexCount, GLES20.GL_LINE_LOOP, 0.2f, 0.95f, 0.35f, 0.95f, 5f, 6f);
                } else {
                    // Confirmed: faint. It is only the part of the floor AR has
                    // seen, not the room - the room is the corners.
                    lineRenderer.draw(viewProjection, vertexScratch, vertexCount, GLES20.GL_LINE_LOOP, 0.2f, 0.95f, 0.35f, 0.3f, 2f, 6f);
                }
                drawn++;
                continue;
            }
            lineRenderer.draw(
                viewProjection,
                vertexScratch,
                vertexCount,
                GLES20.GL_LINE_LOOP,
                vertical ? 0.85f : 0.2f,
                vertical ? 0.35f : 0.85f,
                0.95f,
                0.35f,
                2f,
                6f
            );
            drawn++;
        }
        float[] aim = floorAim;
        if (choosingFloor && aim != null && floorPlane != null) {
            float r = floorCandidateHigh ? 1f : 0.2f;
            float g = floorCandidateHigh ? 0.55f : 0.95f;
            float b = floorCandidateHigh ? 0.1f : 0.35f;
            lineRenderer.draw(viewProjection, aim, 1, GLES20.GL_POINTS, r, g, b, 1f, 1f, 30f);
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

        boolean closed = closedOutline && n >= 3;
        if (closed) {
            float[] closing = new float[] {
                vertexScratch[(n - 1) * 3], vertexScratch[(n - 1) * 3 + 1], vertexScratch[(n - 1) * 3 + 2],
                vertexScratch[0], vertexScratch[1], vertexScratch[2],
            };
            lineRenderer.draw(viewProjection, closing, 2, GLES20.GL_LINES, 1f, 0.55f, 0.1f, 1f, 6f, 6f);
        }
        if (n >= 2) {
            lineRenderer.draw(
                viewProjection,
                vertexScratch,
                n,
                GLES20.GL_LINE_STRIP,
                1f,
                1f,
                1f,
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

        // The selected wall: the one under the "+" while marking items.
        int aimed = aimedWall;
        if (phase.get() == PHASE_OPENINGS && aimed >= 0 && aimed < wallCount()) {
            Pose a = corners.get(aimed).anchor.getPose();
            Pose b = corners.get((aimed + 1) % n).anchor.getPose();
            float wallLength = (float) Math.hypot(b.tx() - a.tx(), b.tz() - a.tz());
            float base = lockedFloorY != null ? lockedFloorY : a.ty();
            float[] wallRect = buildOpeningRect(aimed, 0f, wallLength, base, base + guideHeight);
            lineRenderer.draw(viewProjection, wallRect, 4, GLES20.GL_LINE_LOOP, 0.2f, 0.85f, 1f, 1f, 7f, 6f);
        }

        // The door/window frame following the "+" from its first corner.
        if (previewValid) {
            lineRenderer.draw(viewProjection, previewRect, 4, GLES20.GL_LINE_LOOP, 1f, 1f, 1f, 1f, 5f, 6f);
        }

        float base = lockedFloorY != null ? lockedFloorY : 0f;

        // Where the next corner would land: a dot on the floor, a line down
        // from what the "+" is on, and a line from the last corner.
        FloorPoint preview = aimPreview;
        if (preview != null && phase.get() == PHASE_CORNERS && hiddenStep == 0 && !closedOutline) {
            boolean low = AIM_LOW_SURFACE.equals(preview.kind);
            float r = low ? 1f : 0.2f;
            float g = low ? 0.45f : 0.9f;
            float b = low ? 0.1f : 1f;
            lineRenderer.draw(viewProjection, new float[] { preview.x, base, preview.z }, 1, GLES20.GL_POINTS, r, g, b, 1f, 1f, 26f);
            if (preview.aimY - base > 0.05f) {
                lineRenderer.draw(viewProjection, new float[] { preview.x, preview.aimY, preview.z, preview.x, base, preview.z }, 2, GLES20.GL_LINES, r, g, b, 1f, 4f, 6f);
            }
            if (n >= 1) {
                Pose last = corners.get(n - 1).anchor.getPose();
                lineRenderer.draw(viewProjection, new float[] { last.tx(), last.ty(), last.tz(), preview.x, base, preview.z }, 2, GLES20.GL_LINES, 1f, 1f, 1f, 0.6f, 3f, 6f);
            }
        }

        for (PlacedCorner corner : corners) {
            if (corner.computed) {
                Pose pose = corner.anchor.getPose();
                lineRenderer.draw(viewProjection, new float[] { pose.tx(), pose.ty(), pose.tz() }, 1, GLES20.GL_POINTS, 1f, 0.55f, 0.1f, 1f, 1f, 30f);
            }
        }
        float[] proposed = proposedCorner;
        if (proposed != null) {
            lineRenderer.draw(viewProjection, new float[] { proposed[0], base, proposed[1] }, 1, GLES20.GL_POINTS, 0.8f, 0.2f, 0.8f, 1f, 1f, 34f);
            WallLine w1 = hiddenWall1;
            WallLine w2 = hiddenWall2;
            if (w1 != null && w2 != null) {
                float[] guides = new float[] {
                    w1.px, base, w1.pz, proposed[0], base, proposed[1],
                    w2.px, base, w2.pz, proposed[0], base, proposed[1],
                };
                lineRenderer.draw(viewProjection, guides, 4, GLES20.GL_LINES, 0.8f, 0.2f, 0.8f, 1f, 4f, 6f);
            }
        }
        int tapped = fallbackWallPoints.size();
        if (tapped > 0) {
            float[] marks = new float[tapped * 3];
            for (int i = 0; i < tapped; i++) {
                float[] point = fallbackWallPoints.get(i);
                marks[i * 3] = point[0];
                marks[i * 3 + 1] = base;
                marks[i * 3 + 2] = point[1];
            }
            lineRenderer.draw(viewProjection, marks, tapped, GLES20.GL_POINTS, 1f, 0.3f, 1f, 1f, 1f, 22f);
        }

        if (pendingOpeningTap != null && n >= 2) {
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
        outcome.openingBottoms = new float[count];
        outcome.openingTypes = new String[count];
        for (int i = 0; i < count; i++) {
            MarkedOpening opening = openings.get(i);
            outcome.openingWalls[i] = opening.wallIndex;
            outcome.openingOffsets[i] = opening.offsetM;
            outcome.openingWidths[i] = opening.widthM;
            outcome.openingHeights[i] = opening.heightM;
            outcome.openingBottoms[i] = opening.bottomM;
            outcome.openingTypes[i] = opening.type;
        }

        outcome.closed = closedOutline && n >= 3;
        outcome.squareRequested = squareRequested && outcome.closed;
        outcome.computed = new boolean[n];
        for (int i = 0; i < n; i++) {
            outcome.computed[i] = corners.get(i).computed;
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
    /**
     * The room height. The client's rule: 2.80 m by default, shown as a
     * default and never reported as measured. What ARCore saw of a wall is
     * mentioned for reference only.
     */
    private void promptWallHeightAndFinish(Outcome outcome) {
        if (isFinishing()) {
            return;
        }
        final float suggested = requestedWallHeightM != null ? requestedWallHeightM : DEFAULT_WALL_HEIGHT_M;

        EditText input = new EditText(this);
        input.setInputType(InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        input.setText(String.format(Locale.US, "%.2f", suggested));
        input.setSelectAllOnFocus(true);
        input.setPadding(dp(20), dp(12), dp(20), dp(12));

        String message = String.format(Locale.US, "%.2f m is the default room height - it is NOT measured. Change it if the ceiling is different.", suggested);
        if (outcome.measuredWallHeightM != null) {
            message += String.format(Locale.US, "\n\n(ARCore saw a wall up to %.2f m - walls are often detected only partly.)", outcome.measuredWallHeightM);
        }

        new AlertDialog.Builder(this)
            .setTitle("Room height")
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
                        // Fall back to the default.
                    }
                    if (height < 1.0f || height > 8.0f) {
                        height = suggested;
                    }
                    outcome.heightSource = Math.abs(height - suggested) < 0.005f ? "default" : "entered";
                    deliverResult(outcome, height, METHOD_MANUAL);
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
        data.putExtra(EXTRA_OUT_OPENING_BOTTOM, outcome.openingBottoms);
        data.putExtra(EXTRA_OUT_POINT_WALL, outcome.pointWalls);
        data.putExtra(EXTRA_OUT_POINT_OFFSET, outcome.pointOffsets);
        data.putExtra(EXTRA_OUT_POINT_HEIGHT, outcome.pointHeights);
        data.putExtra(EXTRA_OUT_POINT_TYPE, outcome.pointTypes);
        data.putExtra(EXTRA_OUT_CLOSED, outcome.closed);
        data.putExtra(EXTRA_OUT_CORNER_COMPUTED, outcome.computed);
        data.putExtra(EXTRA_OUT_SQUARE, outcome.squareRequested);
        data.putExtra(EXTRA_OUT_HEIGHT_SOURCE, outcome.heightSource);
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
        /** True when the corner was calculated from two walls (hidden corner), not seen. */
        final boolean computed;

        PlacedCorner(Anchor anchor, boolean extrapolated) {
            this(anchor, extrapolated, false);
        }

        PlacedCorner(Anchor anchor, boolean extrapolated, boolean computed) {
            this.anchor = anchor;
            this.extrapolated = extrapolated;
            this.computed = computed;
        }
    }

    /** A wall as a line on the floor: a point on it and its horizontal direction. */
    private static final class WallLine {

        final float px;
        final float pz;
        final float dx;
        final float dz;
        /** How high the detected wall surface reaches above the floor (NaN when unknown). */
        final float topAboveFloor;
        final String source;

        WallLine(float px, float pz, float dx, float dz, float topAboveFloor, String source) {
            float length = (float) Math.hypot(dx, dz);
            this.px = px;
            this.pz = pz;
            this.dx = length > 0 ? dx / length : 1f;
            this.dz = length > 0 ? dz / length : 0f;
            this.topAboveFloor = topAboveFloor;
            this.source = source;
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
        /** What the "+" was on: one of the AIM_* values. */
        final String kind;
        /** Height of the aimed point itself, before it was dropped to the floor. */
        final float aimY;

        FloorPoint(float x, float y, float z, HitResult hit, boolean extrapolated) {
            this(x, y, z, hit, extrapolated, extrapolated ? AIM_EXTENDED : AIM_FLOOR, y);
        }

        FloorPoint(float x, float y, float z, HitResult hit, boolean extrapolated, String kind, float aimY) {
            this.x = x;
            this.y = y;
            this.z = z;
            this.hit = hit;
            this.extrapolated = extrapolated;
            this.kind = kind;
            this.aimY = aimY;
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
        /** Bottom edge above the floor. */
        final float bottomM;
        final String type;
        final float[] rect;

        MarkedOpening(int wallIndex, float offsetM, float widthM, float heightM, float bottomM, String type, float[] rect) {
            this.wallIndex = wallIndex;
            this.offsetM = offsetM;
            this.widthM = widthM;
            this.heightM = heightM;
            this.bottomM = bottomM;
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
        float[] openingBottoms = new float[0];
        String[] openingTypes = new String[0];
        int[] pointWalls = new int[0];
        float[] pointOffsets = new float[0];
        float[] pointHeights = new float[0];
        String[] pointTypes = new String[0];
        boolean closed = true;
        boolean squareRequested;
        boolean[] computed = new boolean[0];
        String heightSource = "default";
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
