<template>
    <div class="sc-page">
        <!-- Hero Header -->
        <div class="sc-hero">
            <div class="sc-hero-blob sc-hero-blob-1"></div>
            <div class="sc-hero-blob sc-hero-blob-2"></div>
            <div class="sc-hero-content">
                <div class="sc-hero-icon-wrap">
                    <v-icon size="26" color="white">
                        {{ activeTab === 'areas' ? 'mdi-floor-plan' : 'mdi-folder-multiple-outline' }}
                    </v-icon>
                </div>
                <div>
                    <h1 class="sc-hero-title">
                        {{ activeTab === 'areas' ? $t('category.select.tabAreas', 'אזורים') :
                            $t('category.select.title', 'בחירת קטגוריה') }}
                    </h1>
                    <p class="sc-hero-subtitle">
                        {{ heroSubtitle }}
                    </p>
                </div>
            </div>
        </div>

        <!-- Body Card -->
        <div class="sc-body">

            <!-- Pill Tabs -->
            <div class="sc-tabs">
                <button class="sc-tab" :class="{ active: activeTab === 'categories' }"
                    @click="activeTab = 'categories'">
                    <v-icon size="17">mdi-folder-multiple-outline</v-icon>
                    {{ $t('category.select.tabCategories', t('common.categories')) }}
                </button>
                <button class="sc-tab" :class="{ active: activeTab === 'areas' }" @click="activeTab = 'areas'">
                    <v-icon size="17">mdi-floor-plan</v-icon>
                    {{ $t('category.select.tabAreas', 'אזורים') }}
                </button>
            </div>

            <!-- My Categories Banner -->
            <div v-if="activeTab === 'categories'" class="sc-my-cats" @click="goToMyCategories">
                <div class="sc-my-cats-icon">
                    <v-icon size="20" color="white">mdi-star</v-icon>
                </div>
                <div class="sc-my-cats-text">
                    <span class="sc-my-cats-title">{{ $t('category.select.myCategories', 'הקטגוריות שלי') }}</span>
                    <span class="sc-my-cats-sub">{{ t('category.customSubtitle') }}</span>
                </div>
                <v-icon size="18" color="white" class="sc-my-cats-arrow">mdi-chevron-right</v-icon>
            </div>

            <!-- Search -->
            <div class="sc-search-wrap">
                <v-text-field v-model="searchQuery" :placeholder="searchPlaceholder" variant="outlined"
                    density="comfortable" prepend-inner-icon="mdi-magnify" clearable hide-details
                    class="sc-search-field">
                </v-text-field>
            </div>

            <!-- Section Header -->
            <div class="sc-section-header">
                <span class="sc-section-label">{{ sectionTitle }}</span>
                <span class="sc-section-badge">{{ filteredItems.length }}</span>
            </div>

            <!-- Loading Skeletons -->
            <div v-if="isLoading" class="sc-grid">
                <div v-for="n in 6" :key="n" class="sc-skeleton"></div>
            </div>

            <!-- Items Grid -->
            <div v-else-if="filteredItems.length > 0" class="sc-grid">
                <div v-for="item in filteredItems" :key="item.id || item.uuid" class="sc-card"
                    @click="selectItem(item)">
                    <div class="sc-card-icon-wrap"
                        :style="{ background: (item.color || (activeTab === 'areas' ? '#2f9d58' : '#23b054')) + '1a' }">
                        <v-icon :color="item.color || (activeTab === 'areas' ? '#2f9d58' : '#23b054')" size="26">
                            {{ item.icon || defaultIcon }}
                        </v-icon>
                    </div>
                    <div class="sc-card-info">
                        <span class="sc-card-name">{{ item.name }}</span>
                        <span v-if="item.description" class="sc-card-desc">{{ item.description }}</span>
                    </div>
                    <v-icon class="sc-card-arrow" size="18">mdi-chevron-right</v-icon>
                </div>
            </div>

            <!-- Empty State -->
            <div v-else class="sc-empty">
                <div class="sc-empty-icon-wrap">
                    <v-icon size="44" color="#bbb">
                        {{ activeTab === 'areas' ? 'mdi-floor-plan' : 'mdi-folder-search-outline' }}
                    </v-icon>
                </div>
                <p class="sc-empty-text">{{ noResultsText }}</p>
            </div>

            <!-- Back Button -->
            <div class="sc-footer">
                <button class="sc-back-btn" @click="goBack">
                    <v-icon size="17">mdi-arrow-left</v-icon>
                    {{ $t('common.cancel', t('common.back')) }}
                </button>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, inject, onUnmounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useReportStore } from '@/stores/report'
import syncService from '@/services/SyncService'
import { useSnackbar } from '@/composables/useSnackbar'

const { t } = useI18n()
const router = useRouter()
const route = useRoute()
const reportStore = useReportStore()
const setBackButton = inject('setBackButton')
const { showSnackbar } = useSnackbar()

// קבלת reportId מה-route
const reportId = computed(() => route.params.reportId)

// State
const activeTab = ref('categories') // 'categories' | 'areas'
const searchQuery = ref('')
const isLoading = ref(false)

// פריטים מהשרת/מכשיר - יטענו דינמית
const adminCategories = ref([])
const adminAreas = ref([])

// Computed לפי הטאב הפעיל
const currentItems = computed(() =>
    activeTab.value === 'areas' ? adminAreas.value : adminCategories.value
)

const defaultIcon = computed(() =>
    activeTab.value === 'areas' ? 'mdi-floor-plan' : 'mdi-folder-outline'
)

const sectionTitle = computed(() =>
    activeTab.value === 'areas'
        ? t('category.select.systemAreas', 'אזורים')
        : t('category.select.adminCategories', 'קטגוריות מערכת')
)

const searchPlaceholder = computed(() =>
    activeTab.value === 'areas'
        ? t('category.select.searchAreaPlaceholder', 'חיפוש אזור...')
        : t('category.select.searchPlaceholder', 'חיפוש קטגוריה...')
)

const noResultsText = computed(() =>
    activeTab.value === 'areas'
        ? t('category.select.noAreaResults', 'לא נמצאו אזורים')
        : t('category.select.noResults', 'לא נמצאו קטגוריות')
)

const heroSubtitle = computed(() =>
    activeTab.value === 'areas'
        ? t('category.pickAreaForNewIssue')
        : t('category.select.subtitle', 'בחר קטגוריה עבור התקלה החדשה')
)

const filteredItems = computed(() => {
    if (!searchQuery.value) {
        return currentItems.value
    }
    const query = searchQuery.value.toLowerCase().trim()
    return currentItems.value.filter(item =>
        item.name.toLowerCase().includes(query) ||
        (item.description && item.description.toLowerCase().includes(query))
    )
})

// Methods
const selectItem = (item) => {
    const isArea = activeTab.value === 'areas'

    // בדיקה אם הקטגוריה כבר קיימת בתקלות (לפי השם - תופס גם אזור וגם קטגוריה)
    const existingIssueWithCategory = reportStore.issues.find(i => i.category_name === item.name)

    let categoryNumber
    if (existingIssueWithCategory && existingIssueWithCategory.categoryNumber) {
        categoryNumber = existingIssueWithCategory.categoryNumber
    } else {
        categoryNumber = reportStore.categoriesCount + 1
    }

    const categoryData = {
        id: item.id,
        uuid: item.uuid || item.id,
        name: item.name,
        icon: item.icon || (isArea ? 'mdi-floor-plan' : ''),
        color: item.color || '',
        number: categoryNumber
    }

    // שמירה ב-Store
    reportStore.setCurrentCategory(categoryData)

    const queryParams = {
        categoryId: item.id,
        categoryUuid: item.uuid || item.id,
        categoryName: item.name,
        categoryIcon: item.icon || (isArea ? 'mdi-floor-plan' : ''),
        categoryColor: item.color || '',
        categoryNumber: categoryNumber
    }

    // אם זה אזור - מוסיפים areaName כדי לסנן תגיות לפי area_name במקום category_name
    if (isArea) {
        queryParams.areaName = item.name
        queryParams.sourceType = 'area'
    }

    // מעבר לעמוד הוספת תקלה
    router.push({
        name: 'AddIssue',
        params: { reportId: reportId.value },
        query: queryParams
    })
}

const goToMyCategories = () => {
    router.push({
        name: 'MyCategories',
        params: { reportId: reportId.value }
    })
}

const goBack = () => {
    router.push({ name: 'ReportManagement', params: { reportId: reportId.value } })
}

// טעינת קטגוריות
const loadCategories = async () => {
    try {
        const response = await syncService.loadCategories()
        if (response.status) {
            adminCategories.value = response.data
            console.log(`[SelectCategory] Loaded ${adminCategories.value.length} categories`)
        } else {
            throw new Error(response.message || 'Failed to load categories')
        }
    } catch (error) {
        console.error('[SelectCategory] Error loading categories:', error)
        showSnackbar(t('category.select.loadError', 'שגיאה בטעינת הקטגוריות'), 'error')
        if (adminCategories.value.length === 0) {
            adminCategories.value = []
        }
    }
}

// טעינת אזורים
const loadAreas = async () => {
    try {
        const response = await syncService.loadAreas()
        if (response.status) {
            adminAreas.value = response.data
            console.log(`[SelectCategory] Loaded ${adminAreas.value.length} areas`)
        } else {
            throw new Error(response.message || 'Failed to load areas')
        }
    } catch (error) {
        console.error('[SelectCategory] Error loading areas:', error)
        showSnackbar(t('category.select.loadAreasError', 'שגיאה בטעינת האזורים'), 'error')
        if (adminAreas.value.length === 0) {
            adminAreas.value = []
        }
    }
}

// Lifecycle
onMounted(async () => {
    setBackButton(true, goBack)

    isLoading.value = true
    try {
        if (reportId.value) {
            await reportStore.loadReport(reportId.value)
        }

        // טעינה מקבילה של קטגוריות ואזורים
        await Promise.all([loadCategories(), loadAreas()])
    } catch (error) {
        console.error('Error loading data:', error)
    } finally {
        isLoading.value = false
    }
})

onUnmounted(() => {
    setBackButton(false, null)
})
</script>

<style scoped>
/* ─── Page Shell ────────────────────────────────────── */
.sc-page {
    min-height: 100vh;
    background: #f4f5f9;
}

.sc-page,
.sc-page * {
    box-sizing: border-box;
}

:root {
    --sc-green-gradient: linear-gradient(90deg, #c3df21, #23b054);
    --sc-green-shadow: rgba(35, 176, 84, 0.28);
    --sc-green-border: rgba(35, 176, 84, 0.26);
}

/* ─── Hero ──────────────────────────────────────────── */
.sc-hero {
    position: relative;
    padding: 36px 28px 56px;
    background: linear-gradient(90deg, #c3df21, #23b054) !important;
    overflow: hidden;
}

.sc-hero-blob {
    position: absolute;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.07);
}

.sc-hero-blob-1 {
    width: 220px;
    height: 220px;
    top: -70px;
    right: -50px;
}

.sc-hero-blob-2 {
    width: 140px;
    height: 140px;
    bottom: -40px;
    left: 30px;
}

.sc-hero-content {
    position: relative;
    display: flex;
    align-items: center;
    gap: 18px;
}

.sc-hero-icon-wrap {
    width: 54px;
    height: 54px;
    border-radius: 16px;
    background: rgba(255, 255, 255, 0.2);
    backdrop-filter: blur(8px);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    border: 1.5px solid rgba(255, 255, 255, 0.3);
}

.sc-hero-title {
    font-size: 22px;
    font-weight: 800;
    color: white;
    margin: 0 0 4px;
    letter-spacing: -0.3px;
}

.sc-hero-subtitle {
    font-size: 13px;
    color: rgba(255, 255, 255, 0.78);
    margin: 0;
}

/* ─── Body ──────────────────────────────────────────── */
.sc-body {
    max-width: 720px;
    margin: -28px auto 0;
    padding: 0 16px 40px;
    position: relative;
    z-index: 1;
}

/* ─── Pill Tabs ─────────────────────────────────────── */
.sc-tabs {
    display: flex;
    gap: 6px;
    background: white;
    border-radius: 16px;
    padding: 6px;
    box-shadow: 0 6px 24px rgba(0, 0, 0, 0.10);
    margin-bottom: 14px;
}

.sc-tab {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 11px 12px;
    border-radius: 11px;
    border: none;
    background: transparent;
    font-size: 14px;
    font-weight: 600;
    color: #999;
    cursor: pointer;
    transition: all 0.25s ease;
    font-family: inherit;
}

.sc-tab.active {
    background: linear-gradient(90deg, #c3df21, #23b054) !important;
    color: white;
    box-shadow: 0 4px 14px var(--sc-green-shadow);
}

/* ─── My Categories Banner ──────────────────────────── */
.sc-my-cats {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 14px 18px;
    background: linear-gradient(90deg, #c3df21, #23b054) !important;
    border-radius: 14px;
    cursor: pointer;
    margin-bottom: 14px;
    transition: all 0.25s ease;
    box-shadow: 0 4px 18px var(--sc-green-shadow);
}

.sc-my-cats:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 26px rgba(35, 176, 84, 0.38);
}

.sc-my-cats:active {
    transform: scale(0.99);
}

.sc-my-cats-icon {
    width: 38px;
    height: 38px;
    border-radius: 10px;
    background: rgba(255, 255, 255, 0.22);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.sc-my-cats-text {
    flex: 1;
    display: flex;
    flex-direction: column;
}

.sc-my-cats-title {
    font-size: 14px;
    font-weight: 700;
    color: white;
}

.sc-my-cats-sub {
    font-size: 11px;
    color: rgba(255, 255, 255, 0.82);
    margin-top: 1px;
}

.sc-my-cats-arrow {
    opacity: 0.85;
}

/* ─── Search ────────────────────────────────────────── */
.sc-search-wrap {
    margin-bottom: 14px;
}

.sc-search-field :deep(.v-field) {
    border-radius: 12px;
    background: white;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
}

/* ─── Section Header ────────────────────────────────── */
.sc-section-header {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 12px;
}

.sc-section-label {
    font-size: 14px;
    font-weight: 700;
    color: #555;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.sc-section-badge {
    background: linear-gradient(90deg, #c3df21, #23b054) !important;
    color: white;
    font-size: 11px;
    font-weight: 700;
    padding: 2px 9px;
    border-radius: 20px;
    line-height: 1.6;
}

/* ─── Grid ──────────────────────────────────────────── */
.sc-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 24px;
}

/* ─── Card ──────────────────────────────────────────── */
.sc-card {
    background: white;
    border-radius: 14px;
    padding: 15px 14px;
    display: flex;
    align-items: center;
    gap: 12px;
    cursor: pointer;
    transition: all 0.22s cubic-bezier(0.4, 0, 0.2, 1);
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.055);
    border: 2px solid transparent;
    min-width: 0;
}

.sc-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 22px rgba(35, 176, 84, 0.16);
    border-color: var(--sc-green-border);
}

.sc-card:active {
    transform: scale(0.98);
}

.sc-card-icon-wrap {
    width: 46px;
    height: 46px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.sc-card-info {
    flex: 1;
    display: flex;
    flex-direction: column;
    min-width: 0;
    overflow: hidden;
}

.sc-card-name {
    font-size: 14px;
    font-weight: 700;
    color: #1a1a1a;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.sc-card-desc {
    font-size: 11px;
    color: #999;
    margin-top: 2px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.sc-card-arrow {
    color: #d0d4dc;
    flex-shrink: 0;
    transition: transform 0.2s ease, color 0.2s ease;
}

.sc-card:hover .sc-card-arrow {
    transform: translateX(-3px);
    color: #23b054;
}

/* ─── Skeleton ──────────────────────────────────────── */
.sc-skeleton {
    background: white;
    border-radius: 14px;
    height: 78px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
    overflow: hidden;
    position: relative;
}

.sc-skeleton::after {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(90deg,
            transparent 0%,
            rgba(0, 0, 0, 0.04) 50%,
            transparent 100%);
    animation: sc-shimmer 1.4s ease-in-out infinite;
}

@keyframes sc-shimmer {
    0% {
        transform: translateX(-100%);
    }

    100% {
        transform: translateX(100%);
    }
}

/* ─── Empty ─────────────────────────────────────────── */
.sc-empty {
    text-align: center;
    padding: 52px 20px 40px;
}

.sc-empty-icon-wrap {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    background: #eef0f5;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 16px;
}

.sc-empty-text {
    font-size: 15px;
    color: #aaa;
    margin: 0;
    font-weight: 500;
}

/* ─── Footer ────────────────────────────────────────── */
.sc-footer {
    display: flex;
    justify-content: center;
    padding-top: 8px;
}

.sc-back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 12px 30px;
    border-radius: 12px;
    border: 2px solid #e4e6ef;
    background: white;
    font-size: 14px;
    font-weight: 600;
    color: #777;
    cursor: pointer;
    font-family: inherit;
    transition: all 0.2s ease;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
}

.sc-back-btn:hover {
    border-color: #23b054;
    color: #23b054;
    transform: translateY(-1px);
    box-shadow: 0 6px 16px rgba(35, 176, 84, 0.2);
}

@media (max-width: 980px) {
    .sc-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

/* ─── Responsive ────────────────────────────────────── */
@media (max-width: 600px) {
    .sc-hero {
        padding: 28px 20px 46px;
    }

    .sc-hero-title {
        font-size: 19px;
    }

    .sc-body {
        padding: 0 12px 32px;
    }

    .sc-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 8px;
    }

    .sc-card {
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
        gap: 6px;
        padding: 10px 6px;
        min-height: 94px;
    }

    .sc-card-icon-wrap {
        width: 34px;
        height: 34px;
        border-radius: 10px;
    }

    .sc-card-info {
        width: 100%;
        align-items: center;
    }

    .sc-card-name {
        font-size: 12px;
        line-height: 1.2;
        width: 100%;
    }

    .sc-card-desc,
    .sc-card-arrow {
        display: none;
    }

    .sc-tab {
        font-size: 13px;
        padding: 10px 8px;
    }
}
</style>
