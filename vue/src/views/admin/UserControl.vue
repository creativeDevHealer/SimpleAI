<template>
    <v-container class="user-control-container py-6">
        <!-- Back + title -->
        <div class="d-flex align-center mb-5">
            <v-btn variant="text" icon="mdi-arrow-right" density="comfortable" @click="goBack" />
            <span class="text-body-2 text-grey mr-1 cursor-pointer" @click="goBack">משתמשים</span>
            <v-icon size="14" class="text-grey mx-1">mdi-chevron-left</v-icon>
            <span class="text-body-2 font-weight-medium">{{ overview ? (overview.name || overview.email) : 'בקרת משתמש'
                }}</span>
        </div>

        <!-- Loading overview -->
        <div v-if="loadingOverview" class="d-flex justify-center py-12">
            <v-progress-circular indeterminate color="primary" />
        </div>

        <template v-else-if="overview">
            <!-- Basic info card -->
            <v-card class="mb-5 user-info-card" variant="outlined" rounded="lg">
                <div class="pa-5">
                    <!-- Top row: avatar + name + status -->
                    <div class="d-flex align-start">
                        <v-avatar color="primary" variant="tonal" size="52" class="ml-4 flex-shrink-0">
                            <v-icon size="26">mdi-account</v-icon>
                        </v-avatar>
                        <div class="flex-grow-1">
                            <div class="d-flex align-center gap-2 flex-wrap">
                                <span class="text-h6 font-weight-semibold">{{ overview.name || overview.email }}</span>
                                <v-chip :color="statusColor(overview.status)" size="x-small" variant="tonal"
                                    class="mr-1">
                                    {{ statusText(overview.status) }}
                                </v-chip>
                                <span class="text-caption text-grey">#{{ overview.id }}</span>
                            </div>
                            <div v-if="overview.company" class="text-body-2 text-grey-darken-1 mt-0.5">
                                <v-icon size="14" class="ml-1 text-grey">mdi-domain</v-icon>{{ overview.company }}
                            </div>
                        </div>
                    </div>

                    <v-divider class="my-4" />

                    <!-- Contact row + stats -->
                    <div class="d-flex flex-wrap align-center" style="gap: 24px;">
                        <!-- Contact fields -->
                        <div class="d-flex flex-column" style="gap: 6px; min-width: 220px;">
                            <div v-for="f in contactFields" :key="f.label" class="d-flex align-center">
                                <v-icon size="16" class="ml-2 text-grey">{{ f.icon }}</v-icon>
                                <span class="text-caption text-grey ml-1">{{ f.label }}:</span>
                                <span class="text-body-2 mr-1">{{ f.value }}</span>
                            </div>
                        </div>

                        <v-divider vertical class="d-none d-sm-flex" />

                        <!-- Stats counters -->
                        <div class="d-flex flex-wrap" style="gap: 20px;">
                            <div class="stat-box text-center">
                                <div class="text-h5 font-weight-bold text-primary">{{ overview.reports_count ?? 0 }}
                                </div>
                                <div class="text-caption text-grey">דוחות</div>
                            </div>
                            <div class="stat-box text-center">
                                <div class="text-h5 font-weight-bold text-secondary">{{ overview.employees_count ?? 0 }}
                                </div>
                                <div class="text-caption text-grey">עובדים</div>
                            </div>
                        </div>
                    </div>
                </div>
            </v-card>

            <!-- Tabs -->
            <v-tabs v-model="activeTab" color="primary" density="comfortable" class="mb-4">
                <v-tab value="reports">
                    <v-icon size="18" class="ml-2">mdi-file-document-multiple-outline</v-icon>
                    דוחות
                </v-tab>
                <v-tab value="employees" disabled>
                    <v-icon size="18" class="ml-2">mdi-account-group-outline</v-icon>
                    עובדים
                </v-tab>
                <v-tab value="payments" disabled>
                    <v-icon size="18" class="ml-2">mdi-credit-card-outline</v-icon>
                    תשלומים
                </v-tab>
            </v-tabs>

            <v-window v-model="activeTab">
                <v-window-item value="reports">
                    <UserControlReportsTab :user-id="userId" />
                </v-window-item>
                <v-window-item value="employees">
                    <div class="d-flex flex-column align-center py-12 text-grey">
                        <v-icon size="48" class="mb-3">mdi-account-group-outline</v-icon>
                        <span class="text-body-2">בקרוב</span>
                    </div>
                </v-window-item>
                <v-window-item value="payments">
                    <div class="d-flex flex-column align-center py-12 text-grey">
                        <v-icon size="48" class="mb-3">mdi-credit-card-outline</v-icon>
                        <span class="text-body-2">בקרוב</span>
                    </div>
                </v-window-item>
            </v-window>
        </template>

        <!-- Not found -->
        <v-alert v-else type="error" variant="tonal" class="mt-4">
            המשתמש לא נמצא
        </v-alert>
    </v-container>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { fetchApi } from '@/plugins/axios'
import { useSnackbar } from '@/composables/useSnackbar'
import UserControlReportsTab from '@/components/admin/UserControlReportsTab.vue'

const route = useRoute()
const router = useRouter()
const { showSnackbar } = useSnackbar()

const userId = route.params.userId
const activeTab = ref('reports')
const loadingOverview = ref(false)
const overview = ref(null)

const contactFields = computed(() => {
    if (!overview.value) return []
    return [
        { label: 'אימייל', icon: 'mdi-email-outline', value: overview.value.email || '—' },
        { label: 'טלפון', icon: 'mdi-phone-outline', value: overview.value.phone || '—' },
        { label: 'הרשמה', icon: 'mdi-calendar-outline', value: formatDate(overview.value.registered_at) },
    ]
})

const fetchOverview = async () => {
    loadingOverview.value = true
    try {
        const res = await fetchApi(`/api/admin/user-control/${userId}/overview`, { method: 'GET' })
        if (res?.status === true) {
            overview.value = res.data
        } else {
            overview.value = null
            showSnackbar(res?.message || 'שגיאה בטעינת נתוני המשתמש', 'error')
        }
    } catch (err) {
        console.error('Failed to fetch overview:', err)
        overview.value = null
        showSnackbar('שגיאה בטעינת נתוני המשתמש', 'error')
    } finally {
        loadingOverview.value = false
    }
}

const goBack = () => router.push({ name: 'AdminUsers' })

const formatDate = (value) => {
    if (!value) return '—'
    const d = new Date(String(value).replace(' ', 'T'))
    if (isNaN(d.getTime())) return value
    return d.toLocaleDateString('he-IL')
}

const statusText = (status) => {
    switch (status) {
        case 'active': return 'פעיל'
        case 'pending': return 'ממתין'
        case 'blocked': return 'חסום'
        default: return status || '—'
    }
}

const statusColor = (status) => {
    switch (status) {
        case 'active': return 'green'
        case 'pending': return 'orange'
        case 'blocked': return 'red'
        default: return 'grey'
    }
}

onMounted(fetchOverview)
</script>

<style scoped>
.stat-box {
    min-width: 60px;
}
</style>
