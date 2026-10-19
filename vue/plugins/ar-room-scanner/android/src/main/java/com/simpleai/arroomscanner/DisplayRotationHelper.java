package com.simpleai.arroomscanner;

import android.content.Context;
import android.hardware.display.DisplayManager;
import android.view.Display;
import android.view.WindowManager;
import com.google.ar.core.Session;

/**
 * Keeps the ARCore session's display geometry in sync with the GL surface.
 *
 * Without this, ARCore's projection matrix and hit-test ray would be computed
 * for the wrong orientation/aspect and every measurement would be skewed.
 */
final class DisplayRotationHelper implements DisplayManager.DisplayListener {

    private final DisplayManager displayManager;
    private final Display display;

    private boolean viewportChanged;
    private int viewportWidth;
    private int viewportHeight;

    @SuppressWarnings("deprecation")
    DisplayRotationHelper(Context context) {
        displayManager = (DisplayManager) context.getSystemService(Context.DISPLAY_SERVICE);
        WindowManager windowManager = (WindowManager) context.getSystemService(Context.WINDOW_SERVICE);
        display = windowManager.getDefaultDisplay();
    }

    void onResume() {
        displayManager.registerDisplayListener(this, null);
    }

    void onPause() {
        displayManager.unregisterDisplayListener(this);
    }

    void onSurfaceChanged(int width, int height) {
        viewportWidth = width;
        viewportHeight = height;
        viewportChanged = true;
    }

    void updateSessionIfNeeded(Session session) {
        if (viewportChanged) {
            session.setDisplayGeometry(display.getRotation(), viewportWidth, viewportHeight);
            viewportChanged = false;
        }
    }

    int getViewportWidth() {
        return viewportWidth;
    }

    int getViewportHeight() {
        return viewportHeight;
    }

    @Override
    public void onDisplayAdded(int displayId) {}

    @Override
    public void onDisplayRemoved(int displayId) {}

    @Override
    public void onDisplayChanged(int displayId) {
        viewportChanged = true;
    }
}
