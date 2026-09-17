<template>
    <v-container class="profile-container">
        <!-- Offline Alert -->
        <v-alert v-if="!isOnline" type="warning" variant="tonal" class="mb-4 offline-alert">
            <div class="d-flex align-center gap-2">
                <v-icon>mdi-wifi-off</v-icon>
                <div>
                    <div class="font-weight-bold">{{ $t('profile.offlineMode') }}</div>
                    <div class="text-caption">{{ $t('profile.offlineModeDesc') }}</div>
                </div>
            </div>
        </v-alert>

        <v-card class="profile-card" elevation="0">
            <!-- Header -->
            <div class="page-header">
                <v-avatar size="46" class="profile-avatar mb-1">
                    <img v-if="user.organization_logo" :src="getImgUrl(user.organization_logo)" alt="Organization Logo"
                        style="width: 100%; height: 100%; object-fit: cover;" />
                    <v-icon v-else size="40" color="white">mdi-account</v-icon>
                </v-avatar>
                <h1 class="page-title">{{ user.name }}</h1>
                <p class="page-subtitle">{{ user.email }}</p>
            </div>

            <!-- Reports Counter -->
            <div class="info-section mb-4">
                <div class="info-card">
                    <div class="info-icon-wrapper">
                        <v-icon size="32" color="white">mdi-file-document-multiple</v-icon>
                    </div>
                    <div class="info-content">
                        <div class="info-label">{{ $t('profile.reportsCounter') }}</div>

                        <!-- Progress Bar with Numbers -->
                        <div class="progress-wrapper">
                            <span class="usage-number">{{ pdfUsage.monthly_count }}</span>
                            <v-progress-linear :model-value="pdfUsage.usage_percent" :color="progressBarColor"
                                bg-color="rgba(255,255,255,0.25)" height="10" rounded
                                class="progress-bar-wrapper"></v-progress-linear>
                            <span class="limit-number">{{ pdfUsage.is_unlimited ? '∞' : pdfUsage.monthly_limit
                                }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Contact Information -->
            <div class="form-group">
                <!-- Cell Phone -->
                <div v-if="!user.organization_id" class="info-item">
                    <div class="info-item-header">
                        <v-icon size="20" color="secondary">mdi-cellphone</v-icon>
                        <span class="info-item-title">{{ $t('profile.cellPhone') }}</span>
                    </div>
                    <div class="info-item-value">{{ user.phone_mobile || $t('profile.notProvided') }}</div>
                </div>

                <!-- Phone -->
                <div class="info-item">
                    <div class="info-item-header">
                        <v-icon size="20" color="secondary">mdi-phone</v-icon>
                        <span class="info-item-title">{{ $t('profile.phone') }}</span>
                    </div>
                    <div class="info-item-value">{{ user.phone || $t('profile.notProvided') }}</div>
                </div>

                <!-- Website -->
                <div v-if="!user.organization_id" class="info-item">
                    <div class="info-item-header">
                        <v-icon size="20" color="secondary">mdi-web</v-icon>
                        <span class="info-item-title">{{ $t('profile.website') }}</span>
                    </div>
                    <div class="info-item-value">{{ user.website_url || $t('profile.notProvided') }}</div>
                </div>

                <!-- Address -->
                <div v-if="!user.organization_id" class="info-item">
                    <div class="info-item-header">
                        <v-icon size="20" color="secondary">mdi-map-marker</v-icon>
                        <span class="info-item-title">{{ $t('profile.address') }}</span>
                    </div>
                    <div class="info-item-value">{{ user.organization?.address || user.organization_address ||
                        $t('profile.notProvided') }}</div>
                </div>

                <!-- Email -->
                <div class="info-item">
                    <div class="info-item-header">
                        <v-icon size="20" color="secondary">mdi-email</v-icon>
                        <span class="info-item-title">{{ $t('profile.email') }}</span>
                    </div>
                    <div class="info-item-value">{{ user.email }}</div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="action-buttons">
                <div v-if="isOnline" class="buttons-row">
                    <v-btn size="large" elevation="0" class="action-btn edit-btn" @click="goToEditProfile">
                        <v-icon start>mdi-pencil</v-icon>
                        {{ $t('profile.editProfile') }}
                    </v-btn>
                </div>

                <!-- Customer invoices (simpleai.pdf 3.5 — invoices page in the profile) -->
                <v-btn v-if="isOnline" block size="large" elevation="0" variant="outlined" class="action-btn org-btn"
                    @click="router.push('/invoices')">
                    <v-icon start>mdi-receipt-text-outline</v-icon>
                    {{ $t('profile.invoices') }}
                </v-btn>

                <!-- Organization management (permission-gated) -->
                <template v-if="isOnline">
                    <v-btn v-if="canManageEmployees || canControlHeader" block size="large" elevation="0"
                        variant="outlined" class="action-btn org-btn" @click="goToEmployees">
                        <v-icon start>mdi-office-building-cog</v-icon>
                        {{ t('organization.manage') }}
                    </v-btn>
                </template>

                <v-btn block size="large" elevation="0" class="action-btn contact-btn"
                    @click="showContactDialog = true">
                    <v-icon start>mdi-phone</v-icon>
                    {{ $t('profile.contactUs') }}
                </v-btn>
            </div>
        </v-card>

        <!-- Contact Bottom Sheet -->
        <BottomSheet v-model="showContactDialog" :title="$t('profile.contactDialog.title')" icon="mdi-phone-in-talk"
            icon-color="primary" :max-width="500">
            <div class="contact-options">
                <!-- WhatsApp Button -->
                <a :href="`https://wa.me/${contactInfo.whatsapp}`" target="_blank" class="contact-card whatsapp-card">
                    <v-icon size="48" color="white">mdi-whatsapp</v-icon>
                    <span class="contact-card-text">{{ $t('profile.contactDialog.whatsapp') }}</span>
                </a>

                <!-- Email Button -->
                <a :href="`mailto:${contactInfo.email}`" class="contact-card email-card">
                    <v-icon size="48" color="white">mdi-email</v-icon>
                    <span class="contact-card-text">{{ $t('profile.contactDialog.email') }}</span>
                </a>
            </div>
        </BottomSheet>
    </v-container>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import ProfileService from '@/services/ProfileService'
import { useSnackbar } from '@/composables/useSnackbar'
import { usePdfUsage } from '@/composables/usePdfUsage'
import NetworkService from '@/services/NetworkService'
import { getImgUrl } from '@/utils/urlHelper'
import BottomSheet from '@/components/BottomSheet.vue'

const router = useRouter()
const { t } = useI18n()
const authStore = useAuthStore()
const { showSnackbar } = useSnackbar()
const { pdfUsage, fetchPdfUsage, progressBarColor } = usePdfUsage()
const isOnline = computed(() => NetworkService.getStatus())

const showContactDialog = ref(false)

const user = computed(() => authStore.user)

// Organization management permission flags
const canManageEmployees = computed(() => authStore.canManageEmployees)
const canManageRoles = computed(() => authStore.canManageRoles)
const canControlHeader = computed(() => authStore.canControlHeader)

const goToEmployees = () => {
    sessionStorage.setItem('settings-tab', 'org')
    router.push('/settings')
}
const goToRoles = () => router.push('/settings')
const goToOrgProfile = () => {
    sessionStorage.setItem('settings-tab', 'org')
    router.push('/settings')
}

// Contact information
const contactInfo = {
    whatsapp: '972523037101',
    email: 'Office@block-eng.net'
}

const goToEditProfile = () => {
    router.push('/profile/edit')
}

const goToFixedData = () => {
    router.push('/report-settings')
}

const goToUpgrade = () => {
    // TODO: Navigate to subscription/upgrade page
    showSnackbar(t('profile.upgradeComingSoon'), 'info')
}

const loadUserProfile = async () => {
    try {
        // טעינת פרופיל מהשרת (אם אונליין) או מהמכשיר (אם אופליין)
        const profile = await ProfileService.loadProfile()

        if (profile) {
            // עדכון auth store עם נתוני הפרופיל
            if (profile.user) {
                authStore.user = {
                    ...authStore.user,
                    ...profile.user,
                    organization: profile.organization || authStore.user.organization
                }
            }
        }
    } catch (error) {
        console.error('Error loading profile:', error)
    }
}

onMounted(async () => {
    await loadUserProfile()
    fetchPdfUsage()
})
</script>

<style scoped>
.profile-container {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
    padding-bottom: calc(40px + var(--safe-area-bottom, 0px));
}

/* Offline Alert */
.offline-alert {
    max-width: 700px;
    width: 100%;
    border-radius: 12px;
}

.profile-card {
    max-width: 700px;
    width: 100%;
    padding: 48px 40px;
    border-radius: 16px;
    background: #ffffff;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
}

/* Header */
.page-header {
    text-align: center;
    padding-bottom: 24px;
}

.profile-avatar {
    background: var(--main-gradient);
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
    margin: 0;
}

/* Info Section */
.info-section {
    margin-bottom: 32px;
}

.info-card {
    display: flex;
    align-items: center;
    gap: 20px;
    padding: 10px;
    background: var(--main-gradient);
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3);
}

.info-card.inactive-card {
    background: linear-gradient(135deg, #9e9e9e 0%, #757575 100%);
    box-shadow: 0 4px 12px rgba(158, 158, 158, 0.3);
}

.info-icon-wrapper {
    width: 60px;
    height: 60px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(255, 255, 255, 0.2);
    border-radius: 12px;
    flex-shrink: 0;
}

.info-content {
    flex: 1;
    color: white;
}

.info-label {
    font-size: 17px;
    opacity: 0.9;
}

.info-value {
    font-size: 22px;
    font-weight: 700;
    line-height: 1;
    margin-bottom: 4px;
}

.info-sublabel {
    font-size: 12px;
    opacity: 0.8;
}

/* Progress Bar */
.progress-wrapper {
    display: flex;
    align-items: center;
    gap: 12px;
}

.usage-number,
.limit-number {
    font-size: 18px;
    font-weight: 700;
    color: rgba(255, 255, 255, 0.95);
    min-width: 30px;
    text-align: center;
}

.progress-bar-wrapper {
    border: 1px solid rgb(255 255 255 / 67%);
    flex: 1;
}

/* No Subscription Message */
.no-subscription-message {
    display: flex;
    flex-direction: column;
    gap: 8px;
    align-items: flex-start;
}

.no-sub-text {
    font-size: 16px;
    font-weight: 600;
    color: rgba(255, 255, 255, 0.95);
}

.upgrade-btn-profile {
    font-size: 0.8rem;
    padding: 4px 12px;
    text-transform: none;
}

/* Form Group */
.form-group {
    margin-bottom: 10px;
}

.field-label {
    display: flex;
    align-items: center;
    font-size: 14px;
    font-weight: 600;
    color: #333;
    margin-bottom: 16px;
}

/* Info Items */
.info-item {
    padding: 10px 15px;
    background-color: #f8f9fa;
    border: 1px solid #e0e0e0;
    border-radius: 10px;
    margin-bottom: 12px;
    transition: all 0.3s ease;
}

.info-item:hover {
    background-color: #fff;
    border-color: #b0b0b0;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
}

.info-item-header {
    display: flex;
    align-items: center;
    gap: 8px;
}

.info-item-title {
    font-size: 13px;
    font-weight: 600;
    color: #666;
}

.info-item-value {
    font-size: 15px;
    font-weight: 500;
    color: #333;
    padding-inline-start: 28px;
    text-align: start;
}

/* Action Buttons */
.action-buttons {
    margin-top: 10px;
}

.org-btn {
    margin-bottom: 12px;
    color: #1976d2;
    border-color: #cfe3f7 !important;
}

.buttons-row {
    display: flex;
    gap: 12px;
    margin-bottom: 12px;
}

.action-btn {
    height: 54px;
    text-transform: none;
    font-size: 16px;
    font-weight: 600;
    letter-spacing: 0.3px;
    border-radius: 12px;
    transition: all 0.2s ease;
}

.buttons-row .action-btn {
    flex: 1;
}

.edit-btn {
    background: var(--main-gradient);
    color: #fff;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}

.edit-btn:active {
    opacity: 0.85;
}

.settings-btn {
    border-color: #667eea;
    color: #667eea;
    border-width: 2px;
}

.settings-btn:hover {
    background-color: rgba(102, 126, 234, 0.05);
}

.contact-btn {
    background: linear-gradient(135deg, #616161 0%, #424242 100%);
    color: #fff;
    box-shadow: 0 2px 8px rgba(66, 66, 66, 0.3);
}

.contact-btn:active {
    opacity: 0.85;
}

/* Contact Options */
.contact-options {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 16px;
    padding: 8px 0;
}

.contact-card {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 12px;
    padding: 32px 20px;
    border-radius: 16px;
    text-decoration: none;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    cursor: pointer;
}

.contact-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.2);
}

.contact-card:active {
    transform: translateY(-2px);
}

.whatsapp-card {
    background: linear-gradient(135deg, #25D366 0%, #128C7E 100%);
}

.email-card {
    background: linear-gradient(135deg, #424242 0%, #212121 100%);
}

.contact-card-text {
    font-size: 16px;
    font-weight: 600;
    color: white;
    text-align: center;
    line-height: 1.3;
}

/* Responsive */
@media (max-width: 768px) {
    .profile-container {
        padding: 20px 16px;
    }

    .profile-card {
        padding: 32px 24px;
    }

    .page-title {
        font-size: 24px;
    }

    .page-subtitle {
        font-size: 13px;
    }
}

@media (max-width: 480px) {
    .profile-card {
        padding: 10px 20px;
    }

    .page-header {
        margin-bottom: 0;
        padding-bottom: 10px;
    }

    .page-title {
        font-size: 22px;
    }

    .info-value {
        font-size: 22px;
    }
}
</style>
