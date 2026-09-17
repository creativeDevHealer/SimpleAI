<template>
    <v-dialog v-model="show" max-width="340">
        <v-card class="edit-source-dialog">
            <div class="edit-source-header">
                <div class="edit-source-icon-wrap">
                    <v-icon size="28" color="primary">mdi-image-edit-outline</v-icon>
                </div>
                <h3 class="edit-source-title">{{ texts.title }}</h3>
                <p class="edit-source-subtitle">{{ texts.subtitle }}</p>
            </div>
            <div class="edit-source-body">
                <button class="edit-source-btn edit-source-btn--original" @click="choose(false)">
                    <div class="edit-source-btn-icon">
                        <v-icon size="22">mdi-image-refresh-outline</v-icon>
                    </div>
                    <div class="edit-source-btn-text">
                        <span class="edit-source-btn-label">{{ texts.originalLabel }}</span>
                        <span class="edit-source-btn-desc">{{ texts.originalDesc }}</span>
                    </div>
                </button>
                <button class="edit-source-btn edit-source-btn--current" @click="choose(true)">
                    <div class="edit-source-btn-icon">
                        <v-icon size="22">mdi-layers-edit</v-icon>
                    </div>
                    <div class="edit-source-btn-text">
                        <span class="edit-source-btn-label">{{ texts.currentLabel }}</span>
                        <span class="edit-source-btn-desc">{{ texts.currentDesc }}</span>
                    </div>
                </button>
            </div>
            <div class="edit-source-footer">
                <button class="edit-source-cancel" @click="show = false">
                    {{ $t('common.cancel', 'ביטול') }}
                </button>
            </div>
        </v-card>
    </v-dialog>
</template>

<script setup>
import { ref, computed } from 'vue'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
const emit = defineEmits(['open-editor'])

const show = ref(false)
const pending = ref({ uuid: null, mode: 'draw' })

const texts = computed(() => ({
    title: t('issue.add.selectEditSource', 'בחר מה לערוך'),
    subtitle: t('issue.add.selectEditSourceSub', 'התמונה המקורית תמיד נשמרת'),
    originalLabel: t('issue.add.editOriginal', 'עריכה מחדש'),
    originalDesc: t('issue.add.editOriginalDesc', 'פתח את התמונה המקורית הנקייה'),
    currentLabel: t('issue.add.editCurrent', 'המשך עריכה'),
    currentDesc: t('issue.add.editCurrentDesc', 'הוסף על גבי התמונה הערוכה'),
}))

/**
 * פתח דיאלוג (אם isEdited) או emit ישירות
 * @param {string} uuid
 * @param {string} mode
 * @param {boolean} isEdited - האם לתמונה יש גרסה ערוכה
 */
const open = (uuid, mode, isEdited) => {
    if (isEdited) {
        pending.value = { uuid, mode }
        show.value = true
    } else {
        emit('open-editor', { uuid, mode, useEdited: false })
    }
}

const choose = (useEdited) => {
    show.value = false
    emit('open-editor', { uuid: pending.value.uuid, mode: pending.value.mode, useEdited })
}

defineExpose({ open })
</script>

<style scoped>
.edit-source-dialog {
    border-radius: 20px !important;
    overflow: hidden;
    padding: 0;
}

.edit-source-header {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 6px;
    padding: 28px 24px 20px;
    background: linear-gradient(160deg, #f8f9ff 0%, #ffffff 100%);
    border-bottom: 1px solid #f0f0f0;
    text-align: center;
}

.edit-source-icon-wrap {
    width: 52px;
    height: 52px;
    border-radius: 14px;
    background: #eef2ff;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 4px;
}

.edit-source-title {
    font-size: 18px;
    font-weight: 700;
    color: #1f2937;
    margin: 0;
}

.edit-source-subtitle {
    font-size: 13px;
    color: #9ca3af;
    margin: 0;
}

.edit-source-body {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 20px 20px 0;
}

.edit-source-btn {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 14px 16px;
    border: 1.5px solid transparent;
    border-radius: 14px;
    cursor: pointer;
    transition: all 0.18s ease;
    background: #f9fafb;
    text-align: start;
    width: 100%;
}

.edit-source-btn--original {
    border-color: #dbeafe;
    background: #eff6ff;
}

.edit-source-btn--original:hover,
.edit-source-btn--original:active {
    background: #dbeafe;
    border-color: #3b82f6;
}

.edit-source-btn--current {
    border-color: #d1fae5;
    background: #f0fdf4;
}

.edit-source-btn--current:hover,
.edit-source-btn--current:active {
    background: #d1fae5;
    border-color: #10b981;
}

.edit-source-btn-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.edit-source-btn--original .edit-source-btn-icon {
    background: #dbeafe;
    color: #2563eb;
}

.edit-source-btn--current .edit-source-btn-icon {
    background: #d1fae5;
    color: #059669;
}

.edit-source-btn-text {
    display: flex;
    flex-direction: column;
    gap: 2px;
    flex: 1;
}

.edit-source-btn-label {
    font-size: 15px;
    font-weight: 600;
    color: #1f2937;
    line-height: 1.3;
}

.edit-source-btn-desc {
    font-size: 12px;
    color: #6b7280;
    line-height: 1.4;
}

.edit-source-footer {
    display: flex;
    justify-content: center;
    padding: 16px 20px 20px;
}

.edit-source-cancel {
    background: none;
    border: none;
    color: #9ca3af;
    font-size: 15px;
    cursor: pointer;
    padding: 8px 24px;
    border-radius: 8px;
    transition: color 0.15s ease;
}

.edit-source-cancel:hover {
    color: #6b7280;
}
</style>
