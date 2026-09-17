<template>
    <v-container class="org-page">
        <div class="page-header">
            <div class="page-header-icon">
                <v-icon size="28" color="white">mdi-office-building-cog</v-icon>
            </div>
            <div>
                <h1 class="page-title">{{ $t('organization.profile.title') }}</h1>
                <p class="page-subtitle">{{ $t('organization.profile.subtitle') }}</p>
            </div>
        </div>

        <v-progress-linear v-if="loading" indeterminate color="primary" class="mb-4" />

        <v-card class="form-card" elevation="0">
            <!-- Logo -->
            <div class="logo-section">
                <div class="logo-preview">
                    <img v-if="logoPreview" :src="logoPreview" alt="logo" />
                    <v-icon v-else size="40" color="grey">mdi-image-outline</v-icon>
                </div>
                <div class="logo-actions">
                    <v-btn size="small" variant="outlined" color="primary" @click="fileInput?.click()">
                        <v-icon start size="18">mdi-upload</v-icon>
                        {{ $t('organization.profile.uploadLogo') }}
                    </v-btn>
                    <v-btn v-if="logoPreview" size="small" variant="text" color="error" @click="removeLogo">
                        {{ $t('common.remove') }}
                    </v-btn>
                    <input ref="fileInput" type="file" accept="image/*" hidden @change="onFile" />
                </div>
            </div>

            <div class="divider-label">{{ $t('organization.profile.headerSection') }}</div>

            <v-text-field v-model="form.header_email" :label="$t('organization.profile.headerEmail')" type="email"
                variant="outlined" density="comfortable" hide-details class="modern-field mb-3" />
            <v-text-field v-model="form.header_website" :label="$t('organization.profile.headerWebsite')"
                variant="outlined" density="comfortable" hide-details class="modern-field mb-3" />
            <v-text-field v-model="form.header_phone" :label="$t('organization.profile.headerPhone')" variant="outlined"
                density="comfortable" hide-details class="modern-field mb-3" />
            <v-text-field v-model="form.header_phone_mobile" :label="$t('organization.profile.headerMobile')"
                variant="outlined" density="comfortable" hide-details class="modern-field mb-3" />
            <v-text-field v-model="form.address" :label="$t('organization.profile.address')" variant="outlined"
                density="comfortable" hide-details class="modern-field mb-3" />

            <v-btn block size="large" elevation="0" class="save-btn" :disabled="saving || !canEdit" @click="save">
                <v-icon start>mdi-content-save</v-icon>
                {{ $t('common.save') }}
            </v-btn>
        </v-card>
    </v-container>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useSnackbar } from '@/composables/useSnackbar'
import { getImgUrl } from '@/utils/urlHelper'
import { getOrganizationProfile, updateOrganizationProfile } from '@/services/OrganizationService'
import { useAuthStore } from '@/stores/auth'

const { t } = useI18n()
const { showSnackbar } = useSnackbar()
const authStore = useAuthStore()

const loading = ref(false)
const saving = ref(false)
const canEdit = ref(true)
const fileInput = ref(null)
const logoPreview = ref(null)
const logoFile = ref(null)
const removeLogoFlag = ref(false)

const form = ref({
    name: '', invoice_name: '', address: '',
    header_email: '', header_website: '', header_phone: '', header_phone_mobile: '',
})

const load = async () => {
    loading.value = true
    try {
        const res = await getOrganizationProfile()
        if (res?.status) {
            const d = res.data
            form.value = {
                name: d.name || '',
                invoice_name: d.invoice_name || '',
                address: d.address || '',
                header_email: d.header_email || '',
                header_website: d.header_website || '',
                header_phone: d.header_phone || '',
                header_phone_mobile: d.header_phone_mobile || '',
            }
            logoPreview.value = d.logo ? getImgUrl(d.logo) : null
            canEdit.value = !!d.can_edit
        }
    } catch (e) {
        showSnackbar(t('common.error'), 'error')
    } finally {
        loading.value = false
    }
}

const onFile = (e) => {
    const file = e.target.files?.[0]
    if (!file) return
    if (file.size > 2 * 1024 * 1024) {
        return showSnackbar(t('organization.profile.logoTooLarge'), 'error')
    }
    logoFile.value = file
    removeLogoFlag.value = false
    logoPreview.value = URL.createObjectURL(file)
}

const removeLogo = () => {
    logoFile.value = null
    logoPreview.value = null
    removeLogoFlag.value = true
}

const save = async () => {
    saving.value = true
    try {
        const fd = new FormData()
        Object.entries(form.value).forEach(([k, v]) => fd.append(k, v ?? ''))
        if (logoFile.value) fd.append('logo', logoFile.value)
        if (removeLogoFlag.value) fd.append('remove_logo', '1')

        const res = await updateOrganizationProfile(fd)
        if (res?.status) {
            showSnackbar(res.message || t('common.saved'), 'success')
            // Refresh auth store so header/logo update everywhere.
            await authStore.me(true)
            await load()
        } else {
            showSnackbar(res?.message || t('common.error'), 'error')
        }
    } finally {
        saving.value = false
    }
}

onMounted(load)
</script>

<style scoped>
.org-page {
    max-width: 700px;
    padding: 24px 16px calc(40px + var(--safe-area-bottom, 0px));
}

.page-header {
    display: flex;
    align-items: center;
    gap: 14px;
    margin-bottom: 22px;
}

.page-header-icon {
    width: 52px;
    height: 52px;
    border-radius: 14px;
    background: var(--main-gradient);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.page-title {
    font-size: 22px;
    font-weight: 700;
    margin: 0;
    color: #222;
}

.page-subtitle {
    font-size: 13px;
    color: #777;
    margin: 2px 0 0;
}

.form-card {
    padding: 24px;
    border-radius: 16px;
    border: 1px solid #eef0f3;
}

.logo-section {
    display: flex;
    align-items: center;
    gap: 16px;
    margin-bottom: 22px;
}

.logo-preview {
    width: 84px;
    height: 84px;
    border-radius: 14px;
    border: 2px dashed #d0d5dd;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    flex-shrink: 0;
}

.logo-preview img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.logo-actions {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.divider-label {
    font-size: 13px;
    font-weight: 700;
    color: #888;
    margin: 18px 0 14px;
    padding-top: 14px;
    border-top: 1px solid #f0f2f5;
}

.modern-field :deep(.v-field) {
    border-radius: 10px;
    font-size: 14px;
    background: #f8f9fa;
}

.save-btn {
    background: var(--main-gradient);
    color: #fff;
    border-radius: 12px;
    font-weight: 600;
    margin-top: 10px;
}

.save-btn:disabled {
    opacity: 0.65;
}
</style>
