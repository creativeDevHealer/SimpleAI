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
            <div class="qp-pages">
                <button v-for="page in pages" :key="page.uuid" type="button" class="qp-page" :class="{ 'qp-page--on': selected.has(page.uuid) }" @click="toggle(page.uuid)">
                    <img :src="page.url" alt="" />
                    <span class="qp-page-no">{{ page.meta?.page || '' }}</span>
                    <v-icon v-if="selected.has(page.uuid)" class="qp-page-check" color="primary">mdi-check-circle</v-icon>
                </button>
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

/**
 * Quote from an architect's PDF plan: upload the plan, pick the pages, and the
 * AI reads the rooms and dimensions straight into the drawing.
 */
defineProps({ bottomInset: { type: Number, default: 0 } })

const MAX_PAGES = 12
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

const plan = computed(() => [...store.attachments].reverse().find((a) => a.kind === 'plan_pdf') || null)
const pages = computed(() => store.attachments.filter((a) =>
    (a.kind === 'plan_page' && (!plan.value || a.meta?.source === plan.value.uuid)) || (a.kind === 'photo' && a.meta?.step === 'plan')))

function toggle(id) {
    if (selected.has(id)) selected.delete(id)
    else if (selected.size < MAX_PAGES) selected.add(id)
    else showSnackbar(t('quotes.plan.maxPages', { max: MAX_PAGES }), 'info')
}

function selectFirst() {
    selected.clear()
    pages.value.slice(0, MAX_PAGES).forEach((p) => selected.add(p.uuid))
}

async function upload(file) {
    if (!file) return
    if (file.type !== 'application/pdf') return showSnackbar(t('quotes.plan.pdfOnly'), 'error')
    busy.value = 'upload'
    conversionUnavailable.value = false
    try {
        if (plan.value) await store.deleteAttachment(plan.value.uuid)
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
    await store.deleteAttachment(plan.value.uuid)
    selected.clear()
}

async function analyse() {
    busy.value = 'ai'
    const result = await store.aiTakeoff({ source: 'plan', space_mode: 'full', description: description.value, attachment_uuids: [...selected] })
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

.qp-pages {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(110px, 1fr));
    gap: 8px;
}

.qp-page {
    position: relative;
    padding: 0;
    border: 2px solid #e5e7eb;
    border-radius: 10px;
    overflow: hidden;
    background: #fff;
    aspect-ratio: 3 / 4;
    cursor: pointer;
}

.qp-page img {
    width: 100%;
    height: 100%;
    object-fit: cover;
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
}

.qp-page-check {
    position: absolute;
    top: 4px;
    inset-inline-end: 4px;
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
