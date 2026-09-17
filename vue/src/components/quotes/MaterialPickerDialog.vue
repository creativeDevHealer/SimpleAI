<template>
    <v-dialog :model-value="!!item" max-width="500" scrollable @update:model-value="(v) => !v && $emit('close')">
        <v-card v-if="item">
            <v-card-title class="mp-title">{{ $t('quotes.material.title') }}</v-card-title>
            <v-card-subtitle class="mp-sub">{{ item.element_label || item.name }}</v-card-subtitle>
            <v-card-text class="mp-body">
                <v-text-field v-model="search" density="compact" variant="outlined" hide-details clearable prepend-inner-icon="mdi-magnify"
                    :placeholder="$t('quotes.material.search')" class="mb-3" />
                <div v-if="!options.length" class="mp-empty">{{ $t('quotes.material.none') }}</div>
                <button v-for="m in options" :key="m.id" type="button" class="mp-option" :class="{ 'mp-option--on': chosen === m.id }" @click="chosen = m.id">
                    <span class="mp-radio" />
                    <span class="mp-name">{{ name(m) }}<small v-if="m.element_type !== item.element_type"> · {{ m.element_type }}</small></span>
                    <span class="mp-price">{{ m.sale_price > 0 ? `${formatMoney(m.sale_price, currency, locale)}/${unitLabel(m.unit, locale)}` : $t('quotes.drawing.panel.noPrice') }}</span>
                </button>

                <div v-if="item.source === 'drawing'" class="mp-scope">
                    <p class="mp-warning">{{ $t('quotes.material.warning') }}</p>
                    <v-radio-group v-model="scope" hide-details density="compact">
                        <v-radio value="quote" :label="$t('quotes.material.quoteOnly')" />
                        <v-radio value="drawing" :label="$t('quotes.material.drawingToo')" />
                    </v-radio-group>
                </div>
            </v-card-text>
            <v-card-actions>
                <v-spacer />
                <v-btn variant="text" @click="$emit('close')">{{ $t('common.cancel') }}</v-btn>
                <v-btn color="primary" variant="flat" :disabled="!chosen || chosen === item.price_list_item_id" :loading="busy"
                    @click="$emit('select', item, chosen, scope === 'drawing')">{{ $t('quotes.material.apply') }}</v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { formatMoney, unitLabel } from '@/utils/quoteUnits'

/**
 * Change the material of a line — "update only in the quote" or "update in
 * the drawing too" (simpleai.pdf 3.2 "important recommendation").
 */
const props = defineProps({
    item: { type: Object, default: null },
    materials: { type: Array, default: () => [] },
    locale: { type: String, default: 'en' },
    currency: { type: String, default: 'USD' },
    busy: { type: Boolean, default: false },
})
defineEmits(['close', 'select'])

const search = ref('')
const chosen = ref(null)
const scope = ref('quote')

watch(() => props.item, (item) => {
    chosen.value = item?.price_list_item_id || null
    scope.value = 'quote'
    search.value = ''
})

const name = (m) => (props.locale === 'he' && m.name_he ? m.name_he : m.name_en)

const options = computed(() => {
    if (!props.item) return []
    const term = (search.value || '').toLowerCase()
    return props.materials
        .filter((m) => m.is_active && (props.item.source === 'manual' || !props.item.element_type || m.element_type === props.item.element_type))
        .filter((m) => !term || `${m.name_en} ${m.name_he || ''}`.toLowerCase().includes(term))
})
</script>

<style scoped>
.mp-title {
    font-weight: 700;
}

.mp-sub {
    white-space: normal;
}

.mp-body {
    max-height: 60vh;
}

.mp-empty {
    color: #9ca3af;
    padding: 12px 0;
}

.mp-option {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    padding: 10px;
    margin-bottom: 6px;
    border: 1.5px solid #e5e7eb;
    border-radius: 10px;
    background: #fff;
    text-align: start;
    color: #111827;
    cursor: pointer;
}

.mp-option--on {
    border-color: #22c55e;
    background: #f0fdf4;
}

.mp-radio {
    width: 16px;
    height: 16px;
    border-radius: 50%;
    border: 2px solid #9ca3af;
    flex-shrink: 0;
}

.mp-option--on .mp-radio {
    border-color: #16a34a;
    background: #16a34a;
    box-shadow: inset 0 0 0 3px #fff;
}

.mp-name {
    flex: 1;
}

.mp-name small {
    color: #9ca3af;
}

.mp-price {
    font-size: 12px;
    color: #4b5563;
    white-space: nowrap;
}

.mp-scope {
    margin-top: 12px;
}

.mp-warning {
    background: #fffbeb;
    color: #92400e;
    border-radius: 10px;
    padding: 8px 10px;
    font-size: 13px;
    margin-bottom: 6px;
}
</style>
