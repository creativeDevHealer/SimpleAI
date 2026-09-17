<template>
    <div class="mode-selector-wrapper">
        <label v-if="label" class="control-label">{{ label }}</label>
        <div class="mode-selector">
            <button v-for="option in options" :key="option.value" @click="$emit('update:modelValue', option.value)"
                :class="['mode-option', { active: modelValue === option.value }]">
                <v-icon v-if="option.icon" :size="iconSize">{{ option.icon }}</v-icon>
                <span>{{ option.label }}</span>
            </button>
        </div>
    </div>
</template>

<script setup>
defineProps({
    modelValue: {
        type: [String, Number, Boolean],
        required: true
    },
    options: {
        type: Array,
        required: true,
        validator: (options) => {
            return options.every(opt =>
                opt.hasOwnProperty('value') &&
                opt.hasOwnProperty('label')
            )
        }
    },
    label: {
        type: String,
        default: ''
    },
    iconSize: {
        type: [String, Number],
        default: 20
    }
})

defineEmits(['update:modelValue'])
</script>

<style scoped>
.mode-selector-wrapper {
    margin-bottom: 20px;
}

.control-label {
    display: block;
    font-size: 14px;
    font-weight: 600;
    color: #555;
    margin-bottom: 8px;
}

.mode-selector {
    display: flex;
    background: #f3f4f6;
    border-radius: 12px;
    padding: 4px;
    margin-top: 5px;
    gap: 4px;
}

.mode-option {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 10px 16px;
    border: none;
    border-radius: 10px;
    background: transparent;
    color: #6b7280;
    font-weight: 600;
    font-size: 14px;
    cursor: pointer;
    transition: all 0.2s ease;
}

.mode-option:hover {
    background: rgba(255, 255, 255, 0.5);
}

.mode-option.active {
    background: #5b7cff;
    color: white;
    box-shadow: 0 2px 8px rgba(91, 124, 255, 0.3);
}

.mode-option span {
    font-family: inherit;
}

/* Responsive */
@media (max-width: 600px) {
    .mode-option {
        padding: 10px 12px;
        font-size: 13px;
    }

    .mode-option span {
        display: none;
    }

    .mode-option.active span {
        display: inline;
    }
}
</style>
