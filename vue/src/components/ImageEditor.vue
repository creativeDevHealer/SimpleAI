<template>
    <div class="image-editor-page">
        <div class="editor-content">
            <!-- Canvas -->
            <div class="canvas-container" ref="canvasContainer">
                <canvas ref="fabricCanvas" id="fabricCanvas"></canvas>
            </div>

            <!-- Image comparison - for testing quality -->
            <!-- <div class="image-comparison">
                <h4>תמונה מקורית (להשוואה):</h4>
                <img :src="imageUrl" alt="Original" style="max-width: 100%; height: auto;" />
            </div> -->

            <!-- Toolbar -->
            <div class="editor-toolbar">
                <div class="toolbar-section">
                    <h3 class="toolbar-title">{{ $t('imageEditor.drawMode') }}</h3>

                    <!-- Edit Type Selector: קישקוש / כתיבה -->
                    <ModeSelector v-model="editType" :options="editTypeOptions" :label="t('imageEditor.editType')" />

                    <!-- Mode Selector: עריכה / הזזה -->
                    <ModeSelector v-model="isDrawMode" :options="activeDrawModeOptions"
                        :label="$t('imageEditor.workMode')" />

                    <!-- בקרת ציור -->
                    <template v-if="editType === 'draw'">
                        <div class="draw-controls-row">
                            <div class="control-group flex-1">
                                <ColorPicker v-model="drawingColor" :label="$t('imageEditor.color')" />
                            </div>
                            <div class="control-group flex-3">
                                <label class="control-label">{{ $t('imageEditor.brushSize') }}: {{ brushSize
                                }}px</label>
                                <v-slider v-model="brushSize" :min="1" :max="50" :step="1" hide-details
                                    color="primary" />
                            </div>
                        </div>
                        <div class="clear-section">
                            <v-btn color="error" variant="outlined" @click="clearDrawing" size="large" block>
                                <v-icon start>mdi-delete-sweep</v-icon>
                                {{ $t('imageEditor.clearAll') }}
                            </v-btn>
                        </div>
                    </template>

                    <!-- בקרת כתיבה -->
                    <template v-if="editType === 'text'">
                        <div class="quick-text-buttons" v-if="Object.keys(quickTexts).length">
                            <v-btn v-for="(text, key) in quickTexts" :key="key" variant="outlined" size="small"
                                @click="addQuickText(text)" class="quick-text-btn">
                                {{ text }}
                            </v-btn>
                        </div>
                        <v-text-field v-model="textToAdd" :label="$t('imageEditor.enterText')" variant="outlined"
                            density="comfortable" hide-details class="mb-3" />
                        <div class="text-controls-row">
                            <div class="control-group flex-1">
                                <ColorPicker v-model="textColor" :label="$t('imageEditor.textColor')" />
                            </div>
                            <div class="control-group flex-3">
                                <label class="control-label">{{ $t('imageEditor.fontSize') }}: {{ fontSize }}px</label>
                                <v-slider v-model="fontSize" :min="12" :max="100" :step="2" hide-details
                                    color="primary" />
                            </div>
                        </div>
                        <div class="text-action-buttons">
                            <v-btn color="primary" @click="addTextToCanvas" :disabled="!textToAdd" size="large"
                                variant="elevated" block class="mb-2">
                                <v-icon start size="24">mdi-text-box-plus</v-icon>
                                {{ $t('imageEditor.addTextButton') }}
                            </v-btn>
                            <v-btn color="error" @click="deleteSelectedText" :disabled="!hasSelectedObject" size="large"
                                variant="tonal" block>
                                <v-icon start size="24">mdi-delete</v-icon>
                                {{ $t('imageEditor.deleteText') }}
                            </v-btn>
                        </div>
                    </template>

                    <!-- בקרת חץ / מסגרת -->
                    <template v-if="editType === 'arrow' || editType === 'rect'">
                        <p class="shape-hint">
                            {{ editType === 'arrow' ? $t('imageEditor.arrowHint') : $t('imageEditor.rectHint') }}
                        </p>
                        <div class="draw-controls-row">
                            <div class="control-group flex-1">
                                <ColorPicker v-model="shapeColor" :label="$t('imageEditor.shapeColor')" />
                            </div>
                            <div class="control-group flex-3">
                                <label class="control-label">{{ $t('imageEditor.strokeWidth') }}: {{ shapeStrokeWidth
                                }}px</label>
                                <v-slider v-model="shapeStrokeWidth" :min="1" :max="20" :step="1" hide-details
                                    color="primary" />
                            </div>
                        </div>
                        <div class="text-action-buttons">
                            <v-btn color="error" @click="deleteSelectedShape" :disabled="!hasSelectedObject"
                                size="large" variant="tonal" block>
                                <v-icon start size="24">mdi-delete</v-icon>
                                {{ $t('imageEditor.deleteShape') }}
                            </v-btn>
                        </div>
                    </template>
                </div>

                <!-- Action Buttons -->
                <div class="action-buttons-row">
                    <ActionButton :label="$t('imageEditor.cancel')" icon="mdi-close" color="error" variant="tonal"
                        custom-class="action-btn" @click="handleCancel" />
                    <ActionButton :label="$t('imageEditor.save')" icon="mdi-check" color="success" variant="elevated"
                        custom-class="action-btn" @click="handleSave" />
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, shallowRef, watch, nextTick, onMounted, onBeforeUnmount, inject, computed } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import * as fabricModule from 'fabric'
import ModeSelector from '@/components/common/ModeSelector.vue'
import ActionButton from '@/components/common/ActionButton.vue'
import ColorPicker from '@/components/common/ColorPicker.vue'
import { useSnackbar } from '@/composables/useSnackbar'

const { t } = useI18n()
const router = useRouter()
const route = useRoute()
const setBackButton = inject('setBackButton', null)
const { showSnackbar } = useSnackbar()

// Quick text options
const quickTexts = ref({
    // arrow: '→',
    // number1: '①',
    // number2: '②',
    // number3: '③',
    // attention: '⚠️ שים לב!',
    // fix: '🔧 לתיקון'
})

// Handle both web and app builds
const fabric = fabricModule.fabric || fabricModule
const Canvas = fabric.Canvas
const Image = fabric.Image
const Text = fabric.Text
const PencilBrush = fabric.PencilBrush
const Line = fabric.Line
const Rect = fabric.Rect
const Triangle = fabric.Triangle
const Group = fabric.Group

import * as imageEditorStore from '@/stores/imageEditorStore'

// Get data from route
// Image is stored in imageEditorStore (in-memory) - no sessionStorage size limits
const imageUrl = ref(imageEditorStore.getImageToEdit() || route.query.imageUrl || '')
const mode = ref(route.query.mode || 'draw')
const imageIndex = ref(parseInt(route.query.index) || 0)
const imageUuid = ref(route.query.imageUuid || '')

// Refs
const fabricCanvas = ref(null)
const canvasContainer = ref(null)
const canvas = shallowRef(null)
const currentZoom = ref(1)

// State
const drawingColor = ref('#ff0000')
const brushSize = ref(5)
const textToAdd = ref('')
const textColor = ref('#000000')
const fontSize = ref(24)
const hasSelectedObject = ref(false)
const isPanning = ref(false)
const lastPosX = ref(0)
const lastPosY = ref(0)
const isDrawMode = ref(true) // true = draw/text mode, false = pan mode
const editType = ref('draw') // 'draw' | 'text' | 'arrow' | 'rect'
const shapeColor = ref('#ff0000')
const shapeStrokeWidth = ref(3)
const isDrawingShape = ref(false)
const shapeStartX = ref(0)
const shapeStartY = ref(0)
const currentShapePreview = ref(null)

// Mode selector options
const editTypeOptions = computed(() => [
    { value: 'draw', label: t('issue.add.draw', 'קישקוש'), icon: 'mdi-draw' },
    { value: 'text', label: t('issue.add.addText', 'כתיבה'), icon: 'mdi-format-text' },
    { value: 'arrow', label: t('imageEditor.arrow', 'חץ'), icon: 'mdi-arrow-top-right' },
    { value: 'rect', label: t('imageEditor.rectangle', 'מסגרת'), icon: 'mdi-rectangle-outline' }
])

const editTypeIcons = { draw: 'mdi-pencil', text: 'mdi-text', arrow: 'mdi-arrow-top-right', rect: 'mdi-rectangle-outline' }
const activeDrawModeOptions = computed(() => [
    { value: true, label: t('imageEditor.editMode'), icon: editTypeIcons[editType.value] || 'mdi-pencil' },
    { value: false, label: t('imageEditor.pan'), icon: 'mdi-hand-back-right' }
])

// Legacy aliases kept for compatibility
const drawModeOptions = activeDrawModeOptions
const textModeOptions = activeDrawModeOptions
const hitAreaFill = 'rgba(0, 0, 0, 0.01)'

const waitForStableLayout = () => {
    return new Promise((resolve) => {
        requestAnimationFrame(() => {
            requestAnimationFrame(resolve)
        })
    })
}

// Methods
const initCanvas = async () => {
    await nextTick()
    await waitForStableLayout()

    const canvasElement = fabricCanvas.value
    if (!canvasElement || !imageUrl.value) return

    // Dispose previous canvas if any
    if (canvas.value) {
        canvas.value.dispose()
        canvas.value = null
    }

    const loadFabricImage = (url) => {
        return new Promise((resolve, reject) => {
            let settled = false
            const done = (img, err) => {
                if (settled) return
                settled = true
                if (err) reject(err)
                else resolve(img)
            }

            const options = { crossOrigin: 'anonymous' }
            const result = fabric.Image.fromURL(
                url,
                (img) => {
                    if (!img) return done(null, new Error('Failed to load image'))
                    done(img)
                },
                options
            )

            if (result && typeof result.then === 'function') {
                result.then((img) => done(img)).catch((err) => done(null, err))
            }
        })
    }

    let fabricImg
    try {
        fabricImg = await loadFabricImage(imageUrl.value)
    } catch (err) {
        console.error('[ImageEditor] Failed to load image:', err)
        return
    }

    const imgWidth = Math.max(1, fabricImg.width || 1)
    const imgHeight = Math.max(1, fabricImg.height || 1)

    // Measure after layout settles so the canvas uses the final visible width.
    const containerEl = canvasContainer.value
    const containerWidth = Math.max(
        1,
        Math.floor(
            containerEl?.getBoundingClientRect().width ||
            canvasElement.parentElement?.getBoundingClientRect().width ||
            window.innerWidth
        )
    )
    const displayScale = containerWidth / imgWidth


    // Keep the DOM canvas size and the backstore size identical to avoid control drift.
    const displayWidth = Math.max(1, Math.round(imgWidth * displayScale))
    const displayHeight = Math.max(1, Math.round(imgHeight * displayScale))

    // Create canvas at DISPLAY size to avoid scaling issues
    // IMPORTANT: enableRetinaScaling must be false to prevent coordinate mismatch
    // between canvas attribute dimensions and CSS dimensions that breaks control corner detection
    canvas.value = new Canvas(canvasElement, {
        width: displayWidth,
        height: displayHeight,
        backgroundColor: '#f0f0f0',
        preserveObjectStacking: true,
        enableRetinaScaling: false,
        targetFindTolerance: 14
    })

    // Fix: Fabric v5 ignores corner clicks on newly-selected objects because
    // _getActionFromCorner returns "drag" when alreadySelected is false.
    // Override _setupCurrentTransform so that when a corner IS detected,
    // the transform always uses the corner action (scale/resize) instead of drag.
    const origSetupTransform = canvas.value._setupCurrentTransform.bind(canvas.value)
    canvas.value._setupCurrentTransform = function (e, target, alreadySelected) {
        if (target && target.__corner) {
            alreadySelected = true
        }
        return origSetupTransform(e, target, alreadySelected)
    }

    if (canvas.value.wrapperEl) {
        canvas.value.wrapperEl.style.direction = 'ltr'
        canvas.value.wrapperEl.style.width = `${displayWidth}px`
        canvas.value.wrapperEl.style.height = `${displayHeight}px`
    }

    if (canvas.value.upperCanvasEl) {
        canvas.value.upperCanvasEl.style.direction = 'ltr'
        canvas.value.upperCanvasEl.style.width = `${displayWidth}px`
        canvas.value.upperCanvasEl.style.height = `${displayHeight}px`
    }

    if (canvas.value.lowerCanvasEl) {
        canvas.value.lowerCanvasEl.style.direction = 'ltr'
        canvas.value.lowerCanvasEl.style.width = `${displayWidth}px`
        canvas.value.lowerCanvasEl.style.height = `${displayHeight}px`
    }

    if (containerEl) {
        containerEl.style.height = `${displayHeight}px`
        containerEl.style.minHeight = `${displayHeight}px`
        containerEl.style.direction = 'ltr'
    }

    // CRITICAL: Calculate offsets for correct mouse coordinate mapping
    canvas.value.calcOffset()

    // Recalculate offset after layout settles (flex containers may shift canvas position)
    requestAnimationFrame(() => {
        if (canvas.value) {
            canvas.value.calcOffset()
        }
    })

    // Enable zoom and pan
    setupZoomAndPan()

    // Selection state listeners
    canvas.value.on('selection:created', () => {
        hasSelectedObject.value = true
    })
    canvas.value.on('selection:updated', () => {
        hasSelectedObject.value = true
    })
    canvas.value.on('selection:cleared', () => {
        hasSelectedObject.value = false
    })

    // Place image scaled to fit canvas
    fabricImg.set({
        left: 0,
        top: 0,
        scaleX: displayScale,
        scaleY: displayScale,
        // originX: 'left',
        // originY: 'top',
        selectable: false,
        evented: false
    })
    canvas.value.add(fabricImg)

    // Move image to back (support both old and new Fabric.js API)
    if (typeof canvas.value.sendToBack === 'function') {
        canvas.value.sendToBack(fabricImg)
    } else if (typeof canvas.value.sendObjectToBack === 'function') {
        canvas.value.sendObjectToBack(fabricImg)
    } else {
        // Fallback: move to index 0
        canvas.value.moveTo(fabricImg, 0)
    }

    // Mode
    setupDrawingMode() // always start in draw mode (editType default)

    canvas.value.renderAll()
}

const setupDrawingMode = () => {
    if (!canvas.value) return

    canvas.value.isDrawingMode = true

    // יצירת מברשת ציור
    const brush = new PencilBrush(canvas.value)
    brush.color = drawingColor.value
    brush.width = brushSize.value
    canvas.value.freeDrawingBrush = brush
}

const setupZoomAndPan = () => {
    if (!canvas.value || !canvasContainer.value) return

    const containerEl = canvasContainer.value

    // Zoom with mouse wheel (only in pan mode)
    containerEl.addEventListener('wheel', (e) => {
        if (!isDrawMode.value) {
            e.preventDefault()
            const delta = e.deltaY
            let zoom = canvas.value.getZoom()

            // More responsive zoom
            if (delta > 0) {
                zoom *= 0.9
            } else {
                zoom *= 1.1
            }

            // Limit zoom range
            if (zoom > 3) zoom = 3
            if (zoom < 0.5) zoom = 0.5

            // Zoom to point (mouse position)
            const point = new fabric.Point(e.offsetX, e.offsetY)
            canvas.value.zoomToPoint(point, zoom)
            canvas.value.renderAll()
        }
    })

    // Pinch zoom for mobile (only in pan mode)
    let initialDistance = 0
    let initialZoom = 1
    let zoomCenter = { x: 0, y: 0 }

    containerEl.addEventListener('touchstart', (e) => {
        if (!isDrawMode.value && e.touches.length === 2) {
            e.preventDefault()
            const touch1 = e.touches[0]
            const touch2 = e.touches[1]

            // Calculate center point between fingers
            const rect = canvas.value.getElement().getBoundingClientRect()
            zoomCenter.x = ((touch1.clientX + touch2.clientX) / 2) - rect.left
            zoomCenter.y = ((touch1.clientY + touch2.clientY) / 2) - rect.top

            initialDistance = Math.hypot(
                touch2.clientX - touch1.clientX,
                touch2.clientY - touch1.clientY
            )
            initialZoom = canvas.value.getZoom()
        }
    }, { passive: false })

    containerEl.addEventListener('touchmove', (e) => {
        if (!isDrawMode.value && e.touches.length === 2) {
            e.preventDefault()
            const touch1 = e.touches[0]
            const touch2 = e.touches[1]
            const currentDistance = Math.hypot(
                touch2.clientX - touch1.clientX,
                touch2.clientY - touch1.clientY
            )

            let zoom = initialZoom * (currentDistance / initialDistance)

            // Limit zoom range
            if (zoom > 3) zoom = 3
            if (zoom < 0.5) zoom = 0.5

            // Zoom to the center point between fingers
            const point = new fabric.Point(zoomCenter.x, zoomCenter.y)
            canvas.value.zoomToPoint(point, zoom)
            canvas.value.renderAll()
        }
    }, { passive: false })

    // Panning with drag in pan mode - moves the viewport
    let lastClientX = 0
    let lastClientY = 0

    // Helper function to get client coordinates from mouse or touch event
    const getClientCoords = (evt) => {
        if (evt.touches && evt.touches.length > 0) {
            return {
                clientX: evt.touches[0].clientX,
                clientY: evt.touches[0].clientY
            }
        }
        return {
            clientX: evt.clientX,
            clientY: evt.clientY
        }
    }

    canvas.value.on('mouse:down', (opt) => {
        const evt = opt.e

        // Enable panning ONLY in pan mode
        if (!isDrawMode.value && evt.button !== 2) {
            isPanning.value = true
            canvas.value.selection = false
            const coords = getClientCoords(evt)
            lastClientX = coords.clientX
            lastClientY = coords.clientY
            canvas.value.defaultCursor = 'grabbing'
        }

        // Disable object selection in draw mode
        if (isDrawMode.value && canvas.value.isDrawingMode) {
            canvas.value.selection = false
        }

        // Shape drawing (arrow / rect) - start
        if (isDrawMode.value && (editType.value === 'arrow' || editType.value === 'rect')) {
            const activeObject = canvas.value.getActiveObject()

            if (!opt.target && activeObject?._shapeType) {
                canvas.value.discardActiveObject()
                canvas.value.requestRenderAll()
                return
            }

            // Don't start drawing if user clicked on an existing object
            if (opt.target) return

            const pointer = canvas.value.getPointer(evt)
            shapeStartX.value = pointer.x
            shapeStartY.value = pointer.y
            isDrawingShape.value = true

            if (editType.value === 'rect') {
                currentShapePreview.value = new Rect({
                    left: pointer.x,
                    top: pointer.y,
                    width: 0,
                    height: 0,
                    fill: 'transparent',
                    stroke: shapeColor.value,
                    strokeWidth: shapeStrokeWidth.value,
                    selectable: false,
                    evented: false
                })
                canvas.value.add(currentShapePreview.value)
            } else if (editType.value === 'arrow') {
                currentShapePreview.value = new Line(
                    [pointer.x, pointer.y, pointer.x, pointer.y],
                    {
                        stroke: shapeColor.value,
                        strokeWidth: shapeStrokeWidth.value,
                        selectable: false,
                        evented: false
                    }
                )
                canvas.value.add(currentShapePreview.value)
            }
        }
    })

    canvas.value.on('mouse:move', (opt) => {
        if (isPanning.value) {
            const evt = opt.e
            const coords = getClientCoords(evt)
            const vpt = canvas.value.viewportTransform
            vpt[4] += coords.clientX - lastClientX
            vpt[5] += coords.clientY - lastClientY
            canvas.value.requestRenderAll()
            lastClientX = coords.clientX
            lastClientY = coords.clientY
        }

        // Shape drawing preview
        if (isDrawingShape.value && currentShapePreview.value) {
            const pointer = canvas.value.getPointer(opt.e)

            if (editType.value === 'rect') {
                const left = Math.min(shapeStartX.value, pointer.x)
                const top = Math.min(shapeStartY.value, pointer.y)
                const width = Math.abs(pointer.x - shapeStartX.value)
                const height = Math.abs(pointer.y - shapeStartY.value)
                currentShapePreview.value.set({ left, top, width, height })
            } else if (editType.value === 'arrow') {
                currentShapePreview.value.set({ x2: pointer.x, y2: pointer.y })
            }

            canvas.value.renderAll()
        }
    })

    canvas.value.on('mouse:up', (opt) => {
        isPanning.value = false
        canvas.value.selection = true
        canvas.value.defaultCursor = isDrawMode.value ? 'default' : 'grab'

        // Finalize shape drawing
        if (isDrawingShape.value && currentShapePreview.value) {
            const pointer = canvas.value.getPointer(opt.e)

            // Remove preview
            canvas.value.remove(currentShapePreview.value)

            if (editType.value === 'arrow') {
                const dx = pointer.x - shapeStartX.value
                const dy = pointer.y - shapeStartY.value
                const dist = Math.sqrt(dx * dx + dy * dy)
                // Only create if dragged at least 10px
                if (dist > 10) {
                    const arrow = createArrowGroup(
                        shapeStartX.value, shapeStartY.value,
                        pointer.x, pointer.y,
                        shapeColor.value, shapeStrokeWidth.value
                    )
                    canvas.value.add(arrow)
                    arrow.setCoords()
                    canvas.value.setActiveObject(arrow)
                    requestAnimationFrame(() => {
                        arrow.setCoords()
                        canvas.value?.calcOffset()
                        canvas.value?.requestRenderAll()
                    })
                }
            } else if (editType.value === 'rect') {
                const width = Math.abs(pointer.x - shapeStartX.value)
                const height = Math.abs(pointer.y - shapeStartY.value)
                // Only create if dragged at least 10px
                if (width > 10 && height > 10) {
                    const rect = createRectShape(
                        Math.min(shapeStartX.value, pointer.x),
                        Math.min(shapeStartY.value, pointer.y),
                        width, height,
                        shapeColor.value, shapeStrokeWidth.value
                    )
                    canvas.value.add(rect)
                    rect.setCoords()
                    canvas.value.setActiveObject(rect)
                    requestAnimationFrame(() => {
                        rect.setCoords()
                        canvas.value?.calcOffset()
                        canvas.value?.requestRenderAll()
                    })
                }
            }

            canvas.value.renderAll()
            currentShapePreview.value = null
            isDrawingShape.value = false
        }
    })
}

const addTextToCanvas = () => {
    if (!canvas.value || !textToAdd.value) return

    const text = new Text(textToAdd.value, {
        left: canvas.value.width / 2,
        top: canvas.value.height / 2,
        fill: textColor.value,
        fontSize: fontSize.value,
        fontFamily: 'Arial',
        originX: 'center',
        originY: 'center',
        // אפשר בחירה, הזזה וסיבוב
        selectable: true,
        editable: false,
        // אפשר שינוי גודל בכל הכיוונים
        lockScalingX: false,
        lockScalingY: false,
        lockRotation: false,
        lockMovementX: false,
        lockMovementY: false,
        hasControls: true,
        hasBorders: true,
        // הגדר פינות עגולות לידיות
        cornerStyle: 'circle',
        cornerSize: 24,
        cornerColor: '#667eea',
        cornerStrokeColor: 'white',
        borderColor: '#667eea',
        borderScaleFactor: 2,
        transparentCorners: false,
        padding: 14,
        touchCornerSize: 56,
        lockRotation: false
    })

    canvas.value.add(text)
    canvas.value.setActiveObject(text)
    requestAnimationFrame(() => {
        text.setCoords()
        canvas.value?.calcOffset()
        canvas.value?.requestRenderAll()
    })
    canvas.value.renderAll()
    textToAdd.value = ''
}

const addQuickText = (text) => {
    textToAdd.value = text
    nextTick(() => {
        addTextToCanvas()
    })
}

const deleteSelectedText = () => {
    if (!canvas.value) return

    const activeObject = canvas.value.getActiveObject()
    if (activeObject && activeObject.type === 'text') {
        canvas.value.remove(activeObject)
        canvas.value.renderAll()
        hasSelectedObject.value = false
    }
}

const clearDrawing = () => {
    if (!canvas.value) return

    const objects = canvas.value.getObjects()
    // שמירה על התמונה הבסיסית בלבד
    objects.forEach((obj, index) => {
        if (index > 0) { // לא למחוק את התמונה הראשונה
            canvas.value.remove(obj)
        }
    })
}

// Common control styles for selectable shapes
const shapeControlStyles = {
    cornerStyle: 'circle',
    cornerSize: 24,
    cornerColor: '#667eea',
    cornerStrokeColor: 'white',
    borderColor: '#667eea',
    borderScaleFactor: 2,
    transparentCorners: false,
    padding: 14,
    touchCornerSize: 56,
    lockScalingX: false,
    lockScalingY: false,
    lockRotation: false,
    minScaleLimit: 0.1
}

const createArrowGroup = (x1, y1, x2, y2, color, strokeWidth) => {
    const headLen = Math.max(12, strokeWidth * 4)
    const angle = Math.atan2(y2 - y1, x2 - x1)

    const line = new Line([x1, y1, x2, y2], {
        stroke: color,
        strokeWidth: strokeWidth,
        selectable: false,
        evented: false
    })

    const triangle = new Triangle({
        left: x2,
        top: y2,
        originX: 'center',
        originY: 'center',
        angle: (angle * 180 / Math.PI) + 90,
        width: headLen,
        height: headLen,
        fill: color,
        selectable: false,
        evented: false
    })

    const group = new Group([line, triangle], {
        selectable: true,
        evented: true,
        hasControls: true,
        hasBorders: true,
        lockRotation: false,
        subTargetCheck: false,
        ...shapeControlStyles
    })

    // Mark as shape for identification
    group._shapeType = 'arrow'
    return group
}

const createRectShape = (left, top, width, height, color, strokeWidth) => {
    const rect = new Rect({
        left,
        top,
        width,
        height,
        fill: hitAreaFill,
        stroke: color,
        strokeWidth: strokeWidth,
        selectable: true,
        evented: true,
        hasControls: true,
        hasBorders: true,
        lockRotation: false,
        ...shapeControlStyles
    })

    rect._shapeType = 'rect'
    return rect
}

const deleteSelectedShape = () => {
    if (!canvas.value) return

    const activeObject = canvas.value.getActiveObject()
    if (activeObject && activeObject.type !== 'image') {
        canvas.value.remove(activeObject)
        canvas.value.renderAll()
        hasSelectedObject.value = false
    }
}


const handleSave = async () => {
    if (!canvas.value) return

    try {
        const multiplier = 1 / (canvas.value.getZoom() || 1)
        const dataURL = canvas.value.toDataURL({
            format: 'png',
            quality: 1,
            multiplier: Math.max(2, multiplier)
        })

        // Store edited image in memory store (no sessionStorage size limits)
        imageEditorStore.saveEditResult(dataURL, imageUuid.value || '')

        // Navigate back — support returnTo (e.g. ClaimEdit) or legacy AddIssue params
        const returnTo = route.query.returnTo
        if (returnTo) {
            router.push(returnTo)
            return
        }

        // Legacy: AddIssue flow
        const reportId = route.query.reportId
        const issueId = route.query.issueId || undefined

        router.push({
            name: 'AddIssue',
            params: {
                reportId: reportId,
                ...(issueId && { issueId: issueId })
            }
        })
    } catch (err) {
        console.error('[ImageEditor] handleSave failed (canvas may be CORS-tainted):', err)
        showSnackbar(t('imageEditor.saveError', 'שגיאה בשמירת התמונה — נסה שנית'), 'error')
    }
}

const handleCancel = () => {
    router.back()
}

const cleanup = () => {
    if (canvas.value) {
        canvas.value.dispose()
        canvas.value = null
    }
    textToAdd.value = ''
    hasSelectedObject.value = false
    currentZoom.value = 1
}

// Lifecycle
onMounted(() => {
    if (setBackButton) {
        setBackButton(true, handleCancel)
    }
    initCanvas()
})

onBeforeUnmount(() => {
    cleanup()
})

// Watchers
watch(editType, (newType) => {
    if (!canvas.value || !isDrawMode.value) return
    if (newType === 'draw') {
        setupDrawingMode()
    } else {
        canvas.value.isDrawingMode = false
        canvas.value.forEachObject((obj) => {
            if (obj.type !== 'image') {
                if (newType === 'text' && obj.type === 'text') {
                    obj.selectable = true
                    obj.evented = true
                } else if ((newType === 'arrow' || newType === 'rect') && obj._shapeType) {
                    obj.selectable = true
                    obj.evented = true
                } else {
                    obj.selectable = false
                    obj.evented = false
                }
            }
        })
    }
    canvas.value.renderAll()
})

watch(isDrawMode, (newMode) => {
    if (canvas.value) {
        if (newMode) {
            // Edit mode
            canvas.value.defaultCursor = 'default'

            // Allow selection for shape modes (needed for control interaction)
            canvas.value.selection = (editType.value === 'arrow' || editType.value === 'rect' || editType.value === 'text')

            canvas.value.forEachObject((obj) => {
                if (obj.type !== 'image') {
                    if (editType.value === 'text' && obj.type === 'text') {
                        obj.selectable = true
                        obj.evented = true
                    } else if ((editType.value === 'arrow' || editType.value === 'rect') && obj._shapeType) {
                        obj.selectable = true
                        obj.evented = true
                    } else {
                        obj.selectable = false
                        obj.evented = false
                    }
                }
            })

            if (editType.value === 'draw') {
                setupDrawingMode()
            } else {
                canvas.value.isDrawingMode = false
            }
        } else {
            // Pan mode - disable drawing, disable object selection
            // Everything moves together with viewport
            canvas.value.isDrawingMode = false
            canvas.value.defaultCursor = 'grab'
            canvas.value.selection = false

            // Make all objects non-selectable in pan mode
            canvas.value.forEachObject((obj) => {
                if (obj.type !== 'image') {
                    obj.selectable = false
                    obj.evented = false
                }
            })
        }
        canvas.value.renderAll()
    }
})

watch(drawingColor, (newColor) => {
    if (canvas.value && canvas.value.freeDrawingBrush) {
        canvas.value.freeDrawingBrush.color = newColor
    }
})

watch(brushSize, (newSize) => {
    if (canvas.value && canvas.value.freeDrawingBrush) {
        canvas.value.freeDrawingBrush.width = newSize
    }
})
</script>

<style scoped>
.image-editor-page {
    width: 100%;
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    background: #f5f5f5;
}

.editor-content {
    flex: 1;
    display: flex;
    flex-direction: column;
    overflow: visible;
}

.editor-toolbar {
    background: white;
    padding: 24px;
    padding-bottom: 100px;
    box-shadow: 0 -2px 10px rgba(0, 0, 0, 0.05);
    border-top: 1px solid #e9ecef;
}

.toolbar-section {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.toolbar-title {
    font-size: 18px;
    font-weight: 700;
    color: #1f2937;
    margin: 0 0 16px 0;
    padding-bottom: 12px;
    border-bottom: 2px solid #e9ecef;
}

/* Clear Section */
.clear-section {
    margin-top: 24px;
    padding-top: 20px;
    border-top: 2px solid #fee2e2;
}

.clear-section .v-btn {
    border-color: #fca5a5 !important;
    color: #dc2626 !important;
}

.clear-section .v-btn:hover {
    background: #fee2e2 !important;
}

.control-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

/* Quick Text Buttons */
.quick-text-buttons {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(100px, 1fr));
    gap: 8px;
    margin-bottom: 16px;
}

.quick-text-btn {
    font-weight: 600;
    text-transform: none;
    border-radius: 8px;
}

/* Shape hint text */
.shape-hint {
    font-size: 14px;
    color: #6b7280;
    margin-bottom: 12px;
    padding: 8px 12px;
    background: #f3f4f6;
    border-radius: 8px;
    text-align: center;
}



/* Draw and Text Controls Row */
.draw-controls-row {
    display: flex;
    gap: 16px;
    align-items: flex-end;

}


.text-controls-row {
    display: flex;
    gap: 16px;
    align-items: flex-end;
    margin-bottom: 20px;

}

.flex-1 {
    flex: 1;
    min-width: 80px;
}

.flex-3 {
    flex: 3;
}

.text-action-buttons {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

/* Action Buttons Row */
.action-buttons-row {
    display: flex;
    gap: 12px;
    padding: 16px;
    position: fixed;
    bottom: env(safe-area-inset-bottom, 0px);
    left: 0;
    right: 0;
    background: white;
    z-index: 1001;
    box-shadow: 0 -4px 16px rgba(0, 0, 0, 0.1);
    border-top: 2px solid #e9ecef;
}

.action-buttons-row .action-btn {
    flex: 1;
}

/* Canvas Container */
.canvas-container {
    display: block;
    background: #f5f5f5;
    padding: 0;
    overflow: visible;
    width: 100%;
    touch-action: none;
    direction: ltr;
}

.image-comparison {
    padding: 20px;
    background: white;
    border-top: 2px solid #e0e0e0;
}

.image-comparison h4 {
    margin: 0 0 10px 0;
    color: #333;
    font-size: 16px;
}

#fabricCanvas {
    /* border: 2px solid #e0e0e0; */
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.12);
    border-radius: 4px;
    background: white;
    display: block;
    touch-action: none;
}
</style>

<!-- Unscoped: Fabric.js creates elements dynamically, scoped CSS can't reach them -->
<style>
/* Ensure Fabric.js canvas wrapper and canvases are not affected by global CSS resets */
.image-editor-page .canvas-container canvas {
    touch-action: none;
    box-sizing: content-box !important;
    max-width: none !important;
    max-height: none !important;
    direction: ltr;
}

.image-editor-page .canvas-container .canvas-container {
    box-sizing: content-box !important;
    max-width: none !important;
    max-height: none !important;
    direction: ltr;
}
</style>
