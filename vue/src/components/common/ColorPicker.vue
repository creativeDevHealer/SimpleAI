<template>
    <div class="color-picker-wrapper">
        <label v-if="label" class="color-label">{{ label }}</label>
        <div class="color-picker-container" @click="openPicker">
            <div class="color-circle" :style="{ backgroundColor: modelValue }">
                <div class="color-ripple"></div>
            </div>
            <!-- <div class="color-value">{{ modelValue }}</div> -->
            <input ref="colorInput" type="color" :value="modelValue" @input="updateColor" class="hidden-input" />
        </div>
    </div>
</template>

<script setup>
import { ref } from 'vue'

defineProps({
    modelValue: {
        type: String,
        required: true
    },
    label: {
        type: String,
        default: ''
    }
})

const emit = defineEmits(['update:modelValue'])

const colorInput = ref(null)

const openPicker = () => {
    colorInput.value?.click()
}

const updateColor = (event) => {
    emit('update:modelValue', event.target.value)
}
</script>

<style scoped>
.color-picker-wrapper {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.color-label {
    font-size: 14px;
    font-weight: 600;
    color: #555;
}

.color-picker-container {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
    padding: 12px 16px;
    background: #f8f9fa;
    border: 2px solid #e0e0e0;
    border-radius: 12px;
    cursor: pointer;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.color-picker-container:hover {
    border-color: #667eea;
    background: #fff;
    box-shadow: 0 4px 12px rgba(102, 126, 234, 0.15);
}

.color-picker-container:active {
    transform: scale(0.98);
}

.color-circle {
    position: relative;
    width: 48px;
    height: 48px;
    border-radius: 50%;
    border: 3px solid #fff;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15),
        inset 0 2px 4px rgba(0, 0, 0, 0.1);
    transition: transform 0.3s ease, box-shadow 0.3s ease;
    flex-shrink: 0;
}

.color-picker-container:hover .color-circle {
    transform: scale(1.1);
    box-shadow: 0 6px 20px rgba(0, 0, 0, 0.2),
        inset 0 2px 4px rgba(0, 0, 0, 0.1);
}

.color-ripple {
    position: absolute;
    top: 50%;
    left: 50%;
    width: 100%;
    height: 100%;
    border-radius: 50%;
    transform: translate(-50%, -50%);
    opacity: 0;
    transition: all 0.3s ease;
}

.color-picker-container:active .color-ripple {
    animation: ripple 0.6s ease-out;
}

@keyframes ripple {
    0% {
        width: 100%;
        height: 100%;
        opacity: 0.5;
    }

    100% {
        width: 200%;
        height: 200%;
        opacity: 0;
    }
}

.color-value {
    font-size: 15px;
    font-weight: 600;
    color: #333;
    letter-spacing: 0.5px;
    text-transform: uppercase;
    user-select: none;
}

.hidden-input {
    position: absolute;
    width: 1px;
    height: 1px;
    opacity: 0;
    pointer-events: none;
}

/* Responsive */
@media (max-width: 600px) {
    .color-picker-container {
        padding: 10px 14px;
    }

    .color-circle {
        width: 42px;
        height: 42px;
    }

    .color-value {
        font-size: 14px;
    }
}
</style>
