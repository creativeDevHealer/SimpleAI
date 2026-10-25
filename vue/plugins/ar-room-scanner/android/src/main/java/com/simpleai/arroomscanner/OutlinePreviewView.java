package com.simpleai.arroomscanner;

import android.content.Context;
import android.graphics.Canvas;
import android.graphics.Color;
import android.graphics.DashPathEffect;
import android.graphics.Paint;
import android.view.View;
import java.util.Locale;

/**
 * A top view of the walls measured so far, for the confirmation dialogs:
 * "Finish walls" (shape and wall lengths), "Close outline" (the closing
 * segment, drawn dashed because it is completed, not measured) and "Hidden
 * corner" (the calculated corner and the wall extensions that produce it).
 *
 * Coordinates are the floor plane in metres (x right, z down), the same way
 * the drawing shows a plan.
 */
final class OutlinePreviewView extends View {

    private final float[] xs;
    private final float[] zs;
    private final boolean[] computed;
    private final boolean showClosing;
    /** The corner being proposed (hidden corner), or null. */
    private final float[] proposed;
    /** Wall extensions leading to the proposed corner: {x1, z1, x2, z2} each. */
    private final float[][] extensions;

    private final Paint wallPaint = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final Paint closingPaint = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final Paint extensionPaint = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final Paint cornerPaint = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final Paint computedPaint = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final Paint proposedPaint = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final Paint labelPaint = new Paint(Paint.ANTI_ALIAS_FLAG);

    OutlinePreviewView(
        Context context,
        float[] xs,
        float[] zs,
        boolean[] computed,
        boolean showClosing,
        float[] proposed,
        float[][] extensions
    ) {
        super(context);
        this.xs = xs;
        this.zs = zs;
        this.computed = computed;
        this.showClosing = showClosing;
        this.proposed = proposed;
        this.extensions = extensions;

        float density = context.getResources().getDisplayMetrics().density;
        wallPaint.setColor(Color.rgb(34, 160, 80));
        wallPaint.setStrokeWidth(4 * density);
        wallPaint.setStyle(Paint.Style.STROKE);
        closingPaint.setColor(Color.rgb(230, 140, 20));
        closingPaint.setStrokeWidth(3 * density);
        closingPaint.setStyle(Paint.Style.STROKE);
        closingPaint.setPathEffect(new DashPathEffect(new float[] { 10 * density, 7 * density }, 0));
        extensionPaint.setColor(Color.rgb(150, 150, 150));
        extensionPaint.setStrokeWidth(2 * density);
        extensionPaint.setStyle(Paint.Style.STROKE);
        extensionPaint.setPathEffect(new DashPathEffect(new float[] { 6 * density, 6 * density }, 0));
        cornerPaint.setColor(Color.rgb(40, 40, 40));
        computedPaint.setColor(Color.rgb(230, 140, 20));
        computedPaint.setStyle(Paint.Style.STROKE);
        computedPaint.setStrokeWidth(3 * density);
        proposedPaint.setColor(Color.rgb(200, 40, 200));
        labelPaint.setColor(Color.rgb(60, 60, 60));
        labelPaint.setTextSize(11 * density);
        labelPaint.setTextAlign(Paint.Align.CENTER);
        setMinimumHeight(Math.round(220 * density));
    }

    @Override
    protected void onMeasure(int widthMeasureSpec, int heightMeasureSpec) {
        int width = MeasureSpec.getSize(widthMeasureSpec);
        int height = Math.round(220 * getResources().getDisplayMetrics().density);
        setMeasuredDimension(width, height);
    }

    @Override
    protected void onDraw(Canvas canvas) {
        int n = xs.length;
        float minX = Float.MAX_VALUE, minZ = Float.MAX_VALUE, maxX = -Float.MAX_VALUE, maxZ = -Float.MAX_VALUE;
        for (int i = 0; i < n; i++) {
            minX = Math.min(minX, xs[i]);
            maxX = Math.max(maxX, xs[i]);
            minZ = Math.min(minZ, zs[i]);
            maxZ = Math.max(maxZ, zs[i]);
        }
        if (proposed != null) {
            minX = Math.min(minX, proposed[0]);
            maxX = Math.max(maxX, proposed[0]);
            minZ = Math.min(minZ, proposed[1]);
            maxZ = Math.max(maxZ, proposed[1]);
        }
        if (extensions != null) {
            for (float[] e : extensions) {
                minX = Math.min(minX, Math.min(e[0], e[2]));
                maxX = Math.max(maxX, Math.max(e[0], e[2]));
                minZ = Math.min(minZ, Math.min(e[1], e[3]));
                maxZ = Math.max(maxZ, Math.max(e[1], e[3]));
            }
        }
        if (minX == Float.MAX_VALUE) {
            return;
        }
        float pad = 28 * getResources().getDisplayMetrics().density;
        float spanX = Math.max(0.5f, maxX - minX);
        float spanZ = Math.max(0.5f, maxZ - minZ);
        float scale = Math.min((getWidth() - 2 * pad) / spanX, (getHeight() - 2 * pad) / spanZ);
        float offX = (getWidth() - spanX * scale) / 2f - minX * scale;
        float offZ = (getHeight() - spanZ * scale) / 2f - minZ * scale;

        if (extensions != null) {
            for (float[] e : extensions) {
                canvas.drawLine(e[0] * scale + offX, e[1] * scale + offZ, e[2] * scale + offX, e[3] * scale + offZ, extensionPaint);
            }
        }

        for (int i = 0; i + 1 < n; i++) {
            drawWall(canvas, i, i + 1, scale, offX, offZ, wallPaint);
        }
        if (showClosing && n >= 3) {
            drawWall(canvas, n - 1, 0, scale, offX, offZ, closingPaint);
        }

        float r = 4.5f * getResources().getDisplayMetrics().density;
        for (int i = 0; i < n; i++) {
            float cx = xs[i] * scale + offX;
            float cz = zs[i] * scale + offZ;
            canvas.drawCircle(cx, cz, r, cornerPaint);
            if (computed != null && i < computed.length && computed[i]) {
                canvas.drawCircle(cx, cz, r * 2f, computedPaint);
            }
        }
        if (proposed != null) {
            canvas.drawCircle(proposed[0] * scale + offX, proposed[1] * scale + offZ, r * 1.8f, proposedPaint);
        }
    }

    private void drawWall(Canvas canvas, int a, int b, float scale, float offX, float offZ, Paint paint) {
        float x1 = xs[a] * scale + offX;
        float z1 = zs[a] * scale + offZ;
        float x2 = xs[b] * scale + offX;
        float z2 = zs[b] * scale + offZ;
        canvas.drawLine(x1, z1, x2, z2, paint);
        float length = (float) Math.hypot(xs[b] - xs[a], zs[b] - zs[a]);
        canvas.drawText(String.format(Locale.US, "%.2f m", length), (x1 + x2) / 2f, (z1 + z2) / 2f - 6, labelPaint);
    }
}
