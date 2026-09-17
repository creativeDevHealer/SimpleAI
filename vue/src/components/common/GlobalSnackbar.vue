<template>
    <v-snackbar v-model="snackbar.show" :color="snackbar.color" :timeout="snackbar.timeout" :location="snackbarLocation"
        :style="snackbarStyle" class="global-snackbar" multi-line @update:modelValue="onUpdate">
        <div class="snackbar-content">
            <v-icon v-if="snackbar.icon" :icon="snackbar.icon" class="me-2" size="20"></v-icon>
            <span class="snackbar-message">{{ snackbar.message }}</span>
        </div>

        <template v-slot:actions>
            <v-btn variant="text" size="small" @click="hideSnackbar">
                {{ snackbar.closeText || t('common.close') }}
            </v-btn>
        </template>
    </v-snackbar>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
const { t } = useI18n()
import { computed } from 'vue'
import { useSnackbar } from '@/composables/useSnackbar'

const props = defineProps({
    topInset: {
        type: Number,
        default: 0
    },
    bottomInset: {
        type: Number,
        default: 0
    }
})

const { snackbar, hideSnackbar } = useSnackbar()

// Compute location based on snackbar position preference
const snackbarLocation = computed(() => {
    return snackbar.value.position || 'top'
})

// Dynamic styles for mobile safe areas
const snackbarStyle = computed(() => {
    const styles = {}

    if (snackbarLocation.value === 'top' && props.topInset > 0) {
        styles.marginTop = `${props.topInset + 5}px`
    }

    if (snackbarLocation.value === 'bottom' && props.bottomInset > 0) {
        styles.marginBottom = `${props.bottomInset}px`
    }

    return styles
})

const onUpdate = (value) => {
    if (!value) {
        hideSnackbar()
    }
}
</script>

<style scoped>
.global-snackbar :deep(.v-snackbar__wrapper) {
    width: 100%;
    max-width: 100%;
}

.global-snackbar :deep(.v-snackbar__content) {
    padding: 12px 16px;
}

.snackbar-content {
    display: flex;
    align-items: center;
    gap: 8px;
}

.snackbar-message {
    font-size: 16px;
    line-height: 1.5;
    font-weight: 500;
}


.v-snackbar__actions>.v-btn {
    font-size: 15px;
}

/* Custom colors for different types */
.global-snackbar :deep(.v-snackbar--variant-flat) {
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
}

/* Success */
.global-snackbar :deep(.bg-success) {
    background: linear-gradient(135deg, #4caf50 0%, #66bb6a 100%) !important;
}

/* Error */
.global-snackbar :deep(.bg-error) {
    background: linear-gradient(135deg, #f44336 0%, #e57373 100%) !important;
}

/* Warning */
.global-snackbar :deep(.bg-warning) {
    background: linear-gradient(135deg, #ff9800 0%, #ffb74d 100%) !important;
}

/* Info */
.global-snackbar :deep(.bg-info) {
    background: linear-gradient(135deg, #2196f3 0%, #64b5f6 100%) !important;
}

/* Responsive */
@media (max-width: 600px) {
    .global-snackbar :deep(.v-snackbar__wrapper) {
        width: 100%;
        max-width: 100%;
    }

    .snackbar-message {
        font-size: 16px;
    }
}
</style>
