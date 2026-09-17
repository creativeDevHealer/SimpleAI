<template>
    <div class="claim-card" :class="{ 'is-addressed': claim.status === 'addressed' }">
        <!-- ידית גרירה -->
        <div class="drag-handle">
            <v-icon size="20" color="grey">mdi-drag</v-icon>
        </div>

        <!-- מספור -->
        <div v-if="numberingEnabled" class="number-badge">{{ index + 1 }}</div>

        <!-- תוכן הטענה -->
        <div class="claim-content" @click="$emit('edit', claim)">
            <!-- טענה טקסטית -->
            <p v-if="claim.type === 'text'" class="claim-text">{{ claim.content_text }}</p>
            <!-- טענת תמונה -->
            <img v-else-if="claim.type === 'image' && claim.content_image_path"
                :src="getImgUrl(claim.content_image_path)" alt="" class="claim-image" />

            <!-- סטטוס התייחסות -->
            <div v-if="claim.response_text" class="response-indicator">
                <v-icon size="14" color="success">mdi-check-circle</v-icon>
                <span>{{ $t('responseReport.claim.response') }}</span>
            </div>
        </div>

        <!-- סטטוס טענה -->
        <div class="claim-status-chip" :class="statusChipClass">
            <v-icon size="12">{{ statusIcon }}</v-icon>
            <span>{{ statusLabel }}</span>
        </div>

        <!-- פעולות -->
        <div class="claim-actions">
            <v-btn icon variant="text" size="small" @click.stop="$emit('edit', claim)">
                <v-icon size="18">mdi-pencil</v-icon>
            </v-btn>
            <v-btn icon variant="text" size="small" color="error" @click.stop="$emit('delete', claim)">
                <v-icon size="18">mdi-delete-outline</v-icon>
            </v-btn>
        </div>
    </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
const { t } = useI18n()
import { computed } from 'vue'
import { getImgUrl } from '@/utils/urlHelper'

const props = defineProps({
    claim: { type: Object, required: true },
    index: { type: Number, required: true },
    numberingEnabled: { type: Boolean, default: true },
})

defineEmits(['edit', 'delete'])

const statusMap = {
    'handled': { label: t('issue.status.handled'), icon: 'mdi-check-circle', cls: 'chip-handled' },
    'completed': { label: t('issue.status.handled'), icon: 'mdi-check-circle', cls: 'chip-handled' },
    'in-progress': { label: t('issue.status.inProgress'), icon: 'mdi-progress-clock', cls: 'chip-progress' },
    'not-relevant': { label: t('issue.status.notRelevant'), icon: 'mdi-minus-circle', cls: 'chip-irrelevant' },
    'not-handled': { label: t('issue.status.notHandled'), icon: 'mdi-alert-circle', cls: 'chip-open' },
}

const statusInfo = computed(() => statusMap[props.claim.status] ?? statusMap['not-handled'])
const statusLabel = computed(() => statusInfo.value.label)
const statusIcon = computed(() => statusInfo.value.icon)
const statusChipClass = computed(() => statusInfo.value.cls)
</script>

<style scoped>
.claim-card {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 14px;
    background: #fff;
    border-radius: 12px;
    border: 1px solid #e0e0e0;
    transition: all 0.2s ease;
}

.claim-card:hover {
    border-color: #b0b0b0;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
}

.claim-card.is-addressed {
    border-color: #c8e6c9;
    background: #f9fdf9;
}

.drag-handle {
    cursor: grab;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    padding: 4px 0;
}

.number-badge {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background: #667eea;
    color: #fff;
    font-size: 13px;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.claim-content {
    flex: 1;
    min-width: 0;
    cursor: pointer;
}

.claim-text {
    margin: 0;
    font-size: 14px;
    color: #333;
    line-height: 1.5;
    display: -webkit-box;
    -webkit-line-clamp: 3;
    line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.claim-image {
    max-width: 100%;
    max-height: 80px;
    border-radius: 6px;
    object-fit: cover;
}

.response-indicator {
    display: flex;
    align-items: center;
    gap: 4px;
    margin-top: 6px;
    font-size: 12px;
    color: #4caf50;
}

.claim-status-chip {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    flex-shrink: 0;
    align-self: center;
    padding: 4px 9px;
    border-radius: 10px;
    font-size: 11px;
    font-weight: 600;
    border: 1px solid transparent;
    white-space: nowrap;
}

.chip-handled {
    background: #e8f5e9;
    color: #2e7d32;
    border-color: #a5d6a7;
}

.chip-progress {
    background: #e3f2fd;
    color: #1565c0;
    border-color: #90caf9;
}

.chip-open {
    background: #fff3e0;
    color: #e65100;
    border-color: #ffcc80;
}

.chip-irrelevant {
    background: #f5f5f5;
    color: #616161;
    border-color: #bdbdbd;
}

.claim-actions {
    display: flex;
    flex-direction: column;
    gap: 2px;
    flex-shrink: 0;
}
</style>
