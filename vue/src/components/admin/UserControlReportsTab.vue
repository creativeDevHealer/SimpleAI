<template>
    <div class="w-100">
        <!-- Toolbar: title + refresh -->
        <div class="d-flex align-center justify-space-between mb-3">
            <span class="text-subtitle-1 font-weight-medium">דוחות</span>
            <v-btn variant="text" size="small" prepend-icon="mdi-refresh" :loading="loading" @click="refresh">
                רענון
            </v-btn>
        </div>

        <v-data-table-server :headers="headers" :items="items" :items-length="total" :loading="loading"
            :items-per-page="perPage" :page="page" :items-per-page-options="perPageOptions"
            class="table table-admin w-100" density="comfortable" @update:options="onOptionsUpdate">
            <!-- Created date -->
            <template #item.created_at="{ item }">
                {{ formatDate(item.created_at) }}
            </template>

            <!-- Status -->
            <template #item.status="{ item }">
                <v-chip :color="statusColor(item.status)" size="small" variant="tonal">
                    {{ statusText(item.status) }}
                </v-chip>
            </template>

            <!-- Counts -->
            <template #item.issues_count="{ item }">{{ item.issues_count }}</template>
            <template #item.categories_count="{ item }">{{ item.categories_count }}</template>
            <template #item.images_count="{ item }">{{ item.images_count }}</template>

            <!-- Actions -->
            <template #item.actions="{ item }">
                <v-menu location="bottom end">
                    <template #activator="{ props }">
                        <v-btn icon="mdi-dots-vertical" variant="text" size="small" v-bind="props" />
                    </template>
                    <v-list density="compact">
                        <v-list-item prepend-icon="mdi-file-pdf-box" title="הפקה (טסט)" subtitle="PDF יישלח אליך במייל"
                            :disabled="actionBusy === item.uuid" @click="openGenerateDialog(item)" />
                        <v-list-item prepend-icon="mdi-email-fast-outline" title="שליחת מייל בדיקה"
                            subtitle="בחר כתובת יעד" :disabled="actionBusy === item.uuid"
                            @click="openSendEmail(item)" />
                    </v-list>
                </v-menu>
            </template>

            <!-- Empty state -->
            <template #no-data>
                <div class="d-flex flex-column align-center py-8 text-grey">
                    <v-icon size="48" class="mb-2">mdi-file-document-outline</v-icon>
                    <span>אין דוחות להצגה</span>
                </div>
            </template>

            <!-- Loading -->
            <template #loading>
                <v-skeleton-loader type="table-row@5" />
            </template>
        </v-data-table-server>

        <!-- Email selection dialog (Generate + Send Test Email) -->
        <BasePopup v-model="showEmailDialog" :title="dialogTitle" width="500">
            <div class="pa-2">
                <v-alert type="warning" variant="tonal" density="compact" class="mb-4">
                    <span class="text-body-2">
                        פעולת טסט בלבד — ה-PDF ישלח לכתובת שתבחר <strong>ולא</strong> ללקוח.
                        נתוני הלקוח לא ישתנו.
                    </span>
                </v-alert>
                <v-text-field v-model="emailInput" label="כתובת מייל לקבלת ה-PDF" type="email" variant="outlined"
                    density="compact" prepend-inner-icon="mdi-email-outline" hide-details autofocus />
                <div class="d-flex justify-end mt-4">
                    <v-btn variant="text" class="mr-2" @click="showEmailDialog = false">ביטול</v-btn>
                    <v-btn color="primary" :loading="sending" @click="onSendEmail">שליחה</v-btn>
                </div>
            </div>
        </BasePopup>
    </div>
</template>

<script setup>
import { ref } from 'vue'
import { fetchApi } from '@/plugins/axios'
import { useSnackbar } from '@/composables/useSnackbar'
import { useAuthStore } from '@/stores/auth'
import BasePopup from '@/components/BasePopup.vue'

const props = defineProps({
    userId: { type: [Number, String], required: true },
})

const { showSnackbar } = useSnackbar()
const authStore = useAuthStore()

const headers = [
    { title: 'שם הדוח', value: 'title', sortable: false, align: 'start' },
    { title: 'תאריך יצירה', value: 'created_at', sortable: false, align: 'start' },
    { title: 'סטטוס', value: 'status', sortable: false, align: 'start' },
    { title: 'תקלות', value: 'issues_count', sortable: false, align: 'start' },
    { title: 'קטגוריות', value: 'categories_count', sortable: false, align: 'start' },
    { title: 'תמונות', value: 'images_count', sortable: false, align: 'start' },
    { title: 'פעולות', value: 'actions', sortable: false, align: 'end' },
]

const perPageOptions = [
    { value: 10, title: '10' },
    { value: 20, title: '20' },
    { value: 50, title: '50' },
]

const items = ref([])
const total = ref(0)
const page = ref(1)
const perPage = ref(20)
const loading = ref(false)

const actionBusy = ref(null)
const showEmailDialog = ref(false)
const dialogTitle = ref('שליחת מייל בדיקה')
const emailInput = ref('')
const sending = ref(false)
const selectedReport = ref(null)

const fetchReports = async () => {
    loading.value = true
    try {
        const res = await fetchApi(
            `/api/admin/user-control/${props.userId}/reports?page=${page.value}&perPage=${perPage.value}`,
            { method: 'GET' }
        )
        if (res?.status === true) {
            items.value = res.data.items || []
            total.value = res.data.total || 0
        } else {
            showSnackbar(res?.message || 'שגיאה בטעינת הדוחות', 'error')
        }
    } catch (err) {
        console.error('Failed to fetch reports:', err)
        showSnackbar('שגיאה בטעינת הדוחות', 'error')
    } finally {
        loading.value = false
    }
}

// v-data-table-server drives fetching via options (page / itemsPerPage)
const onOptionsUpdate = ({ page: newPage, itemsPerPage }) => {
    page.value = newPage || 1
    perPage.value = itemsPerPage || 20
    fetchReports()
}

const refresh = () => fetchReports()

// "הפקה (טסט)" — פותח דיאלוג עם מייל האדמין כברירת מחדל
const openGenerateDialog = (item) => {
    selectedReport.value = item
    emailInput.value = authStore.user?.email || ''
    dialogTitle.value = 'הפקת דוח (טסט) — שלח אליי'
    showEmailDialog.value = true
}

const openSendEmail = (item) => {
    selectedReport.value = item
    emailInput.value = ''
    dialogTitle.value = 'שליחת מייל בדיקה'
    showEmailDialog.value = true
}

const onSendEmail = async () => {
    const email = (emailInput.value || '').trim()
    if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        showSnackbar('כתובת מייל לא תקינה', 'warning')
        return
    }
    sending.value = true
    try {
        const res = await fetchApi(
            `/api/admin/user-control/${props.userId}/reports/${selectedReport.value.uuid}/send-test-email`,
            { method: 'POST', data: { email } }
        )
        if (res?.status === true) {
            showSnackbar(res.message || 'ההפקה נכנסה לתור', 'success')
            showEmailDialog.value = false
        } else {
            showSnackbar(res?.message || 'השליחה נכשלה', 'error')
        }
    } catch (err) {
        console.error('Send test email failed:', err)
        showSnackbar('השליחה נכשלה', 'error')
    } finally {
        sending.value = false
    }
}

const formatDate = (value) => {
    if (!value) return '-'
    const d = new Date(value.replace(' ', 'T'))
    if (isNaN(d.getTime())) return value
    return d.toLocaleDateString('he-IL')
}

const statusText = (status) => {
    switch (status) {
        case 'completed': return 'הופק'
        case 'draft': return 'טיוטה'
        case 'in_progress': return 'בעבודה'
        default: return status || '-'
    }
}

const statusColor = (status) => {
    switch (status) {
        case 'completed': return 'green'
        case 'draft': return 'grey'
        case 'in_progress': return 'orange'
        default: return 'blue-grey'
    }
}
</script>
