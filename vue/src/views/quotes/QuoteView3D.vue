<template>
    <div class="q3" :style="layoutStyle">
        <!-- Top bar -->
        <div class="q3-bar">
            <div class="q3-title">
                <div class="q3-project">{{ store.quote?.title || $t('quotes.untitled') }}</div>
                <div class="q3-sub">
                    <span>{{ $t('quotes.view3d.title') }}</span>
                    <SaveStatus :state="store.saveState" />
                </div>
            </div>
            <div class="q3-actions">
                <v-btn v-if="canEdit" icon size="small" variant="text" :disabled="!history.length" :title="$t('quotes.drawing.undo')" @click="undo"><v-icon>mdi-undo</v-icon></v-btn>
                <v-btn icon size="small" variant="text" :title="$t('quotes.view3d.share')" :disabled="!hasModel" @click="sharePicture"><v-icon>mdi-camera-outline</v-icon></v-btn>
            </div>
        </div>

        <div class="q3-body">
            <div ref="hostRef" class="q3-canvas" />

            <div v-if="store.loading && !store.quote" class="q3-center"><v-progress-circular indeterminate color="primary" /></div>

            <!-- Nothing to show yet -->
            <div v-else-if="!hasModel" class="q3-center q3-empty">
                <v-icon size="44" color="#9ca3af">mdi-cube-outline</v-icon>
                <p>{{ $t('quotes.view3d.empty') }}</p>
                <div class="q3-empty-actions">
                    <v-btn variant="flat" color="primary" prepend-icon="mdi-draw" :to="`/quotes/${quoteUuid}/drawing`">{{ $t('quotes.view3d.emptyDraw') }}</v-btn>
                    <v-btn variant="tonal" prepend-icon="mdi-cube-scan" :to="`/quotes/${quoteUuid}/scan`">{{ $t('quotes.view3d.emptyScan') }}</v-btn>
                </div>
            </div>

            <div v-else-if="noWebgl" class="q3-center q3-empty">
                <v-icon size="44" color="#9ca3af">mdi-monitor-off</v-icon>
                <p>{{ $t('quotes.view3d.noWebgl') }}</p>
            </div>

            <div v-if="hasModel && !noWebgl && !ready" class="q3-center"><v-progress-circular indeterminate color="primary" /></div>

            <!-- Controls only once the model is built: a finish picked before
                 the rooms are known would land on every room. -->
            <template v-if="hasModel && !noWebgl && ready">
                <!-- View mode and rooms, over the picture -->
                <div class="q3-top">
                    <div class="q3-modes" role="tablist">
                        <button v-for="m in modes" :key="m.key" type="button" role="tab" class="q3-mode"
                            :class="{ 'q3-mode--on': mode === m.key }" :aria-selected="mode === m.key" @click="setMode(m.key)">
                            <v-icon size="16">{{ m.icon }}</v-icon>{{ m.label }}
                        </button>
                    </div>
                    <div v-if="rooms.length > 1" class="q3-rooms">
                        <button v-for="r in rooms" :key="r.id" type="button" class="q3-room"
                            :class="{ 'q3-room--on': mode === 'inside' && currentRoom === r.id }" @click="goRoom(r.id)">
                            <v-icon size="14">mdi-door-open</v-icon>{{ r.label || $t('quotes.drawing.roomDefault') }}
                        </button>
                    </div>
                </div>

                <transition name="q3-fade">
                    <div v-if="showHint" class="q3-hint">
                        <v-icon size="44">mdi-gesture-swipe-horizontal</v-icon>
                        <span>{{ mode === 'inside' ? $t('quotes.view3d.dragHint') : $t('quotes.view3d.orbitHint') }}</span>
                    </div>
                </transition>

                <!-- Finishes: what the room is dressed in, and what it costs -->
                <div v-if="canEdit && tabs.length" ref="panelRef" class="q3-panel" :class="{ 'q3-panel--closed': !panelOpen }">
                    <button type="button" class="q3-grip" :aria-label="$t('quotes.view3d.finishes')" @click="panelOpen = !panelOpen">
                        <v-icon size="18">{{ panelOpen ? 'mdi-chevron-down' : 'mdi-chevron-up' }}</v-icon>
                        <span>{{ $t('quotes.view3d.finishes') }}</span>
                    </button>

                    <template v-if="panelOpen">
                        <div class="q3-row">
                            <div class="q3-scope" :aria-label="$t('quotes.view3d.appliesTo')">
                                <button v-if="picked" type="button" class="q3-chip" :class="{ 'q3-chip--on': scope === 'element' }" @click="scope = 'element'">
                                    <v-icon size="13">mdi-cursor-default-click-outline</v-icon>{{ pickedLabel }}
                                </button>
                                <button v-if="rooms.length" type="button" class="q3-chip" :class="{ 'q3-chip--on': scope === 'room' }" @click="scope = 'room'">
                                    {{ currentRoomLabel }}
                                </button>
                                <button type="button" class="q3-chip" :class="{ 'q3-chip--on': scope === 'all' }" @click="scope = 'all'">
                                    {{ $t('quotes.view3d.scopeAll') }}
                                </button>
                            </div>
                            <div class="q3-kinds">
                                <button type="button" class="q3-kind" :class="{ 'q3-kind--on': kind === 'material' }" @click="kind = 'material'">{{ $t('quotes.view3d.material') }}</button>
                                <button type="button" class="q3-kind" :class="{ 'q3-kind--on': kind === 'color' }" @click="kind = 'color'">{{ $t('quotes.view3d.colour') }}</button>
                            </div>
                        </div>

                        <div class="q3-swatches">
                            <template v-if="kind === 'material'">
                                <div v-if="!tabMaterials.length" class="q3-muted">{{ $t('quotes.view3d.noMaterials') }}</div>
                                <button v-for="m in tabMaterials" :key="m.id" type="button" class="q3-swatch"
                                    :class="{ 'q3-swatch--on': currentMaterialId === m.id }" :disabled="!targets.length" @click="applyMaterial(m)">
                                    <span class="q3-swatch-img" :style="{ backgroundImage: `url(${swatch(m)})` }" />
                                    <span class="q3-swatch-name">{{ materialName(m) }}</span>
                                    <span class="q3-swatch-price">{{ m.sale_price > 0 ? `${money(m.sale_price)}/${unitLabel(m.unit, store.locale)}` : $t('quotes.drawing.panel.noPrice') }}</span>
                                </button>
                            </template>
                            <template v-else>
                                <button type="button" class="q3-swatch" :class="{ 'q3-swatch--on': currentColor === null }" :disabled="!targets.length" @click="applyColor(null)">
                                    <span class="q3-swatch-img q3-swatch-img--auto" :style="{ backgroundImage: `url(${naturalSwatch})` }" />
                                    <span class="q3-swatch-name">{{ $t('quotes.view3d.original') }}</span>
                                </button>
                                <button v-for="c in PALETTE" :key="c.key" type="button" class="q3-swatch"
                                    :class="{ 'q3-swatch--on': currentColor === c.color }" :disabled="!targets.length" @click="applyColor(c.color)">
                                    <span class="q3-swatch-img" :style="{ backgroundImage: `url(${colorSwatch(c.color)})` }" />
                                    <span class="q3-swatch-name">{{ $t(`quotes.view3d.palette.${c.key}`) }}</span>
                                </button>
                            </template>
                        </div>

                        <div class="q3-tabs" role="tablist">
                            <button v-for="tab in tabs" :key="tab.code" type="button" role="tab" class="q3-tab"
                                :class="{ 'q3-tab--on': activeTab === tab.code }" :aria-selected="activeTab === tab.code" @click="selectTab(tab.code)">
                                <v-icon size="16">{{ tab.icon }}</v-icon>{{ tab.label }}
                            </button>
                        </div>
                    </template>

                    <div class="q3-price">
                        <div>
                            <div class="q3-price-label">{{ $t('quotes.view3d.estimate') }}</div>
                            <div class="q3-price-total">{{ money(estimate.total) }}</div>
                            <div v-if="Math.abs(delta) >= 0.5" class="q3-price-delta" :class="delta > 0 ? 'q3-up' : 'q3-down'">
                                {{ delta > 0 ? '+' : '−' }}{{ money(Math.abs(delta)) }} {{ $t('quotes.view3d.sinceOpened') }}
                            </div>
                        </div>
                        <v-btn color="primary" variant="flat" rounded="pill" size="small" class="q3-update" :loading="updating" prepend-icon="mdi-calculator-variant-outline" @click="updateQuote">
                            {{ $t('quotes.view3d.updateQuote') }}
                        </v-btn>
                    </div>
                </div>
            </template>
        </div>

        <QuoteBottomNav v-if="store.quote" :quote-uuid="quoteUuid" active="view3d" :bottom-inset="bottomInset"
            :missing-count="store.liveTotals.missing_count" :out-of-date="store.drawingOutOfDate" />
    </div>
</template>

<script setup>
import { computed, inject, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useQuoteStore } from '@/stores/quote'
import { useAuthStore } from '@/stores/auth'
import { useSnackbar } from '@/composables/useSnackbar'
import { useOnline } from '@/composables/useOnline'
import QuoteBottomNav from '@/components/quotes/QuoteBottomNav.vue'
import SaveStatus from '@/components/quotes/SaveStatus.vue'
import { PALETTE, applyFinish, estimateTotal, finishOf, roomOf, targetsFor } from '@/utils/finishes'
import { formatMoney, unitLabel } from '@/utils/quoteUnits'

/**
 * The quote's room in 3D: stand inside it and look around, or see the whole
 * plan from above, then try finishes on it. Every finish is a catalogue
 * material, so the price follows each change — the estimate updates on the
 * spot and "Update quote" recalculates the bill of quantities from it.
 */
const props = defineProps({
    topInset: { type: Number, default: 0 },
    bottomInset: { type: Number, default: 0 },
})

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const { showSnackbar } = useSnackbar()
const store = useQuoteStore()
const authStore = useAuthStore()
const online = useOnline()
const setBackButton = inject('setBackButton', null)

const quoteUuid = computed(() => String(route.params.quoteId))
const hostRef = ref(null)
const panelRef = ref(null)
const viewer = shallowRef(null)
const room3d = shallowRef(null)
const noWebgl = ref(false)
const ready = ref(false)
const rooms = ref([])
const mode = ref('inside')
const currentRoom = ref(null)
const showHint = ref(true)
const panelOpen = ref(true)
const activeTab = ref('wall')
const kind = ref('material')
const scope = ref('room')
const picked = ref(null)
const updating = ref(false)
const history = ref([])
const baseline = ref(null)

const canEdit = computed(() => store.canEdit)
const elements = computed(() => store.drawing?.elements || [])
const hasModel = computed(() => elements.value.some((e) => store.typeGeometry[e.type] === 'line' || e.type === 'room'))

const layoutStyle = computed(() => ({
    top: `${64 + props.topInset + (authStore.isImpersonating ? 40 : 0) + (online.value ? 0 : 28)}px`,
    bottom: `${64 + props.bottomInset}px`,
}))

const modes = computed(() => [
    { key: 'inside', icon: 'mdi-rotate-360', label: t('quotes.view3d.inside') },
    { key: 'overview', icon: 'mdi-floor-plan', label: t('quotes.view3d.overview') },
])

const TAB_ICONS = { wall: 'mdi-wall', floor: 'mdi-floor-plan', ceiling: 'mdi-arrow-collapse-up', door: 'mdi-door', window: 'mdi-window-closed-variant' }
const typeName = (code) => {
    const type = store.typesByCode[code]
    if (!type) return code
    return store.locale === 'he' && type.name_he ? type.name_he : type.name_en
}
// One tab per kind of surface the drawing actually has.
const tabs = computed(() => Object.keys(TAB_ICONS)
    .filter((code) => elements.value.some((e) => e.type === code))
    .map((code) => ({ code, icon: TAB_ICONS[code], label: typeName(code) })))

const money = (v) => formatMoney(v, store.currency, store.locale)
const materialName = (m) => (store.locale === 'he' && m.name_he ? m.name_he : m.name_en)

const currentRoomLabel = computed(() => {
    const r = rooms.value.find((x) => x.id === currentRoom.value)
    return r?.label || t('quotes.view3d.scopeRoom')
})
const pickedElement = computed(() => elements.value.find((e) => e.id === picked.value) || null)
const pickedLabel = computed(() => pickedElement.value?.label || typeName(pickedElement.value?.type))

// The elements the next finish change applies to.
const targets = computed(() => {
    if (scope.value === 'element' && pickedElement.value?.type === activeTab.value) return [pickedElement.value]
    const roomId = scope.value === 'room' && rooms.value.length ? currentRoom.value : null
    return targetsFor(elements.value, activeTab.value, { roomId })
})
const tabMaterials = computed(() => store.materialsByType[activeTab.value] || [])
const sameValue = (key) => {
    const values = new Set(targets.value.map((e) => e[key] ?? null))
    return values.size === 1 ? [...values][0] : undefined
}
const currentMaterialId = computed(() => sameValue('materialId'))
const currentColor = computed(() => sameValue('color'))

const estimate = computed(() => estimateTotal(elements.value, {
    itemsById: store.itemsById,
    typeGeometry: store.typeGeometry,
    unpricedTypes: store.unpricedTypes,
    rules: store.rules,
    unitSystem: store.unitSystem,
    taxRate: store.quote?.tax_rate || 0,
}))
const delta = computed(() => (baseline.value === null ? 0 : estimate.value.total - baseline.value))

// ── Swatches ─────────────────────────────────────────────────────────────────

const swatch = (m) => room3d.value?.swatchUrl(finishOf(m, activeTab.value)) || ''
const colorSwatch = (color) => {
    const item = store.itemsById[String(currentMaterialId.value ?? targets.value[0]?.materialId ?? '')] || null
    return room3d.value?.swatchUrl(finishOf(item, activeTab.value, color)) || ''
}
const naturalSwatch = computed(() => {
    const item = store.itemsById[String(currentMaterialId.value ?? targets.value[0]?.materialId ?? '')] || null
    return room3d.value?.swatchUrl(finishOf(item, activeTab.value)) || ''
})

// ── Editing ──────────────────────────────────────────────────────────────────

function commit(nextElements) {
    history.value.push(JSON.stringify(store.drawing))
    if (history.value.length > 40) history.value.shift()
    store.setDrawing({ ...store.drawing, elements: nextElements })
}

function undo() {
    const prev = history.value.pop()
    if (prev) store.setDrawing(JSON.parse(prev))
}

function applyMaterial(m) {
    if (!targets.value.length) return
    commit(applyFinish(elements.value, targets.value.map((e) => e.id), { materialId: m.id }))
}

function applyColor(color) {
    if (!targets.value.length) return
    commit(applyFinish(elements.value, targets.value.map((e) => e.id), { color }))
}

function selectTab(code) {
    activeTab.value = code
    if (scope.value === 'element' && pickedElement.value?.type !== code) scope.value = rooms.value.length ? 'room' : 'all'
}

function onPick(hit) {
    if (!hit?.elementId || !canEdit.value) {
        picked.value = null
        if (scope.value === 'element') scope.value = rooms.value.length ? 'room' : 'all'
        return
    }
    const el = elements.value.find((e) => e.id === hit.elementId)
    if (!el || !TAB_ICONS[el.type]) return
    picked.value = el.id
    activeTab.value = el.type
    scope.value = 'element'
    panelOpen.value = true
    // Tapping a surface in another room makes that room the current one.
    const roomId = roomOf(el, elements.value)
    if (roomId) currentRoom.value = roomId
}

// ── Viewer ───────────────────────────────────────────────────────────────────

function modelContext() {
    return { itemsById: store.itemsById, typeGeometry: store.typeGeometry }
}

// Both the mount and the drawing arriving can start the viewer; the import
// in between is async, so a flag (not `viewer`) is what keeps it to one.
let starting = false

async function startViewer() {
    if (starting || viewer.value || !hostRef.value || !hasModel.value) return
    starting = true
    try {
        room3d.value = await import('@/utils/room3d')
        if (!hostRef.value) return
        viewer.value = room3d.value.createRoomViewer(hostRef.value, {
            onPick,
            onInteract: () => { showHint.value = false },
        })
    } catch (e) {
        console.error('3D view unavailable', e)
        noWebgl.value = true
        return
    }
    rooms.value = viewer.value.update(store.drawing, modelContext())
    currentRoom.value = viewer.value.roomId
    if (!rooms.value.length) scope.value = 'all'
    activeTab.value = tabs.value[0]?.code || 'wall'
    ready.value = true
    setTimeout(() => { showHint.value = false }, 4500)
}

function setMode(next) {
    mode.value = next
    viewer.value?.setMode(next)
    if (next === 'inside') currentRoom.value = viewer.value?.roomId ?? currentRoom.value
}

function goRoom(id) {
    mode.value = 'inside'
    currentRoom.value = id
    viewer.value?.focusRoom(id)
}

// Rebuild whenever the drawing or the catalogue changes.
watch(() => [store.drawing, store.priceListItems], () => {
    if (!viewer.value) return
    rooms.value = viewer.value.update(store.drawing, modelContext())
    viewer.value.setHighlight(targets.value.map((e) => e.id))
})
watch(hasModel, async (v) => {
    if (v) {
        await nextTick()
        startViewer()
    }
})
watch(targets, (list) => viewer.value?.setHighlight(list.map((e) => e.id)))

// ── Quote ────────────────────────────────────────────────────────────────────

async function updateQuote() {
    if (store.isLocalOnly || !online.value) {
        showSnackbar(t('quotes.drawing.needsConnection'), 'warning')
        return
    }
    updating.value = true
    try {
        const result = await store.generateItems()
        if (!result.ok) {
            // The drawing has something to fix (or approve) first — that
            // happens on the drawing screen, where the problems are shown.
            if (result.issues?.length) {
                showSnackbar(t('quotes.view3d.fixDrawing'), 'warning')
                router.push(`/quotes/${quoteUuid.value}/drawing`)
            } else {
                showSnackbar(result.message || t('quotes.errors.generic'), 'error')
            }
            return
        }
        showSnackbar(t('quotes.view3d.quoteUpdated'), 'success')
        router.push(`/quotes/${quoteUuid.value}/quantities`)
    } finally {
        updating.value = false
    }
}

async function sharePicture() {
    const data = viewer.value?.snapshot()
    if (!data) return
    const name = `${(store.quote?.title || 'room').replace(/[^\w֐-׿ -]+/g, '').trim() || 'room'}-3d.jpg`
    try {
        const blob = await (await fetch(data)).blob()
        const file = new File([blob], name, { type: 'image/jpeg' })
        if (navigator.canShare?.({ files: [file] })) {
            await navigator.share({ files: [file], title: store.quote?.title || '' })
            return
        }
    } catch {
        // Sharing was cancelled or is not available — fall back to a download.
    }
    const a = document.createElement('a')
    a.href = data
    a.download = name
    a.click()
}

onMounted(async () => {
    setBackButton?.(true, () => router.push(`/quotes/${quoteUuid.value}/drawing`))
    const ok = await store.load(quoteUuid.value)
    if (!ok) {
        showSnackbar(t(store.loadError === 'offline_not_cached' ? 'quotes.errors.offlineNotCached' : 'quotes.errors.notFound'), 'error')
        router.replace('/quotes')
        return
    }
    baseline.value = estimate.value.total
    await nextTick()
    startViewer()
})

onBeforeRouteLeave(async () => {
    await store.saveAll()
})

// The panel covers the bottom of the picture; the viewer centres the view in
// what is left above it.
const panelObserver = typeof ResizeObserver !== 'undefined'
    ? new ResizeObserver(() => viewer.value?.setInset(panelRef.value ? panelRef.value.offsetHeight + 10 : 0))
    : null
watch([panelRef, viewer], ([panel], [oldPanel]) => {
    if (oldPanel && oldPanel !== panel) panelObserver?.unobserve(oldPanel)
    if (panel) panelObserver?.observe(panel)
    viewer.value?.setInset(panel ? panel.offsetHeight + 10 : 0)
})

onBeforeUnmount(() => {
    setBackButton?.(false, null)
    panelObserver?.disconnect()
    viewer.value?.dispose()
    viewer.value = null
})
</script>

<style scoped>
.q3 {
    position: fixed;
    inset-inline: 0;
    display: flex;
    flex-direction: column;
    background: #f5f6fa;
    z-index: 5;
}

.q3-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 6px 10px;
    background: #fff;
    border-bottom: 1px solid #eceef1;
}

.q3-title {
    min-width: 0;
}

.q3-project {
    font-weight: 700;
    font-size: 15px;
    color: #111827;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.q3-sub {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 12px;
    color: #6b7280;
}

.q3-actions {
    display: flex;
    align-items: center;
    flex-shrink: 0;
}

.q3-body {
    position: relative;
    flex: 1;
    min-height: 0;
    overflow: hidden;
}

.q3-canvas {
    position: absolute;
    inset: 0;
}

.q3-center {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 12px;
    padding: 24px;
    text-align: center;
    background: #f5f6fa;
}

.q3-empty p {
    max-width: 320px;
    color: #4b5563;
    font-size: 14px;
    margin: 0;
}

.q3-empty-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    justify-content: center;
}

/* Floating controls: frosted, rounded, like a property tour */
.q3-top {
    position: absolute;
    top: 10px;
    inset-inline: 10px;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    pointer-events: none;
}

.q3-modes,
.q3-rooms,
.q3-panel {
    pointer-events: auto;
    background: rgba(255, 255, 255, 0.78);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    box-shadow: 0 4px 18px rgba(0, 0, 0, 0.12);
}

.q3-modes {
    display: flex;
    gap: 2px;
    padding: 3px;
    border-radius: 999px;
}

.q3-mode {
    display: flex;
    align-items: center;
    gap: 5px;
    padding: 6px 14px;
    border: none;
    border-radius: 999px;
    background: none;
    font-size: 13px;
    color: #374151;
    cursor: pointer;
}

.q3-mode--on {
    background: #fff;
    color: #111827;
    font-weight: 600;
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.12);
}

.q3-rooms {
    display: flex;
    gap: 6px;
    max-width: 100%;
    overflow-x: auto;
    padding: 4px;
    border-radius: 999px;
    scrollbar-width: none;
}

.q3-room {
    display: flex;
    align-items: center;
    gap: 4px;
    flex-shrink: 0;
    padding: 5px 12px;
    border: none;
    border-radius: 999px;
    background: none;
    font-size: 12px;
    color: #374151;
    white-space: nowrap;
    cursor: pointer;
}

.q3-room--on {
    background: rgb(var(--v-theme-primary));
    color: #fff;
}

.q3-hint {
    position: absolute;
    top: 42%;
    left: 50%;
    transform: translate(-50%, -50%);
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 6px;
    padding: 14px 18px;
    border-radius: 16px;
    background: rgba(17, 24, 39, 0.55);
    color: #fff;
    font-size: 13px;
    text-align: center;
    pointer-events: none;
}

.q3-fade-enter-active,
.q3-fade-leave-active {
    transition: opacity 0.4s;
}

.q3-fade-enter-from,
.q3-fade-leave-to {
    opacity: 0;
}

.q3-panel {
    position: absolute;
    bottom: 10px;
    inset-inline: 10px;
    max-width: 720px;
    margin-inline: auto;
    border-radius: 18px;
    padding: 0 10px 8px;
}

.q3-grip {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    width: 100%;
    padding: 3px 0 2px;
    border: none;
    background: none;
    font-size: 12px;
    font-weight: 600;
    color: #4b5563;
    cursor: pointer;
}

.q3-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding-bottom: 6px;
}

.q3-scope {
    display: flex;
    align-items: center;
    gap: 5px;
    min-width: 0;
    overflow-x: auto;
    scrollbar-width: none;
}

.q3-chip {
    display: flex;
    align-items: center;
    gap: 3px;
    flex-shrink: 0;
    padding: 2px 9px;
    border: 1px solid #d1d5db;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.7);
    font-size: 12px;
    color: #374151;
    cursor: pointer;
}

.q3-chip--on {
    border-color: rgb(var(--v-theme-primary));
    background: rgb(var(--v-theme-primary));
    color: #fff;
}

.q3-kinds {
    display: flex;
    flex-shrink: 0;
    gap: 2px;
}

.q3-kind {
    padding: 2px 9px;
    border: none;
    border-radius: 999px;
    background: none;
    font-size: 12px;
    color: #6b7280;
    cursor: pointer;
}

.q3-kind--on {
    background: rgba(17, 24, 39, 0.08);
    color: #111827;
    font-weight: 600;
}

.q3-swatches {
    display: flex;
    gap: 6px;
    overflow-x: auto;
    padding: 2px 2px 6px;
    scrollbar-width: none;
    min-height: 78px;
}

.q3-muted {
    font-size: 12px;
    color: #6b7280;
    padding: 12px 0;
}

.q3-swatch {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 2px;
    flex-shrink: 0;
    width: 66px;
    border: none;
    background: none;
    padding: 0;
    cursor: pointer;
}

.q3-swatch:disabled {
    opacity: 0.45;
    cursor: default;
}

.q3-swatch-img {
    width: 42px;
    height: 42px;
    border-radius: 50%;
    background-size: cover;
    background-position: center;
    border: 2px solid rgba(255, 255, 255, 0.9);
    box-shadow: 0 1px 5px rgba(0, 0, 0, 0.2);
}

.q3-swatch-img--auto {
    outline: 1px dashed #9ca3af;
    outline-offset: 2px;
}

.q3-swatch--on .q3-swatch-img {
    border-color: rgb(var(--v-theme-primary));
    box-shadow: 0 0 0 2px rgb(var(--v-theme-primary));
}

.q3-swatch-name {
    max-width: 100%;
    font-size: 10.5px;
    line-height: 1.25;
    color: #111827;
    text-align: center;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.q3-swatch-price {
    font-size: 10px;
    color: #6b7280;
    white-space: nowrap;
}

.q3-tabs {
    display: flex;
    gap: 2px;
    padding: 3px;
    border-radius: 999px;
    background: rgba(17, 24, 39, 0.06);
    overflow-x: auto;
    scrollbar-width: none;
}

.q3-tab {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    flex: 1;
    flex-shrink: 0;
    padding: 5px 8px;
    border: none;
    border-radius: 999px;
    background: none;
    font-size: 12px;
    color: #4b5563;
    white-space: nowrap;
    cursor: pointer;
}

.q3-tab--on {
    background: #fff;
    color: #111827;
    font-weight: 600;
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.12);
}

.q3-price {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-top: 6px;
}

.q3-price-label {
    font-size: 10.5px;
    color: #6b7280;
}

.q3-price-total {
    font-size: 16px;
    font-weight: 700;
    color: #111827;
    line-height: 1.2;
}

.q3-price-delta {
    font-size: 11px;
    font-weight: 600;
}

.q3-up {
    color: #b45309;
}

.q3-down {
    color: #15803d;
}

.q3-panel--closed .q3-price {
    margin-top: 2px;
}
</style>
