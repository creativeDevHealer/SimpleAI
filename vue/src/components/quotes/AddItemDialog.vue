<template>
    <v-dialog :model-value="modelValue" max-width="520" scrollable @update:model-value="$emit('update:modelValue', $event)">
        <v-card>
            <v-card-title class="ai-title">{{ $t('quotes.addItem.title') }}</v-card-title>
            <v-card-text class="ai-body">
                <v-autocomplete v-model="materialId" :items="materialOptions" item-title="title" item-value="value" clearable
                    :label="$t('quotes.addItem.fromPriceList')" variant="outlined" density="comfortable" hide-details class="mb-3"
                    @update:model-value="pickMaterial" />
                <v-text-field v-model="form.name" :label="$t('quotes.addItem.name')" variant="outlined" density="comfortable" hide-details class="mb-3" />
                <div class="ai-row">
                    <v-text-field v-model.number="form.qty" type="number" min="0" step="0.01" :label="$t('quotes.boq.quantity')" variant="outlined" density="comfortable" hide-details />
                    <v-select v-model="form.unit" :items="unitOptions" :label="$t('quotes.boq.unit')" variant="outlined" density="comfortable" hide-details />
                    <v-text-field v-model.number="form.unit_price" type="number" min="0" step="0.01" :label="$t('quotes.boq.unitPrice')" variant="outlined" density="comfortable" hide-details />
                </div>
                <v-textarea v-model="form.description" rows="2" auto-grow :label="$t('quotes.boq.description')" variant="outlined" density="comfortable" hide-details class="mt-3" />
            </v-card-text>
            <v-card-actions>
                <v-spacer />
                <v-btn variant="text" @click="$emit('update:modelValue', false)">{{ $t('common.cancel') }}</v-btn>
                <v-btn color="primary" variant="flat" :loading="busy" :disabled="!form.name.trim()" @click="submit">{{ $t('common.add') }}</v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { UNITS, salePrice } from '@/utils/quoteCalc'
import { unitLabel } from '@/utils/quoteUnits'

/**
 * Add a manual line: from the price list or typed freely (labor hours,
 * equipment days, the lines of a standard quote…).
 */
const props = defineProps({
    modelValue: { type: Boolean, default: false },
    materials: { type: Array, default: () => [] },
    locale: { type: String, default: 'en' },
    busy: { type: Boolean, default: false },
})
const emit = defineEmits(['update:modelValue', 'add'])

const materialId = ref(null)
const form = reactive({ name: '', qty: 1, unit: 'EA', unit_price: null, description: '' })

watch(() => props.modelValue, (open) => {
    if (!open) return
    materialId.value = null
    Object.assign(form, { name: '', qty: 1, unit: 'EA', unit_price: null, description: '' })
})

const name = (m) => (props.locale === 'he' && m.name_he ? m.name_he : m.name_en)
const materialOptions = computed(() => props.materials.filter((m) => m.is_active).map((m) => ({ title: `${name(m)} · ${unitLabel(m.unit, props.locale)}`, value: m.id })))
const unitOptions = computed(() => Object.keys(UNITS).map((u) => ({ title: unitLabel(u, props.locale), value: u })))

const pickMaterial = (id) => {
    const m = props.materials.find((x) => x.id === id)
    if (!m) return
    form.name = name(m)
    form.unit = m.unit
    form.unit_price = null
    form.description = m.description || ''
    form.placeholderPrice = salePrice(m)
}

const submit = () => {
    emit('add', {
        price_list_item_id: materialId.value || null,
        name: form.name.trim(),
        qty: Number(form.qty) || 0,
        unit: form.unit,
        unit_price: form.unit_price === null || form.unit_price === '' ? undefined : Number(form.unit_price),
        description: form.description,
    })
}
</script>

<style scoped>
.ai-title {
    font-weight: 700;
}

.ai-row {
    display: grid;
    grid-template-columns: 1fr 0.8fr 1fr;
    gap: 8px;
}
</style>
