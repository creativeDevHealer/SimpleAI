<template>
    <v-bottom-sheet v-model="isOpen" :max-width="maxWidth" :max-height="maxHeight" :fullscreen="fullscreen"
        :persistent="persistent" :scrollable="scrollable" :inset="inset">
        <v-card class="bottom-sheet-card">
            <!-- Header -->
            <v-card-title class="bottom-sheet-header">
                <div class="header-content">
                    <div class="header-title-wrapper">
                        <v-icon v-if="icon" :color="iconColor" size="24" class="me-2">{{ icon }}</v-icon>
                        <div class="sheet-title">
                            <slot name="title">
                                <h2>{{ title }}</h2>
                            </slot>
                        </div>
                    </div>
                    <v-btn icon variant="text" size="small" @click="close">
                        <v-icon>mdi-close</v-icon>
                    </v-btn>
                </div>
            </v-card-title>

            <v-divider></v-divider>

            <!-- Content -->
            <v-card-text class="bottom-sheet-content" :class="{ 'pa-0': noPadding }">
                <slot></slot>
            </v-card-text>

            <!-- Footer (optional) -->
            <div v-if="$slots.footer" class="bottom-sheet-footer">
                <v-divider></v-divider>
                <div class="footer-content">
                    <slot name="footer"></slot>
                </div>
            </div>
        </v-card>
    </v-bottom-sheet>
</template>

<script setup>
import { ref, watch } from 'vue'

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false
    },
    title: {
        type: String,
        default: ''
    },
    icon: {
        type: String,
        default: ''
    },
    iconColor: {
        type: String,
        default: 'success'
    },
    maxWidth: {
        type: [String, Number],
        default: 600
    },
    maxHeight: {
        type: [String, Number],
        default: '85vh'
    },
    fullscreen: {
        type: Boolean,
        default: false
    },
    persistent: {
        type: Boolean,
        default: false
    },
    scrollable: {
        type: Boolean,
        default: true
    },
    noPadding: {
        type: Boolean,
        default: false
    },
    inset: {
        type: Boolean,
        default: false
    }
})

const emit = defineEmits(['update:modelValue', 'close'])

const isOpen = ref(props.modelValue)

watch(() => props.modelValue, (newVal) => {
    isOpen.value = newVal
})

watch(isOpen, (newVal) => {
    emit('update:modelValue', newVal)
    if (!newVal) {
        emit('close')
    }
})

const close = () => {
    isOpen.value = false
}

defineExpose({
    close
})
</script>

<style scoped>
.bottom-sheet-card {
    font-family: 'Assistant', sans-serif;
}

.bottom-sheet-header {
    padding: 16px 20px;
    background: linear-gradient(135deg, #f9fff9 0%, #ffffff 100%);
}

.header-content {
    display: flex;
    align-items: center;
    justify-content: space-between;
    width: 100%;
}

.header-title-wrapper {
    display: flex;
    align-items: center;
    gap: 8px;
}

.sheet-title {
    font-size: 1.3rem;
    font-weight: 600;
    color: #2c3e50;
    margin: 0;
}

.bottom-sheet-content {
    padding: 20px;
    overflow-y: auto;
    background: white;
}

.bottom-sheet-footer {
    position: sticky;
    bottom: 0;
    background: white;
    z-index: 1;
    padding-bottom: calc(env(safe-area-inset-bottom, 0px) + 0px);
}

.footer-content {
    padding: 16px 20px;
}

/* Smooth scrolling */
.bottom-sheet-content {
    scroll-behavior: smooth;
}

/* Custom scrollbar */
.bottom-sheet-content::-webkit-scrollbar {
    width: 6px;
}

.bottom-sheet-content::-webkit-scrollbar-track {
    background: #f1f1f1;
    border-radius: 10px;
}

.bottom-sheet-content::-webkit-scrollbar-thumb {
    background: #4CAF50;
    border-radius: 10px;
}

.bottom-sheet-content::-webkit-scrollbar-thumb:hover {
    background: #45a049;
}

/* Mobile adjustments */
@media (max-width: 600px) {
    .bottom-sheet-card {
        border-radius: 20px 20px 0 0 !important;
        padding-bottom: calc(env(safe-area-inset-bottom, 0px) + 0px) !important;

    }

    .sheet-title {
        font-size: 1.1rem;
    }

    .bottom-sheet-content {
        padding: 16px;
    }
}
</style>
