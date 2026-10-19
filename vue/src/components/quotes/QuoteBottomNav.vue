<template>
    <nav class="qbn" :style="{ paddingBottom: `${bottomInset}px`, height: `${64 + bottomInset}px` }">
        <button v-for="tab in tabs" :key="tab.key" type="button" class="qbn-btn"
            :class="{ 'qbn-btn--on': active === tab.key }" :aria-current="active === tab.key ? 'page' : undefined"
            @click="go(tab)">
            <v-icon size="22">{{ tab.icon }}</v-icon>
            <span>{{ tab.label }}</span>
            <span v-if="tab.badge" class="qbn-badge">{{ tab.badge }}</span>
        </button>
    </nav>
</template>

<script setup>
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'

/**
 * Bottom navigation inside a quote (simpleai.pdf, chapter 2):
 * drawing (3.1) → 3D view → quantities (3.2) → quote (3.4) → price settings (3.6).
 */
const props = defineProps({
    quoteUuid: { type: String, required: true },
    active: { type: String, required: true },
    bottomInset: { type: Number, default: 0 },
    missingCount: { type: Number, default: 0 },
    outOfDate: { type: Boolean, default: false },
})

const emit = defineEmits(['navigate'])
const router = useRouter()
const { t } = useI18n()

const tabs = computed(() => [
    { key: 'drawing', icon: 'mdi-draw', label: t('quotes.nav.drawing'), path: 'drawing' },
    { key: 'view3d', icon: 'mdi-rotate-3d-variant', label: t('quotes.nav.view3d'), path: '3d' },
    {
        key: 'quantities',
        icon: 'mdi-format-list-numbered',
        label: t('quotes.nav.quantities'),
        path: 'quantities',
        badge: props.outOfDate ? '!' : (props.missingCount || null),
    },
    { key: 'quote', icon: 'mdi-file-document-outline', label: t('quotes.nav.quote'), path: 'document' },
    { key: 'pricing', icon: 'mdi-view-dashboard-outline', label: t('quotes.nav.pricing'), path: 'pricing' },
])

const go = (tab) => {
    if (tab.key === props.active) return
    emit('navigate', tab.key)
    router.push(`/quotes/${props.quoteUuid}/${tab.path}`)
}
</script>

<style scoped>
.qbn {
    position: fixed;
    inset-inline: 0;
    bottom: 0;
    z-index: 1005;
    display: flex;
    background: #ffffff;
    border-top: 1px solid #eef0f2;
    box-shadow: 0 -2px 10px rgba(0, 0, 0, 0.07);
}

.qbn-btn {
    position: relative;
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 2px;
    background: none;
    border: none;
    border-radius: 0;
    padding: 6px 0;
    color: #667171;
    font-size: 11px;
    cursor: pointer;
}

.qbn-btn:focus-visible {
    outline: 2px solid #22c55e;
    outline-offset: -2px;
}

.qbn-btn--on {
    color: #16a34a;
    font-weight: 600;
}

.qbn-btn--on::before {
    content: '';
    position: absolute;
    top: 0;
    inset-inline: 22%;
    height: 3px;
    border-radius: 0 0 3px 3px;
    background: #22c55e;
}

.qbn-badge {
    position: absolute;
    top: 6px;
    inset-inline-start: calc(50% + 6px);
    min-width: 18px;
    height: 18px;
    padding: 0 5px;
    border-radius: 9px;
    background: #f59e0b;
    color: #fff;
    font-size: 10px;
    font-weight: 700;
    line-height: 18px;
}
</style>
