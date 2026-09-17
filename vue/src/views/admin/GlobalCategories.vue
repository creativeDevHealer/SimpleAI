<template>
    <v-container class="my-categories-container">
        <v-card class="my-categories-card" elevation="0">
            <!-- כותרת העמוד -->
            <div class="page-header">
                <h1 class="page-title">קטגוריות גלובליות</h1>
                <p class="page-subtitle">נהל את הקטגוריות הגלובליות של המערכת</p>
            </div>

            <!-- כפתורי פעולה -->
            <div class="add-category-section">
                <v-btn variant="flat" size="large" color="primary" @click="openCreateDialog" prepend-icon="mdi-plus"
                    class="add-category-btn">
                    הוסף קטגוריה חדשה
                </v-btn>
                <v-btn variant="flat" size="large" color="success" @click="pushCategories" prepend-icon="mdi-broadcast"
                    class="push-category-btn" :loading="pushing" :disabled="categories.length === 0">
                    דחוף עדכונים לכל המשתמשים
                </v-btn>
            </div>

            <!-- רשימת הקטגוריות -->
            <div v-if="loading" class="loading-section">
                <v-progress-circular indeterminate color="primary" size="48"></v-progress-circular>
                <p class="loading-text">טוען...</p>
            </div>

            <div v-else-if="categories.length > 0" class="categories-section">
                <h2 class="section-title">רשימת קטגוריות ({{ categories.length }})</h2>

                <div class="categories-grid">
                    <v-card v-for="category in categories" :key="category.id" class="category-item" elevation="0">
                        <div class="category-content">
                            <div class="category-main">
                                <v-icon :icon="category.icon || 'mdi-folder-outline'" size="40"
                                    :color="category.color || (category.is_active ? 'primary' : 'grey')"
                                    class="category-icon">
                                </v-icon>
                                <div class="category-info">
                                    <h3 class="category-name">{{ category.name }}</h3>
                                    <v-chip :color="category.is_active ? 'green' : 'grey'" size="x-small" class="mt-1">
                                        {{ category.is_active ? 'פעיל' : 'לא פעיל' }}
                                    </v-chip>
                                </div>
                            </div>
                            <div class="category-actions">
                                <v-btn icon size="small" variant="text" color="primary"
                                    @click="openEditDialog(category)" class="action-btn">
                                    <v-icon>mdi-pencil</v-icon>
                                </v-btn>
                                <v-btn icon size="small" variant="text" color="error"
                                    @click="openDeleteDialog(category)" class="action-btn delete-btn">
                                    <v-icon>mdi-delete</v-icon>
                                </v-btn>
                            </div>
                        </div>
                    </v-card>
                </div>
            </div>

            <!-- הודעה כשאין קטגוריות -->
            <div v-else class="no-categories">
                <v-icon size="80" color="grey-lighten-1">mdi-folder-plus-outline</v-icon>
                <p class="no-categories-text">עדיין לא הוספת קטגוריות למערכת</p>
            </div>
        </v-card>

        <!-- Dialog להוספה/עריכת קטגוריה -->
        <v-dialog v-model="showFormDialog" max-width="500">
            <v-card>
                <v-card-title class="dialog-title">
                    <v-icon :color="isEdit ? 'warning' : 'primary'" class="ml-2">
                        {{ isEdit ? "mdi-pencil" : "mdi-plus-circle" }}
                    </v-icon>
                    {{ isEdit ? "עריכת קטגוריה" : "הוספת קטגוריה חדשה" }}
                </v-card-title>
                <v-card-text class="dialog-content">
                    <v-text-field v-model="form.name" label="שם הקטגוריה" variant="outlined" density="comfortable"
                        class="mb-4" hide-details>
                    </v-text-field>

                    <div class="color-picker-section mb-4">
                        <label class="input-label">בחר צבע</label>
                        <div class="color-options">
                            <div v-for="color in colorOptions" :key="color" class="color-option"
                                :class="{ selected: form.color === color }" :style="{ background: color }"
                                @click="form.color = color">
                                <v-icon v-if="form.color === color" color="white" size="20">mdi-check</v-icon>
                            </div>
                        </div>
                    </div>

                    <div class="icon-picker-section mb-4">
                        <label class="input-label">בחר אייקון</label>
                        <div class="icon-options">
                            <div v-for="icon in iconOptions" :key="icon" class="icon-option"
                                :class="{ selected: form.icon === icon }" @click="form.icon = icon">
                                <v-icon :icon="icon" size="24"></v-icon>
                            </div>
                        </div>
                    </div>

                    <v-switch v-model="form.is_active" label="קטגוריה פעילה" color="primary"></v-switch>
                </v-card-text>
                <v-card-actions>
                    <v-spacer></v-spacer>
                    <v-btn variant="text" @click="showFormDialog = false">ביטול</v-btn>
                    <v-btn color="primary" variant="elevated" @click="saveCategory" :loading="saving"
                        :disabled="!form.name">
                        {{ isEdit ? "עדכן" : "הוסף" }}
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Dialog למחיקת קטגוריה -->
        <v-dialog v-model="showDeleteDialog" max-width="500">
            <v-card>
                <v-card-title class="dialog-title">
                    <v-icon color="error" class="ml-2">mdi-alert</v-icon>
                    מחיקת קטגוריה
                </v-card-title>
                <v-card-text class="dialog-text">
                    האם אתה בטוח שברצונך למחוק את הקטגוריה?
                    <br /><br />
                    <strong>"{{ categoryToDelete?.name }}"</strong>
                    <br /><br />
                    פעולה זו תסיר את הקטגוריה מרשימת הבחירה של המשתמשים.
                </v-card-text>
                <v-card-actions>
                    <v-spacer></v-spacer>
                    <v-btn variant="text" @click="showDeleteDialog = false">ביטול</v-btn>
                    <v-btn color="error" variant="elevated" @click="confirmDelete" :loading="deleting">מחק</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </v-container>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { fetchApi } from '@/plugins/axios'
import { useSnackbar } from '@/composables/useSnackbar'

const { showSnackbar } = useSnackbar()

// State
const loading = ref(false)
const saving = ref(false)
const deleting = ref(false)
const pushing = ref(false)
const categories = ref([])

// Form state
const showFormDialog = ref(false)
const showDeleteDialog = ref(false)
const isEdit = ref(false)
const categoryToDelete = ref(null)
const editingCategory = ref(null)

const form = ref({
    name: '',
    icon: 'mdi-folder-outline',
    color: '#2196F3',
    is_active: true
})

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
    "mdi-air-conditioner",
    "mdi-radiator",
    "mdi-home-roof",
    "mdi-tree",
    "mdi-dots-horizontal",
    "mdi-flag",
    "mdi-bell",
    "mdi-heart",
];

// Methods
const fetchCategories = async () => {
    loading.value = true
    try {
        const res = await fetchApi('/api/admin/categories', { method: 'GET' })
        if (res?.status === true) {
            categories.value = res.data.map(cat => ({
                ...cat,
                is_active: cat.is_active === 1 || cat.is_active === '1' || cat.is_active === true
            }))
        } else {
            showSnackbar('שגיאה בטעינת הקטגוריות', 'error')
        }
    } catch (err) {
        console.error('Failed to fetch categories:', err)
        showSnackbar('שגיאה בטעינת הקטגוריות', 'error')
    } finally {
        loading.value = false
    }
}

const openCreateDialog = () => {
    isEdit.value = false
    editingCategory.value = null
    form.value = {
        name: '',
        icon: 'mdi-folder-outline',
        color: '#2196F3',
        is_active: true
    }
    showFormDialog.value = true
}

const openEditDialog = (category) => {
    isEdit.value = true
    editingCategory.value = category
    form.value = {
        name: category.name,
        icon: category.icon || 'mdi-folder-outline',
        color: category.color || '#2196F3',
        is_active: category.is_active
    }
    showFormDialog.value = true
}

const saveCategory = async () => {
    if (!form.value.name) return

    saving.value = true
    try {
        let res
        if (isEdit.value && editingCategory.value) {
            res = await fetchApi(`/api/admin/categories/${editingCategory.value.id}`, {
                method: 'PUT',
                data: form.value
            })
        } else {
            res = await fetchApi('/api/admin/categories', {
                method: 'POST',
                data: form.value
            })
        }

        if (res?.status === true) {
            showSnackbar(isEdit.value ? 'הקטגוריה עודכנה בהצלחה' : 'הקטגוריה נוספה בהצלחה', 'success')
            showFormDialog.value = false
            await fetchCategories()
        } else {
            showSnackbar(res?.message || 'שגיאה בשמירת הקטגוריה', 'error')
        }
    } catch (err) {
        console.error('Error saving category:', err)
        showSnackbar('שגיאה בשמירת הקטגוריה', 'error')
    } finally {
        saving.value = false
    }
}

const openDeleteDialog = (category) => {
    categoryToDelete.value = category
    showDeleteDialog.value = true
}

const confirmDelete = async () => {
    if (!categoryToDelete.value) return

    deleting.value = true
    try {
        const res = await fetchApi(`/api/admin/categories/${categoryToDelete.value.id}`, {
            method: 'DELETE'
        })

        if (res?.status === true) {
            showSnackbar('הקטגוריה נמחקה בהצלחה', 'success')
            showDeleteDialog.value = false
            await fetchCategories()
        } else {
            showSnackbar(res?.message || 'שגיאה במחיקת הקטגוריה', 'error')
        }
    } catch (err) {
        console.error('Error deleting category:', err)
        showSnackbar('שגיאה במחיקת הקטגוריה', 'error')
    } finally {
        deleting.value = false
        categoryToDelete.value = null
    }
}

const pushCategories = async () => {
    pushing.value = true
    try {
        const res = await fetchApi('/api/admin/categories/push', { method: 'POST' })
        if (res?.status === true) {
            const count = res.data?.categories_count || 0
            showSnackbar(`${count} קטגוריות נדחפו בהצלחה לכל המשתמשים`, 'success')
        } else {
            showSnackbar(res?.message || 'שגיאה בדחיפת הקטגוריות', 'error')
        }
    } catch (err) {
        console.error('Error pushing categories:', err)
        showSnackbar('שגיאה בדחיפת הקטגוריות', 'error')
    } finally {
        pushing.value = false
    }
}

// Lifecycle
onMounted(async () => {
    await fetchCategories()
})
</script>

<style scoped>
/* Container */
.my-categories-container {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
}

.my-categories-card {
    max-width: 1200px;
    width: 100%;
    padding: 0px 40px;
    background: #ffffff;
    border-radius: 16px;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
}

/* Page Header */
.page-header {
    text-align: center;
    margin-bottom: 32px;
    padding-bottom: 20px;
    border-bottom: 2px solid #f0f0f0;
}

.page-title {
    font-size: 28px;
    font-weight: 700;
    color: #333;
    margin-bottom: 8px;
}

.page-subtitle {
    font-size: 14px;
    color: #666;
    line-height: 1.6;
    margin: 0;
}

/* Add Category Section */
.add-category-section {
    display: flex;
    justify-content: center;
    gap: 16px;
    margin-bottom: 32px;
    flex-wrap: wrap;
}

.add-category-btn {
    min-width: 240px;
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0.3px;
    height: 48px;
    border-radius: 10px;
    font-size: 15px;
    transition: all 0.3s ease;
    background: var(--main-gradient);
}

.add-category-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(76, 175, 80, 0.4);
}

.push-category-btn {
    min-width: 280px;
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0.3px;
    height: 48px;
    border-radius: 10px;
    font-size: 15px;
    transition: all 0.3s ease;
}

.push-category-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(76, 175, 80, 0.4);
}

/* Categories Section */
.categories-section {
    margin-top: 24px;
}

.section-title {
    font-size: 18px;
    font-weight: 600;
    color: #333;
    margin-bottom: 20px;
    padding-bottom: 10px;
    border-bottom: 2px solid #f0f0f0;
}

/* Categories Grid */
.categories-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 16px;
    margin-bottom: 32px;
}

.category-item {
    background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
    border-radius: 16px;
    padding: 20px;
    border: 2px solid #e8eaf0;
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

.category-item:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08);
    border-color: #4CAF50;
}

.category-content {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
}

.category-main {
    display: flex;
    align-items: center;
    gap: 16px;
    flex: 1;
}

.category-icon {
    flex-shrink: 0;
}

.category-info {
    flex: 1;
}

.category-name {
    font-size: 16px;
    font-weight: 600;
    color: #1a1a1a;
    margin: 0 0 4px 0;
}

.category-actions {
    display: flex;
    gap: 8px;
    flex-shrink: 0;
}

.action-btn {
    transition: all 0.3s ease;
}

.action-btn:hover {
    background: rgba(76, 175, 80, 0.1);
}

.delete-btn:hover {
    background: rgba(244, 67, 54, 0.1);
    color: #f44336;
}

/* Loading Section */
.loading-section {
    text-align: center;
    padding: 60px 20px;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 16px;
}

.loading-text {
    font-size: 16px;
    color: #666;
    margin: 0;
}

/* No Categories */
.no-categories {
    text-align: center;
    padding: 60px 20px;
}

.no-categories-text {
    font-size: 16px;
    color: #999;
    margin: 16px 0 24px;
}

.add-first-btn {
    background: var(--main-gradient);
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0.3px;
    height: 48px;
    border-radius: 10px;
    padding: 0 32px;
}

.add-first-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(76, 175, 80, 0.4);
}

/* Dialog */
.dialog-title {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 20px;
    font-weight: 600;
    padding: 20px 24px;
    border-bottom: 2px solid #f0f0f0;
}

.dialog-content {
    padding: 24px;
}

.dialog-text {
    padding: 24px;
    font-size: 15px;
    line-height: 1.6;
}

.input-label {
    display: block;
    font-size: 14px;
    font-weight: 600;
    color: #333;
    margin-bottom: 12px;
}

/* Color Picker Section */
.color-picker-section {
    width: 100%;
}

.color-options {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(40px, 1fr));
    gap: 8px;
}

.color-option {
    width: 40px;
    height: 40px;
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
}

/* Icon Picker Section */
.icon-picker-section {
    width: 100%;
}

.icon-options {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(50px, 1fr));
    gap: 8px;
}

.icon-option {
    width: 50px;
    height: 50px;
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
    border-color: #4CAF50;
    background: rgba(76, 175, 80, 0.05);
}

.icon-option.selected {
    border-color: #4CAF50;
    background: rgba(76, 175, 80, 0.1);
}

/* Responsive */
@media (max-width: 600px) {
    .my-categories-card {
        padding: 32px 20px;
    }

    .page-title {
        font-size: 24px;
    }

    .categories-grid {
        grid-template-columns: 1fr;
    }
}
</style>
