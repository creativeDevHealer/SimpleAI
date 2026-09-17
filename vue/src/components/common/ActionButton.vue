<template>
    <v-btn :color="color" :variant="variant" :size="size" :disabled="disabled" :loading="loading" :block="block"
        :class="['action-btn', customClass]" @click="$emit('click', $event)">
        <v-icon v-if="icon && iconPosition === 'start'" :start="true">{{ icon }}</v-icon>
        <slot>{{ label }}</slot>
        <v-icon v-if="icon && iconPosition === 'end'" :end="true">{{ icon }}</v-icon>
    </v-btn>
</template>

<script setup>
defineProps({
    label: {
        type: String,
        default: ''
    },
    icon: {
        type: String,
        default: ''
    },
    iconPosition: {
        type: String,
        default: 'start',
        validator: (value) => ['start', 'end'].includes(value)
    },
    color: {
        type: String,
        default: 'primary'
    },
    variant: {
        type: String,
        default: 'elevated',
        validator: (value) => ['elevated', 'flat', 'tonal', 'outlined', 'text', 'plain'].includes(value)
    },
    size: {
        type: String,
        default: 'large',
        validator: (value) => ['x-small', 'small', 'default', 'large', 'x-large'].includes(value)
    },
    disabled: {
        type: Boolean,
        default: false
    },
    loading: {
        type: Boolean,
        default: false
    },
    block: {
        type: Boolean,
        default: false
    },
    customClass: {
        type: String,
        default: ''
    }
})

defineEmits(['click'])
</script>

<style scoped>
.action-btn {
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0.3px;
    border-radius: 12px !important;
    padding: 14px 24px !important;
    font-size: 16px !important;
    transition: all 0.2s ease;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08) !important;
}

.action-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(0, 0, 0, 0.15) !important;
}

.action-btn.v-btn--variant-elevated {
    background: #5b7cff !important;
    color: white !important;
}

.action-btn.v-btn--variant-tonal {
    background: #f3f4f6 !important;
    color: #6b7280 !important;
}
</style>
