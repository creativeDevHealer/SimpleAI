package com.simpleai.arroomscanner;

import android.opengl.GLES11Ext;
import android.opengl.GLES20;
import com.google.ar.core.Coordinates2d;
import com.google.ar.core.Frame;
import java.nio.FloatBuffer;

/**
 * Draws the ARCore camera image into the background of the GL surface.
 *
 * ARCore hands us the camera feed as an OES external texture whose id we
 * supply via {@code Session.setCameraTextureName}. The texture coordinates for
 * the full-screen quad come from {@code Frame.transformCoordinates2d}, which is
 * how ARCore accounts for display rotation and camera aspect.
 */
final class BackgroundRenderer {

    private static final String VERTEX_SHADER =
        "attribute vec2 a_Position;\n" +
        "attribute vec2 a_TexCoord;\n" +
        "varying vec2 v_TexCoord;\n" +
        "void main() {\n" +
        "  gl_Position = vec4(a_Position, 0.0, 1.0);\n" +
        "  v_TexCoord = a_TexCoord;\n" +
        "}\n";

    private static final String FRAGMENT_SHADER =
        "#extension GL_OES_EGL_image_external : require\n" +
        "precision mediump float;\n" +
        "varying vec2 v_TexCoord;\n" +
        "uniform samplerExternalOES u_Texture;\n" +
        "void main() {\n" +
        "  gl_FragColor = texture2D(u_Texture, v_TexCoord);\n" +
        "}\n";

    /** Full-screen quad in normalised device coordinates, as a triangle strip. */
    private static final float[] QUAD_NDC = new float[] { -1f, -1f, +1f, -1f, -1f, +1f, +1f, +1f };

    private final FloatBuffer quadNdc = GlUtil.newFloatBuffer(8);
    private final FloatBuffer quadTexCoords = GlUtil.newFloatBuffer(8);

    private int program;
    private int positionAttrib;
    private int texCoordAttrib;
    private int textureUniform;
    private int textureId = -1;

    void createOnGlThread() {
        quadNdc.put(QUAD_NDC);
        quadNdc.position(0);
        // Seeded with the NDC quad so the first frame has something sane to
        // sample even before transformCoordinates2d() has run.
        quadTexCoords.put(new float[] { 0f, 0f, 1f, 0f, 0f, 1f, 1f, 1f });
        quadTexCoords.position(0);

        int[] textures = new int[1];
        GLES20.glGenTextures(1, textures, 0);
        textureId = textures[0];
        GLES20.glBindTexture(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, textureId);
        GLES20.glTexParameteri(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, GLES20.GL_TEXTURE_WRAP_S, GLES20.GL_CLAMP_TO_EDGE);
        GLES20.glTexParameteri(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, GLES20.GL_TEXTURE_WRAP_T, GLES20.GL_CLAMP_TO_EDGE);
        GLES20.glTexParameteri(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, GLES20.GL_TEXTURE_MIN_FILTER, GLES20.GL_LINEAR);
        GLES20.glTexParameteri(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, GLES20.GL_TEXTURE_MAG_FILTER, GLES20.GL_LINEAR);

        program = GlUtil.buildProgram(VERTEX_SHADER, FRAGMENT_SHADER);
        positionAttrib = GLES20.glGetAttribLocation(program, "a_Position");
        texCoordAttrib = GLES20.glGetAttribLocation(program, "a_TexCoord");
        textureUniform = GLES20.glGetUniformLocation(program, "u_Texture");
    }

    int getTextureId() {
        return textureId;
    }

    void draw(Frame frame) {
        if (frame.hasDisplayGeometryChanged()) {
            quadNdc.position(0);
            quadTexCoords.position(0);
            frame.transformCoordinates2d(
                Coordinates2d.OPENGL_NORMALIZED_DEVICE_COORDINATES,
                quadNdc,
                Coordinates2d.TEXTURE_NORMALIZED,
                quadTexCoords
            );
        }

        // Timestamp 0 means no camera image has arrived yet.
        if (frame.getTimestamp() == 0) {
            return;
        }

        quadNdc.position(0);
        quadTexCoords.position(0);

        GLES20.glDisable(GLES20.GL_DEPTH_TEST);
        GLES20.glDepthMask(false);

        GLES20.glActiveTexture(GLES20.GL_TEXTURE0);
        GLES20.glBindTexture(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, textureId);
        GLES20.glUseProgram(program);
        GLES20.glUniform1i(textureUniform, 0);

        GLES20.glVertexAttribPointer(positionAttrib, 2, GLES20.GL_FLOAT, false, 0, quadNdc);
        GLES20.glVertexAttribPointer(texCoordAttrib, 2, GLES20.GL_FLOAT, false, 0, quadTexCoords);
        GLES20.glEnableVertexAttribArray(positionAttrib);
        GLES20.glEnableVertexAttribArray(texCoordAttrib);

        GLES20.glDrawArrays(GLES20.GL_TRIANGLE_STRIP, 0, 4);

        GLES20.glDisableVertexAttribArray(positionAttrib);
        GLES20.glDisableVertexAttribArray(texCoordAttrib);

        GLES20.glDepthMask(true);
        GLES20.glEnable(GLES20.GL_DEPTH_TEST);

        GlUtil.checkGlError("BackgroundRenderer.draw");
    }
}
