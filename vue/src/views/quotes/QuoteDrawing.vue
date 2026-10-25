<template>
    <div class="qd" :style="layoutStyle">
        <!-- Top bar -->
        <div class="qd-bar">
            <div class="qd-title">
                <div class="qd-project">{{ store.quote?.title || $t('quotes.untitled') }}</div>
                <div class="qd-sub">
                    <span>{{ store.quote?.number_display }}</span>
                    <SaveStatus :state="store.saveState" />
                    <span v-if="drawing.meta?.source === 'ai'" class="qd-ai"><v-icon size="14">mdi-creation</v-icon>{{ $t('quotes.drawing.aiDrawing') }}</span>
                </div>
            </div>
            <div class="qd-actions">
                <!-- Came here from the photo scan to measure the room by hand -->
                <v-btn v-if="route.query.from === 'scan'" size="small" variant="tonal" color="primary" prepend-icon="mdi-camera-outline"
                    class="qd-units" @click="router.push(`/quotes/${quoteUuid}/scan`)">{{ $t('quotes.drawing.backToPhotos') }}</v-btn>
                <v-btn icon size="small" variant="text" :disabled="!undoStack.length || readonly" :title="$t('quotes.drawing.undo')" @click="undo"><v-icon>mdi-undo</v-icon></v-btn>
                <v-btn icon size="small" variant="text" :disabled="!redoStack.length || readonly" :title="$t('quotes.drawing.redo')" @click="redo"><v-icon>mdi-redo</v-icon></v-btn>
                <v-btn icon size="small" variant="text" color="error" :disabled="!selected || readonly"
                    :title="$t('quotes.drawing.deleteElement')" :aria-label="$t('quotes.drawing.deleteElement')"
                    @click="deleteSelected"><v-icon>mdi-delete-outline</v-icon></v-btn>
                <!-- The quote's one unit setting, not a second one for the drawing. -->
                <v-btn size="small" variant="tonal" class="qd-units" :title="$t('quotes.drawing.units')"
                    :disabled="readonly || switchingUnits" :loading="switchingUnits" @click="toggleUnits">
                    {{ system === 'metric' ? 'm' : 'ft' }}
                </v-btn>
                <v-btn icon size="small" variant="text" :color="snap ? 'primary' : undefined" :title="$t('quotes.drawing.snap')" @click="snap = !snap"><v-icon>mdi-magnet</v-icon></v-btn>
                <v-btn icon size="small" variant="text" :title="$t('quotes.drawing.saveDraft')" :loading="store.saveState === 'saving'" @click="saveNow"><v-icon>mdi-cloud-upload-outline</v-icon></v-btn>
            </div>
        </div>

        <div class="qd-body">
            <!-- Palette 3.1.1 (desktop: side) -->
            <ElementPalette v-if="isWide && !readonly" v-model="tool" class="qd-palette-side" vertical
                :types="store.visibleElementTypes" :locale="store.locale" />

            <div class="qd-canvas">
                <div v-if="store.loading && !store.quote" class="qd-loading"><v-progress-circular indeterminate color="primary" /></div>
                <DrawingCanvas v-else ref="canvasRef" :drawing="drawing" :system="system" :element-types="store.elementTypes"
                    :type-geometry="store.typeGeometry" :tool="tool" :selected-id="selectedId" :issue-ids="issueIds"
                    :warn-ids="warnIds" :readonly="readonly" :snap="snap" :default-material="defaultMaterial"
                    :labels="canvasLabels" @change="onCanvasChange" @select="selectedId = $event"
                    @add-note="openNote(null, $event)" @note-click="openNote($event)" @hint="showHint"
                    @chain-state="chainActive = $event" />

                <div v-if="!drawing.elements.length && !store.loading" class="qd-empty">
                    <v-icon size="40" color="#9ca3af">mdi-gesture-tap</v-icon>
                    <p>{{ $t('quotes.drawing.emptyHint') }}</p>
                </div>

                <v-btn v-if="chainActive" class="qd-done" color="primary" rounded="pill" prepend-icon="mdi-check" @click="finishChain">
                    {{ $t('quotes.drawing.finishWalls') }}
                </v-btn>

                <!-- "Generate estimate" — the button that leads to screen 3.2 -->
                <v-btn v-if="store.quote" class="qd-generate" rounded="pill" size="large" :loading="generating"
                    prepend-icon="mdi-calculator-variant-outline" @click="generateEstimate">
                    {{ $t('quotes.drawing.generateEstimate') }}
                </v-btn>
            </div>

            <!-- Element panel 3.1.2 (desktop: side) -->
            <aside v-if="isWide && selected" class="qd-side">
                <ElementPanel :element="selected" :type="store.typesByCode[selected.type]" :elements="drawing.elements"
                    :materials="store.materialsByType[selected.type] || []" :type-geometry="store.typeGeometry"
                    :system="system" :locale="store.locale" :currency="store.currency"
                    :issues="issuesFor(selected.id)" :readonly="readonly" @update="patchSelected" @delete="deleteSelected"
                    @close="selectedId = null" />
            </aside>
        </div>

        <!-- Palette 3.1.1 (mobile: bottom strip) -->
        <ElementPalette v-if="!isWide && !readonly" v-model="tool" class="qd-palette-bottom" :types="store.visibleElementTypes" :locale="store.locale" />

        <!-- Element panel 3.1.2 (mobile: bottom sheet) -->
        <v-bottom-sheet v-if="!isWide" :model-value="!!selected" :scrim="false" persistent inset :retain-focus="false"
            content-class="qd-sheet" @update:model-value="(v) => !v && (selectedId = null)">
            <v-card v-if="selected" class="qd-sheet-card">
                <ElementPanel :element="selected" :type="store.typesByCode[selected.type]" :elements="drawing.elements"
                    :materials="store.materialsByType[selected.type] || []" :type-geometry="store.typeGeometry"
                    :system="system" :locale="store.locale" :currency="store.currency"
                    :issues="issuesFor(selected.id)" :readonly="readonly" @update="patchSelected" @delete="deleteSelected"
                    @close="selectedId = null" />
            </v-card>
        </v-bottom-sheet>

        <IssuesDialog v-model="issuesOpen" :issues="pendingIssues" :elements="drawing.elements"
            :element-types="store.elementTypes" :locale="store.locale" :busy="generating"
            :can-approve="canApproveErrors" @show="showElement" @continue="onIssuesContinue" />

        <!-- Note on the drawing -->
        <v-dialog v-model="note.open" max-width="420">
            <v-card>
                <v-card-title>{{ note.id ? $t('quotes.drawing.editNote') : $t('quotes.drawing.addNote') }}</v-card-title>
                <v-card-text>
                    <v-textarea v-model="note.text" rows="3" auto-grow variant="outlined" hide-details autofocus
                        :placeholder="$t('quotes.drawing.panel.notePlaceholder')" />
                </v-card-text>
                <v-card-actions>
                    <v-btn v-if="note.id" color="error" variant="text" @click="deleteNote">{{ $t('common.delete') }}</v-btn>
                    <v-spacer />
                    <v-btn variant="text" @click="note.open = false">{{ $t('common.cancel') }}</v-btn>
                    <v-btn color="primary" variant="flat" :disabled="!note.text.trim()" @click="saveNote">{{ $t('common.save') }}</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Deleting an element. window.confirm is unreliable inside the app's
             WebView, so the confirmation is an in-app dialog. -->
        <v-dialog v-model="confirmDel.open" max-width="380" :retain-focus="false">
            <v-card>
                <v-card-title>{{ $t('quotes.drawing.confirmDeleteTitle') }}</v-card-title>
                <v-card-text>{{ $t('quotes.drawing.confirmDeleteRoom') }}</v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" @click="confirmDel.open = false">{{ $t('common.cancel') }}</v-btn>
                    <v-btn color="error" variant="flat" @click="confirmDeleteElement">{{ $t('common.delete') }}</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <QuoteBottomNav v-if="store.quote" :quote-uuid="quoteUuid" active="drawing" :bottom-inset="bottomInset"
            :missing-count="store.liveTotals.missing_count" :out-of-date="store.drawingOutOfDate" />
    </div>
</template>

<script setup>
import { computed, inject, onBeforeUnmount, onMounted, reactive, ref, watch, nextTick } from 'vue'
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useQuoteStore } from '@/stores/quote'
import { useAuthStore } from '@/stores/auth'
import { useSnackbar } from '@/composables/useSnackbar'
import { useOnline } from '@/composables/useOnline'
import DrawingCanvas from '@/components/quotes/DrawingCanvas.vue'
import ElementPalette from '@/components/quotes/ElementPalette.vue'
import ElementPanel from '@/components/quotes/ElementPanel.vue'
import IssuesDialog from '@/components/quotes/IssuesDialog.vue'
import QuoteBottomNav from '@/components/quotes/QuoteBottomNav.vue'
import SaveStatus from '@/components/quotes/SaveStatus.vue'
import { clampOpenings, moveLinked, newElementId, removeElement } from '@/utils/drawingOps'
import { normalizeUnitSystem } from '@/utils/quoteUnits'

/**
 * Screen 3.1 — drawing. Elements (3.1.1) on the palette, materials and sizes
 * (3.1.2) in the panel. Every change autosaves as a draft.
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
const canvasRef = ref(null)
const tool = ref('select')
const selectedId = ref(null)
const snap = ref(true)
const chainActive = ref(false)
const generating = ref(false)
const issuesOpen = ref(false)
const pendingIssues = ref([])
const undoStack = ref([])
const redoStack = ref([])
const liveDrawing = ref(null)
const switchingUnits = ref(false)
const isWide = ref(typeof window !== 'undefined' && window.innerWidth >= 960)
const note = reactive({ open: false, id: null, text: '', at: null })
const confirmDel = reactive({ open: false, id: null })

const readonly = computed(() => !store.canEdit)
// One unit system for the whole quote, read from the quote row (the store getter
// normalises it); the drawing only ever carries a copy of it.
const system = computed(() => store.unitSystem)
const drawing = computed(() => liveDrawing.value || store.drawing || { version: 1, unitSystem: system.value, elements: [], notes: [], meta: {} })
const selected = computed(() => drawing.value.elements.find((e) => e.id === selectedId.value) || null)
const canApproveErrors = computed(() => store.canApprove)

const layoutStyle = computed(() => ({
    // header + safe area + impersonation banner + offline strip
    top: `${64 + props.topInset + (authStore.isImpersonating ? 40 : 0) + (online.value ? 0 : 28)}px`,
    bottom: `${64 + props.bottomInset}px`,
}))

const canvasLabels = computed(() => ({
    room: t('quotes.drawing.roomDefault'),
    wall: t('quotes.drawing.wallDefault'),
    floor: t('quotes.drawing.floorDefault'),
    ceiling: t('quotes.drawing.ceilingDefault'),
    completed: t('quotes.drawing.completedWall'),
    areaMissing: t('quotes.drawing.areaMissingOpen'),
    computedCorner: t('quotes.drawing.computedCorner'),
}))

// Live validation drives the red/amber highlights.
const liveIssues = computed(() => (store.priceList ? store.validateLocal(drawing.value) : []))
const issueIds = computed(() => [...new Set(liveIssues.value.filter((i) => i.level === 'error' && i.element_id && i.code !== 'no_material').map((i) => i.element_id))])
const warnIds = computed(() => [...new Set(liveIssues.value.filter((i) => (i.level === 'warning' || i.code === 'no_material') && i.element_id).map((i) => i.element_id))])
const issuesFor = (id) => liveIssues.value.filter((i) => i.element_id === id)

const defaultMaterial = (code) => store.materialsByType[code]?.[0]?.id ?? null

// ── Editing ────────────────────────────────────────────────────────────────

const snapshot = () => JSON.stringify(store.drawing)

function commit(next) {
    if (readonly.value) return
    undoStack.value.push(snapshot())
    if (undoStack.value.length > 60) undoStack.value.shift()
    redoStack.value = []
    liveDrawing.value = null
    store.setDrawing(next)
}

function onCanvasChange(next, { commit: isCommit }) {
    if (isCommit) commit(next)
    else liveDrawing.value = next
}

function patchSelected(changes, linked = null) {
    const el = selected.value
    if (!el) return
    let elements = drawing.value.elements.map((e) => (e.id === el.id ? cleanUndefined({ ...e, ...changes }) : e))
    // Keep shared corners together when a length or a rectangle changes.
    if (linked?.from && linked?.to) {
        elements = moveLinked(elements.map((e) => (e.id === el.id ? { ...e, points: el.points } : e)), [{ from: linked.from, to: linked.to }])
        elements = elements.map((e) => (e.id === el.id ? { ...e, ...changes } : e))
    } else if (linked?.rect) {
        const { from, to } = linked.rect
        const oldCorners = [[from.x, from.y], [from.x + from.w, from.y], [from.x + from.w, from.y + from.h], [from.x, from.y + from.h]]
        const newCorners = [[to.x, to.y], [to.x + to.w, to.y], [to.x + to.w, to.y + to.h], [to.x, to.y + to.h]]
        const moves = oldCorners.map((c, i) => ({ from: c, to: newCorners[i] })).filter((m, i) => m.from[0] !== newCorners[i][0] || m.from[1] !== newCorners[i][1])
        elements = moveLinked(drawing.value.elements, moves)
    }
    commit({ ...drawing.value, elements: clampOpenings(elements) })
}

const cleanUndefined = (obj) => Object.fromEntries(Object.entries(obj).filter(([, v]) => v !== undefined && v !== ''))

function deleteSelected() {
    const el = selected.value
    if (!el || readonly.value) return
    // Deleting a room takes its walls, floor, ceiling and openings with it, so
    // that one asks first.
    if (el.type === 'room') {
        confirmDel.id = el.id
        confirmDel.open = true
        return
    }
    removeById(el.id)
}

function removeById(id) {
    if (readonly.value || !id) return
    if (!drawing.value.elements.some((e) => e.id === id)) return
    commit({ ...drawing.value, elements: removeElement(drawing.value.elements, id) })
    if (selectedId.value === id) selectedId.value = null
}

function confirmDeleteElement() {
    const id = confirmDel.id
    confirmDel.open = false
    confirmDel.id = null
    removeById(id)
}

function undo() {
    if (!undoStack.value.length) return
    redoStack.value.push(snapshot())
    store.setDrawing(JSON.parse(undoStack.value.pop()))
    liveDrawing.value = null
}

function redo() {
    if (!redoStack.value.length) return
    undoStack.value.push(snapshot())
    store.setDrawing(JSON.parse(redoStack.value.pop()))
    liveDrawing.value = null
}

/**
 * Units are a setting of the quote, not of this screen: the toggle changes the
 * quote, which the details screen shows too, and the server converts the lines
 * already priced. The drawing's geometry is in metres either way, so nothing in
 * it is converted or reinterpreted — only how it is shown and typed changes.
 */
async function toggleUnits() {
    if (readonly.value || switchingUnits.value) return
    const next = system.value === 'metric' ? 'imperial' : 'metric'
    switchingUnits.value = true
    try {
        // Pending drawing edits first, so the save that follows cannot race it.
        await store.saveDrawingNow()
        const result = await store.setUnitSystem(next)
        // The undo history is kept: it holds geometry, and the store puts the
        // quote's unit system back on whatever is restored from it.
        liveDrawing.value = null
        if (!result.ok) {
            showSnackbar(t('quotes.savedOffline'), 'info')
            return
        }
        showSnackbar(t('quotes.details.unitsChanged', { units: t(`quotes.details.${normalizeUnitSystem(next)}`) }), 'success')
    } finally {
        switchingUnits.value = false
    }
}

function finishChain() {
    canvasRef.value?.finishChain()
    tool.value = 'select'
}

function showHint(key) {
    showSnackbar(t(`quotes.drawing.hints.${key}`), 'info')
}

async function saveNow() {
    const ok = await store.saveAll()
    showSnackbar(ok ? t('quotes.saved') : t('quotes.savedOffline'), ok ? 'success' : 'info')
}

// ── Notes on the drawing ───────────────────────────────────────────────────

function openNote(id, at = null) {
    const existing = id ? (drawing.value.notes || []).find((n) => n.id === id) : null
    note.id = existing?.id || null
    note.text = existing?.text || ''
    note.at = at
    note.open = true
    if (!id) tool.value = 'select'
}

function saveNote() {
    const notes = [...(drawing.value.notes || [])]
    if (note.id) {
        const i = notes.findIndex((n) => n.id === note.id)
        if (i >= 0) notes[i] = { ...notes[i], text: note.text.trim() }
    } else if (note.at) {
        notes.push({ id: newElementId('note'), x: note.at[0], y: note.at[1], text: note.text.trim() })
    }
    commit({ ...drawing.value, notes })
    note.open = false
}

function deleteNote() {
    commit({ ...drawing.value, notes: (drawing.value.notes || []).filter((n) => n.id !== note.id) })
    note.open = false
}

// ── Generate estimate → screen 3.2 ────────────────────────────────────────

async function generateEstimate() {
    if (store.isLocalOnly || !online.value) {
        showSnackbar(t('quotes.drawing.needsConnection'), 'warning')
        return
    }
    const issues = store.validateLocal(drawing.value)
    if (issues.length) {
        pendingIssues.value = issues
        issuesOpen.value = true
        return
    }
    await runGenerate()
}

/** The dialog's one way out: "continue" for warnings, the approval for errors. */
function onIssuesContinue(payload = {}) {
    runGenerate({ overrideErrors: !!payload.override, reason: payload.reason || '' })
}

async function runGenerate({ overrideErrors = false, reason = '' } = {}) {
    generating.value = true
    try {
        const result = await store.generateItems({ overrideErrors, reason })
        if (!result.ok) {
            if (result.issues?.length) {
                pendingIssues.value = result.issues
                issuesOpen.value = true
            } else {
                showSnackbar(result.message || t('quotes.errors.generic'), 'error')
            }
            return
        }
        issuesOpen.value = false
        const s = result.summary || {}
        // Merged lines and elements that could not be measured are both reported.
        if (result.skipped?.length) {
            showSnackbar(t('quotes.drawing.skippedElements', {
                n: result.skipped.length,
                names: result.skipped.slice(0, 3).map((x) => x.label).filter(Boolean).join(', '),
            }), 'warning')
        } else {
            const done = t('quotes.drawing.generated', { created: s.created || 0, updated: s.updated || 0 })
            showSnackbar(s.merged > 0 ? `${done} · ${t('quotes.drawing.mergedLines', { n: s.merged })}` : done, 'success')
        }
        router.push(`/quotes/${quoteUuid.value}/quantities`)
    } finally {
        generating.value = false
    }
}

function showElement(id) {
    issuesOpen.value = false
    selectedId.value = id
    nextTick(() => canvasRef.value?.centerOn(id))
}

// ── Keyboard (desktop) ─────────────────────────────────────────────────────

function onKey(ev) {
    if (['INPUT', 'TEXTAREA', 'SELECT'].includes(ev.target?.tagName) || ev.target?.isContentEditable) return
    if (confirmDel.open || note.open) return
    if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'z') {
        ev.preventDefault()
        ev.shiftKey ? redo() : undo()
    } else if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'y') {
        ev.preventDefault()
        redo()
    } else if ((ev.key === 'Delete' || ev.key === 'Backspace') && selectedId.value) {
        ev.preventDefault()
        deleteSelected()
    } else if (ev.key === 'Escape') {
        if (chainActive.value) finishChain()
        else if (tool.value !== 'select') tool.value = 'select'
        else selectedId.value = null
    } else if (ev.key === 'Enter' && chainActive.value) {
        finishChain()
    }
}

const onResize = () => { isWide.value = window.innerWidth >= 960 }

// ── Lifecycle ──────────────────────────────────────────────────────────────

onMounted(async () => {
    setBackButton?.(true, () => router.push('/quotes'))
    window.addEventListener('keydown', onKey)
    window.addEventListener('resize', onResize)
    // Only this screen can draw the quote, so it is the only place that can
    // produce the picture the PDF appendix is made from.
    store.setSnapshotProvider(() => canvasRef.value?.snapshot() ?? null)
    const ok = await store.load(quoteUuid.value)
    if (!ok) {
        showSnackbar(t(store.loadError === 'offline_not_cached' ? 'quotes.errors.offlineNotCached' : 'quotes.errors.notFound'), 'error')
        router.replace('/quotes')
        return
    }
    const focus = route.query.element
    if (focus) {
        selectedId.value = String(focus)
        setTimeout(() => canvasRef.value?.centerOn(String(focus)), 300)
    }
})

watch(() => store.drawingConflictResolved, (v) => {
    if (v) {
        showSnackbar(t('quotes.drawing.conflictKept'), 'info')
        store.drawingConflictResolved = false
    }
})

onBeforeRouteLeave(async () => {
    await store.saveAll()
})

onBeforeUnmount(() => {
    setBackButton?.(false, null)
    store.setSnapshotProvider(null)
    window.removeEventListener('keydown', onKey)
    window.removeEventListener('resize', onResize)
})
</script>

<style scoped>
.qd {
    position: fixed;
    inset-inline: 0;
    display: flex;
    flex-direction: column;
    background: #f5f6fa;
    z-index: 5;
}

.qd-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 6px 10px;
    background: #fff;
    border-bottom: 1px solid #eceef1;
}

.qd-title {
    min-width: 0;
}

.qd-project {
    font-weight: 700;
    font-size: 15px;
    color: #111827;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.qd-sub {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 12px;
    color: #6b7280;
}

.qd-ai {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    color: #7c3aed;
    font-weight: 600;
}

.qd-actions {
    display: flex;
    align-items: center;
    gap: 2px;
    flex-shrink: 0;
}

.qd-units {
    min-width: 40px !important;
    font-weight: 700;
    text-transform: none;
}

.qd-body {
    flex: 1;
    display: flex;
    min-height: 0;
}

.qd-palette-side {
    width: 170px;
    margin: 10px 0 10px 10px;
    flex-shrink: 0;
}

.qd-canvas {
    position: relative;
    flex: 1;
    min-width: 0;
}

.qd-loading,
.qd-empty {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    pointer-events: none;
    color: #6b7280;
    text-align: center;
    padding: 24px;
}

.qd-empty p {
    max-width: 280px;
    margin-top: 8px;
    font-size: 14px;
}

.qd-done {
    position: absolute;
    top: 12px;
    left: 50%;
    transform: translateX(-50%);
    text-transform: none;
}

.qd-generate {
    position: absolute;
    bottom: 14px;
    left: 50%;
    transform: translateX(-50%);
    background: linear-gradient(135deg, #facc15 0%, #f59e0b 100%) !important;
    color: #422006 !important;
    font-weight: 700;
    text-transform: none;
    box-shadow: 0 6px 18px rgba(245, 158, 11, 0.35);
}

.qd-side {
    width: 340px;
    flex-shrink: 0;
    overflow-y: auto;
    padding: 14px;
    background: #fff;
    border-inline-start: 1px solid #eceef1;
}

.qd-palette-bottom {
    margin: 6px 8px;
}

.qd-sheet-card {
    padding: 14px 16px 18px;
    max-height: 55vh;
    overflow-y: auto;
    border-radius: 18px 18px 0 0 !important;
}
</style>

<style>
.qd-sheet {
    margin-bottom: calc(64px + var(--safe-area-bottom, 0px)) !important;
}
</style>
