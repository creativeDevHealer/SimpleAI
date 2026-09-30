<template>
    <div class="qps" :style="{ paddingBottom: `${(quoteUuid ? 90 : 30) + bottomInset}px` }">
        <div class="qps-head">
            <h1>{{ $t('quotes.pricing.title') }}</h1>
            <p>{{ $t('quotes.pricing.subtitle') }}</p>
        </div>

        <div v-if="loading" class="qps-center"><v-progress-circular indeterminate color="primary" /></div>
        <template v-else-if="overview">
            <!-- "Our defaults" or "my own settings" -->
            <div class="qps-choice" role="radiogroup">
                <button type="button" class="qps-option" :class="{ 'qps-option--on': !overview.uses_own_list }" role="radio"
                    :aria-checked="!overview.uses_own_list" :disabled="!overview.can_edit || busy" @click="useDefaults">
                    <v-icon size="26" color="primary">mdi-shield-check-outline</v-icon>
                    <span>
                        <strong>{{ $t('quotes.pricing.useDefaults') }}</strong>
                        <small>{{ defaultList?.name }} — {{ $t('quotes.pricing.useDefaultsHint') }}</small>
                    </span>
                </button>
                <button type="button" class="qps-option" :class="{ 'qps-option--on': overview.uses_own_list }" role="radio"
                    :aria-checked="overview.uses_own_list" :disabled="!overview.can_edit || !overview.has_organization || busy" @click="useOwn">
                    <v-icon size="26" color="primary">mdi-account-cog-outline</v-icon>
                    <span>
                        <strong>{{ $t('quotes.pricing.useOwn') }}</strong>
                        <small>{{ ownList ? ownList.name : $t('quotes.pricing.useOwnHint') }}</small>
                    </span>
                </button>
            </div>
            <p v-if="!overview.can_edit" class="qps-note">{{ $t('quotes.pricing.managerOnly') }}</p>
            <p v-if="quoteUuid" class="qps-note">{{ $t('quotes.pricing.quoteNote') }}</p>

            <PriceListEditor v-if="editorUuid" :key="editorUuid" :list-uuid="editorUuid" :locale="locale"
                :force-readonly="!overview.uses_own_list" class="mt-3" />
        </template>

        <QuoteBottomNav v-if="quoteUuid" :quote-uuid="quoteUuid" active="pricing" :bottom-inset="bottomInset"
            :missing-count="store.liveTotals.missing_count" :out-of-date="store.drawingOutOfDate" />
    </div>
</template>

<script setup>
import { computed, inject, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useQuoteStore } from '@/stores/quote'
import { useSnackbar } from '@/composables/useSnackbar'
import { PriceListApi } from '@/services/QuoteService'
import PriceListEditor from '@/components/quotes/PriceListEditor.vue'
import QuoteBottomNav from '@/components/quotes/QuoteBottomNav.vue'

/**
 * Screen 3.6 for users (the fourth tab inside a quote): choose between the
 * inspectoAI defaults and the organization's own price list, then edit it.
 */
defineProps({ bottomInset: { type: Number, default: 0 } })

const route = useRoute()
const router = useRouter()
const { t, locale } = useI18n()
const store = useQuoteStore()
const { showSnackbar } = useSnackbar()
const setBackButton = inject('setBackButton', null)

const quoteUuid = computed(() => (route.params.quoteId ? String(route.params.quoteId) : null))
const overview = ref(null)
const loading = ref(true)
const busy = ref(false)

const ownList = computed(() => overview.value?.lists.find((l) => l.uuid === overview.value.organization_list_uuid) || null)
const defaultList = computed(() => overview.value?.lists.find((l) => l.scope === 'system' && l.is_default) || overview.value?.lists.find((l) => l.scope === 'system'))
const editorUuid = computed(() => (overview.value?.uses_own_list ? ownList.value?.uuid : defaultList.value?.uuid) || null)

async function load() {
    loading.value = true
    const res = await PriceListApi.overview()
    loading.value = false
    if (res?.status) overview.value = res.data
    else showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
}

async function useDefaults() {
    if (!overview.value.uses_own_list || !defaultList.value) return
    busy.value = true
    const res = await PriceListApi.activate(defaultList.value.uuid)
    busy.value = false
    if (res?.status) overview.value = res.data
    else showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
}

async function useOwn() {
    if (overview.value.uses_own_list) return
    busy.value = true
    let res
    if (ownList.value) {
        res = await PriceListApi.activate(ownList.value.uuid)
    } else {
        res = await PriceListApi.createPersonal({ source_uuid: defaultList.value?.uuid })
        if (res?.status) {
            showSnackbar(t('quotes.pricing.ownCreated'), 'success')
            res = await PriceListApi.overview()
        }
    }
    busy.value = false
    if (res?.status) overview.value = res.data
    else showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
}

onMounted(async () => {
    setBackButton?.(true, () => router.push(quoteUuid.value ? `/quotes/${quoteUuid.value}/quantities` : '/quotes'))
    if (quoteUuid.value) store.load(quoteUuid.value)
    await load()
})
onBeforeUnmount(() => setBackButton?.(false, null))
</script>

<style scoped>
.qps {
    max-width: 1200px;
    margin: 0 auto;
    padding: 16px 12px 0;
}

.qps-head {
    text-align: center;
    margin-bottom: 18px;
}

.qps-head h1 {
    font-size: 24px;
    font-weight: 800;
    color: #2c3e50;
}

.qps-head p {
    color: #6b7280;
    margin: 4px 0 0;
}

.qps-center {
    display: flex;
    justify-content: center;
    padding: 40px 0;
}

.qps-choice {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
}

@media (max-width: 640px) {
    .qps-choice {
        grid-template-columns: 1fr;
    }
}

.qps-option {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px;
    border: 2px solid #e5e7eb;
    border-radius: 14px;
    background: #fff;
    text-align: start;
    color: #111827;
    cursor: pointer;
}

.qps-option span {
    display: flex;
    flex-direction: column;
}

.qps-option small {
    color: #6b7280;
    font-size: 12.5px;
}

.qps-option--on {
    border-color: #22c55e;
    background: #f0fdf4;
}

.qps-option:disabled {
    cursor: default;
}

.qps-note {
    margin: 10px 2px 0;
    font-size: 13px;
    color: #6b7280;
}
</style>
