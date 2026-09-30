<template>
    <div class="qdoc" :style="{ paddingBottom: `${140 + bottomInset}px` }">
        <div v-if="!doc" class="qdoc-center"><v-progress-circular indeterminate color="primary" /></div>
        <template v-else>
            <!-- Status and warnings -->
            <section class="qdoc-status">
                <div class="qdoc-status-main">
                    <v-chip :color="statusColor" variant="flat" size="small">{{ $t(`quotes.status.${quote.status}`) }}</v-chip>
                    <span v-if="quote.revision > 1" class="qdoc-rev">{{ $t('quotes.revision', { n: quote.revision }) }}</span>
                    <span v-if="quote.finalized_at" class="qdoc-approved"><v-icon size="15">mdi-check-decagram</v-icon>{{ $t('quotes.document.approved') }}</span>
                    <SaveStatus :state="store.saveState" />
                </div>
                <div class="qdoc-langs" role="group" :aria-label="$t('quotes.details.language')">
                    <v-btn-toggle :model-value="quote.locale" mandatory density="compact" color="primary" :disabled="readonly" @update:model-value="setHeader({ locale: $event })">
                        <v-btn value="en" size="small">EN</v-btn>
                        <v-btn value="he" size="small">עב</v-btn>
                    </v-btn-toggle>
                </div>
            </section>

            <v-alert v-if="meta.drawing_out_of_date" type="warning" variant="tonal" density="compact" class="mb-2">
                {{ $t('quotes.document.drawingChanged') }}
                <v-btn size="small" variant="text" @click="router.push(`/quotes/${uuid}/quantities`)">{{ $t('quotes.document.reviewQuantities') }}</v-btn>
            </v-alert>
            <v-alert v-if="meta.missing_count" :type="store.canApprove ? 'info' : 'warning'" variant="tonal" density="compact" class="mb-2">
                {{ store.canApprove ? $t('quotes.document.missingManager', { n: meta.missing_count }) : $t('quotes.document.missingBlocked', { n: meta.missing_count }) }}
                <v-btn size="small" variant="text" @click="router.push(`/quotes/${uuid}/quantities`)">{{ $t('quotes.boq.showMissing') }}</v-btn>
            </v-alert>
            <v-alert v-if="quote.status === 'signed'" type="success" variant="tonal" density="compact" class="mb-2">
                {{ $t('quotes.document.signedBy', { name: quote.client_signed_name, date: formatDate(quote.signed_at) }) }}
                <div class="qdoc-small">{{ $t('quotes.document.editCreatesRevision', { n: quote.revision + 1 }) }}</div>
            </v-alert>
            <v-alert v-else-if="quote.status === 'sent'" type="info" variant="tonal" density="compact" class="mb-2">
                {{ $t('quotes.document.awaitingSignature') }}
            </v-alert>

            <!-- Quote settings -->
            <v-expansion-panels v-model="settingsPanel" class="qdoc-settings">
                <v-expansion-panel value="settings">
                    <v-expansion-panel-title><v-icon size="18" class="me-2">mdi-cog-outline</v-icon>{{ $t('quotes.document.settings') }}</v-expansion-panel-title>
                    <v-expansion-panel-text>
                        <div class="qdoc-grid">
                            <v-text-field :model-value="quote.quote_date" type="date" :label="$t('quotes.details.quoteDate')" v-bind="field" @change="setHeader({ quote_date: $event.target.value })" />
                            <v-text-field :model-value="quote.valid_until" type="date" :label="$t('quotes.document.validUntil')" v-bind="field" @change="setHeader({ valid_until: $event.target.value })" />
                            <v-text-field :model-value="quote.tax_label" :label="$t('quotes.totals.taxLabel')" v-bind="field" @change="setHeader({ tax_label: $event.target.value })" />
                            <v-text-field :model-value="quote.tax_rate" type="number" min="0" max="100" step="0.001" suffix="%" :label="$t('quotes.totals.taxRate')" v-bind="field" @change="setHeader({ tax_rate: Number($event.target.value) || 0 })" />
                        </div>
                        <v-textarea :model-value="quote.terms || ''" rows="3" auto-grow :label="$t('quotes.document.terms')" v-bind="field" class="mt-3" @change="setHeader({ terms: $event.target.value })" />
                        <div class="qdoc-links">
                            <v-btn size="small" variant="text" prepend-icon="mdi-account-edit-outline" @click="router.push(`/quotes/${uuid}/details?back=/quotes/${uuid}/document`)">{{ $t('quotes.document.editClient') }}</v-btn>
                        </div>
                    </v-expansion-panel-text>
                </v-expansion-panel>
            </v-expansion-panels>

            <DocumentView :doc="doc" class="qdoc-view" />
        </template>

        <!-- Actions -->
        <div v-if="doc" class="qdoc-bar" :style="{ bottom: `${64 + bottomInset}px` }">
            <div class="qdoc-bar-inner">
                <v-btn v-if="!quote.finalized_at && quote.status === 'draft'" variant="tonal" prepend-icon="mdi-check-decagram-outline" :loading="busy.approve" :disabled="readonly" @click="approve">
                    {{ $t('quotes.document.approve') }}
                </v-btn>
                <v-btn variant="tonal" prepend-icon="mdi-file-pdf-box" :loading="busy.pdf" @click="pdf">{{ $t('quotes.document.pdf') }}</v-btn>
                <v-btn variant="tonal" prepend-icon="mdi-printer-outline" :loading="busy.pdf" @click="pdf">{{ $t('quotes.document.print') }}</v-btn>
                <v-btn variant="tonal" prepend-icon="mdi-receipt-text-outline" :loading="busy.invoice" :disabled="!authStore.canCreateReports" @click="toInvoice">{{ $t('quotes.document.toInvoice') }}</v-btn>
                <v-btn class="qdoc-send" rounded="pill" prepend-icon="mdi-send" :disabled="!store.canShare" @click="openShare">{{ $t('quotes.document.sendToClient') }}</v-btn>
            </div>
        </div>

        <ShareSheet v-model="shareOpen" :url="shareUrl" :title="$t('quotes.share.title')" :subtitle="$t('quotes.share.subtitle')"
            :message="$t('quotes.share.message', { title: doc?.title || '', number: doc?.number || '', company: doc?.contractor?.name || '' })"
            :subject="`${doc?.title || ''} ${doc?.number || ''} — ${doc?.contractor?.name || ''}`" :email="quote?.recipient_email || ''"
            :phone="quote?.recipient_phone || quote?.phone || ''" :sending="busy.email" :hint="$t('quotes.share.signHint')" @send-email="sendEmail" />

        <QuoteBottomNav v-if="store.quote" :quote-uuid="uuid" active="quote" :bottom-inset="bottomInset"
            :missing-count="meta.missing_count || 0" :out-of-date="!!meta.drawing_out_of_date" />
    </div>
</template>

<script setup>
import { computed, inject, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useQuoteStore } from '@/stores/quote'
import { useAuthStore } from '@/stores/auth'
import { useSnackbar } from '@/composables/useSnackbar'
import { QuoteApi } from '@/services/QuoteService'
import { openUrl } from '@/utils/fileSave'
import DocumentView from '@/components/quotes/DocumentView.vue'
import QuoteBottomNav from '@/components/quotes/QuoteBottomNav.vue'
import SaveStatus from '@/components/quotes/SaveStatus.vue'
import ShareSheet from '@/components/quotes/ShareSheet.vue'

/**
 * Screen 3.4 — the finished price quote: approve, PDF/print, send to the
 * client for remote signing (WhatsApp / Gmail / email) and convert to an invoice.
 */
defineProps({ bottomInset: { type: Number, default: 0 } })

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const store = useQuoteStore()
const authStore = useAuthStore()
const { showSnackbar } = useSnackbar()
const setBackButton = inject('setBackButton', null)

const uuid = computed(() => String(route.params.quoteId))
const quote = computed(() => store.quote || {})
const readonly = computed(() => !store.canEdit)
const doc = ref(null)
const meta = ref({})
const settingsPanel = ref(null)
const shareOpen = ref(false)
const shareUrl = ref('')
const busy = reactive({ approve: false, pdf: false, email: false, invoice: false })
const field = computed(() => ({ variant: 'outlined', density: 'compact', hideDetails: true, disabled: readonly.value }))

const statusColor = computed(() => ({ draft: 'grey', sent: 'blue', signed: 'green', cancelled: 'red' }[quote.value.status] || 'grey'))
const formatDate = (v) => (v ? new Date(String(v).replace(' ', 'T')).toLocaleDateString() : '')

async function loadDoc() {
    const res = await QuoteApi.document(uuid.value)
    if (!res?.status) return
    doc.value = res.data.document
    meta.value = res.data
    store.quote = { ...store.quote, ...res.data.quote }
    if (res.data.public_url) shareUrl.value = res.data.public_url
}

async function setHeader(patch) {
    await store.updateHeader(patch, { immediate: true })
    await loadDoc()
}

function explain(result, fallback) {
    if (result.code === 'missing_prices') showSnackbar(t('quotes.document.missingBlockedShort'), 'warning')
    else showSnackbar(result.message || fallback, 'error')
}

async function approve() {
    busy.approve = true
    const result = await store.finalize()
    busy.approve = false
    if (result.ok) {
        showSnackbar(t('quotes.document.approvedToast'), 'success')
        await loadDoc()
    } else {
        explain(result, t('quotes.errors.generic'))
    }
}

async function pdf() {
    busy.pdf = true
    const result = await store.pdf('quote')
    busy.pdf = false
    if (!result.ok) return explain(result, t('quotes.errors.pdf'))

    // The generated quote is kept with the other documents, so say where it went.
    showSnackbar(
        result.folderUuid ? t('quotes.document.pdfFiled') : t('quotes.document.pdfInMyReports'),
        'success',
    )
    openUrl(result.url)
}

async function openShare() {
    shareOpen.value = true
    if (shareUrl.value && quote.value.status !== 'draft') return
    const result = await store.share()
    if (result.ok) {
        shareUrl.value = result.url
        await loadDoc()
    } else {
        shareOpen.value = false
        explain(result, t('quotes.errors.generic'))
    }
}

async function sendEmail(email) {
    busy.email = true
    const result = await store.sendEmail(email)
    busy.email = false
    if (result.ok && result.queued) {
        showSnackbar(t('quotes.share.emailSent', { email }), 'success')
        shareOpen.value = false
        await loadDoc()
    } else {
        explain(result, t('quotes.share.emailFailed'))
    }
}

async function toInvoice() {
    busy.invoice = true
    await store.saveAll()
    const res = await QuoteApi.convertToInvoice(uuid.value)
    busy.invoice = false
    if (!res?.status) return showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
    showSnackbar(t('invoices.createdFromQuote'), 'success')
    router.push(`/invoices/${res.data.invoice.uuid}`)
}

onMounted(async () => {
    setBackButton?.(true, () => router.push('/quotes'))
    const ok = await store.load(uuid.value)
    if (!ok) {
        showSnackbar(t('quotes.errors.notFound'), 'error')
        router.replace('/quotes')
        return
    }
    await store.saveAll()
    await loadDoc()
})
onBeforeUnmount(() => setBackButton?.(false, null))
</script>

<style scoped>
.qdoc {
    max-width: 900px;
    margin: 0 auto;
    padding: 14px 12px 0;
}

.qdoc-center {
    display: flex;
    justify-content: center;
    padding: 60px 0;
}

.qdoc-status {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 10px;
}

.qdoc-status-main {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
}

.qdoc-rev {
    font-size: 12.5px;
    color: #6b7280;
    font-weight: 600;
}

.qdoc-approved {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    font-size: 12.5px;
    font-weight: 700;
    color: #16a34a;
}

.qdoc-small {
    font-size: 12px;
    opacity: 0.85;
}

.qdoc-settings {
    margin-bottom: 12px;
}

.qdoc-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
    gap: 10px;
}

.qdoc-links {
    margin-top: 6px;
}

.qdoc-links .v-btn {
    text-transform: none;
}

.qdoc-bar {
    position: fixed;
    inset-inline: 0;
    z-index: 1000;
    padding: 0 10px 8px;
    pointer-events: none;
}

.qdoc-bar-inner {
    pointer-events: auto;
    max-width: 900px;
    margin: 0 auto;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    background: rgba(255, 255, 255, 0.97);
    border-radius: 16px;
    padding: 8px 10px;
    box-shadow: 0 8px 26px rgba(0, 0, 0, 0.15);
}

.qdoc-bar-inner .v-btn {
    text-transform: none;
}

.qdoc-send {
    margin-inline-start: auto;
    background: var(--main-gradient) !important;
    color: #fff !important;
    font-weight: 700;
}
</style>
