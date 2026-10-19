package com.simpleai.arroomscanner;

import android.opengl.GLES20;
import java.nio.FloatBuffer;

/**
 * Draws flat-coloured points, lines and line loops in the ARCore world frame.
 *
 * Everything the scanner overlays - detected plane outlines, the floor polygon
 * the user is building, the corner markers, the wall-height guides and the
 * marked openings - is geometry in world metres pushed through the camera's
 * view-projection matrix, so what the user sees on screen is literally the
 * geometry that gets returned to JavaScript.
 */
final class LineRenderer {

    private static final String VERTEX_SHADER =
        "uniform mat4 u_ModelViewProjection;\n" +
        "uniform float u_PointSize;\n" +
        "attribute vec4 a_Position;\n" +
        "void main() {\n" +
        "  gl_Position = u_ModelViewProjection * a_Position;\n" +
        "  gl_PointSize = u_PointSize;\n" +
        "}\n";

    private static final String FRAGMENT_SHADER =
        "precision mediump float;\n" +
        "uniform vec4 u_Color;\n" +
        "void main() {\n" +
        "  gl_FragColor = u_Color;\n" +
        "}\n";

    private int program;
    private int positionAttrib;
    private int mvpUniform;
    private int colorUniform;
    private int pointSizeUniform;

    private FloatBuffer vertices = GlUtil.newFloatBuffer(3 * 256);

    void createOnGlThread() {
        program = GlUtil.buildProgram(VERTEX_SHADER, FRAGMENT_SHADER);
        positionAttrib = GLES20.glGetAttribLocation(program, "a_Position");
        mvpUniform = GLES20.glGetUniformLocation(program, "u_ModelViewProjection");
        colorUniform = GLES20.glGetUniformLocation(program, "u_Color");
        pointSizeUniform = GLES20.glGetUniformLocation(program, "u_PointSize");
    }

    /**
     * @param xyz          vertex positions, 3 floats per vertex, in world metres
     * @param vertexCount  how many vertices of {@code xyz} to use
     * @param mode         a GLES primitive mode (GL_POINTS, GL_LINES, GL_LINE_STRIP, GL_LINE_LOOP)
     */
    void draw(
        float[] mvp,
        float[] xyz,
        int vertexCount,
        int mode,
        float red,
        float green,
        float blue,
        float alpha,
        float lineWidth,
        float pointSize
    ) {
        if (vertexCount <= 0) {
            return;
        }
        ensureCapacity(vertexCount * 3);

        vertices.position(0);
        vertices.put(xyz, 0, vertexCount * 3);
        vertices.position(0);

        GLES20.glUseProgram(program);
        GLES20.glUniformMatrix4fv(mvpUniform, 1, false, mvp, 0);
        GLES20.glUniform4f(colorUniform, red, green, blue, alpha);
        GLES20.glUniform1f(pointSizeUniform, pointSize);
        GLES20.glLineWidth(lineWidth);

        GLES20.glEnableVertexAttribArray(positionAttrib);
        GLES20.glVertexAttribPointer(positionAttrib, 3, GLES20.GL_FLOAT, false, 0, vertices);
        GLES20.glDrawArrays(mode, 0, vertexCount);
        GLES20.glDisableVertexAttribArray(positionAttrib);

        GLES20.glLineWidth(1f);
        GlUtil.checkGlError("LineRenderer.draw");
    }

    private void ensureCapacity(int floatCount) {
        if (vertices.capacity() < floatCount) {
            int target = vertices.capacity();
            while (target < floatCount) {
                target *= 2;
            }
            vertices = GlUtil.newFloatBuffer(target);
        }
    }
}
