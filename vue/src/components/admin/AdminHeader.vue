<template>
    <header color="white" class="admin-header" dense>
        <div class="header-content">
            <!-- Left side: Menu + Logo -->
            <div class="header-left d-flex align-center">
                <!-- Toggle button for mobile -->
                <v-btn icon variant="text" class="d-lg-none menu-btn" @click="$emit('toggle-sidebar')">
                    <v-icon>mdi-menu</v-icon>
                </v-btn>

                <!-- Logo / Title - Site Link -->
                <v-chip color="blue" text-color="white" class="logo-chip" @click="$router.push('/')">
                    <v-icon small class="ml-1">mdi-web</v-icon>
                    <span class="brand">inspectoAI</span>
                </v-chip>

                <!-- PDF Test Link -->
                <v-chip color="purple" text-color="white" class="logo-chip " @click="openPdfTest">
                    <v-icon small class="ml-1">mdi-file-pdf-box</v-icon>
                    <span class="brand d-none d-sm-inline">בדיקת PDF</span>
                </v-chip>

                <!-- Manual Cron Run -->
                <v-chip color="teal" text-color="white" class="logo-chip ml-2" @click="runCronManually">
                    <v-icon small class="ml-1">mdi-clock-fast</v-icon>
                    <span class="brand d-none d-sm-inline">הרצת קרון</span>
                </v-chip>
            </div>

            <!-- Center: Stats -->
            <div class="header-center d-flex align-center justify-center">
                <div class="stat">
                    <div class="stat-value">{{ usersCountDisplay }}</div>
                    <div class="stat-label">משתמשים</div>
                </div>
                <div class="stat mr-3 mr-md-4">
                    <div class="stat-value">{{ reportsCountDisplay }}</div>
                    <div class="stat-label">דוחות</div>
                </div>
            </div>

            <!-- Right side: Admin badge + Logout -->
            <div class="header-right d-flex align-center justify-end">
                <!-- Admin badge - desktop only -->
                <div class="admin-badge ml-3 d-none d-md-flex">
                    <v-icon small class="ml-1">mdi-shield-account</v-icon>
                    <span class="admin-text">אדמין</span>
                </div>

                <!-- Logout button -->
                <v-btn color="orange" variant="flat" class="logout-btn" @click="onLogout">
                    <v-icon small>mdi-logout</v-icon>
                    <span class="d-none d-sm-inline mr-1">יציאה</span>
                </v-btn>
            </div>
        </div>
    </header>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { fetchApi } from '@/plugins/axios'
import { getApiBaseUrl } from '@/config/baseUrl'

const router = useRouter()
const auth = useAuthStore()

// header quick stats
const usersCount = ref(0)
const reportsCount = ref(0)
const headerLoading = ref(false)
const headerError = ref('')

const usersCountDisplay = computed(() => headerLoading.value ? '...' : Number(usersCount.value).toLocaleString())
const reportsCountDisplay = computed(() => headerLoading.value ? '...' : Number(reportsCount.value).toLocaleString())

async function loadHeaderStats() {
    headerLoading.value = true
    headerError.value = ''
    try {
        const [usersResp, reportsResp] = await Promise.all([
            fetchApi('api/users', { method: 'GET' }),
            fetchApi('api/reports', { method: 'GET' }),
        ])

        // extract payloads
        const usersPayload = (usersResp && usersResp.data !== undefined) ? usersResp.data : usersResp
        const reportsPayload = (reportsResp && reportsResp.data !== undefined) ? reportsResp.data : reportsResp

        usersCount.value = extractCount(usersPayload)
        reportsCount.value = extractCount(reportsPayload)
    } catch (err) {
        console.error('Failed to load header stats', err)
        headerError.value = err && err.message ? err.message : String(err)
    } finally {
        headerLoading.value = false
    }
}

function extractCount(payload) {
    if (payload == null) return 0
    if (typeof payload === 'number') return payload
    if (Array.isArray(payload)) return payload.length
    if (typeof payload === 'object') {
        if (typeof payload.total === 'number') return payload.total
        if (typeof payload.count === 'number') return payload.count
        if (Array.isArray(payload.data)) return payload.data.length
        if (payload.meta && typeof payload.meta.total === 'number') return payload.meta.total
        try {
            const vals = Object.values(payload)
            for (const v of vals) if (typeof v === 'number') return v
        } catch (e) { }
    }
    return 0
}

const onLogout = async () => {
    auth.logout();
}

const openPdfTest = () => {
    const token = auth.token
    window.open(`${getApiBaseUrl()}/pdf/test?token=${encodeURIComponent(token || '')}`, '_blank')
}

const runCronManually = () => {
    window.open(`${getApiBaseUrl()}/cron/charge-subscriptions?token=csec_jgFSrtFQX5X2MdawhawNyLtmb5MEjP`, '_blank')
}

onMounted(() => {
    loadHeaderStats()
})
</script>

<style scoped>
.admin-header {
    border-bottom: 1px solid rgba(18, 18, 18, 0.04);
    background: #ffffff;
    padding: 8px 16px;
    min-height: 64px;
}

.header-content {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr;
    align-items: center;
    gap: 8px;
    width: 100%;
}

.header-left {
    justify-self: start;
    gap: 8px;
}

.header-center {
    justify-self: center;
}

.header-right {
    justify-self: end;
}

.menu-btn {
    margin: 0;
}

.logo-chip {
    font-weight: 500;
    cursor: pointer;
    transition: background-color 0.2s;
    padding: 4px 10px;
    height: 32px;
}

.logo-chip:hover {
    background-color: #2196f2;
    color: white !important;
}

.logo-chip .brand {
    font-size: 0.85rem;
    line-height: 1;
    font-weight: 600;
}

/* center quick stats (subtle) */
.stat {
    text-align: center;
}

.stat-value {
    font-weight: 700;
    font-size: 0.95rem;
    line-height: 1.2;
}

.stat-label {
    font-size: 0.9rem;
    color: #6b7280;
    line-height: 1;
}

/* admin badge */
.admin-badge {
    display: flex;
    align-items: center;
    background: #f3fdf6;
    border-radius: 8px;
    padding: 6px 10px;
    color: #065f46;
    font-weight: 600;
    font-size: 0.85rem;
}

.logout-btn {
    font-weight: 600;
    border-radius: 8px;
    padding: 6px 12px;
    height: 36px;
    text-transform: none;
    letter-spacing: normal;
}

/* Mobile optimizations */
@media (max-width: 599px) {
    .header-content {
        gap: 4px;
    }

    .stat-value {
        font-size: 0.8rem;
    }

    .stat-label {
        font-size: 0.65rem;
    }

    .logo-chip {
        font-size: 0.75rem;
        padding: 2px 8px;
        height: 28px;
    }

    .logout-btn {
        padding: 4px 8px;
        min-width: 36px;
        height: 32px;
    }

    .menu-btn {
        width: 36px;
        height: 36px;
    }
}

/* responsive tweaks */
@media (max-width: 960px) {
    .user-info {
        display: none !important;
    }
}
</style>
