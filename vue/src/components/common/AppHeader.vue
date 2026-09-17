<template>
    <v-app-bar app dark elevation="0" class="gradient-header" :style="headerStyle">
        <v-container fluid class="d-flex align-center px-4">
            <!-- Back Button (Optional) -->
            <v-btn v-if="showBackButton" icon @click="handleBack" size="small" class="back-button" elevation="0">
                <v-icon color="white" size="20">mdi-arrow-left</v-icon>
            </v-btn>

            <!-- User Avatar and Name -->
            <div class="d-flex align-center">
                <v-menu v-model="accountMenuOpen" :close-on-content-click="false" location="bottom end" offset="8">
                    <template #activator="{ props: menuProps }">
                        <v-btn v-bind="menuProps" icon class="account-menu-button" :aria-label="$t('header.accounts')">
                            <v-avatar color="secondary" size="40">
                                <v-img v-if="userAvatar" :src="getImgUrl(userAvatar)" :alt="displayName"></v-img>
                                <span v-else>{{ userInitials }}</span>
                            </v-avatar>
                        </v-btn>
                    </template>

                    <div class="account-menu">
                        <div class="active-account-summary">
                            <v-avatar color="secondary" size="72" class="summary-avatar">
                                <v-img v-if="userAvatar" :src="getImgUrl(userAvatar)" :alt="displayName" />
                                <span v-else>{{ userInitials }}</span>
                            </v-avatar>
                            <div class="summary-name">{{ displayName }}</div>
                            <div class="summary-email">{{ authStore.user?.email }}</div>
                            <div v-if="activeAccountContext" class="summary-context">{{ activeAccountContext }}</div>
                        </div>

                        <div class="account-list">
                            <button v-for="account in authStore.savedAccounts" :key="account.user.id" type="button"
                                class="account-row"
                                :class="{ 'account-row-active': String(account.user.id) === String(authStore.user?.id) }"
                                :disabled="switchingAccount || !isOnline" @click="handleSwitchAccount(account.user.id)">
                                <v-avatar color="secondary" size="42">
                                    <span>{{ getInitials(account.user.name || account.user.email) }}</span>
                                </v-avatar>
                                <span class="account-copy">
                                    <strong>{{ account.user.name || account.user.email }}</strong>
                                    <small>{{ account.user.email }}</small>
                                    <small v-if="getAccountContext(account.user)" class="account-context">
                                        {{ getAccountContext(account.user) }}
                                    </small>
                                </span>
                                <span class="account-row-action">
                                    <v-progress-circular v-if="switchingAccountId === String(account.user.id)"
                                        indeterminate size="20" width="2" />
                                    <v-icon v-else-if="String(account.user.id) === String(authStore.user?.id)"
                                        color="success" size="20">mdi-check-circle</v-icon>
                                    <v-btn v-else icon="mdi-close" size="x-small" variant="text"
                                        :aria-label="$t('header.removeAccount')"
                                        @click.stop="handleRemoveAccount(account.user.id)" />
                                </span>
                            </button>
                        </div>

                        <button type="button" class="account-primary-action" :disabled="!isOnline || switchingAccount"
                            @click="handleAddAccount">
                            <v-icon size="21">mdi-account-plus</v-icon>
                            <span>{{ $t('header.addAccount') }}</span>
                        </button>

                        <div class="account-footer-actions">
                            <button type="button" @click="handleAccountDetails">
                                {{ $t('header.accountDetails') }}
                            </button>
                            <button type="button" :disabled="!isOnline" @click="handleLogout">
                                {{ $t('header.logout') }}
                            </button>
                        </div>
                    </div>
                </v-menu>
                <span class="user-name font-weight-medium">{{ displayName }}</span>
            </div>

            <v-spacer></v-spacer>

            <!-- Logout Button -->
            <v-tooltip location="bottom" :disabled="isOnline">
                <template v-slot:activator="{ props: tooltipProps }">
                    <v-btn color="white" icon @click="handleLogout" size="large" :disabled="!isOnline"
                        v-bind="tooltipProps">
                        <v-icon>mdi-logout</v-icon>
                    </v-btn>
                </template>
                <span>{{ $t('header.logout_offline_disabled') }}</span>
            </v-tooltip>
        </v-container>
    </v-app-bar>
</template>

<script setup>
import { computed, ref, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { getImgUrl } from '@/utils/urlHelper'
import networkService from '@/services/NetworkService'
import { useSnackbar } from '@/composables/useSnackbar'
import { useI18n } from 'vue-i18n'

const router = useRouter()
const authStore = useAuthStore()
const { showSnackbar } = useSnackbar()
const { t } = useI18n()
const isOnline = ref(true)
const accountMenuOpen = ref(false)
const switchingAccount = ref(false)
const switchingAccountId = ref(null)

// Props
const props = defineProps({
    userName: {
        // Resolved through `displayName` below so the fallback follows the
        // active locale (prop defaults are hoisted and cannot call `t`).
        type: String,
        default: ''
    },
    userAvatar: {
        type: String,
        default: null
    },
    topInset: {
        type: Number,
        default: 0
    },
    bottomInset: {
        type: Number,
        default: 0
    },
    showBackButton: {
        type: Boolean,
        default: false
    },
    onBack: {
        type: Function,
        default: null
    }
})

// Computed
const getInitials = (name) => {
    if (!name) return '?'
    const names = name.trim().split(' ')
    if (names.length >= 2) {
        return names[0][0] + names[names.length - 1][0]
    }
    return name.substring(0, 2).toUpperCase()
}

const displayName = computed(() => props.userName || t('common.user'))
const userInitials = computed(() => getInitials(displayName.value))

const getAccountContext = (user) => {
    if (user?.organization_name) return user.organization_name
    if (user?.organization?.name) return user.organization.name
    if (user?.role === 'admin') return t('header.administrator')
    return ''
}

const activeAccountContext = computed(() => getAccountContext(authStore.user))

const headerStyle = computed(() => ({
    paddingTop: props.topInset > 0 ? `${props.topInset}px` : '0px'
}))

// Methods
const handleBack = () => {
    if (props.onBack) {
        props.onBack()
    } else {
        router.back()
    }
}

const handleLogout = async () => {
    if (!isOnline.value) return
    await authStore.logout()
}

const handleSwitchAccount = async (userId) => {
    if (String(userId) === String(authStore.user?.id) || switchingAccount.value) return

    switchingAccount.value = true
    switchingAccountId.value = String(userId)
    try {
        const switched = await authStore.switchAccount(userId)
        if (switched) {
            accountMenuOpen.value = false
            await router.replace(authStore.isAdmin ? '/admin' : '/')
            showSnackbar(t('header.accountSwitched'), 'success')
        }
    } catch (error) {
        console.error('Account switch failed:', error)
        showSnackbar(t('header.accountSwitchFailed'), 'error')
    } finally {
        switchingAccount.value = false
        switchingAccountId.value = null
    }
}

const handleRemoveAccount = async (userId) => {
    await authStore.removeAccount(userId)
}

const handleAddAccount = async () => {
    accountMenuOpen.value = false
    await router.push({ path: '/login', query: { addAccount: '1' } })
}

const handleAccountDetails = async () => {
    accountMenuOpen.value = false
    await router.push('/profile')
}

// Network status listener
const handleNetworkChange = (online) => {
    isOnline.value = online
}

// Lifecycle hooks
onMounted(async () => {
    await networkService.initialize()
    isOnline.value = networkService.isConnected()
    networkService.addListener(handleNetworkChange)
    await authStore.loadSavedAccounts()
})

onUnmounted(() => {
    networkService.removeListener(handleNetworkChange)
})
</script>

<style scoped>
.v-app-bar {
}

.gradient-header {
    background: linear-gradient(90deg, #c3df21, #23b054) !important;
}

.d-flex.align-center {
    gap: 8px;
}

.user-name {
    color: #fff;
    font-size: 18px;
}

.account-menu-button {
    width: 40px;
    height: 40px;
}

.account-menu {
    width: min(340px, calc(100vw - 24px));
    overflow: hidden;
    border: 1px solid #e3e6e8;
    border-radius: 8px;
    background: #ffffff;
    box-shadow: 0 8px 24px rgba(35, 48, 61, 0.18);
}

.active-account-summary {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 28px 24px 24px;
    text-align: center;
}

.summary-avatar {
    margin-bottom: 14px;
    font-size: 24px;
    font-weight: 700;
}

.summary-name {
    color: #2f3742;
    font-size: 20px;
    font-weight: 700;
}

.summary-email {
    margin-top: 3px;
    color: #7b838c;
    font-size: 13px;
}

.summary-context,
.account-context {
    color: #13a872 !important;
    font-weight: 700;
}

.summary-context {
    margin-top: 7px;
    font-size: 14px;
}

.account-list {
    border-top: 1px solid #e7e9eb;
    border-bottom: 1px solid #e7e9eb;
}

.account-row {
    width: 100%;
    min-height: 76px;
    display: grid;
    grid-template-columns: 42px minmax(0, 1fr) 32px;
    align-items: center;
    gap: 12px;
    padding: 10px 18px;
    border: 0;
    border-bottom: 1px solid #eef0f1;
    background: #ffffff;
    color: #323943;
    text-align: start;
    cursor: pointer;
}

.account-row:last-child {
    border-bottom: 0;
}

.account-row:hover,
.account-row-active {
    background: #f5fbf8;
}

.account-row:disabled {
    cursor: default;
}

.account-copy {
    min-width: 0;
    display: flex;
    flex-direction: column;
}

.account-copy strong,
.account-copy small {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.account-copy strong {
    font-size: 15px;
}

.account-copy small {
    color: #858c94;
    font-size: 12px;
}

.account-row-action {
    display: flex;
    justify-content: center;
}

.account-primary-action {
    width: 100%;
    height: 58px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    border: 0;
    border-bottom: 1px solid #e7e9eb;
    background: #ffffff;
    color: #13a872;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
}

.account-primary-action:hover {
    background: #f5fbf8;
}

.account-footer-actions {
    display: grid;
    grid-template-columns: 1fr 1fr;
}

.account-footer-actions button {
    min-height: 56px;
    border: 0;
    background: #ffffff;
    color: #4d5660;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
}

.account-footer-actions button+button {
    border-inline-start: 1px solid #e7e9eb;
}

.account-footer-actions button:hover {
    background: #f7f8f8;
}

.account-primary-action:disabled,
.account-footer-actions button:disabled {
    opacity: 0.45;
    cursor: default;
}

.back-button {
    border-radius: 50%;
    border: 2px solid;
    transition: all 0.3s ease;
}

.back-button:hover {
    transform: scale(1.05);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
}

/* RTL support - החץ מצביע ימינה בעברית */
[dir="rtl"] .back-button :deep(.v-icon) {
    transform: scaleX(-1);
}

/* LTR support - החץ מצביע שמאלה באנגלית */
[dir="ltr"] .back-button :deep(.v-icon) {
    transform: scaleX(1);
}
</style>
