<template>
    <span class="save-status" :class="`save-status--${state}`" role="status" aria-live="polite">
        <v-progress-circular v-if="state === 'saving'" indeterminate size="11" width="2" />
        <v-icon v-else size="14">{{ icon }}</v-icon>
        {{ $t(`quotes.saveState.${state}`) }}
    </span>
</template>

<script setup>
import { computed } from 'vue'

/** Draft status of the quote: saved · unsaved · saving · kept on this device · not saved. */
const props = defineProps({
    state: { type: String, default: 'saved' },
})

const icon = computed(() => ({
    saved: 'mdi-check-circle-outline',
    pending: 'mdi-circle-medium',
    offline: 'mdi-cloud-off-outline',
    error: 'mdi-alert-circle-outline',
}[props.state] || 'mdi-check-circle-outline'))
</script>

<style scoped>
.save-status {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    font-size: 11.5px;
    font-weight: 600;
    white-space: nowrap;
}

.save-status--saved {
    color: #16a34a;
}

.save-status--pending,
.save-status--saving {
    color: #6b7280;
}

.save-status--offline {
    color: #d97706;
}

.save-status--error {
    color: #dc2626;
}
</style>
