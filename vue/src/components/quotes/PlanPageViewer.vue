<template>
    <v-dialog :model-value="modelValue" fullscreen :scrim="true" transition="dialog-bottom-transition"
        @update:model-value="emit('update:modelValue', $event)">
        <div class="ppv">
            <!-- Top bar: close, which page, include toggle -->
            <header class="ppv-bar">
                <v-btn icon variant="text" color="white" :aria-label="$t('common.close')" @click="close">
                    <v-icon>mdi-close</v-icon>
                </v-btn>
                <span class="ppv-title">{{ $t('quotes.plan.viewerTitle', { n: pageNo }) }}</span>
                <v-chip v-if="crop && !editing" size="small" color="#f59e0b" variant="flat" class="ppv-chip">
                    {{ $t('quotes.plan.cropped') }}
                </v-chip>
                <span class="ppv-grow"></span>
                <v-btn class="ppv-include" variant="text" color="white" size="small"
                    :prepend-icon="selected ? 'mdi-check-circle' : 'mdi-checkbox-blank-circle-outline'"
                    @click="emit('toggle-select')">
                    {{ selected ? $t('quotes.plan.included') : $t('quotes.plan.include') }}
                </v-btn>
            </header>

            <!-- The plan itself: zoom, pan and crop all happen in here -->
            <div ref="viewport" class="ppv-view" :class="{ 'ppv-view--crop': editing }" @pointerdown="onDown"
                @pointermove="onMove" @pointerup="onUp" @pointercancel="onUp" @wheel.prevent="onWheel"
                @contextmenu.prevent>
                <div class="ppv-frame" :style="frameStyle">
                    <img v-if="page?.url" :src="page.url" alt="" draggable="false" @load="onLoad" @error="onError" />
                </div>

                <!-- Dim everything outside the region, so the eye goes straight to it -->
                <div v-if="box" class="ppv-mask" :class="{ 'ppv-mask--edit': editing }" :style="box"></div>
                <span v-for="handle in handles" :key="handle.k" class="ppv-handle" :style="handle.style"></span>

                <div v-if="!ready && !failed" class="ppv-center">
                    <v-progress-circular indeterminate color="white" />
                </div>
                <div v-else-if="failed" class="ppv-center ppv-failed">
                    <v-icon size="40" color="white">mdi-image-broken-variant</v-icon>
                    <p>{{ $t('quotes.plan.pageLoadFailed') }}</p>
                </div>

                <!-- Zoom controls for mouse users and for anyone who would rather tap than pinch -->
                <div v-if="ready" class="ppv-zoom">
                    <v-btn icon size="small" :aria-label="$t('quotes.plan.zoomIn')" @click="zoomBy(1.6)">
                        <v-icon>mdi-magnify-plus-outline</v-icon>
                    </v-btn>
                    <v-btn icon size="small" :aria-label="$t('quotes.plan.zoomOut')" @click="zoomBy(1 / 1.6)">
                        <v-icon>mdi-magnify-minus-outline</v-icon>
                    </v-btn>
                    <v-btn icon size="small" :aria-label="$t('quotes.plan.zoomReset')" @click="resetView">
                        <v-icon>mdi-fit-to-screen-outline</v-icon>
                    </v-btn>
                </div>

                <v-overlay :model-value="busy" contained class="align-center justify-center">
                    <v-progress-circular indeterminate color="primary" size="52" />
                </v-overlay>
            </div>

            <!-- Bottom bar: keep the whole page, or crop a region -->
            <footer class="ppv-foot">
                <p class="ppv-hint">{{ editing ? $t('quotes.plan.cropHint') : $t('quotes.plan.zoomHint') }}</p>
                <div class="ppv-buttons">
                    <template v-if="editing">
                        <v-btn variant="text" color="white" :disabled="busy" @click="cancelEdit">
                            {{ $t('quotes.plan.cropCancel') }}
                        </v-btn>
                        <v-btn class="ppv-go" prepend-icon="mdi-crop" :disabled="!cropValid || busy" @click="apply">
                            {{ $t('quotes.plan.cropApply') }}
                        </v-btn>
                    </template>
                    <template v-else>
                        <v-btn v-if="crop" variant="text" color="white" prepend-icon="mdi-image-outline" :disabled="busy"
                            @click="emit('clear')">
                            {{ $t('quotes.plan.cropClear') }}
                        </v-btn>
                        <v-btn variant="tonal" color="white" prepend-icon="mdi-crop" :disabled="!ready || busy"
                            @click="startEdit">
                            {{ crop ? $t('quotes.plan.cropAdjust') : $t('quotes.plan.cropStart') }}
                        </v-btn>
                        <v-btn class="ppv-go" :disabled="busy" @click="close">
                            {{ $t('quotes.plan.viewerDone') }}
                        </v-btn>
                    </template>
                </div>
            </footer>
        </div>
    </v-dialog>
</template>

<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'

/**
 * Full-screen look at one rasterised plan page: pinch or wheel to zoom, drag to
 * pan, and optionally mark the one region of the drawing the AI should read.
 *
 * The region is kept as a fraction of the page (0..1 on each axis) so the parent
 * can cut it out of the full-resolution page image rather than the thumbnail.
 *
 * Everything is driven by pointer events, which cover mouse, pen and touch with
 * the same code, and all geometry is in physical pixels from the top-left of the
 * viewport, so a right-to-left interface does not change any of the maths.
 */

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    page: { type: Object, default: null },
    /** Region already saved for this page, as { x, y, w, h } fractions. */
    crop: { type: Object, default: null },
    selected: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
})
const emit = defineEmits(['update:modelValue', 'apply', 'clear', 'toggle-select'])

const MIN_SIDE = 0.04 // a region smaller than this is almost certainly a mis-tap
const HANDLE_GRAB = 26 // px around a corner that counts as grabbing it

const viewport = ref(null)
const vw = ref(0)
const vh = ref(0)
const nat = reactive({ w: 0, h: 0 })
const failed = ref(false)
const editing = ref(false)
const rect = ref(null)

// View transform: the page is laid out at its zoomed size and moved with a
// translate, so the browser rasterises the drawing at the zoomed resolution and
// small dimension text stays sharp. `gesture` is the live pinch multiplier,
// folded into `zoom` when the fingers come off.
const zoom = ref(1)
const gesture = ref(1)
const x = ref(0)
const y = ref(0)

const pageNo = computed(() => props.page?.meta?.page || '')
const ready = computed(() => nat.w > 0 && !failed.value)
const fit = computed(() => (nat.w && vw.value ? Math.min(vw.value / nat.w, vh.value / nat.h) : 1))
const baseW = computed(() => nat.w * fit.value)
const baseH = computed(() => nat.h * fit.value)
const shownW = computed(() => baseW.value * zoom.value * gesture.value)
const shownH = computed(() => baseH.value * zoom.value * gesture.value)
// Allow at least 3x the page's own pixels, so dimension text is always readable.
const maxZoom = computed(() => Math.min(30, Math.max(4, 3 / (fit.value || 1))))

const frameStyle = computed(() => ({
    width: `${baseW.value * zoom.value}px`,
    height: `${baseH.value * zoom.value}px`,
    transform: `translate(${x.value}px, ${y.value}px) scale(${gesture.value})`,
}))

const cropValid = computed(() => !!rect.value && rect.value.w >= MIN_SIDE && rect.value.h >= MIN_SIDE)

/** The region in viewport pixels, or null when there is nothing to outline. */
const box = computed(() => {
    const r = rect.value
    if (!r || !ready.value || (!editing.value && !props.crop)) return null
    return {
        left: `${x.value + r.x * shownW.value}px`,
        top: `${y.value + r.y * shownH.value}px`,
        width: `${r.w * shownW.value}px`,
        height: `${r.h * shownH.value}px`,
    }
})

const handles = computed(() => {
    const r = rect.value
    if (!r || !editing.value || !ready.value) return []
    return corners(r).map(({ k, u, v }) => ({
        k,
        style: { left: `${x.value + u * shownW.value}px`, top: `${y.value + v * shownH.value}px` },
    }))
})

function corners(r) {
    return [
        { k: 'tl', u: r.x, v: r.y },
        { k: 'tr', u: r.x + r.w, v: r.y },
        { k: 'bl', u: r.x, v: r.y + r.h },
        { k: 'br', u: r.x + r.w, v: r.y + r.h },
    ]
}

const clamp = (n, lo, hi) => Math.min(hi, Math.max(lo, n))
const clamp01 = (n) => clamp(n, 0, 1)

function measure() {
    const el = viewport.value
    if (!el) return
    vw.value = el.clientWidth
    vh.value = el.clientHeight
}

function resetView() {
    zoom.value = 1
    gesture.value = 1
    keepInView()
}

/** Centre the page when it is smaller than the viewport, otherwise stop it drifting off. */
function keepInView() {
    const w = shownW.value
    const h = shownH.value
    x.value = w <= vw.value ? (vw.value - w) / 2 : clamp(x.value, vw.value - w, 0)
    y.value = h <= vh.value ? (vh.value - h) / 2 : clamp(y.value, vh.value - h, 0)
}

function onLoad(e) {
    nat.w = e.target.naturalWidth || 1
    nat.h = e.target.naturalHeight || 1
    failed.value = false
    measure()
    resetView()
}

function onError() {
    failed.value = true
}

/** Where a pointer is, in viewport pixels. */
function at(e) {
    const r = viewport.value?.getBoundingClientRect()
    return { x: e.clientX - (r?.left || 0), y: e.clientY - (r?.top || 0) }
}

/** Viewport pixels to page fractions (unclamped, so it can anchor a zoom). */
const toPage = (p) => ({ u: (p.x - x.value) / (shownW.value || 1), v: (p.y - y.value) / (shownH.value || 1) })

/** Zoom so the page point under `p` stays under `p`. */
function zoomAt(next, p) {
    const target = clamp(next, 1, maxZoom.value)
    const { u, v } = toPage(p)
    zoom.value = target
    gesture.value = 1
    x.value = p.x - u * baseW.value * target
    y.value = p.y - v * baseH.value * target
    keepInView()
}

function zoomBy(factor) {
    zoomAt(zoom.value * gesture.value * factor, { x: vw.value / 2, y: vh.value / 2 })
}

function onWheel(e) {
    if (!ready.value) return
    zoomAt(zoom.value * gesture.value * Math.exp(-e.deltaY * 0.0018), at(e))
}

// ── Gestures ────────────────────────────────────────────────────────────────
const pointers = new Map()
let drag = null // { kind: 'pan' | 'new' | 'move' | 'resize', … }
let pinch = null
let lastTap = 0

function onDown(e) {
    if (!ready.value || props.busy) return
    viewport.value?.setPointerCapture?.(e.pointerId)
    pointers.set(e.pointerId, at(e))
    if (pointers.size === 2) return startPinch()
    if (pointers.size > 2) return
    drag = editing.value ? cropDrag(at(e)) : { kind: 'pan', from: at(e), x: x.value, y: y.value, moved: 0 }
}

function onMove(e) {
    if (!pointers.has(e.pointerId)) return
    pointers.set(e.pointerId, at(e))
    if (pointers.size >= 2) return movePinch()
    if (!drag) return
    const p = pointers.get(e.pointerId)
    if (drag.kind === 'pan') {
        drag.moved += Math.abs(p.x - drag.from.x) + Math.abs(p.y - drag.from.y)
        x.value = drag.x + (p.x - drag.from.x)
        y.value = drag.y + (p.y - drag.from.y)
        keepInView()
        return
    }
    moveCrop(p)
}

function onUp(e) {
    const was = pointers.get(e.pointerId)
    pointers.delete(e.pointerId)
    if (pinch && pointers.size < 2) {
        zoom.value = clamp(zoom.value * gesture.value, 1, maxZoom.value)
        gesture.value = 1
        keepInView()
        pinch = null
        // A finger is still down: carry on as a plain drag from where it is now.
        const left = [...pointers.values()][0]
        drag = left && !editing.value ? { kind: 'pan', from: left, x: x.value, y: y.value, moved: 0 } : null
        return
    }
    if (pointers.size) return
    if (drag?.kind === 'pan' && drag.moved < 8 && was) {
        const now = Date.now()
        if (now - lastTap < 320) zoomAt(zoom.value > 1.05 ? 1 : 3, was)
        lastTap = now
    }
    if (drag && drag.kind !== 'pan' && drag.tooSmall?.()) rect.value = drag.before
    drag = null
}

function startPinch() {
    const [a, b] = [...pointers.values()]
    const mid = { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 }
    pinch = {
        dist: Math.max(1, Math.hypot(a.x - b.x, a.y - b.y)),
        zoom: zoom.value * gesture.value,
        anchor: toPage(mid),
    }
    // The second finger means "zoom", so undo whatever the first one started.
    if (drag && drag.kind !== 'pan' && drag.tooSmall?.()) rect.value = drag.before
    drag = null
}

function movePinch() {
    if (!pinch) return startPinch()
    const [a, b] = [...pointers.values()]
    const mid = { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 }
    const target = clamp((pinch.zoom * Math.hypot(a.x - b.x, a.y - b.y)) / pinch.dist, 1, maxZoom.value)
    gesture.value = target / zoom.value
    x.value = mid.x - pinch.anchor.u * baseW.value * target
    y.value = mid.y - pinch.anchor.v * baseH.value * target
    keepInView()
}

// ── Marking the region ──────────────────────────────────────────────────────
/** A region from two opposite corners, both pulled back onto the page first. */
function normalise(a, b) {
    const u0 = clamp01(a.u)
    const u1 = clamp01(b.u)
    const v0 = clamp01(a.v)
    const v1 = clamp01(b.v)
    return { x: Math.min(u0, u1), y: Math.min(v0, v1), w: Math.abs(u1 - u0), h: Math.abs(v1 - v0) }
}

/** Decide what a one-finger drag means while the region is being marked. */
function cropDrag(p) {
    const before = rect.value ? { ...rect.value } : null
    const tiny = () => !rect.value || rect.value.w < 0.015 || rect.value.h < 0.015
    if (rect.value) {
        const hit = corners(rect.value).find(
            (c) => Math.hypot(p.x - (x.value + c.u * shownW.value), p.y - (y.value + c.v * shownH.value)) <= HANDLE_GRAB,
        )
        if (hit) {
            const r = rect.value
            // Pin the opposite corner and let the finger drive this one.
            const anchor = { u: hit.k.includes('l') ? r.x + r.w : r.x, v: hit.k.startsWith('t') ? r.y + r.h : r.y }
            return { kind: 'resize', anchor, before, tooSmall: tiny }
        }
        const { u, v } = toPage(p)
        const r = rect.value
        if (u >= r.x && u <= r.x + r.w && v >= r.y && v <= r.y + r.h) {
            return { kind: 'move', du: u - r.x, dv: v - r.y, before, tooSmall: () => false }
        }
    }
    const start = toPage(p)
    rect.value = { x: clamp01(start.u), y: clamp01(start.v), w: 0, h: 0 }
    return { kind: 'new', anchor: start, before, tooSmall: tiny }
}

function moveCrop(p) {
    const here = toPage(p)
    if (drag.kind === 'move') {
        const r = rect.value
        rect.value = {
            ...r,
            x: clamp(here.u - drag.du, 0, 1 - r.w),
            y: clamp(here.v - drag.dv, 0, 1 - r.h),
        }
        return
    }
    rect.value = normalise(drag.anchor, { u: clamp01(here.u), v: clamp01(here.v) })
}

/** A region covering most of what is on screen right now. */
function visibleRegion() {
    const u0 = Math.max(0, -x.value / shownW.value)
    const u1 = Math.min(1, (vw.value - x.value) / shownW.value)
    const v0 = Math.max(0, -y.value / shownH.value)
    const v1 = Math.min(1, (vh.value - y.value) / shownH.value)
    const ix = (u1 - u0) * 0.12
    const iy = (v1 - v0) * 0.12
    return { x: u0 + ix, y: v0 + iy, w: Math.max(MIN_SIDE, u1 - u0 - 2 * ix), h: Math.max(MIN_SIDE, v1 - v0 - 2 * iy) }
}

function startEdit() {
    rect.value = props.crop ? { ...props.crop } : visibleRegion()
    editing.value = true
}

function cancelEdit() {
    editing.value = false
    rect.value = props.crop ? { ...props.crop } : null
}

function apply() {
    if (!cropValid.value) return
    const r = rect.value
    emit('apply', { x: +r.x.toFixed(4), y: +r.y.toFixed(4), w: +r.w.toFixed(4), h: +r.h.toFixed(4) })
}

function close() {
    emit('update:modelValue', false)
}

// ── Lifecycle ───────────────────────────────────────────────────────────────
let observer = null

// The dialog builds and tears down its contents, so follow the element itself:
// the first callback gives the size to fit into, and later ones cover rotating
// the phone or resizing the window.
watch(viewport, (el) => {
    observer?.disconnect()
    observer = null
    if (!el) return
    measure()
    if (!window.ResizeObserver) return
    // Re-fit without throwing the zoom away: on a phone the viewport also
    // changes height when the browser chrome slides in and out.
    observer = new ResizeObserver(() => {
        measure()
        keepInView()
    })
    observer.observe(el)
})

watch(
    () => [props.modelValue, props.page?.uuid],
    ([open]) => {
        pointers.clear()
        drag = null
        pinch = null
        editing.value = false
        rect.value = props.crop ? { ...props.crop } : null
        if (!open) return
        nat.w = 0
        nat.h = 0
        failed.value = false
        resetView()
    },
    { immediate: true },
)

watch(
    () => props.crop,
    (crop) => {
        if (!editing.value) rect.value = crop ? { ...crop } : null
    },
)

onBeforeUnmount(() => observer?.disconnect())
</script>

<style scoped>
.ppv {
    display: flex;
    flex-direction: column;
    height: 100%;
    background: #0f172a;
    color: #fff;
}

.ppv-bar,
.ppv-foot {
    flex: 0 0 auto;
    background: rgba(0, 0, 0, 0.55);
}

.ppv-bar {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 4px 8px;
}

.ppv-title {
    font-weight: 700;
    font-size: 15px;
}

.ppv-chip {
    font-weight: 700;
    color: #1f2937;
}

.ppv-grow {
    flex: 1;
}

.ppv-include {
    text-transform: none;
    font-weight: 700;
}

.ppv-view {
    position: relative;
    flex: 1 1 auto;
    min-height: 0;
    overflow: hidden;
    /* Pointer events drive zoom and pan, so the browser must not also scroll.
       All of the geometry uses physical left/top, so RTL changes nothing here. */
    touch-action: none;
    user-select: none;
    -webkit-user-select: none;
    background: #111827;
    cursor: grab;
}

.ppv-view--crop {
    cursor: crosshair;
}

.ppv-frame {
    position: absolute;
    left: 0;
    top: 0;
    transform-origin: 0 0;
    pointer-events: none;
}

.ppv-frame img {
    display: block;
    width: 100%;
    height: 100%;
    background: #fff;
    -webkit-user-drag: none;
}

.ppv-mask {
    position: absolute;
    pointer-events: none;
    border: 2px solid #f59e0b;
    /* One huge shadow dims everything outside the region. */
    box-shadow: 0 0 0 9999px rgba(8, 15, 30, 0.62);
}

.ppv-mask--edit {
    border-color: #22c55e;
}

.ppv-handle {
    position: absolute;
    width: 18px;
    height: 18px;
    margin: -9px 0 0 -9px;
    border: 2px solid #0f172a;
    border-radius: 50%;
    background: #22c55e;
    pointer-events: none;
}

.ppv-center {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 8px;
}

.ppv-failed {
    font-size: 13px;
}

.ppv-zoom {
    position: absolute;
    bottom: 10px;
    inset-inline-end: 10px;
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.ppv-foot {
    padding: 8px 10px;
}

.ppv-hint {
    margin: 0 0 6px;
    font-size: 12px;
    text-align: center;
    color: #cbd5e1;
}

.ppv-buttons {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: center;
    gap: 8px;
}

.ppv-buttons .v-btn {
    text-transform: none;
    font-weight: 700;
}

.ppv-go {
    background: var(--main-gradient) !important;
    color: #fff !important;
}
</style>
