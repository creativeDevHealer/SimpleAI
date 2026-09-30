<template>
    <div class="invite-wrap">
        <v-card class="invite-card" elevation="0">
            <div class="invite-header">
                <v-icon size="40" color="white">mdi-account-multiple-plus</v-icon>
                <h1>inspectoAI</h1>
            </div>

            <div class="invite-body">
                <v-progress-circular v-if="loading" indeterminate color="primary" class="my-8" />

                <template v-else-if="invalid">
                    <v-icon size="56" color="error" class="mb-3">mdi-close-circle-outline</v-icon>
                    <p class="invite-error">{{ errorMsg || $t('invite.invalid') }}</p>
                    <v-btn color="primary" variant="text" @click="goLogin">{{ $t('invite.backToLogin') }}</v-btn>
                </template>

                <!-- State 1: Logged-in user with matching email → direct join -->
                <template v-else-if="isLoggedIn && emailMatchesLoggedIn">
                    <p class="invite-title">
                        {{ $t('invite.invitedTo', { org: invitation.organization_name }) }}
                    </p>
                    <p class="invite-sub" v-if="invitation.role_name">
                        {{ $t('invite.asRole', { role: invitation.role_name }) }}
                    </p>
                    <div class="invite-email">{{ invitation.email }}</div>

                    <v-btn block size="large" elevation="0" class="accept-btn" :disabled="saving" @click="acceptExisting">
                        <v-icon start>mdi-check</v-icon>
                        {{ $t('invite.join') }}
                    </v-btn>
                </template>

                <!-- State 1b: Logged in as a DIFFERENT user → offer to switch account -->
                <template v-else-if="isLoggedIn && !emailMatchesLoggedIn">
                    <p class="invite-title">
                        {{ $t('invite.invitedTo', { org: invitation.organization_name }) }}
                    </p>
                    <p class="invite-sub" v-if="invitation.role_name">
                        {{ $t('invite.asRole', { role: invitation.role_name }) }}
                    </p>
                    <div class="invite-email">{{ invitation.email }}</div>

                    <div class="email-exists-msg">
                        <v-icon size="20" color="warning" class="me-1">mdi-information-outline</v-icon>
                        {{ t('invite.loggedInAs') }} <strong>{{ loggedInEmail }}</strong>.<br>
                        {{ t('invite.intendedFor') }} <strong>{{ invitation.email }}</strong>. {{ t('invite.signInCorrect') }}
                    </div>

                    <v-btn block size="large" elevation="0" class="accept-btn" @click="switchAccount">
                        <v-icon start>mdi-account-switch</v-icon>
                        {{ t('invite.switchAccount') }}
                    </v-btn>
                </template>

                <!-- State 2: Email exists but not logged in → prompt login -->
                <template v-else-if="invitation.email_exists">
                    <p class="invite-title">
                        {{ $t('invite.invitedTo', { org: invitation.organization_name }) }}
                    </p>
                    <p class="invite-sub" v-if="invitation.role_name">
                        {{ $t('invite.asRole', { role: invitation.role_name }) }}
                    </p>
                    <div class="invite-email">{{ invitation.email }}</div>

                    <div class="email-exists-msg">
                        <v-icon size="20" color="warning" class="me-1">mdi-information-outline</v-icon>
                        {{ t('invite.emailRegistered') }}<br>{{ t('invite.signInToJoin') }}
                    </div>

                    <v-btn block size="large" elevation="0" class="accept-btn" @click="goLoginWithRedirect">
                        <v-icon start>mdi-login</v-icon>
                        {{ t('invite.signInAndJoin') }}
                    </v-btn>
                </template>

                <!-- State 3: New user → registration form -->
                <template v-else>
                    <p class="invite-title">
                        {{ $t('invite.invitedTo', { org: invitation.organization_name }) }}
                    </p>
                    <p class="invite-sub" v-if="invitation.role_name">
                        {{ $t('invite.asRole', { role: invitation.role_name }) }}
                    </p>
                    <div class="invite-email">{{ invitation.email }}</div>

                    <v-text-field v-model="firstName" :label="$t('invite.firstName')" variant="outlined"
                        density="comfortable" hide-details class="modern-field mb-3" />
                    <v-text-field v-model="lastName" :label="$t('invite.lastName')" variant="outlined"
                        density="comfortable" hide-details class="modern-field mb-3" />
                    <v-text-field v-model="password" :label="$t('invite.password')" type="password" variant="outlined"
                        density="comfortable" hide-details class="modern-field mb-4" />

                    <v-btn block size="large" elevation="0" class="accept-btn" :disabled="saving" @click="accept">
                        <v-icon start>mdi-check</v-icon>
                        {{ $t('invite.join') }}
                    </v-btn>
                </template>
            </div>
        </v-card>
    </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useSnackbar } from '@/composables/useSnackbar'
import { getInvitation, acceptInvitation, acceptInvitationAsExisting } from '@/services/OrganizationService'
import { useAuthStore } from '@/stores/auth'
import { saveToken, saveRefreshToken } from '@/utils/tokenStorage'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const { showSnackbar } = useSnackbar()
const authStore = useAuthStore()

const token = route.params.token
const loading = ref(true)
const invalid = ref(false)
const errorMsg = ref('')
const saving = ref(false)
const invitation = ref({})

const firstName = ref('')
const lastName = ref('')
const password = ref('')

// Determine whether the currently-authenticated user matches the invite email
const isLoggedIn = computed(() => !!authStore.token)
const loggedInEmail = computed(() => authStore.user?.email || '')
const emailMatchesLoggedIn = computed(() =>
    isLoggedIn.value &&
    (authStore.user?.email || '').toLowerCase() === (invitation.value?.email || '').toLowerCase()
)

const load = async () => {
    loading.value = true
    try {
        const res = await getInvitation(token)
        if (res?.status) {
            invitation.value = res.data
        } else {
            invalid.value = true
            errorMsg.value = res?.message || ''
        }
    } catch (e) {
        invalid.value = true
    } finally {
        loading.value = false
    }
}

const accept = async () => {
    if (!password.value || password.value.length < 6) {
        return showSnackbar(t('invite.passwordShort'), 'error')
    }
    saving.value = true
    try {
        const res = await acceptInvitation(token, {
            password: password.value,
            first_name: firstName.value,
            last_name: lastName.value,
        })
        if (res?.status) {
            await saveToken(res.data.token)
            if (res.data.refresh_token) await saveRefreshToken(res.data.refresh_token)
            authStore.token = res.data.token
            await authStore.me(true)
            showSnackbar(res.message || t('invite.welcome'), 'success')
            router.push('/')
        } else {
            showSnackbar(res?.message || t('common.error'), 'error')
        }
    } finally {
        saving.value = false
    }
}

const goLogin = () => router.push('/login')

const goLoginWithRedirect = () => {
    // After login the user can re-visit the invite link to trigger the existing-user join flow
    sessionStorage.setItem('invite_redirect', route.fullPath)
    router.push('/login')
}

const switchAccount = async () => {
    // Remember the invite so we return here after re-login, then log out the current user.
    sessionStorage.setItem('invite_redirect', route.fullPath)
    await authStore.logout()
}

const acceptExisting = async () => {
    saving.value = true
    try {
        const res = await acceptInvitationAsExisting(token)
        if (res?.status) {
            await saveToken(res.data.token)
            if (res.data.refresh_token) await saveRefreshToken(res.data.refresh_token)
            authStore.token = res.data.token
            await authStore.me(true)
            showSnackbar(res.message || t('invite.welcome'), 'success')
            router.push('/')
        } else {
            showSnackbar(res?.message || t('common.error'), 'error')
        }
    } finally { saving.value = false }
}

onMounted(load)
</script>

<style scoped>
.invite-wrap {
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: #f4f6f8;
}

.invite-card {
    width: 100%;
    max-width: 440px;
    border-radius: 20px;
    overflow: hidden;
}

.invite-header {
    background: var(--main-gradient);
    padding: 32px;
    text-align: center;
    color: #fff;
}

.invite-header h1 {
    margin: 8px 0 0;
    font-size: 24px;
    font-weight: 700;
}

.invite-body {
    padding: 28px 26px 32px;
    text-align: center;
}

.invite-title {
    font-size: 17px;
    font-weight: 700;
    color: #222;
    margin-bottom: 4px;
}

.invite-sub {
    font-size: 13px;
    color: #1976d2;
    font-weight: 600;
    margin-bottom: 10px;
}

.invite-email {
    font-size: 14px;
    color: #666;
    background: #f0f2f5;
    border-radius: 8px;
    padding: 8px;
    margin-bottom: 20px;
}

.invite-error {
    font-size: 15px;
    color: #c0392b;
    margin-bottom: 12px;
}

.email-exists-msg {
    font-size: 14px;
    color: #555;
    background: #fff8e1;
    border: 1px solid #ffe082;
    border-radius: 10px;
    padding: 12px 14px;
    margin-bottom: 20px;
    line-height: 1.6;
    text-align: start;
}

.modern-field :deep(.v-field) {
    border-radius: 10px;
    font-size: 14px;
    background: #f8f9fa;
    text-align: start;
}

.accept-btn {
    background: var(--main-gradient);
    color: #fff;
    border-radius: 12px;
    font-weight: 600;
}

.accept-btn:disabled {
    opacity: 0.65;
}
</style>
