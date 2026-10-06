<template>
    <div class="qh">
        <v-container class="qh-container">
            <div class="qh-header">
                <h1 class="qh-title">{{ $t('quotes.hub.title') }}</h1>
                <p class="qh-subtitle">{{ $t('quotes.hub.subtitle') }}</p>
            </div>

            <!-- Screen 2.1 — the four quote types -->
            <div v-if="canCreate" class="qh-types">
                <button v-for="type in types" :key="type.key" type="button" class="qh-type" @click="start(type.key)">
                    <span class="qh-type-icon" :style="{ background: type.bg }"><v-icon size="30" color="white">{{ type.icon }}</v-icon></span>
                    <span class="qh-type-text">
                        <span class="qh-type-title">{{ $t(`quotes.types.${type.key}.title`) }}</span>
                        <span class="qh-type-desc">{{ $t(`quotes.types.${type.key}.description`) }}</span>
                    </span>
                    <span v-if="type.badge" class="qh-type-badge">{{ type.badge }}</span>
                </button>
            </div>
            <div v-else class="qh-locked">
                <v-icon size="40" color="#c0c4cc">mdi-lock-outline</v-icon>
                <p>{{ $t('quotes.hub.noCreatePermission') }}</p>
            </div>

            <div class="qh-links">
                <v-btn variant="tonal" color="primary" prepend-icon="mdi-tag-multiple-outline" @click="router.push('/price-settings')">
                    {{ $t('quotes.hub.priceSettings') }}
                </v-btn>
                <v-btn variant="tonal" prepend-icon="mdi-receipt-text-outline" @click="router.push('/invoices')">
                    {{ $t('invoices.title') }}
                </v-btn>
            </div>

            <!-- Existing quotes -->
            <section class="qh-list">
                <div class="qh-list-head">
                    <h2>{{ $t('quotes.hub.recent') }}</h2>
                    <v-text-field v-model="search" density="compact" variant="outlined" hide-details clearable
                        prepend-inner-icon="mdi-magnify" :placeholder="$t('quotes.hub.search')" class="qh-search" />
                </div>
                <div class="qh-filters">
                    <v-chip v-for="f in filters" :key="f" size="small" :color="status === f ? 'primary' : undefined"
                        :variant="status === f ? 'flat' : 'outlined'" @click="status = f">
                        {{ $t(`quotes.status.${f}`) }}
                    </v-chip>
                </div>

                <div v-if="loading" class="qh-center"><v-progress-circular indeterminate color="primary" /></div>
                <div v-else-if="!filtered.length" class="qh-empty">
                    <v-icon size="42" color="#cbd5e1">mdi-file-document-outline</v-icon>
                    <p>{{ quotes.length ? $t('quotes.hub.noMatches') : $t('quotes.hub.empty') }}</p>
                </div>
                <div v-else class="qh-items">
                    <div v-for="q in filtered" :key="q.uuid" class="qh-item" role="button" tabindex="0"
                        @click="open(q)" @keydown.enter="open(q)">
                        <div class="qh-item-main">
                            <div class="qh-item-top">
                                <span class="qh-item-no">{{ q.number_display }}</span>
                                <v-chip size="x-small" :color="statusColor(q.status)" variant="flat">{{ $t(`quotes.status.${q.status}`) }}</v-chip>
                                <span v-if="q.revision > 1" class="qh-item-rev">{{ $t('quotes.revision', { n: q.revision }) }}</span>
                            </div>
                            <div class="qh-item-title">{{ q.title || $t('quotes.untitled') }}</div>
                            <div class="qh-item-meta">
                                <span v-if="q.client_display">{{ q.client_display }}</span>
                                <span>{{ $t(`quotes.types.${q.quote_type}.short`) }}</span>
                                <span v-if="q.created_by_name">{{ q.created_by_name }}</span>
                                <span>{{ formatDate(q.updated_at) }}</span>
                            </div>
                        </div>
                        <div class="qh-item-side">
                            <div class="qh-item-total">{{ formatMoney(q.total, q.currency) }}</div>
                            <v-menu location="bottom end">
                                <template #activator="{ props: menu }">
                                    <v-btn v-bind="menu" icon size="small" variant="text" :aria-label="$t('quotes.hub.actions')" @click.stop>
                                        <v-icon>mdi-dots-vertical</v-icon>
                                    </v-btn>
                                </template>
                                <v-list density="compact">
                                    <v-list-item prepend-icon="mdi-pencil-outline" :title="$t('quotes.hub.editDetails')" @click="router.push(`/quotes/${q.uuid}/details`)" />
                                    <v-list-item v-if="authStore.canDuplicateReports" prepend-icon="mdi-content-copy" :title="$t('quotes.duplicate')" @click="duplicate(q)" />
                                    <v-list-item v-if="authStore.canDeleteReports" prepend-icon="mdi-delete-outline" :title="$t('common.delete')" base-color="error" @click="remove(q)" />
                                </v-list>
                            </v-menu>
                        </div>
                    </div>
                </div>
            </section>
        </v-container>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { useSnackbar } from '@/composables/useSnackbar'
import { QuoteApi } from '@/services/QuoteService'
import { formatMoney } from '@/utils/quoteUnits'

/**
 * Screen 2.1 — price quotes: pick one of the four quote types, or open an
 * existing quote.
 */
const router = useRouter()
const { t } = useI18n()
const authStore = useAuthStore()
const { showSnackbar } = useSnackbar()

const types = [
    { key: 'standard', icon: 'mdi-file-document-edit-outline', bg: 'linear-gradient(135deg,#81c784,#43a047)' },
    { key: 'drawing', icon: 'mdi-ruler-square-compass', bg: 'linear-gradient(135deg,#7986cb,#3949ab)' },
    { key: 'pdf_plan', icon: 'mdi-file-pdf-box', bg: 'linear-gradient(135deg,#ff8a65,#e64a19)', badge: 'AI' },
    { key: 'photo', icon: 'mdi-cube-scan', bg: 'linear-gradient(135deg,#ba68c8,#7b1fa2)', badge: 'AI' },
]
const filters = ['all', 'draft', 'sent', 'signed']

const canCreate = computed(() => authStore.canCreateReports)
const quotes = ref([])
const loading = ref(true)
const search = ref('')
const status = ref('all')

const filtered = computed(() => {
    const term = (search.value || '').trim().toLowerCase()
    return quotes.value.filter((q) => {
        if (status.value !== 'all' && q.status !== status.value) return false
        if (!term) return true
        return [q.title, q.client_display, q.address, String(q.quote_number)].some((v) => String(v || '').toLowerCase().includes(term))
    })
})

const statusColor = (s) => ({ draft: 'grey', sent: 'blue', signed: 'green', cancelled: 'red' }[s] || 'grey')
const formatDate = (v) => (v ? new Date(String(v).replace(' ', 'T')).toLocaleDateString() : '')

const start = (type) => router.push(`/quotes/new/${type}`)

/** Open a quote where work continues: the document once it has prices, otherwise its first step. */
const open = (q) => {
    if (q.total > 0 || q.status !== 'draft') return router.push(`/quotes/${q.uuid}/document`)
    const step = { standard: 'quantities', photo: 'scan', pdf_plan: 'plan' }[q.quote_type] || 'drawing'
    router.push(`/quotes/${q.uuid}/${step}`)
}

async function load() {
    loading.value = true
    const res = await QuoteApi.list()
    loading.value = false
    if (res?.status) quotes.value = res.data || []
    else if (!navigator.onLine) showSnackbar(t('quotes.errors.offlineList'), 'info')
}

async function duplicate(q) {
    const res = await QuoteApi.duplicate(q.uuid)
    if (res?.status) {
        showSnackbar(t('quotes.duplicated'), 'success')
        router.push(`/quotes/${res.data.quote.uuid}/details`)
    } else {
        showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
    }
}

async function remove(q) {
    if (!window.confirm(t('quotes.hub.confirmDelete', { title: q.title || q.number_display }))) return
    const res = await QuoteApi.remove(q.uuid)
    if (res?.status) {
        quotes.value = quotes.value.filter((x) => x.uuid !== q.uuid)
        showSnackbar(t('quotes.deleted'), 'success')
    } else {
        showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
    }
}

onMounted(load)
</script>

<style scoped>
.qh {
    padding: 16px 0 40px;
}

.qh-container {
    max-width: 720px;
    margin: 0 auto;
}

.qh-header {
    text-align: center;
    margin: 8px 0 24px;
}

.qh-title {
    font-size: 28px;
    font-weight: 800;
    color: #2c3e50;
    line-height: 1.3;
}

.qh-subtitle {
    color: #6b7280;
    font-size: 15px;
    margin: 4px 0 0;
}

.qh-types {
    display: grid;
    grid-template-columns: 1fr;
    gap: 10px;
}

@media (min-width: 640px) {
    .qh-types {
        grid-template-columns: 1fr 1fr;
    }
}

.qh-type {
    position: relative;
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 14px;
    background: #fff;
    border: 1.5px solid #e5e7eb;
    border-radius: 22px;
    text-align: start;
    color: inherit;
    cursor: pointer;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.07);
    transition: transform 0.15s ease, box-shadow 0.15s ease;
}

.qh-type:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 22px rgba(0, 0, 0, 0.1);
}

.qh-type:focus-visible {
    outline: 3px solid #22c55e;
    outline-offset: 2px;
}

.qh-type-icon {
    width: 58px;
    height: 58px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.qh-type-text {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.qh-type-title {
    font-size: 17px;
    font-weight: 700;
    color: #1f2937;
}

.qh-type-desc {
    font-size: 13px;
    color: #6b7280;
    line-height: 1.45;
}

.qh-type-badge {
    position: absolute;
    top: 10px;
    inset-inline-end: 12px;
    padding: 1px 8px;
    border-radius: 8px;
    background: #f3e8ff;
    color: #7e22ce;
    font-size: 11px;
    font-weight: 800;
}

.qh-locked {
    text-align: center;
    padding: 24px;
    color: #6b7280;
}

.qh-links {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    justify-content: center;
    margin: 18px 0 8px;
}

.qh-links .v-btn {
    text-transform: none;
}

.qh-list {
    margin-top: 24px;
}

.qh-list-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}

.qh-list-head h2 {
    font-size: 19px;
    font-weight: 700;
    color: #1f2937;
}

.qh-search {
    max-width: 260px;
    flex: 1;
}

.qh-filters {
    display: flex;
    gap: 6px;
    margin: 10px 0 12px;
    flex-wrap: wrap;
}

.qh-center,
.qh-empty {
    text-align: center;
    padding: 30px 0;
    color: #6b7280;
}

.qh-items {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.qh-item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 14px;
    background: #fff;
    border: 1px solid #eceef1;
    border-radius: 14px;
    cursor: pointer;
}

.qh-item:hover {
    border-color: #bbf7d0;
}

.qh-item-main {
    flex: 1;
    min-width: 0;
}

.qh-item-top {
    display: flex;
    align-items: center;
    gap: 8px;
}

.qh-item-no {
    font-weight: 800;
    color: #16a34a;
    font-size: 13px;
}

.qh-item-rev {
    font-size: 11px;
    color: #6b7280;
}

.qh-item-title {
    font-weight: 700;
    color: #111827;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.qh-item-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 4px 12px;
    font-size: 12px;
    color: #6b7280;
}

.qh-item-side {
    display: flex;
    align-items: center;
    gap: 2px;
}

.qh-item-total {
    font-weight: 800;
    color: #111827;
    white-space: nowrap;
}
</style>
