<template>
    <v-dialog :model-value="modelValue" max-width="520" scrollable @update:model-value="close">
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

                <!-- Approving the errors by hand: a wall that is knowingly left
                     open must not stop the quote from being produced. Deliberate
                     by design — it is closed until the user opens it, it spells
                     out what it means, and it is recorded on the quote. -->
                <div v-if="errors.length && canOverride" class="issue-override">
                    <button v-if="!overrideOpen" type="button" class="issue-override-link" @click="overrideOpen = true">
                        <v-icon size="16" class="me-1">mdi-shield-alert-outline</v-icon>
                        {{ $t('quotes.issues.override.open') }}
                    </button>
                    <template v-else>
                        <div class="issue-override-title">
                            <v-icon size="18" color="error" class="me-1">mdi-shield-alert-outline</v-icon>
                            {{ $t('quotes.issues.override.title') }}
                        </div>
                        <p class="issue-override-warning">{{ $t('quotes.issues.override.warning', { n: errors.length }) }}</p>
                        <p v-if="!canApprove" class="issue-override-denied">{{ $t('quotes.issues.override.managerOnly') }}</p>
                        <template v-else>
                            <v-textarea v-model="reason" rows="2" auto-grow variant="outlined" density="compact" hide-details
                                class="issue-override-reason" :label="$t('quotes.issues.override.reason')"
                                :placeholder="$t('quotes.issues.override.reasonPlaceholder')" />
                            <v-checkbox v-model="confirmed" hide-details density="compact" color="error"
                                class="issue-override-check" :label="$t('quotes.issues.override.confirm')" />
                        </template>
                    </template>
                </div>
            </v-card-text>

            <v-card-actions>
                <v-spacer />
                <v-btn variant="text" @click="close(false)">{{ $t('quotes.issues.backToDrawing') }}</v-btn>
                <v-btn v-if="!errors.length" color="primary" variant="flat" :loading="busy" @click="$emit('continue', { override: false, reason: '' })">
                    {{ $t('quotes.issues.continue') }}
                </v-btn>
                <v-btn v-else-if="overrideOpen && canOverride && canApprove" color="error" variant="flat" :loading="busy"
                    :disabled="!confirmed" @click="approve">
                    {{ $t('quotes.issues.override.continue') }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { HARD_ERRORS } from '@/utils/quoteCalc'

/**
 * "Required completions" list shown instead of a silent move to the
 * quantities screen (simpleai.pdf, important note under 3.2).
 *
 * Warnings have always been passable. Errors now are too — but only through a
 * conscious approval: the user opens the panel, reads what it means, may write
 * why, and ticks a box. An empty drawing can never be approved: there would be
 * nothing to price.
 */
const props = defineProps({
    modelValue: { type: Boolean, default: false },
    issues: { type: Array, default: () => [] },
    elements: { type: Array, default: () => [] },
    elementTypes: { type: Array, default: () => [] },
    locale: { type: String, default: 'en' },
    busy: { type: Boolean, default: false },
    // Whether this user holds the manager permission that covers the approval.
    canApprove: { type: Boolean, default: true },
})
const emit = defineEmits(['update:modelValue', 'show', 'continue'])
const { t } = useI18n()

const overrideOpen = ref(false)
const confirmed = ref(false)
const reason = ref('')

const errors = computed(() => props.issues.filter((i) => i.level === 'error'))
const canOverride = computed(() => errors.value.length > 0 && !errors.value.some((i) => HARD_ERRORS.includes(i.code)))
const sorted = computed(() => [...props.issues].sort((a, b) => (a.level === b.level ? 0 : a.level === 'error' ? -1 : 1)))

// Every time the dialog opens the approval starts closed and unticked again:
// it is never carried over from the last time.
watch(() => props.modelValue, (open) => {
    if (!open) return
    overrideOpen.value = false
    confirmed.value = false
    reason.value = ''
})

const close = (value = false) => {
    if (!value) emit('update:modelValue', false)
}

const approve = () => {
    if (!confirmed.value) return
    emit('continue', { override: true, reason: reason.value.trim() })
}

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

.issue-override {
    margin-top: 4px;
    padding: 12px;
    border: 1px dashed #fca5a5;
    border-radius: 10px;
    background: #fffafa;
}

.issue-override-link {
    display: inline-flex;
    align-items: center;
    font-size: 13px;
    font-weight: 600;
    color: #b91c1c;
    text-decoration: underline;
}

.issue-override-title {
    display: flex;
    align-items: center;
    font-weight: 700;
    font-size: 13.5px;
    color: #b91c1c;
}

.issue-override-warning {
    margin: 6px 0 0;
    font-size: 13px;
    color: #7f1d1d;
}

.issue-override-denied {
    margin: 8px 0 0;
    font-size: 13px;
    font-weight: 600;
    color: #7f1d1d;
}

.issue-override-reason {
    margin-top: 10px;
}

.issue-override-check :deep(.v-label) {
    font-size: 13px;
    opacity: 1;
    color: #7f1d1d;
}
</style>
