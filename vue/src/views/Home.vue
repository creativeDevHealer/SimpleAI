<template>
    <div class="home-wrapper">
        <v-container class="home-container">
            <!-- Offline Alert -->
            <!-- <v-alert v-if="!isOnline" type="info" variant="tonal" class="mb-3 offline-alert" density="compact">
                <div class="d-flex align-center gap-2">
                    <v-icon size="small">mdi-wifi-off</v-icon>
                    <div class="text-caption">{{ $t('home.offlineMode') }}</div>
                </div>
            </v-alert> -->

            <!-- Header Section -->
            <div class="welcome-header">
                <h1 class="welcome-title">{{ $t('home.whatDoYouWant') }}</h1>
            </div>

            <!-- Main Cards -->
            <div class="cards-wrapper">
                <!-- Price Quotes (simpleai.pdf, screen 1.2) -->
                <div class="feature-card" @click="navigateTo('/quotes')">
                    <div class="card-content">
                        <v-img :src="HomeIconQuotes" class="icon-wrapper"></v-img>
                        <div class="card-text">
                            <h2 class="card-title">{{ $t('home.priceQuotes') }}</h2>
                            <p class="card-description">{{ $t('home.priceQuotesDesc') }}</p>
                        </div>
                    </div>
                </div>

                <!-- Invoices (simpleai.pdf, screen 1.2) -->
                <div class="feature-card" @click="navigateTo('/invoices')">
                    <div class="card-content">
                        <v-img :src="HomeIconInvoices" class="icon-wrapper"></v-img>
                        <div class="card-text">
                            <h2 class="card-title">{{ $t('home.invoices') }}</h2>
                            <p class="card-description">{{ $t('home.invoicesDesc') }}</p>
                        </div>
                    </div>
                </div>

                <!-- Create Data Form Card -->
                <div class="feature-card" @click="navigateTo('/report/select-type')">
                    <div class="card-content">
                        <v-img :src="HomeIcon4" class="icon-wrapper"></v-img>
                        <!-- <div class="icon-wrapper green-icon">
                            <v-icon size="50" color="white">mdi-file-document-outline</v-icon>
                        </div> -->
                        <div class="card-text">
                            <h2 class="card-title">{{ $t('home.createForm') }}</h2>
                            <p class="card-description">{{ $t('home.createFormDesc') }}</p>
                        </div>
                    </div>
                </div>

                <!-- My Reports Card -->
                <div class="feature-card" @click="navigateTo('/my-reports')">
                    <div class="card-content">
                        <v-img :src="HomeIcon2" class="icon-wrapper"></v-img>
                        <!-- <div class="icon-wrapper blue-icon">
                            <v-icon size="50" color="white">mdi-folder-open-outline</v-icon>
                        </div> -->
                        <div class="card-text">
                            <h2 class="card-title">{{ $t('home.myReports') }}</h2>
                            <p class="card-description">{{ $t('home.myReportsDesc') }}</p>
                        </div>
                    </div>
                </div>

                <!-- My Profile Card -->
                <div v-if="authStore.canViewProfile" class="feature-card" @click="navigateTo('/profile')">
                    <div class="card-content">
                        <v-img :src="HomeIcon3" class="icon-wrapper"></v-img>
                        <!-- <div class="icon-wrapper purple-icon">
                            <v-icon size="50" color="white">mdi-account-circle-outline</v-icon>
                        </div> -->
                        <div class="card-text">
                            <h2 class="card-title">{{ $t('home.myProfile') }}</h2>
                            <p class="card-description">{{ $t('home.myProfileDesc') }}</p>
                        </div>
                    </div>
                </div>

                <!-- Technical Guides Card -->
                <div v-if="authStore.canViewSubscription" class="feature-card" @click="navigateTo('/subscription')">
                    <div class="card-content">
                        <v-img :src="HomeIcon1" class="icon-wrapper"></v-img>
                        <!-- <div class="icon-wrapper yellow-icon">
                            <v-icon size="50" color="white">mdi-crown-outline</v-icon>
                        </div> -->
                        <div class="card-text">
                            <h2 class="card-title">{{ $t('home.technicalGuides') }}</h2>
                            <p class="card-description">{{ $t('home.technicalGuidesDesc') }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Statistics Section -->
            <div class="statistics-wrapper">
                <div class="stat-card">
                    <div v-if="isLoadingSubscription" class="stat-content loading-content">
                        <v-progress-circular indeterminate color="#2ba75d" :size="50"></v-progress-circular>
                    </div>
                    <div v-else class="stat-content">
                        <div class="stat-icon-wrapper">
                            <v-img :src="TheCometerIcon" class="stat-icon-img"></v-img>
                        </div>
                        <div class="stat-text">
                            <h3 class="stat-title">{{ $t('home.remainingReports') }}</h3>
                            <p class="stat-value">{{ remainingReports }}</p>
                        </div>
                    </div>
                </div>

                <div class="stat-card">
                    <div v-if="isLoadingSubscription" class="stat-content loading-content">
                        <v-progress-circular indeterminate color="#2ba75d" :size="50"></v-progress-circular>
                    </div>
                    <div v-else class="stat-content">
                        <div class="stat-icon-wrapper">
                            <v-icon size="43" color="#2ba75d">mdi-crown</v-icon>
                        </div>
                        <div class="stat-text">
                            <h3 class="stat-title">{{ $t('home.subscription') }}</h3>
                            <!-- Free Subscription Chip -->
                            <v-chip v-if="authStore.user?.is_free && Number(authStore.user.is_free) === 1" size="Medium"
                                color="#4CAF50" class="free-chip">
                                <v-icon start size="14">mdi-star</v-icon>
                                {{ userSubscription }}
                            </v-chip>
                            <!-- Trial Subscription Chip -->
                            <v-chip v-else-if="isTrialSubscription" size="Medium" color="#FF9800" class="trial-chip">
                                <v-icon start size="14">mdi-clock-outline</v-icon>
                                {{ userSubscription }}
                            </v-chip>
                            <!-- Other Subscriptions -->
                            <p v-else class="stat-value">{{ userSubscription }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Payment Failed Warning (if subscription with payment_failed status) -->
            <div v-if="!isLoadingSubscription && hasActiveSubscription && subscriptionDetails?.status === 'payment_failed'"
                class="payment-failed-card">
                <div v-if="isLoadingSubscription" class="payment-failed-content loading-content">
                    <v-progress-circular indeterminate color="#FF9800" :size="50"></v-progress-circular>
                </div>
                <div v-else class="payment-failed-content">
                    <v-icon size="48" color="#FF9800" class="mb-1">mdi-alert-circle-outline</v-icon>
                    <h3 class="payment-failed-title">{{ $t('subscription.paymentFailed.title') }}</h3>
                    <p class="payment-failed-subtitle">{{ $t('subscription.paymentFailed.message') }}</p>
                    <v-btn color="#FF9800" size="large" variant="flat" class="payment-failed-btn mt-3"
                        @click="navigateTo('/subscription')">
                        <v-icon start>mdi-credit-card-refresh</v-icon>
                        {{ $t('subscription.paymentFailed.updatePayment') }}
                    </v-btn>
                </div>
            </div>

            <!-- Purchase Subscription Button (if no active subscription) -->
            <div v-if="!isLoadingSubscription && !hasActiveSubscription" class="purchase-subscription-card">
                <div class="purchase-content">
                    <v-icon size="30" color="#ff9800" class="mb-2">mdi-rocket-launch</v-icon>
                    <h3 class="purchase-title">{{ $t('home.upgradeToPremium') }}</h3>
                    <p class="purchase-subtitle">{{ $t('home.unlockAllFeatures') }}</p>
                    <v-btn color="#ff9800" size="large" variant="flat" class="purchase-btn mt-2"
                        @click="navigateTo('/subscription')">
                        <v-icon start>mdi-crown</v-icon>
                        {{ $t('home.purchaseSubscription') }}
                    </v-btn>
                </div>
            </div>

            <!-- Quick Contact Section -->
            <div class="contact-card slim-border">
                <div class="contact-header">
                    <v-icon size="30" class="contact-icon">mdi-whatsapp</v-icon>
                    <h2 class="contact-title">{{ $t('home.whatsappSupport') }}</h2>
                </div>
                <v-btn color="#25D366" size="default" variant="flat" class="contact-btn whatsapp-btn"
                    @click="openWhatsapp">
                    {{ $t('home.whatsappBtn') }}
                </v-btn>
            </div>
        </v-container>
    </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { useI18n } from 'vue-i18n'
import { useSnackbar } from '@/composables/useSnackbar'
import { usePdfUsage } from '@/composables/usePdfUsage'
import NetworkService from '@/services/NetworkService'
import { fetchApi } from '@/plugins/axios'

import HomeIcon1 from '@/assets/HomeIcon1.png'
import HomeIcon2 from '@/assets/HomeIcon2.png'
import HomeIcon3 from '@/assets/HomeIcon3.png'
import HomeIcon4 from '@/assets/HomeIcon4.png'
import HomeIconQuotes from '@/assets/HomeIconQuotes.png'
import HomeIconInvoices from '@/assets/HomeIconInvoices.png'
import TheCometerIcon from '@/assets/tachometer.png'

const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()
const { t } = useI18n()
const { showSnackbar } = useSnackbar()
const isOnline = computed(() => NetworkService.getStatus())
const {
    pdfUsage,
    fetchPdfUsage,
    hasActiveSubscription: hasActiveSub,
    isTrialSubscription: isTrialSub,
    remainingReports: remaining
} = usePdfUsage()

const isLoadingSubscription = ref(true)

// Subscription details (for payment_failed status)
const subscriptionDetails = ref(null)

// Use composable values with local names for backward compatibility
const hasActiveSubscription = computed(() => {
    // Override composable logic to include authStore.user.is_free
    if (authStore.user?.is_free) return false
    return hasActiveSub.value
})

const isTrialSubscription = computed(() => {
    // Check if user has free subscription
    if (authStore.user?.is_free) return false
    return isTrialSub.value
})

const userSubscription = computed(() => {
    // Check if user has free subscription
    if (authStore.user?.is_free) {
        return t('home.freeSubscription')
    }

    const planName = pdfUsage.value.plan_name
    // If plan is Trial or null, show Trial Subscription
    if (!planName || planName === 'Trial') {
        return t('home.trialSubscription')
    }
    return planName
})

const remainingReports = computed(() => {
    // If user has free subscription, show unlimited
    if (authStore.user?.is_free) return '∞'
    return remaining.value
})

const navigateTo = (path) => {
    router.push(path)
}

const openContact = () => {
    router.push('/contact')
}

const openWhatsapp = () => {
    window.open('https://wa.me/972523037101', '_blank')
}

// Fetch detailed subscription info
const fetchSubscriptionDetails = async () => {
    if (!navigator.onLine || !authStore.canViewSubscription) return
    try {
        const response = await fetchApi('api/subscriptions/details', { method: 'GET' })
        if (response.status && response.data) {
            subscriptionDetails.value = response.data
        }
    } catch (error) {
        console.error('Error fetching subscription details:', error)
    }
}

// Handle Google login callback
const handleGoogleLogin = async (token) => {
    try {
        // Save token
        authStore.token = token
        localStorage.setItem('token', token)

        // Fetch user data (includes organization)
        await authStore.me()

        // שמירת פרטי המשתמש והארגון לצורך אופליין (ללא סיסמא - זה OAuth)
        if (authStore.user && authStore.user.organization) {
            const ProfileService = (await import('@/services/ProfileService')).default
            await ProfileService.saveUserAndOrganization(
                authStore.user,
                authStore.user.organization,
                null // אין סיסמא ב-OAuth
            )
            console.log('✅ Profile saved after Google login')
        } else {
            console.log('⚠️ No organization data in user:', authStore.user)
        }

        // Show success message
        showSnackbar(t('login.success'), 'success')

        // Clean URL
        router.replace('/')

    } catch (error) {
        console.error('Google login error:', error)
        showSnackbar(t('login.error'), 'error')
        router.push('/login')
    }
}

onMounted(async () => {
    // Check if coming from Google OAuth
    const hash = window.location.hash
    if (hash.startsWith('#google-login-success/')) {
        const token = decodeURIComponent(hash.split('/')[1])
        if (token) {
            handleGoogleLogin(token)
        }
    }

    // Refresh user data to get latest is_free value (online only)
    console.log("[Home] onMounted | online:", navigator.onLine, "| user:", authStore.user?.email, "| pdf_usage:", authStore.user?.pdf_usage ? authStore.user.pdf_usage.plan_name : "null")
    if (navigator.onLine) await authStore.me()

    // Load user statistics and subscription info
    isLoadingSubscription.value = true
    await fetchPdfUsage()
    isLoadingSubscription.value = false
    console.log("[Home] ✅ Data loaded | pdfUsage:", pdfUsage.value?.plan_name, pdfUsage.value?.plan_slug, "| hasActive:", hasActiveSubscription.value, "| isTrial:", isTrialSubscription.value)

    // If user has active subscription, fetch additional details
    if (hasActiveSubscription.value && authStore.canViewSubscription) {
        await fetchSubscriptionDetails()
    }
})
</script>

<style scoped>
.home-wrapper {
    padding: 0 0 40px;
}

.home-container {
    max-width: 98%;
    margin: 0 auto;
    padding: 0 15px;
}

/* Offline Alert */
.offline-alert {
    border-radius: 12px;
    margin-bottom: 0;
}

.welcome-header {
    text-align: center;
    margin-bottom: 30px;
    padding-top: 20px;
}

.welcome-title {
    font-size: 28px;
    font-weight: bold;
    color: #2c3e50;
    line-height: 1.4;
    margin: 0;
}

.cards-wrapper {
    display: flex;
    flex-direction: column;
    gap: 16px;
    margin-bottom: 24px;
    padding-inline-start: 15px;
}

.feature-card {
    background: white;
    border-radius: 50px;
    cursor: pointer;
    transition: all 0.3s ease;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.10);
    border: 1.5px solid #e0e0e0;
    margin-bottom: 8px;
}

.feature-card:active {
    transform: scale(0.98);
}

.card-content {
    display: flex;
    align-items: center;
    justify-content: flex-start;
    padding: 10px 10px 10px 15px;
    gap: 16px;
    position: relative;
}

.card-text {
    flex: 1;
    text-align: start;
}

.card-title {
    font-size: 20px;
    font-weight: 700;
    color: #2c3e50;
    margin: 0 0 4px 0;
    border-bottom: 1.5px solid #e0e0e0;
    padding-bottom: 3px;
}

.card-description {
    font-size: 13px;
    color: #7a7a7a;
    line-height: 1.5;
    margin: 0;
}

.icon-wrapper {
    width: 100px;
    max-height: fit-content;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    /* box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15); */
    position: absolute;

    /* Reports Counter Section */
    .reports-counter-section {
        margin-bottom: 24px;
    }

    .reports-counter-card {
        display: flex;
        align-items: center;
        gap: 20px;
        padding: 20px;
        background: var(--main-gradient);
        border-radius: 16px;
        box-shadow: 0 8px 24px rgba(102, 126, 234, 0.35);
    }

    .counter-icon-wrapper {
        width: 60px;
        height: 60px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: rgba(255, 255, 255, 0.2);
        border-radius: 12px;
        flex-shrink: 0;
    }

    .counter-content {
        flex: 1;
        color: white;
    }

    .counter-label {
        font-size: 17px;
        font-weight: 600;
        opacity: 0.95;
        margin-bottom: 8px;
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

    /* Start side: the text leaves room for the icon there (padding-inline-start) */
    inset-inline-start: -25px;
    top: 50%;
    transform: translateY(-50%);
    z-index: 2;
}


.card-content {
    padding-inline-start: 80px;
}

.green-icon {
    background: linear-gradient(135deg, #81c784 0%, #66bb6a 100%);
}

.blue-icon {
    background: linear-gradient(135deg, #64b5f6 0%, #42a5f5 100%);
}

.purple-icon {
    background: linear-gradient(135deg, #ba68c8 0%, #ab47bc 100%);
}

.yellow-icon {
    background: linear-gradient(135deg, #ffd54f 0%, #ffca28 100%);
}

.response-report-icon {
    background: linear-gradient(135deg, #7986cb 0%, #5c6bc0 100%);
    width: 80px;
    height: 80px;
}

.statistics-wrapper {
    display: flex;
    gap: 12px;
    margin-bottom: 24px;
}

.stat-card {
    flex: 1;
    min-width: 0;
    background: white;
    border-radius: 12px;
    padding: 10px;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.10);
    border: 1.5px solid #e0e0e0;
    margin-bottom: 8px;
}

.stat-content {
    display: flex;
    align-items: center;
    justify-content: flex-start;
    flex-direction: row;
    gap: 12px;
}

.stat-text {
    flex: 1;
    text-align: start;
    min-width: 0;
    overflow: hidden;
}

.stat-title {
    font-size: 14px;
    font-weight: 600;
    color: #666;
    margin: 0 0 4px 0;
}

.stat-value {
    font-size: 14px;
    font-weight: 600;
    color: #2c3e50;
    margin: 0;
    line-height: 1.3;
    word-break: break-word;
}

.subscription-value-row {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.trial-chip :deep(.v-chip__underlay) {
    background-color: #FF9800 !important;
}

.trial-chip :deep(.v-chip__content) {
    color: white !important;
    font-weight: 600 !important;
    font-size: 0.8rem !important;
}

.trial-chip {
    background-color: #FF9800 !important;
    color: white !important;
    font-weight: 600;
    height: 26px !important;
}

.free-chip :deep(.v-chip__underlay) {
    background-color: #4CAF50 !important;
}

.free-chip :deep(.v-chip__content) {
    color: white !important;
    font-weight: 600 !important;
    font-size: 0.8rem !important;
}

.free-chip {
    background-color: #4CAF50 !important;
    color: white !important;
    font-weight: 600;
    height: 26px !important;
}


.v-icon--start {
    margin-inline-end: 5px;
}


.stat-icon-wrapper {
    width: 60px;
    height: 60px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    color: #2ba75d;
    background: #f9f6f1;
    padding: 10px;
}


.stat-icon-img {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.loading-content {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 80px;
}

.grayscale {
    filter: grayscale(100%);
    opacity: 0.5;
}

.inactive-subscription {
    color: #9e9e9e !important;
    font-style: italic;
}

.upgrade-btn-mini {
    font-size: 0.65rem;
    height: 22px !important;
    padding: 0 6px !important;
    text-transform: none;
    white-space: nowrap;
    max-width: 100%;
}

:deep(.v-chip) {
    font-size: 0.65rem !important;
    height: 20px !important;
    padding: 0 6px !important;
    max-width: 100%;
}

:deep(.v-chip .v-chip__content) {
    font-size: 0.65rem !important;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* Payment Failed Warning Card */
.payment-failed-card {
    background: linear-gradient(135deg, #fff4e6 0%, #ffe0b2 100%);
    border: 2px solid #FF9800;
    border-radius: 20px;
    padding: 32px 20px;
    text-align: center;
    margin-bottom: 24px;
    box-shadow: 0 8px 24px rgba(255, 152, 0, 0.15);
}

.payment-failed-content {
    display: flex;
    flex-direction: column;
    align-items: center;
}

.payment-failed-title {
    font-size: 1.3rem;
    font-weight: 700;
    color: #e65100;
    margin-bottom: 8px;
}

.payment-failed-subtitle {
    font-size: 0.95rem;
    color: #bf360c;
    line-height: 1.5;
    margin: 0;
}

.payment-failed-btn {
    color: white !important;
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0;
    padding: 0 32px;
    height: 48px !important;
    font-size: 1rem;
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(255, 152, 0, 0.3);
}

.payment-failed-btn:hover {
    box-shadow: 0 6px 16px rgba(255, 152, 0, 0.4);
}

/* Purchase Subscription Card */
.purchase-subscription-card {
    background: linear-gradient(135deg, #ffffff -23%, #f7d01a8c 100%);
    border-radius: 20px;
    padding: 12px 20px;
    text-align: center;
    margin-bottom: 24px;
    box-shadow: 0 8px 24px rgba(76, 175, 80, 0.15);
    color: white;
}

.purchase-content {
    display: flex;
    flex-direction: column;
    align-items: center;
}

.purchase-title {
    font-size: 1.2rem;
    color: #666;
    line-height: 1.0;
    margin: 0;
    font-weight: 900;

}

.purchase-subtitle {
    font-size: 0.85rem;
    color: #666;
    line-height: 1.5;
    margin: 0;
}

.purchase-btn {
    color: white !important;
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0;
    padding: 0 20px;
    height: 30px !important;
    font-size: 0.8rem;
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(76, 175, 80, 0.3);
}

.purchase-btn:hover {
    box-shadow: 0 6px 16px rgba(76, 175, 80, 0.4);
}

.contact-card {
    /* background: white; */
    border-radius: 20px;
    padding: 0px 24px 20px 20px;
    text-align: center;
    /* box-shadow: 0 4px 16px rgba(0, 0, 0, 0.10);
    border: 1.5px solid #e0e0e0; */
    margin-bottom: 8px;
}

.slim-border {
    border-width: 0.75px !important;
}

.contact-header {
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 5px;
    flex-direction: column;
}

.contact-icon {
    color: #4CAF50;
}

.contact-title {
    font-size: 18px;
    font-weight: 700;
    color: #2c3e50;
    margin: 0;
}

.contact-btn {
    font-size: 15px;
    font-weight: 600;
    border-radius: 10px;
    text-transform: none;
    letter-spacing: 0;
    padding: 8px 24px;
}

.whatsapp-btn {
    color: #fff !important;
}

/* Small phones: keep both statistics cards inside the screen */
@media (max-width: 400px) {
    .statistics-wrapper {
        gap: 10px;
    }

    .stat-card {
        padding: 10px 8px;
    }

    .stat-content {
        gap: 8px;
    }

    .stat-icon-wrapper {
        width: 42px;
        height: 42px;
        padding: 8px;
    }

    .stat-title,
    .stat-value {
        font-size: 13px;
    }
}

/* Tablet/Desktop adjustments */
@media (min-width: 600px) {
    .home-container {
        max-width: 480px;
    }

    .welcome-title {
        font-size: 24px;
    }

    .card-title {
        font-size: 21px;
    }

    .card-description {
        font-size: 14px;
    }
}
</style>

