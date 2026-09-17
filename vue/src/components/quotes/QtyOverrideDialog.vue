<template>
    <v-dialog :model-value="!!item" max-width="480" @update:model-value="(v) => !v && $emit('close')">
        <v-card v-if="item">
            <v-card-title class="qo-title"><v-icon color="warning" class="me-2">mdi-alert-outline</v-icon>{{ $t('quotes.override.title') }}</v-card-title>
            <v-card-text>
                <p class="qo-warning">{{ $t('quotes.override.warning') }}</p>
                <div class="qo-current">
                    {{ $t('quotes.override.measured') }}: <strong>{{ formatQty(item.geo_qty) }} {{ unitLabel(item.unit, locale) }}</strong>
                </div>

                <template v-if="mode === 'quote'">
                    <v-text-field v-model.number="qty" type="number" min="0" step="0.01" :label="$t('quotes.override.newQty')"
                        :suffix="unitLabel(item.unit, locale)" variant="outlined" density="comfortable" hide-details class="mb-3" autofocus />
                    <v-textarea v-model="reason" rows="2" auto-grow :label="$t('quotes.override.reason')" variant="outlined" density="comfortable" hide-details />
                </template>
            </v-card-text>
            <v-card-actions class="qo-actions">
                <template v-if="mode === 'choose'">
                    <v-btn variant="text" @click="$emit('close')">{{ $t('quotes.override.cancel') }}</v-btn>
                    <v-btn variant="tonal" prepend-icon="mdi-draw" @click="$emit('to-drawing', item)">{{ $t('quotes.override.toDrawing') }}</v-btn>
                    <v-btn color="primary" variant="flat" @click="mode = 'quote'">{{ $t('quotes.override.quoteOnly') }}</v-btn>
                </template>
                <template v-else>
                    <v-btn v-if="item.qty_override !== null" variant="text" color="error" @click="$emit('save', item, null, '')">{{ $t('quotes.override.restore') }}</v-btn>
                    <v-spacer />
                    <v-btn variant="text" @click="$emit('close')">{{ $t('common.cancel') }}</v-btn>
                    <v-btn color="primary" variant="flat" :disabled="!(qty >= 0) || qty === ''" :loading="busy" @click="$emit('save', item, qty, reason)">{{ $t('common.save') }}</v-btn>
                </template>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

<script setup>
import { ref, watch } from 'vue'
import { formatQty, unitLabel } from '@/utils/quoteUnits'

/**
 * Manual quantity override (simpleai.pdf 3.2): cancel · change only in the
 * quote · go back to the drawing and fix the dimensions.
 */
const props = defineProps({
    item: { type: Object, default: null },
    locale: { type: String, default: 'en' },
    busy: { type: Boolean, default: false },
})
defineEmits(['close', 'save', 'to-drawing'])

const mode = ref('choose')
const qty = ref(0)
const reason = ref('')

watch(() => props.item, (item) => {
    mode.value = item?.qty_override !== null && item?.qty_override !== undefined ? 'quote' : 'choose'
    qty.value = item ? (item.qty_override ?? item.geo_qty) : 0
    reason.value = item?.override_meta?.reason || ''
})
</script>

<style scoped>
.qo-title {
    display: flex;
    align-items: center;
    white-space: normal;
    font-weight: 700;
}

.qo-warning {
    background: #fffbeb;
    color: #92400e;
    border-radius: 10px;
    padding: 10px 12px;
    font-size: 14px;
    margin-bottom: 12px;
}

.qo-current {
    margin-bottom: 14px;
    color: #374151;
}

.qo-actions {
    flex-wrap: wrap;
    gap: 6px;
}

.qo-actions .v-btn {
    text-transform: none;
}
</style>
