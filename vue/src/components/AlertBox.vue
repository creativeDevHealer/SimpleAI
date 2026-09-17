<template>
    <div :class="['alert-box', `alert-${type}`]">
        <slot></slot>
    </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
    type: {
        type: String,
        default: 'info',
        validator: (value) => ['warning', 'info', 'danger'].includes(value)
    }
})
</script>

<style scoped>
.alert-box {
    border-radius: 12px;
    padding: 20px;
    display: flex;
    flex-direction: column;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}

/* Warning - כתום */
.alert-warning {
    background: linear-gradient(135deg, #f97316 0%, #fb923c 100%);
    color: white;
}

/* Info - כחול */
.alert-info {
    background: linear-gradient(135deg, #3b82f6 0%, #60a5fa 100%);
    color: white;
}

/* Danger - אדום */
.alert-danger {
    background: linear-gradient(135deg, #ef4444 0%, #f87171 100%);
    color: white;
}

/* Global styles for alert content */
.alert-box :deep(.alert-row-1) {
    display: flex;
    align-items: center;
    justify-content: center;
}

.alert-box :deep(.alert-title) {
    font-size: 1.1rem;
    color: white;
    font-weight: 700;
}

.alert-box :deep(.alert-row-2) {
    color: white;
    line-height: 1.6;
    margin-bottom: 4px;
    text-align: center;
}

.alert-box :deep(.alert-row-2 p) {
    color: white;
    opacity: 0.95;
    font-size: 0.95rem;
    margin: 0;
}

.alert-box :deep(.alert-row-3) {
    display: flex;
    justify-content: center;
    margin-top: 4px;
}

.alert-box :deep(.update-payment-btn) {
    text-transform: none;
    font-weight: 600;
    min-width: 200px;
}
</style>
