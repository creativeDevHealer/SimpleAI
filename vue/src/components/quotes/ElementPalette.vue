<template>
    <div class="palette" :class="{ 'palette--vertical': vertical }" role="toolbar" :aria-label="$t('quotes.drawing.palette')">
        <button v-for="tool in tools" :key="tool.key" type="button" class="palette-tool"
            :class="{ 'palette-tool--on': modelValue === tool.key }" :title="tool.hint || tool.label" :aria-pressed="modelValue === tool.key"
            @click="$emit('update:modelValue', tool.key)">
            <span class="palette-icon" :style="tool.color ? { '--tool-color': tool.color } : null">
                <v-icon size="20">{{ tool.icon }}</v-icon>
            </span>
            <span class="palette-label">{{ tool.label }}</span>
        </button>
        <!-- Moving an element is a drag, not a tool, so the vertical palette says so. -->
        <p v-if="vertical && modelValue === 'select'" class="palette-hint">
            <v-icon size="14">mdi-arrow-all</v-icon>
            <span>{{ $t('quotes.drawing.tools.selectHint') }}</span>
        </p>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * Drawing palette (simpleai.pdf, panel 3.1.1): the element list is controlled
 * by the admin (Admin → Quote pricing) and each price list can hide elements.
 */
const props = defineProps({
    modelValue: { type: String, default: 'select' },
    types: { type: Array, default: () => [] },
    locale: { type: String, default: 'en' },
    vertical: { type: Boolean, default: false },
})
defineEmits(['update:modelValue'])
const { t } = useI18n()

const typeName = (type) => (props.locale === 'he' && type.name_he ? type.name_he : type.name_en)

const tools = computed(() => [
    { key: 'select', icon: 'mdi-cursor-default-outline', label: t('quotes.drawing.tools.select'), hint: t('quotes.drawing.tools.selectHint') },
    ...props.types.map((type) => ({
        key: type.code,
        icon: type.icon || 'mdi-shape-outline',
        label: typeName(type),
        color: type.color,
    })),
    { key: 'note', icon: 'mdi-note-text-outline', label: t('quotes.drawing.tools.note') },
])
</script>

<style scoped>
.palette {
    display: flex;
    gap: 6px;
    overflow-x: auto;
    padding: 6px 8px;
    background: #ffffff;
    border-radius: 14px;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
    scrollbar-width: none;
}

.palette::-webkit-scrollbar {
    display: none;
}

.palette--vertical {
    flex-direction: column;
    overflow-x: visible;
    overflow-y: auto;
    max-height: 100%;
}

.palette-tool {
    flex: 0 0 auto;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 2px;
    min-width: 58px;
    padding: 6px 4px;
    border: 1.5px solid transparent;
    border-radius: 10px;
    background: none;
    color: #374151;
    font-size: 10.5px;
    cursor: pointer;
}

.palette--vertical .palette-tool {
    flex-direction: row;
    gap: 8px;
    min-width: 0;
    padding: 7px 10px;
    font-size: 13px;
    justify-content: flex-start;
}

.palette-tool--on {
    border-color: #22c55e;
    background: #f0fdf4;
    color: #15803d;
    font-weight: 600;
}

.palette-icon {
    --tool-color: #6b7280;
    width: 32px;
    height: 32px;
    border-radius: 9px;
    display: grid;
    place-items: center;
    background: color-mix(in srgb, var(--tool-color) 14%, white);
    color: var(--tool-color);
}

.palette-label {
    white-space: nowrap;
    max-width: 76px;
    overflow: hidden;
    text-overflow: ellipsis;
}

.palette--vertical .palette-label {
    max-width: none;
}

.palette-hint {
    flex: 0 0 auto;
    display: flex;
    align-items: flex-start;
    gap: 5px;
    margin: 2px 0 0;
    padding: 6px 8px;
    border-top: 1px solid #f0f1f3;
    font-size: 11.5px;
    line-height: 1.35;
    color: #6b7280;
}
</style>
