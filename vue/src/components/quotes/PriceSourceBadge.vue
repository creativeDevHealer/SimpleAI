<template>
    <span class="psb" :class="`psb--${source}`">{{ $t(`quotes.priceSource.${source}`) }}</span>
</template>

<script setup>
/** Where a unit price comes from: settings list · client list · typed by hand · missing · outdated. */
defineProps({
    source: { type: String, default: 'price_list' },
})
</script>

<style scoped>
.psb {
    display: inline-block;
    padding: 0 6px;
    border-radius: 6px;
    font-size: 10px;
    font-weight: 700;
    line-height: 16px;
    white-space: nowrap;
}

.psb--price_list {
    background: #dcfce7;
    color: #166534;
}

.psb--client {
    background: #e0f2fe;
    color: #075985;
}

.psb--manual {
    background: #ede9fe;
    color: #5b21b6;
}

.psb--missing {
    background: #fef3c7;
    color: #92400e;
}

.psb--stale {
    background: #ffedd5;
    color: #9a3412;
}
</style>
