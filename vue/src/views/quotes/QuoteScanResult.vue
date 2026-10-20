<template>
    <div class="qsr" :style="{ paddingBottom: `${110 + bottomInset}px` }">
        <div v-if="!store.quote" class="qsr-center"><v-progress-circular indeterminate color="primary" /></div>
        <template v-else>
            <h1 class="qsr-title">{{ $t('quotes.scanResult.title') }}</h1>

            <div class="qsr-success">
                <v-icon color="#16a34a">mdi-check-circle</v-icon>
                <div>
                    <strong>{{ $t('quotes.scanResult.completed') }}</strong>
                    <div v-if="overall != null">{{ $t('quotes.scanResult.overall', { pct: overall }) }}</div>
                    <div v-if="sizesSource">{{ sizesSource }}</div>
                </div>
            </div>

            <!-- What the AI identified in the photos (it does not measure) -->
            <section v-if="findings.length" class="qsr-found">
                <h2>{{ $t('quotes.scanResult.findings', { n: findings.length }) }}</h2>
                <div v-for="(f, i) in findings" :key="i" class="qsr-row">
                    <v-icon size="22" :color="f.color">{{ f.icon }}</v-icon>
                    <div class="qsr-row-text">
                        <strong>{{ f.title }}</strong>
                        <small v-if="f.detail">{{ f.detail }}</small>
                    </div>
                    <span v-if="f.confidence != null" class="qsr-conf" :class="{ 'qsr-conf--low': f.confidence < 60 }">
                        <v-icon size="14">mdi-check</v-icon>{{ $t('quotes.scanResult.confidence', { pct: f.confidence }) }}
                    </span>
                </div>
            </section>

            <div class="qsr-canvas">
                <DrawingCanvas :drawing="drawing" :element-types="store.elementTypes" :type-geometry="store.typeGeometry"
                    readonly :issue-ids="errorIds" :selected-id="null" />
            </div>

            <section class="qsr-found">
                <h2>{{ $t('quotes.scanResult.detected', { n: detectedCount }) }}</h2>
                <div v-for="group in groups" :key="group.key" class="qsr-row">
                    <v-icon size="22" :color="group.color">{{ group.icon }}</v-icon>
                    <div class="qsr-row-text">
                        <strong>{{ group.title }}</strong>
                        <small>{{ group.detail }}</small>
                    </div>
                    <span v-if="group.confidence != null" class="qsr-conf" :class="{ 'qsr-conf--low': group.confidence < 60 }">
                        <v-icon size="14">mdi-check</v-icon>{{ $t('quotes.scanResult.confidence', { pct: group.confidence }) }}
                    </span>
                </div>
            </section>

            <section v-if="reviewNotes.length || blocking" class="qsr-review">
                <div class="qsr-review-title"><v-icon color="#d97706">mdi-alert</v-icon>{{ $t('quotes.scanResult.reviewTitle') }}</div>
                <p v-if="blocking" class="qsr-review-text">{{ $t('quotes.scanResult.reviewBlocking', { n: blocking }) }}</p>
                <ul v-if="reviewNotes.length">
                    <li v-for="(note, i) in reviewNotes" :key="i">{{ note }}</li>
                </ul>
            </section>
            <p v-if="drawing.meta?.notes" class="qsr-notes">{{ drawing.meta.notes }}</p>

            <div class="qsr-actions">
                <v-btn class="qsr-primary" size="large" rounded="lg" block :loading="generating" @click="continueToQuantities">
                    {{ $t('quotes.scanResult.continue') }}
                </v-btn>
                <v-btn variant="tonal" size="large" rounded="lg" block prepend-icon="mdi-pencil-ruler" @click="router.push(`/quotes/${uuid}/drawing`)">
                    {{ $t('quotes.scanResult.editDrawing') }}
                </v-btn>
            </div>
        </template>

        <IssuesDialog v-model="issuesOpen" :issues="issues" :elements="drawing.elements" :element-types="store.elementTypes"
            :locale="store.locale" :busy="generating" :can-approve="store.canApprove"
            @show="(id) => router.push({ path: `/quotes/${uuid}/drawing`, query: { element: id } })"
            @continue="generate" />

        <QuoteBottomNav v-if="store.quote" :quote-uuid="uuid" active="drawing" :bottom-inset="bottomInset"
            :missing-count="store.liveTotals.missing_count" :out-of-date="store.drawingOutOfDate" />
    </div>
</template>

<script setup>
import { computed, inject, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useQuoteStore } from '@/stores/quote'
import { useSnackbar } from '@/composables/useSnackbar'
import DrawingCanvas from '@/components/quotes/DrawingCanvas.vue'
import IssuesDialog from '@/components/quotes/IssuesDialog.vue'
import QuoteBottomNav from '@/components/quotes/QuoteBottomNav.vue'

/**
 * Screen 4.2.2 — the drawing the AI built from the scan or the plan, with how
 * sure it is about each part. Everything stays editable in the drawing screen.
 */
defineProps({ bottomInset: { type: Number, default: 0 } })

const route = useRoute()
const router = useRouter()
const { t, locale } = useI18n()
const store = useQuoteStore()
const { showSnackbar } = useSnackbar()
const setBackButton = inject('setBackButton', null)

const uuid = computed(() => String(route.params.quoteId))
const generating = ref(false)
const issuesOpen = ref(false)
const issues = ref([])

const drawing = computed(() => store.drawing || { elements: [], notes: [], meta: {}, unitSystem: 'imperial' })
const overall = computed(() => (drawing.value.meta?.overall_confidence != null ? Math.round(drawing.value.meta.overall_confidence * 100) : null))
const liveIssues = computed(() => store.validateLocal(drawing.value))
const errorIds = computed(() => liveIssues.value.filter((i) => i.level === 'error' && i.element_id).map((i) => i.element_id))
const blocking = computed(() => liveIssues.value.filter((i) => i.level === 'error').length)
const reviewNotes = computed(() => drawing.value.meta?.needs_review || [])

const typeName = (code) => {
    const type = store.typesByCode[code]
    if (!type) return code
    return locale.value === 'he' && type.name_he ? type.name_he : type.name_en
}
const materialName = (id) => {
    const m = store.itemsById[String(id)]
    return m ? (locale.value === 'he' && m.name_he ? m.name_he : m.name_en) : null
}

const groups = computed(() => {
    const defs = [
        { key: 'wall', codes: ['wall'], icon: 'mdi-wall', color: '#4b5563' },
        { key: 'openings', codes: ['door', 'window', 'opening'], icon: 'mdi-door', color: '#a16207' },
        { key: 'floor', codes: ['floor'], icon: 'mdi-floor-plan', color: '#65a30d' },
        { key: 'ceiling', codes: ['ceiling'], icon: 'mdi-arrow-collapse-up', color: '#6b7280' },
    ]
    return defs.map((d) => {
        const els = drawing.value.elements.filter((e) => d.codes.includes(e.type))
        if (!els.length) return null
        const confs = els.map((e) => e.meta?.confidence).filter((c) => c != null)
        const materials = [...new Set(els.map((e) => materialName(e.materialId) || e.meta?.material_hint).filter(Boolean))]
        const title = d.key === 'openings'
            ? t('quotes.scanResult.openings', { n: els.length })
            : `${typeName(d.codes[0])} (${els.length})`
        return {
            key: d.key,
            icon: d.icon,
            color: d.color,
            title,
            detail: materials.length ? materials.slice(0, 3).join(' · ') : t('quotes.scanResult.noMaterial'),
            confidence: confs.length ? Math.round((confs.reduce((a, b) => a + b, 0) / confs.length) * 100) : null,
        }
    }).filter(Boolean)
})
const detectedCount = computed(() => drawing.value.elements.filter((e) => e.type !== 'room').length)

const FINDING_LOOK = {
    damp: { icon: 'mdi-water-alert', color: '#2563eb' },
    mold: { icon: 'mdi-bacteria-outline', color: '#15803d' },
    leak: { icon: 'mdi-pipe-leak', color: '#0284c7' },
    crack: { icon: 'mdi-wall', color: '#b45309' },
    electrical_panel: { icon: 'mdi-flash-outline', color: '#d97706' },
    outlet: { icon: 'mdi-power-socket-de', color: '#f59e0b' },
    switch: { icon: 'mdi-light-switch', color: '#f59e0b' },
    door: { icon: 'mdi-door', color: '#a16207' },
    window: { icon: 'mdi-window-closed-variant', color: '#0284c7' },
    other: { icon: 'mdi-information-outline', color: '#6b7280' },
}
const findings = computed(() => (drawing.value.meta?.findings || []).map((f) => {
    const type = FINDING_LOOK[f.type] ? f.type : 'other'
    return {
        ...FINDING_LOOK[type],
        title: t(`quotes.scanResult.kinds.${type}`) + (f.count > 1 ? ` × ${f.count}` : ''),
        detail: [f.room, f.text].filter(Boolean).join(' · '),
        confidence: f.confidence != null ? Math.round(f.confidence * 100) : null,
    }
}))
// Sizes never come from the photos — say where they did come from.
const sizesSource = computed(() => {
    if (!findings.value.length && drawing.value.meta?.source === 'ai') return null
    return (drawing.value.meta?.ar_scans || []).length ? t('quotes.scanResult.sizesFromAr') : t('quotes.scanResult.sizesFromDrawing')
})

async function continueToQuantities() {
    const list = store.validateLocal(drawing.value)
    if (list.length) {
        issues.value = list
        issuesOpen.value = true
        return
    }
    await generate()
}

// `payload` carries the user's deliberate approval of a drawing that still has
// errors, from the issues dialog.
async function generate(payload = {}) {
    generating.value = true
    const result = await store.generateItems({ overrideErrors: !!payload.override, reason: payload.reason || '' })
    generating.value = false
    if (!result.ok) {
        if (result.issues?.length) {
            issues.value = result.issues
            issuesOpen.value = true
        } else {
            showSnackbar(result.message || t('quotes.errors.generic'), 'error')
        }
        return
    }
    issuesOpen.value = false
    router.push(`/quotes/${uuid.value}/quantities`)
}

onMounted(async () => {
    setBackButton?.(true, () => router.push(`/quotes/${uuid.value}/scan`))
    const ok = await store.load(uuid.value)
    if (!ok) {
        showSnackbar(t('quotes.errors.notFound'), 'error')
        router.replace('/quotes')
    }
})
onBeforeUnmount(() => setBackButton?.(false, null))
</script>

<style scoped>
.qsr {
    max-width: 680px;
    margin: 0 auto;
    padding: 16px 12px 0;
}

.qsr-center {
    display: flex;
    justify-content: center;
    padding: 60px 0;
}

.qsr-title {
    font-size: 22px;
    font-weight: 800;
    color: #111827;
    text-align: center;
    margin-bottom: 12px;
}

.qsr-success {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 14px;
    border-radius: 14px;
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    color: #14532d;
    margin-bottom: 12px;
}

.qsr-canvas {
    height: 320px;
    border-radius: 16px;
    overflow: hidden;
    border: 1px solid #e5e7eb;
    background: #fff;
}

.qsr-found {
    margin-top: 14px;
    background: #fff;
    border-radius: 16px;
    padding: 12px 14px;
    border: 1px solid #eceef1;
}

.qsr-found h2 {
    font-size: 15px;
    font-weight: 800;
    color: #1f2937;
    margin-bottom: 8px;
}

.qsr-row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 0;
    border-top: 1px solid #f3f4f6;
}

.qsr-row-text {
    flex: 1;
    display: flex;
    flex-direction: column;
}

.qsr-row-text small {
    color: #6b7280;
}

.qsr-conf {
    display: inline-flex;
    align-items: center;
    gap: 2px;
    font-size: 12px;
    font-weight: 700;
    color: #16a34a;
    white-space: nowrap;
}

.qsr-conf--low {
    color: #d97706;
}

.qsr-review {
    margin-top: 12px;
    padding: 12px 14px;
    border-radius: 14px;
    background: #fffbeb;
    border: 1px solid #fde68a;
}

.qsr-review-title {
    display: flex;
    align-items: center;
    gap: 6px;
    font-weight: 800;
    color: #92400e;
}

.qsr-review-text {
    margin: 6px 0 0;
    color: #92400e;
    font-size: 13.5px;
}

.qsr-review ul {
    margin: 6px 0 0;
    padding-inline-start: 20px;
    color: #78350f;
    font-size: 13.5px;
}

.qsr-notes {
    margin: 10px 2px 0;
    color: #6b7280;
    font-size: 13px;
}

.qsr-actions {
    display: flex;
    flex-direction: column;
    gap: 8px;
    margin-top: 16px;
}

.qsr-actions .v-btn {
    text-transform: none;
}

.qsr-primary {
    background: var(--main-gradient) !important;
    color: #fff !important;
    font-weight: 700;
}
</style>
