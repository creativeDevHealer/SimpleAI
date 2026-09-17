<template>
    <Transition name="sync-bar">
        <section v-if="show" class="background-sync-bar" :style="{ top: `${top}px` }" aria-live="polite">
            <div class="sync-bar-content">
                <div class="sync-bar-icon">
                    <v-icon size="22">mdi-cloud-download-outline</v-icon>
                </div>

                <div class="sync-bar-status">
                    <div class="sync-bar-copy">
                        <strong>{{ t('syncStatus.backgroundTitle') }}</strong>
                        <span>{{ currentLabel }}</span>
                    </div>
                    <div class="sync-bar-percent">{{ Math.round(progress) }}%</div>
                </div>

                <div class="sync-bar-track" role="progressbar" :aria-valuenow="Math.round(progress)" aria-valuemin="0"
                    aria-valuemax="100">
                    <div class="sync-bar-progress" :style="{ width: `${progress}%` }"></div>
                </div>
            </div>
        </section>
    </Transition>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    show: { type: Boolean, default: false },
    top: { type: Number, default: 64 },
    syncSteps: { type: Array, default: () => [] },
    syncDetail: { type: Object, default: () => ({}) },
})

const { t } = useI18n()

const activeStep = computed(() => props.syncSteps.find((step) => step.status === 'in-progress'))

const currentLabel = computed(() => {
    return props.syncDetail?.sublabel || props.syncDetail?.label || activeStep.value?.label || t('syncStatus.completing')
})

const progress = computed(() => {
    if (props.syncSteps.length === 0) return 5

    const completed = props.syncSteps.filter((step) => step.status === 'completed').length
    const detailProgress = props.syncDetail?.active && props.syncDetail?.total > 0
        ? Math.min(props.syncDetail.current / props.syncDetail.total, 0.95)
        : activeStep.value
            ? 0.25
            : 0

    return Math.min(((completed + detailProgress) / props.syncSteps.length) * 100, 100)
})
</script>

<style scoped>
.background-sync-bar {
    position: fixed;
    left: 0;
    right: 0;
    height: 68px;
    z-index: 1001;
    background: #ffffff;
    border-bottom: 1px solid #dce7e2;
    box-shadow: 0 6px 18px rgba(20, 78, 58, 0.12);
}

.sync-bar-content {
    width: min(100%, 760px);
    height: 100%;
    margin: 0 auto;
    padding: 10px 18px 9px;
    display: grid;
    grid-template-columns: 38px minmax(0, 1fr);
    grid-template-rows: 1fr 5px;
    column-gap: 12px;
    align-items: center;
}

.sync-bar-icon {
    grid-row: 1;
    width: 38px;
    height: 38px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    color: #ffffff;
    background: linear-gradient(135deg, #b8dc25 0%, #2ab252 48%, #008f7a 100%);
    box-shadow: 0 4px 12px rgba(42, 178, 82, 0.24);
}

.sync-bar-status {
    min-width: 0;
    display: flex;
    align-items: center;
    gap: 12px;
}

.sync-bar-copy {
    min-width: 0;
    flex: 1;
    display: flex;
    flex-direction: column;
    line-height: 1.25;
}

.sync-bar-copy strong {
    color: #173d31;
    font-size: 13px;
    font-weight: 700;
}

.sync-bar-copy span {
    overflow: hidden;
    color: #60736c;
    font-size: 12px;
    white-space: nowrap;
    text-overflow: ellipsis;
}

.sync-bar-percent {
    width: 38px;
    color: #087b68;
    font-size: 12px;
    font-weight: 700;
    text-align: end;
}

.sync-bar-track {
    grid-column: 1 / -1;
    height: 5px;
    overflow: hidden;
    border-radius: 3px;
    background: #e8f1ec;
}

.sync-bar-progress {
    height: 100%;
    border-radius: inherit;
    background: linear-gradient(90deg, #b8dc25 0%, #2ab252 48%, #008f7a 100%);
    background-size: 180% 100%;
    animation: sync-progress-shimmer 2.4s ease-in-out infinite alternate;
    transition: width 0.35s ease;
}

@keyframes sync-progress-shimmer {
    from {
        background-position: 0% 50%;
    }

    to {
        background-position: 100% 50%;
    }
}

.sync-bar-enter-active,
.sync-bar-leave-active {
    transition: transform 0.35s ease, opacity 0.25s ease;
}

.sync-bar-enter-from,
.sync-bar-leave-to {
    transform: translateY(-100%);
    opacity: 0;
}
</style>