package com.simpleai.arroomscanner;

import android.opengl.Matrix;

/**
 * Plain geometry used by the scanner. No ARCore types in here on purpose, so
 * the maths stays testable and obvious.
 *
 * All coordinates are metres in the ARCore world frame, which is right-handed
 * with +Y up (gravity-aligned), so the floor plan lives in (x, z).
 */
final class RoomGeometry {

    private RoomGeometry() {}

    /** Signed floor area via the shoelace formula. Sign follows the tap winding. */
    static double signedArea(float[] xs, float[] zs, int n) {
        double sum = 0;
        for (int i = 0; i < n; i++) {
            int j = (i + 1) % n;
            sum += (double) xs[i] * zs[j] - (double) xs[j] * zs[i];
        }
        return sum / 2.0;
    }

    static double area(float[] xs, float[] zs, int n) {
        return Math.abs(signedArea(xs, zs, n));
    }

    static double perimeter(float[] xs, float[] zs, int n) {
        double sum = 0;
        for (int i = 0; i < n; i++) {
            int j = (i + 1) % n;
            sum += Math.hypot(xs[j] - xs[i], zs[j] - zs[i]);
        }
        return sum;
    }

    /**
     * True when no two non-adjacent edges of the closed polygon cross. A room
     * outline that fails this is a bow-tie: the user tapped the corners out of
     * order, and the area is meaningless. We report it through the confidence
     * score rather than silently "fixing" it.
     */
    static boolean isSimple(float[] xs, float[] zs, int n) {
        if (n < 4) {
            return true;
        }
        for (int i = 0; i < n; i++) {
            int i2 = (i + 1) % n;
            for (int j = i + 1; j < n; j++) {
                int j2 = (j + 1) % n;
                // Skip edges that share a vertex.
                if (i == j || i2 == j || i == j2) {
                    continue;
                }
                if (segmentsIntersect(xs[i], zs[i], xs[i2], zs[i2], xs[j], zs[j], xs[j2], zs[j2])) {
                    return false;
                }
            }
        }
        return true;
    }

    private static boolean segmentsIntersect(
        float ax,
        float ay,
        float bx,
        float by,
        float cx,
        float cy,
        float dx,
        float dy
    ) {
        double d1 = cross(cx, cy, dx, dy, ax, ay);
        double d2 = cross(cx, cy, dx, dy, bx, by);
        double d3 = cross(ax, ay, bx, by, cx, cy);
        double d4 = cross(ax, ay, bx, by, dx, dy);
        return ((d1 > 0 && d2 < 0) || (d1 < 0 && d2 > 0)) && ((d3 > 0 && d4 < 0) || (d3 < 0 && d4 > 0));
    }

    private static double cross(double ax, double ay, double bx, double by, double px, double py) {
        return (bx - ax) * (py - ay) - (by - ay) * (px - ax);
    }

    /** Shortest distance from (px, pz) to the segment (ax, az)-(bx, bz), in metres. */
    static double distanceToSegment(double px, double pz, double ax, double az, double bx, double bz) {
        double dx = bx - ax;
        double dz = bz - az;
        double lengthSquared = dx * dx + dz * dz;
        if (lengthSquared < 1e-9) {
            return Math.hypot(px - ax, pz - az);
        }
        double t = ((px - ax) * dx + (pz - az) * dz) / lengthSquared;
        t = Math.max(0, Math.min(1, t));
        return Math.hypot(px - (ax + t * dx), pz - (az + t * dz));
    }

    /**
     * Turns a screen tap into a ray in the ARCore world frame by unprojecting
     * the near and far clip-space points through the inverse of the camera's
     * view-projection matrix.
     *
     * @param viewProjection  projection * view, as supplied by ARCore's Camera
     * @param outOrigin       3 floats, filled with the ray origin
     * @param outDirection    3 floats, filled with the normalised direction
     * @return false when the matrix cannot be inverted (degenerate camera)
     */
    static boolean screenPointToRay(
        float[] viewProjection,
        float screenX,
        float screenY,
        int viewportWidth,
        int viewportHeight,
        float[] outOrigin,
        float[] outDirection
    ) {
        if (viewportWidth <= 0 || viewportHeight <= 0) {
            return false;
        }
        float[] inverse = new float[16];
        if (!Matrix.invertM(inverse, 0, viewProjection, 0)) {
            return false;
        }

        float ndcX = (2f * screenX / viewportWidth) - 1f;
        float ndcY = 1f - (2f * screenY / viewportHeight);

        float[] near = new float[4];
        float[] far = new float[4];
        Matrix.multiplyMV(near, 0, inverse, 0, new float[] { ndcX, ndcY, -1f, 1f }, 0);
        Matrix.multiplyMV(far, 0, inverse, 0, new float[] { ndcX, ndcY, 1f, 1f }, 0);

        if (Math.abs(near[3]) < 1e-6f || Math.abs(far[3]) < 1e-6f) {
            return false;
        }
        for (int i = 0; i < 3; i++) {
            near[i] /= near[3];
            far[i] /= far[3];
        }

        outOrigin[0] = near[0];
        outOrigin[1] = near[1];
        outOrigin[2] = near[2];

        float dx = far[0] - near[0];
        float dy = far[1] - near[1];
        float dz = far[2] - near[2];
        float length = (float) Math.sqrt(dx * dx + dy * dy + dz * dz);
        if (length < 1e-6f) {
            return false;
        }
        outDirection[0] = dx / length;
        outDirection[1] = dy / length;
        outDirection[2] = dz / length;
        return true;
    }

    /**
     * Intersects a ray with an infinite plane.
     *
     * @return the ray parameter t in metres, or -1 when the ray is parallel to
     *     the plane or the intersection is behind the camera
     */
    static float rayPlaneDistance(
        float[] origin,
        float[] direction,
        float[] planePoint,
        float[] planeNormal
    ) {
        float denominator =
            direction[0] * planeNormal[0] + direction[1] * planeNormal[1] + direction[2] * planeNormal[2];
        if (Math.abs(denominator) < 1e-5f) {
            return -1f;
        }
        float numerator =
            (planePoint[0] - origin[0]) * planeNormal[0] +
            (planePoint[1] - origin[1]) * planeNormal[1] +
            (planePoint[2] - origin[2]) * planeNormal[2];
        float t = numerator / denominator;
        return t > 0f ? t : -1f;
    }

    static void pointOnRay(float[] origin, float[] direction, float t, float[] out) {
        out[0] = origin[0] + direction[0] * t;
        out[1] = origin[1] + direction[1] * t;
        out[2] = origin[2] + direction[2] * t;
    }
}
