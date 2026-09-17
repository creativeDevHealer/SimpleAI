<template>
    <v-bottom-navigation v-model="activeTab" app :style="navigationStyle" class="bottom-nav" bg-color="white">
        <v-btn value="home" @click="navigateTo('/')">
            <v-icon>mdi-home-outline</v-icon>
            <span>{{ $t('nav.home') }}</span>
        </v-btn>

        <v-btn value="reports" @click="navigateTo('/my-reports')">
            <v-icon>mdi-file-document-outline</v-icon>
            <span>{{ $t('nav.reports') }}</span>
        </v-btn>

        <v-btn value="create" @click="navigateTo('/report/select-type')" class="create-btn">
            <div class="create-icon-wrapper">
                <v-icon size="x-large" color="white">mdi-clipboard-text-outline</v-icon>
            </div>
            <span>{{ $t('nav.create') }}</span>
        </v-btn>

        <v-btn value="profile" @click="navigateWithPermission('/profile', authStore.canViewProfile)">
            <v-icon>mdi-account-outline</v-icon>
            <span>{{ $t('nav.profile') }}</span>
        </v-btn>

        <v-btn value="schedule" @click="navigateWithPermission('/settings', canAccessSettings)">
            <v-icon>mdi-cog-outline</v-icon>
            <span>{{ $t('nav.reportSettings') }}</span>
        </v-btn>

    </v-bottom-navigation>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { useSnackbar } from '@/composables/useSnackbar'

const { t } = useI18n()
const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()
const { showSnackbar } = useSnackbar()

// Only users with at least one org-management permission can access settings
const canAccessSettings = computed(() =>
    authStore.canControlHeader ||
    authStore.canManageEmployees ||
    authStore.canManageRoles ||
    authStore.isAdmin
)

// Props
const props = defineProps({
    bottomInset: {
        type: Number,
        default: 0
    }
})

// Active tab tracking
const activeTab = ref('home')

// Navigation style with safe area
const navigationStyle = computed(() => ({
    paddingBottom: props.bottomInset > 0 ? `${props.bottomInset}px` : '0px',
    height: `${70 + props.bottomInset}px`
}))

// Update active tab based on route
watch(() => route.path, (newPath) => {
    if (newPath === '/') activeTab.value = 'home'
    else if (newPath.startsWith('/my-reports')) activeTab.value = 'reports'
    else if (newPath.startsWith('/report/select-type')) activeTab.value = 'create'
    else if (newPath.startsWith('/report/base-info')) activeTab.value = 'create'
    else if (newPath.startsWith('/settings') || newPath.startsWith('/report-settings')) activeTab.value = 'schedule'
    else if (newPath.startsWith('/profile')) activeTab.value = 'profile'
}, { immediate: true })

// Navigation method
const navigateTo = (path) => {
    if (route.path !== path) {
        router.push(path)
    }
}

// Navigate only if permitted, otherwise show toast
const navigateWithPermission = (path, hasPermission) => {
    if (!hasPermission) {
        showSnackbar(t('nav.noPermission'), 'warning')
        return
    }
    navigateTo(path)
}
</script>

<style scoped>
.bottom-nav {
    box-shadow: 0 -2px 10px rgba(0, 0, 0, 0.08);
    border-top: 1px solid #f0f0f0;
    overflow: visible;
}

/* Five equal items that always fit the screen: Vuetify's own 80px minimum per
   item overflows narrow phones and cuts off the first and last item. */
.bottom-nav :deep(.v-bottom-navigation__content > .v-btn) {
    flex: 1 1 0;
    min-width: 0;
    max-width: 120px;
    letter-spacing: 0;
}

.bottom-nav :deep(.v-btn__content) {
    max-width: 100%;
}

.v-btn {
    flex-direction: column;
    height: 100%;
    padding: 4px 2px;
    color: #667171;
    min-width: 0;
}

.v-btn span {
    display: block;
    max-width: 100%;
    font-size: clamp(9.5px, 2.9vw, 11px);
    margin-top: 2px;
    font-weight: 400;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.v-btn .v-icon {
    font-size: 24px;
}

/* Create button - center button with large circle */
.create-btn {
    position: relative;
}

.create-icon-wrapper {
    width: 56px;
    height: 56px;
    border-radius: 50%;
    background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 2px 10px rgb(34 197 94 / 47%);
    border: 2px solid white;
    margin-bottom: 4px;
    margin-top: -39px;

}

.create-btn span {
    color: #22c55e;
    font-weight: 500;
}

/* Active state styling */
.v-btn--active {
    color: #22c55e !important;
}

.v-btn--active span {
    color: #22c55e;
    font-weight: 500;
}

.v-btn--active .v-icon {
    color: #22c55e;
}

.v-btn:focus {
    outline: none;
}

/* Keep create button always with gradient */
.create-btn .v-icon {
    color: white !important;
}

.create-btn span {
    color: #22c55e !important;
}
</style>
