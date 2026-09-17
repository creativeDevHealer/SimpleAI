<template>
    <v-container class="tags-container">
        <v-card class="tags-card" elevation="0">
            <!-- כותרת העמוד -->
            <div class="page-header">
                <h1 class="page-title">תגיות</h1>
                <p class="page-subtitle">נהל את התגיות של המערכת - תגיות מאפשרות מילוי מהיר של פרטי תקלה</p>
            </div>

            <!-- כפתור הוספת תגית חדשה -->
            <div class="add-tag-section">
                <v-btn variant="flat" size="large" color="primary" @click="openCreateDialog" prepend-icon="mdi-plus"
                    class="add-tag-btn">
                    הוסף תגית חדשה
                </v-btn>
                <v-btn variant="flat" size="large" color="success" @click="pushTags" prepend-icon="mdi-broadcast"
                    :loading="pushing" :disabled="tags.length === 0" class="push-tag-btn">
                    דחוף עדכונים לכל המשתמשים
                </v-btn>
            </div>

            <!-- חיפוש -->
            <div class="search-section">
                <v-text-field v-model="search" prepend-inner-icon="mdi-magnify" label="חיפוש תגית" variant="outlined"
                    density="comfortable" hide-details clearable class="search-field"></v-text-field>
            </div>

            <!-- טבלת תגיות -->
            <div class="table-section">
                <h2 class="section-title">רשימת תגיות ({{ filteredTags.length }})</h2>

                <v-data-table :headers="headers" :items="filteredTags" :loading="loading" :items-per-page="30"
                    class="tags-table">
                    <!-- Name column -->
                    <template v-slot:item.name="{ item }">
                        <div class="font-weight-medium">{{ item.name }}</div>
                    </template>

                    <!-- Issue Name column -->
                    <template v-slot:item.issue_name="{ item }">
                        <div class="text-truncate" style="max-width: 200px">
                            {{ item.issue_name || '-' }}
                        </div>
                    </template>

                    <!-- Category column -->
                    <template v-slot:item.category_name="{ item }">
                        <v-chip v-if="item.category_name" size="small" variant="tonal" color="primary">
                            {{ item.category_name }}
                        </v-chip>
                        <span v-else class="text-grey">כל הקטגוריות</span>
                    </template>

                    <!-- Area column -->
                    <template v-slot:item.area_name="{ item }">
                        <template v-if="item.area_name">
                            <v-chip v-for="aName in item.area_name.split(',')" :key="aName" size="small" variant="tonal"
                                color="secondary" class="mr-1">
                                {{ aName.trim() }}
                            </v-chip>
                        </template>
                        <span v-else class="text-grey">כל האזורים</span>
                    </template>

                    <!-- Defect column -->
                    <template v-slot:item.defect_text="{ item }">
                        <div class="text-truncate" style="max-width: 200px">
                            {{ item.defect_text || '-' }}
                        </div>
                    </template>

                    <!-- Recommendation column -->
                    <template v-slot:item.recommendation_text="{ item }">
                        <div class="text-truncate" style="max-width: 200px">
                            {{ item.recommendation_text || '-' }}
                        </div>
                    </template>

                    <!-- Custom Standard column -->
                    <template v-slot:item.custom_standard_text="{ item }">
                        <div class="text-truncate" style="max-width: 200px">
                            {{ item.custom_standard_text || '-' }}
                        </div>
                    </template>

                    <!-- Status column -->
                    <template v-slot:item.is_active="{ item }">
                        <v-chip :color="item.is_active == 1 ? 'success' : 'error'" size="small" variant="flat">
                            {{ item.is_active == 1 ? 'פעיל' : 'לא פעיל' }}
                        </v-chip>
                    </template>

                    <!-- Deleted column -->
                    <template v-slot:item.deleted_at="{ item }">
                        <v-chip v-if="item.deleted_at" color="error" size="small" variant="flat">
                            נמחק
                        </v-chip>
                        <span v-else>-</span>
                    </template>

                    <!-- Actions column -->
                    <template v-slot:item.actions="{ item }">
                        <div class="d-flex gap-2">
                            <v-btn v-if="!item.deleted_at" icon="mdi-pencil" size="small" variant="text" color="primary"
                                @click="openEditDialog(item)"></v-btn>
                            <v-btn v-if="!item.deleted_at" icon="mdi-delete" size="small" variant="text" color="error"
                                @click="confirmDelete(item)"></v-btn>
                            <v-btn v-else icon="mdi-restore" size="small" variant="text" color="success"
                                @click="restoreTag(item)"></v-btn>
                        </div>
                    </template>
                </v-data-table>
            </div>
        </v-card>

        <!-- Create/Edit Dialog -->
        <v-dialog v-model="dialog" max-width="700">
            <v-card>
                <v-card-title class="dialog-title">
                    <v-icon :color="editMode ? 'warning' : 'primary'" class="ml-2">
                        {{ editMode ? "mdi-pencil" : "mdi-plus-circle" }}
                    </v-icon>
                    {{ editMode ? 'עריכת תגית' : 'הוספת תגית חדשה' }}
                </v-card-title>

                <v-card-text class="dialog-content">
                    <v-form ref="formRef">
                        <!-- Tag Name -->
                        <v-text-field v-model="formData.name" label="שם התגית *" variant="outlined"
                            density="comfortable" hide-details class="mb-4"
                            :rules="[v => !!v || 'שדה חובה']"></v-text-field>

                        <!-- Issue Name -->
                        <v-text-field v-model="formData.issue_name" label="שם תקלה (אופציונלי)" variant="outlined"
                            density="comfortable" hide-details class="mb-4"></v-text-field>

                        <!-- Category Selection -->
                        <v-select v-model="formData.category_name" :items="categoryOptions" label="קטגוריה (אופציונלי)"
                            variant="outlined" density="comfortable" hide-details clearable class="mb-4"></v-select>

                        <!-- All Areas Checkbox -->
                        <v-checkbox v-model="formData.all_areas" label="שייך לכל האזורים" color="primary" hide-details
                            class="mb-2"></v-checkbox>

                        <!-- Area Selection -->
                        <v-select v-if="!formData.all_areas" v-model="formData.area_names" :items="areaOptions"
                            label="אזורים (אופציונלי)" variant="outlined" density="comfortable" hide-details multiple
                            chips clearable class="mb-4"></v-select>

                        <!-- Defect Text -->
                        <v-textarea v-model="formData.defect_text" label="הליקוי" variant="outlined"
                            density="comfortable" hide-details rows="3" class="mb-4"></v-textarea>

                        <!-- Recommendation Text -->
                        <v-textarea v-model="formData.recommendation_text" label="המלצה" variant="outlined"
                            density="comfortable" hide-details rows="3" class="mb-4"></v-textarea>

                        <!-- Custom Standard Text -->
                        <v-textarea v-model="formData.custom_standard_text" label="תקן בכתיבה עצמאית" variant="outlined"
                            density="comfortable" hide-details rows="3" class="mb-4"></v-textarea>

                        <!-- Active Status -->
                        <v-switch v-model="formData.is_active" label="פעיל" color="primary" hide-details
                            class="mb-2"></v-switch>
                    </v-form>
                </v-card-text>

                <v-card-actions>
                    <v-spacer></v-spacer>
                    <v-btn variant="text" @click="closeDialog">ביטול</v-btn>
                    <v-btn color="primary" variant="elevated" @click="saveTag" :loading="saving"
                        :disabled="!formData.name">
                        {{ editMode ? 'עדכן' : 'הוסף' }}
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Delete Confirmation Dialog -->
        <v-dialog v-model="deleteDialog" max-width="500">
            <v-card>
                <v-card-title class="dialog-title">
                    <v-icon color="error" class="ml-2">mdi-alert</v-icon>
                    מחיקת תגית
                </v-card-title>

                <v-card-text class="dialog-text">
                    האם אתה בטוח שברצונך למחוק את התגית?
                    <br /><br />
                    <strong>"{{ tagToDelete?.name }}"</strong>
                    <br /><br />
                    פעולה זו תסיר את התגית מרשימת הבחירה של המשתמשים.
                </v-card-text>

                <v-card-actions>
                    <v-spacer></v-spacer>
                    <v-btn variant="text" @click="deleteDialog = false">ביטול</v-btn>
                    <v-btn color="error" variant="elevated" @click="deleteTag" :loading="saving">מחק</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </v-container>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { fetchApi } from '@/plugins/axios'

const { showSnackbar } = useSnackbar()

// State
const tags = ref([])
const loading = ref(false)
const pushing = ref(false)
const search = ref('')
const dialog = ref(false)
const deleteDialog = ref(false)
const editMode = ref(false)
const saving = ref(false)
const formRef = ref(null)
const tagToDelete = ref(null)
const categories = ref([])

// Form Data
const formData = ref({
    name: '',
    issue_name: '',
    category_name: '',
    area_names: [],
    all_areas: false,
    defect_text: '',
    recommendation_text: '',
    custom_standard_text: '',
    is_active: true
})

// Table Headers
const headers = [
    { title: 'שם התגית', key: 'name', align: 'start' },
    { title: 'שם תקלה', key: 'issue_name', align: 'start' },
    { title: 'קטגוריה', key: 'category_name', align: 'start' },
    { title: 'אזור', key: 'area_name', align: 'start' },
    { title: 'הליקוי', key: 'defect_text', align: 'start' },
    { title: 'המלצה', key: 'recommendation_text', align: 'start' },
    { title: 'תקן', key: 'custom_standard_text', align: 'start' },
    { title: 'סטטוס', key: 'is_active', align: 'center' },
    { title: 'נמחק', key: 'deleted_at', align: 'center' },
    { title: 'פעולות', key: 'actions', align: 'center', sortable: false }
]

// Category Options
const categoryOptions = computed(() => {
    return categories.value.map(cat => cat.name)
})

// Area Options
const areas = ref([])
const areaOptions = computed(() => {
    return areas.value.map(a => a.name)
})

// Computed
const filteredTags = computed(() => {
    if (!search.value) return tags.value

    const query = search.value.toLowerCase()
    return tags.value.filter(tag =>
        tag.name.toLowerCase().includes(query) ||
        tag.issue_name?.toLowerCase().includes(query) ||
        tag.category_name?.toLowerCase().includes(query) ||
        tag.area_name?.toLowerCase().includes(query) ||
        tag.defect_text?.toLowerCase().includes(query) ||
        tag.recommendation_text?.toLowerCase().includes(query) ||
        tag.custom_standard_text?.toLowerCase().includes(query)
    )
})

// Methods
const fetchCategories = async () => {
    try {
        const response = await fetchApi('api/admin/categories')
        if (response.status) {
            categories.value = response.data || []
        }
    } catch (error) {
        console.error('Error fetching categories:', error)
    }
}

const fetchAreas = async () => {
    try {
        const response = await fetchApi('api/admin/areas')
        if (response.status) {
            areas.value = response.data || []
        }
    } catch (error) {
        console.error('Error fetching areas:', error)
    }
}

const fetchTags = async () => {
    loading.value = true
    try {
        const response = await fetchApi('api/admin/tags/all')
        if (response.status) {
            tags.value = response.data || []
        } else {
            showSnackbar('שגיאה בטעינת תגיות', 'error')
        }
    } catch (error) {
        console.error('Error fetching tags:', error)
        showSnackbar('שגיאה בטעינת תגיות', 'error')
    } finally {
        loading.value = false
    }
}

const openCreateDialog = () => {
    editMode.value = false
    formData.value = {
        name: '',
        issue_name: '',
        category_name: '',
        area_names: [],
        all_areas: false,
        defect_text: '',
        recommendation_text: '',
        custom_standard_text: '',
        is_active: true
    }
    dialog.value = true
}

const openEditDialog = (tag) => {
    editMode.value = true
    formData.value = {
        id: tag.id,
        name: tag.name,
        issue_name: tag.issue_name || '',
        category_name: tag.category_name || '',
        area_names: tag.area_name ? tag.area_name.split(',').map(s => s.trim()) : [],
        all_areas: !tag.area_name,
        defect_text: tag.defect_text || '',
        recommendation_text: tag.recommendation_text || '',
        custom_standard_text: tag.custom_standard_text || '',
        is_active: tag.is_active == 1 || tag.is_active === true
    }
    dialog.value = true
}

const closeDialog = () => {
    dialog.value = false
    formData.value = {
        name: '',
        issue_name: '',
        category_name: '',
        area_names: [],
        all_areas: false,
        defect_text: '',
        recommendation_text: '',
        custom_standard_text: '',
        is_active: true
    }
}

const saveTag = async () => {
    // Validate form
    const { valid } = await formRef.value.validate()
    if (!valid) {
        showSnackbar('יש למלא את כל השדות החובה', 'error')
        return
    }

    saving.value = true
    try {
        const endpoint = editMode.value
            ? `api/admin/tags/${formData.value.id}`
            : 'api/admin/tags'

        const method = editMode.value ? 'PUT' : 'POST'

        const response = await fetchApi(endpoint, {
            method,
            data: {
                name: formData.value.name,
                issue_name: formData.value.issue_name || null,
                category_name: formData.value.category_name || null,
                area_name: formData.value.all_areas ? null : (formData.value.area_names.length > 0 ? formData.value.area_names.join(',') : null),
                defect_text: formData.value.defect_text,
                recommendation_text: formData.value.recommendation_text,
                custom_standard_text: formData.value.custom_standard_text,
                is_active: formData.value.is_active ? 1 : 0
            }
        })

        if (response.status) {
            showSnackbar(
                editMode.value ? 'תגית עודכנה בהצלחה' : 'תגית נוצרה בהצלחה',
                'success'
            )
            closeDialog()
            await fetchTags()
        } else {
            showSnackbar(response.message || 'שגיאה בשמירת תגית', 'error')
        }
    } catch (error) {
        console.error('Error saving tag:', error)
        showSnackbar('שגיאה בשמירת תגית', 'error')
    } finally {
        saving.value = false
    }
}

const confirmDelete = (tag) => {
    tagToDelete.value = tag
    deleteDialog.value = true
}

const deleteTag = async () => {
    if (!tagToDelete.value) return

    saving.value = true
    try {
        const response = await fetchApi(`api/admin/tags/${tagToDelete.value.id}`, {
            method: 'DELETE'
        })

        if (response.status) {
            showSnackbar('תגית נמחקה בהצלחה', 'success')
            deleteDialog.value = false
            tagToDelete.value = null
            await fetchTags()
        } else {
            showSnackbar(response.message || 'שגיאה במחיקת תגית', 'error')
        }
    } catch (error) {
        console.error('Error deleting tag:', error)
        showSnackbar('שגיאה במחיקת תגית', 'error')
    } finally {
        saving.value = false
    }
}

const restoreTag = async (tag) => {
    saving.value = true
    try {
        const response = await fetchApi(`api/admin/tags/${tag.id}/restore`, {
            method: 'POST'
        })

        if (response.status) {
            showSnackbar('תגית שוחזרה בהצלחה', 'success')
            await fetchTags()
        } else {
            showSnackbar(response.message || 'שגיאה בשחזור תגית', 'error')
        }
    } catch (error) {
        console.error('Error restoring tag:', error)
        showSnackbar('שגיאה בשחזור תגית', 'error')
    } finally {
        saving.value = false
    }
}

// Push tags to all connected clients via WebSocket
const pushTags = async () => {
    pushing.value = true
    try {
        const res = await fetchApi('api/admin/tags/push', { method: 'POST' })
        if (res?.status === true) {
            showSnackbar(`תגיות נשלחו ל-${res.data?.clients_notified ?? '?'} משתמשים מחוברים`, 'success')
        } else {
            showSnackbar(res?.message || 'שגיאה בשליחת העדכון', 'error')
        }
    } catch (err) {
        console.error('Error pushing tags:', err)
        showSnackbar('שגיאה בשליחת העדכון', 'error')
    } finally {
        pushing.value = false
    }
}

// Lifecycle
onMounted(() => {
    fetchCategories()
    fetchAreas()
    fetchTags()
})
</script>

<style scoped>
/* Container */
.tags-container {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
}

.tags-card {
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

/* Add Tag Section */
.add-tag-section {
    display: flex;
    justify-content: center;
    gap: 16px;
    margin-bottom: 32px;
    flex-wrap: wrap;
}

.add-tag-btn {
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

.add-tag-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(76, 175, 80, 0.4);
}

.push-tag-btn {
    min-width: 280px;
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0.3px;
    height: 48px;
    border-radius: 10px;
    font-size: 15px;
    transition: all 0.3s ease;
}

.push-tag-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(76, 175, 80, 0.4);
}

/* Search Section */
.search-section {
    margin-bottom: 24px;
}

.search-field {
    max-width: 500px;
    margin: 0 auto;
}

/* Table Section */
.table-section {
    margin-bottom: 32px;
}

.section-title {
    font-size: 18px;
    font-weight: 600;
    color: #333;
    margin-bottom: 20px;
    padding-bottom: 10px;
    border-bottom: 2px solid #f0f0f0;
}

/* Table Styling */
.tags-table {
    border: 2px solid #e8eaf0;
    border-radius: 12px;
    overflow: hidden;
}

:deep(.v-data-table) {
    border-radius: 12px;
}

:deep(.v-data-table__th) {
    font-weight: 600;
    background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
    color: #333;
    font-size: 14px;
    border-bottom: 2px solid #e8eaf0;
}

:deep(.v-data-table__td) {
    border-bottom: 1px solid #f0f0f0;
}

:deep(.v-data-table tbody tr:hover) {
    background-color: rgba(76, 175, 80, 0.05) !important;
}

.text-truncate {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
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

/* Responsive */
@media (max-width: 600px) {
    .tags-card {
        padding: 32px 20px;
    }

    .page-title {
        font-size: 24px;
    }

    .search-field {
        max-width: 100%;
    }
}
</style>
