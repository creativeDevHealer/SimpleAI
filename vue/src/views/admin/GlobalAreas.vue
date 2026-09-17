<template>
    <v-container class="my-categories-container">
        <v-card class="my-categories-card" elevation="0">
            <!-- Page Header -->
            <div class="page-header">
                <h1 class="page-title">אזורים גלובליים</h1>
                <p class="page-subtitle">נהל את האזורים הגלובליים של המערכת (מטבח, חדר הורים, מרפסת...)</p>
            </div>

            <!-- Action Buttons -->
            <div class="add-category-section">
                <v-btn variant="flat" size="large" color="primary" @click="openCreateDialog" prepend-icon="mdi-plus"
                    class="add-category-btn">
                    הוסף אזור חדש
                </v-btn>
                <v-btn variant="flat" size="large" color="success" @click="pushAreas" prepend-icon="mdi-broadcast"
                    class="push-category-btn" :loading="pushing" :disabled="areas.length === 0">
                    דחוף עדכונים לכל המשתמשים
                </v-btn>
            </div>

            <!-- Loading -->
            <div v-if="loading" class="loading-section">
                <v-progress-circular indeterminate color="primary" size="48"></v-progress-circular>
                <p class="loading-text">טוען...</p>
            </div>

            <!-- Areas Grid -->
            <div v-else-if="areas.length > 0" class="categories-section">
                <h2 class="section-title">רשימת אזורים ({{ areas.length }})</h2>

                <div class="categories-grid">
                    <v-card v-for="area in areas" :key="area.id" class="category-item" elevation="0">
                        <div class="category-content">
                            <div class="category-main">
                                <v-icon :icon="area.icon || 'mdi-floor-plan'" size="40"
                                    :color="area.color || (area.is_active ? 'primary' : 'grey')" class="category-icon">
                                </v-icon>
                                <div class="category-info">
                                    <h3 class="category-name">{{ area.name }}</h3>
                                    <v-chip :color="area.is_active ? 'green' : 'grey'" size="x-small" class="mt-1">
                                        {{ area.is_active ? 'פעיל' : 'לא פעיל' }}
                                    </v-chip>
                                </div>
                            </div>
                            <div class="category-actions">
                                <v-btn icon size="small" variant="text" color="info" @click="openAttachTagsDialog(area)"
                                    class="action-btn" title="שייך תגיות">
                                    <v-icon>mdi-tag-multiple</v-icon>
                                </v-btn>
                                <v-btn icon size="small" variant="text" color="primary" @click="openEditDialog(area)"
                                    class="action-btn">
                                    <v-icon>mdi-pencil</v-icon>
                                </v-btn>
                                <v-btn icon size="small" variant="text" color="error" @click="openDeleteDialog(area)"
                                    class="action-btn delete-btn">
                                    <v-icon>mdi-delete</v-icon>
                                </v-btn>
                            </div>
                        </div>
                    </v-card>
                </div>
            </div>

            <!-- Empty -->
            <div v-else class="no-categories">
                <v-icon size="80" color="grey-lighten-1">mdi-floor-plan</v-icon>
                <p class="no-categories-text">עדיין לא הוספת אזורים למערכת</p>
            </div>
        </v-card>

        <!-- Create / Edit Dialog -->
        <v-dialog v-model="showFormDialog" max-width="500">
            <v-card>
                <v-card-title class="dialog-title">
                    <v-icon :color="isEdit ? 'warning' : 'primary'" class="ml-2">
                        {{ isEdit ? "mdi-pencil" : "mdi-plus-circle" }}
                    </v-icon>
                    {{ isEdit ? "עריכת אזור" : "הוספת אזור חדש" }}
                </v-card-title>
                <v-card-text class="dialog-content">
                    <v-text-field v-model="form.name" label="שם האזור" variant="outlined" density="comfortable"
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

                    <v-switch v-model="form.is_active" label="אזור פעיל" color="primary"></v-switch>
                </v-card-text>
                <v-card-actions>
                    <v-spacer></v-spacer>
                    <v-btn variant="text" @click="showFormDialog = false">ביטול</v-btn>
                    <v-btn color="primary" variant="elevated" @click="saveArea" :loading="saving"
                        :disabled="!form.name">
                        {{ isEdit ? "עדכן" : "הוסף" }}
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Delete Dialog -->
        <v-dialog v-model="showDeleteDialog" max-width="500">
            <v-card>
                <v-card-title class="dialog-title">
                    <v-icon color="error" class="ml-2">mdi-alert</v-icon>
                    מחיקת אזור
                </v-card-title>
                <v-card-text class="dialog-text">
                    האם אתה בטוח שברצונך למחוק את האזור?
                    <br /><br />
                    <strong>"{{ areaToDelete?.name }}"</strong>
                    <br /><br />
                    פעולה זו תסיר את האזור מרשימת הבחירה של המשתמשים.
                </v-card-text>
                <v-card-actions>
                    <v-spacer></v-spacer>
                    <v-btn variant="text" @click="showDeleteDialog = false">ביטול</v-btn>
                    <v-btn color="error" variant="elevated" @click="confirmDelete" :loading="deleting">מחק</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Attach Tags Dialog -->
        <v-dialog v-model="showTagsDialog" max-width="700" scrollable>
            <v-card>
                <v-card-title class="dialog-title">
                    <v-icon color="info" class="ml-2">mdi-tag-multiple</v-icon>
                    שיוך תגיות לאזור: {{ areaForTags?.name }}
                </v-card-title>
                <v-card-text class="dialog-content" style="max-height: 60vh;">
                    <v-text-field v-model="tagsSearch" prepend-inner-icon="mdi-magnify" label="חיפוש תגית"
                        variant="outlined" density="comfortable" hide-details clearable class="mb-4">
                    </v-text-field>

                    <div v-if="tagsLoading" class="text-center pa-4">
                        <v-progress-circular indeterminate color="primary"></v-progress-circular>
                    </div>
                    <div v-else-if="filteredTagsForArea.length === 0" class="text-center text-grey pa-4">
                        אין תגיות תואמות
                    </div>
                    <div v-else>
                        <v-checkbox v-for="tag in filteredTagsForArea" :key="tag.id" v-model="selectedTagIds"
                            :value="tag.id"
                            :label="`${tag.name}${tag.area_name && tag.area_name !== areaForTags?.name ? ' (כעת ב: ' + tag.area_name + ')' : ''}`"
                            density="compact" hide-details color="primary">
                        </v-checkbox>
                    </div>
                </v-card-text>
                <v-card-actions>
                    <v-spacer></v-spacer>
                    <v-btn variant="text" @click="showTagsDialog = false">ביטול</v-btn>
                    <v-btn color="primary" variant="elevated" @click="saveTagsAttachment" :loading="savingTags">
                        שמור שיוך
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </v-container>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { fetchApi } from '@/plugins/axios'
import { useSnackbar } from '@/composables/useSnackbar'

const { showSnackbar } = useSnackbar()

// State
const loading = ref(false)
const saving = ref(false)
const deleting = ref(false)
const pushing = ref(false)
const areas = ref([])

// Form
const showFormDialog = ref(false)
const showDeleteDialog = ref(false)
const isEdit = ref(false)
const areaToDelete = ref(null)
const editingArea = ref(null)

const form = ref({
    name: '',
    icon: 'mdi-floor-plan',
    color: '#2196F3',
    is_active: true
})

// Tags attachment
const showTagsDialog = ref(false)
const areaForTags = ref(null)
const allTags = ref([])
const selectedTagIds = ref([])
const initialSelectedTagIds = ref([])
const tagsSearch = ref('')
const tagsLoading = ref(false)
const savingTags = ref(false)

const filteredTagsForArea = computed(() => {
    const q = (tagsSearch.value || '').toLowerCase().trim()
    if (!q) return allTags.value
    return allTags.value.filter(t =>
        (t.name || '').toLowerCase().includes(q) ||
        (t.issue_name || '').toLowerCase().includes(q)
    )
})

const colorOptions = [
    "#F44336", "#E91E63", "#9C27B0", "#673AB7", "#3F51B5",
    "#2196F3", "#03A9F4", "#00BCD4", "#009688", "#4CAF50",
    "#8BC34A", "#CDDC39", "#FFC107", "#FF9800", "#FF5722",
    "#795548", "#9E9E9E", "#607D8B"
]

const iconOptions = [
    "mdi-floor-plan", "mdi-home", "mdi-bed", "mdi-sofa", "mdi-shower",
    "mdi-toilet", "mdi-silverware-fork-knife", "mdi-stove", "mdi-fridge",
    "mdi-balcony", "mdi-stairs", "mdi-garage", "mdi-warehouse",
    "mdi-door", "mdi-window-closed-variant", "mdi-roller-shade",
    "mdi-tree", "mdi-flower", "mdi-pool", "mdi-car",
    "mdi-office-building", "mdi-store", "mdi-school", "mdi-dots-horizontal"
]

// Methods
const fetchAreas = async () => {
    loading.value = true
    try {
        const res = await fetchApi('/api/admin/areas', { method: 'GET' })
        if (res?.status === true) {
            areas.value = res.data.map(a => ({
                ...a,
                is_active: a.is_active === 1 || a.is_active === '1' || a.is_active === true
            }))
        } else {
            showSnackbar('שגיאה בטעינת האזורים', 'error')
        }
    } catch (err) {
        console.error('Failed to fetch areas:', err)
        showSnackbar('שגיאה בטעינת האזורים', 'error')
    } finally {
        loading.value = false
    }
}

const openCreateDialog = () => {
    isEdit.value = false
    editingArea.value = null
    form.value = {
        name: '',
        icon: 'mdi-floor-plan',
        color: '#2196F3',
        is_active: true
    }
    showFormDialog.value = true
}

const openEditDialog = (area) => {
    isEdit.value = true
    editingArea.value = area
    form.value = {
        name: area.name,
        icon: area.icon || 'mdi-floor-plan',
        color: area.color || '#2196F3',
        is_active: area.is_active
    }
    showFormDialog.value = true
}

const saveArea = async () => {
    if (!form.value.name) return
    saving.value = true
    try {
        let res
        if (isEdit.value && editingArea.value) {
            res = await fetchApi(`/api/admin/areas/${editingArea.value.id}`, {
                method: 'PUT',
                data: form.value
            })
        } else {
            res = await fetchApi('/api/admin/areas', {
                method: 'POST',
                data: form.value
            })
        }
        if (res?.status === true) {
            showSnackbar(isEdit.value ? 'האזור עודכן בהצלחה' : 'האזור נוסף בהצלחה', 'success')
            showFormDialog.value = false
            await fetchAreas()
        } else {
            showSnackbar(res?.message || 'שגיאה בשמירת האזור', 'error')
        }
    } catch (err) {
        console.error('Error saving area:', err)
        showSnackbar('שגיאה בשמירת האזור', 'error')
    } finally {
        saving.value = false
    }
}

const openDeleteDialog = (area) => {
    areaToDelete.value = area
    showDeleteDialog.value = true
}

const confirmDelete = async () => {
    if (!areaToDelete.value) return
    deleting.value = true
    try {
        const res = await fetchApi(`/api/admin/areas/${areaToDelete.value.id}`, { method: 'DELETE' })
        if (res?.status === true) {
            showSnackbar('האזור נמחק בהצלחה', 'success')
            showDeleteDialog.value = false
            await fetchAreas()
        } else {
            showSnackbar(res?.message || 'שגיאה במחיקת האזור', 'error')
        }
    } catch (err) {
        console.error('Error deleting area:', err)
        showSnackbar('שגיאה במחיקת האזור', 'error')
    } finally {
        deleting.value = false
        areaToDelete.value = null
    }
}

const pushAreas = async () => {
    pushing.value = true
    try {
        const res = await fetchApi('/api/admin/areas/push', { method: 'POST' })
        if (res?.status === true) {
            const count = res.data?.areas_count || 0
            showSnackbar(`${count} אזורים נדחפו בהצלחה לכל המשתמשים`, 'success')
        } else {
            showSnackbar(res?.message || 'שגיאה בדחיפת האזורים', 'error')
        }
    } catch (err) {
        console.error('Error pushing areas:', err)
        showSnackbar('שגיאה בדחיפת האזורים', 'error')
    } finally {
        pushing.value = false
    }
}

const openAttachTagsDialog = async (area) => {
    areaForTags.value = area
    tagsSearch.value = ''
    selectedTagIds.value = []
    initialSelectedTagIds.value = []
    showTagsDialog.value = true
    tagsLoading.value = true
    try {
        const res = await fetchApi('/api/admin/tags/all', { method: 'GET' })
        if (res?.status === true) {
            allTags.value = res.data || []
            const preSelected = allTags.value
                .filter(t => t.area_name && t.area_name.split(',').map(s => s.trim()).includes(area.name))
                .map(t => t.id)
            selectedTagIds.value = [...preSelected]
            initialSelectedTagIds.value = [...preSelected]
        } else {
            showSnackbar('שגיאה בטעינת התגיות', 'error')
        }
    } catch (err) {
        console.error('Failed to load tags:', err)
        showSnackbar('שגיאה בטעינת התגיות', 'error')
    } finally {
        tagsLoading.value = false
    }
}

const saveTagsAttachment = async () => {
    if (!areaForTags.value) return
    const before = new Set(initialSelectedTagIds.value)
    const after = new Set(selectedTagIds.value)
    const attach = [...after].filter(id => !before.has(id))
    const detach = [...before].filter(id => !after.has(id))

    if (attach.length === 0 && detach.length === 0) {
        showTagsDialog.value = false
        return
    }

    savingTags.value = true
    try {
        const res = await fetchApi(`/api/admin/areas/${areaForTags.value.id}/tags`, {
            method: 'POST',
            data: { attach, detach }
        })
        if (res?.status === true) {
            showSnackbar('שיוך התגיות נשמר בהצלחה', 'success')
            showTagsDialog.value = false
        } else {
            showSnackbar(res?.message || 'שגיאה בשמירת שיוך התגיות', 'error')
        }
    } catch (err) {
        console.error('Error saving tag attachment:', err)
        showSnackbar('שגיאה בשמירת שיוך התגיות', 'error')
    } finally {
        savingTags.value = false
    }
}

onMounted(async () => {
    await fetchAreas()
})
</script>

<style scoped>
.my-categories-container {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
}

.my-categories-card {
    max-width: 1200px;
    width: 100%;
    padding: 0 40px;
    background: #ffffff;
    border-radius: 16px;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
}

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

.add-category-section {
    display: flex;
    justify-content: center;
    gap: 16px;
    margin-bottom: 32px;
    flex-wrap: wrap;
}

.add-category-btn,
.push-category-btn {
    min-width: 240px;
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0.3px;
    height: 48px;
    border-radius: 10px;
    font-size: 15px;
    transition: all 0.3s ease;
}

.add-category-btn {
    background: var(--main-gradient);
}

.section-title {
    font-size: 18px;
    font-weight: 600;
    color: #333;
    margin-bottom: 20px;
    padding-bottom: 10px;
    border-bottom: 2px solid #f0f0f0;
}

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

.action-btn:hover {
    background: rgba(76, 175, 80, 0.1);
}

.delete-btn:hover {
    background: rgba(244, 67, 54, 0.1);
    color: #f44336;
}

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

.no-categories {
    text-align: center;
    padding: 60px 20px;
}

.no-categories-text {
    font-size: 16px;
    color: #999;
    margin: 16px 0 24px;
}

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
    display: flex;
    align-items: center;
    justify-content: center;
    border: 2px solid transparent;
    transition: transform 0.2s ease;
}

.color-option:hover {
    transform: scale(1.1);
}

.color-option.selected {
    border-color: #333;
    transform: scale(1.1);
}

.icon-options {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(48px, 1fr));
    gap: 8px;
}

.icon-option {
    width: 48px;
    height: 48px;
    border-radius: 8px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 2px solid #e8eaf0;
    transition: all 0.2s ease;
    background: #f8f9fa;
}

.icon-option:hover {
    border-color: #2196F3;
    background: rgba(33, 150, 243, 0.05);
}

.icon-option.selected {
    border-color: #2196F3;
    background: rgba(33, 150, 243, 0.1);
}
</style>
