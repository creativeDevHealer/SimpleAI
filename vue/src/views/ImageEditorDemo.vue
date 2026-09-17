<template>
    <div class="image-editor-demo-page">
        <div class="demo-toolbar">
            <div class="demo-toolbar__row">
                <v-btn color="primary" variant="elevated" @click="addDemoRect">
                    <v-icon start>mdi-rectangle-outline</v-icon>
                    {{ $t('imageEditor.demoAddRectangle', 'הוסף מלבן') }}
                </v-btn>
                <v-btn color="primary" variant="outlined" @click="addDemoArrow">
                    <v-icon start>mdi-arrow-top-right</v-icon>
                    {{ $t('imageEditor.demoAddArrow', 'הוסף חץ') }}
                </v-btn>
                <v-btn color="error" variant="tonal" @click="clearCanvas">
                    <v-icon start>mdi-delete</v-icon>
                    {{ $t('imageEditor.demoClear', 'נקה') }}
                </v-btn>
            </div>

            <div class="demo-toolbar__row">
                <v-btn color="secondary" variant="text" @click="handleBack">
                    <v-icon start>mdi-arrow-right</v-icon>
                    {{ $t('common.back', t('common.back')) }}
                </v-btn>
            </div>
        </div>

        <div class="demo-canvas-shell">
            <canvas ref="fabricCanvas"></canvas>
        </div>

        <div class="demo-log-panel">
            <div class="demo-log-panel__title">{{ $t('imageEditor.demoLogs', 'לוגים') }}</div>
            <div v-for="entry in logs" :key="entry.id" class="demo-log-line">
                {{ entry.message }}
            </div>
        </div>
    </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
const { t } = useI18n()
import { ref, shallowRef, onMounted, onBeforeUnmount, nextTick, inject } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import * as fabricModule from 'fabric'

const router = useRouter()
const route = useRoute()
const setBackButton = inject('setBackButton', null)

const fabric = fabricModule.fabric || fabricModule
const Canvas = fabric.Canvas
const Rect = fabric.Rect
const Line = fabric.Line
const Triangle = fabric.Triangle
const Group = fabric.Group

const fabricCanvas = ref(null)
const canvas = shallowRef(null)
const logs = ref([])
let logId = 0

const shapeControlStyles = {
    cornerStyle: 'circle',
    cornerSize: 20,
    cornerColor: '#2563eb',
    cornerStrokeColor: '#ffffff',
    borderColor: '#2563eb',
    borderScaleFactor: 2,
    transparentCorners: false,
    padding: 10,
    touchCornerSize: 40,
    lockScalingX: false,
    lockScalingY: false,
    lockRotation: true,
    minScaleLimit: 0.1
}

const hitAreaFill = 'rgba(0, 0, 0, 0.01)'

const pushLog = (message, payload = null) => {
    const suffix = payload ? ` ${JSON.stringify(payload)}` : ''
    const line = `${new Date().toLocaleTimeString('he-IL', { hour12: false })} | ${message}${suffix}`
    logs.value = [{ id: ++logId, message: line }, ...logs.value].slice(0, 24)
    console.log('[ImageEditorDemo]', message, payload || '')
}

const createDemoRect = () => {
    return new Rect({
        left: 120,
        top: 100,
        width: 220,
        height: 120,
        fill: hitAreaFill,
        stroke: '#ef4444',
        strokeWidth: 4,
        selectable: true,
        evented: true,
        hasControls: true,
        hasBorders: true,
        ...shapeControlStyles,
        _shapeType: 'demo-rect'
    })
}

const createDemoArrow = () => {
    const line = new Line([120, 280, 360, 360], {
        stroke: '#111827',
        strokeWidth: 5,
        selectable: false,
        evented: false
    })

    const triangle = new Triangle({
        left: 360,
        top: 360,
        originX: 'center',
        originY: 'center',
        angle: 108,
        width: 22,
        height: 22,
        fill: '#111827',
        selectable: false,
        evented: false
    })

    return new Group([line, triangle], {
        selectable: true,
        evented: true,
        hasControls: true,
        hasBorders: true,
        subTargetCheck: false,
        ...shapeControlStyles,
        _shapeType: 'demo-arrow'
    })
}

const addDemoRect = () => {
    if (!canvas.value) return
    const rect = createDemoRect()
    canvas.value.add(rect)
    rect.setCoords()
    canvas.value.setActiveObject(rect)
    canvas.value.requestRenderAll()
    pushLog('add rect', { left: rect.left, top: rect.top, width: rect.width, height: rect.height })
}

const addDemoArrow = () => {
    if (!canvas.value) return
    const arrow = createDemoArrow()
    canvas.value.add(arrow)
    arrow.setCoords()
    canvas.value.setActiveObject(arrow)
    canvas.value.requestRenderAll()
    pushLog('add arrow', { type: arrow.type, shape: arrow._shapeType })
}

const clearCanvas = () => {
    if (!canvas.value) return
    canvas.value.getObjects().forEach((obj) => canvas.value.remove(obj))
    canvas.value.discardActiveObject()
    canvas.value.requestRenderAll()
    pushLog('clear canvas')
}

const handleBack = () => {
    const returnTo = route.query.returnTo
    if (returnTo) {
        router.push(returnTo)
        return
    }
    router.back()
}

const bindCanvasLogs = () => {
    if (!canvas.value) return

    canvas.value.on('selection:created', (opt) => {
        const obj = opt.selected?.[0] || canvas.value.getActiveObject()
        pushLog('selection:created', { type: obj?.type, shape: obj?._shapeType || null })
    })

    canvas.value.on('selection:updated', (opt) => {
        const obj = opt.selected?.[0] || canvas.value.getActiveObject()
        pushLog('selection:updated', { type: obj?.type, shape: obj?._shapeType || null })
    })

    canvas.value.on('selection:cleared', () => {
        pushLog('selection:cleared')
    })

    canvas.value.on('mouse:down', (opt) => {
        pushLog('mouse:down', {
            hasTarget: !!opt.target,
            targetType: opt.target?.type || null,
            shape: opt.target?._shapeType || null,
            corner: opt.target?.__corner || false,
            action: canvas.value?._currentTransform?.action || null
        })
    })

    // Log when cursor changes to resize (corner detected during hover)
    canvas.value.on('mouse:move', () => {
        const active = canvas.value?.getActiveObject()
        if (active && active.__corner && active.__corner !== canvas.value._lastLoggedCorner) {
            canvas.value._lastLoggedCorner = active.__corner
            pushLog('corner:detected', {
                corner: active.__corner,
                cursor: canvas.value?.upperCanvasEl?.style.cursor
            })
        } else if (!active?.__corner && canvas.value._lastLoggedCorner) {
            canvas.value._lastLoggedCorner = null
        }
    })

    canvas.value.on('object:scaling', (opt) => {
        pushLog('object:scaling', {
            type: opt.target?.type || null,
            shape: opt.target?._shapeType || null,
            scaleX: opt.target?.scaleX || null,
            scaleY: opt.target?.scaleY || null
        })
    })

    canvas.value.on('object:moving', (opt) => {
        pushLog('object:moving', {
            type: opt.target?.type || null,
            shape: opt.target?._shapeType || null,
            left: opt.target?.left || null,
            top: opt.target?.top || null
        })
    })

    canvas.value.on('object:modified', (opt) => {
        pushLog('object:modified', {
            type: opt.target?.type || null,
            shape: opt.target?._shapeType || null,
            width: opt.target?.width || null,
            height: opt.target?.height || null,
            scaleX: opt.target?.scaleX || null,
            scaleY: opt.target?.scaleY || null
        })
    })
}

const initCanvas = async () => {
    await nextTick()
    if (!fabricCanvas.value) return

    if (canvas.value) {
        canvas.value.dispose()
        canvas.value = null
    }

    canvas.value = new Canvas(fabricCanvas.value, {
        width: 640,
        height: 420,
        backgroundColor: '#2f8f3a',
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

    bindCanvasLogs()
    addDemoRect()
    addDemoArrow()
    pushLog('init canvas', { width: canvas.value.getWidth(), height: canvas.value.getHeight() })
}

onMounted(() => {
    if (setBackButton) {
        setBackButton(true, handleBack)
    }
    initCanvas()
})

onBeforeUnmount(() => {
    canvas.value?.dispose()
    canvas.value = null
})
</script>

<style scoped>
.image-editor-demo-page {
    min-height: 100vh;
    padding: 20px;
    background: #f3f4f6;
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.demo-toolbar {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.demo-toolbar__row {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
}

.demo-canvas-shell {
    width: 100%;
    overflow-x: auto;
    background: #ffffff;
    border-radius: 16px;
    padding: 12px;
    box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
    direction: ltr;
}

.demo-log-panel {
    background: #111827;
    color: #f9fafb;
    border-radius: 16px;
    padding: 16px;
    font-size: 13px;
    line-height: 1.5;
    max-height: 260px;
    overflow-y: auto;
    direction: ltr;
}

.demo-log-panel__title {
    font-weight: 700;
    margin-bottom: 12px;
}

.demo-log-line {
    font-family: Consolas, 'Courier New', monospace;
    padding: 4px 0;
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
}
</style>