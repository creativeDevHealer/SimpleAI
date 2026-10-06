<template>
    <div class="qp" :style="{ paddingBottom: `${110 + bottomInset}px` }">
        <div v-if="!store.quote" class="qp-center"><v-progress-circular indeterminate color="primary" /></div>
        <section v-else class="qp-card">
            <div class="qp-hero"><v-icon size="56" color="#e64a19">mdi-file-pdf-box</v-icon></div>
            <h1 class="qp-title">{{ $t('quotes.plan.title') }}</h1>
            <p class="qp-sub">{{ $t('quotes.plan.subtitle') }}</p>

            <!-- Upload -->
            <button type="button" class="qp-drop" :disabled="busy" @click="pickPlan" @dragover.prevent @drop.prevent="onDrop">
                <v-progress-circular v-if="busy === 'upload'" indeterminate color="primary" />
                <template v-else>
                    <v-icon size="36" color="primary">mdi-cloud-upload-outline</v-icon>
                    <strong>{{ plan ? $t('quotes.plan.replace') : $t('quotes.plan.upload') }}</strong>
                    <small>{{ $t('quotes.plan.uploadHint') }}</small>
                </template>
            </button>
            <div v-if="plan" class="qp-file">
                <v-icon>mdi-file-pdf-box</v-icon><span>{{ plan.meta?.name || 'plan.pdf' }}</span>
                <v-btn size="small" variant="text" color="error" @click="removePlan">{{ $t('common.remove') }}</v-btn>
            </div>

            <v-alert v-if="conversionUnavailable" type="info" variant="tonal" density="compact" class="mt-3">
                {{ $t('quotes.plan.conversionUnavailable') }}
                <v-btn size="small" variant="text" @click="pickImages">{{ $t('quotes.plan.uploadImages') }}</v-btn>
            </v-alert>

            <!-- Pages -->
            <div v-if="pages.length" class="qp-pages-head">
                <h2>{{ $t('quotes.plan.pages', { n: pages.length }) }}</h2>
                <small>{{ $t('quotes.plan.pickPages', { max: MAX_PAGES }) }}</small>
            </div>
            <p v-if="pages.length" class="qp-pages-hint">
                <v-icon size="15">mdi-gesture-tap</v-icon>{{ $t('quotes.plan.tapToOpen') }}
            </p>
            <div class="qp-pages">
                <div v-for="page in pages" :key="page.uuid" class="qp-page" :class="{ 'qp-page--on': selected.has(page.uuid) }">
                    <button type="button" class="qp-page-open" :aria-label="$t('quotes.plan.open', { n: page.meta?.page || '' })"
                        @click="openPage(page)">
                        <img :src="thumbFor(page).url" alt="" :class="{ 'qp-page-img--crop': !!cropFor(page.uuid) }" />
                        <span class="qp-page-zoom"><v-icon size="16" color="white">mdi-magnify-plus-outline</v-icon></span>
                    </button>
                    <span class="qp-page-no">{{ page.meta?.page || '' }}</span>
                    <span v-if="cropFor(page.uuid)" class="qp-page-tag">
                        <v-icon size="12" color="white">mdi-crop</v-icon>{{ $t('quotes.plan.cropped') }}
                    </span>
                    <button type="button" class="qp-page-tick"
                        :aria-label="selected.has(page.uuid) ? $t('quotes.plan.included') : $t('quotes.plan.include')"
                        @click="toggle(page.uuid)">
                        <v-icon :color="selected.has(page.uuid) ? 'primary' : '#94a3b8'">
                            {{ selected.has(page.uuid) ? 'mdi-check-circle' : 'mdi-checkbox-blank-circle-outline' }}
                        </v-icon>
                    </button>
                </div>
            </div>

            <v-textarea v-if="pages.length" v-model="description" rows="3" auto-grow variant="outlined" hide-details class="mt-3"
                :placeholder="$t('quotes.plan.descriptionPlaceholder')" />

            <div class="qp-actions">
                <v-btn variant="text" @click="router.push(`/quotes/${uuid}/drawing`)">{{ $t('quotes.scan.skipToManual') }}</v-btn>
                <v-btn class="qp-primary" size="large" prepend-icon="mdi-creation" :loading="busy === 'ai'" :disabled="!selected.size || !online" @click="analyse">
                    {{ $t('quotes.plan.analyse') }}
                </v-btn>
            </div>
            <p v-if="busy === 'ai'" class="qp-note">{{ $t('quotes.scan.analysing') }}</p>
        </section>

        <PlanPageViewer v-model="viewerOpen" :page="viewerPage" :crop="viewerCrop?.rect || null"
            :selected="!!viewerPage && selected.has(viewerPage.uuid)" :busy="busy === 'crop'"
            @apply="applyCrop" @clear="clearCrop" @toggle-select="viewerPage && toggle(viewerPage.uuid)" />

        <QuoteBottomNav v-if="store.quote" :quote-uuid="uuid" active="drawing" :bottom-inset="bottomInset"
            :missing-count="store.liveTotals.missing_count" :out-of-date="store.drawingOutOfDate" />
    </div>
</template>

<script setup>
import { computed, inject, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useQuoteStore } from '@/stores/quote'
import { useSnackbar } from '@/composables/useSnackbar'
import { useOnline } from '@/composables/useOnline'
import { compressToBlob, pickFile } from '@/utils/mediaCapture'
import QuoteBottomNav from '@/components/quotes/QuoteBottomNav.vue'
import PlanPageViewer from '@/components/quotes/PlanPageViewer.vue'

/**
 * Quote from an architect's PDF plan: upload the plan, pick the pages, and the
 * AI reads the rooms and dimensions straight into the drawing.
 *
 * A page can be opened full-screen to read it, and one region of it can be
 * marked instead of the whole sheet. The region is cut out of the page image the
 * server rasterised at 150 DPI — never the thumbnail — and stored as its own
 * image, so the AI is sent exactly what the user framed.
 */
defineProps({ bottomInset: { type: Number, default: 0 } })

const MAX_PAGES = 12
/** Longest side of a cropped region; keeps the upload inside the server's limit. */
const CROP_MAX_PX = 3000
/** Marks an attachment as the cropped region of a plan page. */
const CROP_STEP = 'plan_crop'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const store = useQuoteStore()
const { showSnackbar } = useSnackbar()
const online = useOnline()
const setBackButton = inject('setBackButton', null)

const uuid = computed(() => String(route.params.quoteId))
const busy = ref(null)
const description = ref('')
const conversionUnavailable = ref(false)
const selected = reactive(new Set())
const viewerOpen = ref(false)
const viewerUuid = ref(null)

// `attachmentFiles`, not `attachments`: a plan page is served by an
// authenticated endpoint, and that getter is the one whose URLs carry the token.
const plan = computed(() => [...store.attachmentFiles].reverse().find((a) => a.kind === 'plan_pdf') || null)
const pages = computed(() => store.attachmentFiles.filter((a) =>
    (a.kind === 'plan_page' && (!plan.value || a.meta?.source === plan.value.uuid)) || (a.kind === 'photo' && a.meta?.step === 'plan')))

/**
 * Cropped regions, by the page they came from. The backend only keeps `step` and
 * `label` on an uploaded image, so the label carries the page it belongs to and
 * the region as fractions of that page: "<page uuid>:x,y,w,h".
 */
const crops = computed(() => {
    const map = new Map()
    for (const a of store.attachmentFiles) {
        if (a.kind !== 'photo' || a.meta?.step !== CROP_STEP) continue
        const parts = /^([0-9a-fA-F-]{36}):([\d.]+),([\d.]+),([\d.]+),([\d.]+)$/.exec(String(a.meta?.label || ''))
        if (parts) map.set(parts[1], { attachment: a, rect: { x: +parts[2], y: +parts[3], w: +parts[4], h: +parts[5] } })
    }
    return map
})

const cropFor = (pageUuid) => crops.value.get(pageUuid) || null
const thumbFor = (page) => cropFor(page.uuid)?.attachment || page

const viewerPage = computed(() => pages.value.find((p) => p.uuid === viewerUuid.value) || null)
const viewerCrop = computed(() => (viewerPage.value ? cropFor(viewerPage.value.uuid) : null))

function openPage(page) {
    viewerUuid.value = page.uuid
    viewerOpen.value = true
}

function toggle(id) {
    if (selected.has(id)) selected.delete(id)
    else if (selected.size < MAX_PAGES) selected.add(id)
    else showSnackbar(t('quotes.plan.maxPages', { max: MAX_PAGES }), 'info')
}

function selectFirst() {
    selected.clear()
    pages.value.slice(0, MAX_PAGES).forEach((p) => selected.add(p.uuid))
}

// ── Cropping ────────────────────────────────────────────────────────────────

/**
 * Load an image in a way a canvas may read back.
 *
 * A page is fetched from the API now rather than from the web root, and the API
 * answers every request with the CORS headers for this origin (the native build
 * runs on `https://localhost`, the web app on the site's own origin). Anonymous
 * CORS therefore comes first, and the canvas is not tainted even when the app
 * and the API are on different origins — which is also why the authenticated
 * page URL carries its token in the query string and not in a header.
 *
 * A deployment that answers without the header would refuse that request, so
 * fall back to a plain load: the page still displays, and the crop reports
 * itself as unavailable instead of failing silently.
 */
function loadImage(url) {
    return new Promise((resolve, reject) => {
        const attempt = (anonymous) => {
            const img = new Image()
            if (anonymous) img.crossOrigin = 'anonymous'
            img.onload = () => resolve(img)
            img.onerror = () => (anonymous ? attempt(false) : reject(new Error('crop_failed')))
            img.src = url
        }
        attempt(true)
    })
}

/** Cut `rect` (fractions of the page) out of the full-resolution page image. */
async function cropToBlob(url, rect) {
    const img = await loadImage(url)
    const nw = img.naturalWidth
    const nh = img.naturalHeight
    const sx = Math.min(nw - 1, Math.max(0, Math.round(rect.x * nw)))
    const sy = Math.min(nh - 1, Math.max(0, Math.round(rect.y * nh)))
    const sw = Math.max(1, Math.min(nw - sx, Math.round(rect.w * nw)))
    const sh = Math.max(1, Math.min(nh - sy, Math.round(rect.h * nh)))
    // Never scale up: the region keeps the pixels the server rasterised.
    const k = Math.min(1, CROP_MAX_PX / Math.max(sw, sh))
    const canvas = document.createElement('canvas')
    canvas.width = Math.max(1, Math.round(sw * k))
    canvas.height = Math.max(1, Math.round(sh * k))
    const ctx = canvas.getContext('2d')
    ctx.imageSmoothingQuality = 'high'
    ctx.fillStyle = '#fff'
    ctx.fillRect(0, 0, canvas.width, canvas.height)
    ctx.drawImage(img, sx, sy, sw, sh, 0, 0, canvas.width, canvas.height)
    let blob
    try {
        blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.92))
    } catch {
        // The image came from another origin without CORS, so the canvas is tainted.
        throw new Error('crop_blocked')
    }
    if (!blob) throw new Error('crop_failed')
    return blob
}

async function applyCrop(rect) {
    const page = viewerPage.value
    if (!page) return
    busy.value = 'crop'
    try {
        const blob = await cropToBlob(page.url, rect)
        const previous = cropFor(page.uuid)
        const label = `${page.uuid}:${[rect.x, rect.y, rect.w, rect.h].join(',')}`
        const res = await store.uploadAttachment(blob, 'photo', { step: CROP_STEP, label }, `plan-page-${page.meta?.page || 1}-crop.jpg`)
        if (!res.ok) {
            showSnackbar(res.message || t('quotes.plan.cropFailed'), 'error')
            return
        }
        if (previous) await store.deleteAttachment(previous.attachment.uuid)
        if (!selected.has(page.uuid)) toggle(page.uuid)
        showSnackbar(t('quotes.plan.cropApplied'), 'success')
        viewerOpen.value = false
    } catch (e) {
        showSnackbar(t(e?.message === 'crop_blocked' ? 'quotes.plan.cropUnavailable' : 'quotes.plan.cropFailed'), 'error')
    } finally {
        busy.value = null
    }
}

/** Drop the region and go back to sending the whole page. */
async function clearCrop() {
    const current = viewerCrop.value
    if (!current) return
    busy.value = 'crop'
    const res = await store.deleteAttachment(current.attachment.uuid)
    busy.value = null
    showSnackbar(t(res.ok ? 'quotes.plan.cropCleared' : 'quotes.plan.cropFailed'), res.ok ? 'info' : 'error')
}

/** Regions belong to the pages they were cut from, so they go when those do. */
async function dropCrops() {
    // Read the map once: each delete rebuilds it, but this snapshot is left alone.
    const current = crops.value.values()
    for (const { attachment } of current) await store.deleteAttachment(attachment.uuid)
}

// ── Plan upload ─────────────────────────────────────────────────────────────

async function upload(file) {
    if (!file) return
    if (file.type !== 'application/pdf') return showSnackbar(t('quotes.plan.pdfOnly'), 'error')
    busy.value = 'upload'
    conversionUnavailable.value = false
    try {
        if (plan.value) {
            await dropCrops()
            await store.deleteAttachment(plan.value.uuid)
        }
        const up = await store.uploadAttachment(file, 'plan_pdf', null, file.name)
        if (!up.ok) return showSnackbar(up.message || t('quotes.scan.uploadFailed'), 'error')
        const conv = await store.planPages(up.attachment.uuid)
        if (!conv.ok) {
            if (conv.code === 'pdf_conversion_unavailable') conversionUnavailable.value = true
            else showSnackbar(conv.message || t('quotes.plan.readFailed'), 'error')
            return
        }
        selectFirst()
    } finally {
        busy.value = null
    }
}

const pickPlan = async () => upload(await pickFile('application/pdf'))
const onDrop = (e) => upload(e.dataTransfer?.files?.[0])

async function pickImages() {
    const file = await pickFile('image/*')
    if (!file) return
    busy.value = 'upload'
    const blob = await compressToBlob(file, { maxSize: 2400, quality: 0.85 })
    const res = await store.uploadAttachment(blob, 'photo', { step: 'plan' }, 'plan.jpg')
    busy.value = null
    if (res.ok) selected.add(res.attachment.uuid)
    else showSnackbar(res.message || t('quotes.scan.uploadFailed'), 'error')
}

async function removePlan() {
    viewerOpen.value = false
    await dropCrops()
    await store.deleteAttachment(plan.value.uuid)
    selected.clear()
}

async function analyse() {
    busy.value = 'ai'
    // A page with a marked region is sent as that region instead of the whole sheet.
    const attachment_uuids = [...selected].map((id) => cropFor(id)?.attachment.uuid || id)
    const result = await store.aiTakeoff({ source: 'plan', space_mode: 'full', description: description.value, attachment_uuids })
    busy.value = null
    if (!result.ok) {
        const key = { ai_not_configured: 'quotes.scan.aiNotConfigured', ai_no_rooms: 'quotes.plan.noRooms' }[result.code]
        return showSnackbar(key ? t(key) : (result.message || t('quotes.scan.aiFailed')), 'error')
    }
    router.push(`/quotes/${uuid.value}/scan-result`)
}

onMounted(async () => {
    setBackButton?.(true, () => router.push('/quotes'))
    const ok = await store.load(uuid.value)
    if (!ok) {
        showSnackbar(t('quotes.errors.notFound'), 'error')
        router.replace('/quotes')
        return
    }
    selectFirst()
})
onBeforeUnmount(() => setBackButton?.(false, null))
</script>

<style scoped>
.qp {
    max-width: 720px;
    margin: 0 auto;
    padding: 16px 12px 0;
}

.qp-center {
    display: flex;
    justify-content: center;
    padding: 60px 0;
}

.qp-card {
    background: #fff;
    border-radius: 20px;
    padding: 22px 18px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
}

.qp-hero {
    display: flex;
    justify-content: center;
}

.qp-title {
    font-size: 22px;
    font-weight: 800;
    text-align: center;
    color: #111827;
}

.qp-sub {
    text-align: center;
    color: #6b7280;
    margin: 4px 0 16px;
}

.qp-drop {
    width: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
    padding: 26px 12px;
    border: 2px dashed #cbd5e1;
    border-radius: 16px;
    background: #f8fafc;
    color: #111827;
    cursor: pointer;
}

.qp-drop small {
    color: #6b7280;
}

.qp-file {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 10px;
    font-size: 14px;
}

.qp-file span {
    flex: 1;
}

.qp-pages-head {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    margin: 16px 0 8px;
}

.qp-pages-head h2 {
    font-size: 15px;
    font-weight: 800;
}

.qp-pages-head small {
    color: #6b7280;
}

.qp-pages-hint {
    display: flex;
    align-items: center;
    gap: 5px;
    margin: 0 0 8px;
    font-size: 12.5px;
    color: #6b7280;
}

.qp-pages {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(110px, 1fr));
    gap: 8px;
}

.qp-page {
    position: relative;
    border: 2px solid #e5e7eb;
    border-radius: 10px;
    overflow: hidden;
    background: #fff;
    aspect-ratio: 3 / 4;
}

.qp-page-open {
    display: block;
    width: 100%;
    height: 100%;
    padding: 0;
    border: 0;
    background: none;
    cursor: zoom-in;
}

.qp-page-open img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

/* A region is not page-shaped, so show all of it rather than filling the tile. */
.qp-page-img--crop {
    object-fit: contain !important;
    background: #f1f5f9;
}

.qp-page--on {
    border-color: #22c55e;
}

.qp-page-no {
    position: absolute;
    bottom: 4px;
    inset-inline-start: 4px;
    padding: 0 6px;
    border-radius: 6px;
    background: rgba(0, 0, 0, 0.6);
    color: #fff;
    font-size: 11px;
    pointer-events: none;
}

.qp-page-tag {
    position: absolute;
    bottom: 4px;
    inset-inline-end: 4px;
    display: inline-flex;
    align-items: center;
    gap: 3px;
    padding: 0 6px;
    border-radius: 6px;
    background: #f59e0b;
    color: #fff;
    font-size: 10.5px;
    font-weight: 700;
    pointer-events: none;
}

.qp-page-zoom {
    position: absolute;
    top: 4px;
    inset-inline-start: 4px;
    display: inline-flex;
    padding: 2px;
    border-radius: 6px;
    background: rgba(0, 0, 0, 0.45);
    pointer-events: none;
}

.qp-page-tick {
    position: absolute;
    top: 0;
    inset-inline-end: 0;
    z-index: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    padding: 0;
    border: 0;
    background: none;
    cursor: pointer;
}

.qp-page-tick .v-icon {
    background: #fff;
    border-radius: 50%;
}

.qp-actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 8px;
    margin-top: 16px;
}

.qp-actions .v-btn {
    text-transform: none;
}

.qp-primary {
    background: var(--main-gradient) !important;
    color: #fff !important;
    font-weight: 700;
}

.qp-note {
    text-align: end;
    font-size: 12.5px;
    color: #6b7280;
    margin: 8px 0 0;
}
</style>
