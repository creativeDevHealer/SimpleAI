<template>
    <v-container class="category-form-container">
        <v-card class="category-form-card" elevation="0">
            <!-- כותרת העמוד -->
            <div class="page-header">
                <h1 class="page-title">
                    {{
                        isEditing
                            ? $t("category.my.editCategory", "עריכת קטגוריה")
                            : $t("category.my.addCategory", "הוספת קטגוריה חדשה")
                    }}
                </h1>
            </div>

            <!-- טופס -->
            <div class="form-section">
                <v-text-field v-model="categoryForm.name" :label="$t('category.my.categoryName', 'שם הקטגוריה')"
                    variant="outlined" density="comfortable" class="mb-4" hide-details></v-text-field>

                <v-textarea v-model="categoryForm.description"
                    :label="$t('category.my.categoryDescription', 'תיאור (אופציונלי)')" variant="outlined"
                    density="comfortable" rows="3" class="mb-4"></v-textarea>

                <div class="icon-color-section">
                    <!-- בחירת צבע -->
                    <div class="color-picker-section">
                        <label class="input-label">{{
                            $t("category.my.categoryColor", "צבע")
                            }}</label>
                        <div class="color-options">
                            <div v-for="color in colorOptions" :key="color" class="color-option"
                                :class="{ selected: categoryForm.color === color }" :style="{ background: color }"
                                @click="categoryForm.color = color">
                                <v-icon v-if="categoryForm.color === color" color="white" size="20">
                                    mdi-check
                                </v-icon>
                            </div>
                        </div>
                    </div>

                    <!-- בחירת אייקון -->
                    <div class="icon-picker-section">
                        <label class="input-label">{{
                            $t("category.my.categoryIcon", "אייקון")
                            }}</label>
                        <div class="icon-options">
                            <div v-for="icon in iconOptions" :key="icon" class="icon-option"
                                :class="{ selected: categoryForm.icon === icon }" @click="categoryForm.icon = icon">
                                <v-icon :color="categoryForm.icon === icon ? categoryForm.color : 'grey'" size="28">
                                    {{ icon }}
                                </v-icon>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- כפתורים תחתונים -->
            <div class="bottom-actions">
                <v-btn variant="outlined" size="large" @click="goBack" class="action-btn cancel-btn">
                    {{ $t("common.cancel", "ביטול") }}
                </v-btn>
                <v-btn color="primary" variant="elevated" size="large" @click="saveCategory"
                    :disabled="!categoryForm.name" class="action-btn save-btn">
                    {{
                        isEditing
                            ? $t("common.save", "שמור")
                            : $t("common.add", "הוסף")
                    }}
                </v-btn>
            </div>
        </v-card>
    </v-container>
</template>

<script setup>
import { ref, onMounted, inject } from "vue";
import { useRouter, useRoute } from "vue-router";
import { useI18n } from "vue-i18n";
import { Capacitor } from "@capacitor/core";
import syncService from "@/services/SyncService";
import { useSnackbar } from "@/composables/useSnackbar";
import { useAuthStore } from "@/stores/auth";

const { t } = useI18n();
const router = useRouter();
const route = useRoute();
const authStore = useAuthStore();
const setBackButton = inject('setBackButton');
const { showSnackbar } = useSnackbar();

// State
const reportId = route.params.reportId;
const categoryId = route.params.categoryId;
const isEditing = ref(!!categoryId);
const platform = Capacitor.getPlatform();
const nameTouched = ref(false);

const categoryForm = ref({
    name: "",
    description: "",
    icon: "mdi-folder-outline",
    color: "#2196F3",
});

const colorOptions = [
    "#F44336",
    "#E91E63",
    "#9C27B0",
    "#673AB7",
    "#3F51B5",
    "#2196F3",
    "#03A9F4",
    "#00BCD4",
    "#009688",
    "#4CAF50",
    "#8BC34A",
    "#CDDC39",
    "#FFC107",
    "#FF9800",
    "#FF5722",
    "#795548",
    "#9E9E9E",
    "#607D8B",
];

const iconOptions = [
    "mdi-folder-outline",
    "mdi-star",
    "mdi-alert-circle",
    "mdi-check-circle",
    "mdi-wrench",
    "mdi-hammer",
    "mdi-tools",
    "mdi-home",
    "mdi-fire",
    "mdi-water",
    "mdi-lightning-bolt",
    "mdi-wall",
    "mdi-pipe",
    "mdi-palette",
    "mdi-view-grid",
    "mdi-saw-blade",
    "mdi-tape-measure",
    "mdi-screw-flat-top",
    "mdi-format-paint",
    "mdi-door",
];

// Functions
const goBack = () => {
    router.back();
};

const loadCategory = async () => {
    if (!isEditing.value) return;

    try {
        // טעינת כל הקטגוריות והחזרת הספציפית
        const result = await syncService.loadMyCategories(authStore.user.id);

        if (result.status && result.data) {
            const category = result.data.find(c => c.uuid === categoryId);

            if (category) {
                categoryForm.value = {
                    name: category.name,
                    description: category.description || "",
                    icon: category.icon || "mdi-folder-outline",
                    color: category.color || "#2196F3",
                };
            } else {
                showSnackbar(t("category.my.categoryNotFound", "קטגוריה לא נמצאה"), "error");
                goBack();
            }
        } else {
            showSnackbar(t("category.my.categoryNotFound", "קטגוריה לא נמצאה"), "error");
            goBack();
        }
    } catch (error) {
        console.error("Error loading category:", error);
        showSnackbar(t("category.my.loadError", "שגיאה בטעינת הקטגוריה"), "error");
        goBack();
    }
};

const saveCategory = async () => {
    if (!categoryForm.value.name) {
        showSnackbar(t("category.my.nameRequired", "נא למלא שם קטגוריה"), "warning");
        return;
    }

    try {
        const userId = authStore.user.id;

        if (!userId) {
            showSnackbar(t('common.error', 'שגיאה: משתמש לא מחובר'), 'error');
            return;
        }

        const categoryData = {
            name: categoryForm.value.name,
            description: categoryForm.value.description,
            icon: categoryForm.value.icon,
            color: categoryForm.value.color,
            is_active: 1,
        };

        if (isEditing.value) {
            // עריכת קטגוריה קיימת
            await syncService.updateMyCategory(categoryId, categoryData, userId);
            showSnackbar(t("category.my.updateSuccess", "הקטגוריה עודכנה בהצלחה"), "success");
        } else {
            // הוספת קטגוריה חדשה
            await syncService.saveMyCategory(categoryData, userId);
            showSnackbar(t("category.my.createSuccess", "הקטגוריה נוספה בהצלחה"), "success");
        }

        goBack();
    } catch (error) {
        console.error("Error saving category:", error);
        showSnackbar(
            isEditing.value
                ? t("category.my.updateError", "שגיאה בעדכון הקטגוריה")
                : t("category.my.createError", "שגיאה ביצירת הקטגוריה"),
            "error"
        );
    }
};

// Lifecycle
onMounted(() => {
    if (platform !== "web") {
        setBackButton?.(goBack);
    }

    if (isEditing.value) {
        loadCategory();
    }
});
</script>

<style scoped>
.category-form-container {
    padding: 0;
    max-width: 100%;
    height: 100%;
}

.category-form-card {
    border-radius: 0;
    padding: 24px;
    min-height: 100vh;
    display: flex;
    flex-direction: column;
}

/* Header */
.page-header {
    text-align: center;
    margin-bottom: 32px;
}

.page-title {
    font-size: 28px;
    font-weight: 700;
    color: #1a1a1a;
    margin: 0;
}

/* Form Section */
.form-section {
    flex: 1;
    padding-bottom: 100px;
    /* מרווח לכפתורים הדביקים */
}

.input-label {
    display: block;
    font-size: 14px;
    font-weight: 600;
    color: #333;
    margin-bottom: 12px;
}

/* Icon and Color Section */
.icon-color-section {
    display: flex;
    flex-direction: column;
    gap: 24px;
    margin-top: 24px;
}

.color-picker-section,
.icon-picker-section {
    width: 100%;
}

.color-options {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(45px, 1fr));
    gap: 10px;
}

.color-option {
    width: 45px;
    height: 45px;
    border-radius: 50%;
    cursor: pointer;
    border: 3px solid transparent;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    justify-content: center;
}

.color-option:hover {
    transform: scale(1.1);
}

.color-option.selected {
    border-color: #333;
    transform: scale(1.15);
    box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
}

.icon-options {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(55px, 1fr));
    gap: 10px;
}

.icon-option {
    width: 55px;
    height: 55px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    border: 2px solid #e0e0e0;
    cursor: pointer;
    transition: all 0.3s ease;
    background: white;
}

.icon-option:hover {
    border-color: #667eea;
    background: rgba(102, 126, 234, 0.05);
    transform: scale(1.05);
}

.icon-option.selected {
    border-color: #667eea;
    background: rgba(102, 126, 234, 0.1);
    transform: scale(1.05);
}

/* Bottom Actions */
.bottom-actions {
    display: flex;
    gap: 12px;
    padding: 16px;
    margin-top: auto;
    border-top: 2px solid #f0f0f0;
    position: fixed;
    bottom: env(safe-area-inset-bottom, 0px);
    left: 0;
    right: 0;
    background: white;
    z-index: 1000;
    box-shadow: 0 -2px 10px rgba(0, 0, 0, 0.08);
}

.action-btn {
    flex: 1;
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0.3px;
    height: 52px;
    border-radius: 12px;
    font-size: 16px;
    transition: all 0.3s ease;
}

.cancel-btn:hover {
    transform: translateY(-2px);
}

.save-btn {
    box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3);
}

.save-btn:hover:not(:disabled) {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(102, 126, 234, 0.4);
}

/* Responsive */
@media (max-width: 600px) {
    .category-form-card {
        padding: 20px 16px;
    }

    .page-title {
        font-size: 24px;
    }

    .color-options {
        grid-template-columns: repeat(auto-fill, minmax(40px, 1fr));
        gap: 8px;
    }

    .color-option {
        width: 40px;
        height: 40px;
    }

    .icon-options {
        grid-template-columns: repeat(auto-fill, minmax(50px, 1fr));
        gap: 8px;
    }

    .icon-option {
        width: 50px;
        height: 50px;
    }

    .bottom-actions {
        padding: 12px;
    }
}
</style>
