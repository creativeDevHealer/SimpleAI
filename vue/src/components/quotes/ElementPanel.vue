<template>
    <div ref="rootEl" class="ep">
        <div class="ep-head">
            <span class="ep-icon" :style="{ '--c': type?.color || '#6b7280' }"><v-icon size="20">{{ type?.icon || 'mdi-shape-outline' }}</v-icon></span>
            <div class="ep-title">
                <div class="ep-type">{{ typeName }}</div>
                <input class="ep-label" :value="element.label || ''" :placeholder="$t('quotes.drawing.panel.labelPlaceholder')"
                    :disabled="readonly" @change="patch({ label: $event.target.value })" />
            </div>
            <v-btn icon size="small" variant="text" :aria-label="$t('common.close')" @click="close"><v-icon>mdi-close</v-icon></v-btn>
        </div>

        <div v-if="!readonly" class="ep-hint">
            <v-icon size="15">mdi-arrow-all</v-icon>
            <span>{{ $t('quotes.drawing.panel.moveHint') }}</span>
        </div>

        <div v-if="issues.length" class="ep-issues">
            <div v-for="(issue, i) in issues" :key="i" class="ep-issue" :class="`ep-issue--${issue.level}`">
                <v-icon size="16">{{ issue.level === 'error' ? 'mdi-alert-circle' : 'mdi-alert' }}</v-icon>
                <span>{{ issueText(issue) }}</span>
            </div>
        </div>

        <div v-if="element.meta?.confidence != null" class="ep-ai">
            <v-icon size="16">mdi-creation</v-icon>
            {{ $t('quotes.drawing.panel.aiConfidence', { pct: Math.round(element.meta.confidence * 100) }) }}
            <span v-if="element.meta.material_hint" class="ep-ai-hint">· “{{ element.meta.material_hint }}”</span>
        </div>

        <!-- Dimensions -->
        <section class="ep-section">
            <h4>{{ $t('quotes.drawing.panel.dimensions') }}</h4>
            <div class="ep-grid">
                <template v-if="geometry === 'line'">
                    <LengthInput :model-value="lineLength" :system="system" :label="$t('quotes.drawing.panel.length')" :disabled="readonly" @update:model-value="setLineLength" />
                    <LengthInput :model-value="element.height || 0" :system="system" :label="$t('quotes.drawing.panel.height')" :disabled="readonly" @update:model-value="patch({ height: $event })" />
                    <LengthInput :model-value="element.thickness || 0" :system="system" :label="$t('quotes.drawing.panel.thickness')" :disabled="readonly" @update:model-value="patch({ thickness: $event })" />
                </template>
                <template v-else-if="geometry === 'opening'">
                    <LengthInput :model-value="element.width || 0" :system="system" :label="$t('quotes.drawing.panel.width')" :disabled="readonly" @update:model-value="setOpening({ width: $event })" />
                    <LengthInput :model-value="element.height || 0" :system="system" :label="$t('quotes.drawing.panel.height')" :disabled="readonly" @update:model-value="patch({ height: $event })" />
                    <LengthInput :model-value="element.offset || 0" :system="system" :label="$t('quotes.drawing.panel.offset')" :disabled="readonly" @update:model-value="setOpening({ offset: $event })" />
                </template>
                <template v-else-if="geometry === 'polygon'">
                    <template v-if="rect">
                        <LengthInput :model-value="rect.w" :system="system" :label="$t('quotes.drawing.panel.width')" :disabled="readonly" :min="0.05" @update:model-value="setRect({ w: $event })" />
                        <LengthInput :model-value="rect.h" :system="system" :label="$t('quotes.drawing.panel.depth')" :disabled="readonly" :min="0.05" @update:model-value="setRect({ h: $event })" />
                    </template>
                    <LengthInput v-if="element.type !== 'room'" :model-value="element.thickness || 0" :system="system" :label="$t('quotes.drawing.panel.thickness')" :disabled="readonly" @update:model-value="patch({ thickness: $event })" />
                    <LengthInput v-else :model-value="element.height || 0" :system="system" :label="$t('quotes.drawing.panel.height')" :disabled="readonly" @update:model-value="patch({ height: $event })" />
                </template>
                <template v-else-if="geometry === 'point'">
                    <v-text-field :model-value="element.count ?? 1" type="number" min="1" :label="$t('quotes.drawing.panel.count')"
                        variant="outlined" density="compact" hide-details :disabled="readonly"
                        @change="patch({ count: Math.max(1, parseInt($event.target.value, 10) || 1) })" />
                </template>
            </div>
            <div v-if="measurement" class="ep-measure">{{ measurement }}</div>
            <!-- Where an AR-measured element's numbers came from -->
            <p v-for="note in provenanceNotes" :key="note" class="ep-provenance">
                <v-icon size="14" color="#b45309">mdi-information-outline</v-icon>{{ note }}
            </p>
        </section>

        <!-- Room assignment -->
        <section v-if="element.type !== 'room' && rooms.length" class="ep-section">
            <h4>{{ $t('quotes.drawing.panel.room') }}</h4>
            <v-select :model-value="element.room || null" :items="roomOptions" item-title="title" item-value="value"
                variant="outlined" density="compact" hide-details :disabled="readonly" @update:model-value="patch({ room: $event || undefined })" />
        </section>

        <!-- Materials (panel 3.1.2) -->
        <section v-if="isPriced" class="ep-section">
            <h4>{{ $t('quotes.drawing.panel.material') }}</h4>
            <div v-if="!materials.length" class="ep-empty">{{ $t('quotes.drawing.panel.noMaterials') }}</div>
            <div v-else class="ep-materials" role="radiogroup">
                <button v-for="m in materials" :key="m.id" type="button" class="ep-material"
                    :class="{ 'ep-material--on': Number(element.materialId) === m.id }" role="radio"
                    :aria-checked="Number(element.materialId) === m.id" :disabled="readonly" @click="patch({ materialId: m.id })">
                    <span class="ep-radio" />
                    <span class="ep-material-name">{{ materialName(m) }}</span>
                    <span class="ep-material-price">
                        <template v-if="m.sale_price > 0">{{ formatMoney(m.sale_price, currency, locale) }}/{{ unitLabel(m.unit, locale) }}</template>
                        <template v-else><span class="ep-no-price">{{ $t('quotes.drawing.panel.noPrice') }}</span></template>
                    </span>
                </button>
            </div>
        </section>

        <section class="ep-section">
            <h4>{{ $t('quotes.drawing.panel.note') }}</h4>
            <v-textarea :model-value="element.note || ''" rows="2" auto-grow variant="outlined" density="compact" hide-details
                :disabled="readonly" :placeholder="$t('quotes.drawing.panel.notePlaceholder')" @change="patch({ note: $event.target.value })" />
        </section>

        <div class="ep-actions">
            <v-btn v-if="!readonly" variant="text" color="error" prepend-icon="mdi-delete-outline" @click="remove">{{ $t('common.delete') }}</v-btn>
            <span v-else />
            <v-btn color="primary" variant="flat" prepend-icon="mdi-check" @click="close">{{ $t('quotes.drawing.panel.done') }}</v-btn>
        </div>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import LengthInput from './LengthInput.vue'
import { measure, points as elPoints, polylineLength } from '@/utils/quoteCalc'
import { formatArea, formatLength, formatMoney, unitLabel } from '@/utils/quoteUnits'

/**
 * Panel 3.1.2: the selected element's size, room, material and note.
 */
const props = defineProps({
    element: { type: Object, required: true },
    type: { type: Object, default: null },
    elements: { type: Array, default: () => [] },
    materials: { type: Array, default: () => [] },
    typeGeometry: { type: Object, default: () => ({}) },
    system: { type: String, default: 'imperial' },
    locale: { type: String, default: 'en' },
    currency: { type: String, default: 'USD' },
    issues: { type: Array, default: () => [] },
    readonly: { type: Boolean, default: false },
})
const emit = defineEmits(['update', 'delete', 'close'])
const { t } = useI18n()

const rootEl = ref(null)

/**
 * Every field in this panel applies on blur (@change / LengthInput's blur
 * commit). Leaving the panel while a field still has focus would throw the last
 * keystrokes away, so blurring first replays them as a normal change event.
 */
function commitPending() {
    const active = document.activeElement
    if (active && rootEl.value?.contains(active) && typeof active.blur === 'function') active.blur()
}

function close() {
    commitPending()
    emit('close')
}

function remove() {
    commitPending()
    emit('delete')
}

const geometry = computed(() => props.typeGeometry[props.element.type] || props.type?.geometry)
const isPriced = computed(() => props.type ? props.type.is_priced : props.element.type !== 'room')
const typeName = computed(() => {
    if (!props.type) return props.element.type
    return props.locale === 'he' && props.type.name_he ? props.type.name_he : props.type.name_en
})
const materialName = (m) => (props.locale === 'he' && m.name_he ? m.name_he : m.name_en)

// AR scans mark what was not measured directly (client's spec, sections 10-12).
const provenanceNotes = computed(() => {
    const meta = props.element?.meta || {}
    const notes = []
    if (meta.height_source === 'default') notes.push(t('quotes.drawing.panel.heightDefault'))
    if (meta.geometry === 'completed') notes.push(t('quotes.drawing.panel.wallCompleted'))
    if (meta.outline === 'open') notes.push(t('quotes.drawing.panel.outlineOpen'))
    if (Array.isArray(meta.computed_points) && meta.computed_points.length) {
        notes.push(t('quotes.drawing.panel.computedCorners', { n: meta.computed_points.length }))
    }
    if (Number.isFinite(meta.elevation_m)) {
        notes.push(t('quotes.drawing.panel.elevation', { m: meta.elevation_m.toFixed(2) }))
    }
    return notes
})

const rooms = computed(() => props.elements.filter((e) => e.type === 'room'))
const roomOptions = computed(() => [
    { title: t('quotes.drawing.panel.noRoom'), value: null },
    ...rooms.value.map((r) => ({ title: r.label || t('quotes.drawing.roomDefault'), value: r.id })),
])

const lineLength = computed(() => polylineLength(elPoints(props.element)))

/** Width/depth of an axis-aligned rectangle (the shape the rectangle tools draw). */
const rect = computed(() => {
    const pts = elPoints(props.element)
    if (pts.length !== 4) return null
    const xs = [...new Set(pts.map((p) => Math.round(p[0] * 1000)))]
    const ys = [...new Set(pts.map((p) => Math.round(p[1] * 1000)))]
    if (xs.length !== 2 || ys.length !== 2) return null
    const minX = Math.min(...pts.map((p) => p[0]))
    const minY = Math.min(...pts.map((p) => p[1]))
    return { x: minX, y: minY, w: Math.abs(xs[1] - xs[0]) / 1000, h: Math.abs(ys[1] - ys[0]) / 1000 }
})

const measurement = computed(() => {
    const m = measure(props.element, props.elements, props.typeGeometry)
    switch (geometry.value) {
        case 'line':
            return t('quotes.drawing.panel.wallSummary', {
                gross: formatArea(m.gross_area, props.system),
                openings: formatArea(m.openings_area, props.system),
                net: formatArea(m.net_area, props.system),
            })
        case 'polygon':
            return t('quotes.drawing.panel.areaSummary', {
                area: formatArea(m.gross_area, props.system),
                perimeter: formatLength(m.perimeter, props.system),
            })
        case 'opening':
            return formatArea(m.gross_area, props.system)
        default:
            return ''
    }
})

const patch = (changes) => emit('update', changes)

/** Resize a wall from its start point, keeping its direction. */
const setLineLength = (length) => {
    const pts = elPoints(props.element)
    if (pts.length < 2 || length <= 0) return
    const [a, b] = [pts[0], pts[pts.length - 1]]
    const current = Math.hypot(b[0] - a[0], b[1] - a[1]) || 1
    const ux = (b[0] - a[0]) / current
    const uy = (b[1] - a[1]) / current
    emit('update', { points: [a, [round4(a[0] + ux * length), round4(a[1] + uy * length)]] }, { from: b, to: [a[0] + ux * length, a[1] + uy * length] })
}

const setOpening = (changes) => {
    const wall = props.elements.find((e) => e.id === props.element.wallId)
    const wallLength = wall ? polylineLength(elPoints(wall)) : Infinity
    const width = Math.min(changes.width ?? props.element.width ?? 0, wallLength)
    const offset = Math.max(0, Math.min(changes.offset ?? props.element.offset ?? 0, wallLength - width))
    emit('update', { width: round4(width), offset: round4(offset) })
}

const setRect = ({ w, h }) => {
    const r = rect.value
    if (!r) return
    const nw = w ?? r.w
    const nh = h ?? r.h
    emit('update', {
        points: [[r.x, r.y], [round4(r.x + nw), r.y], [round4(r.x + nw), round4(r.y + nh)], [r.x, round4(r.y + nh)]],
    }, { rect: { from: r, to: { ...r, w: nw, h: nh } } })
}

const round4 = (v) => Math.round(v * 10000) / 10000

const issueText = (issue) => t(`quotes.issues.${issue.code}`, { unit: issue.params?.unit || '', ...issue.params })
</script>

<style scoped>
.ep {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.ep-head {
    display: flex;
    align-items: center;
    gap: 10px;
}

.ep-icon {
    width: 38px;
    height: 38px;
    border-radius: 10px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    color: var(--c);
    background: color-mix(in srgb, var(--c) 15%, white);
}

.ep-title {
    flex: 1;
    min-width: 0;
}

.ep-type {
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #6b7280;
}

.ep-label {
    width: 100%;
    border: none;
    border-bottom: 1px dashed #d1d5db;
    padding: 2px 0;
    font-size: 16px;
    font-weight: 700;
    color: #111827;
    background: transparent;
    outline: none;
}

.ep-label:focus {
    border-bottom-color: #22c55e;
}

.ep-hint {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 12px;
    color: #4b5563;
    background: #f0fdf4;
    border-radius: 8px;
    padding: 5px 8px;
}

.ep-issues {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.ep-issue {
    display: flex;
    gap: 6px;
    align-items: flex-start;
    font-size: 13px;
    padding: 6px 8px;
    border-radius: 8px;
}

.ep-issue--error {
    background: #fef2f2;
    color: #b91c1c;
}

.ep-issue--warning {
    background: #fffbeb;
    color: #b45309;
}

.ep-ai {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 12.5px;
    color: #7c3aed;
    background: #f5f3ff;
    border-radius: 8px;
    padding: 6px 8px;
}

.ep-ai-hint {
    color: #6b7280;
}

.ep-section h4 {
    margin: 0 0 6px;
    font-size: 12px;
    font-weight: 700;
    color: #374151;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.ep-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(110px, 1fr));
    gap: 8px;
}

.ep-measure {
    margin-top: 6px;
    font-size: 12.5px;
    color: #4b5563;
}

.ep-empty {
    font-size: 13px;
    color: #9ca3af;
}

.ep-materials {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.ep-material {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    padding: 9px 10px;
    border: 1.5px solid #e5e7eb;
    border-radius: 10px;
    background: #fff;
    text-align: start;
    color: #111827;
    font-size: 13.5px;
    cursor: pointer;
}

.ep-material--on {
    border-color: #22c55e;
    background: #f0fdf4;
}

.ep-radio {
    width: 16px;
    height: 16px;
    border-radius: 50%;
    border: 2px solid #9ca3af;
    flex-shrink: 0;
}

.ep-material--on .ep-radio {
    border-color: #16a34a;
    box-shadow: inset 0 0 0 3px #fff;
    background: #16a34a;
}

.ep-material-name {
    flex: 1;
    min-width: 0;
}

.ep-material-price {
    font-size: 12px;
    color: #4b5563;
    white-space: nowrap;
}

.ep-no-price {
    color: #d97706;
    font-weight: 600;
}

/* Sticky so Done and Delete stay reachable in the mobile bottom sheet, which
   scrolls inside a 55vh box. */
.ep-actions {
    position: sticky;
    bottom: 0;
    z-index: 1;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 8px 0 2px;
    background: #fff;
    border-top: 1px solid #f0f1f3;
}
</style>
