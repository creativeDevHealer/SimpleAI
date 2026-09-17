<template>
    <div class="qq" :style="{ paddingBottom: `${150 + bottomInset}px` }">
        <div v-if="!store.quote" class="qq-center"><v-progress-circular indeterminate color="primary" /></div>
        <template v-else>
            <!-- 4.1 Top area -->
            <section class="qq-top">
                <div class="qq-top-main">
                    <div class="qq-overline">{{ $t('quotes.boq.screenTitle') }}</div>
                    <h1 class="qq-title">{{ store.quote.title }}</h1>
                    <div class="qq-facts">
                        <span>{{ store.quote.number_display }}</span>
                        <span v-if="clientName">{{ clientName }}</span>
                        <span>{{ formatDate(store.quote.quote_date) }}</span>
                        <span v-if="store.quote.quote_type !== 'standard'">{{ $t('quotes.boq.drawingVersion', { n: store.drawingRevision }) }}</span>
                        <SaveStatus :state="store.saveState" />
                    </div>
                </div>
                <div class="qq-top-actions">
                    <v-btn v-if="store.quote.quote_type !== 'standard'" color="primary" variant="flat" prepend-icon="mdi-draw" @click="toDrawing()">{{ $t('quotes.boq.backToDrawing') }}</v-btn>
                    <v-btn variant="tonal" prepend-icon="mdi-account-edit-outline" @click="recipientOpen = true">{{ $t('quotes.boq.recipient') }}</v-btn>
                    <v-btn variant="tonal" prepend-icon="mdi-content-save-outline" :loading="store.saveState === 'saving'" @click="saveDraft">{{ $t('quotes.drawing.saveDraft') }}</v-btn>
                    <v-menu location="bottom end">
                        <template #activator="{ props: menu }"><v-btn v-bind="menu" icon variant="text" :aria-label="$t('quotes.hub.actions')"><v-icon>mdi-dots-vertical</v-icon></v-btn></template>
                        <v-list density="compact">
                            <v-list-item prepend-icon="mdi-plus" :title="$t('quotes.addItem.title')" :disabled="readonly" @click="addOpen = true" />
                            <v-list-item prepend-icon="mdi-file-pdf-box" :title="$t('quotes.boq.pdfWithPrices')" @click="pdf('boq_priced')" />
                            <v-list-item prepend-icon="mdi-file-pdf-box" :title="$t('quotes.boq.pdfWithoutPrices')" @click="pdf('boq_unpriced')" />
                            <v-list-item prepend-icon="mdi-microsoft-excel" :title="$t('quotes.boq.excelWithPrices')" @click="excel(true)" />
                            <v-list-item prepend-icon="mdi-microsoft-excel" :title="$t('quotes.boq.excelWithoutPrices')" @click="excel(false)" />
                            <v-list-item v-if="authStore.canDuplicateReports" prepend-icon="mdi-content-copy" :title="$t('quotes.duplicate')" @click="duplicateOpen = true" />
                            <v-list-item prepend-icon="mdi-pencil-outline" :title="$t('quotes.hub.editDetails')" @click="router.push(`/quotes/${uuid}/details?back=/quotes/${uuid}/quantities`)" />
                        </v-list>
                    </v-menu>
                </div>
            </section>

            <!-- Active price list -->
            <section class="qq-list-row">
                <div class="qq-pricelist">
                    <span class="qq-label">{{ $t('quotes.boq.activePriceList') }}:</span>
                    <v-select :model-value="store.priceList?.uuid" :items="listOptions" item-title="title" item-value="value" density="compact"
                        variant="outlined" hide-details class="qq-pricelist-select" :disabled="readonly || switching" :loading="switching"
                        @update:model-value="switchList" />
                </div>
                <div class="qq-sync">
                    <span>{{ $t('quotes.boq.lastSync') }}: <strong>{{ store.quote.items_generated_at ? formatDateTime(store.quote.items_generated_at) : '—' }}</strong></span>
                    <span>{{ $t('quotes.boq.itemsCreated') }}: <strong>{{ store.items.length }}</strong></span>
                    <span :class="{ 'qq-warn': missingCount }">{{ $t('quotes.boq.itemsMissing') }}: <strong>{{ missingCount }}</strong></span>
                </div>
            </section>

            <p v-if="store.quote.quote_type !== 'standard'" class="qq-subtitle">{{ $t('quotes.boq.subtitle') }}</p>

            <!-- The drawing changed after the quantities were calculated — never updated silently -->
            <v-alert v-if="store.drawingOutOfDate" type="warning" variant="tonal" class="qq-alert" prominent>
                <div class="qq-alert-body">
                    <span>{{ $t('quotes.boq.drawingChanged') }}</span>
                    <v-btn color="warning" variant="flat" :loading="regenerating" :disabled="readonly" @click="regenerate">{{ $t('quotes.boq.recalculate') }}</v-btn>
                </div>
            </v-alert>
            <v-alert v-if="missingCount" type="info" variant="tonal" class="qq-alert" density="compact">
                {{ $t('quotes.boq.missingBanner', { n: missingCount }) }}
                <v-btn size="small" variant="text" @click="filter = 'missing'">{{ $t('quotes.boq.showMissing') }}</v-btn>
            </v-alert>

            <!-- Filters -->
            <div class="qq-tools">
                <v-text-field v-model="search" density="compact" variant="outlined" hide-details clearable prepend-inner-icon="mdi-magnify"
                    :placeholder="$t('quotes.boq.search')" class="qq-search" />
                <div class="qq-chips">
                    <v-chip v-for="f in filters" :key="f" size="small" :color="filter === f ? 'primary' : undefined"
                        :variant="filter === f ? 'flat' : 'outlined'" @click="filter = f">{{ $t(`quotes.boq.filters.${f}`) }}</v-chip>
                </div>
            </div>

            <!-- Rows, grouped by room -->
            <div v-if="!store.items.length" class="qq-empty">
                <v-icon size="46" color="#cbd5e1">mdi-format-list-numbered</v-icon>
                <p v-if="store.quote.quote_type === 'standard'">{{ $t('quotes.boq.emptyStandard') }}</p>
                <p v-else>{{ $t('quotes.boq.emptyDrawing') }}</p>
                <v-btn v-if="store.quote.quote_type === 'standard'" color="primary" prepend-icon="mdi-plus" :disabled="readonly" @click="addOpen = true">{{ $t('quotes.addItem.title') }}</v-btn>
                <v-btn v-else color="primary" prepend-icon="mdi-draw" @click="toDrawing()">{{ $t('quotes.boq.backToDrawing') }}</v-btn>
            </div>
            <section v-for="group in groups" :key="group.key" class="qq-group">
                <button type="button" class="qq-group-head" :aria-expanded="!collapsed[group.key]" @click="collapsed[group.key] = !collapsed[group.key]">
                    <v-icon size="18">{{ collapsed[group.key] ? 'mdi-chevron-right' : 'mdi-chevron-down' }}</v-icon>
                    <span class="qq-group-name">{{ group.name }}</span>
                    <span class="qq-group-count">{{ group.items.length }}</span>
                    <span class="qq-group-total">{{ money(group.total) }}</span>
                </button>
                <div v-show="!collapsed[group.key]" class="qq-group-items">
                    <BoqItemCard v-for="item in group.items" :key="item.uuid" :item="item" :system="store.unitSystem" :locale="store.locale"
                        :currency="store.currency" :price-list-name="store.priceList?.name" :can-approve="store.canApprove"
                        :can-save-to-list="store.priceList?.scope === 'organization'" :apply-waste="store.rules.apply_waste" :readonly="readonly"
                        @update="updateItem" @override="overrideItem = $event" @change-material="materialItem = $event"
                        @save-price="savePrice" @remove="removeItem" @show-in-drawing="toDrawing" />
                </div>
            </section>
            <div v-if="store.items.length" class="qq-add">
                <v-btn variant="tonal" prepend-icon="mdi-plus" :disabled="readonly" @click="addOpen = true">{{ $t('quotes.addItem.title') }}</v-btn>
            </div>
        </template>

        <!-- Totals — updated immediately after every change -->
        <div v-if="store.quote" class="qq-totals" :style="{ bottom: `${64 + bottomInset}px` }">
            <div class="qq-totals-inner">
                <div class="qq-totals-lines">
                    <span>{{ $t('quotes.totals.subtotal') }} <strong>{{ money(totals.subtotal) }}</strong></span>
                    <button type="button" class="qq-tax" :disabled="readonly" @click="taxOpen = true">
                        {{ store.quote.tax_label || $t('quotes.totals.tax') }} ({{ formatPercent(store.quote.tax_rate) }}) <strong>{{ money(totals.tax_amount) }}</strong>
                    </button>
                </div>
                <div class="qq-grand">{{ $t('quotes.totals.total') }} <strong>{{ money(totals.total) }}</strong></div>
                <v-btn class="qq-next" rounded="pill" :disabled="!store.items.length" append-icon="mdi-arrow-right" @click="router.push(`/quotes/${uuid}/document`)">
                    {{ $t('quotes.boq.continueToQuote') }}
                </v-btn>
            </div>
        </div>

        <QtyOverrideDialog :item="overrideItem" :locale="store.locale" :busy="busy" @close="overrideItem = null"
            @save="saveOverride" @to-drawing="(it) => { overrideItem = null; toDrawing(it.element_uid) }" />
        <MaterialPickerDialog :item="materialItem" :materials="store.priceListItems" :locale="store.locale" :currency="store.currency"
            :busy="busy" @close="materialItem = null" @select="changeMaterial" />
        <AddItemDialog v-model="addOpen" :materials="store.priceListItems" :locale="store.locale" :busy="busy" @add="addItem" />

        <v-dialog v-model="recipientOpen" max-width="560" scrollable>
            <v-card>
                <v-card-title class="font-weight-bold">{{ $t('quotes.recipient.title') }}</v-card-title>
                <v-card-text><RecipientFields v-model="recipient" /></v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" @click="recipientOpen = false">{{ $t('common.cancel') }}</v-btn>
                    <v-btn color="primary" variant="flat" :disabled="readonly" @click="saveRecipient">{{ $t('common.save') }}</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <v-dialog v-model="duplicateOpen" max-width="480">
            <v-card>
                <v-card-title class="font-weight-bold">{{ $t('quotes.duplicateTitle') }}</v-card-title>
                <v-card-text>
                    <p class="text-medium-emphasis mb-3">{{ $t('quotes.duplicateHint') }}</p>
                    <v-text-field v-model="dup.title" :label="$t('quotes.details.projectName')" variant="outlined" density="comfortable" hide-details class="mb-3" />
                    <v-text-field v-model="dup.client_name" :label="$t('quotes.details.clientName')" variant="outlined" density="comfortable" hide-details class="mb-3" />
                    <v-text-field v-model="dup.claim_number" :label="$t('quotes.recipient.claimNumber')" variant="outlined" density="comfortable" hide-details />
                </v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" @click="duplicateOpen = false">{{ $t('common.cancel') }}</v-btn>
                    <v-btn color="primary" variant="flat" :loading="busy" :disabled="!dup.title.trim()" @click="duplicate">{{ $t('quotes.duplicate') }}</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <v-dialog v-model="taxOpen" max-width="380">
            <v-card>
                <v-card-title class="font-weight-bold">{{ $t('quotes.totals.editTax') }}</v-card-title>
                <v-card-text>
                    <v-text-field v-model="tax.label" :label="$t('quotes.totals.taxLabel')" variant="outlined" density="comfortable" hide-details class="mb-3" />
                    <v-text-field v-model.number="tax.rate" type="number" min="0" max="100" step="0.001" suffix="%" :label="$t('quotes.totals.taxRate')" variant="outlined" density="comfortable" hide-details />
                </v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" @click="taxOpen = false">{{ $t('common.cancel') }}</v-btn>
                    <v-btn color="primary" variant="flat" @click="saveTax">{{ $t('common.save') }}</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <QuoteBottomNav v-if="store.quote" :quote-uuid="uuid" active="quantities" :bottom-inset="bottomInset"
            :missing-count="missingCount" :out-of-date="store.drawingOutOfDate" />
    </div>
</template>

<script setup>
import { computed, inject, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useQuoteStore } from '@/stores/quote'
import { useAuthStore } from '@/stores/auth'
import { useSnackbar } from '@/composables/useSnackbar'
import { PriceListApi, QuoteApi } from '@/services/QuoteService'
import { openUrl } from '@/utils/fileSave'
import { formatMoney, formatPercent } from '@/utils/quoteUnits'
import AddItemDialog from '@/components/quotes/AddItemDialog.vue'
import BoqItemCard from '@/components/quotes/BoqItemCard.vue'
import MaterialPickerDialog from '@/components/quotes/MaterialPickerDialog.vue'
import QtyOverrideDialog from '@/components/quotes/QtyOverrideDialog.vue'
import QuoteBottomNav from '@/components/quotes/QuoteBottomNav.vue'
import RecipientFields from '@/components/quotes/RecipientFields.vue'
import SaveStatus from '@/components/quotes/SaveStatus.vue'

/**
 * Screen 3.2 — "Quantities & pricing review". Quantities and materials were
 * calculated from the drawing; prices come from the pricing settings.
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
const readonly = computed(() => !store.canEdit)
const filters = ['all', 'missing', 'manual', 'excluded']
const filter = ref('all')
const search = ref('')
const collapsed = reactive({})
const busy = ref(false)
const switching = ref(false)
const regenerating = ref(false)
const lists = ref([])
const overrideItem = ref(null)
const materialItem = ref(null)
const addOpen = ref(false)
const recipientOpen = ref(false)
const duplicateOpen = ref(false)
const taxOpen = ref(false)
const recipient = ref({})
const dup = reactive({ title: '', client_name: '', claim_number: '' })
const tax = reactive({ label: '', rate: 0 })

const totals = computed(() => store.liveTotals)
const missingCount = computed(() => totals.value.missing_count)
const money = (v) => formatMoney(v, store.currency, store.locale)
const formatDate = (v) => (v ? new Date(`${String(v).slice(0, 10)}T00:00:00`).toLocaleDateString() : '')
const formatDateTime = (v) => (v ? new Date(String(v).replace(' ', 'T')).toLocaleString() : '')

const clientName = computed(() => {
    const q = store.quote
    const r = `${q?.recipient_first_name || ''} ${q?.recipient_last_name || ''}`.trim()
    return r || q?.client_name || ''
})

const listOptions = computed(() => {
    const opts = lists.value.map((l) => ({ title: l.scope === 'system' ? l.name : `${l.name} (${t('quotes.pricing.ours')})`, value: l.uuid }))
    if (store.priceList && !opts.some((o) => o.value === store.priceList.uuid)) opts.unshift({ title: store.priceList.name, value: store.priceList.uuid })
    return opts
})

const visibleItems = computed(() => {
    const term = (search.value || '').toLowerCase()
    return store.items.filter((i) => {
        if (filter.value === 'missing' && !(i.price_source === 'missing' && i.include_in_quote)) return false
        if (filter.value === 'manual' && !(i.qty_override !== null || (i.edited_fields || []).length || i.source === 'manual')) return false
        if (filter.value === 'excluded' && i.include_in_quote) return false
        if (!term) return true
        return [i.name, i.description, i.element_label, i.room_label].some((v) => String(v || '').toLowerCase().includes(term))
    })
})

const groups = computed(() => {
    const map = new Map()
    for (const item of visibleItems.value) {
        const key = item.room_label || (item.source === 'manual' ? '__manual' : '__general')
        if (!map.has(key)) {
            const name = key === '__manual' ? t('quotes.boq.manualItems') : key === '__general' ? t('quotes.boq.general') : key
            map.set(key, { key, name, items: [], total: 0 })
        }
        const g = map.get(key)
        g.items.push(item)
        if (item.include_in_quote) g.total += item.line_total
    }
    return [...map.values()]
})

// ── Actions ────────────────────────────────────────────────────────────────

function toDrawing(elementUid = null) {
    router.push({ path: `/quotes/${uuid.value}/drawing`, query: elementUid ? { element: elementUid } : {} })
}

async function saveDraft() {
    const ok = await store.saveAll()
    showSnackbar(ok ? t('quotes.saved') : t('quotes.savedOffline'), ok ? 'success' : 'info')
}

async function updateItem(item, patch) {
    const result = await store.updateItem(item.uuid, patch)
    if (!result.ok) showSnackbar(result.message || t('quotes.errors.generic'), 'error')
}

async function saveOverride(item, qty, reason) {
    busy.value = true
    const result = await store.overrideQty(item.uuid, qty, reason)
    busy.value = false
    if (result.ok) overrideItem.value = null
    else showSnackbar(result.message || t('quotes.errors.generic'), 'error')
}

async function changeMaterial(item, materialId, updateDrawing) {
    busy.value = true
    const result = item.source === 'manual'
        ? await manualMaterial(item, materialId)
        : await store.changeMaterial(item.uuid, materialId, updateDrawing)
    busy.value = false
    if (result.ok) {
        materialItem.value = null
        showSnackbar(t('quotes.material.changed'), 'success')
    } else {
        showSnackbar(result.message || t('quotes.errors.generic'), 'error')
    }
}

async function manualMaterial(item, materialId) {
    return store.changeMaterial(item.uuid, materialId, false)
}

async function savePrice(item, price) {
    const result = await store.savePrice(item.uuid, price)
    showSnackbar(result.ok ? t('quotes.boq.priceSaved') : (result.message || t('quotes.errors.generic')), result.ok ? 'success' : 'error')
}

async function removeItem(item) {
    if (!window.confirm(t('quotes.boq.confirmDelete'))) return
    const result = await store.deleteItem(item.uuid)
    if (!result.ok) showSnackbar(result.message || t('quotes.errors.generic'), 'error')
}

async function addItem(data) {
    busy.value = true
    const result = await store.addItem(data)
    busy.value = false
    if (result.ok) addOpen.value = false
    else showSnackbar(result.message || t('quotes.errors.generic'), 'error')
}

async function regenerate() {
    regenerating.value = true
    const result = await store.generateItems()
    regenerating.value = false
    if (result.ok) {
        const s = result.summary || {}
        showSnackbar(t('quotes.boq.recalculated', { created: s.created || 0, updated: s.updated || 0, removed: s.removed || 0 }), 'success')
    } else if (result.issues?.length) {
        showSnackbar(t('quotes.boq.drawingIncomplete'), 'warning')
        toDrawing()
    } else {
        showSnackbar(result.message || t('quotes.errors.generic'), 'error')
    }
}

async function switchList(listUuid) {
    if (!listUuid || listUuid === store.priceList?.uuid) return
    if (!window.confirm(t('quotes.boq.confirmSwitchList'))) return
    switching.value = true
    const result = await store.switchPriceList(listUuid)
    switching.value = false
    if (!result.ok) return showSnackbar(result.message || t('quotes.errors.generic'), 'error')
    const unmatched = result.result?.unmatched_materials || 0
    showSnackbar(unmatched ? t('quotes.boq.switchUnmatched', { n: unmatched }) : t('quotes.boq.switched'), unmatched ? 'warning' : 'success')
}

async function pdf(mode) {
    showSnackbar(t('quotes.document.generatingPdf'), 'info')
    const result = await store.pdf(mode)
    if (result.ok) openUrl(result.url)
    else showSnackbar(result.message || t('quotes.errors.pdf'), 'error')
}

async function excel(withPrices) {
    const result = await QuoteApi.exportExcel(uuid.value, withPrices)
    if (result.status) showSnackbar(result.data?.native ? t('quotes.boq.excelSavedDevice') : t('quotes.boq.excelDownloaded'), 'success')
    else showSnackbar(result.message || t('quotes.errors.generic'), 'error')
}

async function saveRecipient() {
    await store.updateHeader({ ...recipient.value }, { immediate: true })
    recipientOpen.value = false
    showSnackbar(t('quotes.saved'), 'success')
}

async function duplicate() {
    busy.value = true
    const res = await QuoteApi.duplicate(uuid.value, { ...dup })
    busy.value = false
    if (!res?.status) return showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
    duplicateOpen.value = false
    showSnackbar(t('quotes.duplicated'), 'success')
    router.push(`/quotes/${res.data.quote.uuid}/quantities`)
}

async function saveTax() {
    await store.updateHeader({ tax_label: tax.label, tax_rate: Number(tax.rate) || 0 }, { immediate: true })
    taxOpen.value = false
}

watch(recipientOpen, (open) => {
    if (!open || !store.quote) return
    const q = store.quote
    recipient.value = {
        recipient_first_name: q.recipient_first_name || '', recipient_last_name: q.recipient_last_name || '',
        recipient_address: q.recipient_address || '', recipient_zip: q.recipient_zip || '', recipient_phone: q.recipient_phone || '',
        recipient_email: q.recipient_email || '', claim_number: q.claim_number || '', received_date: q.received_date || '',
    }
})
watch(duplicateOpen, (open) => {
    if (!open || !store.quote) return
    dup.title = `${store.quote.title} - ${t('common.copySuffix')}`
    dup.client_name = store.quote.client_name || ''
    dup.claim_number = store.quote.claim_number || ''
})
watch(taxOpen, (open) => {
    if (!open || !store.quote) return
    tax.label = store.quote.tax_label || ''
    tax.rate = store.quote.tax_rate || 0
})

onMounted(async () => {
    setBackButton?.(true, () => router.push('/quotes'))
    const ok = await store.load(uuid.value)
    if (!ok) {
        showSnackbar(t('quotes.errors.notFound'), 'error')
        router.replace('/quotes')
        return
    }
    const res = await PriceListApi.overview()
    if (res?.status) lists.value = res.data.lists || []
})

onBeforeRouteLeave(async () => {
    await store.saveAll()
})
onBeforeUnmount(() => setBackButton?.(false, null))
</script>

<style scoped>
.qq {
    max-width: 980px;
    margin: 0 auto;
    padding: 14px 14px 0;
}

.qq-center {
    display: flex;
    justify-content: center;
    padding: 60px 0;
}

.qq-top {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    background: #fff;
    border-radius: 16px;
    padding: 14px 16px;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.06);
}

.qq-overline {
    font-size: 11.5px;
    font-weight: 700;
    color: #16a34a;
    text-transform: uppercase;
    letter-spacing: 0.06em;
}

.qq-title {
    font-size: 22px;
    font-weight: 800;
    color: #111827;
    margin: 2px 0 4px;
}

.qq-facts {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px 14px;
    font-size: 13px;
    color: #6b7280;
}

.qq-top-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
}

.qq-top-actions .v-btn {
    text-transform: none;
}

.qq-list-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin: 12px 0 4px;
}

.qq-pricelist {
    display: flex;
    align-items: center;
    gap: 8px;
}

.qq-label {
    font-size: 13px;
    font-weight: 700;
    color: #374151;
    white-space: nowrap;
}

.qq-pricelist-select {
    min-width: 230px;
}

.qq-sync {
    display: flex;
    flex-wrap: wrap;
    gap: 4px 14px;
    font-size: 12.5px;
    color: #6b7280;
}

.qq-warn {
    color: #b45309;
}

.qq-subtitle {
    font-size: 13px;
    color: #6b7280;
    margin: 6px 0 10px;
}

.qq-alert {
    margin-bottom: 10px;
}

.qq-alert-body {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.qq-tools {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
    margin: 6px 0 12px;
}

.qq-search {
    max-width: 280px;
    flex: 1;
}

.qq-chips {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}

.qq-empty {
    text-align: center;
    padding: 40px 12px;
    color: #6b7280;
}

.qq-empty p {
    max-width: 380px;
    margin: 10px auto 14px;
}

.qq-group {
    margin-bottom: 14px;
}

.qq-group-head {
    display: flex;
    align-items: center;
    gap: 6px;
    width: 100%;
    padding: 6px 4px;
    background: none;
    border: none;
    border-radius: 0;
    color: #14532d;
    cursor: pointer;
}

.qq-group-name {
    font-weight: 800;
    font-size: 15px;
}

.qq-group-count {
    font-size: 12px;
    color: #6b7280;
    background: #f1f5f9;
    border-radius: 8px;
    padding: 0 7px;
}

.qq-group-total {
    margin-inline-start: auto;
    font-weight: 700;
    color: #111827;
}

.qq-group-items {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.qq-add {
    display: flex;
    justify-content: center;
    margin: 8px 0 20px;
}

.qq-add .v-btn {
    text-transform: none;
}

.qq-totals {
    position: fixed;
    inset-inline: 0;
    z-index: 1000;
    padding: 0 10px 8px;
    pointer-events: none;
}

.qq-totals-inner {
    pointer-events: auto;
    max-width: 980px;
    margin: 0 auto;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px 16px;
    background: #111827;
    color: #fff;
    border-radius: 16px;
    padding: 10px 14px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.25);
}

.qq-totals-lines {
    display: flex;
    flex-wrap: wrap;
    gap: 2px 14px;
    font-size: 12.5px;
    color: #d1d5db;
}

.qq-tax {
    background: none;
    border: none;
    border-radius: 0;
    padding: 0;
    color: inherit;
    font-size: inherit;
    cursor: pointer;
    text-decoration: underline dotted;
    text-underline-offset: 3px;
}

.qq-grand {
    font-size: 16px;
}

.qq-grand strong {
    font-size: 19px;
}

.qq-next {
    margin-inline-start: auto;
    background: var(--main-gradient) !important;
    color: #fff !important;
    font-weight: 700;
    text-transform: none;
}
</style>
