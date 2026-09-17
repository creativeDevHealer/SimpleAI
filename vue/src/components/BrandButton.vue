<template>
    <v-btn :color="color" :variant="variant" :size="size" :loading="loading" :disabled="disabled" :class="buttonClass"
        v-bind="$attrs" @click="$emit('click', $event)">
        <slot />
    </v-btn>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
    variant: {
        type: String,
        default: 'elevated' // elevated, text, outlined, tonal
    },
    color: {
        type: String,
        default: 'primary'
    },
    size: {
        type: String,
        default: 'default' // x-small, small, default, large, x-large
    },
    loading: {
        type: Boolean,
        default: false
    },
    disabled: {
        type: Boolean,
        default: false
    },
    gradient: {
        type: Boolean,
        default: false
    }
})

defineEmits(['click'])

const buttonClass = computed(() => {
    const classes = ['brand-button']
    if (props.gradient && props.variant === 'elevated') {
        classes.push('brand-button-gradient')
    }
    return classes.join(' ')
})
</script>

<style scoped>
.brand-button {
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0.3px;
    border-radius: 10px;
    transition: all 0.3s ease;
}

.brand-button-gradient {
    background: var(--main-gradient) !important;
    color: white !important;
}

.brand-button-gradient:hover:not(:disabled) {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(76, 175, 80, 0.4);
}

.brand-button.v-btn--variant-text {
    color: #666;
}

.brand-button.v-btn--variant-text:hover:not(:disabled) {
    background-color: rgba(0, 0, 0, 0.04);
}
</style>
