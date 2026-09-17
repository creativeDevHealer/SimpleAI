<template>
    <div class="ie" :style="{ paddingBottom: `${120 + bottomInset}px` }">
        <div v-if="loading" class="ie-center"><v-progress-circular indeterminate color="primary" /></div>
        <template v-else>
            <div class="ie-head">
                <div>
                    <div class="ie-overline">{{ $t('invoices.invoice') }}</div>
                    <h1>{{ invoice?.number_display || $t('invoices.draftNumber') }}</h1>
                    <div class="ie-status">
                        <v-chip size="small" :color="statusColor" variant="flat">{{ $t(`invoices.status.${invoice?.status || 'draft'}`) }}</v-chip>
                        <span v-if="saveState" class="ie-save">{{ $t(`quotes.saveState.${saveState}`) }}</span>
                    </div>
                </div>
                <v-btn-toggle v-model="tab" mandatory density="comfortable" color="primary" class="ie-tabs">
                    <v-btn value="edit" prepend-icon="mdi-pencil-outline">{{ $t('invoices.edit') }}</v-btn>
                    <v-btn value="preview" prepend-icon="mdi-eye-outline" :disabled="!invoice">{{ $t('invoices.preview') }}</v-btn>
                </v-btn-toggle>
            </div>

            <v-alert v-if="locked && invoice?.status !== 'cancelled'" type="info" variant="tonal" density="compact" class="mb-3">{{ $t('invoices.lockedNotice') }}</v-alert>
            <v-alert v-if="invoice?.status === 'cancelled'" type="error" variant="tonal" density="compact" class="mb-3">
                {{ $t('invoices.cancelledNotice') }}<span v-if="invoice.cancel_reason"> — {{ invoice.cancel_reason }}</span>
            </v-alert>

            <!-- Edit -->
            <section v-if="tab === 'edit'" class="ie-card">
                <h2>{{ $t('invoices.client') }}</h2>
                <div class="ie-grid">
                    <v-text-field v-model="form.client_name" :label="$t('invoices.clientName')" v-bind="fp" />
                    <v-text-field v-model="form.client_email" type="email" :label="$t('quotes.recipient.email')" v-bind="fp" />
                    <v-text-field v-model="form.client_phone" type="tel" :label="$t('quotes.recipient.phone')" v-bind="fp" />
                    <v-text-field v-model="form.claim_number" :label="$t('quotes.recipient.claimNumber')" v-bind="fp" />
                    <v-text-field v-model="form.client_address" :label="$t('quotes.recipient.address')" v-bind="fp" class="ie-span2" />
                    <v-text-field v-model="form.client_zip" :label="$t('quotes.recipient.zip')" v-bind="fp" />
                </div>

                <h2>{{ $t('invoices.details') }}</h2>
                <div class="ie-grid">
                    <v-text-field v-model="form.title" :label="$t('invoices.titleField')" v-bind="fp" class="ie-span2" />
                    <v-text-field v-model="form.invoice_date" type="date" :label="$t('invoices.date')" v-bind="fp" />
                    <v-text-field v-model="form.due_date" type="date" :label="$t('invoices.dueDate')" v-bind="fpDue" />
                    <v-text-field v-model="form.currency" maxlength="3" :label="$t('quotes.pricing.currency')" v-bind="fp" />
                    <v-text-field v-model="form.tax_label" :label="$t('quotes.totals.taxLabel')" v-bind="fp" />
                    <v-text-field v-model.number="form.tax_rate" type="number" min="0" max="100" step="0.001" suffix="%" :label="$t('quotes.totals.taxRate')" v-bind="fp" />
                    <v-select v-model="form.locale" :items="[{ title: 'English', value: 'en' }, { title: 'עברית', value: 'he' }]" :label="$t('quotes.details.language')" v-bind="fp" />
                </div>

                <h2>{{ $t('invoices.lines') }}</h2>
                <div class="ie-lines">
                    <div v-for="(line, i) in form.items" :key="i" class="ie-line">
                        <div class="ie-line-main">
                            <v-text-field v-model="line.name" :label="$t('quotes.addItem.name')" v-bind="fp" />
                            <v-text-field v-model="line.description" :label="$t('quotes.boq.description')" v-bind="fp" />
                        </div>
                        <div class="ie-line-nums">
                            <v-text-field v-model.number="line.qty" type="number" min="0" step="0.01" :label="$t('quotes.boq.quantity')" v-bind="fp" />
                            <v-select v-model="line.unit" :items="unitOptions" :label="$t('quotes.boq.unit')" v-bind="fp" />
                            <v-text-field v-model.number="line.unit_price" type="number" min="0" step="0.01" :label="$t('quotes.boq.unitPrice')" v-bind="fp" />
                            <v-text-field v-model.number="line.discount_pct" type="number" min="0" max="100" step="0.5" suffix="%" :label="$t('quotes.boq.discount')" v-bind="fp" />
                            <div class="ie-line-total">{{ money(lineTotal(line)) }}</div>
                            <v-btn v-if="!locked" icon size="small" variant="text" color="error" :aria-label="$t('common.delete')" @click="form.items.splice(i, 1)"><v-icon>mdi-delete-outline</v-icon></v-btn>
                        </div>
                    </div>
                    <v-btn v-if="!locked" variant="tonal" prepend-icon="mdi-plus" @click="addLine">{{ $t('invoices.addLine') }}</v-btn>
                </div>

                <div class="ie-totals">
                    <div>{{ $t('quotes.totals.subtotal') }} <strong>{{ money(totals.subtotal) }}</strong></div>
                    <div>{{ form.tax_label || $t('quotes.totals.tax') }} ({{ form.tax_rate || 0 }}%) <strong>{{ money(totals.tax) }}</strong></div>
                    <div class="ie-grand">{{ $t('quotes.totals.total') }} <strong>{{ money(totals.total) }}</strong></div>
                </div>

                <h2>{{ $t('invoices.notes') }}</h2>
                <v-textarea v-model="form.notes" rows="2" auto-grow :label="$t('invoices.notesPrinted')" v-bind="fp" />
                <v-textarea v-model="form.internal_notes" rows="2" auto-grow :label="$t('invoices.internalNotes')" v-bind="fpInternal" class="mt-3" :hint="$t('invoices.internalHint')" />
                <p class="ie-hint">{{ $t('invoices.internalHint') }}</p>
            </section>

            <!-- Preview -->
            <section v-else>
                <div v-if="!doc" class="ie-center"><v-progress-circular indeterminate color="primary" /></div>
                <DocumentView v-else :doc="doc" />
            </section>
        </template>

        <!-- Actions -->
        <div v-if="!loading" class="ie-bar" :style="{ bottom: `${bottomInset}px` }">
            <div class="ie-bar-inner">
                <v-btn v-if="!invoice" class="ie-primary" :loading="busy.save" :disabled="!canSaveNew" @click="createInvoice">{{ $t('invoices.saveDraft') }}</v-btn>
                <template v-else>
                    <v-btn v-if="invoice.status === 'draft'" variant="tonal" prepend-icon="mdi-check-decagram-outline" :loading="busy.issue" @click="issue">{{ $t('invoices.issue') }}</v-btn>
                    <v-btn variant="tonal" prepend-icon="mdi-file-pdf-box" :loading="busy.pdf" @click="pdf">{{ $t('quotes.document.pdf') }}</v-btn>
                    <v-btn v-if="invoice.status !== 'cancelled'" variant="tonal" :prepend-icon="invoice.status === 'paid' ? 'mdi-cash-remove' : 'mdi-cash-check'" :loading="busy.paid" @click="togglePaid">
                        {{ invoice.status === 'paid' ? $t('invoices.markUnpaid') : $t('invoices.markPaid') }}
                    </v-btn>
                    <v-menu location="top">
                        <template #activator="{ props: menu }"><v-btn v-bind="menu" icon variant="text" :aria-label="$t('quotes.hub.actions')"><v-icon>mdi-dots-vertical</v-icon></v-btn></template>
                        <v-list density="compact">
                            <v-list-item v-if="invoice.status !== 'cancelled' && invoice.status !== 'draft'" prepend-icon="mdi-cancel" :title="$t('invoices.cancel')" base-color="error" @click="cancelOpen = true" />
                            <v-list-item v-if="invoice.status === 'draft' && authStore.canDeleteReports" prepend-icon="mdi-delete-outline" :title="$t('common.delete')" base-color="error" @click="remove" />
                            <v-list-item v-if="invoice.quote_id" prepend-icon="mdi-file-document-outline" :title="$t('invoices.openQuote')" @click="openQuote" />
                        </v-list>
                    </v-menu>
                    <v-btn v-if="invoice.status !== 'cancelled'" class="ie-primary" rounded="pill" prepend-icon="mdi-send" :disabled="!authStore.canShareReports" @click="openShare">{{ $t('invoices.send') }}</v-btn>
                </template>
            </div>
        </div>

        <ShareSheet v-model="shareOpen" :url="shareUrl" :title="$t('invoices.shareTitle')"
            :message="$t('invoices.shareMessage', { number: invoice?.number_display || '', company: doc?.contractor?.name || '' })"
            :subject="`${$t('invoices.invoice')} ${invoice?.number_display || ''} — ${doc?.contractor?.name || ''}`"
            :email="form.client_email || ''" :phone="form.client_phone || ''" :sending="busy.email" @send-email="sendEmail" />

        <v-dialog v-model="cancelOpen" max-width="440">
            <v-card>
                <v-card-title class="font-weight-bold">{{ $t('invoices.cancelTitle') }}</v-card-title>
                <v-card-text>
                    <p class="mb-3">{{ $t('invoices.cancelHint') }}</p>
                    <v-textarea v-model="cancelReason" rows="2" auto-grow :label="$t('invoices.cancelReason')" variant="outlined" hide-details />
                </v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" @click="cancelOpen = false">{{ $t('common.back') }}</v-btn>
                    <v-btn color="error" variant="flat" :loading="busy.cancel" @click="cancelInvoice">{{ $t('invoices.cancel') }}</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

<script setup>
import { computed, inject, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { useSnackbar } from '@/composables/useSnackbar'
import { InvoiceApi } from '@/services/QuoteService'
import { openUrl } from '@/utils/fileSave'
import { UNITS, round } from '@/utils/quoteCalc'
import { formatMoney, unitLabel } from '@/utils/quoteUnits'
import DocumentView from '@/components/quotes/DocumentView.vue'
import ShareSheet from '@/components/quotes/ShareSheet.vue'

/**
 * Screen 3.5 — a standard invoice: edit while it is a draft, then issue,
 * send (WhatsApp / email), mark as paid, or cancel the document.
 * Internal notes are never printed or shared.
 */
defineProps({ bottomInset: { type: Number, default: 0 } })

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const authStore = useAuthStore()
const { showSnackbar } = useSnackbar()
const setBackButton = inject('setBackButton', null)

const HEADER = ['title', 'client_name', 'client_address', 'client_zip', 'client_phone', 'client_email', 'claim_number', 'invoice_date', 'due_date', 'currency', 'tax_label', 'tax_rate', 'notes', 'internal_notes', 'locale']
const today = () => new Date().toISOString().slice(0, 10)
const plus30 = () => new Date(Date.now() + 30 * 86400000).toISOString().slice(0, 10)

const loading = ref(true)
const invoice = ref(null)
const doc = ref(null)
const tab = ref('edit')
const saveState = ref(null)
const shareOpen = ref(false)
const shareUrl = ref('')
const cancelOpen = ref(false)
const cancelReason = ref('')
const busy = reactive({ save: false, issue: false, pdf: false, paid: false, email: false, cancel: false })
const form = reactive({
    title: '', client_name: '', client_address: '', client_zip: '', client_phone: '', client_email: '', claim_number: '',
    invoice_date: today(), due_date: plus30(), currency: 'USD', tax_label: '', tax_rate: 0, notes: '', internal_notes: '', locale: 'en',
    items: [{ name: '', description: '', qty: 1, unit: 'EA', unit_price: 0, discount_pct: 0 }],
})
let hydrating = false
let saveTimer = null

const locked = computed(() => !!invoice.value && invoice.value.status !== 'draft')
const fp = computed(() => ({ variant: 'outlined', density: 'compact', hideDetails: true, disabled: locked.value }))
const fpDue = computed(() => ({ variant: 'outlined', density: 'compact', hideDetails: true, disabled: invoice.value?.status === 'cancelled' }))
const fpInternal = { variant: 'outlined', density: 'compact', hideDetails: true }
const unitOptions = computed(() => Object.keys(UNITS).map((u) => ({ title: unitLabel(u, form.locale), value: u })))
const money = (v) => formatMoney(v, form.currency || 'USD', form.locale)
const statusColor = computed(() => ({ draft: 'grey', issued: 'indigo', sent: 'blue', paid: 'green', cancelled: 'red' }[invoice.value?.status || 'draft']))
const canSaveNew = computed(() => form.client_name.trim() && form.items.some((l) => l.name.trim()))

const lineTotal = (l) => round((Number(l.qty) || 0) * (Number(l.unit_price) || 0) * (1 - (Number(l.discount_pct) || 0) / 100), 2)
const totals = computed(() => {
    const subtotal = round(form.items.reduce((s, l) => s + lineTotal(l), 0), 2)
    const tax = round((subtotal * (Number(form.tax_rate) || 0)) / 100, 2)
    return { subtotal, tax, total: round(subtotal + tax, 2) }
})

function hydrate(inv) {
    hydrating = true
    invoice.value = inv
    for (const k of HEADER) form[k] = inv[k] ?? (k === 'tax_rate' ? 0 : '')
    form.items = (inv.items || []).map((l) => ({ ...l }))
    setTimeout(() => { hydrating = false }, 0)
}

function payload() {
    const data = Object.fromEntries(HEADER.map((k) => [k, form[k]]))
    data.currency = String(data.currency || 'USD').toUpperCase()
    if (!locked.value) data.items = form.items.filter((l) => l.name.trim())
    else return { internal_notes: form.internal_notes, due_date: form.due_date }
    return data
}

/** Drafts autosave; issued invoices only save the fields that stay editable. */
watch(form, () => {
    if (hydrating || !invoice.value || invoice.value.status === 'cancelled' && !form.internal_notes) return
    saveState.value = 'pending'
    clearTimeout(saveTimer)
    saveTimer = setTimeout(save, 900)
}, { deep: true })

async function save() {
    if (!invoice.value) return
    saveState.value = 'saving'
    const data = invoice.value.status === 'cancelled' ? { internal_notes: form.internal_notes } : payload()
    const res = await InvoiceApi.update(invoice.value.uuid, data)
    if (res?.status) {
        invoice.value = res.data.invoice
        saveState.value = 'saved'
        doc.value = null
    } else {
        saveState.value = 'error'
        showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
    }
}

async function createInvoice() {
    busy.save = true
    const res = await InvoiceApi.create(payload())
    busy.save = false
    if (!res?.status) return showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
    hydrate(res.data.invoice)
    saveState.value = 'saved'
    router.replace(`/invoices/${res.data.invoice.uuid}`)
}

function addLine() {
    form.items.push({ name: '', description: '', qty: 1, unit: 'EA', unit_price: 0, discount_pct: 0 })
}

async function loadDoc() {
    if (!invoice.value) return
    const res = await InvoiceApi.document(invoice.value.uuid)
    if (res?.status) {
        doc.value = res.data.document
        if (res.data.public_url) shareUrl.value = res.data.public_url
    }
}

async function flush() {
    clearTimeout(saveTimer)
    if (saveState.value === 'pending') await save()
}

async function issue() {
    await flush()
    busy.issue = true
    const res = await InvoiceApi.issue(invoice.value.uuid)
    busy.issue = false
    if (!res?.status) return showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
    hydrate(res.data.invoice)
    doc.value = null
    showSnackbar(t('invoices.issued', { number: res.data.invoice.number_display }), 'success')
}

async function pdf() {
    await flush()
    busy.pdf = true
    const res = await InvoiceApi.pdf(invoice.value.uuid)
    busy.pdf = false
    if (res?.status) openUrl(res.data.file_url)
    else showSnackbar(res?.message || t('quotes.errors.pdf'), 'error')
}

async function togglePaid() {
    busy.paid = true
    const res = await InvoiceApi.markPaid(invoice.value.uuid, invoice.value.status !== 'paid')
    busy.paid = false
    if (res?.status) {
        hydrate(res.data.invoice)
        doc.value = null
    } else {
        showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
    }
}

async function openShare() {
    await flush()
    shareOpen.value = true
    const res = await InvoiceApi.share(invoice.value.uuid)
    if (res?.status) {
        shareUrl.value = res.data.url
        hydrate(res.data.invoice)
        loadDoc()
    } else {
        shareOpen.value = false
        showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
    }
}

async function sendEmail(email) {
    busy.email = true
    const res = await InvoiceApi.sendEmail(invoice.value.uuid, email)
    busy.email = false
    if (res?.status && res.data.queued) {
        hydrate(res.data.invoice)
        shareOpen.value = false
        showSnackbar(t('quotes.share.emailSent', { email }), 'success')
    } else {
        showSnackbar(res?.message || t('quotes.share.emailFailed'), 'error')
    }
}

async function cancelInvoice() {
    busy.cancel = true
    const res = await InvoiceApi.cancel(invoice.value.uuid, cancelReason.value)
    busy.cancel = false
    if (!res?.status) return showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
    cancelOpen.value = false
    hydrate(res.data.invoice)
    doc.value = null
    showSnackbar(t('invoices.cancelled'), 'success')
}

async function remove() {
    if (!window.confirm(t('invoices.confirmDelete'))) return
    const res = await InvoiceApi.remove(invoice.value.uuid)
    if (res?.status) router.replace('/invoices')
    else showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
}

async function openQuote() {
    const { QuoteApi } = await import('@/services/QuoteService')
    const res = await QuoteApi.list()
    const quote = res?.data?.find((q) => q.id === invoice.value.quote_id)
    if (quote) router.push(`/quotes/${quote.uuid}/document`)
}

watch(tab, (v) => {
    if (v === 'preview') flush().then(loadDoc)
})

onMounted(async () => {
    setBackButton?.(true, () => router.push('/invoices'))
    const id = route.params.invoiceId
    if (id && id !== 'new') {
        const res = await InvoiceApi.get(String(id))
        if (!res?.status) {
            showSnackbar(t('invoices.notFound'), 'error')
            router.replace('/invoices')
            return
        }
        hydrate(res.data.invoice)
        if (res.data.invoice.status !== 'draft') tab.value = 'preview'
    }
    loading.value = false
})

onBeforeUnmount(async () => {
    setBackButton?.(false, null)
    await flush()
})
</script>

<style scoped>
.ie {
    max-width: 900px;
    margin: 0 auto;
    padding: 16px 12px 0;
}

.ie-center {
    display: flex;
    justify-content: center;
    padding: 50px 0;
}

.ie-head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 12px;
}

.ie-overline {
    font-size: 11.5px;
    font-weight: 700;
    color: #16a34a;
    text-transform: uppercase;
    letter-spacing: 0.06em;
}

.ie-head h1 {
    font-size: 24px;
    font-weight: 800;
    color: #111827;
}

.ie-status {
    display: flex;
    align-items: center;
    gap: 10px;
}

.ie-save {
    font-size: 12px;
    color: #6b7280;
}

.ie-tabs .v-btn {
    text-transform: none;
}

.ie-card {
    background: #fff;
    border-radius: 16px;
    padding: 16px;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.06);
}

.ie-card h2 {
    font-size: 15px;
    font-weight: 800;
    color: #1f2937;
    margin: 14px 0 8px;
}

.ie-card h2:first-child {
    margin-top: 0;
}

.ie-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
    gap: 10px;
}

.ie-span2 {
    grid-column: span 2;
}

.ie-lines {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.ie-lines > .v-btn {
    align-self: flex-start;
    text-transform: none;
}

.ie-line {
    border: 1px solid #eceef1;
    border-radius: 12px;
    padding: 10px;
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.ie-line-main {
    display: grid;
    grid-template-columns: 1fr 1.4fr;
    gap: 8px;
}

.ie-line-nums {
    display: grid;
    grid-template-columns: 1fr 0.9fr 1.1fr 0.9fr auto auto;
    gap: 8px;
    align-items: center;
}

.ie-line-total {
    font-weight: 800;
    white-space: nowrap;
    padding: 0 4px;
}

.ie-totals {
    margin: 14px 0 0;
    margin-inline-start: auto;
    max-width: 300px;
    display: flex;
    flex-direction: column;
    gap: 3px;
    font-size: 14px;
}

.ie-totals div {
    display: flex;
    justify-content: space-between;
}

.ie-grand {
    border-top: 2px solid #111827;
    padding-top: 6px;
    font-size: 17px;
}

.ie-hint {
    font-size: 12px;
    color: #6b7280;
    margin: 4px 0 0;
}

.ie-bar {
    position: fixed;
    inset-inline: 0;
    z-index: 1000;
    padding: 0 10px 10px;
    pointer-events: none;
}

.ie-bar-inner {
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

.ie-bar-inner .v-btn {
    text-transform: none;
}

.ie-primary {
    margin-inline-start: auto;
    background: var(--main-gradient) !important;
    color: #fff !important;
    font-weight: 700;
}

@media (max-width: 640px) {
    .ie-line-main {
        grid-template-columns: 1fr;
    }

    .ie-line-nums {
        grid-template-columns: 1fr 1fr;
    }

    .ie-span2 {
        grid-column: auto;
    }
}
</style>
