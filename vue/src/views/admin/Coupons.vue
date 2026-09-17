<template>
    <v-container fluid class="coupons-table-container adm-page">

        <!-- Page Header -->
        <div class="adm-header">
            <div class="adm-header-left">
                <div class="adm-title-icon">
                    <v-icon size="20" color="white">mdi-ticket-percent-outline</v-icon>
                </div>
                <div>
                    <div class="adm-breadcrumb">
                        <span>ניהול</span>
                        <v-icon size="12" color="#98a2b3">mdi-chevron-left</v-icon>
                        <span class="adm-breadcrumb-current">קופונים</span>
                    </div>
                    <h1 class="adm-title">ניהול קופונים</h1>
                </div>
            </div>
            <div class="adm-header-right">
                <v-btn variant="flat" color="primary" @click="openCreateDialog" prepend-icon="mdi-plus"
                    class="adm-btn-primary">
                    קופון חדש
                </v-btn>
            </div>
        </div>

        <!-- Toolbar -->
        <div class="adm-toolbar">
            <div class="adm-search-box">
                <v-icon size="15" color="#98a2b3">mdi-magnify</v-icon>
                <input v-model="search" placeholder="חיפוש לפי שם, קוד..." class="adm-search-input" />
                <button v-if="search" class="adm-search-clear" @click="search = ''">
                    <v-icon size="14">mdi-close</v-icon>
                </button>
            </div>
        </div>

        <!-- Loading -->
        <v-progress-circular v-if="loading" indeterminate color="primary" class="my-8" />

        <!-- Coupons Data Table -->
        <div v-else class="adm-table-card">
        <v-data-table :headers="headers" :items="filteredCoupons"
            class="adm-table" density="comfortable" disable-sort>

            <!-- Name column -->
            <template v-slot:item.name="{ item }">
                <div class="font-weight-medium">{{ item.name }}</div>
            </template>

            <!-- Code column -->
            <template v-slot:item.code="{ item }">
                <v-chip size="small" variant="tonal" :color="copiedCode === item.code ? 'success' : 'indigo'"
                    class="font-weight-bold code-chip admin-ui-chip-code" @click="copyCode(item.code)">
                    <v-icon v-if="copiedCode === item.code" size="13" start>mdi-check</v-icon>
                    <v-icon v-else size="13" start>mdi-content-copy</v-icon>
                    {{ item.code }}
                </v-chip>
            </template>

            <!-- Discount column -->
            <template v-slot:item.discount_percent="{ item }">
                <v-chip size="small" variant="flat" color="success">
                    {{ item.discount_percent }}%
                </v-chip>
            </template>

            <!-- Expires column -->
            <template v-slot:item.expires_at="{ item }">
                <template v-if="item.expires_at">
                    <v-chip :color="isExpired(item.expires_at) ? 'error' : 'info'" size="small" variant="flat">
                        {{ formatDate(item.expires_at) }}
                    </v-chip>
                </template>
                <span v-else class="text-grey">ללא תפוגה</span>
            </template>

            <!-- Usage count column -->
            <template v-slot:item.usage_count="{ item }">
                <span>{{ item.usage_count || 0 }}</span>
            </template>

            <!-- Status column -->
            <template v-slot:item.is_active="{ item }">
                <v-chip v-if="item.deleted_at" color="error" size="small" variant="tonal">
                    נמחק
                </v-chip>
                <v-chip v-else-if="item.expires_at && isExpired(item.expires_at)" color="warning" size="small"
                    variant="tonal">
                    פג תוקף
                </v-chip>
                <v-chip v-else :color="item.is_active == 1 ? 'green' : 'red'" size="small" variant="tonal">
                    {{ item.is_active == 1 ? 'פעיל' : 'לא פעיל' }}
                </v-chip>
            </template>

            <!-- Actions column -->
            <template v-slot:item.actions="{ item }">
                <span v-if="!item.deleted_at" class="adm-link" @click="openEditDialog(item)">עריכה</span>
                <span v-if="!item.deleted_at" class="adm-link adm-link-danger" @click="confirmDelete(item)">מחיקה</span>
            </template>
        </v-data-table>
        </div>

        <!-- Create/Edit Dialog -->
        <v-dialog v-model="dialog" max-width="500">
            <v-card class="modern-dialog-card">
                <div class="modern-dialog-header">
                    <div :class="['modern-dialog-icon-wrap', editMode ? 'icon-warning' : 'icon-primary']">
                        <v-icon size="24" color="white">{{ editMode ? 'mdi-pencil' : 'mdi-plus-circle-outline'
                        }}</v-icon>
                    </div>
                    <h3 class="modern-dialog-title">{{ editMode ? 'עריכת קופון' : 'יצירת קופון חדש' }}</h3>
                </div>

                <div class="modern-dialog-body">
                    <v-form ref="formRef">
                        <!-- Coupon Name -->
                        <v-text-field v-model="formData.name" label="שם הקופון *" variant="outlined"
                            density="comfortable" hide-details class="modern-field mb-4"
                            placeholder="למשל: הנחת השקה"></v-text-field>

                        <!-- Coupon Code -->
                        <v-text-field v-model="formData.code" label="קוד קופון *" variant="outlined"
                            density="comfortable" hide-details class="modern-field mb-4" placeholder="למשל: WELCOME20"
                            :disabled="editMode"
                            @input="formData.code = formData.code.toUpperCase().replace(/[^A-Z0-9_-]/g, '')"></v-text-field>

                        <!-- Discount Percent -->
                        <v-text-field v-model.number="formData.discount_percent" label="אחוז הנחה *" variant="outlined"
                            density="comfortable" hide-details class="modern-field mb-4" type="number" min="1" max="100"
                            suffix="%" placeholder="למשל: 20"></v-text-field>

                        <!-- Expiry Date -->
                        <v-text-field v-model="formData.expires_at" label="תאריך תפוגה (אופציונלי)" variant="outlined"
                            density="comfortable" hide-details class="modern-field mb-4" type="date"></v-text-field>

                        <!-- Active Status -->
                        <v-switch v-model="formData.is_active" label="פעיל" color="primary" hide-details
                            class="mb-2"></v-switch>
                    </v-form>
                </div>

                <div class="modern-dialog-actions">
                    <button class="dialog-btn btn-cancel" @click="closeDialog">ביטול</button>
                    <button class="dialog-btn btn-primary" @click="saveCoupon" :disabled="saving || !isFormValid">
                        <v-progress-circular v-if="saving" indeterminate size="16" width="2" color="white" />
                        {{ editMode ? 'עדכן' : 'צור קופון' }}
                    </button>
                </div>
            </v-card>
        </v-dialog>

        <!-- Delete Confirmation Dialog -->
        <v-dialog v-model="deleteDialog" max-width="440">
            <v-card class="modern-dialog-card">
                <div class="modern-dialog-header">
                    <div class="modern-dialog-icon-wrap icon-danger">
                        <v-icon size="24" color="white">mdi-delete-alert-outline</v-icon>
                    </div>
                    <h3 class="modern-dialog-title">מחיקת קופון</h3>
                </div>

                <div class="modern-dialog-body">
                    <p class="delete-message">האם אתה בטוח שברצונך למחוק את הקופון?</p>
                    <div class="delete-highlight">
                        <strong>{{ couponToDelete?.name }}</strong>
                        <span class="delete-code">{{ couponToDelete?.code }}</span>
                    </div>
                    <p class="delete-note">לקוחות שכבר משתמשים בקופון ימשיכו ליהנות מההנחה.</p>
                </div>

                <div class="modern-dialog-actions">
                    <button class="dialog-btn btn-cancel" @click="deleteDialog = false">ביטול</button>
                    <button class="dialog-btn btn-danger" @click="deleteCoupon" :disabled="saving">
                        <v-progress-circular v-if="saving" indeterminate size="16" width="2" color="white" />
                        מחק
                    </button>
                </div>
            </v-card>
        </v-dialog>
    </v-container>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useSnackbar } from '@/composables/useSnackbar'
import { fetchApi } from '@/plugins/axios'

const { showSnackbar } = useSnackbar()

const copiedCode = ref(null)

const fallbackCopy = (code) => {
    const el = document.createElement('textarea')
    el.value = code
    el.style.position = 'fixed'
    el.style.opacity = '0'
    document.body.appendChild(el)
    el.focus()
    el.select()
    try {
        document.execCommand('copy')
        copiedCode.value = code
        setTimeout(() => { copiedCode.value = null }, 2000)
        showSnackbar(`קוד ${code} הועתק`, 'success')
    } catch {
        showSnackbar('שגיאה בהעתקה', 'error')
    }
    document.body.removeChild(el)
}

const copyCode = (code) => {
    if (navigator.clipboard?.writeText) {
        navigator.clipboard.writeText(code)
            .then(() => {
                copiedCode.value = code
                setTimeout(() => { copiedCode.value = null }, 2000)
                showSnackbar(`קוד ${code} הועתק`, 'success')
            })
            .catch(() => fallbackCopy(code))
    } else {
        fallbackCopy(code)
    }
}

// State
const coupons = ref([])
const loading = ref(false)
const search = ref('')
const dialog = ref(false)
const deleteDialog = ref(false)
const editMode = ref(false)
const saving = ref(false)
const formRef = ref(null)
const couponToDelete = ref(null)

// Form Data
const formData = ref({
    name: '',
    code: '',
    discount_percent: null,
    expires_at: '',
    is_active: true
})

// Table Headers
const headers = [
    { title: 'שם', key: 'name', align: 'start' },
    { title: 'קוד', key: 'code', align: 'start' },
    { title: 'הנחה', key: 'discount_percent', align: 'start' },
    { title: 'תפוגה', key: 'expires_at', align: 'start' },
    { title: 'שימושים', key: 'usage_count', align: 'start' },
    { title: 'סטטוס', key: 'is_active', align: 'start' },
    { title: 'פעולות', key: 'actions', align: 'start', sortable: false }
]

// Computed
const isFormValid = computed(() => {
    return formData.value.name.trim().length > 0
        && formData.value.code.trim().length > 0
        && formData.value.discount_percent > 0
        && formData.value.discount_percent <= 100
})

const filteredCoupons = computed(() => {
    if (!search.value) return coupons.value
    const query = search.value.toLowerCase()
    return coupons.value.filter(c =>
        c.name.toLowerCase().includes(query) ||
        c.code.toLowerCase().includes(query)
    )
})

// Helpers
const isExpired = (dateStr) => {
    if (!dateStr) return false
    return new Date(dateStr) < new Date()
}

const formatDate = (dateStr) => {
    if (!dateStr) return ''
    return new Date(dateStr).toLocaleDateString('he-IL')
}

// Methods
const fetchCoupons = async () => {
    loading.value = true
    try {
        const response = await fetchApi('api/admin/coupons')
        if (response.status) {
            coupons.value = response.data || []
        } else {
            showSnackbar('שגיאה בטעינת קופונים', 'error')
        }
    } catch (error) {
        console.error('Error fetching coupons:', error)
        showSnackbar('שגיאה בטעינת קופונים', 'error')
    } finally {
        loading.value = false
    }
}

const openCreateDialog = () => {
    editMode.value = false
    formData.value = {
        name: '',
        code: '',
        discount_percent: null,
        expires_at: '',
        is_active: true
    }
    dialog.value = true
}

const openEditDialog = (coupon) => {
    editMode.value = true
    formData.value = {
        id: coupon.id,
        name: coupon.name,
        code: coupon.code,
        discount_percent: parseFloat(coupon.discount_percent),
        expires_at: coupon.expires_at ? coupon.expires_at.split(' ')[0] : '',
        is_active: coupon.is_active == 1 || coupon.is_active === true
    }
    dialog.value = true
}

const closeDialog = () => {
    dialog.value = false
}

const saveCoupon = async () => {
    if (!isFormValid.value) {
        showSnackbar('יש למלא את כל השדות הנדרשים', 'error')
        return
    }

    saving.value = true
    try {
        const endpoint = editMode.value
            ? `api/admin/coupons/${formData.value.id}`
            : 'api/admin/coupons'

        const method = editMode.value ? 'PUT' : 'POST'

        const payload = {
            name: formData.value.name,
            code: formData.value.code,
            discount_percent: formData.value.discount_percent,
            expires_at: formData.value.expires_at
                ? formData.value.expires_at + ' 23:59:59'
                : null,
            is_active: formData.value.is_active ? 1 : 0
        }

        const response = await fetchApi(endpoint, { method, data: payload })

        if (response.status) {
            showSnackbar(
                editMode.value ? 'הקופון עודכן בהצלחה' : 'הקופון נוצר בהצלחה',
                'success'
            )
            closeDialog()
            await fetchCoupons()
        } else {
            showSnackbar(response.message || 'שגיאה בשמירת קופון', 'error')
        }
    } catch (error) {
        console.error('Error saving coupon:', error)
        showSnackbar('שגיאה בשמירת קופון', 'error')
    } finally {
        saving.value = false
    }
}

const confirmDelete = (coupon) => {
    couponToDelete.value = coupon
    deleteDialog.value = true
}

const deleteCoupon = async () => {
    if (!couponToDelete.value) return

    saving.value = true
    try {
        const response = await fetchApi(`api/admin/coupons/${couponToDelete.value.id}`, {
            method: 'DELETE'
        })

        if (response.status) {
            showSnackbar('הקופון נמחק בהצלחה', 'success')
            deleteDialog.value = false
            couponToDelete.value = null
            await fetchCoupons()
        } else {
            showSnackbar(response.message || 'שגיאה במחיקת קופון', 'error')
        }
    } catch (error) {
        console.error('Error deleting coupon:', error)
        showSnackbar('שגיאה במחיקת קופון', 'error')
    } finally {
        saving.value = false
    }
}

// Initialize
onMounted(() => {
    fetchCoupons()
})
</script>

<style scoped>
.coupons-table-container {
    padding: 0;
}

.search-field {
    max-width: 500px;
}

.add-btn {
    min-width: 200px;
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0.3px;
    height: 48px;
    border-radius: 10px;
    font-size: 15px;
    background: var(--main-gradient);
    transition: all 0.3s ease;
}

.add-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(76, 175, 80, 0.4);
}

.code-chip {
    cursor: pointer;
    transition: all 0.2s ease;
    user-select: none;
}

.code-chip:hover {
    transform: translateY(-1px);
    box-shadow: 0 3px 8px rgba(99, 102, 241, 0.25);
}

.cursor-pointer {
    cursor: pointer;
}

.modern-dialog-card {
    border-radius: 20px !important;
    overflow: hidden;
    direction: rtl;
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

.icon-primary {
    background: var(--main-gradient);
}

.icon-warning {
    background: linear-gradient(135deg, #ff9800 0%, #e65100 100%);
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

.modern-field :deep(.v-field) {
    border-radius: 10px;
    font-size: 14px;
    background: #f8f9fa;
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
    background: #e4e7ec;
    color: #333;
}

.btn-primary {
    background: var(--main-gradient);
    color: white;
    box-shadow: 0 3px 10px rgba(42, 178, 82, 0.35);
}

.btn-primary:not(:disabled):hover {
    transform: translateY(-1px);
    box-shadow: 0 5px 16px rgba(42, 178, 82, 0.45);
}

.btn-primary:disabled {
    opacity: 0.65;
    cursor: not-allowed;
}

.btn-danger {
    background: linear-gradient(135deg, #f64e60 0%, #c0392b 100%);
    color: white;
    box-shadow: 0 3px 10px rgba(246, 78, 96, 0.35);
}

.btn-danger:not(:disabled):hover {
    transform: translateY(-1px);
    box-shadow: 0 5px 16px rgba(246, 78, 96, 0.45);
}

.btn-danger:disabled {
    opacity: 0.65;
    cursor: not-allowed;
}

/* Delete dialog content */
.delete-message {
    font-size: 15px;
    color: #444;
    margin: 0 0 12px;
}

.delete-highlight {
    background: #f8f9fa;
    border: 1px solid #e0e4e8;
    border-radius: 10px;
    padding: 12px 16px;
    margin-bottom: 12px;
    display: flex;
    align-items: center;
    gap: 10px;
}

.delete-code {
    background: #eef0f5;
    border-radius: 6px;
    padding: 2px 8px;
    font-size: 13px;
    color: #555;
    font-family: monospace;
}

.delete-note {
    font-size: 13px;
    color: #888;
    margin: 0;
}
</style>
