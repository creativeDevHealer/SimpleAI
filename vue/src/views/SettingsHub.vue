<template>
    <div class="settings-hub">

        <!-- ═══ HERO ═══ -->
        <div class="sh-hero">
            <div class="sh-hero-orb orb-1" />
            <div class="sh-hero-orb orb-2" />
            <div class="sh-hero-orb orb-3" />
            <div class="sh-hero-grid" />

            <div class="sh-hero-content">
                <button class="sh-back-btn" type="button" :title="t('common.back')" :aria-label="t('common.back')" @click="goBack">
                    <v-icon size="22">mdi-arrow-left</v-icon>
                </button>
                <div class="sh-hero-avatar">
                    <img v-if="orgLogo" :src="getImgUrl(orgLogo)" alt="logo" />
                    <v-icon v-else size="26" color="white">mdi-office-building</v-icon>
                    <span class="sh-avatar-ring" />
                </div>
                <div class="sh-hero-text">
                    <h1>{{ t('settings.title') }}</h1>
                    <p>{{ orgName }}</p>
                    <!-- Under the name, so a long role never squeezes the title -->
                    <div v-if="roleChipLabel" class="sh-hero-chip">
                        <span class="sh-chip-dot" />
                        <span class="sh-chip-label">{{ roleChipLabel }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══ FLOATING SEGMENTED CONTROL ═══ -->
        <div class="sh-segment-wrap">
            <div class="sh-segment" :class="{ single: !canManageOrg || !canReportSettings, ready: segmentReady }">
                <!-- Pill only when BOTH tabs are visible -->
                <span v-if="canReportSettings && canManageOrg" class="sh-segment-pill"
                    :class="{ second: tab === 'org' }" />
                <button v-if="canReportSettings" :class="['sh-segment-btn', { active: tab === 'report' }]"
                    @click="tab = 'report'">
                    <v-icon size="17">mdi-file-cog-outline</v-icon>
                    <span>{{ t('settings.reportSettings') }}</span>
                </button>
                <button v-if="canManageOrg" :class="['sh-segment-btn', { active: tab === 'org' }]" @click="tab = 'org'">
                    <v-icon size="17">mdi-domain</v-icon>
                    <span>{{ t('organization.manage') }}</span>
                </button>
            </div>
        </div>

        <!-- ═══ APP LANGUAGE ═══ -->
        <!-- Outside the tabs on purpose: the tabs depend on role and plan, and
             every user must be able to reach the language switch. -->
        <div class="sh-language">
            <div class="sh-language-head">
                <v-icon size="18" color="#1d9d47">mdi-translate</v-icon>
                <span>{{ t('settings.language.title') }}</span>
            </div>
            <p class="sh-language-hint">{{ t('settings.language.hint') }}</p>
            <div class="sh-language-options">
                <button v-for="option in languageOptions" :key="option.value" type="button"
                    :class="['sh-language-btn', { active: language === option.value }]"
                    :aria-pressed="language === option.value" @click="setLanguage(option.value)">
                    <span>{{ option.label }}</span>
                    <v-icon v-if="language === option.value" size="16">mdi-check</v-icon>
                </button>
            </div>
        </div>

        <!-- ═══ CONTENT ═══ -->
        <div v-if="canReportSettings && tab === 'report'" class="sh-pane sh-pane-report">
            <ReportSettings :on-back="goBack" />
        </div>

        <div v-if="canManageOrg && tab === 'org'" class="sh-pane sh-pane-org">
            <OrganizationHub />
        </div>

        <div v-if="!canReportSettings && !canManageOrg" class="sh-unavailable">
            <v-icon size="34" color="warning">mdi-alert-circle-outline</v-icon>
            <h2>{{ t('settingsHub.unavailableTitle') }}</h2>
            <p>{{ t('settingsHub.unavailableDescription') }}</p>
            <v-btn color="success" variant="flat" href="mailto:support@simpleai.co.il">
                <v-icon start>mdi-email-outline</v-icon>
                {{ t('settingsHub.contactSupport') }}
            </v-btn>
        </div>

    </div>
</template>

<script setup>
import { computed, defineAsyncComponent, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { getImgUrl } from '@/utils/urlHelper'
import { roleDisplayName } from '@/utils/roleName'
import { useAppLanguage } from '@/composables/useAppLanguage'

const ReportSettings = defineAsyncComponent(() => import('./ReportSettings.vue'))
const OrganizationHub = defineAsyncComponent(() => import('./OrganizationHub.vue'))

const authStore = useAuthStore()
const route = useRoute()
const router = useRouter()
const { t } = useI18n()

// Each language is named in its own language, so someone who cannot read the
// current one can still find theirs.
const { language, setLanguage } = useAppLanguage()
const languageOptions = [
    { value: 'en', label: 'English' },
    { value: 'he', label: 'עברית' },
]

// הגדרות דוח — מנהל ארגון בלבד (is_owner)
const canReportSettings = computed(() => authStore.isOwner)

// פרופיל הארגון זמין בנפרד מניהול עובדים ותפקידים, שתלויים בתוכנית.
const canManageOrg = computed(() =>
    authStore.canViewProfile ||
    (authStore.planHasOrganization &&
        (authStore.canManageEmployees || authStore.canManageRoles))
)

// שם התפקיד האמיתי של המשתמש (לא "מנהל ארגון" בכולם)
const roleChipLabel = computed(() => roleDisplayName(authStore.user.organization_role, t) || null)

const orgLogo = computed(() => authStore.user.organization_logo)
const orgName = computed(() =>
    authStore.user.organization_name || authStore.user.name || ''
)

const readTabHint = () => {
    try {
        const hint = sessionStorage.getItem('settings-tab')
        if (hint === 'org' || hint === 'report') {
            sessionStorage.removeItem('settings-tab')
            return hint
        }
    } catch (e) {
        return null
    }

    return null
}

const initialTabHint = readTabHint()

const resolveInitialTab = () => {
    const hint = initialTabHint
    if (hint === 'org' && canManageOrg.value) {
        return 'org'
    }

    if (hint === 'report' && canReportSettings.value) {
        return 'report'
    }

    if (canReportSettings.value) {
        return 'report'
    }

    return canManageOrg.value ? 'org' : null
}

const tab = ref(resolveInitialTab())
const segmentReady = ref(false)

const goBack = () => {
    const previousPath = window.history.state?.back

    if (previousPath && previousPath !== route.fullPath) {
        router.back()
        return
    }

    router.push('/')
}

watch([canReportSettings, canManageOrg], () => {
    const tabStillAllowed =
        (tab.value === 'report' && canReportSettings.value) ||
        (tab.value === 'org' && canManageOrg.value)

    if (!tabStillAllowed) {
        tab.value = resolveInitialTab()
    }
})

onMounted(() => {
    requestAnimationFrame(() => {
        segmentReady.value = true
    })
})
</script>

<style scoped>
/* ════════════════════ ROOT ════════════════════ */
.settings-hub {
    min-height: 100vh;
    background:
        radial-gradient(1200px 400px at 80% -50px, rgba(41, 178, 82, 0.07), transparent),
        #f4f6fa;
    font-family: 'Rubik', 'Assistant', Arial, sans-serif;
    padding-bottom: calc(84px + var(--safe-area-bottom, 0px));
}

/* ════════════════════ HERO ════════════════════ */
.sh-hero {
    position: relative;
    background: linear-gradient(130deg, #0c3d1e 0%, #14652f 35%, #29b252 78%, #7ed957 100%);
    padding: calc(5px + var(--safe-area-top, 0px)) 22px 52px;
    border-radius: 0 0 30px 30px;
    overflow: hidden;
    animation: heroIn 0.5s cubic-bezier(0.22, 1, 0.36, 1);
}

@keyframes heroIn {
    from {
        opacity: 0;
        transform: translateY(-12px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* Floating blur orbs */
.sh-hero-orb {
    position: absolute;
    border-radius: 50%;
    filter: blur(2px);
    pointer-events: none;
}

.orb-1 {
    width: 190px;
    height: 190px;
    background: radial-gradient(circle at 35% 35%, rgba(255, 255, 255, 0.16), transparent 65%);
    top: -70px;
    left: -40px;
    animation: float 9s ease-in-out infinite;
}

.orb-2 {
    width: 120px;
    height: 120px;
    background: radial-gradient(circle at 40% 40%, rgba(192, 222, 34, 0.35), transparent 70%);
    bottom: -35px;
    left: 22%;
    animation: float 7s ease-in-out infinite reverse;
}

.orb-3 {
    width: 90px;
    height: 90px;
    background: radial-gradient(circle at 40% 40%, rgba(255, 255, 255, 0.12), transparent 70%);
    top: 12px;
    right: -25px;
    animation: float 11s ease-in-out infinite;
}

@keyframes float {

    0%,
    100% {
        transform: translateY(0) translateX(0);
    }

    50% {
        transform: translateY(-11px) translateX(6px);
    }
}

/* Subtle grid texture */
.sh-hero-grid {
    position: absolute;
    inset: 0;
    background-image:
        linear-gradient(rgba(255, 255, 255, 0.045) 1px, transparent 1px),
        linear-gradient(90deg, rgba(255, 255, 255, 0.045) 1px, transparent 1px);
    background-size: 26px 26px;
    mask-image: radial-gradient(ellipse at 50% 0%, black 30%, transparent 75%);
    -webkit-mask-image: radial-gradient(ellipse at 50% 0%, black 30%, transparent 75%);
    pointer-events: none;
}

.sh-hero-content {
    position: relative;
    display: flex;
    align-items: center;
    gap: 14px;
    max-width: 680px;
    margin: 0 auto;
}

.sh-back-btn {
    width: 42px;
    height: 42px;
    border: 1px solid rgba(255, 255, 255, 0.32);
    border-radius: 14px;
    background: rgba(255, 255, 255, 0.14);
    color: #ffffff;
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
    box-shadow: 0 8px 22px rgba(0, 0, 0, 0.14);
    transition: transform 0.15s ease, background 0.15s ease;
}

.sh-back-btn:active {
    transform: scale(0.96);
}

.sh-back-btn:hover {
    background: rgba(255, 255, 255, 0.22);
}

[dir="rtl"] .sh-back-btn .v-icon {
    transform: scaleX(-1);
}

/* Glass avatar with ring */
.sh-hero-avatar {
    position: relative;
    width: 54px;
    height: 54px;
    border-radius: 17px;
    background: rgba(255, 255, 255, 0.14);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border: 1.5px solid rgba(255, 255, 255, 0.35);
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    flex-shrink: 0;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.18);
}

.sh-hero-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.sh-avatar-ring {
    position: absolute;
    inset: -1.5px;
    border-radius: 17px;
    background: linear-gradient(135deg, rgba(255, 255, 255, 0.5), transparent 45%);
    pointer-events: none;
}

.sh-hero-text {
    flex: 1;
    min-width: 0;
    text-align: start;
}

.sh-hero-text h1 {
    font-size: 24px;
    font-weight: 800;
    color: #fff;
    margin: 0;
    letter-spacing: -0.3px;
    line-height: 1.15;
    text-shadow: 0 2px 10px rgba(0, 0, 0, 0.12);
}

.sh-hero-text p {
    font-size: 13px;
    color: rgba(255, 255, 255, 0.78);
    margin: 3px 0 0;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* Manager chip */
.sh-hero-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    max-width: 100%;
    margin-top: 7px;
    background: rgba(255, 255, 255, 0.13);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.28);
    color: #fff;
    font-size: 11.5px;
    font-weight: 700;
    padding: 6px 12px;
    border-radius: 30px;
    white-space: nowrap;
}

.sh-chip-label {
    overflow: hidden;
    text-overflow: ellipsis;
}

.sh-chip-dot {
    flex-shrink: 0;
}

.sh-chip-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #c0de22;
    box-shadow: 0 0 8px #c0de22;
    animation: pulse 2.2s ease-in-out infinite;
}

@keyframes pulse {

    0%,
    100% {
        opacity: 1;
        transform: scale(1);
    }

    50% {
        opacity: 0.55;
        transform: scale(0.82);
    }
}

/* ════════════════════ SEGMENTED CONTROL ════════════════════ */
.sh-segment-wrap {
    position: sticky;
    top: calc(10px + var(--safe-area-top, 0px));
    z-index: 100;
    padding: 0 18px;
    margin-top: -26px;
    margin-bottom: 18px;
}

.sh-segment {
    position: relative;
    display: flex;
    max-width: 420px;
    margin: 0 auto;
    background: rgba(255, 255, 255, 0.82);
    backdrop-filter: blur(20px) saturate(1.6);
    -webkit-backdrop-filter: blur(20px) saturate(1.6);
    border: 1px solid rgba(255, 255, 255, 0.9);
    border-radius: 18px;
    padding: 5px;
    box-shadow:
        0 12px 32px rgba(16, 24, 40, 0.12),
        0 2px 6px rgba(16, 24, 40, 0.05);
}

/* Sliding pill: starts under the first tab (inline start), slides to the second */
.sh-segment-pill {
    position: absolute;
    top: 5px;
    bottom: 5px;
    inset-inline-start: 5px;
    width: calc(50% - 5px);
    border-radius: 14px;
    background: linear-gradient(135deg, #1d9d47 0%, #29b252 55%, #53c66e 100%);
    box-shadow: 0 4px 14px rgba(41, 178, 82, 0.45);
}

.sh-segment.ready .sh-segment-pill {
    transition: transform 0.35s cubic-bezier(0.65, 0, 0.35, 1);
}

.sh-segment-pill.second {
    transform: translateX(100%);
}

[dir="rtl"] .sh-segment-pill.second {
    transform: translateX(-100%);
}

.sh-segment-btn {
    position: relative;
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 12px 10px;
    background: transparent;
    border: none;
    border-radius: 14px;
    font-size: 13.5px;
    font-weight: 700;
    font-family: inherit;
    color: #7d8794;
    cursor: pointer;
    transition: color 0.25s;
    z-index: 1;
    -webkit-tap-highlight-color: transparent;
}

.sh-segment-btn.active {
    color: #fff;
}

.sh-segment.single .sh-segment-btn {
    color: #1d9d47;
    cursor: default;
}

/* ════════════════════ APP LANGUAGE ════════════════════ */
.sh-language {
    max-width: 420px;
    margin: 0 auto 18px;
    padding: 14px 16px 16px;
    background: rgba(255, 255, 255, 0.82);
    backdrop-filter: blur(20px) saturate(1.6);
    -webkit-backdrop-filter: blur(20px) saturate(1.6);
    border: 1px solid rgba(255, 255, 255, 0.9);
    border-radius: 18px;
    box-shadow:
        0 12px 32px rgba(16, 24, 40, 0.1),
        0 2px 6px rgba(16, 24, 40, 0.04);
}

.sh-language-head {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #243047;
    font-size: 14px;
    font-weight: 700;
}

.sh-language-hint {
    margin: 4px 0 12px;
    color: #7d8794;
    font-size: 12.5px;
    line-height: 1.45;
}

.sh-language-options {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.sh-language-btn {
    flex: 1 1 auto;
    min-width: 120px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 11px 12px;
    background: rgba(125, 135, 148, 0.08);
    border: 1px solid transparent;
    border-radius: 14px;
    font-size: 13.5px;
    font-weight: 700;
    font-family: inherit;
    color: #5b6472;
    cursor: pointer;
    transition: background 0.2s, color 0.2s;
    -webkit-tap-highlight-color: transparent;
}

.sh-language-btn.active {
    background: linear-gradient(135deg, #1d9d47 0%, #29b252 55%, #53c66e 100%);
    box-shadow: 0 4px 14px rgba(41, 178, 82, 0.35);
    color: #fff;
}

/* ════════════════════ EMBEDDED: REPORT SETTINGS ════════════════════ */
.sh-pane {
    animation: paneIn 0.3s ease;
}

.sh-unavailable {
    max-width: 520px;
    margin: 20px auto;
    padding: 28px 20px;
    text-align: center;
}

.sh-unavailable h2 {
    margin: 12px 0 6px;
    color: #243047;
    font-size: 20px;
}

.sh-unavailable p {
    margin: 0 auto 18px;
    color: #667085;
    font-size: 14px;
    line-height: 1.6;
}

@keyframes paneIn {
    from {
        opacity: 0;
        transform: translateY(10px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.sh-pane-report :deep(.settings-container) {
    min-height: unset;
    display: block;
    padding: 0 14px 40px;
}

/* Dissolve the monolithic card — each section becomes its own card */
.sh-pane-report :deep(.settings-card) {
    background: transparent;
    box-shadow: none;
    border-radius: 0;
    padding: 0;
    max-width: 680px;
    margin: 0 auto;
}

.sh-pane-report :deep(.page-header) {
    display: none;
}

.sh-pane-report :deep(.v-divider) {
    display: none;
}

/* Section cards with stagger entrance */
.sh-pane-report :deep(.inspectors-section),
.sh-pane-report :deep(form > .form-group),
.sh-pane-report :deep(.calculation-section),
.sh-pane-report :deep(.display-settings-section) {
    background: #fff;
    border-radius: 20px;
    padding: 20px 18px;
    margin-bottom: 12px;
    border: 1px solid rgba(16, 24, 40, 0.045);
    box-shadow: 0 1px 3px rgba(16, 24, 40, 0.05), 0 8px 24px -12px rgba(16, 24, 40, 0.08);
    transition: box-shadow 0.25s ease;
    animation: cardIn 0.45s cubic-bezier(0.22, 1, 0.36, 1) both;
}

.sh-pane-report :deep(.inspectors-section:hover),
.sh-pane-report :deep(form > .form-group:hover),
.sh-pane-report :deep(.calculation-section:hover),
.sh-pane-report :deep(.display-settings-section:hover) {
    box-shadow: 0 2px 6px rgba(16, 24, 40, 0.06), 0 16px 36px -14px rgba(41, 178, 82, 0.22);
}

@keyframes cardIn {
    from {
        opacity: 0;
        transform: translateY(14px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* Stagger */
.sh-pane-report :deep(form > *:nth-child(1)) {
    animation-delay: 0.02s;
}

.sh-pane-report :deep(form > *:nth-child(3)) {
    animation-delay: 0.06s;
}

.sh-pane-report :deep(form > *:nth-child(4)) {
    animation-delay: 0.09s;
}

.sh-pane-report :deep(form > *:nth-child(5)) {
    animation-delay: 0.12s;
}

.sh-pane-report :deep(form > *:nth-child(6)) {
    animation-delay: 0.15s;
}

.sh-pane-report :deep(form > *:nth-child(7)) {
    animation-delay: 0.18s;
}

/* Field labels */
.sh-pane-report :deep(.field-label) {
    font-size: 12.5px;
    font-weight: 800;
    color: #344054;
    letter-spacing: 0.2px;
}

/* Inputs */
.sh-pane-report :deep(.custom-field .v-field) {
    border-radius: 13px;
    background: #f8fafc;
    font-size: 14px;
}

.sh-pane-report :deep(.custom-field .v-field--focused) {
    background: #fff;
}

/* Section titles inside cards */
.sh-pane-report :deep(.section-title) {
    font-size: 15.5px;
    font-weight: 800;
    color: #1d2939;
}

.sh-pane-report :deep(.section-subtitle) {
    font-size: 12.5px;
    color: #98a2b3;
}

/* Toggle rows */
.sh-pane-report :deep(.toggle-row) {
    background: #f8fafc;
    border-radius: 14px;
    padding: 10px 14px;
    margin-top: 10px;
}

/* Save button → full-width gradient CTA */
.sh-pane-report :deep(.action-buttons) {
    max-width: 680px;
    margin: 18px auto 0;
}

.sh-pane-report :deep(.submit-btn) {
    width: 100%;
    height: 54px;
    border-radius: 16px !important;
    background: linear-gradient(135deg, #1d9d47 0%, #29b252 55%, #53c66e 100%) !important;
    color: #fff !important;
    font-size: 15.5px;
    font-weight: 800;
    letter-spacing: 0.2px;
    box-shadow: 0 10px 26px -8px rgba(41, 178, 82, 0.55) !important;
    transition: transform 0.15s ease, box-shadow 0.2s ease;
}

.sh-pane-report :deep(.submit-btn:active) {
    transform: scale(0.98);
}

/* ════════════════════ EMBEDDED: ORGANIZATION HUB ════════════════════ */
.sh-pane-org :deep(.org-hub) {
    min-height: unset;
    background: transparent;
    padding-bottom: 0;
}

/* Hide the hub's own green header block — the hero already provides context */
.sh-pane-org :deep(.hub-header) {
    background: transparent;
    padding: 0 16px;
    border-radius: 0;
    overflow: visible;
}

.sh-pane-org :deep(.hub-header-bg),
.sh-pane-org :deep(.hub-header-content) {
    display: none;
}

/* Hub inner tabs → clean white pill bar */
.sh-pane-org :deep(.hub-tabs) {
    max-width: 680px;
    margin: 0 auto;
    background: #fff;
    border: 1px solid rgba(16, 24, 40, 0.05);
    border-radius: 16px;
    padding: 5px;
    gap: 4px;
    box-shadow: 0 1px 3px rgba(16, 24, 40, 0.05), 0 8px 24px -12px rgba(16, 24, 40, 0.08);
}

.sh-pane-org :deep(.hub-tab) {
    color: #7d8794;
    border-bottom: none;
    border-radius: 12px;
    padding: 10px 8px;
    transition: all 0.2s;
}

.sh-pane-org :deep(.hub-tab.active) {
    color: #157f38;
    background: linear-gradient(135deg, rgba(41, 178, 82, 0.13), rgba(192, 222, 34, 0.13));
    border-bottom-color: transparent;
    box-shadow: inset 0 0 0 1.5px rgba(41, 178, 82, 0.35);
}

/* Hub body cards get the same premium shadows */
.sh-pane-org :deep(.member-row),
.sh-pane-org :deep(.role-card),
.sh-pane-org :deep(.profile-form-card) {
    border: 1px solid rgba(16, 24, 40, 0.045);
    box-shadow: 0 1px 3px rgba(16, 24, 40, 0.05), 0 8px 24px -12px rgba(16, 24, 40, 0.08);
    transition: box-shadow 0.25s ease;
}

.sh-pane-org :deep(.member-row:hover),
.sh-pane-org :deep(.role-card:hover) {
    box-shadow: 0 2px 6px rgba(16, 24, 40, 0.06), 0 16px 36px -14px rgba(41, 178, 82, 0.22);
}

.sh-pane-org :deep(.hub-body) {
    padding-top: 14px;
    padding-bottom: 20px;
}

/* ════════════════════ RESPONSIVE ════════════════════ */
@media (max-width: 480px) {
    .sh-hero {
        padding: calc(5px + var(--safe-area-top, 0px)) 16px 48px;
    }

    .sh-hero-text h1 {
        font-size: 21px;
    }

    .sh-segment-wrap {
        padding: 0 12px;
    }

    .sh-segment-btn {
        font-size: 12.5px;
        padding: 11px 6px;
    }

    .sh-pane-report :deep(.settings-container) {
        padding: 0 10px 40px;
    }
}
</style>
