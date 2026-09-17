<template>
    <v-dialog :model-value="modelValue" max-width="520" scrollable @update:model-value="$emit('update:modelValue', $event)">
        <v-card class="issues-card">
            <v-card-title class="issues-title">
                <v-icon :color="errors.length ? 'error' : 'warning'" class="me-2">
                    {{ errors.length ? 'mdi-clipboard-alert-outline' : 'mdi-alert-outline' }}
                </v-icon>
                {{ errors.length ? $t('quotes.issues.titleErrors') : $t('quotes.issues.titleWarnings') }}
            </v-card-title>
            <v-card-subtitle class="issues-sub">
                {{ errors.length ? $t('quotes.issues.subtitleErrors', { n: errors.length }) : $t('quotes.issues.subtitleWarnings') }}
            </v-card-subtitle>

            <v-card-text class="issues-list">
                <div v-for="(issue, i) in sorted" :key="i" class="issue-row" :class="`issue-row--${issue.level}`">
                    <v-icon size="18" class="issue-icon">{{ issue.level === 'error' ? 'mdi-close-circle' : 'mdi-alert' }}</v-icon>
                    <div class="issue-text">
                        <div class="issue-el" v-if="issue.element_id">{{ elementName(issue.element_id) }}</div>
                        <div>{{ message(issue) }}</div>
                    </div>
                    <v-btn v-if="issue.element_id" size="small" variant="tonal" @click="$emit('show', issue.element_id)">
                        {{ $t('quotes.issues.show') }}
                    </v-btn>
                </div>
            </v-card-text>

            <v-card-actions>
                <v-spacer />
                <v-btn variant="text" @click="$emit('update:modelValue', false)">{{ $t('quotes.issues.backToDrawing') }}</v-btn>
                <v-btn v-if="!errors.length" color="primary" variant="flat" :loading="busy" @click="$emit('continue')">
                    {{ $t('quotes.issues.continue') }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * "Required completions" list shown instead of a silent move to the
 * quantities screen (simpleai.pdf, important note under 3.2).
 */
const props = defineProps({
    modelValue: { type: Boolean, default: false },
    issues: { type: Array, default: () => [] },
    elements: { type: Array, default: () => [] },
    elementTypes: { type: Array, default: () => [] },
    locale: { type: String, default: 'en' },
    busy: { type: Boolean, default: false },
})
defineEmits(['update:modelValue', 'show', 'continue'])
const { t } = useI18n()

const errors = computed(() => props.issues.filter((i) => i.level === 'error'))
const sorted = computed(() => [...props.issues].sort((a, b) => (a.level === b.level ? 0 : a.level === 'error' ? -1 : 1)))

const elementName = (id) => {
    const el = props.elements.find((e) => e.id === id)
    if (!el) return ''
    const type = props.elementTypes.find((tp) => tp.code === el.type)
    const typeName = type ? (props.locale === 'he' && type.name_he ? type.name_he : type.name_en) : el.type
    return el.label && el.label !== typeName ? `${typeName} · ${el.label}` : typeName
}

const message = (issue) => {
    if (issue.code === 'invalid_geometry') return t(`quotes.issues.geometry.${issue.params?.reason || 'generic'}`)
    return t(`quotes.issues.${issue.code}`, { unit: issue.params?.unit || '', name: issue.params?.name || '' })
}
</script>

<style scoped>
.issues-title {
    display: flex;
    align-items: center;
    font-weight: 700;
    white-space: normal;
}

.issues-sub {
    white-space: normal;
}

.issues-list {
    display: flex;
    flex-direction: column;
    gap: 8px;
    max-height: 55vh;
}

.issue-row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 12px;
    border-radius: 10px;
}

.issue-row--error {
    background: #fef2f2;
}

.issue-row--error .issue-icon {
    color: #dc2626;
}

.issue-row--warning {
    background: #fffbeb;
}

.issue-row--warning .issue-icon {
    color: #d97706;
}

.issue-text {
    flex: 1;
    font-size: 13.5px;
    color: #1f2937;
}

.issue-el {
    font-weight: 700;
    font-size: 12.5px;
    color: #374151;
}
</style>
