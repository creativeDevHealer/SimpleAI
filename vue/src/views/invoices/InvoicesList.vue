<template>
    <div class="il">
        <v-container class="il-container">
            <div class="il-head">
                <div>
                    <h1>{{ $t('invoices.title') }}</h1>
                    <p>{{ $t('invoices.subtitle') }}</p>
                </div>
                <v-btn v-if="authStore.canCreateReports" class="il-new" prepend-icon="mdi-plus" @click="router.push('/invoices/new')">{{ $t('invoices.new') }}</v-btn>
            </div>

            <div class="il-tools">
                <v-text-field v-model="search" density="compact" variant="outlined" hide-details clearable prepend-inner-icon="mdi-magnify"
                    :placeholder="$t('invoices.search')" class="il-search" />
                <div class="il-chips">
                    <v-chip v-for="f in filters" :key="f" size="small" :color="status === f ? 'primary' : undefined" :variant="status === f ? 'flat' : 'outlined'" @click="status = f">
                        {{ $t(`invoices.status.${f}`) }}
                    </v-chip>
                </div>
            </div>

            <div v-if="loading" class="il-center"><v-progress-circular indeterminate color="primary" /></div>
            <div v-else-if="!filtered.length" class="il-empty">
                <v-icon size="44" color="#cbd5e1">mdi-receipt-text-outline</v-icon>
                <p>{{ invoices.length ? $t('quotes.hub.noMatches') : $t('invoices.empty') }}</p>
            </div>
            <div v-else class="il-items">
                <button v-for="inv in filtered" :key="inv.uuid" type="button" class="il-item" @click="router.push(`/invoices/${inv.uuid}`)">
                    <div class="il-item-main">
                        <div class="il-item-top">
                            <span class="il-no">{{ inv.number_display || $t('invoices.draftNumber') }}</span>
                            <v-chip size="x-small" :color="statusColor(inv.status)" variant="flat">{{ $t(`invoices.status.${inv.status}`) }}</v-chip>
                        </div>
                        <div class="il-title">{{ inv.client_name || $t('invoices.noClient') }}</div>
                        <div class="il-meta">
                            <span v-if="inv.title">{{ inv.title }}</span>
                            <span>{{ formatDate(inv.invoice_date) }}</span>
                            <span v-if="inv.created_by_name">{{ inv.created_by_name }}</span>
                        </div>
                    </div>
                    <div class="il-total" :class="{ 'il-total--cancelled': inv.status === 'cancelled' }">{{ formatMoney(inv.total, inv.currency) }}</div>
                </button>
            </div>
        </v-container>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { InvoiceApi } from '@/services/QuoteService'
import { formatMoney } from '@/utils/quoteUnits'

/** Screen 3.5 — the invoices page in the user's profile. */
const router = useRouter()
const authStore = useAuthStore()

const filters = ['all', 'draft', 'issued', 'sent', 'paid', 'cancelled']
const invoices = ref([])
const loading = ref(true)
const search = ref('')
const status = ref('all')

const filtered = computed(() => {
    const term = (search.value || '').toLowerCase()
    return invoices.value.filter((inv) => {
        if (status.value !== 'all' && inv.status !== status.value) return false
        if (!term) return true
        return [inv.client_name, inv.title, inv.number_display].some((v) => String(v || '').toLowerCase().includes(term))
    })
})

const statusColor = (s) => ({ draft: 'grey', issued: 'indigo', sent: 'blue', paid: 'green', cancelled: 'red' }[s] || 'grey')
const formatDate = (v) => (v ? new Date(`${String(v).slice(0, 10)}T00:00:00`).toLocaleDateString() : '')

onMounted(async () => {
    const res = await InvoiceApi.list()
    loading.value = false
    if (res?.status) invoices.value = res.data || []
})
</script>

<style scoped>
.il {
    padding: 16px 0 40px;
}

.il-container {
    max-width: 760px;
}

.il-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 14px;
}

.il-head h1 {
    font-size: 26px;
    font-weight: 800;
    color: #2c3e50;
}

.il-head p {
    color: #6b7280;
    margin: 0;
}

.il-new {
    background: var(--main-gradient) !important;
    color: #fff !important;
    text-transform: none;
    font-weight: 700;
}

.il-tools {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
    margin-bottom: 12px;
}

.il-search {
    max-width: 280px;
    flex: 1;
}

.il-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.il-center,
.il-empty {
    text-align: center;
    padding: 30px 0;
    color: #6b7280;
}

.il-items {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.il-item {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    padding: 12px 14px;
    background: #fff;
    border: 1px solid #eceef1;
    border-radius: 14px;
    text-align: start;
    color: inherit;
    cursor: pointer;
}

.il-item:hover {
    border-color: #bbf7d0;
}

.il-item-main {
    flex: 1;
    min-width: 0;
}

.il-item-top {
    display: flex;
    align-items: center;
    gap: 8px;
}

.il-no {
    font-weight: 800;
    color: #16a34a;
    font-size: 13px;
}

.il-title {
    font-weight: 700;
    color: #111827;
}

.il-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 4px 12px;
    font-size: 12px;
    color: #6b7280;
}

.il-total {
    font-weight: 800;
    color: #111827;
    white-space: nowrap;
}

.il-total--cancelled {
    text-decoration: line-through;
    color: #9ca3af;
}
</style>
