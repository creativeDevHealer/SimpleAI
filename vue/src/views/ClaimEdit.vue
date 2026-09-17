<template>
    <v-container class="claim-edit-container">
        <v-form @submit.prevent="save">
            <v-card class="claim-edit-card" elevation="0">
                <!-- כותרת -->
                <div class="page-header">
                    <h1 class="page-title">
                        {{ $t('responseReport.claim.title', { number: claimDisplayNumber }) }}
                    </h1>
                </div>

                <!-- טעינה -->
                <div v-if="isLoading" class="loading-section">
                    <v-progress-circular indeterminate color="primary" size="48" />
                </div>

                <template v-else-if="claim">
                    <!-- תוכן הטענה -->
                    <div class="form-section">
                        <label class="form-label">{{ $t('responseReport.claim.claimContent') }}</label>
                        <!-- טקסט - ניתן לעריכה -->
                        <v-textarea v-if="claim.type === 'text'" v-model="form.content_text" rows="4" variant="outlined"
                            hide-details class="custom-field" />
                        <!-- תמונה - קריאה בלבד -->
                        <div v-else-if="claim.type === 'image' && claim.content_image_path" class="claim-content-card">
                            <img :src="getImgUrl(claim.content_image_path)" alt="" class="claim-image-content" />
                        </div>
                    </div>

                    <!-- התייחסות -->
                    <div class="form-section">
                        <label class="form-label">{{ $t('responseReport.claim.response') }}</label>
                        <v-textarea v-model="form.response_text" rows="4" variant="outlined"
                            :placeholder="$t('responseReport.claim.responsePlaceholder')" persistent-placeholder
                            hide-details class="custom-field" />
                    </div>

                    <!-- מיקום -->
                    <div class="form-section">
                        <label class="form-label">{{ $t('responseReport.claim.location', 'מיקום') }}</label>
                        <v-text-field v-model="form.location" variant="outlined"
                            :placeholder="$t('responseReport.claim.locationPlaceholder', 'תיאור מיקום (אופציונלי)')"
                            persistent-placeholder hide-details class="custom-field" />
                    </div>

                    <!-- תמונות תגובה (לפני תקנים, כמו בעמוד תקלה) -->
                    <div class="form-section">
                        <label class="form-label">{{ $t('issue.add.images', 'תמונה להמחשה') }}</label>
                        <div class="images-upload">
                            <!-- תמונות קיימות -->
                            <div v-for="(image, index) in images" :key="image.uuid" class="image-item">
                                <img :src="getImageSrc(image)" :alt="t('common.image')" class="image-preview" />
                                <v-text-field v-model="image.caption" variant="outlined" density="compact"
                                    :placeholder="$t('issue.add.imageCaption', 'כותרת לתמונה (אופציונלי)')" hide-details
                                    class="mt-2" />
                                <div v-if="image.isEdited" class="edited-badge mt-2">
                                    <v-icon size="16" color="success">mdi-check-circle</v-icon>
                                    <span>{{ $t('issue.add.imageEdited', 'תמונה נערכה') }}</span>
                                </div>
                                <div class="image-action-btns mt-3">
                                    <button type="button" class="img-action-btn img-action-btn--edit"
                                        @click="handleEditButtonClick(image.uuid)">
                                        <v-icon size="18">mdi-pencil</v-icon>
                                        <span>{{ $t('issue.add.editAgain', 'ערוך') }}</span>
                                    </button>
                                    <button type="button" class="img-action-btn img-action-btn--delete"
                                        @click="removeImage(index)">
                                        <v-icon size="18">mdi-delete-outline</v-icon>
                                        <span>{{ $t('common.delete', 'מחק') }}</span>
                                    </button>
                                </div>
                            </div>

                            <!-- כפתורי העלאה -->
                            <div class="upload-buttons circle-style">
                                <div class="circle-upload-btn camera-btn" @click="openCamera">
                                    <div class="circle-icon camera-icon">
                                        <v-icon size="32">mdi-camera</v-icon>
                                    </div>
                                    <span class="circle-btn-text">{{ $t('issue.add.takePhoto', 'צלם תמונה') }}</span>
                                </div>
                                <div class="circle-upload-btn gallery-btn" @click="openGallery">
                                    <div class="circle-icon gallery-icon">
                                        <v-icon size="32">mdi-image-multiple</v-icon>
                                    </div>
                                    <span class="circle-btn-text">{{ $t('issue.add.fromGallery', 'מהגלריה') }}</span>
                                </div>
                            </div>
                            <input ref="cameraInput" type="file" accept="image/*" capture="environment"
                                @change="handleImageUpload" style="display: none" multiple />
                            <input ref="imageInput" type="file" accept="image/*" @change="handleImageUpload"
                                style="display: none" multiple />
                        </div>
                    </div>

                    <!-- תקנים -->
                    <div class="form-section">
                        <label class="form-label">{{ $t('issue.add.standards', 'תקן וכללי מקצוע') }}</label>
                        <div class="standards-buttons-row iconpad-row">
                            <v-btn variant="text" class="iconpad-standards-btn" @click="openStandardsDialog"
                                :ripple="true">
                                <span class="iconpad-circle">
                                    <v-icon size="28" color="#444">mdi-file-document-outline</v-icon>
                                </span>
                                <span class="btn-label iconpad-label">{{ $t('issue.add.selectStandards', 'בחר תקנים')
                                }}</span>
                            </v-btn>
                            <v-btn variant="text" class="iconpad-drive-btn" @click="uploadDriveImage" :ripple="true">
                                <span class="iconpad-circle">
                                    <v-icon size="28" color="#444">mdi-cloud-upload-outline</v-icon>
                                </span>
                                <span class="btn-label iconpad-label">{{ $t('issue.add.uploadFromDrive', 'העלאה מדרייב')
                                }}</span>
                            </v-btn>
                        </div>
                        <!-- תקנים שנבחרו -->
                        <div v-if="selectedStandards.length > 0" class="selected-standards">
                            <div v-for="(standard, index) in selectedStandards" :key="standard.uuid || index"
                                class="standard-item">
                                <img v-if="standard.standard_image" :src="getImageSrc(standard.standard_image)"
                                    :alt="t('common.standard')" class="standard-image-full" />
                                <v-btn icon variant="text" size="small" color="error" @click="removeStandard(index)"
                                    class="delete-standard-btn">
                                    <v-icon>mdi-close</v-icon>
                                </v-btn>
                            </div>
                        </div>
                        <input ref="driveImageInput" type="file" accept="image/*" @change="handleStandardImageUpload"
                            style="display: none" multiple />
                    </div>

                    <!-- הזן תקן בכתיבה עצמית -->
                    <div class="form-section">
                        <label class="form-label">{{ $t('issue.add.customStandard', 'הזן תקן בכתיבה עצמית') }}</label>
                        <v-textarea v-model="form.custom_standard" variant="outlined" density="comfortable" rows="2"
                            :placeholder="$t('issue.add.customStandardPlaceholder', 'תקן מותאם אישית...')"
                            hide-details />
                    </div>

                    <!-- עלות -->
                    <div class="form-section">
                        <label class="form-label">{{ $t('issue.add.cost', 'עלות') }}</label>
                        <v-radio-group v-model="form.has_cost" inline hide-details>
                            <v-radio :label="$t('issue.add.noCost', 'ללא עלות')" :value="false" />
                            <v-radio :label="$t('issue.add.withCost', 'עלות')" :value="true" />
                        </v-radio-group>

                        <div v-if="form.has_cost" class="cost-fields">
                            <v-row>
                                <v-col cols="12" md="4">
                                    <v-text-field v-model.number="form.price_per_unit" type="number" variant="outlined"
                                        density="comfortable" :label="$t('issue.add.pricePerUnit', 'מחיר ליחידה')"
                                        hide-details />
                                </v-col>
                                <v-col cols="12" md="4">
                                    <v-text-field v-model.number="form.quantity" type="number" variant="outlined"
                                        density="comfortable" :label="$t('issue.add.quantity', 'כמות')" hide-details />
                                </v-col>
                                <v-col cols="12" md="4">
                                    <v-select v-model="form.unit" :items="unitOptions" variant="outlined"
                                        density="comfortable" :label="$t('issue.add.unit', 'יחידת מידה')"
                                        hide-details />
                                </v-col>
                            </v-row>
                            <div class="total-cost">
                                <strong>{{ $t('issue.add.totalCost', 'סה"כ') }}: </strong>
                                {{ totalCost }} ₪
                            </div>
                        </div>
                    </div>

                    <!-- סטטוס -->
                    <div class="form-section">
                        <label class="form-label">{{ $t('responseReport.claims.statusLabel') }}</label>
                        <div class="status-options">
                            <button v-for="opt in statusOptions" :key="opt.value" type="button"
                                :class="['status-option-btn', `status-opt-${opt.value}`, { active: form.status === opt.value }]"
                                @click="form.status = opt.value">
                                <v-icon size="18" class="status-opt-icon">{{ opt.icon }}</v-icon>
                                <span>{{ opt.label }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- כפתורי שמירה (fixed bottom bar כמו AddIssue) -->
                    <div class="action-buttons">
                        <div v-if="isSaving" class="saving-progress">
                            <v-progress-linear indeterminate color="primary" height="6" class="mb-2" />
                            <div class="saving-text">{{ $t('issue.add.saving', 'שומר...') }}</div>
                        </div>
                        <template v-else>
                            <v-btn v-if="nextClaimUuid" variant="flat" size="large" @click="saveAndNext"
                                class="save-next-btn">
                                {{ $t('responseReport.claim.saveAndNext') }}
                            </v-btn>
                            <v-btn variant="flat" size="large" type="submit" class="save-btn">
                                {{ $t('responseReport.claim.save') }}
                            </v-btn>
                        </template>
                    </div>
                </template>
            </v-card>
        </v-form>

        <!-- בחירת מקור עריכת תמונה -->
        <EditSourceDialog ref="editSourceDialogRef" @open-editor="onEditSource" />

        <!-- Standards Dialog -->
        <div v-if="showStandardsDialog" class="std-dialog-overlay" @click.self="showStandardsDialog = false">
            <div class="std-dialog">
                <h2 class="std-dialog-title">
                    <span class="std-dialog-title-icon">📖</span>
                    {{ $t('issue.add.selectStandards', 'בחר תקנים') }}
                </h2>

                <div class="standards-dialog-content">
                    <div v-if="loadingStandards" class="standards-loading">
                        <v-progress-circular indeterminate color="primary" size="48" />
                        <p class="mt-3 text-medium-emphasis">{{ $t('issue.add.loadingStandards', 'טוען תקנים...') }}
                        </p>
                    </div>

                    <!-- בחר מקצוע -->
                    <div v-else-if="!selectedStandardCategory">
                        <h3 class="dialog-subtitle">{{ $t('issue.add.selectProfession', 'בחר מקצוע') }}</h3>
                        <div class="std-search-box">
                            <span class="std-search-icon">🔍</span>
                            <input v-model="standardsSearchQuery" class="std-search-input"
                                :placeholder="$t('issue.add.searchProfession', 'חפש מקצוע...')" />
                        </div>
                        <div class="standard-categories">
                            <div v-for="category in filteredStandardCategories" :key="category.id"
                                @click="selectedStandardCategory = category" class="standard-category-card">
                                <h4>{{ category.name }}</h4>
                            </div>
                        </div>
                    </div>

                    <!-- בחר תקן -->
                    <div v-else>
                        <button class="std-back-btn"
                            @click="selectedStandardCategory = null; subStandardsSearchQuery = ''">
                            ← {{ $t('common.back', t('common.back')) }}
                        </button>
                        <h3 class="dialog-subtitle">{{ $t('issue.add.selectSubCategory', 'בחר את סוג התקן') }}</h3>
                        <div class="std-search-box">
                            <span class="std-search-icon">🔍</span>
                            <input v-model="subStandardsSearchQuery" class="std-search-input"
                                :placeholder="$t('issue.add.searchStandard', 'חפש תקן...')" />
                        </div>
                        <div class="standard-subcategories">
                            <div v-for="sub in filteredSubCategories" :key="sub.id" @click="addStandardToClaim(sub)"
                                class="standard-sub-card">
                                <h4>{{ sub.name }}</h4>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="std-dialog-actions">
                    <button class="btn btn-secondary" @click="showStandardsDialog = false">
                        {{ $t('common.close', t('common.close')) }}
                    </button>
                </div>
            </div>
        </div>
    </v-container>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, inject, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useSnackbar } from '@/composables/useSnackbar'
import { useResponseReportStore } from '@/stores/responseReport'
import { getImgUrl } from '@/utils/urlHelper'
import { compressImage } from '@/utils/imageCompression'
import syncService from '@/services/SyncService'
import * as imageEditorStore from '@/stores/imageEditorStore'
import EditSourceDialog from '@/components/issues/EditSourceDialog.vue'
import { Capacitor } from '@capacitor/core'
import { Camera, CameraDirection, CameraResultType, CameraSource } from '@capacitor/camera'

const router = useRouter()
const route = useRoute()
const { t } = useI18n()
const { showSnackbar } = useSnackbar()
const store = useResponseReportStore()
const setBackButton = inject('setBackButton')

const reportId = computed(() => route.params.reportId)
const claimId = computed(() => route.params.claimId)

const isLoading = ref(true)
const isSaving = ref(false)
const claim = ref(null)

// UUID generation
const generateUUID = () => {
    if (typeof crypto !== 'undefined' && crypto.randomUUID) {
        return crypto.randomUUID()
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = Math.random() * 16 | 0
        const v = c === 'x' ? r : (r & 0x3 | 0x8)
        return v.toString(16)
    })
}

// Form data
const form = ref({
    content_text: '',
    response_text: '',
    location: '',
    custom_standard: '',
    has_cost: false,
    price_per_unit: 0,
    quantity: 1,
    unit: 'יחידה',
    status: 'not-handled',
})

const unitOptions = computed(() => [
    // The stored value stays the original Hebrew string so existing records keep
    // matching; only the displayed label follows the active locale.
    { value: 'יחידה', title: t('units.unit') },
    { value: 'קומפ׳', title: t('units.set') },
    { value: 'מ"ר', title: t('units.sqm') },
    { value: 'מ"מ', title: t('units.mm') },
    { value: 'מ"א', title: t('units.linearMetre') },
    { value: 'ליטר', title: t('units.litre') },
    { value: 'ק"ג', title: t('units.kg') },
    { value: 'מ"ק', title: t('units.cbm') },
    { value: "אינצ'י", title: t('units.inch') },
    { value: 'טון', title: t('units.ton') },
])

const statusOptions = [
    { value: 'not-handled', label: t('issue.status.notHandled'), icon: 'mdi-alert-circle' },
    { value: 'in-progress', label: t('issue.status.inProgress'), icon: 'mdi-progress-clock' },
    { value: 'handled', label: t('issue.status.handled'), icon: 'mdi-check-circle' },
    { value: 'not-relevant', label: t('issue.status.notRelevant'), icon: 'mdi-minus-circle' },
]

const totalCost = computed(() => {
    if (!form.value.has_cost) return 0
    return (form.value.price_per_unit * form.value.quantity).toFixed(2)
})

// Claim position
const claimDisplayNumber = computed(() => {
    if (!claim.value) return '...'
    return claim.value.display_order || 1
})

const nextClaimUuid = computed(() => {
    if (!claim.value) return null
    const sorted = store.sortedClaims
    const idx = sorted.findIndex((c) => c.uuid === claim.value.uuid)
    if (idx >= 0 && idx < sorted.length - 1) {
        return sorted[idx + 1].uuid
    }
    return null
})

// Images
const images = ref([])
const cameraInput = ref(null)
const imageInput = ref(null)

const openCamera = async () => {
    console.log('[ClaimEdit] openCamera called, isNative:', Capacitor.isNativePlatform())
    if (Capacitor.isNativePlatform()) {
        try {
            console.log('[ClaimEdit] Calling Camera.getPhoto with direction=Rear, source=Camera')
            const photo = await Camera.getPhoto({
                quality: 85,
                allowEditing: false,
                resultType: CameraResultType.Base64,
                source: CameraSource.Camera,
                direction: CameraDirection.Rear,
                saveToGallery: true,
            })
            console.log('[ClaimEdit] Camera.getPhoto success, base64 length:', photo.base64String?.length)
            const imageUuid = generateUUID()
            const base64 = `data:image/jpeg;base64,${photo.base64String}`
            images.value.push({
                uuid: imageUuid,
                preview: base64,
                caption: '',
                isNew: true,
            })
        } catch (error) {
            console.error('[ClaimEdit] Camera error:', error?.message, error)
            if (error?.message !== 'User cancelled photos app') {
                showSnackbar(t('common.cameraError'), 'error')
            }
        }
    } else {
        console.log('[ClaimEdit] Web fallback: clicking file input')
        cameraInput.value?.click()
    }
}
const openGallery = () => imageInput.value?.click()

const handleImageUpload = async (event) => {
    const files = event.target.files
    if (!files) return
    for (const file of Array.from(files)) {
        try {
            const compressedBase64 = await compressImage(file, {
                maxWidth: 1920, maxHeight: 1920, quality: 0.85, mimeType: 'image/jpeg',
            })
            const imageUuid = generateUUID()
            images.value.push({
                uuid: imageUuid,
                preview: compressedBase64,
                caption: '',
                isNew: true,
            })
        } catch (error) {
            console.error('Image compression error:', error)
            showSnackbar(t('common.imageCompressError'), 'error')
        }
    }
    event.target.value = ''
}

const getImageSrc = (image) => {
    if (!image) return ''
    if (typeof image === 'string') return image.startsWith('data:') ? image : getImgUrl(image)
    return image.preview?.startsWith('data:') ? image.preview : getImgUrl(image.preview || image.image_path || '')
}

const removeImage = async (index) => {
    const img = images.value[index]
    images.value.splice(index, 1)
    // אם התמונה כבר שמורה (לא חדשה) — מחיקה בשרת/מכשיר
    if (!img.isNew && img.uuid) {
        await store.deleteClaimImage(claimId.value, img.uuid)
    }
}

// Standards
const standards = ref([])
const standardCategories = ref([])
const selectedStandards = ref([])
const showStandardsDialog = ref(false)
const loadingStandards = ref(false)
const standardsSearchQuery = ref('')
const subStandardsSearchQuery = ref('')
const selectedStandardCategory = ref(null)
const driveImageInput = ref(null)

const openStandardsDialog = async () => {
    showStandardsDialog.value = true
    if (standards.value.length > 0) return
    await fetchStandards()
}

const fetchStandards = async () => {
    loadingStandards.value = true
    try {
        const result = await syncService.loadStandards()
        if (result.status && result.data?.length > 0) {
            standards.value = result.data
            const categoriesMap = {}
            result.data.forEach((standard) => {
                const catName = standard.category_name || t('common.noCategory')
                if (!categoriesMap[catName]) {
                    categoriesMap[catName] = { id: standard.category_uuid || 'no-category', name: catName, subCategories: [] }
                }
                categoriesMap[catName].subCategories.push({
                    id: standard.id, uuid: standard.uuid, name: standard.name,
                    standard_image: standard.standard_image, description: standard.description,
                })
            })
            standardCategories.value = Object.values(categoriesMap)
        }
    } catch (err) {
        console.error('Failed to fetch standards:', err)
        showSnackbar(t('common.loadStandardsError'), 'error')
    } finally {
        loadingStandards.value = false
    }
}

const filteredStandardCategories = computed(() => {
    if (!standardsSearchQuery.value) return standardCategories.value
    const query = standardsSearchQuery.value.toLowerCase()
    return standardCategories.value.filter((cat) => cat.name.toLowerCase().includes(query))
})

const filteredSubCategories = computed(() => {
    if (!selectedStandardCategory.value) return []
    if (!subStandardsSearchQuery.value) return selectedStandardCategory.value.subCategories
    const query = subStandardsSearchQuery.value.toLowerCase()
    return selectedStandardCategory.value.subCategories.filter((sub) => sub.name.toLowerCase().includes(query))
})

const addStandardToClaim = (subCategory) => {
    const alreadyExists = selectedStandards.value.some((std) => std.standard_uuid === subCategory.uuid)
    if (alreadyExists) {
        showSnackbar(t('standard.alreadyAdded'), 'warning')
        return
    }
    selectedStandards.value.push({
        uuid: generateUUID(),
        standard_uuid: subCategory.uuid,
        name: subCategory.name,
        standard_image: subCategory.standard_image || '',
    })
    showSnackbar(t('common.standardAdded'), 'success')
}

const removeStandard = (index) => {
    selectedStandards.value.splice(index, 1)
}

const uploadDriveImage = () => {
    driveImageInput.value?.click()
}

const handleStandardImageUpload = async (event) => {
    const files = event.target.files
    if (!files) return
    for (const file of Array.from(files)) {
        try {
            const compressedBase64 = await compressImage(file, {
                maxWidth: 1920, maxHeight: 1920, quality: 0.85, mimeType: 'image/jpeg',
            })
            selectedStandards.value.push({
                uuid: generateUUID(),
                standard_uuid: null,
                name: file.name,
                standard_image: compressedBase64,
            })
        } catch (error) {
            console.error('Standard image error:', error)
        }
    }
    event.target.value = ''
}

// Load claim data
const loadClaim = async () => {
    isLoading.value = true
    try {
        // Ensure report is loaded in store
        if (!store.currentReport || store.currentReport.uuid !== reportId.value) {
            await store.getReport(reportId.value)
        }
        // Find claim in store
        const found = store.claims.find((c) => c.uuid === claimId.value)
        if (found) {
            claim.value = found
            form.value.content_text = found.content_text || ''
            form.value.response_text = found.response_text || ''
            form.value.location = found.location || ''
            form.value.custom_standard = found.custom_standard || ''
            form.value.has_cost = found.has_cost === true || found.has_cost === 1 || found.has_cost === "1"
            form.value.price_per_unit = found.price_per_unit || 0
            form.value.quantity = found.quantity || 1
            form.value.unit = found.unit || 'יחידה'
            form.value.status = found.status || 'not-handled'
            // Load images
            const hasEdited = (img) => !!(img.is_edited || img.original_path)
            images.value = (found.images || []).map((img) => ({
                uuid: img.uuid,
                image_path: img.image_path,
                original_path: img.original_path || null,
                preview: img.image_path,
                caption: img.caption || '',
                isNew: false,
                isEdited: hasEdited(img),
                editedPreview: hasEdited(img) ? img.image_path : null,
                basePreview: img.original_path || null,
            }))
            // Load standards
            selectedStandards.value = (found.standards || []).map((std) => ({
                uuid: std.uuid,
                standard_uuid: std.standard_uuid,
                name: std.name || '',
                standard_image: std.standard_image || '',
            }))
        } else {
            showSnackbar(t('responseReport.claims.notFound'), 'error')
            router.push(`/response-report/${reportId.value}/claims`)
        }
    } catch (error) {
        console.error('Error loading claim:', error)
        showSnackbar(t('responseReport.claims.loadError'), 'error')
    } finally {
        isLoading.value = false
    }
}

// Image editor - helper: data: URL → Blob (no fetch, no CSP issues)
const dataUrlToBlob = (dataUrl) => {
    const [header, base64] = dataUrl.split(',')
    const mime = header.match(/:(.*?);/)[1]
    const binary = atob(base64)
    const array = new Uint8Array(binary.length)
    for (let i = 0; i < binary.length; i++) array[i] = binary.charCodeAt(i)
    return new Blob([array], { type: mime })
}

// Image editor - helper: URL → base64
const urlToBase64 = async (url) => {
    if (url.startsWith('data:')) return url
    try {
        const resp = await fetch(getImgUrl(url))
        const blob = await resp.blob()
        return await new Promise((resolve) => {
            const reader = new FileReader()
            reader.onloadend = () => resolve(reader.result)
            reader.readAsDataURL(blob)
        })
    } catch (e) {
        console.warn('urlToBase64 failed:', e)
        return null
    }
}

const openImageEditor = async (uuid, useEdited = false) => {
    const image = images.value.find(img => img.uuid === uuid)
    if (!image) return

    // בחירת מקור: מקורי (basePreview) או ערוך (editedPreview)
    let imageToEdit = useEdited
        ? (image.editedPreview || image.preview || image.basePreview)
        : (image.basePreview || image.preview)

    // המרת URL ל-base64 אם צריך
    if (imageToEdit && !imageToEdit.startsWith('data:')) {
        imageToEdit = await urlToBase64(imageToEdit)
        if (!imageToEdit) {
            showSnackbar(t('responseReport.claims.imageEditLoadError'), 'error')
            return
        }
        // שמירת base64 מקורי רק כשעורכים מהמקור (!אסור לדרוס את basePreview עם הערוכה)
        if (!useEdited && (!image.basePreview || !image.basePreview.startsWith('data:'))) {
            image.basePreview = imageToEdit
        }
    }

    // שמירת כל ה-state בזיכרון לפני ניווט
    imageEditorStore.saveBeforeEdit({
        images: JSON.parse(JSON.stringify(images.value)),
        formData: {
            form: { ...form.value },
            selectedStandards: JSON.parse(JSON.stringify(selectedStandards.value)),
        },
        editingUuid: uuid,
        imageToEdit: imageToEdit,
    })

    router.push({
        name: 'ImageEditor',
        query: { imageUuid: uuid, returnTo: route.fullPath },
    })
}

const editSourceDialogRef = ref(null)
const handleEditButtonClick = (uuid) => {
    const img = images.value.find(i => i.uuid === uuid)
    editSourceDialogRef.value.open(uuid, 'draw', !!img?.isEdited)
}
const onEditSource = ({ uuid, useEdited }) => openImageEditor(uuid, useEdited)

// שחזור תמונה ערוכה אחרי חזרה מ-ImageEditor
const applyEditedImageIfExists = () => {
    const stored = imageEditorStore.getStoredState()
    if (!stored.editedImageResult) return

    const uuid = stored.editingUuid
    const target = images.value.find(img => img.uuid === uuid)
    if (target) {
        target.preview = stored.editedImageResult
        target.editedPreview = stored.editedImageResult
        target.isEdited = true
    }
    imageEditorStore.clearStore()
}

// שחזור מ-imageEditorStore בחזרה מ-ImageEditor
const restoreFromMemoryStore = () => {
    if (!imageEditorStore.hasStoredState()) return false

    const stored = imageEditorStore.getStoredState()

    // שחזור תמונות מהזיכרון
    if (stored.images) {
        images.value = stored.images.map(img => ({
            ...img,
            basePreview: img.basePreview || img.preview,
            preview: img.preview,
        }))
    }

    // שחזור נתוני הטופס מהזיכרון (לפני ניקוי ה-store)
    if (stored.formData?.form) {
        form.value = { ...stored.formData.form }
    }
    if (stored.formData?.selectedStandards) {
        selectedStandards.value = stored.formData.selectedStandards
    }

    // החלת תמונה ערוכה אם קיימת
    if (stored.editedImageResult) {
        applyEditedImageIfExists()
    } else {
        imageEditorStore.clearStore()
    }

    return true
}

// Save
const save = async () => {
    if (isSaving.value) return
    isSaving.value = true
    try {
        const data = {
            content_text: claim.value.type === 'text' ? form.value.content_text : undefined,
            response_text: form.value.response_text,
            location: form.value.location,
            custom_standard: form.value.custom_standard,
            has_cost: form.value.has_cost ? 1 : 0,
            price_per_unit: form.value.price_per_unit,
            quantity: form.value.quantity,
            unit: form.value.unit,
            status: form.value.status,
            standards: selectedStandards.value.map((s) => ({
                uuid: s.uuid,
                standard_uuid: s.standard_uuid,
                standard_image: s.standard_image,
            })),
            image_captions: images.value
                .filter((i) => !i.isNew)
                .map((i) => ({ uuid: i.uuid, caption: i.caption || '' })),
        }

        const response = await store.updateClaim(claimId.value, data)
        if (response.status) {
            // Upload new images
            for (const img of images.value.filter((i) => i.isNew)) {
                const fd = new FormData()
                // Convert base64/URL to blob
                const blob = img.preview.startsWith('data:')
                    ? dataUrlToBlob(img.preview)
                    : await fetch(img.preview).then((r) => r.blob())
                fd.append('image', blob, `${img.uuid}.jpg`)
                fd.append('caption', img.caption || '')
                await store.uploadClaimImage(claimId.value, fd)
            }
            // Upload edited existing images
            for (const img of images.value.filter((i) => i.isEdited && !i.isNew)) {
                const src = img.editedPreview || img.preview
                if (!src?.startsWith('data:')) continue
                const fd = new FormData()
                fd.append('image', dataUrlToBlob(src), `${img.uuid}.jpg`)
                fd.append('caption', img.caption || '')
                await store.updateClaimImage(claimId.value, img.uuid, fd)
            }
            showSnackbar(t('responseReport.claim.saved'), 'success')
            router.push(`/response-report/${reportId.value}/claims`)
        } else {
            showSnackbar(response.message || t('common.saveError'), 'error')
        }
    } catch (error) {
        console.error('Save error:', error)
        showSnackbar(t('common.saveError'), 'error')
    } finally {
        isSaving.value = false
    }
}

const saveAndNext = async () => {
    if (isSaving.value || !nextClaimUuid.value) return
    isSaving.value = true
    try {
        const data = {
            content_text: claim.value.type === 'text' ? form.value.content_text : undefined,
            response_text: form.value.response_text,
            location: form.value.location,
            custom_standard: form.value.custom_standard,
            has_cost: form.value.has_cost ? 1 : 0,
            price_per_unit: form.value.price_per_unit,
            quantity: form.value.quantity,
            unit: form.value.unit,
            status: form.value.status,
            standards: selectedStandards.value.map((s) => ({
                uuid: s.uuid,
                standard_uuid: s.standard_uuid,
                standard_image: s.standard_image,
            })),
            image_captions: images.value
                .filter((i) => !i.isNew)
                .map((i) => ({ uuid: i.uuid, caption: i.caption || '' })),
        }

        const response = await store.updateClaim(claimId.value, data)
        if (response.status) {
            // Upload new images
            for (const img of images.value.filter((i) => i.isNew)) {
                const fd = new FormData()
                const blob = img.preview.startsWith('data:')
                    ? dataUrlToBlob(img.preview)
                    : await fetch(img.preview).then((r) => r.blob())
                fd.append('image', blob, `${img.uuid}.jpg`)
                fd.append('caption', img.caption || '')
                await store.uploadClaimImage(claimId.value, fd)
            }
            // Upload edited existing images
            for (const img of images.value.filter((i) => i.isEdited && !i.isNew)) {
                const src = img.editedPreview || img.preview
                if (!src?.startsWith('data:')) continue
                const fd = new FormData()
                fd.append('image', dataUrlToBlob(src), `${img.uuid}.jpg`)
                fd.append('caption', img.caption || '')
                await store.updateClaimImage(claimId.value, img.uuid, fd)
            }
            showSnackbar(t('responseReport.claim.saved'), 'success')
            router.replace(`/response-report/${reportId.value}/claim/${nextClaimUuid.value}`)
        } else {
            showSnackbar(response.message || t('common.saveError'), 'error')
        }
    } catch (error) {
        console.error('Save error:', error)
        showSnackbar(t('common.saveError'), 'error')
    } finally {
        isSaving.value = false
    }
}

onMounted(async () => {
    setBackButton(true, () => router.push(`/response-report/${reportId.value}/claims`))

    // שחזור מ-imageEditorStore (חוזרים מ-ImageEditor)
    const restoredFromMemory = restoreFromMemoryStore()
    if (restoredFromMemory) {
        // נטען state – form ו-selectedStandards כבר שוחזרו ב-restoreFromMemoryStore
        // רק צריך לטעון את אובייקט ה-claim עצמו לצורך תצוגה
        if (!store.currentReport || store.currentReport.uuid !== reportId.value) {
            await store.getReport(reportId.value)
        }
        const found = store.claims.find((c) => c.uuid === claimId.value)
        if (found) {
            claim.value = found
        }
        isLoading.value = false
        return
    }

    loadClaim()
})

watch(claimId, (newId, oldId) => {
    if (newId && newId !== oldId) {
        loadClaim()
    }
})

onUnmounted(() => {
    setBackButton(false, null)
})
</script>

<style scoped>
.claim-edit-container {
    padding: 20px;
    padding-bottom: calc(120px + var(--safe-area-bottom, 0px));
}

.claim-edit-card {
    max-width: 700px;
    margin: 0 auto;
    padding: 32px 28px;
    border-radius: 16px;
    background: #ffffff;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
}

.page-header {
    text-align: center;
    margin-bottom: 28px;
    padding-bottom: 20px;
    border-bottom: 2px solid #f0f0f0;
}

.page-title {
    font-size: 24px;
    font-weight: 700;
    color: #333;
    margin: 0;
}

.loading-section {
    display: flex;
    justify-content: center;
    padding: 40px 0;
}

/* Form sections */
.form-section {
    margin-bottom: 24px;
}

.form-label {
    display: block;
    font-size: 14px;
    font-weight: 600;
    color: #333;
    margin-bottom: 8px;
    text-align: start;
}

/* Claim content card (image only) */
.claim-content-card {
    padding: 16px;
    background: #f0f4ff;
    border-radius: 12px;
    border: 1px solid #d0dff5;
}

.claim-image-content {
    max-width: 100%;
    border-radius: 8px;
}

/* Custom field */
.custom-field :deep(.v-field) {
    border-radius: 10px;
    font-size: 14px;
    background-color: #f8f9fa;
    transition: all 0.3s ease;
}

.custom-field :deep(.v-field:hover) {
    border-color: #b0b0b0;
    background-color: #fff;
}

.custom-field :deep(.v-field--focused) {
    background-color: #fff;
    border-color: #667eea;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

/* Images Upload - matching AddIssue grid */
.images-upload {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 16px;
}

.image-item {
    background: #f8f9fa;
    border-radius: 12px;
    padding: 12px;
    border: 2px solid #e8eaf0;
}

.image-preview {
    width: 100%;
    height: 200px;
    object-fit: contain;
    border-radius: 8px;
}

.image-action-btns {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}

.img-action-btn {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    padding: 7px 4px;
    border-radius: 10px;
    border: none;
    cursor: pointer;
    font-size: 11px;
    font-weight: 600;
    font-family: inherit;
    transition: opacity 0.15s, transform 0.15s;
    white-space: nowrap;
    overflow: hidden;
}

.img-action-btn :deep(.v-icon) {
    font-size: 15px !important;
}

.img-action-btn:active {
    transform: scale(0.96);
    opacity: 0.85;
}

.img-action-btn--edit {
    background: var(--main-gradient);
    color: #fff;
}

.img-action-btn--delete {
    background: #fff0f0;
    color: #e53935;
    border: 1.5px solid #ffcdd2;
}

.edited-badge {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    background: #f0fdf4;
    border: 1.5px solid #bbf7d0;
    border-radius: 8px;
    padding: 5px 10px;
    margin-bottom: 8px;
    font-size: 13px;
    font-weight: 600;
    color: #16a34a;
}

/* Upload buttons - matching AddIssue */
.upload-buttons.circle-style {
    display: flex;
    flex-direction: row;
    gap: 32px;
    justify-content: center;
    align-items: flex-start;
    grid-column: 1 / -1;
}

.circle-upload-btn {
    display: flex;
    flex-direction: column;
    align-items: center;
    cursor: pointer;
    background: #f8f9fa;
    padding: 10px;
    width: 50%;
    border-radius: 15px;
    transition: transform 0.18s;
}

.circle-upload-btn:active {
    transform: scale(0.97);
}

.circle-icon {
    width: 72px;
    height: 72px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 8px;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.10);
    transition: box-shadow 0.18s, transform 0.18s;
}

.camera-btn .circle-icon {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: #fff;
}

.gallery-btn .circle-icon {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
    color: #fff;
}

.circle-btn-text {
    font-size: 15px;
    font-weight: 600;
    color: #222;
    text-align: center;
}

/* Standards buttons - matching AddIssue */
.standards-buttons-row.iconpad-row {
    display: flex;
    gap: 18px;
    flex-wrap: wrap;
    margin-bottom: 8px;
}

.iconpad-standards-btn,
.iconpad-drive-btn {
    display: flex;
    align-items: center;
    gap: 12px;
    background: none;
    border: none;
    box-shadow: none;
    border-radius: 8px;
    padding: 0 10px;
    padding-inline-start: 0;
    font-size: 16px;
    font-weight: 500;
    min-width: 0;
    min-height: 44px;
    cursor: pointer;
    text-transform: none;
    letter-spacing: 0;
}

.iconpad-circle {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: #f3f4f6;
    margin-inline-end: 8px;
    transition: background 0.18s;
}

.iconpad-standards-btn:hover .iconpad-circle,
.iconpad-drive-btn:hover .iconpad-circle {
    background: #e0e7ef;
}

.iconpad-label {
    font-size: 16px;
    font-weight: 500;
    color: #222;
    letter-spacing: 0.1px;
}

.selected-standards {
    margin-top: 16px;
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.standard-item {
    position: relative;
    background: #f8f9fa;
    border-radius: 12px;
    border: 2px solid #e8eaf0;
    overflow: hidden;
    height: 150px;
}

.standard-image-full {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.delete-standard-btn {
    position: absolute;
    top: 8px;
    inset-inline-end: 8px;
    background: white !important;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.3);
}

/* Cost fields */
.cost-fields {
    margin-top: 16px;
    padding: 20px;
    background: #f8f9fa;
    border-radius: 12px;
}

.total-cost {
    margin-top: 16px;
    padding: 12px;
    background: white;
    border-radius: 8px;
    text-align: center;
    font-size: 18px;
    color: #333;
}

/* Action Buttons - fixed bottom bar matching AddIssue */
.action-buttons {
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    display: flex;
    flex-direction: row;
    gap: 12px;
    padding: 12px 16px calc(12px + var(--safe-area-bottom, 0px));
    margin: 0;
    z-index: 1001;
    background: white;
    box-shadow: 0 -4px 16px rgba(0, 0, 0, 0.1);
}

.action-buttons .v-btn {
    flex: 1;
    min-width: 0;
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0.3px;
    height: 52px;
    border-radius: 12px;
    font-size: 17px;
    transition: all 0.2s ease;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}

.save-next-btn {
    background: linear-gradient(135deg, #00BCD4 0%, #0097A7 100%) !important;
    color: white !important;
    font-size: 14px !important;
    white-space: normal !important;
    line-height: 1.3 !important;
    height: auto !important;
    min-height: 52px !important;
    padding-top: 10px !important;
    padding-bottom: 10px !important;
}

.save-btn {
    background: var(--main-gradient) !important;
    color: white !important;
}

.saving-progress {
    width: 100%;
    padding: 16px 24px;
}

.saving-text {
    text-align: center;
    font-size: 16px;
    font-weight: 500;
    color: #1976d2;
    margin-top: 8px;
}

/* Standards dialog */
.std-dialog-overlay {
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.5);
    z-index: 1000;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.std-dialog {
    background: #fff;
    border-radius: 16px;
    max-width: 600px;
    width: 100%;
    max-height: 80vh;
    display: flex;
    flex-direction: column;
    overflow: hidden;
}

.std-dialog-title {
    padding: 20px 24px;
    font-size: 20px;
    font-weight: 700;
    border-bottom: 1px solid #e0e0e0;
    display: flex;
    align-items: center;
    gap: 8px;
}

.std-dialog-title-icon {
    font-size: 24px;
}

.standards-dialog-content {
    flex: 1;
    overflow-y: auto;
    padding: 20px 24px;
}

.dialog-subtitle {
    font-size: 16px;
    font-weight: 600;
    margin-bottom: 12px;
    color: #333;
}

.std-search-box {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px 14px;
    border: 1px solid #e0e0e0;
    border-radius: 10px;
    margin-bottom: 16px;
    background: #f8f9fa;
}

.std-search-icon {
    font-size: 18px;
}

.std-search-input {
    flex: 1;
    border: none;
    outline: none;
    font-size: 14px;
    background: transparent;
}

.standard-categories,
.standard-subcategories {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.standard-category-card,
.standard-sub-card {
    padding: 14px 16px;
    border: 1px solid #e0e0e0;
    border-radius: 10px;
    cursor: pointer;
    transition: all 0.2s;
}

.standard-category-card:hover,
.standard-sub-card:hover {
    border-color: #667eea;
    background: #f0f4ff;
}

.standard-category-card h4,
.standard-sub-card h4 {
    margin: 0;
    font-size: 14px;
    font-weight: 500;
}

.std-back-btn {
    background: none;
    border: none;
    font-size: 14px;
    color: #667eea;
    cursor: pointer;
    padding: 0;
    margin-bottom: 12px;
}

.standards-loading {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 40px 0;
}

.std-dialog-actions {
    padding: 16px 24px;
    border-top: 1px solid #e0e0e0;
    display: flex;
    justify-content: flex-end;
}

.btn {
    padding: 8px 20px;
    border-radius: 8px;
    font-size: 14px;
    cursor: pointer;
    border: none;
}

.btn-secondary {
    background: #f0f0f0;
    color: #333;
}

.btn-secondary:hover {
    background: #e0e0e0;
}

/* Status options */
.status-options {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.status-option-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 14px;
    border-radius: 20px;
    border: 2px solid transparent;
    background: #f5f5f5;
    color: #666;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    font-family: inherit;
    transition: all 0.2s ease;
}

.status-option-btn:hover {
    filter: brightness(0.95);
}

.status-opt-not-handled {
    border-color: #ffe0b2;
}

.status-opt-not-handled.active {
    background: #fff3e0;
    color: #e65100;
    border-color: #ffb74d;
}

.status-opt-in-progress {
    border-color: #bbdefb;
}

.status-opt-in-progress.active {
    background: #e3f2fd;
    color: #1565c0;
    border-color: #64b5f6;
}

.status-opt-handled {
    border-color: #c8e6c9;
}

.status-opt-handled.active {
    background: #e8f5e9;
    color: #2e7d32;
    border-color: #81c784;
}

.status-opt-not-relevant {
    border-color: #e0e0e0;
}

.status-opt-not-relevant.active {
    background: #f5f5f5;
    color: #616161;
    border-color: #bdbdbd;
}

@media (max-width: 600px) {
    .claim-edit-card {
        padding: 20px 14px;
    }

    .page-title {
        font-size: 20px;
    }
}
</style>
