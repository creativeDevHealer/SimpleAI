<template>
    <v-dialog :model-value="modelValue" @update:model-value="$emit('update:modelValue', $event)" :max-width="width"
        :persistent="persistent">
        <v-card class="popup-card">
            <!-- Header -->
            <v-card-title class="popup-header d-flex align-center justify-space-between">
                <span class="popup-title">{{ title }}</span>
                <v-btn icon variant="text" size="small" @click="$emit('update:modelValue', false)">
                    <v-icon>mdi-close</v-icon>
                </v-btn>
            </v-card-title>

            <v-divider />

            <!-- Content -->
            <v-card-text class="popup-content">
                <slot />
            </v-card-text>
        </v-card>
    </v-dialog>
</template>

<script setup>
defineProps({
    modelValue: {
        type: Boolean,
        required: true
    },
    title: {
        type: String,
        default: ''
    },
    width: {
        type: [String, Number],
        default: 500
    },
    persistent: {
        type: Boolean,
        default: false
    }
})

defineEmits(['update:modelValue'])
</script>

<style scoped>
.popup-card {
    border-radius: 12px;
    overflow: hidden;
}

.popup-header {
    padding: 16px 20px;
    background-color: #f9fafb;
}

.popup-title {
    font-size: 18px;
    font-weight: 600;
    color: #1f2937;
}

.popup-content {
    padding: 20px;
}
</style>
