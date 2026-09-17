<template>
    <div class="mc-page">
        <div class="mc-hero">
            <div class="mc-hero-blob mc-hero-blob-1"></div>
            <div class="mc-hero-blob mc-hero-blob-2"></div>
            <div class="mc-hero-content">
                <div class="mc-hero-icon-wrap">
                    <v-icon size="26" color="white">mdi-star-circle-outline</v-icon>
                </div>
                <div>
                    <h1 class="mc-hero-title">{{ $t("category.my.title", "הקטגוריות שלי") }}</h1>
                    <p class="mc-hero-subtitle">{{ $t("category.my.subtitle", "נהל את הקטגוריות האישיות שלך") }}</p>
                </div>
            </div>
        </div>

        <div class="mc-body">
            <div class="mc-search-wrap">
                <v-text-field v-model="searchQuery"
                    :placeholder="$t('category.select.searchPlaceholder', 'חיפוש קטגוריה...')" variant="outlined"
                    density="comfortable" prepend-inner-icon="mdi-magnify" clearable hide-details
                    class="mc-search-field">
                </v-text-field>
            </div>

            <div class="mc-toolbar">
                <div class="mc-section-header">
                    <span class="mc-section-label">{{ $t("category.my.myList", "הקטגוריות שלי") }}</span>
                    <span class="mc-section-badge">{{ myCategories.length }}</span>
                </div>

                <button class="mc-add-btn" @click="addCategory">
                    <v-icon size="16" color="white">mdi-plus</v-icon>
                    {{ $t("category.my.addNew", "הוסף קטגוריה חדשה") }}
                </button>
            </div>

            <div v-if="isLoading" class="mc-grid">
                <div v-for="n in 6" :key="n" class="mc-skeleton"></div>
            </div>

            <div v-else-if="filteredCategories.length > 0" class="mc-grid">
                <div v-for="category in filteredCategories" :key="category.uuid" class="mc-card">
                    <button class="mc-card-main" @click="selectCategory(category)">
                        <div class="mc-card-icon-wrap" :style="{ background: (category.color || '#23b054') + '1a' }">
                            <v-icon :color="category.color || '#23b054'" size="24">
                                {{ category.icon || "mdi-folder-outline" }}
                            </v-icon>
                        </div>
                        <div class="mc-card-info">
                            <span class="mc-card-name">{{ category.name }}</span>
                            <span v-if="category.description" class="mc-card-desc">{{ category.description }}</span>
                        </div>
                    </button>

                    <div class="mc-card-actions">
                        <v-btn icon variant="text" size="small" @click="editCategory(category)" class="mc-action-btn">
                            <v-icon size="18">mdi-pencil</v-icon>
                        </v-btn>
                        <v-btn icon variant="text" size="small" @click="confirmDeleteCategory(category)"
                            class="mc-action-btn mc-delete-btn">
                            <v-icon size="18">mdi-delete</v-icon>
                        </v-btn>
                    </div>
                </div>
            </div>

            <div v-else class="mc-empty">
                <div class="mc-empty-icon-wrap">
                    <v-icon size="44" color="#bbb">mdi-folder-plus-outline</v-icon>
                </div>
                <p class="mc-empty-text">{{ $t("category.my.noCategories", "עדיין לא הוספת קטגוריות אישיות") }}</p>
            </div>

            <div class="mc-footer">
                <button class="mc-back-btn" @click="goBack">
                    <v-icon size="17">mdi-arrow-left</v-icon>
                    {{ $t("common.back", t('common.back')) }}
                </button>
            </div>
        </div>

        <v-dialog v-model="showDeleteDialog" max-width="500">
            <v-card class="modern-dialog-card">
                <div class="modern-dialog-header">
                    <div class="modern-dialog-icon-wrap icon-danger">
                        <v-icon size="22" color="white">mdi-alert-outline</v-icon>
                    </div>
                    <h3 class="modern-dialog-title">{{ $t("category.my.deleteConfirmTitle", "מחיקת קטגוריה") }}</h3>
                </div>

                <div class="modern-dialog-body">
                    <p class="modern-dialog-text">
                        {{ $t("category.my.deleteConfirmMessage", "האם אתה בטוח שברצונך למחוק את הקטגוריה?") }}
                    </p>
                    <p class="modern-dialog-category">"{{ categoryToDelete?.name }}"</p>
                </div>

                <div class="modern-dialog-actions">
                    <button class="dialog-btn btn-cancel" @click="showDeleteDialog = false">
                        {{ $t("common.cancel", "ביטול") }}
                    </button>
                    <button class="dialog-btn btn-danger" @click="deleteCategory">
                        {{ $t("common.delete", "מחק") }}
                    </button>
                </div>
            </v-card>
        </v-dialog>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, inject, onUnmounted } from "vue";
import { useRouter, useRoute } from "vue-router";
import { useI18n } from "vue-i18n";
import syncService from "@/services/SyncService";
import { useSnackbar } from "@/composables/useSnackbar";
import { useReportStore } from "@/stores/report";
import { useAuthStore } from "@/stores/auth";

const { t } = useI18n();
const router = useRouter();
const route = useRoute();
const reportStore = useReportStore();
const authStore = useAuthStore();
const setBackButton = inject('setBackButton');
const { showSnackbar } = useSnackbar();

// State
const reportId = route.params.reportId;
const myCategories = ref([]);
const searchQuery = ref('');
const isLoading = ref(false);
const showDeleteDialog = ref(false);
const categoryToDelete = ref(null);

const filteredCategories = computed(() => {
    const query = searchQuery.value.toLowerCase().trim();
    if (!query) return myCategories.value;

    return myCategories.value.filter((cat) =>
        (cat.name || '').toLowerCase().includes(query) ||
        (cat.description || '').toLowerCase().includes(query)
    );
});

// Methods
const selectCategory = (category) => {
    // בדיקה אם הקטגוריה כבר קיימת בתקלות
    const existingIssueWithCategory = reportStore.issues.find(i => i.category_name === category.name)

    let categoryNumber
    if (existingIssueWithCategory && existingIssueWithCategory.categoryNumber) {
        // אם הקטגוריה קיימת - נקח את המספר שלה
        categoryNumber = existingIssueWithCategory.categoryNumber
    } else {
        // אם זו קטגוריה חדשה - נשתמש במספר הקטגוריות הנוכחי + 1
        categoryNumber = reportStore.categoriesCount + 1
    }

    router.push({
        name: "AddIssue",
        params: { reportId: reportId },
        query: {
            categoryId: category.uuid,
            categoryName: category.name,
            categoryIcon: category.icon,
            categoryColor: category.color,
            categoryNumber: categoryNumber,
            isCustom: true
        },
    });
};

const addCategory = () => {
    router.push({
        name: 'CategoryForm',
        params: { reportId: reportId }
    });
};

const editCategory = (category) => {
    router.push({
        name: 'CategoryForm',
        params: {
            reportId: reportId,
            categoryId: category.uuid
        }
    });
};

const confirmDeleteCategory = (category) => {
    categoryToDelete.value = category;
    showDeleteDialog.value = true;
};

const deleteCategory = async () => {
    if (!categoryToDelete.value) return;

    try {
        const userId = getCurrentUserId();

        if (!userId) {
            showSnackbar(t('common.error', 'שגיאה: משתמש לא מחובר'), 'error');
            return;
        }

        // שימוש ב-SyncService למחיקה
        await syncService.deleteMyCategory(categoryToDelete.value.uuid, userId);

        // הסרה מהרשימה המקומית
        const index = myCategories.value.findIndex(
            (c) => c.uuid === categoryToDelete.value.uuid
        );
        if (index > -1) {
            myCategories.value.splice(index, 1);
        }

        showSnackbar(t('category.my.deleteSuccess', 'הקטגוריה נמחקה בהצלחה'), 'success');
    } catch (error) {
        console.error('[MyCategories] Error deleting category:', error);
        showSnackbar(t('category.my.deleteError', 'שגיאה במחיקת הקטגוריה'), 'error');
    }

    showDeleteDialog.value = false;
    categoryToDelete.value = null;
};



const goBack = () => {
    router.push({
        name: 'SelectCategory',
        params: { reportId: reportId }
    });
};

// Helper function to get user ID from authStore
const getCurrentUserId = () => {
    // תמיד נשתמש ב-authStore כמקור האמת
    // השדה הוא 'id' (לא user_id)
    return authStore.user?.id || null;
};

// Load categories from SyncService
const loadMyCategories = async () => {
    isLoading.value = true;

    try {
        const userId = getCurrentUserId();

        if (!userId) {
            console.error('[MyCategories] No user ID found in authStore');
            showSnackbar(t('common.error', 'שגיאה: משתמש לא מחובר'), 'error');
            return;
        }

        // שימוש ב-SyncService לטעינה
        const result = await syncService.loadMyCategories(userId);

        if (result.status && result.data) {
            myCategories.value = result.data.map(cat => ({
                ...cat,
                isCustom: true,
            }));
            console.log(`[MyCategories] Loaded ${myCategories.value.length} personal categories`);
        }
    } catch (error) {
        console.error('[MyCategories] Error loading categories:', error);
        showSnackbar(t('category.my.loadError', 'שגיאה בטעינת הקטגוריות'), 'error');
    } finally {
        isLoading.value = false;
    }
};

// Lifecycle
onMounted(async () => {
    // Setup back button
    setBackButton(true, goBack);

    // טעינת הדוח כדי לקבל את רשימת התקלות הקיימות
    if (reportId) {
        await reportStore.loadReport(reportId);
        console.log('🎯 [MyCategories] Report loaded. Issues count:', reportStore.issues.length);
    }

    // טעינת קטגוריות מ-SQLite
    await loadMyCategories();

    // טעינה מחדש אם חוזרים מעמוד הטופס
    window.addEventListener('focus', loadMyCategories);
});

onUnmounted(() => {
    // Clear back button when leaving
    setBackButton(false, null);
    window.removeEventListener('focus', loadMyCategories);
})
</script>

<style scoped>
.mc-page {
    min-height: 100vh;
    background: #f4f5f9;
}

.mc-page,
.mc-page * {
    box-sizing: border-box;
}

.mc-hero {
    position: relative;
    padding: 36px 28px 56px;
    background: linear-gradient(90deg, #c3df21, #23b054) !important;
    overflow: hidden;
}

.mc-hero-blob {
    position: absolute;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.08);
}

.mc-hero-blob-1 {
    width: 220px;
    height: 220px;
    top: -70px;
    right: -50px;
}

.mc-hero-blob-2 {
    width: 140px;
    height: 140px;
    bottom: -40px;
    left: 30px;
}

.mc-hero-content {
    position: relative;
    display: flex;
    align-items: center;
    gap: 18px;
}

.mc-hero-icon-wrap {
    width: 54px;
    height: 54px;
    border-radius: 16px;
    background: rgba(255, 255, 255, 0.2);
    border: 1.5px solid rgba(255, 255, 255, 0.3);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.mc-hero-title {
    font-size: 22px;
    font-weight: 800;
    color: white;
    margin: 0 0 4px;
}

.mc-hero-subtitle {
    font-size: 13px;
    color: rgba(255, 255, 255, 0.82);
    margin: 0;
}

.mc-body {
    max-width: 780px;
    margin: -28px auto 0;
    padding: 0 16px 40px;
    position: relative;
    z-index: 1;
}

.mc-search-wrap {
    margin-bottom: 12px;
}

.mc-search-field :deep(.v-field) {
    border-radius: 12px;
    background: white;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
}

.mc-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 14px;
}

.mc-add-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 10px 16px;
    background: linear-gradient(90deg, #c3df21, #23b054) !important;
    border-radius: 10px;
    cursor: pointer;
    border: none;
    color: white;
    font-family: inherit;
    font-size: 13px;
    font-weight: 700;
    box-shadow: 0 4px 18px rgba(35, 176, 84, 0.3);
    transition: all 0.25s ease;
}

.mc-add-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 26px rgba(35, 176, 84, 0.38);
}

.mc-section-header {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 0;
}

.mc-section-label {
    font-size: 14px;
    font-weight: 700;
    color: #555;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.mc-section-badge {
    background: linear-gradient(90deg, #c3df21, #23b054) !important;
    color: white;
    font-size: 11px;
    font-weight: 700;
    padding: 2px 9px;
    border-radius: 20px;
    line-height: 1.6;
}

.mc-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 10px;
    margin-bottom: 24px;
}

.mc-card {
    background: white;
    border-radius: 14px;
    padding: 10px 8px;
    border: 2px solid transparent;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.055);
    transition: all 0.22s cubic-bezier(0.4, 0, 0.2, 1);
    min-width: 0;
}

.mc-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 20px rgba(35, 176, 84, 0.14);
    border-color: rgba(35, 176, 84, 0.25);
}

.mc-card-main {
    width: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 7px;
    background: transparent;
    border: none;
    cursor: pointer;
    font-family: inherit;
    padding: 0;
}

.mc-card-icon-wrap {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.mc-card-info {
    width: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    min-width: 0;
    overflow: hidden;
}

.mc-card-name {
    width: 100%;
    text-align: center;
    font-size: 13px;
    font-weight: 700;
    color: #1a1a1a;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.mc-card-desc {
    width: 100%;
    text-align: center;
    font-size: 11px;
    color: #999;
    margin-top: 2px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.mc-card-actions {
    display: flex;
    justify-content: center;
    gap: 2px;
    margin-top: 4px;
}

.mc-action-btn:hover {
    background: rgba(35, 176, 84, 0.1);
}

.mc-delete-btn:hover {
    background: rgba(244, 67, 54, 0.1);
    color: #f44336;
}

.mc-skeleton {
    background: white;
    border-radius: 14px;
    height: 98px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
    overflow: hidden;
    position: relative;
}

.mc-skeleton::after {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(90deg, transparent 0%, rgba(0, 0, 0, 0.04) 50%, transparent 100%);
    animation: mc-shimmer 1.4s ease-in-out infinite;
}

@keyframes mc-shimmer {
    0% {
        transform: translateX(-100%);
    }

    100% {
        transform: translateX(100%);
    }
}

.mc-empty {
    text-align: center;
    padding: 52px 20px 40px;
}

.mc-empty-icon-wrap {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    background: #eef0f5;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 16px;
}

.mc-empty-text {
    font-size: 15px;
    color: #aaa;
    margin: 0;
    font-weight: 500;
}

.mc-footer {
    display: flex;
    justify-content: center;
    padding-top: 8px;
}

.mc-back-btn {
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

.mc-back-btn:hover {
    border-color: #23b054;
    color: #23b054;
    transform: translateY(-1px);
    box-shadow: 0 6px 16px rgba(35, 176, 84, 0.2);
}

.modern-dialog-card {
    border-radius: 20px !important;
    overflow: hidden;
}

.modern-dialog-header {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 22px 24px 16px;
    border-bottom: 1px solid #f0f2f5;
}

.modern-dialog-icon-wrap {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.icon-danger {
    background: linear-gradient(135deg, #f64e60 0%, #c0392b 100%);
}

.modern-dialog-title {
    font-size: 17px;
    font-weight: 700;
    color: #222;
    margin: 0;
}

.modern-dialog-body {
    padding: 20px 24px 8px;
}

.modern-dialog-text {
    margin: 0;
    font-size: 15px;
    line-height: 1.6;
    color: #444;
}

.modern-dialog-category {
    margin: 12px 0 0;
    font-size: 16px;
    font-weight: 700;
    color: #222;
}

.modern-dialog-actions {
    display: flex;
    gap: 10px;
    padding: 16px 24px 20px;
    justify-content: flex-end;
}

.dialog-btn {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 10px 22px;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    border: none;
    font-family: inherit;
    transition: all 0.2s ease;
}

.btn-cancel {
    background: #f0f2f5;
    color: #555;
    border: 1.5px solid #e0e4e8;
}

.btn-cancel:hover {
    background: #e9edf1;
}

.btn-danger {
    color: #fff;
    background: linear-gradient(135deg, #f64e60 0%, #c0392b 100%);
}

.btn-danger:hover {
    filter: brightness(1.05);
}

@media (max-width: 600px) {
    .mc-hero {
        padding: 28px 20px 46px;
    }

    .mc-hero-title {
        font-size: 19px;
    }

    .mc-body {
        padding: 0 12px 32px;
    }

    .mc-toolbar {
        flex-wrap: wrap;
    }

    .mc-add-btn {
        width: 100%;
    }

    .mc-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 8px;
    }

    .mc-card {
        padding: 9px 6px;
    }

    .mc-card-name {
        font-size: 12px;
    }

    .mc-card-desc {
        display: none;
    }
}
</style>
