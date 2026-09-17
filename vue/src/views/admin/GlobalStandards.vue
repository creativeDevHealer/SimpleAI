<template>
    <div>
        <v-container class="standards-admin-container">
            <v-card class="standards-admin-card" elevation="0">
                <div class="card-content-wrapper">
                    <!-- Sidebar קטגוריות תקנים -->
                    <aside class="categories-sidebar">
                        <div class="sidebar-header">
                            <h3 class="sidebar-title">קטגוריות תקנים</h3>
                            <v-btn icon size="x-small" variant="text" color="primary"
                                @click="showAddCategoryDialog = true">
                                <v-icon>mdi-plus</v-icon>
                            </v-btn>
                        </div>

                        <div class="categories-list">
                            <v-chip v-for="cat in standardCategories" :key="cat.id" class="category-chip"
                                color="primary" variant="tonal" closable @click:close="deleteStandardCategory(cat.id)">
                                <v-icon start size="small">mdi-tag</v-icon>
                                {{ cat.name }} ({{ getCategoryStandardsCount(cat.uuid) }})
                            </v-chip>

                            <div v-if="standardCategories.length === 0" class="no-categories">
                                <v-icon size="40" color="grey-lighten-1">mdi-tag-off-outline</v-icon>
                                <p class="no-categories-text">אין קטגוריות</p>
                            </div>
                        </div>

                        <!-- הוספת קטגוריה -->
                        <div v-if="showAddCategoryForm" class="add-category-form">
                            <v-text-field v-model="newCategoryName" label="שם קטגוריה" variant="outlined"
                                density="compact" hide-details class="mb-2" @keyup.enter="addStandardCategory">
                            </v-text-field>
                            <div class="form-actions">
                                <v-btn size="small" variant="text" @click="cancelAddCategory">ביטול</v-btn>
                                <v-btn size="small" color="primary" @click="addStandardCategory"
                                    :loading="addingCategory">
                                    הוסף
                                </v-btn>
                            </div>
                        </div>
                    </aside>

                    <!-- תוכן ראשי -->
                    <div class="main-content">
                        <!-- כותרת העמוד -->
                        <div class="page-header">
                            <h1 class="page-title">ניהול תקנים</h1>
                            <p class="page-subtitle">נהל תקנים גלובליים, שייך לקטגוריות והעלה תמונות</p>
                        </div>

                        <!-- כפתורים וסינון -->
                        <div class="actions-section">
                            <v-select v-model="selectedCategoryFilter" :items="categoryFilterOptions" item-title="name"
                                item-value="uuid" label="סינון לפי קטגוריה" density="compact" clearable hide-details
                                variant="outlined" style="max-width: 250px;" class="ml-3" />
                            <BrandButton :gradient="true" size="large" @click="openCreateDialog" prepend-icon="mdi-plus"
                                class="add-standard-btn">
                                הוסף תקן חדש
                            </BrandButton>
                            <v-btn variant="flat" size="large" color="success" @click="pushStandards"
                                prepend-icon="mdi-broadcast" :loading="pushing" :disabled="standards.length === 0"
                                class="push-standard-btn">
                                דחוף עדכונים לכל המשתמשים
                            </v-btn>
                        </div>

                        <!-- רשימת התקנים -->
                        <div v-if="loading" class="loading-section">
                            <v-progress-circular indeterminate color="primary" size="48"></v-progress-circular>
                            <p class="loading-text">טוען...</p>
                        </div>

                        <div v-else-if="filteredStandards.length > 0" class="standards-section">
                            <h2 class="section-title">תקנים ({{ filteredStandards.length }})</h2>

                            <div class="standards-grid">
                                <v-card v-for="standard in filteredStandards" :key="standard.id" class="standard-card"
                                    elevation="0">
                                    <!-- Image -->
                                    <div class="standard-image-container" @click="openImagePreview(standard)">
                                        <v-img v-if="standard.standard_image"
                                            :src="getStandardImageUrl(standard.standard_image)" aspect-ratio="1" cover
                                            class="standard-image">
                                            <template #error>
                                                <div class="image-placeholder">
                                                    <v-icon size="32" color="grey-lighten-1">mdi-image-broken</v-icon>
                                                </div>
                                            </template>
                                        </v-img>
                                        <div v-else class="image-placeholder">
                                            <v-icon size="32" color="grey-lighten-1">mdi-image-outline</v-icon>
                                        </div>
                                        <div class="image-hover-overlay">
                                            <v-icon color="white" size="24">mdi-eye-outline</v-icon>
                                        </div>

                                        <!-- Status Badge -->
                                        <div v-if="!standard.is_active" class="status-badge">
                                            <v-icon size="12">mdi-circle</v-icon>
                                        </div>
                                    </div>

                                    <!-- Info -->
                                    <div class="standard-card-content" @click="openEditDialog(standard)">
                                        <div class="standard-name-section">
                                            <h3 class="standard-card-name">{{ standard.name }}</h3>
                                        </div>

                                        <p v-if="standard.description" class="standard-card-description">{{
                                            standard.description
                                        }}
                                        </p>

                                        <div class="standard-footer">
                                            <v-chip v-if="standard.category_name" size="small" color="primary"
                                                variant="tonal" class="category-tag" prepend-icon="mdi-tag-outline">
                                                {{ standard.category_name }}
                                            </v-chip>
                                            <div class="standard-actions">
                                                <v-btn icon size="x-small" variant="text" color="error"
                                                    @click.stop="openDeleteDialog(standard)">
                                                    <v-icon size="18">mdi-delete-outline</v-icon>
                                                </v-btn>
                                            </div>
                                        </div>
                                    </div>
                                </v-card>
                            </div>
                        </div>

                        <!-- הודעה כשאין תקנים -->
                        <div v-else class="no-standards">
                            <v-icon size="80" color="grey-lighten-1">mdi-book-open-page-variant-outline</v-icon>
                            <p class="no-standards-text">אין תקנים להצגה</p>
                        </div>
                    </div> <!-- סגירת main-content -->
                </div> <!-- סגירת card-content-wrapper -->
            </v-card>
        </v-container>

        <!-- Dialog להוספה/עריכת תקן -->
        <v-dialog v-model="showFormDialog" max-width="600" persistent>
            <v-card>
                <v-card-title class="dialog-title">
                    <v-icon :color="isEdit ? 'warning' : 'primary'" class="ml-2">
                        {{ isEdit ? "mdi-pencil" : "mdi-plus-circle" }}
                    </v-icon>
                    {{ isEdit ? "עריכת תקן" : "הוספת תקן חדש" }}
                </v-card-title>
                <v-card-text class="dialog-content">
                    <v-text-field v-model="form.name" label="שם התקן *" variant="outlined" density="comfortable"
                        class="mb-3">
                    </v-text-field>

                    <!-- <v-textarea v-model="form.description" label="תיאור (אופציונלי)" variant="outlined" rows="2"
                        class="mb-3">
                    </v-textarea> -->

                    <!-- Category Selection -->
                    <v-select v-model="form.category_uuid" :items="standardCategories" item-title="name"
                        item-value="uuid" label="קטגוריה *" variant="outlined" class="mb-3"
                        @update:model-value="(val) => console.log('Category selected:', val)" />

                    <!-- Image Upload -->
                    <div class="mb-4">
                        <label class="input-label">תמונת התקן *</label>

                        <!-- Current/Preview Image -->
                        <div v-if="imagePreviewUrl" class="image-upload-preview mb-3">
                            <v-img :src="imagePreviewUrl" max-height="200" contain class="rounded" />
                            <v-btn icon size="small" color="red" class="remove-image-btn" @click="removeImage">
                                <v-icon>mdi-close</v-icon>
                            </v-btn>
                        </div>

                        <!-- Upload Button -->
                        <v-file-input v-model="imageFile" accept="image/*" label="בחר תמונה" variant="outlined"
                            prepend-icon="mdi-camera" @update:model-value="onImageSelected" />
                    </div>

                    <v-switch v-model="form.is_active" label="תקן פעיל" color="primary" />
                </v-card-text>
                <v-card-actions>
                    <v-spacer></v-spacer>
                    <BrandButton variant="text" @click="closeDialog">ביטול</BrandButton>
                    <BrandButton :gradient="true" @click="saveStandard" :loading="saving"
                        :disabled="!form.name || !form.category_uuid || (!imagePreviewUrl && !isEdit)"
                        @mouseenter="console.log('Debug:', { name: form.name, category: form.category_uuid, image: imagePreviewUrl, isEdit })">
                        {{ isEdit ? "עדכן" : "הוסף" }}
                    </BrandButton>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Dialog למחיקת תקן -->
        <v-dialog v-model="showDeleteDialog" max-width="500">
            <v-card>
                <v-card-title class="dialog-title">
                    <v-icon color="error" class="ml-2">mdi-alert</v-icon>
                    מחיקת תקן
                </v-card-title>
                <v-card-text class="dialog-text">
                    האם אתה בטוח שברצונך למחוק את התקן?
                    <br /><br />
                    <strong>"{{ standardToDelete?.name }}"</strong>
                </v-card-text>
                <v-card-actions>
                    <v-spacer></v-spacer>
                    <BrandButton variant="text" @click="showDeleteDialog = false">ביטול</BrandButton>
                    <BrandButton color="error" variant="elevated" @click="deleteStandard" :loading="deleting">מחק
                    </BrandButton>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Image Preview Dialog -->
        <v-dialog v-model="showImagePreviewDialog" max-width="800">
            <v-card>
                <v-card-title class="d-flex justify-space-between align-center">
                    <span>{{ previewStandard?.name }}</span>
                    <v-btn icon variant="text" @click="showImagePreviewDialog = false">
                        <v-icon>mdi-close</v-icon>
                    </v-btn>
                </v-card-title>
                <v-card-text class="pa-0">
                    <v-img :src="getStandardImageUrl(previewStandard?.standard_image)" max-height="600" contain />
                </v-card-text>
            </v-card>
        </v-dialog>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { fetchApi } from '@/plugins/axios'
import { useSnackbar } from '@/composables/useSnackbar'
import { getImgUrl } from '@/utils/urlHelper'

const { showSnackbar } = useSnackbar()

// State
const loading = ref(false)
const saving = ref(false)
const deleting = ref(false)
const pushing = ref(false)
const standards = ref([])
const selectedCategoryFilter = ref(null)

// Standard Categories State
const standardCategories = ref([])
const showAddCategoryDialog = ref(false)
const showAddCategoryForm = ref(false)
const newCategoryName = ref('')
const addingCategory = ref(false)

// Form state
const showFormDialog = ref(false)
const showDeleteDialog = ref(false)
const showImagePreviewDialog = ref(false)
const isEdit = ref(false)
const standardToDelete = ref(null)
const editingStandard = ref(null)
const previewStandard = ref(null)
const imageFile = ref(null)
const imagePreviewUrl = ref(null)

const form = ref({
    name: '',
    description: '',
    category_uuid: null,
    is_active: true
})

// Watch for add category dialog
watch(showAddCategoryDialog, (val) => {
    if (val) {
        showAddCategoryForm.value = true
    }
})

// Computed
const categoryFilterOptions = computed(() => {
    // יצירת רשימת קטגוריות ייחודיות מהתקנים
    const uniqueCategories = []
    const categoryMap = new Map()

    standards.value.forEach(std => {
        if (std.category_uuid && std.category_name && !categoryMap.has(std.category_uuid)) {
            categoryMap.set(std.category_uuid, {
                uuid: std.category_uuid,
                name: std.category_name
            })
        }
    })

    return [{ uuid: null, name: 'הכל' }, ...Array.from(categoryMap.values())]
})

const parentStandardsOptions = computed(() => {
    // Don't show the current standard as a parent option when editing
    return standards.value.filter(s => s.uuid !== editingStandard.value?.uuid)
})

const filteredStandards = computed(() => {
    if (!selectedCategoryFilter.value) {
        return standards.value
    }
    return standards.value.filter(s => s.category_uuid === selectedCategoryFilter.value)
})

const getCategoryStandardsCount = (categoryUuid) => {
    return standards.value.filter(s => s.category_uuid === categoryUuid).length
}

// Methods
const fetchStandards = async () => {
    loading.value = true
    try {
        const res = await fetchApi('/api/admin/standards', { method: 'GET' })
        if (res?.status === true) {
            standards.value = res.data.map(std => ({
                ...std,
                is_active: std.is_active === 1 || std.is_active === '1' || std.is_active === true
            }))
        } else {
            showSnackbar('שגיאה בטעינת התקנים', 'error')
        }
    } catch (err) {
        console.error('Failed to fetch standards:', err)
        showSnackbar('שגיאה בטעינת התקנים', 'error')
    } finally {
        loading.value = false
    }
}

const getStandardImageUrl = (imagePath) => {
    if (!imagePath) return ''
    return getImgUrl(imagePath)
}

const openImagePreview = (standard) => {
    if (standard.standard_image) {
        previewStandard.value = standard
        showImagePreviewDialog.value = true
    }
}

const onImageSelected = (files) => {
    console.log('onImageSelected called:', files)
    if (!files || (Array.isArray(files) && files.length === 0)) {
        imagePreviewUrl.value = null
        return
    }

    // v-file-input מחזיר מערך של קבצים
    const file = Array.isArray(files) ? files[0] : files
    console.log('File selected:', file)

    if (file && file instanceof File) {
        const reader = new FileReader()
        reader.onload = (e) => {
            imagePreviewUrl.value = e.target.result
            console.log('Image preview URL set successfully')
        }
        reader.onerror = (error) => {
            console.error('Error reading file:', error)
            showSnackbar('שגיאה בקריאת הקובץ', 'error')
        }
        reader.readAsDataURL(file)
    }
}

const removeImage = () => {
    imageFile.value = null
    imagePreviewUrl.value = null
}

const openCreateDialog = () => {
    isEdit.value = false
    editingStandard.value = null
    form.value = {
        name: '',
        description: '',
        category_uuid: null,
        is_active: true
    }
    imageFile.value = null
    imagePreviewUrl.value = null
    showFormDialog.value = true
}

const openEditDialog = (standard) => {
    isEdit.value = true
    editingStandard.value = standard
    form.value = {
        name: standard.name,
        description: standard.description || '',
        category_uuid: standard.category_uuid || null,
        is_active: standard.is_active
    }
    imageFile.value = null
    imagePreviewUrl.value = standard.standard_image ? getStandardImageUrl(standard.standard_image) : null
    showFormDialog.value = true
}

const closeDialog = () => {
    showFormDialog.value = false
    isEdit.value = false
    editingStandard.value = null
    form.value = {
        name: '',
        description: '',
        category_uuid: null,
        is_active: true
    }
    imageFile.value = null
    imagePreviewUrl.value = null
}

const saveStandard = async () => {
    if (!form.value.name) return
    if (!isEdit.value && !imageFile.value) {
        showSnackbar('נא להעלות תמונה לתקן', 'error')
        return
    }

    saving.value = true
    try {
        const formData = new FormData()
        formData.append('name', form.value.name)
        formData.append('description', form.value.description || '')
        formData.append('category_uuid', form.value.category_uuid || '')
        formData.append('is_active', form.value.is_active ? '1' : '0')

        if (imageFile.value) {
            const file = Array.isArray(imageFile.value) ? imageFile.value[0] : imageFile.value
            formData.append('standard_image', file)
        }

        let res
        if (isEdit.value && editingStandard.value) {
            res = await fetchApi(`/api/admin/standards/${editingStandard.value.id}`, {
                method: 'POST',
                data: formData,
                headers: {
                    'Content-Type': 'multipart/form-data'
                }
            })
        } else {
            res = await fetchApi('/api/admin/standards', {
                method: 'POST',
                data: formData,
                headers: {
                    'Content-Type': 'multipart/form-data'
                }
            })
        }

        if (res?.status === true) {
            showSnackbar(isEdit.value ? 'התקן עודכן בהצלחה' : 'התקן נוסף בהצלחה', 'success')
            closeDialog()
            await fetchStandards()
        } else {
            showSnackbar(res?.message || 'שגיאה בשמירת התקן', 'error')
        }
    } catch (err) {
        console.error('Error saving standard:', err)
        showSnackbar('שגיאה בשמירת התקן', 'error')
    } finally {
        saving.value = false
    }
}

const openDeleteDialog = (standard) => {
    standardToDelete.value = standard
    showDeleteDialog.value = true
}

const deleteStandard = async () => {
    if (!standardToDelete.value) return

    deleting.value = true
    try {
        const res = await fetchApi(`/api/admin/standards/${standardToDelete.value.id}`, {
            method: 'DELETE'
        })

        if (res?.status === true) {
            showSnackbar('התקן נמחק בהצלחה', 'success')
            showDeleteDialog.value = false
            await fetchStandards()
        } else {
            showSnackbar(res?.message || 'שגיאה במחיקת התקן', 'error')
        }
    } catch (err) {
        console.error('Error deleting standard:', err)
        showSnackbar('שגיאה במחיקת התקן', 'error')
    } finally {
        deleting.value = false
        standardToDelete.value = null
    }
}

// Standard Categories Methods
const fetchStandardCategories = async () => {
    try {
        const res = await fetchApi('/api/admin/standard-categories', { method: 'GET' })
        if (res?.status === true) {
            standardCategories.value = res.data
        }
    } catch (err) {
        console.error('Failed to fetch standard categories:', err)
    }
}

const addStandardCategory = async () => {
    if (!newCategoryName.value.trim()) return

    addingCategory.value = true
    try {
        const res = await fetchApi('/api/admin/standard-categories', {
            method: 'POST',
            data: { name: newCategoryName.value }
        })

        if (res?.status === true) {
            showSnackbar('קטגוריה נוספה בהצלחה', 'success')
            await fetchStandardCategories()
            newCategoryName.value = ''
            showAddCategoryForm.value = false
            showAddCategoryDialog.value = false
        } else {
            showSnackbar(res?.message || 'שגיאה בהוספת הקטגוריה', 'error')
        }
    } catch (err) {
        console.error('Error adding standard category:', err)
        showSnackbar('שגיאה בהוספת הקטגוריה', 'error')
    } finally {
        addingCategory.value = false
    }
}

const cancelAddCategory = () => {
    newCategoryName.value = ''
    showAddCategoryForm.value = false
    showAddCategoryDialog.value = false
}

const deleteStandardCategory = async (id) => {
    if (!confirm('האם אתה בטוח שברצונך למחוק קטגוריה זו?')) return

    try {
        const res = await fetchApi(`/api/admin/standard-categories/${id}`, {
            method: 'DELETE'
        })

        if (res?.status === true) {
            showSnackbar('קטגוריה נמחקה בהצלחה', 'success')
            await fetchStandardCategories()
        } else {
            showSnackbar(res?.message || 'שגיאה במחיקת הקטגוריה', 'error')
        }
    } catch (err) {
        console.error('Error deleting standard category:', err)
        showSnackbar('שגיאה במחיקת הקטגוריה', 'error')
    }
}

// Push standards + categories to all connected clients via WebSocket
const pushStandards = async () => {
    pushing.value = true
    try {
        const res = await fetchApi('/api/admin/standards/push', { method: 'POST' })
        if (res?.status === true) {
            showSnackbar(`תקנים נשלחו ל-${res.data?.clients_notified ?? '?'} משתמשים מחוברים`, 'success')
        } else {
            showSnackbar(res?.message || 'שגיאה בשליחת העדכון', 'error')
        }
    } catch (err) {
        console.error('Error pushing standards:', err)
        showSnackbar('שגיאה בשליחת העדכון', 'error')
    } finally {
        pushing.value = false
    }
}

// Lifecycle
onMounted(async () => {
    await Promise.all([fetchStandards(), fetchStandardCategories()])
})
</script>

<style scoped>
/* Card Content Wrapper */
.card-content-wrapper {
    display: flex;
    flex-direction: row-reverse;
    gap: 0;
    min-height: 500px;
}

/* Categories Sidebar */
.categories-sidebar {
    width: 280px;
    flex-shrink: 0;
    margin-top: 33px;
    padding: 24px 20px;
    border-right: 2px solid #e8eaf0;
    display: flex;
    flex-direction: column;
    gap: 16px;
    background: #ffffff;
}

.sidebar-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-bottom: 16px;
    border-bottom: 2px solid #e8eaf0;
}

.sidebar-title {
    font-size: 16px;
    font-weight: 600;
    color: #333;
    margin: 0;
}

.categories-list {
    display: flex;
    flex-direction: column;
    gap: 8px;
    flex: 1;
    overflow-y: auto;
}

.category-chip {
    width: 100%;
    justify-content: space-between;
    height: auto;
    min-height: 36px;
    padding: 8px 12px;
    background: #ffffff !important;
    color: #333 !important;
    font-weight: 500;
    cursor: default;
    border: 1px solid #e8eaf0;
}

.no-categories {
    text-align: center;
    padding: 40px 20px;
    color: #999;
}

.no-categories-text {
    font-size: 14px;
    margin-top: 8px;
}

.add-category-form {
    background: #f5f5f5;
    padding: 16px;
    border-radius: 8px;
    border: 1px solid #e8eaf0;
}

.form-actions {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
}

/* Main Content */
.main-content {
    flex: 1;
    padding: 24px 40px;
}

.standards-admin-card {
    background: #ffffff;
    border-radius: 16px;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
    overflow: hidden;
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

/* Actions Section */
.actions-section {
    display: flex;
    flex-direction: row-reverse;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 32px;
    flex-wrap: wrap;
    gap: 16px;
}

.add-standard-btn {
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0.3px;
    height: 48px;
    border-radius: 10px;
    font-size: 15px;
    transition: all 0.3s ease;
    background: var(--main-gradient);
}

.add-standard-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(76, 175, 80, 0.4);
}

.push-standard-btn {
    min-width: 280px;
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0.3px;
    height: 48px;
    border-radius: 10px;
    font-size: 15px;
    transition: all 0.3s ease;
}

.push-standard-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(76, 175, 80, 0.4);
}

/* Standards Section */
.standards-section {
    margin-top: 24px;
}

.section-title {
    font-size: 18px;
    font-weight: 600;
    color: #333;
    margin-bottom: 20px;
    padding-bottom: 10px;
    border-bottom: 2px solid #f0f0f0;
    text-align: right;
}

/* Standards Grid */
.standards-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 16px;
}

.standard-card {
    background: #ffffff;
    border-radius: 10px;
    overflow: hidden;
    transition: all 0.2s ease;
    border: 2px solid #e8e8e8;
}

.standard-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(0, 0, 0, 0.1);

}

/* Image Container */
.standard-image-container {
    position: relative;
    width: 100%;
    height: 140px;
    overflow: hidden;
    cursor: pointer;
    background: #fafafa;
}

.standard-image {
    width: 100%;
    height: 100%;
}

.image-placeholder {
    width: 100%;
    height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f5f5f5;
}

.image-hover-overlay {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.4);
    display: flex;
    align-items: center;
    justify-content: center;
    opacity: 0;
    transition: opacity 0.2s ease;
}

.standard-image-container:hover .image-hover-overlay {
    opacity: 1;
}

.status-badge {
    position: absolute;
    top: 8px;
    right: 8px;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #f44336;
    box-shadow: 0 0 0 2px white;
}

/* Card Content */
.standard-card-content {
    display: flex;
    flex-direction: column;
    height: 100%;
    cursor: pointer;
}

.standard-name-section {
    padding: 12px 12px 8px 12px;
    background: #f9f9f9;
    border-bottom: 1px solid #e8e8e8;
}

.standard-card-name {
    font-size: 16px;
    font-weight: 600;
    color: #212121;
    margin: 0;
    line-height: 1.4;
    min-height: 20px;
    display: flex;
    align-items: center;
}

.standard-card-description {
    font-size: 12px;
    color: #666;
    margin: 0;
    padding: 10px 12px;
    line-height: 1.5;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    background: #ffffff;
    flex: 1;
}

.standard-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 10px;
    background: #f9f9f9;
    border-top: 1px solid #e8e8e8;
    gap: 8px;
}

.category-tag {
    font-size: 11px;
    height: 24px;
    padding: 0 10px;
    font-weight: 500;
    flex: 1;
}

/* Actions */
.standard-actions {
    display: flex;
    gap: 4px;
    flex-shrink: 0;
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

/* No Standards */
.no-standards {
    text-align: center;
    padding: 60px 20px;
}

.no-standards-text {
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

/* Image Upload */
.image-upload-preview {
    position: relative;
    border-radius: 8px;
    overflow: hidden;
    border: 2px solid #e8eaf0;
}

.remove-image-btn {
    position: absolute;
    top: 8px;
    right: 8px;
}

/* Responsive */
@media (max-width: 1024px) {
    .card-content-wrapper {
        flex-direction: column;
    }

    .categories-sidebar {
        width: 100%;
        max-height: 300px;
        border-left: none;
        border-bottom: 2px solid #e8eaf0;
    }

    .categories-list {
        flex-direction: row;
        flex-wrap: wrap;
        overflow-x: auto;
    }

    .category-chip {
        width: auto;
        min-width: 120px;
    }

    .main-content {
        padding: 24px 20px;
    }
}

@media (max-width: 768px) {
    .main-content {
        padding: 20px 16px;
    }

    .page-title {
        font-size: 24px;
    }

    .standards-grid {
        grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
        gap: 12px;
    }

    .actions-section {
        flex-direction: column;
        align-items: stretch;
    }

    .categories-sidebar {
        padding: 16px;
    }

    .sidebar-title {
        font-size: 16px;
    }
}
</style>
