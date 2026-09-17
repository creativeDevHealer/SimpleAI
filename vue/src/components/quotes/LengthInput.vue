<template>
    <v-text-field :model-value="text" :label="label" variant="outlined" density="compact" hide-details
        class="length-input" :class="{ 'length-input--bad': invalid }" :disabled="disabled" inputmode="decimal"
        :placeholder="system === 'metric' ? '2.50' : `8' 0&quot;`" @update:model-value="onType" @blur="commit"
        @keydown.enter.prevent="commit" />
</template>

<script setup>
import { ref, watch } from 'vue'
import { formatLength, parseLength } from '@/utils/quoteUnits'

/**
 * A length field that accepts 12' 6", 12.5, 150cm… and stores metres.
 */
const props = defineProps({
    modelValue: { type: Number, default: 0 },
    system: { type: String, default: 'imperial' },
    label: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
    min: { type: Number, default: 0 },
})
const emit = defineEmits(['update:modelValue'])

const text = ref('')
const invalid = ref(false)
const editing = ref(false)

const format = (v) => formatLength(v, props.system).replace(/ m$/, props.system === 'metric' ? ' m' : '')

watch(() => [props.modelValue, props.system], () => {
    if (!editing.value) text.value = format(props.modelValue)
}, { immediate: true })

const onType = (value) => {
    editing.value = true
    text.value = value
    invalid.value = false
}

const commit = () => {
    editing.value = false
    const parsed = parseLength(text.value, props.system)
    if (parsed === null || parsed < props.min) {
        invalid.value = text.value.trim() !== ''
        text.value = format(props.modelValue)
        return
    }
    invalid.value = false
    const rounded = Math.round(parsed * 10000) / 10000
    if (Math.abs(rounded - props.modelValue) > 1e-6) emit('update:modelValue', rounded)
    text.value = format(rounded)
}
</script>

<style scoped>
.length-input :deep(.v-field) {
    border-radius: 10px;
    background: #f8f9fa;
}

.length-input--bad :deep(.v-field) {
    box-shadow: 0 0 0 2px rgba(220, 38, 38, 0.35);
}
</style>
