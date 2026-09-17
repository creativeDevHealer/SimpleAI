<template>
    <div class="pdf-page-viewer">
        <!-- ניווט עמודים -->
        <div class="page-nav">
            <v-btn icon variant="text" size="small" :disabled="currentPage <= 1" @click="prevPage">
                <v-icon>mdi-chevron-left</v-icon>
            </v-btn>
            <span class="page-indicator">
                {{ $t('responseReport.claims.pageOf', { current: currentPage, total: totalPages }) }}
            </span>
            <v-btn icon variant="text" size="small" :disabled="currentPage >= totalPages" @click="nextPage">
                <v-icon>mdi-chevron-right</v-icon>
            </v-btn>
        </div>

        <!-- תמונת העמוד -->
        <div class="page-container">
            <img :src="getImgUrl(pageImages[currentPage - 1])" :alt="`Page ${currentPage}`" class="page-image"
                @load="$emit('page-loaded', currentPage)" />
        </div>
    </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import { getImgUrl } from '@/utils/urlHelper'

const props = defineProps({
    pageImages: { type: Array, required: true },
})

defineEmits(['page-loaded'])

const currentPage = ref(1)
const totalPages = computed(() => props.pageImages.length)

const prevPage = () => {
    if (currentPage.value > 1) currentPage.value--
}

const nextPage = () => {
    if (currentPage.value < totalPages.value) currentPage.value++
}

const getCurrentPageUrl = () => {
    return props.pageImages[currentPage.value - 1] || ''
}

defineExpose({ currentPage, getCurrentPageUrl })
</script>

<style scoped>
.pdf-page-viewer {
    border: 1px solid #e0e0e0;
    border-radius: 12px;
    overflow: hidden;
    background: #f5f5f5;
}

.page-nav {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
    padding: 8px;
    background: #fff;
    border-bottom: 1px solid #e0e0e0;
}

.page-indicator {
    font-size: 13px;
    font-weight: 500;
    color: #555;
    min-width: 120px;
    text-align: center;
}

.page-container {
    display: flex;
    justify-content: center;
    padding: 8px;
    max-height: 60vh;
    overflow-y: auto;
}

.page-image {
    max-width: 100%;
    height: auto;
    object-fit: contain;
    border-radius: 4px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}
</style>
