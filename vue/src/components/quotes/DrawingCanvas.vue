<template>
    <div ref="wrapEl" class="dc" :class="[`dc--${toolKind}`, { 'dc--readonly': readonly }]">
        <svg ref="svgEl" class="dc-svg" :width="size.w" :height="size.h" :viewBox="`0 0 ${size.w} ${size.h}`"
            role="application" :aria-label="$t('quotes.drawing.canvasLabel')" @pointerdown="onDown" @pointermove="onMove"
            @pointerup="onUp" @pointercancel="onCancel" @wheel.prevent="onWheel" @dblclick.prevent="onDblClick"
            @contextmenu.prevent>
            <defs>
                <pattern id="dcMinor" patternUnits="userSpaceOnUse" :width="grid.minor" :height="grid.minor"
                    :x="view.tx" :y="view.ty">
                    <path :d="`M ${grid.minor} 0 L 0 0 0 ${grid.minor}`" fill="none" stroke="#edf0f3" stroke-width="1" />
                </pattern>
                <pattern id="dcMajor" patternUnits="userSpaceOnUse" :width="grid.major" :height="grid.major"
                    :x="view.tx" :y="view.ty">
                    <path :d="`M ${grid.major} 0 L 0 0 0 ${grid.major}`" fill="none" stroke="#dbe1e7" stroke-width="1" />
                </pattern>
            </defs>
            <rect :width="size.w" :height="size.h" fill="#fbfcfd" />
            <rect v-if="grid.minor >= 7" class="dc-grid" :width="size.w" :height="size.h" fill="url(#dcMinor)" />
            <rect class="dc-grid" :width="size.w" :height="size.h" fill="url(#dcMajor)" />

            <g :transform="`translate(${view.tx} ${view.ty}) scale(${view.s})`">
                <!-- Surfaces and rooms -->
                <g v-for="el in polygonEls" :key="el.id" class="dc-el" :data-id="el.id">
                    <polygon :points="attr(el.points)" :fill="fillOf(el)" :stroke="strokeOf(el)"
                        :stroke-width="px(el.type === 'room' ? 1.6 : 1.2)" :stroke-dasharray="dashOf(el)" />
                </g>

                <!-- Walls -->
                <g v-for="el in wallEls" :key="el.id" class="dc-el" :data-id="el.id">
                    <polyline :points="attr(el.points)" fill="none" stroke="transparent" :stroke-width="px(22)" />
                    <polyline :points="attr(el.points)" fill="none" :stroke="strokeOf(el)" :stroke-width="wallWidth(el)"
                        stroke-linecap="square" :stroke-dasharray="dashOf(el)" />
                </g>

                <!-- Corners calculated from two walls (AR hidden corner): marked as calculated -->
                <g v-for="mark in computedCorners" :key="mark.key" class="dc-computed" pointer-events="none">
                    <circle :cx="mark.p[0]" :cy="mark.p[1]" :r="px(9)" fill="none" stroke="#ea8c14" :stroke-width="px(2.4)" />
                    <circle :cx="mark.p[0]" :cy="mark.p[1]" :r="px(2.6)" fill="#ea8c14" />
                    <title>{{ labels.computedCorner || 'Calculated corner' }}</title>
                </g>

                <!-- Doors, windows, openings -->
                <g v-for="o in openingEls" :key="o.el.id" class="dc-el" :data-id="o.el.id">
                    <line :x1="o.seg.start[0]" :y1="o.seg.start[1]" :x2="o.seg.end[0]" :y2="o.seg.end[1]"
                        stroke="transparent" :stroke-width="px(22)" />
                    <line :x1="o.seg.start[0]" :y1="o.seg.start[1]" :x2="o.seg.end[0]" :y2="o.seg.end[1]" stroke="#fbfcfd"
                        :stroke-width="o.gap" />
                    <template v-if="o.el.type === 'window'">
                        <line :x1="o.seg.start[0] + o.n[0] * px(3)" :y1="o.seg.start[1] + o.n[1] * px(3)"
                            :x2="o.seg.end[0] + o.n[0] * px(3)" :y2="o.seg.end[1] + o.n[1] * px(3)" :stroke="strokeOf(o.el)" :stroke-width="px(1.6)" />
                        <line :x1="o.seg.start[0] - o.n[0] * px(3)" :y1="o.seg.start[1] - o.n[1] * px(3)"
                            :x2="o.seg.end[0] - o.n[0] * px(3)" :y2="o.seg.end[1] - o.n[1] * px(3)" :stroke="strokeOf(o.el)" :stroke-width="px(1.6)" />
                    </template>
                    <template v-else>
                        <line :x1="o.seg.start[0]" :y1="o.seg.start[1]" :x2="o.seg.end[0]" :y2="o.seg.end[1]"
                            :stroke="strokeOf(o.el)" :stroke-width="px(2.4)" :stroke-dasharray="o.el.type === 'opening' ? `${px(5)} ${px(3)}` : null" />
                        <path v-if="o.el.type === 'door'" :d="o.arc" fill="none" :stroke="strokeOf(o.el)" :stroke-width="px(1.1)" />
                    </template>
                </g>

                <!-- Points (electrical…) -->
                <g v-for="el in pointEls" :key="el.id" class="dc-el" :data-id="el.id">
                    <circle :cx="el.points[0][0]" :cy="el.points[0][1]" :r="px(11)" :fill="colorOf(el)"
                        :stroke="strokeOf(el, '#ffffff')" :stroke-width="px(2.2)" />
                    <path :d="boltPath(el.points[0])" fill="#ffffff" />
                </g>

                <!-- Drafts -->
                <line v-if="draft.wall" :x1="draft.wall.start[0]" :y1="draft.wall.start[1]" :x2="draft.wall.current[0]"
                    :y2="draft.wall.current[1]" stroke="#16a34a" :stroke-width="px(4)" :stroke-dasharray="`${px(8)} ${px(5)}`" />
                <polygon v-if="draft.rect" :points="attr(rectPoints(draft.rect[0], draft.rect[1]))" fill="rgba(34,197,94,0.12)"
                    stroke="#16a34a" :stroke-width="px(1.5)" :stroke-dasharray="`${px(6)} ${px(4)}`" />
            </g>

            <!-- Screen-space overlay: dimension labels, notes, handles -->
            <g class="dc-overlay">
                <g v-for="lbl in labels" :key="lbl.key" class="dc-label" :class="lbl.cls" :data-dim="lbl.id"
                    :transform="`translate(${lbl.x} ${lbl.y})`">
                    <rect :x="-lbl.w / 2" y="-10" :width="lbl.w" height="20" rx="6" />
                    <text text-anchor="middle" dy="4">{{ lbl.text }}</text>
                </g>
                <g v-for="note in noteMarks" :key="note.id" class="dc-note" :data-note="note.id"
                    :transform="`translate(${note.x} ${note.y})`">
                    <rect x="-4" y="-22" :width="note.w" height="22" rx="5" />
                    <text x="4" y="-7">{{ note.text }}</text>
                </g>
                <g v-if="draftLabel" class="dc-label dc-label--draft" :transform="`translate(${draftLabel.x} ${draftLabel.y})`">
                    <rect :x="-draftLabel.w / 2" y="-10" :width="draftLabel.w" height="20" rx="6" />
                    <text text-anchor="middle" dy="4">{{ draftLabel.text }}</text>
                </g>
                <g v-if="!readonly">
                    <circle v-for="h in handles" :key="h.key" class="dc-handle" :data-handle="h.key" :cx="h.x" :cy="h.y" r="8" />
                </g>
                <!-- Grip that makes "you can drag this" visible on the selected element -->
                <g v-if="moveHandle" class="dc-move" data-move="1" :transform="`translate(${moveHandle.x} ${moveHandle.y})`">
                    <title>{{ $t('quotes.drawing.moveElement') }}</title>
                    <circle r="15" />
                    <path :d="MOVE_ICON" transform="translate(-9 -9) scale(0.75)" />
                </g>
            </g>
        </svg>

        <div class="dc-zoom">
            <button type="button" :aria-label="$t('quotes.drawing.zoomIn')" @click="zoomBy(1.25)"><v-icon size="18">mdi-plus</v-icon></button>
            <button type="button" :aria-label="$t('quotes.drawing.zoomOut')" @click="zoomBy(0.8)"><v-icon size="18">mdi-minus</v-icon></button>
            <button type="button" :aria-label="$t('quotes.drawing.fit')" @click="fit()"><v-icon size="18">mdi-fit-to-screen-outline</v-icon></button>
        </div>
    </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { measure, points as elPoints, polygonCentroid, polylineLength } from '@/utils/quoteCalc'
import {
    boundsOf, clampOpenings, makeRoom, moveLinked, newElementId, openingSegment, outwardNormal,
    projectOnSegment, pt, r4, rectCorners, roomAt, translateGroup, translateElement,
} from '@/utils/drawingOps'
import { formatArea, formatLength, normalizeUnitSystem } from '@/utils/quoteUnits'

/**
 * SVG editor for the quote drawing (simpleai.pdf, screen 3.1).
 *
 * The canvas never owns the drawing: it emits `change(drawing, { commit })`.
 * commit = false while dragging (live preview), true when an edit is finished,
 * so the parent can keep an undo history and autosave.
 */
const props = defineProps({
    drawing: { type: Object, required: true },
    // The quote's unit system. Falls back to the copy the drawing carries, which
    // the store keeps in step with the quote row.
    system: { type: String, default: null },
    elementTypes: { type: Array, default: () => [] },
    typeGeometry: { type: Object, default: () => ({}) },
    tool: { type: String, default: 'select' },
    selectedId: { type: String, default: null },
    issueIds: { type: Array, default: () => [] },
    warnIds: { type: Array, default: () => [] },
    readonly: { type: Boolean, default: false },
    snap: { type: Boolean, default: true },
    defaultMaterial: { type: Function, default: () => null },
    labels: { type: Object, default: () => ({}) },
})
const emit = defineEmits(['change', 'select', 'dimension', 'add-note', 'note-click', 'hint', 'chain-state'])

const wrapEl = ref(null)
const svgEl = ref(null)
const size = reactive({ w: 600, h: 400 })
const view = reactive({ tx: 300, ty: 200, s: 40 })
const draft = reactive({ wall: null, rect: null })
let fitted = false

const MIN_SCALE = 4
const MAX_SCALE = 400

// While a snapshot is being serialised the canvas renders as a plain drawing:
// no selection colour, no handles and no move grip. See snapshot().
const exporting = ref(false)
const activeId = computed(() => (exporting.value ? null : props.selectedId))

// ── Derived data ────────────────────────────────────────────────────────────

const system = computed(() => normalizeUnitSystem(props.system, normalizeUnitSystem(props.drawing?.unitSystem)))
const elements = computed(() => props.drawing?.elements || [])
const byId = computed(() => Object.fromEntries(elements.value.map((e) => [e.id, e])))
const typeByCode = computed(() => Object.fromEntries(props.elementTypes.map((t) => [t.code, t])))
const geometryOf = (el) => props.typeGeometry[el.type] || typeByCode.value[el.type]?.geometry || null
const issueSet = computed(() => new Set(props.issueIds))
const warnSet = computed(() => new Set(props.warnIds))

const toolKind = computed(() => {
    if (props.tool === 'select' || props.tool === 'note') return props.tool
    return props.typeGeometry[props.tool] || typeByCode.value[props.tool]?.geometry || 'polygon'
})

// Snap and grid follow the quote's unit system: 10 cm / 0.5 m / 5 m metric,
// 6" / 1' / 10' imperial.
const gridStep = computed(() => (system.value === 'metric' ? 0.1 : 0.1524))
const grid = computed(() => {
    const metric = system.value === 'metric'
    return { minor: (metric ? 0.5 : 0.3048) * view.s, major: (metric ? 5 : 3.048) * view.s }
})

const polygonEls = computed(() => {
    const order = { room: 0, floor: 1, roof: 1, drying: 2, ceiling: 3 }
    return elements.value
        .filter((e) => geometryOf(e) === 'polygon' && elPoints(e).length >= 3)
        .sort((a, b) => (order[a.type] ?? 2) - (order[b.type] ?? 2))
})
const wallEls = computed(() => elements.value.filter((e) => geometryOf(e) === 'line' && elPoints(e).length >= 2))
const computedCorners = computed(() => elements.value
    .filter((e) => e.type === 'room' && Array.isArray(e.meta?.computed_points))
    .flatMap((e) => e.meta.computed_points.map((p, i) => ({ key: `${e.id}:c${i}`, p }))))
const pointEls = computed(() => elements.value.filter((e) => geometryOf(e) === 'point' && elPoints(e).length >= 1))
const openingEls = computed(() => {
    const out = []
    for (const el of elements.value) {
        if (geometryOf(el) !== 'opening') continue
        const wall = byId.value[el.wallId]
        if (!wall) continue
        const seg = openingSegment(el, wall)
        if (!seg) continue
        const n = outwardNormal(wall, elements.value)
        const inward = [-n[0], -n[1]]
        const w = Math.max(0, Number(el.width) || 0)
        const hinge = seg.start
        const tip = [hinge[0] + seg.ux * w, hinge[1] + seg.uy * w]
        const swing = [hinge[0] + inward[0] * w, hinge[1] + inward[1] * w]
        const sweep = seg.ux * inward[1] - seg.uy * inward[0] > 0 ? 1 : 0
        out.push({
            el,
            seg,
            n: [seg.nx, seg.ny],
            gap: wallWidth(wall) + px(2),
            arc: `M ${tip[0]} ${tip[1]} A ${w} ${w} 0 0 ${sweep} ${swing[0]} ${swing[1]} L ${hinge[0]} ${hinge[1]}`,
        })
    }
    return out
})

// ── Coordinates ─────────────────────────────────────────────────────────────

const px = (n) => n / view.s
const toScreen = (p) => [p[0] * view.s + view.tx, p[1] * view.s + view.ty]
const toModel = (p) => [(p[0] - view.tx) / view.s, (p[1] - view.ty) / view.s]
const attr = (pts) => (pts || []).map((p) => `${p[0]},${p[1]}`).join(' ')
const rectPoints = (a, b) => rectCorners(a, b)
const localPoint = (ev) => {
    const r = svgEl.value.getBoundingClientRect()
    return [ev.clientX - r.left, ev.clientY - r.top]
}

// ── Styling ────────────────────────────────────────────────────────────────

const DEFAULT_COLORS = { wall: '#4b5563', floor: '#84cc16', ceiling: '#9ca3af', roof: '#dc2626', drying: '#2563eb', room: '#16a34a', door: '#a16207', window: '#0284c7', opening: '#78716c', electrical: '#f59e0b' }
const colorOf = (el) => typeByCode.value[el.type]?.color || DEFAULT_COLORS[el.type] || '#64748b'
const lowConfidence = (el) => el.meta?.confidence != null && el.meta.confidence < 0.6

const strokeOf = (el, fallback = null) => {
    if (el.id === activeId.value) return '#16a34a'
    if (issueSet.value.has(el.id)) return '#dc2626'
    if (warnSet.value.has(el.id)) return '#d97706'
    if (lowConfidence(el)) return '#7c3aed'
    return fallback || colorOf(el)
}
const dashOf = (el) => {
    if (issueSet.value.has(el.id) || lowConfidence(el)) return `${px(7)} ${px(4)}`
    // A closing wall completed from the outline, not measured (AR scan).
    if (el.meta?.geometry === 'completed') return `${px(10)} ${px(6)}`
    if (el.type === 'room') return `${px(8)} ${px(5)}`
    if (el.type === 'ceiling') return `${px(3)} ${px(4)}`
    return null
}
const fillOf = (el) => {
    if (el.type === 'ceiling') return 'none'
    if (el.type === 'room') return el.id === activeId.value ? 'rgba(22,163,74,0.08)' : 'rgba(22,163,74,0.03)'
    const hex = colorOf(el).replace('#', '')
    const full = hex.length === 3 ? hex.split('').map((c) => c + c).join('') : hex.slice(0, 6)
    const [r, g, b] = [0, 2, 4].map((i) => parseInt(full.slice(i, i + 2), 16) || 0)
    return `rgba(${r},${g},${b},${el.id === activeId.value ? 0.24 : 0.13})`
}
const wallWidth = (el) => Math.max(px(4), Number(el.thickness) || 0)

const boltPath = (p) => {
    const s = px(1)
    const [x, y] = p
    return `M ${x + 1.5 * s} ${y - 6 * s} L ${x - 3.5 * s} ${y + 1 * s} L ${x - 0.2 * s} ${y + 1 * s} L ${x - 1.5 * s} ${y + 6 * s} L ${x + 3.5 * s} ${y - 1 * s} L ${x + 0.2 * s} ${y - 1 * s} Z`
}

// ── Labels and handles ──────────────────────────────────────────────────────

const textWidth = (text) => String(text).length * 6.4 + 14
const labelClass = (el) => ({
    'dc-label--sel': el.id === activeId.value,
    'dc-label--err': issueSet.value.has(el.id),
})

const labels = computed(() => {
    const out = []
    const showDetails = view.s >= 12
    for (const el of wallEls.value) {
        if (!showDetails) break
        const pts = elPoints(el)
        const a = pts[0]
        const b = pts[pts.length - 1]
        const [nx, ny] = outwardNormal(el, elements.value)
        const sp = toScreen([(a[0] + b[0]) / 2, (a[1] + b[1]) / 2])
        const length = formatLength(polylineLength(pts), system.value)
        const text = el.meta?.geometry === 'completed' ? `${length} (${props.labels.completed || 'completed'})` : length
        out.push({ key: `${el.id}:len`, id: el.id, x: sp[0] + nx * 17, y: sp[1] + ny * 17, text, w: textWidth(text), cls: labelClass(el) })
    }
    for (const el of polygonEls.value) {
        if (el.type === 'ceiling') continue
        if (el.type !== 'room' && !showDetails) continue
        const m = measure(el, elements.value, props.typeGeometry)
        const c = toScreen(polygonCentroid(elPoints(el)))
        const area = formatArea(m.gross_area, system.value)
        // An open outline has no floor area: say it is missing, never invent one.
        const roomArea = el.meta?.outline === 'open' ? (props.labels.areaMissing || 'floor area missing - open outline') : area
        const text = el.type === 'room' ? `${el.label || props.labels.room || 'Room'} · ${roomArea}` : `${el.label || ''} ${area}`.trim()
        const offsetY = el.type === 'room' ? -14 : 12
        out.push({ key: `${el.id}:area`, id: el.id, x: c[0], y: c[1] + offsetY, text, w: textWidth(text), cls: { ...labelClass(el), 'dc-label--room': el.type === 'room' } })
    }
    for (const o of openingEls.value) {
        if (!showDetails) break
        const mid = [(o.seg.start[0] + o.seg.end[0]) / 2, (o.seg.start[1] + o.seg.end[1]) / 2]
        const wall = byId.value[o.el.wallId]
        const [nx, ny] = outwardNormal(wall, elements.value)
        const sp = toScreen(mid)
        const text = `${formatLength(o.el.width, system.value)} × ${formatLength(o.el.height, system.value)}`
        out.push({ key: `${o.el.id}:size`, id: o.el.id, x: sp[0] - nx * 17, y: sp[1] - ny * 17, text, w: textWidth(text), cls: { ...labelClass(o.el), 'dc-label--small': true } })
    }
    return out
})

const noteMarks = computed(() => (props.drawing?.notes || []).map((n) => {
    const sp = toScreen([n.x, n.y])
    const text = n.text.length > 22 ? `${n.text.slice(0, 21)}…` : n.text
    return { id: n.id, x: sp[0], y: sp[1], text, w: text.length * 6.3 + 12 }
}))

const draftLabel = computed(() => {
    let a
    let b
    if (draft.wall) {
        a = draft.wall.start
        b = draft.wall.current
        const len = Math.hypot(b[0] - a[0], b[1] - a[1])
        if (len < 0.01) return null
        const sp = toScreen(b)
        const text = formatLength(len, system.value)
        return { x: sp[0] + 18, y: sp[1] - 18, text, w: textWidth(text) }
    }
    if (draft.rect) {
        ;[a, b] = draft.rect
        const sp = toScreen(b)
        const text = `${formatLength(Math.abs(b[0] - a[0]), system.value)} × ${formatLength(Math.abs(b[1] - a[1]), system.value)}`
        return { x: sp[0], y: sp[1] + 22, text, w: textWidth(text) }
    }
    return null
})

const handles = computed(() => {
    const el = byId.value[activeId.value]
    if (!el || geometryOf(el) === 'opening') return []
    return elPoints(el).map((p, i) => {
        const [x, y] = toScreen(p)
        return { key: `${el.id}:${i}`, x, y }
    })
})

/** mdi-arrow-all, drawn inline because SVG children can't host a <v-icon>. */
const MOVE_ICON = 'M13,11H18L16.5,9.5L17.92,8.08L21.84,12L17.92,15.92L16.5,14.5L18,13H13V18L14.5,16.5L15.92,17.92L12,21.84L8.08,17.92L9.5,16.5L11,18V13H6L7.5,14.5L6.08,15.92L2.16,12L6.08,8.08L7.5,9.5L6,11H11V6L9.5,7.5L8.08,6.08L12,2.16L15.92,6.08L14.5,7.5L13,6V11Z'

/**
 * Dragging an element has always worked, it just wasn't visible. The grip sits
 * on the selected element and starts the very same `move` gesture.
 */
const moveHandle = computed(() => {
    // Only with the select tool: with a drawing tool active a tap starts a new
    // element, so a grip there would promise something it can't do.
    if (props.readonly || props.tool !== 'select') return null
    const el = byId.value[activeId.value]
    if (!el) return null
    const geometry = geometryOf(el)
    let anchor = null
    if (geometry === 'opening') {
        const wall = byId.value[el.wallId]
        const seg = wall ? openingSegment(el, wall) : null
        if (!seg) return null
        anchor = [(seg.start[0] + seg.end[0]) / 2, (seg.start[1] + seg.end[1]) / 2]
    } else {
        const pts = elPoints(el)
        if (!pts.length) return null
        anchor = geometry === 'line'
            ? [(pts[0][0] + pts[pts.length - 1][0]) / 2, (pts[0][1] + pts[pts.length - 1][1]) / 2]
            : polygonCentroid(pts)
    }
    const [x, y] = toScreen(anchor)
    // A point element already has a vertex handle where it sits; lift the grip clear of it.
    return { x, y: geometry === 'point' ? y - 28 : y }
})

// ── Snapping ────────────────────────────────────────────────────────────────

function snapPoint(model, { from = null, pool = elements.value, skip = null } = {}) {
    const tol = 12 / view.s
    let best = null
    let bestD = tol
    for (const el of pool) {
        elPoints(el).forEach((v, i) => {
            if (skip && skip === `${el.id}:${i}`) return
            const d = Math.hypot(v[0] - model[0], v[1] - model[1])
            if (d < bestD) {
                best = v
                bestD = d
            }
        })
    }
    if (best) return [best[0], best[1]]

    let p = [model[0], model[1]]
    if (from) {
        const dx = p[0] - from[0]
        const dy = p[1] - from[1]
        let len = Math.hypot(dx, dy)
        if (len > 0) {
            let ang = Math.atan2(dy, dx)
            const step = Math.PI / 4
            const snapped = Math.round(ang / step) * step
            if (Math.abs(ang - snapped) < (7 * Math.PI) / 180) ang = snapped
            if (props.snap) len = Math.max(gridStep.value, Math.round(len / gridStep.value) * gridStep.value)
            p = [from[0] + Math.cos(ang) * len, from[1] + Math.sin(ang) * len]
        }
        return pt(p)
    }
    if (props.snap) p = [Math.round(p[0] / gridStep.value) * gridStep.value, Math.round(p[1] / gridStep.value) * gridStep.value]
    return pt(p)
}

// ── Emitting changes ───────────────────────────────────────────────────────

const emitElements = (nextElements, commit) => {
    emit('change', { ...props.drawing, elements: nextElements }, { commit })
}

const typeDefault = (code, key, fallback) => {
    const v = Number(typeByCode.value[code]?.[key])
    return v > 0 ? v : fallback
}

const withMaterial = (el) => {
    const id = props.defaultMaterial(el.type)
    return id ? { ...el, materialId: id } : el
}

function addWall(a, b) {
    if (Math.hypot(b[0] - a[0], b[1] - a[1]) < 0.05) return
    const room = roomAt(elements.value, [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2])
    const wall = withMaterial({
        id: newElementId('wall'),
        type: props.tool,
        points: [pt(a), pt(b)],
        height: typeDefault(props.tool, 'default_height', 2.438),
        thickness: 0.12,
        ...(room ? { room } : {}),
    })
    emitElements([...elements.value, wall], true)
}

function finishChain() {
    if (!draft.wall) return
    draft.wall = null
    emit('chain-state', false)
}

function addRect(a, b) {
    if (Math.abs(b[0] - a[0]) < 0.1 || Math.abs(b[1] - a[1]) < 0.1) return
    if (props.tool === 'room') {
        const created = makeRoom(a, b, {
            types: props.elementTypes,
            elements: elements.value,
            defaultMaterial: props.defaultMaterial,
            labels: props.labels,
        })
        emitElements([...elements.value, ...created], true)
        emit('select', created[0].id)
        return
    }
    const corners = rectCorners(a, b)
    const room = roomAt(elements.value, polygonCentroid(corners))
    const el = withMaterial({ id: newElementId(props.tool), type: props.tool, points: corners, ...(room ? { room } : {}) })
    emitElements([...elements.value, el], true)
    emit('select', el.id)
}

function placeOpening(model) {
    let best = null
    for (const wall of wallEls.value) {
        const pts = elPoints(wall)
        const proj = projectOnSegment(model, pts[0], pts[pts.length - 1])
        if (proj.dist <= 24 / view.s && (!best || proj.dist < best.proj.dist)) best = { wall, proj }
    }
    if (!best) {
        emit('hint', 'tapOnWall')
        return
    }
    const wallLength = polylineLength(elPoints(best.wall))
    const width = Math.min(typeDefault(props.tool, 'default_width', 0.914), wallLength)
    const height = Math.min(typeDefault(props.tool, 'default_height', 2.032), Number(best.wall.height) || 99)
    const offset = Math.max(0, Math.min(best.proj.along - width / 2, wallLength - width))
    const el = withMaterial({
        id: newElementId(props.tool),
        type: props.tool,
        wallId: best.wall.id,
        offset: r4(offset),
        width: r4(width),
        height: r4(height),
        ...(best.wall.room ? { room: best.wall.room } : {}),
    })
    emitElements([...elements.value, el], true)
    emit('select', el.id)
}

function placePoint(p) {
    const room = roomAt(elements.value, p)
    const el = withMaterial({ id: newElementId(props.tool), type: props.tool, points: [pt(p)], count: 1, ...(room ? { room } : {}) })
    emitElements([...elements.value, el], true)
    emit('select', el.id)
}

// ── Pointer handling ───────────────────────────────────────────────────────

const pointers = new Map()
let gesture = null

/**
 * Start dragging an element. `instant` skips the 4px threshold: the threshold
 * exists so a tap on the element body still counts as a plain select, but the
 * move grip has no other job, so it should follow the finger straight away.
 */
function beginMove(id, model, local, { instant = false } = {}) {
    const el = byId.value[id]
    if (!el) return
    let grab = 0
    if (geometryOf(el) === 'opening') {
        const wall = byId.value[el.wallId]
        if (wall) {
            const pts = elPoints(wall)
            grab = projectOnSegment(model, pts[0], pts[pts.length - 1]).along - (Number(el.offset) || 0)
        }
    }
    gesture = { kind: 'move', id, start: model, startLocal: local, base: elements.value, grab, latest: null, moved: instant }
}

function onDown(ev) {
    if (ev.button !== undefined && ev.button > 0 && ev.pointerType === 'mouse') {
        // Right/middle mouse button pans.
        gesture = { kind: 'pan', start: localPoint(ev), t: { tx: view.tx, ty: view.ty } }
        svgEl.value.setPointerCapture?.(ev.pointerId)
        pointers.set(ev.pointerId, localPoint(ev))
        return
    }
    svgEl.value.setPointerCapture?.(ev.pointerId)
    pointers.set(ev.pointerId, localPoint(ev))

    if (pointers.size === 2) {
        const [p1, p2] = [...pointers.values()]
        draft.rect = null
        if (gesture?.kind === 'handle' || gesture?.kind === 'move') emitElements(gesture.base, false)
        gesture = {
            kind: 'pinch',
            dist: Math.hypot(p2[0] - p1[0], p2[1] - p1[1]) || 1,
            mid: [(p1[0] + p2[0]) / 2, (p1[1] + p2[1]) / 2],
            s: view.s,
            t: { tx: view.tx, ty: view.ty },
        }
        return
    }
    if (pointers.size > 2) return

    const local = localPoint(ev)
    const model = toModel(local)
    const target = ev.target
    const handle = target.closest?.('[data-handle]')
    const moveGrip = target.closest?.('[data-move]')
    const dim = target.closest?.('[data-dim]')
    const elNode = target.closest?.('[data-id]')
    const noteNode = target.closest?.('[data-note]')

    if (noteNode) {
        emit('note-click', noteNode.getAttribute('data-note'))
        return
    }
    if (props.readonly) {
        if (elNode) emit('select', elNode.getAttribute('data-id'))
        gesture = { kind: 'pan', start: local, t: { tx: view.tx, ty: view.ty } }
        return
    }

    if (props.tool === 'select') {
        if (moveGrip && props.selectedId) {
            beginMove(props.selectedId, model, local, { instant: true })
            return
        }
        if (handle) {
            const [id, index] = handle.getAttribute('data-handle').split(':')
            const el = byId.value[id]
            gesture = { kind: 'handle', id, index: Number(index), from: elPoints(el)[Number(index)], base: elements.value, latest: null }
            return
        }
        if (dim) {
            const id = dim.getAttribute('data-dim')
            emit('select', id)
            emit('dimension', id)
            return
        }
        if (elNode) {
            const id = elNode.getAttribute('data-id')
            emit('select', id)
            beginMove(id, model, local)
            return
        }
        emit('select', null)
        gesture = { kind: 'pan', start: local, t: { tx: view.tx, ty: view.ty } }
        return
    }

    if (props.tool === 'note') {
        emit('add-note', pt(model))
        return
    }

    switch (toolKind.value) {
        case 'line': {
            const p = snapPoint(model, { from: draft.wall?.start })
            if (!draft.wall) {
                draft.wall = { start: p, current: p, first: p }
                emit('chain-state', true)
            } else {
                addWall(draft.wall.start, p)
                const closes = Math.hypot(p[0] - draft.wall.first[0], p[1] - draft.wall.first[1]) < 0.01 && Math.hypot(p[0] - draft.wall.start[0], p[1] - draft.wall.start[1]) > 0.05
                if (closes) finishChain()
                else draft.wall = { ...draft.wall, start: p, current: p }
            }
            break
        }
        case 'polygon': {
            const p = snapPoint(model)
            draft.rect = [p, p]
            gesture = { kind: 'rect' }
            break
        }
        case 'opening':
            placeOpening(model)
            break
        case 'point':
            placePoint(snapPoint(model))
            break
    }
}

function onMove(ev) {
    const local = localPoint(ev)
    const model = toModel(local)

    if (!pointers.has(ev.pointerId)) {
        if (draft.wall) draft.wall = { ...draft.wall, current: snapPoint(model, { from: draft.wall.start }) }
        return
    }
    pointers.set(ev.pointerId, local)
    if (!gesture) {
        if (draft.wall) draft.wall = { ...draft.wall, current: snapPoint(model, { from: draft.wall.start }) }
        return
    }

    switch (gesture.kind) {
        case 'pinch': {
            if (pointers.size < 2) return
            const [p1, p2] = [...pointers.values()]
            const dist = Math.hypot(p2[0] - p1[0], p2[1] - p1[1]) || 1
            const mid = [(p1[0] + p2[0]) / 2, (p1[1] + p2[1]) / 2]
            const s = clamp(gesture.s * (dist / gesture.dist), MIN_SCALE, MAX_SCALE)
            const anchor = [(gesture.mid[0] - gesture.t.tx) / gesture.s, (gesture.mid[1] - gesture.t.ty) / gesture.s]
            view.s = s
            view.tx = mid[0] - anchor[0] * s
            view.ty = mid[1] - anchor[1] * s
            break
        }
        case 'pan':
            view.tx = gesture.t.tx + local[0] - gesture.start[0]
            view.ty = gesture.t.ty + local[1] - gesture.start[1]
            break
        case 'handle': {
            const to = snapPoint(model, { pool: gesture.base, skip: `${gesture.id}:${gesture.index}` })
            const next = clampOpenings(moveLinked(gesture.base, [{ from: gesture.from, to }]))
            gesture.latest = next
            emitElements(next, false)
            break
        }
        case 'move': {
            if (!gesture.moved && Math.hypot(local[0] - gesture.startLocal[0], local[1] - gesture.startLocal[1]) < 4) return
            gesture.moved = true
            const base = gesture.base
            const el = base.find((e) => e.id === gesture.id)
            if (!el) return
            let next
            if (geometryOf(el) === 'opening') {
                const wall = base.find((e) => e.id === el.wallId)
                if (!wall) return
                const pts = elPoints(wall)
                const length = polylineLength(pts)
                const along = projectOnSegment(model, pts[0], pts[pts.length - 1]).along
                const offset = Math.max(0, Math.min(along - gesture.grab, length - (Number(el.width) || 0)))
                next = base.map((e) => (e.id === el.id ? { ...e, offset: r4(offset) } : e))
            } else {
                let dx = model[0] - gesture.start[0]
                let dy = model[1] - gesture.start[1]
                if (props.snap) {
                    dx = Math.round(dx / gridStep.value) * gridStep.value
                    dy = Math.round(dy / gridStep.value) * gridStep.value
                }
                next = el.type === 'room'
                    ? translateGroup(base, el.id, dx, dy)
                    : base.map((e) => (e.id === el.id ? translateElement(e, dx, dy) : e))
            }
            gesture.latest = next
            emitElements(next, false)
            break
        }
        case 'rect':
            if (draft.rect) draft.rect = [draft.rect[0], snapPoint(model)]
            break
    }
}

function onUp(ev) {
    pointers.delete(ev.pointerId)
    if (!gesture) return
    if (gesture.kind === 'pinch') {
        if (pointers.size < 2) gesture = null
        return
    }
    if ((gesture.kind === 'handle' || gesture.kind === 'move') && gesture.latest) {
        emitElements(gesture.latest, true)
    } else if (gesture.kind === 'rect' && draft.rect) {
        const [a, b] = draft.rect
        draft.rect = null
        addRect(a, b)
    }
    gesture = null
}

function onCancel(ev) {
    pointers.delete(ev.pointerId)
    if (gesture?.kind === 'handle' || gesture?.kind === 'move') emitElements(gesture.base, false)
    draft.rect = null
    gesture = null
}

function onDblClick() {
    if (draft.wall) finishChain()
}

function onWheel(ev) {
    const local = localPoint(ev)
    zoomAt(local, Math.exp(-ev.deltaY * 0.0015))
}

// ── View control ───────────────────────────────────────────────────────────

const clamp = (v, min, max) => Math.max(min, Math.min(max, v))

function zoomAt(local, factor) {
    const s = clamp(view.s * factor, MIN_SCALE, MAX_SCALE)
    const anchor = toModel(local)
    view.s = s
    view.tx = local[0] - anchor[0] * s
    view.ty = local[1] - anchor[1] * s
}

function zoomBy(factor) {
    zoomAt([size.w / 2, size.h / 2], factor)
}

/** The view that shows the whole drawing inside a w × h canvas. */
function fitView(w, h) {
    const notes = (props.drawing?.notes || []).map((n) => [n.x, n.y])
    const b = boundsOf(elements.value, notes)
    if (!b) return { s: 40, tx: w / 2, ty: h / 2 }

    const pad = 70
    const bw = Math.max(b.maxX - b.minX, 1)
    const bh = Math.max(b.maxY - b.minY, 1)
    const s = clamp(Math.min((w - pad * 2) / bw, (h - pad * 2) / bh), MIN_SCALE, 160)
    return { s, tx: w / 2 - ((b.minX + b.maxX) / 2) * s, ty: h / 2 - ((b.minY + b.maxY) / 2) * s }
}

function fit() {
    Object.assign(view, fitView(size.w, size.h))
}

function centerOn(id) {
    const el = byId.value[id]
    if (!el) return
    let pts = elPoints(el)
    if (!pts.length && el.wallId && byId.value[el.wallId]) {
        const seg = openingSegment(el, byId.value[el.wallId])
        pts = seg ? [seg.start, seg.end] : []
    }
    if (!pts.length) return
    const c = polygonCentroid(pts)
    view.tx = size.w / 2 - c[0] * view.s
    view.ty = size.h / 2 - c[1] * view.s
}

// ── Snapshot for the PDF appendix ──────────────────────────────────────────

/**
 * The drawing is vector data that only this component knows how to draw, so
 * the quote PDF gets a picture of it from here: the live <svg> is serialised,
 * rasterised to a PNG and uploaded (see the quote store). The export box has a
 * fixed, landscape-ish shape so the appendix looks the same whatever device
 * drew it, and the whole drawing is fitted into it.
 */
const SNAPSHOT_W = 1200
const SNAPSHOT_H = 860
const SNAPSHOT_SCALE = 2
const SVG_NS = 'http://www.w3.org/2000/svg'

/** Scoped styles do not travel with a serialised node, so they travel inline. */
const SNAPSHOT_CSS = `
text { font-family: Arial, 'Helvetica Neue', Helvetica, sans-serif; }
.dc-label rect { fill: rgba(255,255,255,0.94); stroke: #d1d5db; stroke-width: 1; }
.dc-label text { font-size: 11.5px; font-weight: 600; fill: #1f2937; }
.dc-label--small text { font-size: 10.5px; fill: #4b5563; }
.dc-label--room rect { fill: rgba(240,253,244,0.95); stroke: #86efac; }
.dc-label--room text { fill: #166534; }
.dc-label--err rect { stroke: #dc2626; fill: #fef2f2; }
.dc-note rect { fill: #fef9c3; stroke: #eab308; }
.dc-note text { font-size: 11px; fill: #713f12; }
`

function exportMarkup() {
    const node = svgEl.value.cloneNode(true)
    node.setAttribute('xmlns', SVG_NS)
    node.setAttribute('width', SNAPSHOT_W)
    node.setAttribute('height', SNAPSHOT_H)
    node.removeAttribute('role')
    node.removeAttribute('aria-label')
    // Editing chrome has no place in a document appendix, and the graph-paper
    // grid is both noise on a printed page and most of the file size.
    node.querySelectorAll('.dc-grid, .dc-handle, .dc-move, .dc-label--draft').forEach((el) => el.remove())
    const style = document.createElementNS(SVG_NS, 'style')
    style.textContent = SNAPSHOT_CSS
    node.insertBefore(style, node.firstChild)
    return new XMLSerializer().serializeToString(node)
}

function rasterize(markup) {
    return new Promise((resolve) => {
        const img = new Image()
        img.onload = () => {
            try {
                const canvas = document.createElement('canvas')
                canvas.width = SNAPSHOT_W * SNAPSHOT_SCALE
                canvas.height = SNAPSHOT_H * SNAPSHOT_SCALE
                const ctx = canvas.getContext('2d')
                ctx.fillStyle = '#ffffff'
                ctx.fillRect(0, 0, canvas.width, canvas.height)
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height)
                resolve(canvas.toDataURL('image/png'))
            } catch {
                resolve(null)
            }
        }
        img.onerror = () => resolve(null)
        img.src = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(markup)}`
    })
}

/**
 * A PNG data URL of the whole drawing, or null when there is nothing to show.
 *
 * The export view is applied and taken back within the same microtask, so the
 * browser never paints it: the user's own pan and zoom are untouched.
 */
async function snapshot() {
    if (!svgEl.value || !elements.value.length) return null

    const prevView = { tx: view.tx, ty: view.ty, s: view.s }
    const prevSize = { w: size.w, h: size.h }
    let markup = null
    try {
        exporting.value = true
        size.w = SNAPSHOT_W
        size.h = SNAPSHOT_H
        Object.assign(view, fitView(SNAPSHOT_W, SNAPSHOT_H))
        await nextTick()
        markup = exportMarkup()
    } catch {
        markup = null
    } finally {
        exporting.value = false
        size.w = prevSize.w
        size.h = prevSize.h
        Object.assign(view, prevView)
        await nextTick()
    }

    return markup ? rasterize(markup) : null
}

defineExpose({ fit, zoomBy, centerOn, finishChain, snapshot })

watch(() => props.tool, () => {
    finishChain()
    draft.rect = null
})

watch(() => elements.value.length, (n, old) => {
    if (!fitted && n > 0) {
        fitted = true
        fit()
    } else if (old === 0 && n > 0 && !gesture) {
        fit()
    }
})

let resizeObserver = null
onMounted(() => {
    resizeObserver = new ResizeObserver((entries) => {
        const rect = entries[0].contentRect
        const firstSize = size.w === 600 && size.h === 400
        size.w = Math.max(200, Math.round(rect.width))
        size.h = Math.max(200, Math.round(rect.height))
        if (firstSize || !fitted) {
            fit()
            fitted = elements.value.length > 0
        }
    })
    resizeObserver.observe(wrapEl.value)
})
onBeforeUnmount(() => resizeObserver?.disconnect())
</script>

<style scoped>
.dc {
    position: relative;
    width: 100%;
    height: 100%;
    overflow: hidden;
    touch-action: none;
    user-select: none;
    -webkit-user-select: none;
    background: #fbfcfd;
}

.dc-svg {
    display: block;
    cursor: default;
}

.dc--line .dc-svg,
.dc--polygon .dc-svg,
.dc--point .dc-svg,
.dc--opening .dc-svg,
.dc--note .dc-svg {
    cursor: crosshair;
}

.dc-el {
    cursor: pointer;
}

.dc--readonly .dc-el {
    cursor: default;
}

.dc-label rect {
    fill: rgba(255, 255, 255, 0.94);
    stroke: #d1d5db;
    stroke-width: 1;
}

.dc-label text {
    font-size: 11.5px;
    font-weight: 600;
    fill: #1f2937;
    font-family: 'Assistant', 'Segoe UI', Arial, sans-serif;
    pointer-events: none;
}

.dc-label {
    cursor: pointer;
}

.dc-label--small text {
    font-size: 10.5px;
    fill: #4b5563;
}

.dc-label--room rect {
    fill: rgba(240, 253, 244, 0.95);
    stroke: #86efac;
}

.dc-label--room text {
    fill: #166534;
}

.dc-label--sel rect {
    stroke: #16a34a;
    stroke-width: 1.5;
}

.dc-label--err rect {
    stroke: #dc2626;
    fill: #fef2f2;
}

.dc-label--draft rect {
    fill: #16a34a;
    stroke: none;
}

.dc-label--draft text {
    fill: #fff;
}

.dc-note rect {
    fill: #fef9c3;
    stroke: #eab308;
}

.dc-note text {
    font-size: 11px;
    fill: #713f12;
    pointer-events: none;
}

.dc-note {
    cursor: pointer;
}

.dc-handle {
    fill: #ffffff;
    stroke: #16a34a;
    stroke-width: 2.5;
    cursor: grab;
}

.dc-move {
    cursor: move;
}

.dc-move circle {
    fill: #16a34a;
    stroke: #ffffff;
    stroke-width: 2.5;
}

.dc-move path {
    fill: #ffffff;
    pointer-events: none;
}

.dc-move:active circle {
    fill: #15803d;
}

.dc-zoom {
    position: absolute;
    inset-inline-end: 10px;
    top: 10px;
    display: flex;
    flex-direction: column;
    background: #fff;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.12);
    overflow: hidden;
}

.dc-zoom button {
    width: 36px;
    height: 34px;
    border: none;
    border-radius: 0;
    background: none;
    padding: 0;
    color: #374151;
    cursor: pointer;
}

.dc-zoom button + button {
    border-top: 1px solid #f0f1f3;
}
</style>
